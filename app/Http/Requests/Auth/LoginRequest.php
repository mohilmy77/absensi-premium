<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
            'role' => ['nullable', 'string', 'in:admin,karyawan'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $loginInput = trim($this->input('email'));
        $selectedRole = $this->input('role');

        // Find user by email, NIK/Employee ID, or username
        $user = User::where('email', $loginInput)
            ->orWhere('nik', $loginInput)
            ->orWhere('username', $loginInput)
            ->first();

        if (! $user) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => "Kredensial atau ID \"{$loginInput}\" tidak ditemukan dalam sistem.",
            ]);
        }

        // Enforce selected login role matches user's actual role
        if ($selectedRole && $user->role !== $selectedRole) {
            RateLimiter::hit($this->throttleKey());

            $expectedLabel = $selectedRole === 'admin' ? 'Administrator' : 'Karyawan';
            $actualLabel = $user->isAdmin() ? 'Administrator' : 'Karyawan';

            throw ValidationException::withMessages([
                'email' => "Akun ini terdaftar sebagai {$actualLabel}, bukan {$expectedLabel}. Silakan pilih peran {$actualLabel} untuk masuk.",
            ]);
        }

        // Block inactive users
        if (! $user->is_active) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => "Akun {$user->name} ({$user->nik}) saat ini berstatus NONAKTIF. Anda tidak dapat masuk atau melakukan absensi. Silakan hubungi Administrator pabrik.",
            ]);
        }

        // Validate password
        if (! Auth::attempt(['id' => $user->id, 'password' => $this->input('password')], $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'password' => 'Kata sandi yang Anda masukkan salah.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
