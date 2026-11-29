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
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('whatsapp_phone_verified_at')->nullable();
            $table->string('whatsapp_verified_phone', 12)->nullable();
            $table->string('whatsapp_otp_phone', 12)->nullable();
            $table->string('whatsapp_otp_hash')->nullable();
            $table->timestamp('whatsapp_otp_expires_at')->nullable();
            $table->timestamp('whatsapp_otp_sent_at')->nullable();
            $table->unsignedTinyInteger('whatsapp_otp_attempts')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn([
                'whatsapp_phone_verified_at', 'whatsapp_verified_phone', 'whatsapp_otp_phone',
                'whatsapp_otp_hash', 'whatsapp_otp_expires_at', 'whatsapp_otp_sent_at', 'whatsapp_otp_attempts',
            ]);
        });
    }
};
