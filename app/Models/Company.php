<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    protected $fillable = [
        'name',
        'document_id',
        'phone',
        'address',
        'current_exchange_rate',
        'allow_manual_prices',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'current_exchange_rate' => 'float',
            'allow_manual_prices'   => 'boolean',
            'is_active'             => 'boolean',
        ];
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }
}