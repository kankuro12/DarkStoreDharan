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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('city_id')->nullable()->after('warehouse_id')->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('cod_blocked');
            $table->index(['role', 'city_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'city_id']);
            $table->dropForeign(['city_id']);
            $table->dropColumn(['city_id', 'is_active']);
        });
    }
};
