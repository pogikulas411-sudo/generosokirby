<?php

namespace App\Http\Controllers;

use App\Models\Gate;
use App\Models\GateScan;
use App\Models\Vehicle;
use App\Services\VehiclePassService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class GateScannerController extends Controller
{
    public function scan(Request $request, VehiclePassService $passService): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:512'],
        ]);
        $activeGates = Gate::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->limit(2)
            ->get(['id']);

        if ($activeGates->count() !== 1) {
            throw ValidationException::withMessages([
                'scanner' => 'Scanning requires exactly one active gate. Ask an administrator to configure a single active gate in Settings.',
            ]);
        }

        $decoded = $passService->decode($data['code']);
        $vehicle = $decoded === null
            ? null
            : Vehicle::query()
                ->with('employee')
                ->whereKey($decoded['vehicle_id'])
                ->where('current_pass_id', $decoded['pass_id'])
                ->first();

        [$scanResult, $accessStatus, $message] = $this->scanOutcome($vehicle);

        GateScan::create([
            'vehicle_id' => $vehicle?->getKey(),
            'employee_id' => $vehicle?->employee_id,
            'gate_id' => $activeGates->sole()->id,
            'scanned_by' => $request->user()->getKey(),
            'scan_result' => $scanResult,
            'access_status' => $accessStatus,
            'plate_number' => $vehicle?->plate_number,
            'remarks' => $message,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'access_status' => $accessStatus,
                'scan_result' => $scanResult,
                'message' => $message,
                'plate_number' => $vehicle?->plate_number,
                'employee_name' => $vehicle?->employee?->name,
            ]);
        }

        return back()->with('scan_result', [
            'access_status' => $accessStatus,
            'scan_result' => $scanResult,
            'message' => $message,
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function scanOutcome(?Vehicle $vehicle): array
    {
        if ($vehicle === null) {
            return ['FAIL_INVALID', 'denied', 'Invalid, revoked, or unreadable QR pass.'];
        }

        if ($vehicle->expiration_date->isBefore(today())) {
            return ['FAIL_EXPIRED', 'denied', 'This vehicle pass has expired.'];
        }

        if ($vehicle->status !== 'Active') {
            $result = $vehicle->status === 'Suspended' ? 'ALERT_SUSPENDED' : 'ALERT_REVOKED';

            return [$result, 'denied', 'This vehicle pass is not active.'];
        }

        if ($vehicle->employee?->status !== 'Active') {
            return ['ALERT_EMPLOYEE_INACTIVE', 'denied', 'The employee profile linked to this vehicle is not active.'];
        }

        return ['PASS', 'granted', 'Access granted.'];
    }
}
