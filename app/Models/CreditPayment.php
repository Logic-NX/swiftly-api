<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreditPayment extends Model
{
    protected $fillable = [
        'credit_id',
        'company_id',
        'user_id',
        'method',
        'amount',
        'currency',
        'exchange_rate',
        'amount_usd',
        'reference',
        'bank',
        'sender',
    ];

    protected $casts = [
        'amount' => 'float',
        'exchange_rate' => 'float',
        'amount_usd' => 'float',
    ];

    public function credit()
    {
        return $this->belongsTo(Credit::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}