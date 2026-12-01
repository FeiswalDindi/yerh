<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_cohorts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('term_code', 32)->default('custom');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('application_opens_at')->nullable();
            $table->date('application_closes_at')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('status', 24)->default('upcoming');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('moodle_group_id')->nullable();
            $table->timestamp('opened_notified_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['institution_id', 'name'], 'institution_cohorts_institution_name_unique');
            $table->index(['institution_id', 'status'], 'institution_cohorts_institution_status_index');
        });

        Schema::table('ventures', function (Blueprint $table): void {
            $table->foreignId('cohort_id')
                ->nullable()
                ->after('institution_id')
                ->constrained('institution_cohorts')
                ->nullOnDelete();
            $table->unique(['owner_id', 'cohort_id'], 'ventures_owner_cohort_unique');
            $table->index(['institution_id', 'cohort_id'], 'ventures_institution_cohort_index');
        });

        Schema::table('cohort_waitlist_signups', function (Blueprint $table): void {
            $table->timestamp('intake_notified_at')->nullable()->after('notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('cohort_waitlist_signups', function (Blueprint $table): void {
            $table->dropColumn('intake_notified_at');
        });

        Schema::table('ventures', function (Blueprint $table): void {
            $table->dropIndex('ventures_institution_cohort_index');
            $table->dropUnique('ventures_owner_cohort_unique');
            $table->dropConstrainedForeignId('cohort_id');
        });

        Schema::dropIfExists('institution_cohorts');
    }
};
