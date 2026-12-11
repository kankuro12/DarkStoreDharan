<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Weight-based delivery slabs: "up to max_kg → fee". A null city_id is the system-wide set,
        // used by any city that has no slabs of its own.
        Schema::create('delivery_weight_slabs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('max_kg', 8, 3);
            $table->decimal('fee', 10, 2);
            $table->timestamps();

            $table->unique(['city_id', 'max_kg']);
        });

        Schema::table('cities', function (Blueprint $table) {
            $table->decimal('weight_overflow_per_kg', 10, 2)->nullable()->after('free_delivery_minimum');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('delivery_charge_mode')->nullable()->after('delivery_fee');
            $table->decimal('delivery_weight_kg', 10, 3)->nullable()->after('delivery_charge_mode');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['delivery_charge_mode', 'delivery_weight_kg']);
        });

        Schema::table('cities', function (Blueprint $table) {
            $table->dropColumn('weight_overflow_per_kg');
        });

        Schema::dropIfExists('delivery_weight_slabs');
    }
};
