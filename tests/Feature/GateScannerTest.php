<?php

namespace Tests\Feature;

use App\Models\CdoRecord;
use App\Models\Gate;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\VehiclePassService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GateScannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_scanner_page_is_only_available_to_active_guards(): void
    {
        Gate::create(['name' => 'North Gate', 'is_active' => true]);
        $guard = User::factory()->create(['role' => 'Guard']);

        $this->actingAs($guard)
            ->get(route('gate-scanner.index'))
            ->assertOk()
            ->assertSee('data-scanner-ready="true"', false)
            ->assertSee('data-qr-scanner-form', false)
            ->assertSee('data-camera-preview', false)
            ->assertSee('aspect-square', false)
            ->assertSee('w-64', false)
            ->assertSee('Keep the QR code inside the frame.')
            ->assertDontSee('data-camera-start', false)
            ->assertDontSee('data-camera-stop', false)
            ->assertDontSee('name="gate_id"', false)
            ->assertSee('type="hidden" name="code" data-qr-code', false)
            ->assertDontSee('Or enter the pass code manually')
            ->assertSee('Gate Personnel Console')
            ->assertSee('Keep the QR code inside the frame.');

        $admin = User::factory()->create(['role' => 'Admin']);
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('href="'.route('gate-scanner.index').'"', false);

        foreach (['Admin', 'Super Admin', 'Employee'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->get(route('gate-scanner.index'))
                ->assertForbidden();
        }

        $inactiveGuard = User::factory()->create(['role' => 'Guard', 'status' => 'Inactive']);

        $this->actingAs($inactiveGuard)
            ->get(route('gate-scanner.index'))
            ->assertForbidden();
    }

    public function test_admin_login_does_not_redirect_back_to_the_guard_only_scanner(): void
    {
        $admin = User::factory()->create([
            'role' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'temporary-test-password',
        ]);

        $this->get(route('gate-scanner.index'))
            ->assertRedirect(route('login'));

        $this->post(route('login'), [
            'email' => $admin->email,
            'password' => 'temporary-test-password',
        ])
            ->assertRedirect(route('profile.show'))
            ->assertSessionHas('status', 'The QR scanner is available to active Guard accounts only.');
    }

    public function test_guard_login_opens_the_scanner_instead_of_the_admin_dashboard(): void
    {
        $guard = User::factory()->create([
            'role' => 'Guard',
            'email' => 'guard@example.test',
            'password' => 'temporary-test-password',
        ]);

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->post(route('login'), [
            'email' => $guard->email,
            'password' => 'temporary-test-password',
        ])->assertRedirect(route('gate-scanner.index'));

        $this->get(route('gate-scanner.index'))
            ->assertOk()
            ->assertSee('Gate QR Scanner');
    }

    public function test_non_guards_cannot_submit_gate_scans_even_with_existing_permissions(): void
    {
        Gate::create(['name' => 'North Gate', 'is_active' => true]);

        foreach (['Admin', 'Super Admin', 'Employee'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->postJson(route('gate-scanner.scan'), [
                    'code' => 'invalid-code',
                ])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('gate_scans', 0);
    }

    public function test_valid_signed_pass_is_granted_and_recorded(): void
    {
        $employee = CdoRecord::factory()->create(['status' => 'Active']);
        $vehicle = $this->createVehicle($employee);
        $gate = Gate::create(['name' => 'North Gate', 'is_active' => true]);
        $guard = User::factory()->create(['role' => 'Guard']);
        $code = app(VehiclePassService::class)->issue($vehicle);

        $this->actingAs($guard)
            ->postJson(route('gate-scanner.scan'), ['code' => $code])
            ->assertOk()
            ->assertJson([
                'access_status' => 'granted',
                'scan_result' => 'PASS',
                'plate_number' => $vehicle->plate_number,
                'employee_name' => $employee->name,
            ]);

        $this->assertDatabaseHas('gate_scans', [
            'vehicle_id' => $vehicle->id,
            'employee_id' => $employee->id,
            'gate_id' => $gate->id,
            'scanned_by' => $guard->id,
            'scan_result' => 'PASS',
            'access_status' => 'granted',
        ]);
    }

    public function test_invalid_or_revoked_pass_is_denied_and_logged_without_storing_code(): void
    {
        $gate = Gate::create(['name' => 'North Gate', 'is_active' => true]);
        $guard = User::factory()->create(['role' => 'Guard']);
        $invalidCode = 'CDO-QR:v1|1|'.str_repeat('a', 64).'|'.str_repeat('b', 64);

        $this->actingAs($guard)
            ->postJson(route('gate-scanner.scan'), ['code' => $invalidCode])
            ->assertOk()
            ->assertJson([
                'access_status' => 'denied',
                'scan_result' => 'FAIL_INVALID',
            ]);

        $this->assertDatabaseHas('gate_scans', [
            'vehicle_id' => null,
            'plate_number' => null,
            'gate_id' => $gate->id,
            'scan_result' => 'FAIL_INVALID',
            'access_status' => 'denied',
        ]);
        $this->assertDatabaseCount('gate_scans', 1);
    }

    public function test_expired_pass_is_denied_and_logged(): void
    {
        $this->travelTo('2026-12-09 12:00:00');
        $employee = CdoRecord::factory()->create(['status' => 'Active']);
        $vehicle = $this->createVehicle($employee, ['expiration_date' => '2026-12-08']);
        Gate::create(['name' => 'North Gate', 'is_active' => true]);
        $guard = User::factory()->create(['role' => 'Guard']);
        $code = app(VehiclePassService::class)->issue($vehicle);

        $this->actingAs($guard)
            ->postJson(route('gate-scanner.scan'), ['code' => $code])
            ->assertOk()
            ->assertJson([
                'access_status' => 'denied',
                'scan_result' => 'FAIL_EXPIRED',
            ]);

        $this->assertDatabaseHas('gate_scans', [
            'vehicle_id' => $vehicle->id,
            'scan_result' => 'FAIL_EXPIRED',
            'access_status' => 'denied',
        ]);
    }

    public function test_renewing_a_pass_invalidates_the_previous_qr_code(): void
    {
        $employee = CdoRecord::factory()->create(['status' => 'Active']);
        $vehicle = $this->createVehicle($employee);
        Gate::create(['name' => 'North Gate', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'Admin']);
        $passService = app(VehiclePassService::class);
        $oldCode = $passService->issue($vehicle);

        $this->actingAs($admin)
            ->post(route('vehicles.pass.issue', $vehicle))
            ->assertRedirect(route('vehicles.show', $vehicle));

        $vehicle->refresh();
        $newCode = $passService->payload($vehicle);
        $this->assertNotSame($oldCode, $newCode);

        $this->actingAs(User::factory()->create(['role' => 'Guard']))
            ->postJson(route('gate-scanner.scan'), ['code' => $oldCode])
            ->assertOk()
            ->assertJson(['access_status' => 'denied', 'scan_result' => 'FAIL_INVALID']);

        $this->actingAs($admin)
            ->get(route('vehicles.show', $vehicle))
            ->assertOk()
            ->assertSee('data:image/svg+xml;base64,', false);
    }

    public function test_scan_is_rejected_when_there_is_no_active_gate(): void
    {
        Gate::create(['name' => 'Closed Gate', 'is_active' => false]);
        $guard = User::factory()->create(['role' => 'Guard']);

        $this->actingAs($guard)
            ->postJson(route('gate-scanner.scan'), [
                'code' => 'not-a-valid-code',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('scanner')
            ->assertJsonPath('errors.scanner.0', 'Scanning requires exactly one active gate. Ask an administrator to configure a single active gate in Settings.');

        $this->assertDatabaseCount('gate_scans', 0);
    }

    public function test_scan_is_rejected_when_multiple_gates_are_active(): void
    {
        Gate::create(['name' => 'North Gate', 'is_active' => true]);
        Gate::create(['name' => 'South Gate', 'is_active' => true]);
        $guard = User::factory()->create(['role' => 'Guard']);

        $this->actingAs($guard)
            ->postJson(route('gate-scanner.scan'), ['code' => 'not-a-valid-code'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('scanner');

        $this->assertDatabaseCount('gate_scans', 0);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createVehicle(CdoRecord $employee, array $overrides = []): Vehicle
    {
        return Vehicle::create(array_merge([
            'employee_id' => $employee->id,
            'plate_number' => 'QR-'.$employee->id,
            'make' => 'Honda',
            'model' => 'City',
            'color' => 'Blue',
            'vehicle_type' => 'Sedan',
            'registration_date' => '2025-01-01',
            'expiration_date' => '2030-01-01',
            'status' => 'Active',
        ], $overrides));
    }
}
