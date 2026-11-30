<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashRegister extends Model
{
    protected $fillable = [
        'company_id',
        'user_id',
        'closed_by',
        'status',
        'opened_at',
        'closed_at',
        'opening_usd',
        'opening_bs',
        'expected_usd',
        'expected_bs',
        'counted_usd',
        'counted_bs',
        'difference_usd',
        'difference_bs',
        'totals_by_method',
        'notes',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_usd' => 'float',
        'opening_bs' => 'float',
        'expected_usd' => 'float',
        'expected_bs' => 'float',
        'counted_usd' => 'float',
        'counted_bs' => 'float',
        'difference_usd' => 'float',
        'difference_bs' => 'float',
        'totals_by_method' => 'array',
    ];

    public function opener()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}