<?php

use App\Domain\Billing\Services\SaasPlanBackfillService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('saas_plans')) {
            Schema::create('saas_plans', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 64)->unique('zolo_sp_code_uq');
                $table->string('name', 120);
                $table->integer('legacy_pricing_plan_id')->nullable();
                $table->string('description', 500)->nullable();
                $table->string('status', 30)->default('active'); // draft, active, retired
                $table->boolean('is_public')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('saas_plan_versions')) {
            Schema::create('saas_plan_versions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('plan_id');
                $table->unsignedInteger('version_number');
                $table->string('state', 30)->default('draft'); // draft, published, retired
                $table->char('currency_code', 3)->default('USD');
                $table->string('billing_interval', 20)->default('monthly'); // monthly, yearly, trial
                $table->unsignedBigInteger('price_minor')->default(0);
                $table->unsignedInteger('trial_days')->default(14);
                $table->timestamp('effective_from')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->unique(['plan_id', 'version_number'], 'zolo_spv_plan_ver_uq');
                $table->foreign('plan_id', 'zolo_spv_plan_fk')->references('id')->on('saas_plans')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('saas_plan_entitlements')) {
            Schema::create('saas_plan_entitlements', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('plan_version_id');
                $table->string('entitlement_key', 80);
                $table->string('value_type', 20)->default('limit'); // boolean, limit, unlimited
                $table->boolean('bool_value')->nullable();
                $table->unsignedBigInteger('limit_value')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->unique(['plan_version_id', 'entitlement_key'], 'zolo_spe_ver_key_uq');
                $table->foreign('plan_version_id', 'zolo_spe_ver_fk')->references('id')->on('saas_plan_versions')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('saas_subscriptions')) {
            Schema::create('saas_subscriptions', function (Blueprint $table): void {
                $table->id();
                $table->char('subscription_uuid', 36)->unique('zolo_ss_uuid_uq');
                $table->integer('company_id')->unique('zolo_ss_company_uq');
                $table->unsignedBigInteger('plan_version_id');
                $table->unsignedBigInteger('pending_plan_version_id')->nullable();
                $table->string('status', 40)->default('trial');
                $table->unsignedInteger('entitlement_revision')->default(1);
                $table->timestamp('trial_ends_at')->nullable();
                $table->timestamp('current_period_start')->nullable();
                $table->timestamp('current_period_end')->nullable();
                $table->timestamp('grace_ends_at')->nullable();
                $table->timestamp('restricted_at')->nullable();
                $table->string('restriction_reason', 255)->nullable();
                $table->string('provider', 40)->nullable();
                $table->string('provider_subscription_ref', 120)->nullable();
                $table->timestamp('canceled_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'current_period_end'], 'zolo_ss_status_end_idx');
                $table->foreign('company_id', 'zolo_ss_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
                $table->foreign('plan_version_id', 'zolo_ss_pv_fk')->references('id')->on('saas_plan_versions')->restrictOnDelete();
                $table->foreign('pending_plan_version_id', 'zolo_ss_ppv_fk')->references('id')->on('saas_plan_versions')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('saas_subscription_events')) {
            Schema::create('saas_subscription_events', function (Blueprint $table): void {
                $table->id();
                $table->integer('company_id');
                $table->unsignedBigInteger('subscription_id')->nullable();
                $table->string('event_type', 80);
                $table->string('from_status', 40)->nullable();
                $table->string('to_status', 40)->nullable();
                $table->longText('payload_json')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['company_id', 'created_at'], 'zolo_sse_comp_time_idx');
                $table->foreign('company_id', 'zolo_sse_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
                $table->foreign('subscription_id', 'zolo_sse_sub_fk')->references('id')->on('saas_subscriptions')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('saas_invoices')) {
            Schema::create('saas_invoices', function (Blueprint $table): void {
                $table->id();
                $table->string('invoice_number', 64)->unique('zolo_si_num_uq');
                $table->integer('company_id');
                $table->unsignedBigInteger('subscription_id');
                $table->unsignedBigInteger('plan_version_id');
                $table->char('currency_code', 3)->default('USD');
                $table->unsignedBigInteger('subtotal_minor');
                $table->unsignedBigInteger('tax_minor')->default(0);
                $table->unsignedBigInteger('total_minor');
                $table->unsignedBigInteger('paid_minor')->default(0);
                $table->string('status', 30)->default('open'); // draft, open, paid, partially_paid, void, disputed, refunded
                $table->timestamp('due_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->string('tax_rule_note', 255)->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status'], 'zolo_si_comp_status_idx');
                $table->foreign('company_id', 'zolo_si_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
                $table->foreign('subscription_id', 'zolo_si_sub_fk')->references('id')->on('saas_subscriptions')->cascadeOnDelete();
                $table->foreign('plan_version_id', 'zolo_si_pv_fk')->references('id')->on('saas_plan_versions')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('saas_invoice_lines')) {
            Schema::create('saas_invoice_lines', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('invoice_id');
                $table->string('description', 255);
                $table->unsignedInteger('quantity')->default(1);
                $table->unsignedBigInteger('unit_amount_minor');
                $table->unsignedBigInteger('amount_minor');
                $table->timestamp('created_at')->nullable();

                $table->foreign('invoice_id', 'zolo_sil_inv_fk')->references('id')->on('saas_invoices')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('saas_payment_attempts')) {
            Schema::create('saas_payment_attempts', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('invoice_id');
                $table->integer('company_id');
                $table->string('provider', 40);
                $table->string('provider_account', 80)->default('default');
                $table->string('environment', 20)->default('live');
                $table->string('provider_payment_id', 120)->nullable();
                $table->unsignedBigInteger('amount_minor');
                $table->char('currency_code', 3);
                $table->string('status', 30); // pending, captured, failed, refunded, disputed
                $table->string('failure_reason', 255)->nullable();
                $table->timestamps();

                $table->unique(['provider', 'provider_payment_id'], 'zolo_spa_provider_pay_uq');
                $table->index(['invoice_id', 'status'], 'zolo_spa_inv_status_idx');
                $table->foreign('invoice_id', 'zolo_spa_inv_fk')->references('id')->on('saas_invoices')->cascadeOnDelete();
                $table->foreign('company_id', 'zolo_spa_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('saas_provider_events')) {
            Schema::create('saas_provider_events', function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 40);
                $table->string('provider_account', 80)->default('default');
                $table->string('environment', 20)->default('live');
                $table->string('event_id', 120);
                $table->string('event_type', 100);
                $table->char('payload_hash', 64);
                $table->string('status', 30)->default('processed');
                $table->string('error_summary', 500)->nullable();
                $table->timestamp('processed_at');

                $table->unique(['provider', 'provider_account', 'environment', 'event_id'], 'zolo_spev_dedup_uq');
            });
        }

        if (! Schema::hasTable('saas_entitlement_overrides')) {
            Schema::create('saas_entitlement_overrides', function (Blueprint $table): void {
                $table->id();
                $table->integer('company_id');
                $table->string('entitlement_key', 80);
                $table->string('value_type', 20)->default('limit');
                $table->boolean('bool_value')->nullable();
                $table->unsignedBigInteger('limit_value')->nullable();
                $table->string('reason', 255);
                $table->unsignedBigInteger('action_request_id')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'entitlement_key', 'revoked_at'], 'zolo_seo_comp_key_idx');
                $table->foreign('company_id', 'zolo_seo_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('saas_usage_counters')) {
            Schema::create('saas_usage_counters', function (Blueprint $table): void {
                $table->id();
                $table->integer('company_id');
                $table->string('metric_key', 80);
                $table->unsignedBigInteger('current_count')->default(0);
                $table->timestamp('reconciled_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'metric_key'], 'zolo_suc_comp_metric_uq');
                $table->foreign('company_id', 'zolo_suc_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('saas_device_registrations')) {
            Schema::create('saas_device_registrations', function (Blueprint $table): void {
                $table->id();
                $table->char('device_uuid', 36)->unique('zolo_sdr_uuid_uq');
                $table->integer('company_id');
                $table->integer('outlet_id');
                $table->integer('counter_id')->nullable();
                $table->string('device_type', 30); // cashier, waiter, kds, bar, display, bridge, kiosk
                $table->string('device_name', 120);
                $table->text('allowed_capabilities_json');
                $table->char('pairing_code_hash', 64)->nullable()->unique('zolo_sdr_pair_uq');
                $table->timestamp('pairing_expires_at')->nullable();
                $table->timestamp('paired_at')->nullable();
                $table->char('credential_hash', 64)->nullable()->unique('zolo_sdr_cred_uq');
                $table->string('status', 30)->default('pending_pair'); // pending_pair, active, revoked
                $table->timestamp('last_seen_at')->nullable();
                $table->string('app_version', 40)->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->string('revoke_reason', 255)->nullable();
                $table->timestamps();

                $table->index(['company_id', 'outlet_id', 'status'], 'zolo_sdr_comp_out_idx');
                $table->foreign('company_id', 'zolo_sdr_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
                $table->foreign(['company_id', 'outlet_id'], 'zolo_sdr_outlet_fk')
                    ->references(['company_id', 'id'])->on('tbl_outlets')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('saas_device_leases')) {
            Schema::create('saas_device_leases', function (Blueprint $table): void {
                $table->id();
                $table->char('lease_uuid', 36)->unique('zolo_sdl_uuid_uq');
                $table->unsignedBigInteger('device_id');
                $table->integer('company_id');
                $table->integer('outlet_id');
                $table->integer('actor_user_id');
                $table->integer('counter_id')->nullable();
                $table->text('allowed_actions_json');
                $table->unsignedInteger('entitlement_revision');
                $table->char('nonce', 36);
                $table->timestamp('issued_at');
                $table->timestamp('expires_at');
                $table->unsignedBigInteger('last_monotonic_ms')->default(0);
                $table->longText('payload_b64');
                $table->text('signature_b64');
                $table->string('status', 30)->default('active'); // active, superseded, revoked, quarantined
                $table->string('quarantine_reason', 255)->nullable();
                $table->timestamps();

                $table->index(['device_id', 'status', 'expires_at'], 'zolo_sdl_dev_stat_idx');
                $table->foreign('device_id', 'zolo_sdl_dev_fk')->references('id')->on('saas_device_registrations')->cascadeOnDelete();
                $table->foreign('company_id', 'zolo_sdl_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('tenant_onboarding_tokens')) {
            Schema::create('tenant_onboarding_tokens', function (Blueprint $table): void {
                $table->id();
                $table->integer('company_id');
                $table->integer('user_id');
                $table->string('email', 191);
                $table->char('token_hash', 64)->unique('zolo_tot_hash_uq');
                $table->string('purpose', 40)->default('email_verification');
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['company_id', 'purpose'], 'zolo_tot_comp_purpose_idx');
                $table->foreign('company_id', 'zolo_tot_company_fk')->references('id')->on('tbl_companies')->cascadeOnDelete();
            });
        }

        app(SaasPlanBackfillService::class)->syncPlansAndSubscriptions($this->getConnection());
    }

    public function down(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing destructive rollback in production.');
        }

        Schema::dropIfExists('tenant_onboarding_tokens');
        Schema::dropIfExists('saas_device_leases');
        Schema::dropIfExists('saas_device_registrations');
        Schema::dropIfExists('saas_usage_counters');
        Schema::dropIfExists('saas_entitlement_overrides');
        Schema::dropIfExists('saas_provider_events');
        Schema::dropIfExists('saas_payment_attempts');
        Schema::dropIfExists('saas_invoice_lines');
        Schema::dropIfExists('saas_invoices');
        Schema::dropIfExists('saas_subscription_events');
        Schema::dropIfExists('saas_subscriptions');
        Schema::dropIfExists('saas_plan_entitlements');
        Schema::dropIfExists('saas_plan_versions');
        Schema::dropIfExists('saas_plans');
    }
};
