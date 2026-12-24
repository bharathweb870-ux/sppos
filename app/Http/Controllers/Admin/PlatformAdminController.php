<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlatformAdminController extends Controller
{
    public function index(): View
    {
        return view('admin.admins.index', [
            'admins' => PlatformAdmin::query()->orderBy('id')->get(),
            'roles' => PlatformAdmin::ROLES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:platform_admins,email'],
            'role' => ['required', Rule::in(array_keys(PlatformAdmin::ROLES))],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);

        PlatformAdmin::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'password' => $data['password'],
        ]);

        return redirect()->route('admin.admins.index')->with('status', 'Admin "'.$data['name'].'" created.');
    }

    public function toggle(Request $request, PlatformAdmin $admin): RedirectResponse
    {
        $actor = $request->user('platform_admin');

        if ($admin->id === $actor->id) {
            throw ValidationException::withMessages([
                'admin' => 'You cannot deactivate your own account.',
            ]);
        }

        if ($admin->is_active && $admin->isSuperAdmin()) {
            $otherActiveSuperAdmins = PlatformAdmin::query()
                ->where('role', PlatformAdmin::ROLE_SUPER_ADMIN)
                ->where('is_active', true)
                ->where('id', '!=', $admin->id)
                ->count();

            if ($otherActiveSuperAdmins === 0) {
                throw ValidationException::withMessages([
                    'admin' => 'At least one active Super Admin is required.',
                ]);
            }
        }

        $admin->is_active = ! $admin->is_active;
        $admin->save();

        return redirect()->route('admin.admins.index')
            ->with('status', 'Admin "'.$admin->name.'" is now '.($admin->is_active ? 'active' : 'inactive').'.');
    }

    public function resetPassword(Request $request, PlatformAdmin $admin): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);

        $admin->password = $data['password'];
        $admin->two_factor_code_hash = null;
        $admin->two_factor_expires_at = null;
        $admin->save();

        return redirect()->route('admin.admins.index')
            ->with('status', 'Password reset for "'.$admin->name.'".');
    }
}
