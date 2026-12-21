<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('providers')) {
            Schema::create('providers', function (Blueprint $table) {
                $table->string('cid', 64)->primary();
                $table->string('provider_name', 128);
                $table->string('host', 255);
                $table->integer('port');
                $table->string('username', 128);
                $table->string('systype', 64)->default('');
                $table->string('bind_mode', 32)->default('transceiver');
                $table->string('default_sender_id', 32)->default('');
                $table->string('password_enc', 512)->default('');
                $table->string('smpp_version', 16)->default('3.4');
                $table->integer('submit_throughput')->default(10);
                $table->integer('bind_timeout')->default(30);
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();
            });
        }

        if (!Schema::hasTable('sms_messages')) {
            Schema::create('sms_messages', function (Blueprint $table) {
                $table->id();
                $table->string('message_id', 128)->nullable()->index('idx_sms_msgid');
                $table->string('cid', 64)->index('idx_sms_cid');
                $table->string('sender_id', 32);
                $table->string('recipient', 32);
                $table->text('content');
                $table->string('submit_status', 32);
                $table->text('submit_response')->nullable();
                $table->dateTime('submitted_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('dlr_events')) {
            Schema::create('dlr_events', function (Blueprint $table) {
                $table->id();
                $table->string('message_id', 128)->nullable()->index('idx_dlr_msgid');
                $table->string('recipient', 32)->nullable();
                $table->string('delivery_status', 32)->nullable();
                $table->string('error_code', 32)->nullable();
                $table->text('raw_payload')->nullable();
                $table->string('submitted_at', 64)->nullable();
                $table->string('delivered_at', 64)->nullable();
                $table->dateTime('created_at')->useCurrent();
            });
        }

        if (!Schema::hasTable('smpp_pdu_logs')) {
            Schema::create('smpp_pdu_logs', function (Blueprint $table) {
                $table->id();
                $table->string('cid', 64)->index('idx_pdu_cid');
                $table->string('direction', 16);
                $table->string('command', 64)->index('idx_pdu_cmd');
                $table->string('sequence_number', 32)->default('');
                $table->string('command_status', 64)->default('');
                $table->json('payload_json');
                $table->text('raw_hex')->nullable();
                $table->dateTime('event_time')->useCurrent()->index('idx_pdu_time');
                $table->string('log_fingerprint', 64)->nullable()->unique();
            });
        }

        if (!Schema::hasTable('pdu_sync_state')) {
            Schema::create('pdu_sync_state', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->dateTime('last_synced_at');
            });
            DB::table('pdu_sync_state')->insertOrIgnore([
                'id' => 1,
                'last_synced_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pdu_sync_state');
        Schema::dropIfExists('smpp_pdu_logs');
        Schema::dropIfExists('dlr_events');
        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('providers');
    }
};
