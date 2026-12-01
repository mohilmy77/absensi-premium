<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollRecord extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'period_month',
        'period_year',
        'days_present',
        'total_points',
        'base_pay',
        'reward_bonus',
        'penalties_total',
        'net_salary',
        'status',
        'adjustments',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_month' => 'integer',
            'period_year' => 'integer',
            'days_present' => 'integer',
            'total_points' => 'integer',
            'base_pay' => 'decimal:2',
            'reward_bonus' => 'decimal:2',
            'penalties_total' => 'decimal:2',
            'net_salary' => 'decimal:2',
            'adjustments' => 'array',
        ];
    }

    /**
     * Get the user that owns the payroll record.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
