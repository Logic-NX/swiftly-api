<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete(); // Quien abrió la caja
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete(); // Quien la cerró

            $table->string('status', 20)->default('open'); // 'open' | 'closed'
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();

            // Fondo inicial (sencillo en caja al abrir)
            $table->decimal('opening_usd', 12, 2)->default(0);
            $table->decimal('opening_bs', 12, 2)->default(0);

            // Efectivo esperado al cerrar (fondo inicial + ventas efectivo + abonos efectivo)
            $table->decimal('expected_usd', 12, 2)->default(0);
            $table->decimal('expected_bs', 12, 2)->default(0);

            // Efectivo físico contado por el cajero al cerrar
            $table->decimal('counted_usd', 12, 2)->nullable();
            $table->decimal('counted_bs', 12, 2)->nullable();

            // Diferencia (counted - expected: positivo = sobra, negativo = falta)
            $table->decimal('difference_usd', 12, 2)->nullable();
            $table->decimal('difference_bs', 12, 2)->nullable();

            // Resumen congelado de todos los métodos de pago del turno (Pago Móvil, Punto, Zelle, etc.)
            $table->json('totals_by_method')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_registers');
    }
};