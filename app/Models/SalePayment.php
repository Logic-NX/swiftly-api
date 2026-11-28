<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalePayment extends Model
{
    protected $fillable = [
        'sale_id',
        'method',
        'amount',
        'currency',
        'amount_usd',
        'reference',
        'bank',
        'sender',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }
}