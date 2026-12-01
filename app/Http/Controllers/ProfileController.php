<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display employee change password view.
     */
    public function employeePassword(Request $request): Response
    {
        return Inertia::render('Employee/Password');
    }

    /**
     * Display admin profile view.
     */
    public function adminProfile(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Admin/Profile', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? '',
                'avatar' => $user->avatar ?? 'AD',
            ],
        ]);
    }

    /**
     * Update admin profile details (name, email).
     */
    public function updateAdminProfile(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,'.$user->id],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'avatar' => strtoupper(substr($validated['name'], 0, 2)),
        ]);

        return back()->with('success', 'Profil Administrator berhasil diperbarui.');
    }

    /**
     * Update user password for either employee or admin.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', 'Kata sandi berhasil diperbarui.');
    }
}
