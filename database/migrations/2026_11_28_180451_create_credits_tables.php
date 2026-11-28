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
        Schema::create('credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->decimal('total_usd', 12, 2);
            $table->decimal('paid_usd', 12, 2)->default(0);
            $table->decimal('balance_usd', 12, 2);
            $table->string('status', 20)->default('pending'); // pending, partial, paid
            $table->date('due_date')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index('customer_id');
        });

        Schema::create('credit_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('method', 30);
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('BS'); // BS o USD
            $table->decimal('exchange_rate', 12, 2);
            $table->decimal('amount_usd', 12, 2);
            $table->string('reference', 100)->nullable();
            $table->string('bank', 80)->nullable();
            $table->string('sender', 120)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'credit_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_payments');
        Schema::dropIfExists('credits');
    }
};