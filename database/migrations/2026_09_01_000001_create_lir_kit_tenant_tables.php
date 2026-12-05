<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Companies with their address (slug) and subscription (package, end date, user limit), who belongs to them,
 * invitations that wait for an answer, and requests to extend the subscription.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = config('lir-kit.tables.tenants', 'lir_tenants');

        Schema::create($tenants, function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 120);
            $table->string('slug', 120)->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->string('package', 60)->nullable();
            $table->unsignedInteger('max_users')->nullable();
            $table->timestamp('subscription_expires_at')->nullable();
            $table->timestamps();
        });

        // user_id is a string so it fits integer and uuid keys alike.
        Schema::create(config('lir-kit.tables.tenant_user', 'lir_tenant_user'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained(config('lir-kit.tables.tenants', 'lir_tenants'))->cascadeOnDelete();
            $table->string('user_id', 40);
            $table->string('level', 10)->default('member');
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
            $table->index('user_id');
        });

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
            // The proof of payment that may come with the request.
            $table->string('proof_path')->nullable();
            $table->string('proof_name')->nullable();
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
        Schema::dropIfExists(config('lir-kit.tables.tenant_user', 'lir_tenant_user'));
        Schema::dropIfExists(config('lir-kit.tables.tenants', 'lir_tenants'));
    }
};
