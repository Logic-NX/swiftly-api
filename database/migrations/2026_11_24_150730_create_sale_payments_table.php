<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
   public function up(): void
{
    Schema::create('sale_payments', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
        $table->string('method', 30); // pago_movil, punto, biopago, zelle, efectivo_usd, efectivo_bs
        $table->decimal('amount', 12, 2); // Monto en la moneda que pagó
        $table->string('currency', 3)->default('BS'); // BS o USD
        $table->decimal('amount_usd', 12, 2); // Equivalente en USD a la tasa del momento
        $table->string('reference', 100)->nullable();
        $table->string('bank', 80)->nullable();   // Ej: BDV, Banesco, Zelle
        $table->string('sender', 120)->nullable(); // Titular / Memo (Zelle u otros)
        $table->timestamps();
    });
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
    }
};
