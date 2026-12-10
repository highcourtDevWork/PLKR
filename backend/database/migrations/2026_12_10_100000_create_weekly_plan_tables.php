<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Weekend Sprint (Phase 11): study days in the user's settings, one plan per user and local week,
 * and the topics planned for it. Completion is read from user_topic_progress, never copied here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('study_weekdays')->nullable()->after('ai_use_notes_context'); // ISO weekdays 1-7; null = [6, 7]
            $table->unsignedSmallInteger('study_minutes_per_day')->default(180)->after('study_weekdays');
        });

        Schema::create('weekly_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('week_start'); // Monday of the user's local week
            $table->json('learning_path_ids'); // the focus paths chosen for the week
            $table->string('status', 16)->default('active'); // active, completed
            $table->foreignId('assessment_attempt_id')->nullable()->constrained('quiz_attempts')->nullOnDelete();
            $table->json('report')->nullable(); // written when the week is finished
            $table->mediumText('coach_summary')->nullable(); // optional AI summary of the report
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'week_start']); // one plan per week; also the history order
        });

        Schema::create('weekly_plan_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('day', 16); // learn, practice
            $table->string('reason', 16); // new, continue, carry_over, weak
            $table->unsignedSmallInteger('position');

            $table->unique(['weekly_plan_id', 'topic_id']);
            $table->index('topic_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_plan_topics');
        Schema::dropIfExists('weekly_plans');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['study_weekdays', 'study_minutes_per_day']);
        });
    }
};
