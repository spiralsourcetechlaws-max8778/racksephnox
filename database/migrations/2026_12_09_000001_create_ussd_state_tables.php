<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── 1. ussd_sessions ──
        // One row per AT session. Context persists across dropped connections.
        if (!Schema::hasTable('ussd_sessions')) {
            Schema::create('ussd_sessions', function (Blueprint $table) {
                $table->id();
                $table->string('session_id')->unique();
                $table->string('phone_number')->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('flow', 32)->nullable();    // register|balance|deposit|withdraw|invest
                $table->string('state', 64)->nullable();   // flow-specific state name
                $table->json('context')->nullable();       // accumulated inputs
                $table->string('phone_hash', 64)->nullable(); // hijack guard (HMAC of phone)
                $table->timestamp('locked_until')->nullable(); // DB-level operation lock
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('last_activity_at')->nullable();
                $table->string('result', 16)->nullable();  // completed|abandoned|error
                $table->timestamps();

                $table->index(['phone_number', 'last_activity_at'], 'ussd_sessions_phone_activity_idx');
                $table->index(['user_id', 'result'], 'ussd_sessions_user_result_idx');
            });
        }

        // ── 2. ussd_operations ──
        // Idempotency ledger for every financial op triggered via USSD.
        if (!Schema::hasTable('ussd_operations')) {
            Schema::create('ussd_operations', function (Blueprint $table) {
                $table->id();
                $table->string('idempotency_key', 128)->unique();
                $table->string('session_id')->index();
                $table->string('operation_type', 32);        // deposit|withdraw|invest
                $table->unsignedBigInteger('user_id')->index();
                $table->decimal('amount', 15, 2)->nullable();
                $table->json('result_payload')->nullable();
                $table->string('status', 16);                // pending|completed|failed
                $table->string('error_code', 64)->nullable();
                $table->timestamps();

                $table->index(['user_id', 'operation_type', 'status'], 'ussd_ops_user_type_status_idx');
            });
        }

        // ── 3. ussd_pin_failures ──
        // Rolling window of failed PIN attempts per phone (rate limit).
        if (!Schema::hasTable('ussd_pin_failures')) {
            Schema::create('ussd_pin_failures', function (Blueprint $table) {
                $table->id();
                $table->string('phone_number')->index();
                $table->timestamp('attempted_at')->index();
            });
        }

        // ── 4. Extend ussd_logs ──
        // Add flow, duration_ms, result, error_code — one column at a time.
        if (!Schema::hasColumn('ussd_logs', 'flow')) {
            Schema::table('ussd_logs', function (Blueprint $table) {
                $table->string('flow', 32)->nullable()->after('action');
            });
        }
        if (!Schema::hasColumn('ussd_logs', 'duration_ms')) {
            Schema::table('ussd_logs', function (Blueprint $table) {
                $table->unsignedInteger('duration_ms')->nullable()->after('flow');
            });
        }
        if (!Schema::hasColumn('ussd_logs', 'result')) {
            Schema::table('ussd_logs', function (Blueprint $table) {
                $table->string('result', 16)->nullable()->after('duration_ms');
            });
        }
        if (!Schema::hasColumn('ussd_logs', 'error_code')) {
            Schema::table('ussd_logs', function (Blueprint $table) {
                $table->string('error_code', 64)->nullable()->after('result');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ussd_pin_failures');
        Schema::dropIfExists('ussd_operations');
        Schema::dropIfExists('ussd_sessions');

        foreach (['error_code', 'result', 'duration_ms', 'flow'] as $col) {
            if (Schema::hasColumn('ussd_logs', $col)) {
                Schema::table('ussd_logs', function (Blueprint $table) use ($col) {
                    $table->dropColumn($col);
                });
            }
        }
    }
};
