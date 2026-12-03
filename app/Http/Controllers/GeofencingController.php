<?php

namespace App\Http\Controllers;

use App\Models\FactorySetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GeofencingController extends Controller
{
    /**
     * Display factory geofencing setting view.
     */
    public function index(): Response
    {
        $factory = FactorySetting::current();

        return Inertia::render('Admin/Geofencing', [
            'factory' => [
                'name' => $factory->factory_name,
                'lat' => (float) $factory->latitude,
                'lng' => (float) $factory->longitude,
                'radius' => (int) $factory->radius_meters,
                'shift1_start_time' => substr($factory->shift1_start_time ?? '08:00', 0, 5),
                'shift1_end_time' => substr($factory->shift1_end_time ?? '17:00', 0, 5),
                'shift2_start_time' => substr($factory->shift2_start_time ?? '16:00', 0, 5),
                'shift2_end_time' => substr($factory->shift2_end_time ?? '00:00', 0, 5),
                'shift3_start_time' => substr($factory->shift3_start_time ?? '00:00', 0, 5),
                'shift3_end_time' => substr($factory->shift3_end_time ?? '08:00', 0, 5),
                'checkin_early_minutes' => (int) ($factory->checkin_early_minutes ?? 30),
                'checkin_late_minutes' => (int) ($factory->checkin_late_minutes ?? 60),
                'checkout_early_minutes' => (int) ($factory->checkout_early_minutes ?? 30),
                'checkout_late_minutes' => (int) ($factory->checkout_late_minutes ?? 60),
                'ontime_tolerance_minutes' => (int) ($factory->ontime_tolerance_minutes ?? 0),
                'late_tier1_max_minutes' => (int) ($factory->late_tier1_max_minutes ?? 15),
                'late_tier2_max_minutes' => (int) ($factory->late_tier2_max_minutes ?? 30),
                'late_tier3_max_minutes' => (int) ($factory->late_tier3_max_minutes ?? 60),
                'late_penalty_amount' => (float) ($factory->late_penalty_amount ?? 25000),
                'ontime_points' => (int) ($factory->ontime_points ?? 30),
                'late_tier1_points' => (int) ($factory->late_tier1_points ?? 20),
                'late_tier2_points' => (int) ($factory->late_tier2_points ?? 10),
                'late_tier3_points' => (int) ($factory->late_tier3_points ?? 0),
                'late_penalty_points' => (int) ($factory->late_penalty_points ?? 0),
                'alpa_penalty_amount' => (float) ($factory->alpa_penalty_amount ?? 100000),
                'izin_no_attachment_penalty' => (float) ($factory->izin_no_attachment_penalty ?? 50000),
                'sakit_no_attachment_penalty' => (float) ($factory->sakit_no_attachment_penalty ?? 50000),
                'izin_sakit_with_attachment_penalty' => (float) ($factory->izin_sakit_with_attachment_penalty ?? 0),
            ],
        ]);
    }

    /**
     * Update factory geofencing coordinates, radius, 3 shifts operational hours, and minute limits.
     */
    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'factory_name' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'min:10', 'max:5000'],
            'shift1_start_time' => ['required', 'string'],
            'shift1_end_time' => ['required', 'string'],
            'shift2_start_time' => ['required', 'string'],
            'shift2_end_time' => ['required', 'string'],
            'shift3_start_time' => ['required', 'string'],
            'shift3_end_time' => ['required', 'string'],
            'checkin_early_minutes' => ['required', 'integer', 'min:0', 'max:360'],
            'checkin_late_minutes' => ['required', 'integer', 'min:0', 'max:360'],
            'checkout_early_minutes' => ['required', 'integer', 'min:0', 'max:360'],
            'checkout_late_minutes' => ['required', 'integer', 'min:0', 'max:360'],
            'ontime_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'late_tier1_max_minutes' => ['required', 'integer', 'min:1', 'max:240', 'gt:ontime_tolerance_minutes'],
            'late_tier2_max_minutes' => ['required', 'integer', 'min:1', 'max:360', 'gt:late_tier1_max_minutes'],
            'late_tier3_max_minutes' => ['required', 'integer', 'min:1', 'max:480', 'gte:late_tier2_max_minutes'],
            'late_penalty_amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'ontime_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'late_tier1_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'late_tier2_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'late_tier3_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'late_penalty_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'alpa_penalty_amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'izin_no_attachment_penalty' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'sakit_no_attachment_penalty' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'izin_sakit_with_attachment_penalty' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $factory = FactorySetting::current();
        $factory->update([
            'factory_name' => $request->input('factory_name', $factory->factory_name),
            'latitude' => $request->input('latitude'),
            'longitude' => $request->input('longitude'),
            'radius_meters' => $request->input('radius_meters'),
            'shift1_start_time' => $request->input('shift1_start_time'),
            'shift1_end_time' => $request->input('shift1_end_time'),
            'shift2_start_time' => $request->input('shift2_start_time'),
            'shift2_end_time' => $request->input('shift2_end_time'),
            'shift3_start_time' => $request->input('shift3_start_time'),
            'shift3_end_time' => $request->input('shift3_end_time'),
            'checkin_early_minutes' => (int) $request->input('checkin_early_minutes'),
            'checkin_late_minutes' => (int) $request->input('checkin_late_minutes'),
            'checkout_early_minutes' => (int) $request->input('checkout_early_minutes'),
            'checkout_late_minutes' => (int) $request->input('checkout_late_minutes'),
            'ontime_tolerance_minutes' => (int) $request->input('ontime_tolerance_minutes'),
            'late_tier1_max_minutes' => (int) $request->input('late_tier1_max_minutes'),
            'late_tier2_max_minutes' => (int) $request->input('late_tier2_max_minutes'),
            'late_tier3_max_minutes' => (int) $request->input('late_tier3_max_minutes'),
            'late_penalty_amount' => (float) $request->input('late_penalty_amount'),
            'ontime_points' => (int) $request->input('ontime_points'),
            'late_tier1_points' => (int) $request->input('late_tier1_points'),
            'late_tier2_points' => (int) $request->input('late_tier2_points'),
            'late_tier3_points' => (int) $request->input('late_tier3_points'),
            'late_penalty_points' => (int) $request->input('late_penalty_points'),
            'alpa_penalty_amount' => (float) $request->input('alpa_penalty_amount'),
            'izin_no_attachment_penalty' => (float) $request->input('izin_no_attachment_penalty'),
            'sakit_no_attachment_penalty' => (float) $request->input('sakit_no_attachment_penalty'),
            'izin_sakit_with_attachment_penalty' => (float) $request->input('izin_sakit_with_attachment_penalty'),
        ]);

        return back()->with('success', 'Pengaturan 3 shift jam operasional & batas presensi berhasil diperbarui.');
    }
}
