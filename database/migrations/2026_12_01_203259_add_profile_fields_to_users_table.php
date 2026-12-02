<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
   public function up(): void
{
    Schema::table('users', function (Blueprint $table) {
        $table->string('last_name')->nullable()->after('name');
        $table->string('document_id', 30)->nullable()->after('email');
        $table->string('phone', 30)->nullable()->after('document_id');
        $table->string('address')->nullable()->after('phone');
        $table->string('avatar', 50)->nullable()->after('address');
    });
}

public function down(): void
{
    Schema::table('users', function (Blueprint $table) {
        $table->dropColumn(['last_name', 'document_id', 'phone', 'address', 'avatar']);
    });
}
};
