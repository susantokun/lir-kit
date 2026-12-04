<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Companies get an address (slug) and a subscription (package, end date, user limit), invitations that wait for an
 * answer, and requests to extend the subscription.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = config('lir-kit.tables.tenants', 'lir_tenants');

        Schema::table($tenants, function (Blueprint $table) {
            $table->string('slug', 120)->nullable()->unique()->after('name');
            $table->string('package', 60)->nullable()->after('is_active');
            $table->unsignedInteger('max_users')->nullable()->after('package');
            $table->timestamp('subscription_expires_at')->nullable()->after('max_users');
        });

        $taken = [];

        foreach (DB::table($tenants)->orderBy('id')->get(['id', 'name']) as $company) {
            $base = Str::slug($company->name) ?: 'perusahaan';
            $slug = $base;

            for ($i = 2; isset($taken[$slug]); $i++) {
                $slug = "{$base}-{$i}";
            }

            $taken[$slug] = true;
            DB::table($tenants)->where('id', $company->id)->update(['slug' => $slug]);
        }

        Schema::create(config('lir-kit.tables.tenant_invitations', 'lir_tenant_invitations'), function (Blueprint $table) use ($tenants) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('email');
            $table->string('level', 20)->default('member');
            $table->string('token_hash', 64)->unique();
            $table->string('invited_by', 40)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'email']);
        });

        Schema::create(config('lir-kit.tables.subscription_renewals', 'lir_subscription_renewals'), function (Blueprint $table) use ($tenants) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->unsignedSmallInteger('months');
            $table->string('package', 60)->nullable();
            $table->unsignedInteger('max_users')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('note')->nullable();
            $table->string('decision_note')->nullable();
            $table->string('requested_by', 40)->nullable();
            $table->string('decided_by', 40)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.subscription_renewals', 'lir_subscription_renewals'));
        Schema::dropIfExists(config('lir-kit.tables.tenant_invitations', 'lir_tenant_invitations'));

        Schema::table(config('lir-kit.tables.tenants', 'lir_tenants'), function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'package', 'max_users', 'subscription_expires_at']);
        });
    }
};
