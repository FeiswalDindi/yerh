<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_templates', function (Blueprint $table) {
            $table->foreignId('institution_id')
                ->nullable()
                ->after('id')
                ->constrained('institutions')
                ->cascadeOnDelete();
            $table->index(['institution_id', 'category']);
        });

        Schema::table('sent_emails', function (Blueprint $table) {
            $table->foreignId('institution_id')
                ->nullable()
                ->after('id')
                ->constrained('institutions')
                ->nullOnDelete();
            $table->index(['institution_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('sent_emails', function (Blueprint $table) {
            $table->dropIndex(['institution_id', 'created_at']);
            $table->dropConstrainedForeignId('institution_id');
        });

        Schema::table('email_templates', function (Blueprint $table) {
            $table->dropIndex(['institution_id', 'category']);
            $table->dropConstrainedForeignId('institution_id');
        });
    }
};
