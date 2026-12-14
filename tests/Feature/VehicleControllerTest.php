<?php

namespace Tests\Feature;

use App\Models\CdoRecord;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\VehiclePassService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_unique_signed_qr_passes_for_different_vehicle_types(): void
    {
        $employee = CdoRecord::factory()->create(['status' => 'Active']);
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $sedan = $this->registerVehicle($employee, 'SED-100', 'Sedan');
        $motorcycle = $this->registerVehicle($employee, 'MOT-200', 'Motorcycle');

        $this->assertNotNull($sedan->current_pass_id);
        $this->assertNotNull($motorcycle->current_pass_id);
        $this->assertNotSame($sedan->current_pass_id, $motorcycle->current_pass_id);

        $passService = app(VehiclePassService::class);
        $this->assertSame($sedan->id, $passService->decode($passService->payload($sedan))['vehicle_id']);
        $this->assertSame($motorcycle->id, $passService->decode($passService->payload($motorcycle))['vehicle_id']);
    }

    public function test_existing_vehicles_receive_unique_pass_ids_from_the_backfill_migration(): void
    {
        $firstVehicle = $this->createVehicle();
        $secondVehicle = $this->createVehicle();
        $migration = require database_path('migrations/2026_12_10_182238_backfill_qr_passes_for_existing_vehicles.php');

        $migration->up();

        $firstVehicle->refresh();
        $secondVehicle->refresh();

        $this->assertNotNull($firstVehicle->current_pass_id);
        $this->assertNotNull($secondVehicle->current_pass_id);
        $this->assertNotSame($firstVehicle->current_pass_id, $secondVehicle->current_pass_id);
    }

    public function test_vehicle_qr_can_be_downloaded_as_svg_and_opened_for_printing(): void
    {
        $vehicle = $this->createVehicle();
        app(VehiclePassService::class)->issue($vehicle);
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $download = $this->get(route('vehicles.pass.download', $vehicle));

        $download
            ->assertOk()
            ->assertHeader('content-type', 'image/svg+xml; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename="vehicle-'.$vehicle->id.'-qr.svg"')
            ->assertSee('<svg', false);

        $this->get(route('vehicles.pass.print', $vehicle))
            ->assertOk()
            ->assertSee('Vehicle QR Pass')
            ->assertSee($vehicle->plate_number)
            ->assertSee('Print QR Pass')
            ->assertSee('data:image/svg+xml;base64,'.base64_encode($download->getContent()), false);
    }

    public function test_vehicle_qr_download_and_print_return_not_found_when_no_pass_exists(): void
    {
        $vehicle = $this->createVehicle();
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $this->get(route('vehicles.pass.download', $vehicle))->assertNotFound();
        $this->get(route('vehicles.pass.print', $vehicle))->assertNotFound();
    }

    public function test_guard_cannot_download_or_print_vehicle_qr_passes(): void
    {
        $vehicle = $this->createVehicle();
        app(VehiclePassService::class)->issue($vehicle);
        $this->actingAs(User::factory()->create(['role' => 'Guard']));

        $this->get(route('vehicles.pass.download', $vehicle))->assertForbidden();
        $this->get(route('vehicles.pass.print', $vehicle))->assertForbidden();
    }

    private function registerVehicle(CdoRecord $employee, string $plateNumber, string $vehicleType): Vehicle
    {
        $this->post(route('vehicles.store'), [
            'employee_id' => $employee->id,
            'plate_number' => $plateNumber,
            'make' => 'Test Make',
            'model' => 'Test Model',
            'color' => 'Blue',
            'vehicle_type' => $vehicleType,
            'registration_date' => '2025-01-15',
            'status' => 'Active',
        ])->assertRedirect();

        return Vehicle::where('plate_number', $plateNumber)->firstOrFail();
    }

    private function createVehicle(): Vehicle
    {
        $employee = CdoRecord::factory()->create(['status' => 'Active']);

        return Vehicle::create([
            'employee_id' => $employee->id,
            'plate_number' => 'QR-'.$employee->id,
            'make' => 'Honda',
            'model' => 'City',
            'color' => 'Blue',
            'vehicle_type' => 'Sedan',
            'registration_date' => '2025-01-01',
            'expiration_date' => '2030-01-01',
            'status' => 'Active',
        ]);
    }
}
