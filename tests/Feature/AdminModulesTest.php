<?php

namespace Tests\Feature;

use App\Models\CdoRecord;
use App\Models\Gate;
use App\Models\GateScan;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_and_non_admins_are_forbidden_from_the_admin_dashboard(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['role' => 'Guard']))
            ->get(route('dashboard'))
            ->assertForbidden();
    }

    public function test_admin_management_pages_render_with_empty_database(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        foreach ([
            'employees.index',
            'vehicles.index',
            'logs.index',
            'settings.index',
            'profile.show',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
        }
    }

    public function test_admin_login_redirects_to_the_profile(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.test',
            'password' => 'temporary-test-password',
        ]);

        $this->post('/login', [
            'email' => 'admin@example.test',
            'password' => 'temporary-test-password',
        ])
            ->assertRedirect(route('profile.show'))
            ->assertSessionHas('status', 'Login successful.');

        $this->assertAuthenticatedAs($user);

        $this->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Login successful.');
    }

    public function test_successful_logins_are_recorded_and_visible_only_to_the_account_owner(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.test',
            'password' => 'temporary-test-password',
        ]);
        $otherUser = User::factory()->create();

        $this->withServerVariables([
            'REMOTE_ADDR' => '203.0.113.42',
            'HTTP_USER_AGENT' => '<script>alert(1)</script>',
        ])->post('/login', [
            'email' => 'admin@example.test',
            'password' => 'temporary-test-password',
        ])->assertRedirect(route('profile.show'));

        $this->assertDatabaseHas('login_activities', [
            'user_id' => $user->id,
            'ip_address' => '203.0.113.42',
            'user_agent' => '<script>alert(1)</script>',
        ]);

        for ($minutesAgo = 1; $minutesAgo <= 10; $minutesAgo++) {
            DB::table('login_activities')->insert([
                'user_id' => $user->id,
                'ip_address' => '203.0.113.'.$minutesAgo,
                'user_agent' => 'Older browser '.$minutesAgo,
                'created_at' => now()->subMinutes($minutesAgo),
                'updated_at' => now()->subMinutes($minutesAgo),
            ]);
        }

        DB::table('login_activities')->insert([
            'user_id' => $otherUser->id,
            'ip_address' => '198.51.100.55',
            'user_agent' => 'Other browser',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Recent Logins')
            ->assertSee('203.0.113.42')
            ->assertSee('Older browser 1')
            ->assertDontSee('Older browser 10')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('198.51.100.55');
    }

    public function test_failed_logins_are_not_recorded(): void
    {
        User::factory()->create([
            'email' => 'admin@example.test',
            'password' => 'temporary-test-password',
        ]);

        $this->post('/login', [
            'email' => 'admin@example.test',
            'password' => 'incorrect-password',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseCount('login_activities', 0);
    }

    public function test_profile_renders_when_permission_tables_are_missing(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'Admin']));
        Schema::dropIfExists('user_permission_overrides');
        Schema::dropIfExists('role_permissions');

        $this->get(route('profile.show'))
            ->assertOk()
            ->assertSee('My Profile');
    }

    public function test_admin_layout_renders_collapsible_sidebar_and_centered_alerts(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $response = $this->get(route('dashboard'));

        $response
            ->assertOk()
            ->assertSee('Registered Vehicles')
            ->assertDontSee('Vehicles &amp; QR Passes')
            ->assertSee('id="sidebar-toggle"', false)
            ->assertSee('id="sidebar-logo-toggle"', false)
            ->assertSee('id="sidebar-mobile-toggle"', false)
            ->assertSee('cdo-logo.png')
            ->assertSee('sidebar-profile-card', false)
            ->assertSee('href="'.route('profile.show').'"', false)
            ->assertSee('sidebar-profile-details', false)
            ->assertDontSee('profile-menu')
            ->assertSee('Log out')
            ->assertSee('h-10 w-10', false)
            ->assertSee('sidebar-bottom-links', false)
            ->assertSee('gap-3', false)
            ->assertDontSee('Main Menu')
            ->assertDontSee('Administration')
            ->assertDontSee('sidebar-divider')
            ->assertSee('fixed left-1/2 top-1/2 m-0', false)
            ->assertSee('fixed left-1/2 top-5', false);

        $this->assertSame(1, substr_count($response->getContent(), 'action="'.route('logout').'"'));
        $this->assertGreaterThan(
            strpos($response->getContent(), 'sidebar-bottom-links'),
            strpos($response->getContent(), 'sidebar-profile-card'),
        );
    }

    public function test_settings_page_renders_light_and_dark_appearance_choices(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $this->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Appearance')
            ->assertSee('value="light" data-theme-choice', false)
            ->assertSee('value="dark" data-theme-choice', false)
            ->assertSee('saved on this browser');
    }

    public function test_admin_can_create_and_deactivate_a_gate(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $this->post(route('settings.gates.store'), [
            'name' => 'North Gate',
            'is_active' => '1',
        ])->assertRedirect();

        $gate = Gate::where('name', 'North Gate')->firstOrFail();
        $this->assertTrue($gate->is_active);

        $this->patch(route('settings.gates.update', $gate), [
            'name' => 'North Gate',
            'is_active' => '0',
        ])->assertRedirect();

        $this->assertFalse($gate->fresh()->is_active);
        $this->get(route('gate-scanner.index'))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'Guard']))
            ->get(route('gate-scanner.index'))
            ->assertOk()
            ->assertDontSee('North Gate');
    }

    public function test_employee_accounts_can_upload_and_view_their_profile_photo(): void
    {
        Storage::fake('public');
        $employee = User::factory()->create(['role' => 'Employee']);
        $this->actingAs($employee);

        $this->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Profile photo')
            ->assertSee('name="first_name"', false)
            ->assertSee('name="middle_name"', false)
            ->assertSee('name="last_name"', false)
            ->assertSee('name="profile_photo"', false);

        $this->patch(route('profile.update'), [
            'first_name' => 'Ada',
            'middle_name' => 'M',
            'last_name' => 'Lovelace',
            'email' => $employee->email,
            'profile_photo' => UploadedFile::fake()->image('employee-photo.png'),
        ])->assertRedirect()->assertSessionHas('status', 'Profile updated.');

        $employee->refresh();
        $this->assertSame('Ada M Lovelace', $employee->name);
        $this->assertSame('Ada', $employee->first_name);
        $this->assertSame('M', $employee->middle_name);
        $this->assertSame('Lovelace', $employee->last_name);
        $this->assertNotNull($employee->profile_photo_path);
        Storage::disk('public')->assertExists($employee->profile_photo_path);

        $this->get(route('profile.show'))
            ->assertOk()
            ->assertSee(Storage::disk('public')->url($employee->profile_photo_path));
    }

    public function test_users_cannot_upload_non_image_profile_photos(): void
    {
        Storage::fake('public');
        $employee = User::factory()->create(['role' => 'Employee']);
        $this->actingAs($employee);

        $this->patch(route('profile.update'), [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => $employee->email,
            'profile_photo' => UploadedFile::fake()->create('employee-photo.txt', 10, 'text/plain'),
        ])->assertSessionHasErrors('profile_photo');

        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'profile_photo_path' => null,
        ]);
        $this->assertSame([], Storage::disk('public')->allFiles('profile-photos'));
    }

    public function test_profile_requires_first_and_last_names(): void
    {
        $employee = User::factory()->create(['role' => 'Employee']);
        $this->actingAs($employee);

        $this->patch(route('profile.update'), [
            'email' => $employee->email,
        ])->assertSessionHasErrors(['first_name', 'last_name']);

        $this->assertSame($employee->name, $employee->fresh()->name);
    }

    public function test_guard_can_open_the_scanner_but_not_admin_dashboard_or_employee_vehicles(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'Guard']));

        $this->get(route('gate-scanner.index'))->assertOk();
        $this->get(route('dashboard'))->assertForbidden();
        $this->get(route('my-vehicles.index'))->assertForbidden();
    }

    public function test_employee_registration_saves_the_requested_fields(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $this->post(route('employees.store'), [
            'employee_id' => 'EMP-300',
            'name' => 'Jordan Sample',
            'department' => 'Operations',
            'position' => 'Coordinator',
            'email' => 'jordan@example.test',
            'phone_number' => '09171234567',
            'status' => 'Active',
        ])->assertRedirect();

        $this->assertDatabaseHas('cdo_records', [
            'employee_id' => 'EMP-300',
            'name' => 'Jordan Sample',
            'status' => 'Active',
        ]);
    }

    public function test_employee_registration_rejects_invalid_phone_numbers(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $this->post(route('employees.store'), [
            'employee_id' => 'EMP-301',
            'name' => 'Jordan Sample',
            'department' => 'Operations',
            'position' => 'Coordinator',
            'email' => 'jordan@gmail.com',
            'phone_number' => '12345678901',
            'status' => 'Active',
        ])
            ->assertSessionHasErrors([
                'phone_number' => 'The phone number must be an 11-digit Philippine mobile number starting with 09.',
            ]);

        $this->assertDatabaseCount('cdo_records', 0);
    }

    public function test_vehicle_registration_normalizes_plate_and_calculates_expiration(): void
    {
        $employee = CdoRecord::factory()->create([
            'employee_id' => 'EMP-100',
            'status' => 'Active',
        ]);
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $this->post(route('vehicles.store'), [
            'employee_id' => $employee->id,
            'plate_number' => '  cdo 123  ',
            'make' => 'Toyota',
            'model' => 'Vios',
            'color' => 'White',
            'vehicle_type' => 'Sedan',
            'vin' => 'VIN-100',
            'registration_date' => '2025-01-15',
            'status' => 'Active',
        ])->assertRedirect(route('vehicles.show', Vehicle::where('plate_number', 'CDO 123')->firstOrFail()));

        $vehicle = Vehicle::where('plate_number', 'CDO 123')->firstOrFail();
        $this->assertSame('2030-01-15', $vehicle->expiration_date->toDateString());
        $this->assertSame($employee->id, $vehicle->employee_id);
    }

    public function test_duplicate_plates_are_rejected_after_normalization(): void
    {
        $employee = CdoRecord::factory()->create(['status' => 'Active']);
        $this->createVehicle($employee, ['plate_number' => 'XYZ 999']);
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $this->post(route('vehicles.store'), [
            'employee_id' => $employee->id,
            'plate_number' => ' xyz 999 ',
            'make' => 'Toyota',
            'model' => 'Vios',
            'color' => 'White',
            'vehicle_type' => 'Sedan',
            'registration_date' => '2025-01-15',
            'status' => 'Active',
        ])->assertSessionHasErrors('plate_number');

        $this->assertDatabaseCount('vehicles', 1);
    }

    public function test_admin_cannot_modify_super_admin_or_grant_an_override_outside_a_role(): void
    {
        $admin = User::factory()->create(['role' => 'Admin']);
        $superAdmin = User::factory()->create(['role' => 'Super Admin']);
        $guard = User::factory()->create(['role' => 'Guard']);
        $this->actingAs($admin);

        $this->patch(route('settings.users.update', $superAdmin), [
            'role' => 'Admin',
            'status' => 'Inactive',
            'employee_record_id' => '',
        ])->assertForbidden();

        $this->post(route('settings.users.overrides', $guard), [
            'modules' => ['dashboard'],
        ])->assertForbidden();

        $this->assertDatabaseCount('user_permission_overrides', 0);
    }

    public function test_user_accounts_are_hashed_and_role_permissions_are_saved_without_unlocking_super_admin_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'Admin']));

        $this->post(route('settings.users.store'), [
            'name' => 'New Guard',
            'email' => 'guard@example.test',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
            'role' => 'Guard',
            'status' => 'Active',
            'employee_record_id' => '',
        ])->assertRedirect();

        $guard = User::where('email', 'guard@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('SecurePassword123!', $guard->password));

        $this->post(route('settings.permissions.update'), [
            'role' => 'Guard',
            'modules' => ['gate-scanner', 'my-vehicles'],
        ])->assertRedirect();

        $this->assertDatabaseHas('role_permissions', [
            'role' => 'Guard',
            'module' => 'my-vehicles',
            'allowed' => true,
        ]);
        $this->assertSame(
            1,
            DB::table('role_permissions')->where('role', 'Super Admin')->where('module', 'settings')->value('allowed'),
        );
    }

    public function test_dashboard_counts_only_database_records_and_my_vehicles_are_owner_scoped(): void
    {
        $this->travelTo('2026-11-23 10:00:00');
        $employee = CdoRecord::factory()->create(['employee_id' => 'EMP-200', 'status' => 'Active']);
        $otherEmployee = CdoRecord::factory()->create(['employee_id' => 'EMP-201', 'status' => 'Active']);
        $activeVehicle = $this->createVehicle($employee, [
            'plate_number' => 'OWN-200',
            'expiration_date' => '2027-01-01',
        ]);
        $this->createVehicle($otherEmployee, [
            'plate_number' => 'OTHER-201',
            'expiration_date' => '2026-01-01',
        ]);
        GateScan::create([
            'vehicle_id' => $activeVehicle->id,
            'employee_id' => $employee->id,
            'scan_result' => 'PASS',
            'access_status' => 'granted',
        ]);
        GateScan::create([
            'vehicle_id' => null,
            'employee_id' => null,
            'plate_number' => 'UNKNOWN-1',
            'scan_result' => 'FAIL_INVALID',
            'access_status' => 'denied',
        ]);
        $admin = User::factory()->create([
            'role' => 'Admin',
            'employee_record_id' => $employee->id,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('totalEmployees', 2)
            ->assertViewHas('totalVehicles', 2)
            ->assertViewHas('activePasses', 1)
            ->assertViewHas('expiredPasses', 1)
            ->assertViewHas('successfulScansToday', 1)
            ->assertViewHas('deniedScansToday', 1);

        $this->get(route('my-vehicles.index'))
            ->assertOk()
            ->assertSee('OWN-200')
            ->assertDontSee('OTHER-201');

        $this->get(route('vehicles.index', ['status' => 'Expired']))
            ->assertOk()
            ->assertSee('OTHER-201')
            ->assertDontSee('OWN-200');
    }

    private function createVehicle(CdoRecord $employee, array $overrides = []): Vehicle
    {
        return Vehicle::create(array_merge([
            'employee_id' => $employee->id,
            'plate_number' => 'TEST-'.$employee->id,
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
