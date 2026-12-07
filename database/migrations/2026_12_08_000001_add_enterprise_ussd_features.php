<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add PIN to users
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'transaction_pin')) {
                $table->string('transaction_pin')->nullable()->after('password');
            }
        });

        // 2. Create Audit Logs
        if (!Schema::hasTable('ussd_logs')) {
            Schema::create('ussd_logs', function (Blueprint $table) {
                $table->id();
                $table->string('session_id')->index();
                $table->string('phone_number');
                $table->string('text_input')->nullable();
                $table->text('response')->nullable();
                $table->string('action')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('transaction_pin');
        });
        Schema::dropIfExists('ussd_logs');
    }
};
