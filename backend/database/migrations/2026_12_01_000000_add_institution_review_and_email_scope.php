<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventures', function (Blueprint $table) {
            $table->unsignedInteger('review_version')->default(0);
            $table->boolean('platform_hold')->default(false);
        });
        Schema::table('venture_products', function (Blueprint $table) {
            $table->unsignedInteger('review_version')->default(0);
            $table->boolean('platform_hold')->default(false);
            $table->foreignId('listing_reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('listing_reviewed_at')->nullable();
        });
        Schema::table('communication_dispatches', function (Blueprint $table) {
            $table->foreignId('institution_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('communication_dispatches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('institution_id');
        });
        Schema::table('venture_products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('listing_reviewer_id');
            $table->dropColumn(['review_version', 'platform_hold', 'listing_reviewed_at']);
        });
        Schema::table('ventures', function (Blueprint $table) {
            $table->dropColumn(['review_version', 'platform_hold']);
        });
    }
};
