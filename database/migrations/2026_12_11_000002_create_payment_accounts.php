<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // QR codes and bank accounts customers pay into after ordering (post-payment mode).
        Schema::create('payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('type')->default('qr'); // qr, bank
            $table->string('title');
            $table->string('qr_image')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('branch')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // An account with no cities attached is shown in every city.
        Schema::create('city_payment_account', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_account_id')->constrained()->cascadeOnDelete();
            $table->unique(['city_id', 'payment_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('city_payment_account');
        Schema::dropIfExists('payment_accounts');
    }
};
