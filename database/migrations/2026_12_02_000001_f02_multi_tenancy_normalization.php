<?php

use App\Domain\Identity\Services\TenantBackfillService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (Schema::hasTable('tbl_companies')) {
            Schema::table('tbl_companies', function (Blueprint $table): void {
                if (! Schema::hasColumn('tbl_companies', 'public_id')) {
                    $table->char('public_id', 36)->nullable()->after('id');
                }
                if (! Schema::hasColumn('tbl_companies', 'slug')) {
                    $table->string('slug', 120)->nullable()->after('public_id');
                }
                if (! Schema::hasColumn('tbl_companies', 'lifecycle_status')) {
                    $table->string('lifecycle_status', 32)->default('active')->after('is_active');
                }
                if (! Schema::hasColumn('tbl_companies', 'timezone')) {
                    $table->string('timezone', 64)->nullable()->after('zone_name');
                }
                if (! Schema::hasColumn('tbl_companies', 'currency_code')) {
                    $table->string('currency_code', 16)->nullable()->after('currency');
                }
                if (! Schema::hasColumn('tbl_companies', 'activated_at')) {
                    $table->timestamp('activated_at')->nullable();
                }
                if (! Schema::hasColumn('tbl_companies', 'suspended_at')) {
                    $table->timestamp('suspended_at')->nullable();
                }
                if (! Schema::hasColumn('tbl_companies', 'archived_at')) {
                    $table->timestamp('archived_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('tbl_outlets')) {
            Schema::table('tbl_outlets', function (Blueprint $table): void {
                if (! Schema::hasColumn('tbl_outlets', 'public_id')) {
                    $table->char('public_id', 36)->nullable()->after('id');
                }
                if (! Schema::hasColumn('tbl_outlets', 'status')) {
                    $table->string('status', 32)->default('active')->after('active_status');
                }
            });

            $this->ensureUniqueIndex('tbl_outlets', 'zolo_outlets_company_id_id_uq', ['company_id', 'id']);
        }

        if (! Schema::hasTable('tenant_roles')) {
            Schema::create('tenant_roles', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->integer('company_id')->index();
                $table->integer('legacy_role_id')->nullable()->index();
                $table->string('name', 120);
                $table->string('slug', 120);
                $table->boolean('is_system')->default(false);
                $table->unsignedInteger('grant_ceiling_version')->default(1);
                $table->string('del_status', 20)->default('Live');
                $table->timestamps();

                $table->unique(['company_id', 'slug'], 'zolo_tenant_roles_company_slug_uq');
                $table->unique(['company_id', 'id'], 'zolo_tenant_roles_company_id_uq');
                $table->foreign('company_id', 'zolo_tenant_roles_company_fk')
                    ->references('id')->on('tbl_companies')->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('tenant_permissions')) {
            Schema::create('tenant_permissions', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->string('permission_key', 120)->unique('zolo_tenant_perms_key_uq');
                $table->string('module_name', 100);
                $table->string('action_name', 100);
                $table->integer('legacy_parent_id')->nullable()->index();
                $table->integer('legacy_child_id')->nullable()->index();
                $table->unsignedInteger('catalog_version')->default(1);
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('tenant_role_permissions')) {
            Schema::create('tenant_role_permissions', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->integer('company_id');
                $table->unsignedBigInteger('role_id');
                $table->unsignedBigInteger('permission_id');
                $table->timestamp('created_at')->nullable();

                $table->unique(['company_id', 'role_id', 'permission_id'], 'zolo_trp_company_role_perm_uq');
                $table->foreign(['company_id', 'role_id'], 'zolo_trp_role_fk')
                    ->references(['company_id', 'id'])->on('tenant_roles')->onDelete('cascade');
                $table->foreign('permission_id', 'zolo_trp_perm_fk')
                    ->references('id')->on('tenant_permissions')->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('tenant_memberships')) {
            Schema::create('tenant_memberships', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->integer('company_id');
                $table->integer('user_id');
                $table->unsignedBigInteger('role_id')->nullable();
                $table->boolean('is_owner')->default(false);
                $table->string('state', 32)->default('active')->index();
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
                $table->timestamp('revoked_at')->nullable();

                $table->unique(['company_id', 'user_id'], 'zolo_tm_company_user_uq');
                $table->unique(['company_id', 'id'], 'zolo_tm_company_id_uq');
                $table->foreign('company_id', 'zolo_tm_company_fk')
                    ->references('id')->on('tbl_companies')->onDelete('cascade');
                $table->foreign('user_id', 'zolo_tm_user_fk')
                    ->references('id')->on('tbl_users')->onDelete('cascade');
                $table->foreign(['company_id', 'role_id'], 'zolo_tm_role_fk')
                    ->references(['company_id', 'id'])->on('tenant_roles')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('tenant_membership_outlets')) {
            Schema::create('tenant_membership_outlets', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->integer('company_id');
                $table->unsignedBigInteger('membership_id');
                $table->integer('outlet_id');
                $table->timestamp('created_at')->nullable();

                $table->unique(['company_id', 'membership_id', 'outlet_id'], 'zolo_tmo_company_mem_outlet_uq');
                $table->foreign(['company_id', 'membership_id'], 'zolo_tmo_membership_fk')
                    ->references(['company_id', 'id'])->on('tenant_memberships')->onDelete('cascade');
                $table->foreign(['company_id', 'outlet_id'], 'zolo_tmo_outlet_fk')
                    ->references(['company_id', 'id'])->on('tbl_outlets')->onDelete('cascade');
            });
        }

        app(TenantBackfillService::class)->backfill($this->getConnection());

        if (Schema::hasTable('tbl_companies')) {
            $this->ensureUniqueIndex('tbl_companies', 'zolo_companies_public_id_uq', ['public_id']);
            $this->ensureUniqueIndex('tbl_companies', 'zolo_companies_slug_uq', ['slug']);
        }
        if (Schema::hasTable('tbl_outlets')) {
            $this->ensureUniqueIndex('tbl_outlets', 'zolo_outlets_public_id_uq', ['public_id']);
        }
    }

    public function down(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing destructive rollback in production.');
        }

        Schema::dropIfExists('tenant_membership_outlets');
        Schema::dropIfExists('tenant_memberships');
        Schema::dropIfExists('tenant_role_permissions');
        Schema::dropIfExists('tenant_permissions');
        Schema::dropIfExists('tenant_roles');
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function ensureUniqueIndex(string $table, string $indexName, array $columns): void
    {
        $dbName = DB::getDatabaseName();
        $exists = DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', $dbName)
            ->where('TABLE_NAME', $table)
            ->where('INDEX_NAME', $indexName)
            ->exists();

        if (! $exists) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName): void {
                $blueprint->unique($columns, $indexName);
            });
        }
    }
};
