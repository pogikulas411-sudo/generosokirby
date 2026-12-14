<?php

namespace App\Http\Controllers;

use App\Models\CdoRecord;
use App\Models\Vehicle;
use App\Services\VehiclePassService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VehicleController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['Active', 'Suspended', 'Revoked', 'Expired'])],
            'vehicle_type' => ['nullable', 'string', 'max:40'],
        ]);

        return view('vehicles.index', [
            'vehicles' => $this->filteredQuery($filters)
                ->with('employee')
                ->latest('registration_date')
                ->paginate(10)
                ->withQueryString(),
            'search' => $filters['search'] ?? '',
            'status' => $filters['status'] ?? '',
            'vehicleType' => $filters['vehicle_type'] ?? '',
        ]);
    }

    public function create(Request $request): View
    {
        return view('vehicles.form', [
            'vehicle' => new Vehicle,
            'employees' => CdoRecord::where('status', 'Active')->orderBy('name')->get(),
            'selectedEmployee' => $request->query('employee_id'),
        ]);
    }

    public function store(Request $request, VehiclePassService $passService): RedirectResponse
    {
        $request->merge([
            'plate_number' => Str::upper(trim((string) $request->input('plate_number'))),
        ]);

        $data = $request->validate($this->rules());
        $data['expiration_date'] = Carbon::parse($data['registration_date'])->addYears(5)->toDateString();
        $vehicle = DB::transaction(function () use ($data, $passService): Vehicle {
            $vehicle = Vehicle::create($data);
            $passService->issue($vehicle);

            return $vehicle;
        });

        return redirect()->route('vehicles.show', $vehicle)->with('status', 'Vehicle registered with a unique signed QR pass. Its pass expires five years after registration.');
    }

    public function show(Vehicle $vehicle, VehiclePassService $passService): View
    {
        $vehicle->load('employee');

        $qrCode = $vehicle->current_pass_id === null
            ? null
            : base64_encode($passService->svg($passService->payload($vehicle)));

        return view('vehicles.show', compact('vehicle', 'qrCode'));
    }

    public function downloadPass(Vehicle $vehicle, VehiclePassService $passService): Response
    {
        abort_if($vehicle->current_pass_id === null, 404, 'This vehicle does not have a QR pass yet.');

        return response($passService->svg($passService->payload($vehicle)), 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="vehicle-'.$vehicle->getKey().'-qr.svg"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function printPass(Vehicle $vehicle, VehiclePassService $passService): View
    {
        abort_if($vehicle->current_pass_id === null, 404, 'This vehicle does not have a QR pass yet.');

        $vehicle->load('employee');
        $qrCode = base64_encode($passService->svg($passService->payload($vehicle)));

        return view('vehicles.print-pass', compact('vehicle', 'qrCode'));
    }

    public function issuePass(Vehicle $vehicle, VehiclePassService $passService): RedirectResponse
    {
        $vehicle->load('employee');

        abort_unless(
            $vehicle->status === 'Active'
                && $vehicle->expiration_date->greaterThanOrEqualTo(today())
                && $vehicle->employee?->status === 'Active',
            422,
            'Only active, unexpired vehicles with an active employee can receive a QR pass.',
        );

        $passService->issue($vehicle);

        return redirect()->route('vehicles.show', $vehicle)->with('status', 'A new signed QR pass was issued. Any previous pass has been invalidated.');
    }

    public function edit(Vehicle $vehicle): View
    {
        return view('vehicles.form', [
            'vehicle' => $vehicle,
            'employees' => CdoRecord::where('status', 'Active')->orderBy('name')->get(),
            'selectedEmployee' => $vehicle->employee_id,
        ]);
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $request->merge([
            'plate_number' => Str::upper(trim((string) $request->input('plate_number'))),
        ]);

        $data = $request->validate($this->rules($vehicle));
        $data['expiration_date'] = Carbon::parse($data['registration_date'])->addYears(5)->toDateString();
        $vehicle->update($data);

        return redirect()->route('vehicles.show', $vehicle)->with('status', 'Vehicle information updated.');
    }

    public function updateStatus(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['Active', 'Suspended', 'Revoked'])],
        ]);
        $vehicle->update($data);

        return back()->with('status', 'Vehicle status updated.');
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['Active', 'Suspended', 'Revoked', 'Expired'])],
            'vehicle_type' => ['nullable', 'string', 'max:40'],
        ]);
        $vehicles = $this->filteredQuery($filters)->with('employee')->lazyById(500);

        return response()->streamDownload(function () use ($vehicles): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['License Plate', 'Employee Owner', 'Make', 'Model', 'Color', 'Vehicle Type', 'Registration Date', 'Expiration Date', 'Status']);

            foreach ($vehicles as $vehicle) {
                fputcsv($output, [
                    $vehicle->plate_number,
                    $vehicle->employee?->name,
                    $vehicle->make,
                    $vehicle->model,
                    $vehicle->color,
                    $vehicle->vehicle_type,
                    $vehicle->registration_date->toDateString(),
                    $vehicle->expiration_date->toDateString(),
                    $vehicle->status,
                ]);
            }

            fclose($output);
        }, 'vehicles.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Vehicle>
     */
    private function filteredQuery(array $filters): Builder
    {
        return Vehicle::query()
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('plate_number', 'like', "%{$search}%")
                        ->orWhere('make', 'like', "%{$search}%")
                        ->orWhere('model', 'like', "%{$search}%")
                        ->orWhereHas('employee', function (Builder $employeeQuery) use ($search): void {
                            $employeeQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('employee_id', 'like', "%{$search}%");
                        });
                });
            })
            ->when($filters['status'] ?? null, function (Builder $query, string $status): void {
                if ($status === 'Expired') {
                    $query->whereDate('expiration_date', '<', today());

                    return;
                }

                $query->where('status', $status);
            })
            ->when($filters['vehicle_type'] ?? null, fn (Builder $query, string $type): Builder => $query->where('vehicle_type', $type));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(?Vehicle $vehicle = null): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('cdo_records', 'id')->where('status', 'Active')],
            'plate_number' => ['required', 'string', 'max:20', Rule::unique('vehicles', 'plate_number')->ignore($vehicle)],
            'make' => ['required', 'string', 'max:80'],
            'model' => ['required', 'string', 'max:80'],
            'color' => ['required', 'string', 'max:50'],
            'vehicle_type' => ['required', 'string', 'max:40'],
            'vin' => ['nullable', 'string', 'max:80', Rule::unique('vehicles', 'vin')->ignore($vehicle)],
            'registration_date' => ['required', 'date'],
            'status' => ['required', Rule::in(['Active', 'Suspended', 'Revoked'])],
        ];
    }
}
