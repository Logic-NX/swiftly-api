<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Credit extends Model
{
    protected $fillable = [
        'company_id',
        'customer_id',
        'sale_id',
        'total_usd',
        'paid_usd',
        'balance_usd',
        'status',
        'due_date',
        'notes',
    ];

    protected $casts = [
        'total_usd' => 'float',
        'paid_usd' => 'float',
        'balance_usd' => 'float',
        'due_date' => 'date',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function payments()
    {
        return $this->hasMany(CreditPayment::class)->latest();
    }
}