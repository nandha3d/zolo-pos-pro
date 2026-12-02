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
        if (! Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $table): void {
                $table->id();
                $table->morphs('tokenable');
                $table->text('name');
                $table->string('token', 64)->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('zolo_schema_versions')) {
            Schema::create('zolo_schema_versions', function (Blueprint $table): void {
                $table->id();
                $table->string('version', 32);
                $table->string('fingerprint', 64);
                $table->string('mode', 32);
                $table->text('notes')->nullable();
                $table->timestamp('applied_at');
            });
        }

        if (! Schema::hasTable('zolo_idempotency_keys')) {
            Schema::create('zolo_idempotency_keys', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('company_id')->default(0);
                $table->unsignedInteger('outlet_id')->default(0);
                $table->string('device_id', 64)->default('web');
                $table->string('action', 191);
                $table->string('operation_id', 128);
                $table->char('payload_hash', 64);
                $table->unsignedSmallInteger('status_code')->default(0);
                $table->longText('response_body')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'outlet_id', 'device_id', 'action', 'operation_id'], 'zolo_idem_scope_uq');
            });
        }

        if (! Schema::hasTable('zolo_outbox_events')) {
            Schema::create('zolo_outbox_events', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('outlet_id')->nullable()->index();
                $table->string('aggregate_type', 64);
                $table->unsignedBigInteger('aggregate_id');
                $table->string('event_type', 96);
                $table->json('payload');
                $table->string('status', 24)->default('pending')->index();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('available_at')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('zolo_payment_webhook_events')) {
            Schema::create('zolo_payment_webhook_events', function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('provider_event_id', 128);
                $table->unsignedInteger('company_id')->nullable()->index();
                $table->unsignedInteger('outlet_id')->nullable();
                $table->string('reference_type', 64)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->decimal('amount', 12, 4)->nullable();
                $table->string('currency', 16)->nullable();
                $table->string('status', 32)->default('processed');
                $table->json('payload');
                $table->timestamp('processed_at');
                $table->timestamps();

                $table->unique(['provider', 'provider_event_id'], 'zolo_webhook_provider_event_uq');
            });
        }

        if (! Schema::hasTable('zolo_print_jobs')) {
            Schema::create('zolo_print_jobs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('outlet_id')->index();
                $table->unsignedBigInteger('sale_id')->nullable()->index();
                $table->unsignedInteger('kitchen_id')->nullable();
                $table->string('job_type', 32);
                $table->unsignedInteger('revision')->default(1);
                $table->unsignedInteger('attempt')->default(1);
                $table->string('event_key', 128)->unique();
                $table->string('status', 24)->default('pending')->index();
                $table->text('reprint_reason')->nullable();
                $table->unsignedInteger('actor_user_id')->nullable();
                $table->json('payload');
                $table->text('error_message')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('zolo_qr_tokens')) {
            Schema::create('zolo_qr_tokens', function (Blueprint $table): void {
                $table->id();
                $table->char('token_hash', 64)->unique();
                $table->string('scope_type', 32);
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('outlet_id')->index();
                $table->unsignedInteger('table_id')->nullable();
                $table->unsignedBigInteger('sale_id')->nullable();
                $table->timestamp('expires_at')->index();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('tbl_users')) {
            DB::statement('ALTER TABLE `tbl_users` MODIFY `password` VARCHAR(255) NULL DEFAULT NULL');

            Schema::table('tbl_users', function (Blueprint $table): void {
                if (! Schema::hasColumn('tbl_users', 'password_algo')) {
                    $table->string('password_algo', 32)->default('legacy_md5')->after('password');
                }
                if (! Schema::hasColumn('tbl_users', 'password_rehashed_at')) {
                    $table->timestamp('password_rehashed_at')->nullable()->after('password_algo');
                }
                if (! Schema::hasColumn('tbl_users', 'login_pin_hash')) {
                    $table->string('login_pin_hash', 255)->nullable()->after('login_pin');
                }
                if (! Schema::hasColumn('tbl_users', 'must_reset_password')) {
                    $table->boolean('must_reset_password')->default(false)->after('login_pin_hash');
                }
                if (! Schema::hasColumn('tbl_users', 'remember_token')) {
                    $table->rememberToken();
                }
            });
        }

        if (Schema::hasTable('tbl_customers')) {
            DB::statement('ALTER TABLE `tbl_customers` MODIFY `password` VARCHAR(255) NULL DEFAULT NULL');
        }

        if (Schema::hasTable('tbl_kitchen_sales')) {
            Schema::table('tbl_kitchen_sales', function (Blueprint $table): void {
                if (! Schema::hasColumn('tbl_kitchen_sales', 'revision')) {
                    $table->unsignedInteger('revision')->default(1);
                }
                if (! Schema::hasColumn('tbl_kitchen_sales', 'client_operation_id')) {
                    $table->string('client_operation_id', 128)->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('tbl_sales')) {
            Schema::table('tbl_sales', function (Blueprint $table): void {
                if (! Schema::hasColumn('tbl_sales', 'revision')) {
                    $table->unsignedInteger('revision')->default(1);
                }
                if (! Schema::hasColumn('tbl_sales', 'client_operation_id')) {
                    $table->string('client_operation_id', 128)->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('tbl_register')) {
            Schema::table('tbl_register', function (Blueprint $table): void {
                if (! Schema::hasColumn('tbl_register', 'revision')) {
                    $table->unsignedInteger('revision')->default(1);
                }
            });
        }

        if (Schema::hasTable('tbl_tables') && ! Schema::hasColumn('tbl_tables', 'table_type')) {
            Schema::table('tbl_tables', function (Blueprint $table): void {
                $table->string('table_type', 50)->nullable();
            });
        }

        if (Schema::hasTable('tbl_holds') && ! Schema::hasColumn('tbl_holds', 'sale_time')) {
            Schema::table('tbl_holds', function (Blueprint $table): void {
                $table->string('sale_time', 50)->nullable();
            });
        }

        if (Schema::hasTable('zolo_schema_versions')) {
            $exists = DB::table('zolo_schema_versions')->where('version', '7.8-laravel13-a03')->exists();
            if (! $exists) {
                DB::table('zolo_schema_versions')->insert([
                    'version' => '7.8-laravel13-a03',
                    'fingerprint' => 'v7.8-additive-a03',
                    'mode' => 'expand',
                    'notes' => 'Expand-only upgrade tables and additive security/concurrency columns.',
                    'applied_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing destructive rollback in production.');
        }

        Schema::dropIfExists('zolo_qr_tokens');
        Schema::dropIfExists('zolo_print_jobs');
        Schema::dropIfExists('zolo_payment_webhook_events');
        Schema::dropIfExists('zolo_outbox_events');
        Schema::dropIfExists('zolo_idempotency_keys');
        Schema::dropIfExists('zolo_schema_versions');
        Schema::dropIfExists('personal_access_tokens');
    }
};
