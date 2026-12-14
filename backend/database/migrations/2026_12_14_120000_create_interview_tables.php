<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8, interview prep: saved interview profiles (optionally with a real interview date), mock interview
 * sessions and their question/answer turns. The AI interviewer writes prompts and evaluations; scores are per user.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('track', 32);
            $table->string('seniority', 16); // junior, mid, senior
            $table->date('target_date')->nullable(); // a real upcoming interview
            $table->json('settings'); // question_count, follow_up_depth, duration_minutes, include_coding, learning_path_ids
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'target_date']);
        });

        Schema::create('interview_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('interview_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->string('track', 32);
            $table->string('seniority', 16);
            $table->json('settings'); // a snapshot of the settings the session ran with
            $table->string('status', 16); // in_progress, evaluating, completed
            $table->dateTime('started_at');
            $table->dateTime('expires_at'); // started_at + duration: after it, the interviewer wraps up
            $table->dateTime('ended_at')->nullable();
            $table->decimal('overall_score', 5, 2)->nullable(); // 0-100
            $table->json('report')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'started_at']); // history, newest first
        });

        Schema::create('interview_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('interview_responses')->cascadeOnDelete(); // follow-ups
            $table->foreignId('question_id')->nullable()->constrained()->nullOnDelete(); // when asked from the bank
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete(); // for weak-topic mapping
            $table->unsignedSmallInteger('position');
            $table->string('kind', 16); // question, follow_up
            $table->text('prompt');
            $table->boolean('is_coding')->default(false);
            $table->string('code_language', 16)->nullable();
            $table->mediumText('answer_text')->nullable();
            $table->mediumText('code')->nullable();
            $table->string('stated_time_complexity', 64)->nullable();
            $table->string('stated_space_complexity', 64)->nullable();
            $table->json('evaluation')->nullable(); // feedback, strengths, gaps
            $table->unsignedTinyInteger('score')->nullable(); // 0-10
            $table->dateTime('answered_at')->nullable();
            $table->dateTime('evaluated_at')->nullable();
            $table->timestamps();

            $table->unique(['interview_session_id', 'position']);
            $table->index(['topic_id', 'score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interview_responses');
        Schema::dropIfExists('interview_sessions');
        Schema::dropIfExists('interview_profiles');
    }
};
