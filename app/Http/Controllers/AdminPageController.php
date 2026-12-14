<?php

namespace App\Http\Controllers;

use App\Models\CdoRecord;
use App\Models\Gate;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\ConfirmEmailChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class AdminPageController extends Controller
{
    public function myVehicles(Request $request): View
    {
        $employeeId = $request->user()->employee_record_id;
        $vehicles = Vehicle::query()
            ->where('employee_id', $employeeId ?? 0)
            ->with('employee')
            ->latest('registration_date')
            ->paginate(10);

        return view('my-vehicles.index', compact('vehicles'));
    }

    public function settings(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role_filter' => ['nullable', Rule::in(['Super Admin', 'Admin', 'Guard', 'Employee'])],
            'status_filter' => ['nullable', Rule::in(['Active', 'Inactive'])],
        ]);
        $users = User::query()
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($filters['role_filter'] ?? null, fn (Builder $query, string $role): Builder => $query->where('role', $role))
            ->when($filters['status_filter'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('settings.index', [
            'users' => $users,
            'employees' => CdoRecord::where('status', 'Active')->orderBy('name')->get(['id', 'employee_id', 'name']),
            'gates' => Gate::orderBy('name')->get(),
            'filters' => $filters,
            'roles' => DB::table('role_permissions')->select('role')->distinct()->orderBy('role')->get(),
            'permissions' => DB::table('role_permissions')->orderBy('role')->orderBy('module')->get()->groupBy('role'),
            'userOverrides' => DB::table('user_permission_overrides')->get()->groupBy('user_id'),
            'modules' => [
                'dashboard' => 'Dashboard',
                'employees' => 'Employees',
                'vehicles' => 'Vehicles',
                'gate-scanner' => 'Gate Scanner',
                'logs' => 'Logs',
                'my-vehicles' => 'My Vehicles',
                'settings' => 'Settings',
            ],
        ]);
    }

    public function gateScanner(): View
    {
        $scannerReady = Gate::where('is_active', true)->limit(2)->count() === 1;

        return view('gate-scanner.index', compact('scannerReady'));
    }

    public function storeGate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('gates', 'name')],
            'is_active' => ['required', 'boolean'],
        ]);

        Gate::create($data);

        return back()->with('status', 'Gate created.');
    }

    public function updateGate(Request $request, Gate $gate): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('gates', 'name')->ignore($gate)],
            'is_active' => ['required', 'boolean'],
        ]);

        $gate->update($data);

        return back()->with('status', 'Gate updated.');
    }

    public function profile(Request $request): View
    {
        $user = $request->user();
        $recentLogins = DB::table('login_activities')
            ->where('user_id', $user->id)
            ->latest('created_at')
            ->latest('id')
            ->limit(10)
            ->get();

        return view('profile.index', [
            'user' => $user,
            'recentLogins' => $recentLogins,
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'role' => ['required', Rule::in(['Admin', 'Guard', 'Employee'])],
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
            'employee_record_id' => ['nullable', 'integer', Rule::exists('cdo_records', 'id')->where('status', 'Active')],
        ]);

        User::create($data);

        return back()->with('status', 'User account created.');
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        abort_if($user->role === 'Super Admin', 403, 'Super Admin accounts cannot be changed here.');
        abort_if(
            $user->is($request->user())
                && ($request->input('role') !== $user->role || $request->input('status') !== $user->status),
            403,
            'You cannot change your own role or account status.',
        );

        $data = $request->validate([
            'role' => ['required', Rule::in(['Admin', 'Guard', 'Employee'])],
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
            'employee_record_id' => ['nullable', 'integer', Rule::exists('cdo_records', 'id')->where('status', 'Active')],
        ]);

        $user->update($data);

        return back()->with('status', 'User account updated.');
    }

    public function updateRolePermissions(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['Guard', 'Employee'])],
            'modules' => ['sometimes', 'array'],
            'modules.*' => ['string', Rule::in(['dashboard', 'employees', 'vehicles', 'gate-scanner', 'logs', 'my-vehicles'])],
        ]);
        $allowedModules = $data['modules'] ?? [];

        foreach (['dashboard', 'employees', 'vehicles', 'gate-scanner', 'logs', 'my-vehicles', 'settings'] as $module) {
            DB::table('role_permissions')->updateOrInsert(
                ['role' => $data['role'], 'module' => $module],
                ['allowed' => in_array($module, $allowedModules, true), 'updated_at' => now(), 'created_at' => now()],
            );
        }

        DB::table('role_permissions')->updateOrInsert(
            ['role' => 'Super Admin', 'module' => 'settings'],
            ['allowed' => true, 'updated_at' => now(), 'created_at' => now()],
        );

        return back()->with('status', 'Permissions saved.');
    }

    public function updateUserOverrides(Request $request, User $user): RedirectResponse
    {
        abort_if(in_array($user->role, ['Admin', 'Super Admin'], true), 403, 'Overrides are only available for Guard and Employee accounts.');

        $data = $request->validate([
            'modules' => ['sometimes', 'array'],
            'modules.*' => ['string', Rule::in(['dashboard', 'employees', 'vehicles', 'gate-scanner', 'logs', 'my-vehicles', 'settings'])],
        ]);
        $modules = $data['modules'] ?? [];
        $roleModules = DB::table('role_permissions')
            ->where('role', $user->role)
            ->where('allowed', true)
            ->pluck('module')
            ->all();

        abort_if(array_diff($modules, $roleModules) !== [], 403, 'An override cannot grant access beyond the assigned role.');

        foreach ($roleModules as $module) {
            DB::table('user_permission_overrides')->updateOrInsert(
                ['user_id' => $user->id, 'module' => $module],
                ['allowed' => in_array($module, $modules, true), 'updated_at' => now(), 'created_at' => now()],
            );
        }

        return back()->with('status', 'User permission overrides saved.');
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user),
                Rule::unique('users', 'pending_email')->ignore($user),
            ],
            'profile_photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ]);

        $oldPhotoPath = $user->profile_photo_path;
        $requestedEmail = $data['email'];
        $emailNeedsConfirmation = $requestedEmail !== $user->email && $requestedEmail !== $user->pending_email;
        $data['pending_email'] = $requestedEmail === $user->email ? null : $requestedEmail;
        unset($data['email']);
        $data['name'] = implode(' ', array_filter([
            $data['first_name'],
            $data['middle_name'] ?? null,
            $data['last_name'],
        ], fn (?string $namePart): bool => $namePart !== null && $namePart !== ''));
        unset($data['profile_photo']);

        if ($request->hasFile('profile_photo')) {
            $profilePhotoPath = $request->file('profile_photo')->store('profile-photos', 'public');

            if ($profilePhotoPath === false) {
                throw new RuntimeException('Unable to store the profile photo.');
            }

            $data['profile_photo_path'] = $profilePhotoPath;
        }

        $user->update($data);

        if ($oldPhotoPath !== null && isset($data['profile_photo_path'])) {
            $publicDisk = Storage::disk('public');

            if (! $publicDisk->delete($oldPhotoPath) && $publicDisk->exists($oldPhotoPath)) {
                throw new RuntimeException('Unable to replace the previous profile photo.');
            }
        }

        if ($emailNeedsConfirmation) {
            $this->sendEmailChangeConfirmation($user, $requestedEmail);

            return back()->with('status', 'Profile updated. Check your new email address to confirm the change.');
        }

        return back()->with('status', 'Profile updated.');
    }

    public function resendEmailChangeConfirmation(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->pending_email === null, 404, 'There is no email change awaiting confirmation.');

        $this->sendEmailChangeConfirmation($user, $user->pending_email);

        return back()->with('status', 'A new email confirmation link has been sent.');
    }

    public function verifyEmailChange(Request $request, User $user, string $hash): RedirectResponse
    {
        $emailUpdated = DB::transaction(function () use ($user, $hash): bool {
            $account = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $pendingEmail = $account->pending_email;

            if ($pendingEmail === null || ! hash_equals(sha1($pendingEmail), $hash)) {
                return false;
            }

            if (User::query()->where('email', $pendingEmail)->whereKeyNot($account->getKey())->exists()) {
                return false;
            }

            $account->email = $pendingEmail;
            $account->pending_email = null;
            $account->email_verified_at = now();
            $account->save();

            return true;
        });

        if (! $emailUpdated) {
            return redirect()->route('login')->withErrors([
                'email' => 'This email confirmation link is no longer valid.',
            ]);
        }

        return redirect()->route('login')->with('status', 'Email address updated and verified.');
    }

    private function sendEmailChangeConfirmation(User $user, string $email): void
    {
        $verificationUrl = URL::temporarySignedRoute(
            'profile.email.verify',
            now()->addHour(),
            ['user' => $user->getKey(), 'hash' => sha1($email)],
        );

        Notification::route('mail', $email)
            ->notify(new ConfirmEmailChange($verificationUrl));
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $request->user()->update(['password' => $data['password']]);

        return back()->with('status', 'Password changed.');
    }
}
