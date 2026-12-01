<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_courses', function (Blueprint $table): void {
            $table->json('placements')->nullable()->after('placement');
            $table->string('moodle_category_name', 140)->nullable()->after('moodle_category_id');
        });

        Schema::create('role_invitations', function (Blueprint $table): void {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->string('role', 32);
            $table->string('email', 254);
            $table->string('name', 120);
            $table->foreignId('career_application_id')->nullable()->constrained('career_applications')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['email', 'role'], 'role_invitations_email_role_index');
            $table->index('expires_at', 'role_invitations_expires_index');
        });

        Schema::create('royalty_payouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('reference', 120);
            $table->string('notes', 500)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->index(['author_id', 'paid_at'], 'royalty_payouts_author_paid_index');
        });

        Schema::create('investor_interests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('investor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('venture_id')->constrained('ventures')->cascadeOnDelete();
            $table->string('interest_type', 40)->default('funding');
            $table->string('ticket_range', 80)->nullable();
            $table->text('message');
            $table->string('status', 24)->default('submitted');
            $table->text('admin_notes')->nullable();
            $table->timestamps();

            $table->index(['investor_id', 'venture_id'], 'investor_interests_investor_venture_index');
            $table->index('status', 'investor_interests_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_interests');
        Schema::dropIfExists('royalty_payouts');
        Schema::dropIfExists('role_invitations');

        Schema::table('learning_courses', function (Blueprint $table): void {
            $table->dropColumn(['placements', 'moodle_category_name']);
        });
    }
};
