<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('engagement_opportunities', function (Blueprint $table) {
            $table->string('award_value', 120)->nullable()->after('category');
            $table->foreignId('organizer_id')->nullable()->after('organiser')->constrained('users')->nullOnDelete();
            $table->string('summary', 320)->nullable()->after('location');
            $table->longText('body_html')->nullable()->after('description');
            $table->text('benefits_html')->nullable()->after('benefits');
            $table->text('eligibility_html')->nullable()->after('eligibility');
            $table->string('application_mode', 30)->default('all_verified')->after('external_url');
            $table->json('placements')->nullable()->after('featured');
            $table->json('documents')->nullable()->after('image');
            $table->text('review_notes')->nullable()->after('status');
        });

        // Backfill existing opportunities with explicit placements and application_mode
        DB::table('engagement_opportunities')
            ->whereNotNull('external_url')
            ->where('external_url', '!=', '')
            ->update(['application_mode' => 'external']);

        DB::table('engagement_opportunities')
            ->whereNull('placements')
            ->update(['placements' => json_encode(['opportunities'])]);

        // Allow opportunity_submissions without a venture when application_mode = all_verified
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            Schema::table('opportunity_submissions', function (Blueprint $table) {
                $table->unsignedBigInteger('venture_id')->nullable()->change();
                $table->index(['opportunity_id', 'applicant_id'], 'opp_subs_opp_applicant_idx');
            });
        } else {
            Schema::table('opportunity_submissions', function (Blueprint $table) {
                $table->dropForeign(['venture_id']);
            });
            Schema::table('opportunity_submissions', function (Blueprint $table) {
                $table->unsignedBigInteger('venture_id')->nullable()->change();
                $table->foreign('venture_id')->references('id')->on('ventures')->restrictOnDelete();
                $table->index(['opportunity_id', 'applicant_id'], 'opp_subs_opp_applicant_idx');
            });
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        Schema::table('opportunity_submissions', function (Blueprint $table) {
            $table->dropIndex('opp_subs_opp_applicant_idx');
        });
        if ($driver !== 'sqlite') {
            Schema::table('opportunity_submissions', function (Blueprint $table) {
                $table->dropForeign(['venture_id']);
            });
            Schema::table('opportunity_submissions', function (Blueprint $table) {
                $table->unsignedBigInteger('venture_id')->nullable(false)->change();
                $table->foreign('venture_id')->references('id')->on('ventures')->restrictOnDelete();
            });
        }

        Schema::table('engagement_opportunities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organizer_id');
            $table->dropColumn([
                'award_value',
                'summary',
                'body_html',
                'benefits_html',
                'eligibility_html',
                'application_mode',
                'placements',
                'documents',
                'review_notes',
            ]);
        });
    }
};
