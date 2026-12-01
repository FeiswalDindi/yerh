<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_courses', function (Blueprint $table) {
            $table->boolean('coming_soon')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('learning_courses', function (Blueprint $table) {
            $table->dropColumn('coming_soon');
        });
    }
};
