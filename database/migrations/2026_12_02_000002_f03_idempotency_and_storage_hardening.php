<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (Schema::hasTable('zolo_idempotency_keys')) {
            Schema::table('zolo_idempotency_keys', function (Blueprint $table): void {
                if (! Schema::hasColumn('zolo_idempotency_keys', 'principal_key')) {
                    $table->string('principal_key', 64)->default('anon')->after('outlet_id');
                }
                if (! Schema::hasColumn('zolo_idempotency_keys', 'locked_until')) {
                    $table->timestamp('locked_until')->nullable()->after('payload_hash');
                }
            });

            $dbName = DB::getDatabaseName();
            $oldExists = DB::table('information_schema.STATISTICS')
                ->where('TABLE_SCHEMA', $dbName)
                ->where('TABLE_NAME', 'zolo_idempotency_keys')
                ->where('INDEX_NAME', 'zolo_idem_scope_uq')
                ->exists();
            if ($oldExists) {
                Schema::table('zolo_idempotency_keys', function (Blueprint $table): void {
                    $table->dropUnique('zolo_idem_scope_uq');
                });
            }

            $newExists = DB::table('information_schema.STATISTICS')
                ->where('TABLE_SCHEMA', $dbName)
                ->where('TABLE_NAME', 'zolo_idempotency_keys')
                ->where('INDEX_NAME', 'zolo_idem_principal_scope_uq')
                ->exists();
            if (! $newExists) {
                Schema::table('zolo_idempotency_keys', function (Blueprint $table): void {
                    $table->unique(
                        ['company_id', 'outlet_id', 'principal_key', 'device_id', 'action', 'operation_id'],
                        'zolo_idem_principal_scope_uq'
                    );
                });
            }
        }

        if (Schema::hasTable('zolo_outbox_events')) {
            Schema::table('zolo_outbox_events', function (Blueprint $table): void {
                if (! Schema::hasColumn('zolo_outbox_events', 'correlation_id')) {
                    $table->string('correlation_id', 64)->nullable()->after('event_type');
                }
                if (! Schema::hasColumn('zolo_outbox_events', 'actor_user_id')) {
                    $table->integer('actor_user_id')->nullable()->after('correlation_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing destructive rollback in production.');
        }
    }
};
