<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('engagement_opportunities', function (Blueprint $table) {
            $table->string('sector', 100)->default('General')->after('category')->index();
            $table->boolean('featured')->default(false)->after('status')->index();
            $table->string('mode', 30)->nullable()->after('organiser');
            $table->string('location', 120)->nullable()->after('mode');
            $table->text('benefits')->nullable()->after('description');
            $table->text('eligibility')->nullable()->after('benefits');
            $table->string('image', 500)->nullable()->after('external_url');
        });

        Schema::create('opportunity_engagement_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')->constrained('engagement_opportunities')->cascadeOnDelete();
            $table->string('event_type', 30);
            $table->string('sector', 100)->index();
            $table->string('applicant_sector', 100)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('session_hash', 64)->nullable();
            $table->timestamp('created_at')->index();

            $table->index(['opportunity_id', 'event_type']);
            $table->index(['sector', 'event_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_engagement_events');

        Schema::table('engagement_opportunities', function (Blueprint $table) {
            $table->dropIndex(['sector']);
            $table->dropIndex(['featured']);
            $table->dropColumn(['sector', 'featured', 'mode', 'location', 'benefits', 'eligibility', 'image']);
        });
    }
};
