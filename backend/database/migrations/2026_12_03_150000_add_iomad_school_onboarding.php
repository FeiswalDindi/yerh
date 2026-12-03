<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->unsignedBigInteger('iomad_company_id')->nullable()->unique();
            $table->string('iomad_shortname', 60)->nullable()->unique();
            $table->string('iomad_subdomain', 63)->nullable()->unique();
            $table->string('iomad_hostname', 190)->nullable()->unique();
            $table->string('iomad_status', 32)->nullable();
            $table->timestamp('iomad_provisioned_at')->nullable();
            $table->text('iomad_last_error')->nullable();
            $table->string('principal_name', 120)->nullable();
            $table->string('principal_email', 254)->nullable();
            $table->string('principal_phone', 40)->nullable();
            $table->unsignedBigInteger('principal_iomad_user_id')->nullable();
            $table->string('principal_iomad_username', 100)->nullable();
        });

        Schema::create('school_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('school_name', 160);
            $table->string('kind', 32); // primary-school | high-school
            $table->string('email', 254);
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('preferred_subdomain', 63)->nullable();
            $table->text('note')->nullable();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('application_id')->nullable()->constrained('institution_onboarding_applications')->nullOnDelete();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->timestamps();
            $table->index(['email', 'created_at']);
        });

        Schema::table('institution_onboarding_applications', function (Blueprint $table) {
            $table->string('preferred_subdomain', 63)->nullable();
            $table->foreignId('school_invitation_id')->nullable()->constrained('school_invitations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('institution_onboarding_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('school_invitation_id');
            $table->dropColumn('preferred_subdomain');
        });

        Schema::dropIfExists('school_invitations');

        Schema::table('institutions', function (Blueprint $table) {
            $table->dropColumn([
                'iomad_company_id',
                'iomad_shortname',
                'iomad_subdomain',
                'iomad_hostname',
                'iomad_status',
                'iomad_provisioned_at',
                'iomad_last_error',
                'principal_name',
                'principal_email',
                'principal_phone',
                'principal_iomad_user_id',
                'principal_iomad_username',
            ]);
        });
    }
};
