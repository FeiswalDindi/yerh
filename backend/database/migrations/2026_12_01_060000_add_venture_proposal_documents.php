<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ventures') && ! Schema::hasColumn('ventures', 'proposal_document_path')) {
            Schema::table('ventures', function (Blueprint $table) {
                $table->string('proposal_document_path', 255)->nullable()->after('description');
                $table->string('proposal_document_name', 180)->nullable()->after('proposal_document_path');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ventures') && Schema::hasColumn('ventures', 'proposal_document_path')) {
            Schema::table('ventures', function (Blueprint $table) {
                $table->dropColumn(['proposal_document_path', 'proposal_document_name']);
            });
        }
    }
};
