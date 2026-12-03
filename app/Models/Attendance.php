<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Attendance extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'schedule_id',
        'date',
        'time_in',
        'time_out',
        'photo_in',
        'photo_out',
        'lat_in',
        'long_in',
        'lat_out',
        'long_out',
        'distance_in',
        'distance_out',
        'status',
        'status_note',
        'late_minutes',
        'points_earned',
        'penalty_amount',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'lat_in' => 'decimal:8',
            'long_in' => 'decimal:8',
            'lat_out' => 'decimal:8',
            'long_out' => 'decimal:8',
            'distance_in' => 'decimal:2',
            'distance_out' => 'decimal:2',
            'late_minutes' => 'integer',
            'points_earned' => 'integer',
            'penalty_amount' => 'decimal:2',
        ];
    }

    /**
     * Get the user that owns the attendance.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the schedule associated with the attendance.
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ShiftSchedule::class, 'schedule_id');
    }

    /**
     * Resolve a stored relative photo path (or legacy /storage/ prefixed path) to a public URL.
     */
    protected function resolvePhotoUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        // Normalize legacy paths accidentally saved with a leading '/storage/' prefix
        $normalized = ltrim((string) preg_replace('#^/?storage/#', '', $path), '/');

        return Storage::url($normalized);
    }

    /**
     * Accessor for public URL of photo_in.
     */
    protected function photoInUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->resolvePhotoUrl($this->photo_in)
        );
    }

    /**
     * Accessor for public URL of photo_out.
     */
    protected function photoOutUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->resolvePhotoUrl($this->photo_out)
        );
    }
}
