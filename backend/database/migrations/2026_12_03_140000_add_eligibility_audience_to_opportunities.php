<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('engagement_opportunities', 'eligibility_audience')) {
            Schema::table('engagement_opportunities', function (Blueprint $table) {
                $table->string('eligibility_audience', 30)
                    ->default('all_verified')
                    ->after('application_mode');
            });
        }

        // Backfill legacy combined application_mode values into the decoupled pair:
        // application_mode ('external' | 'internal') + eligibility_audience ('public' | 'all_verified' | 'approved_ventures')
        DB::table('engagement_opportunities')
            ->where('application_mode', 'approved_ventures')
            ->update([
                'application_mode' => 'internal',
                'eligibility_audience' => 'approved_ventures',
            ]);

        DB::table('engagement_opportunities')
            ->where('application_mode', 'all_verified')
            ->update([
                'application_mode' => 'internal',
                'eligibility_audience' => 'all_verified',
            ]);

        DB::table('engagement_opportunities')
            ->where('application_mode', 'external')
            ->update([
                'eligibility_audience' => 'public',
            ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('engagement_opportunities', 'eligibility_audience')) {
            DB::table('engagement_opportunities')
                ->where('application_mode', 'internal')
                ->where('eligibility_audience', 'approved_ventures')
                ->update(['application_mode' => 'approved_ventures']);

            DB::table('engagement_opportunities')
                ->where('application_mode', 'internal')
                ->where('eligibility_audience', '!=', 'approved_ventures')
                ->update(['application_mode' => 'all_verified']);

            Schema::table('engagement_opportunities', function (Blueprint $table) {
                $table->dropColumn('eligibility_audience');
            });
        }
    }
};
