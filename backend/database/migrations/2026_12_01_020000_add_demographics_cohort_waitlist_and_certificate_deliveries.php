<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'gender')) {
                $table->string('gender', 32)->nullable()->after('location');
            }
            if (! Schema::hasColumn('users', 'age_range')) {
                $table->string('age_range', 24)->nullable()->after('gender');
            }
        });

        Schema::create('cohort_waitlist_signups', function (Blueprint $table) {
            $table->id();
            $table->string('cohort_key', 80);
            $table->string('cohort_title', 160);
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->string('institution_name', 140)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 254);
            $table->string('notes', 500)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['cohort_key', 'email']);
            $table->index(['institution_id', 'created_at']);
        });

        Schema::create('certificate_delivery_requests', function (Blueprint $table) {
            $table->id();
            $table->string('certificate_type', 24)->default('course');
            $table->foreignId('enrolment_id')->nullable()->unique()->constrained('learning_enrolments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('recipient_name', 120);
            $table->string('phone', 40);
            $table->string('county', 80);
            $table->string('town_city', 100);
            $table->string('delivery_address', 300);
            $table->string('postal_code', 30)->nullable();
            $table->string('delivery_notes', 400)->nullable();
            $table->string('status', 24)->default('requested');
            $table->string('courier_name', 100)->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->string('admin_notes', 400)->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_delivery_requests');
        Schema::dropIfExists('cohort_waitlist_signups');
        Schema::table('users', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('users', 'age_range')) {
                $drop[] = 'age_range';
            }
            if (Schema::hasColumn('users', 'gender')) {
                $drop[] = 'gender';
            }
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
