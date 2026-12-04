<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Ampliar tabla companies
        Schema::table('companies', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('document_id');
            $table->string('address')->nullable()->after('phone');
            $table->boolean('is_active')->default(true)->after('allow_manual_prices');
        });

        // 2. En PostgreSQL, quitar el CHECK del enum 'role' y pasarlo a VARCHAR(30)
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
        DB::statement("ALTER TABLE users ALTER COLUMN role TYPE VARCHAR(30) USING role::VARCHAR");
        DB::statement("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'cashier'");

        // 3. Permitir company_id nullable para la cuenta super_admin (Master)
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['phone', 'address', 'is_active']);
        });
    }
};