<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('platform_users')) {
            Schema::create('platform_users', function (Blueprint $table): void {
                $table->id();
                $table->char('public_id', 36)->unique('zolo_pu_public_id_uq');
                $table->string('email', 191)->unique('zolo_pu_email_uq');
                $table->string('full_name', 120);
                $table->string('password', 255);
                $table->string('status', 30)->default('invited'); // invited, active, suspended, revoked
                $table->boolean('mfa_enforced')->default(true);
                $table->unsignedInteger('failed_attempts')->default(0);
                $table->timestamp('locked_until')->nullable();
                $table->unsignedInteger('session_version')->default(1);
                $table->timestamp('last_login_at')->nullable();
                $table->string('last_login_ip', 45)->nullable();
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('platform_roles')) {
            Schema::create('platform_roles', function (Blueprint $table): void {
                $table->id();
                $table->string('slug', 64)->unique('zolo_pr_slug_uq');
                $table->string('name', 100);
                $table->string('description', 255)->nullable();
                $table->boolean('is_system')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('platform_permissions')) {
            Schema::create('platform_permissions', function (Blueprint $table): void {
                $table->id();
                $table->string('permission_key', 100)->unique('zolo_pp_key_uq');
                $table->string('module_name', 80);
                $table->string('action_name', 80);
                $table->string('description', 255)->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('platform_role_permissions')) {
            Schema::create('platform_role_permissions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('role_id');
                $table->unsignedBigInteger('permission_id');
                $table->timestamp('created_at')->nullable();

                $table->unique(['role_id', 'permission_id'], 'zolo_prp_role_perm_uq');
                $table->foreign('role_id', 'zolo_prp_role_fk')->references('id')->on('platform_roles')->cascadeOnDelete();
                $table->foreign('permission_id', 'zolo_prp_perm_fk')->references('id')->on('platform_permissions')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('platform_role_assignments')) {
            Schema::create('platform_role_assignments', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('platform_user_id');
                $table->unsignedBigInteger('role_id');
                $table->unsignedBigInteger('assigned_by_platform_user_id')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->unique(['platform_user_id', 'role_id'], 'zolo_pra_user_role_uq');
                $table->foreign('platform_user_id', 'zolo_pra_user_fk')->references('id')->on('platform_users')->cascadeOnDelete();
                $table->foreign('role_id', 'zolo_pra_role_fk')->references('id')->on('platform_roles')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('platform_mfa_factors')) {
            Schema::create('platform_mfa_factors', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('platform_user_id');
                $table->string('type', 30)->default('totp'); // totp, webauthn
                $table->string('label', 100)->default('Primary Authenticator');
                $table->text('secret_encrypted');
                $table->string('credential_id', 255)->nullable();
                $table->text('public_key')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->index(['platform_user_id', 'type', 'revoked_at'], 'zolo_pmf_user_type_idx');
                $table->foreign('platform_user_id', 'zolo_pmf_user_fk')->references('id')->on('platform_users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('platform_recovery_codes')) {
            Schema::create('platform_recovery_codes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('platform_user_id');
                $table->string('code_hash', 255);
                $table->timestamp('used_at')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['platform_user_id', 'used_at'], 'zolo_prc_user_used_idx');
                $table->foreign('platform_user_id', 'zolo_prc_user_fk')->references('id')->on('platform_users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('platform_invitations')) {
            Schema::create('platform_invitations', function (Blueprint $table): void {
                $table->id();
                $table->string('email', 191);
                $table->string('full_name', 120);
                $table->unsignedBigInteger('role_id');
                $table->char('token_hash', 64)->unique('zolo_pinv_token_uq');
                $table->unsignedBigInteger('invited_by_platform_user_id')->nullable();
                $table->timestamp('expires_at');
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->index(['email', 'accepted_at', 'revoked_at'], 'zolo_pinv_email_idx');
                $table->foreign('role_id', 'zolo_pinv_role_fk')->references('id')->on('platform_roles')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('platform_action_requests')) {
            Schema::create('platform_action_requests', function (Blueprint $table): void {
                $table->id();
                $table->char('request_uuid', 36)->unique('zolo_par_uuid_uq');
                $table->unsignedBigInteger('requester_id');
                $table->unsignedBigInteger('approver_id')->nullable();
                $table->string('action_type', 80);
                $table->string('target_type', 80);
                $table->string('target_id', 120);
                $table->longText('payload_json');
                $table->char('request_hash', 64);
                $table->string('reason', 500);
                $table->string('idempotency_key', 120)->unique('zolo_par_idem_uq');
                $table->string('state', 30)->default('pending'); // pending, approved, rejected, executed, expired, failed
                $table->timestamp('expires_at');
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('executed_at')->nullable();
                $table->string('result_correlation_id', 64)->nullable();
                $table->text('result_summary')->nullable();
                $table->timestamps();

                $table->index(['state', 'expires_at'], 'zolo_par_state_exp_idx');
                $table->foreign('requester_id', 'zolo_par_requester_fk')->references('id')->on('platform_users')->restrictOnDelete();
                $table->foreign('approver_id', 'zolo_par_approver_fk')->references('id')->on('platform_users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('tenant_support_sessions')) {
            Schema::create('tenant_support_sessions', function (Blueprint $table): void {
                $table->id();
                $table->char('session_uuid', 36)->unique('zolo_tss_uuid_uq');
                $table->integer('company_id');
                $table->integer('outlet_id')->nullable();
                $table->unsignedBigInteger('platform_user_id');
                $table->unsignedBigInteger('approved_by_platform_user_id')->nullable();
                $table->unsignedBigInteger('action_request_id')->nullable();
                $table->string('ticket_reference', 120);
                $table->string('scope', 64)->default('read_only_diagnostics');
                $table->string('reason', 500);
                $table->boolean('tenant_consent_granted')->default(false);
                $table->integer('consent_granted_by_user_id')->nullable();
                $table->timestamp('consent_granted_at')->nullable();
                $table->boolean('emergency_legal_basis')->default(false);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->string('revoked_by_type', 30)->nullable();
                $table->unsignedBigInteger('revoked_by_id')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'revoked_at', 'expires_at'], 'zolo_tss_company_active_idx');
                $table->foreign('company_id', 'zolo_tss_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
                $table->foreign('outlet_id', 'zolo_tss_outlet_fk')->references('id')->on('tbl_outlets')->nullOnDelete();
                $table->foreign('platform_user_id', 'zolo_tss_puser_fk')->references('id')->on('platform_users')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('platform_audit_events')) {
            Schema::create('platform_audit_events', function (Blueprint $table): void {
                $table->id();
                $table->char('event_uuid', 36)->unique('zolo_pae_uuid_uq');
                $table->unsignedBigInteger('actor_platform_user_id')->nullable();
                $table->integer('represented_tenant_user_id')->nullable();
                $table->integer('company_id')->nullable();
                $table->string('action', 120);
                $table->string('target_type', 80)->nullable();
                $table->string('target_id', 120)->nullable();
                $table->longText('before_redacted')->nullable();
                $table->longText('after_redacted')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->string('correlation_id', 64)->nullable();
                $table->timestamp('occurred_at');
                $table->timestamp('created_at')->nullable();

                $table->index(['action', 'occurred_at'], 'zolo_pae_action_time_idx');
                $table->index(['company_id', 'occurred_at'], 'zolo_pae_company_time_idx');
                $table->index('correlation_id', 'zolo_pae_corr_idx');
            });
        }

        if (! Schema::hasTable('tenant_lifecycle_events')) {
            Schema::create('tenant_lifecycle_events', function (Blueprint $table): void {
                $table->id();
                $table->integer('company_id');
                $table->string('from_state', 40);
                $table->string('to_state', 40);
                $table->string('actor_type', 30); // system, tenant_user, platform_user, billing_webhook
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('reason', 500);
                $table->longText('metadata_json')->nullable();
                $table->string('correlation_id', 64)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['company_id', 'created_at'], 'zolo_tle_company_time_idx');
                $table->foreign('company_id', 'zolo_tle_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('platform_feature_flags')) {
            Schema::create('platform_feature_flags', function (Blueprint $table): void {
                $table->id();
                $table->string('flag_key', 100);
                $table->string('scope_type', 20)->default('global'); // global, tenant
                $table->integer('company_id')->nullable();
                $table->string('scope_target_key', 64); // 'global' or 'tenant:<id>'
                $table->string('value_type', 20)->default('boolean'); // boolean, integer, string, json
                $table->text('value_payload');
                $table->string('description', 255)->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->unsignedBigInteger('updated_by_platform_user_id')->nullable();
                $table->timestamps();

                $table->unique(['flag_key', 'scope_target_key'], 'zolo_pff_key_scope_uq');
                $table->foreign('company_id', 'zolo_pff_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('integration_apps')) {
            Schema::create('integration_apps', function (Blueprint $table): void {
                $table->id();
                $table->char('app_uuid', 36)->unique('zolo_ia_uuid_uq');
                $table->string('slug', 100)->unique('zolo_ia_slug_uq');
                $table->string('name', 120);
                $table->string('owner_name', 120);
                $table->string('owner_contact_email', 191);
                $table->string('environment', 20)->default('sandbox'); // sandbox, production
                $table->text('allowed_scopes_json');
                $table->string('webhook_url', 500)->nullable();
                $table->text('webhook_secret_encrypted')->nullable();
                $table->string('status', 30)->default('disabled'); // disabled, sandbox_only, approved, suspended
                $table->integer('sandbox_company_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('integration_installations')) {
            Schema::create('integration_installations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('app_id');
                $table->integer('company_id');
                $table->integer('outlet_id')->nullable();
                $table->unsignedInteger('scope_outlet_key')->default(0);
                $table->text('granted_scopes_json');
                $table->integer('consent_user_id')->nullable();
                $table->timestamp('consented_at')->nullable();
                $table->string('status', 30)->default('active'); // active, revoked
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->unique(['app_id', 'company_id', 'scope_outlet_key'], 'zolo_ii_app_comp_outlet_uq');
                $table->foreign('app_id', 'zolo_ii_app_fk')->references('id')->on('integration_apps')->cascadeOnDelete();
                $table->foreign('company_id', 'zolo_ii_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
                $table->foreign('outlet_id', 'zolo_ii_outlet_fk')->references('id')->on('tbl_outlets')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('integration_credentials')) {
            Schema::create('integration_credentials', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('app_id');
                $table->unsignedBigInteger('installation_id')->nullable();
                $table->string('environment', 20)->default('sandbox'); // sandbox, production
                $table->string('key_prefix', 24);
                $table->char('token_hash', 64)->unique('zolo_ic_token_uq');
                $table->text('scopes_json');
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->index(['app_id', 'environment', 'revoked_at'], 'zolo_ic_app_env_idx');
                $table->foreign('app_id', 'zolo_ic_app_fk')->references('id')->on('integration_apps')->cascadeOnDelete();
                $table->foreign('installation_id', 'zolo_ic_inst_fk')->references('id')->on('integration_installations')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('webhook_delivery_attempts')) {
            Schema::create('webhook_delivery_attempts', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('app_id')->nullable();
                $table->unsignedBigInteger('installation_id')->nullable();
                $table->integer('company_id')->nullable();
                $table->string('event_type', 100);
                $table->string('destination_url', 500);
                $table->char('payload_hash', 64);
                $table->unsignedInteger('attempt_number')->default(1);
                $table->string('status', 30)->default('pending'); // pending, delivered, retrying, dlq
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->string('error_summary', 500)->nullable();
                $table->timestamp('next_retry_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->string('correlation_id', 64)->nullable();
                $table->timestamps();

                $table->index(['status', 'next_retry_at'], 'zolo_wda_status_retry_idx');
                $table->foreign('app_id', 'zolo_wda_app_fk')->references('id')->on('integration_apps')->nullOnDelete();
            });
        }

        $this->seedPlatformRolesAndPermissions();
    }

    public function down(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing destructive rollback in production.');
        }

        Schema::dropIfExists('webhook_delivery_attempts');
        Schema::dropIfExists('integration_credentials');
        Schema::dropIfExists('integration_installations');
        Schema::dropIfExists('integration_apps');
        Schema::dropIfExists('platform_feature_flags');
        Schema::dropIfExists('tenant_lifecycle_events');
        Schema::dropIfExists('platform_audit_events');
        Schema::dropIfExists('tenant_support_sessions');
        Schema::dropIfExists('platform_action_requests');
        Schema::dropIfExists('platform_invitations');
        Schema::dropIfExists('platform_recovery_codes');
        Schema::dropIfExists('platform_mfa_factors');
        Schema::dropIfExists('platform_role_assignments');
        Schema::dropIfExists('platform_role_permissions');
        Schema::dropIfExists('platform_permissions');
        Schema::dropIfExists('platform_roles');
        Schema::dropIfExists('platform_users');
    }

    private function seedPlatformRolesAndPermissions(): void
    {
        $conn = DB::connection($this->getConnection());
        $now = now();

        $permissions = [
            'platform.dashboard.view' => ['Dashboard', 'view', 'View platform health and tenant aggregate metrics'],
            'platform.tenants.view' => ['Tenants', 'view', 'View tenant metadata, counts, and status'],
            'platform.tenants.provision' => ['Tenants', 'provision', 'Provision or initiate tenant onboarding requests'],
            'platform.tenants.lifecycle' => ['Tenants', 'lifecycle', 'Suspend, restrict, or resume tenants with reason'],
            'platform.tenants.delete_request' => ['Tenants', 'delete_request', 'Request approved tenant archive/deletion'],
            'platform.plans.view' => ['Plans', 'view', 'View SaaS plans and published versions'],
            'platform.plans.manage' => ['Plans', 'manage', 'Draft and publish versioned SaaS plans'],
            'platform.billing.view' => ['Billing', 'view', 'View SaaS invoices and provider reconciliation'],
            'platform.billing.adjust' => ['Billing', 'adjust', 'Request manual credit, override, or license extension'],
            'platform.devices.view' => ['Devices', 'view', 'Inspect POS device registrations and lease metadata'],
            'platform.devices.revoke' => ['Devices', 'revoke', 'Revoke compromised or decommissioned devices'],
            'platform.integrations.view' => ['Integrations', 'view', 'View integration app metadata and health'],
            'platform.integrations.manage' => ['Integrations', 'manage', 'Manage integration app registrations and scopes'],
            'platform.support.view' => ['Support', 'view', 'View support session requests and active scopes'],
            'platform.support.request' => ['Support', 'request', 'Request ticket-bound tenant support access'],
            'platform.support.execute' => ['Support', 'execute', 'Use an approved active support session'],
            'platform.audit.view' => ['Audit', 'view', 'Search and export redacted platform audit logs'],
            'platform.system.view' => ['System', 'view', 'View sanitized system health, queues, and releases'],
            'platform.system.flags' => ['System', 'flags', 'Manage platform feature flags and kill switches'],
            'platform.access.view' => ['Access', 'view', 'View platform users, roles, and invitations'],
            'platform.access.manage' => ['Access', 'manage', 'Invite platform staff, assign roles, reset MFA'],
            'platform.approvals.approve' => ['Approvals', 'approve', 'Approve sensitive two-person control-plane actions'],
        ];

        $permIds = [];
        foreach ($permissions as $key => [$module, $action, $desc]) {
            $existingId = $conn->table('platform_permissions')->where('permission_key', $key)->value('id');
            if ($existingId === null) {
                $permIds[$key] = (int) $conn->table('platform_permissions')->insertGetId([
                    'permission_key' => $key,
                    'module_name' => $module,
                    'action_name' => $action,
                    'description' => $desc,
                    'created_at' => $now,
                ]);
            } else {
                $permIds[$key] = (int) $existingId;
            }
        }

        $roles = [
            'platform_owner' => [
                'Platform Owner',
                'Full policy, security, access, and approval authority',
                array_keys($permissions),
            ],
            'operations' => [
                'Platform Operations',
                'Tenant lifecycle, provisioning, devices, and operational workflows',
                [
                    'platform.dashboard.view', 'platform.tenants.view', 'platform.tenants.provision',
                    'platform.tenants.lifecycle', 'platform.tenants.delete_request',
                    'platform.plans.view', 'platform.devices.view', 'platform.devices.revoke',
                    'platform.support.view', 'platform.support.request', 'platform.system.view',
                    'platform.approvals.approve',
                ],
            ],
            'billing' => [
                'Platform Billing',
                'Plans, SaaS invoices, provider reconciliation, and adjustment requests',
                [
                    'platform.dashboard.view', 'platform.tenants.view', 'platform.plans.view',
                    'platform.plans.manage', 'platform.billing.view', 'platform.billing.adjust',
                    'platform.approvals.approve',
                ],
            ],
            'support' => [
                'Platform Support',
                'Ticket-scoped tenant diagnostics with consent and approval',
                [
                    'platform.dashboard.view', 'platform.tenants.view', 'platform.devices.view',
                    'platform.support.view', 'platform.support.request', 'platform.support.execute',
                    'platform.system.view',
                ],
            ],
            'security_auditor' => [
                'Security Auditor',
                'Read-only audit, compliance, and security inspection',
                [
                    'platform.dashboard.view', 'platform.tenants.view', 'platform.audit.view',
                    'platform.system.view', 'platform.access.view', 'platform.support.view',
                ],
            ],
            'engineer' => [
                'Platform Engineer',
                'Sanitized release diagnostics, webhooks, and system health',
                [
                    'platform.dashboard.view', 'platform.system.view', 'platform.integrations.view',
                    'platform.devices.view',
                ],
            ],
            'integration_manager' => [
                'Integration Manager',
                'Partner app registrations, scopes, and sandbox lifecycle',
                [
                    'platform.dashboard.view', 'platform.integrations.view', 'platform.integrations.manage',
                    'platform.system.view',
                ],
            ],
        ];

        foreach ($roles as $slug => [$name, $desc, $grantedKeys]) {
            $roleId = $conn->table('platform_roles')->where('slug', $slug)->value('id');
            if ($roleId === null) {
                $roleId = (int) $conn->table('platform_roles')->insertGetId([
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $desc,
                    'is_system' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $roleId = (int) $roleId;
            }

            foreach ($grantedKeys as $permKey) {
                $conn->table('platform_role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permIds[$permKey],
                    'created_at' => $now,
                ]);
            }
        }
    }
};
