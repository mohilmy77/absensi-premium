<?php

namespace App\Http\Controllers;

use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    /**
     * Display master employee list.
     */
    public function index(Request $request): Response
    {
        $employees = User::where('role', 'karyawan')
            ->with('employeeProfile')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($emp) {
                return [
                    'id' => $emp->id,
                    'employeeId' => $emp->nik,
                    'nik' => $emp->nik,
                    'username' => $emp->username,
                    'name' => $emp->name,
                    'email' => $emp->email,
                    'phone' => $emp->phone ?? '-',
                    'division' => $emp->employeeProfile?->division ?? 'Produksi',
                    'status' => $this->normalizeEmploymentStatus($emp->employeeProfile?->employment_status),
                    'dailyWage' => (float) ($emp->employeeProfile?->daily_wage ?? 50000.00),
                    'basicSalary' => (float) ($emp->employeeProfile?->basic_salary ?? 1500000.00),
                    'joinedDate' => $emp->employeeProfile?->joined_date?->toDateString() ?? '-',
                    'isActive' => $emp->is_active,
                    'avatar' => $emp->avatar ?? 'EM',
                ];
            });

        return Inertia::render('Admin/Employees', [
            'employees' => $employees,
        ]);
    }

    /**
     * Store a newly created employee with auto-generated ID.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:50', 'unique:users,username'],
            'division' => ['required', 'string', 'in:Produksi,Kasir,Supervisor,Driver'],
            'phone' => ['nullable', 'string', 'max:20'],
            'employment_status' => ['nullable', 'string'],
            'daily_wage' => ['nullable', 'numeric', 'min:0'],
            'basic_salary' => ['nullable', 'numeric', 'min:0'],
        ]);

        $employmentStatus = $this->normalizeEmploymentStatus($request->input('employment_status'));
        $division = $request->input('division');
        $generatedNik = $this->generateNextNik($division);

        $username = $request->filled('username')
            ? strtolower(trim($request->input('username')))
            : $this->generateDefaultUsername($request->input('name'));

        $cleanFirst = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', explode(' ', trim($request->input('name')))[0] ?? 'karyawan'));
        $defaultPassword = $cleanFirst.'.123';

        $cleanName = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $request->input('name')));
        $email = $cleanName.'.'.strtolower($generatedNik).'@espremium.id';

        $user = User::create([
            'nik' => $generatedNik,
            'username' => $username,
            'name' => $request->input('name'),
            'email' => $email,
            'phone' => $request->input('phone'),
            'role' => 'karyawan',
            'is_active' => true,
            'avatar' => $this->formatAvatarInitials((string) $request->input('name')),
            'password' => Hash::make($defaultPassword),
        ]);

        EmployeeProfile::create([
            'user_id' => $user->id,
            'employee_id' => $generatedNik,
            'division' => $division,
            'employment_status' => $employmentStatus,
            'daily_wage' => $request->input('daily_wage') ?? 50000.00,
            'basic_salary' => $request->input('basic_salary') ?? 1500000.00,
            'joined_date' => now()->toDateString(),
        ]);

        return back()->with('success', "Karyawan {$user->name} ({$generatedNik}) berhasil ditambahkan. Username: {$username}, Password: {$defaultPassword}.");
    }

    /**
     * Update existing employee data.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $user = User::findOrFail($id);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:50', 'unique:users,username,'.$id],
            'division' => ['required', 'string', 'in:Produksi,Kasir,Supervisor,Driver'],
            'phone' => ['nullable', 'string', 'max:20'],
            'employment_status' => ['nullable', 'string'],
            'daily_wage' => ['nullable', 'numeric', 'min:0'],
            'basic_salary' => ['nullable', 'numeric', 'min:0'],
        ]);

        $employmentStatus = $this->normalizeEmploymentStatus($request->input('employment_status'));
        $oldDivision = $user->employeeProfile?->division;
        $newDivision = $request->input('division');
        $nik = $user->nik;

        // If division changes, automatically change ID to next sequential ID of the new division
        if ($oldDivision && $oldDivision !== $newDivision) {
            $nik = $this->generateNextNik($newDivision);
        }

        $username = $request->filled('username')
            ? strtolower(trim($request->input('username')))
            : ($user->username ?? $this->generateDefaultUsername($request->input('name'), $user->id));

        $user->update([
            'nik' => $nik,
            'username' => $username,
            'name' => $request->input('name'),
            'phone' => $request->input('phone'),
            'avatar' => $this->formatAvatarInitials((string) $request->input('name')),
        ]);

        $user->employeeProfile()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'employee_id' => $nik,
                'division' => $newDivision,
                'employment_status' => $employmentStatus,
                'daily_wage' => $request->input('daily_wage', 50000.00),
                'basic_salary' => $request->input('basic_salary', 1500000.00),
            ]
        );

        return back()->with('success', "Data karyawan {$user->name} ({$nik}) berhasil diperbarui.");
    }

    /**
     * Toggle active/inactive status of an employee.
     */
    public function toggleActive(int $id): RedirectResponse
    {
        $user = User::findOrFail($id);
        $user->is_active = ! $user->is_active;
        $user->save();

        $statusText = $user->is_active ? 'diaktifkan kembali' : 'dinonaktifkan';

        return back()->with('success', "Akun {$user->name} ({$user->nik}) telah {$statusText}.");
    }

    /**
     * Delete an employee and related records permanently.
     */
    public function destroy(int $id): RedirectResponse
    {
        $user = User::findOrFail($id);
        $name = $user->name;
        $nik = $user->nik;

        $user->attendances()->delete();
        $user->shiftSchedules()->delete();
        $user->payrollRecords()->delete();
        $user->employeeProfile()->delete();
        $user->delete();

        return back()->with('success', "Data karyawan {$name} ({$nik}) berhasil dihapus dari sistem.");
    }

    /**
     * Reset employee password to default (namadepan).123.
     */
    public function resetPassword(int $id): RedirectResponse
    {
        $user = User::findOrFail($id);
        $cleanFirst = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', explode(' ', trim($user->name))[0] ?? 'karyawan'));
        $defaultPass = $cleanFirst.'.123';

        $user->password = Hash::make($defaultPass);
        $user->save();

        return back()->with('success', "Kata sandi {$user->name} berhasil di-reset ke default: {$defaultPass}");
    }

    /**
     * Generate next sequential NIK by division.
     */
    protected function generateNextNik(string $division): string
    {
        $prefix = match ($division) {
            'Kasir' => 'KSR',
            'Supervisor' => 'SPV',
            'Driver' => 'DRV',
            default => 'PRD',
        };

        $existingNiks = User::where('nik', 'LIKE', "{$prefix}-%")->pluck('nik');
        $maxNum = 0;
        foreach ($existingNiks as $existingNik) {
            if (preg_match('/-(\d+)$/', $existingNik, $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
        }

        return sprintf('%s-%03d', $prefix, $maxNum + 1);
    }

    /**
     * Generate default username: (namadepan).123
     */
    protected function generateDefaultUsername(string $name, ?int $ignoreUserId = null): string
    {
        $cleanFirst = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', explode(' ', trim($name))[0] ?? 'karyawan'));
        if (empty($cleanFirst)) {
            $cleanFirst = 'karyawan';
        }

        $baseUsername = $cleanFirst.'.123';
        $username = $baseUsername;
        $counter = 1;

        while (User::where('username', $username)->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))->exists()) {
            $username = $cleanFirst.$counter.'.123';
            $counter++;
        }

        return $username;
    }

    /**
     * Normalize employment status label (Tetap / Lama => Tetap, otherwise Baru).
     */
    protected function normalizeEmploymentStatus(?string $status): string
    {
        $val = (string) ($status ?? '');

        return (str_contains($val, 'Tetap') || str_contains($val, 'Lama')) ? 'Tetap' : 'Baru';
    }

    /**
     * Build up to 2 uppercase initials from an employee name.
     */
    protected function formatAvatarInitials(string $name): string
    {
        $words = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        if (! $words) {
            return 'EM';
        }
        if (count($words) >= 2) {
            return strtoupper(mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1));
        }

        return strtoupper(mb_substr($words[0], 0, 2));
    }
}
