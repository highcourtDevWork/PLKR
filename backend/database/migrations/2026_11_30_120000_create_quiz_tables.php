<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quiz engine (Module F). Saved quiz definitions draw random questions from a scope on every attempt.
 * Attempts and answers are per-user performance data; questions stay pure content. See docs/erd.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('scope_type', 32); // topic, module, learning_path
            $table->unsignedBigInteger('scope_id'); // validated by the service, polymorphic by scope_type
            $table->string('mode', 16); // practice, assessment
            $table->unsignedSmallInteger('question_count');
            $table->unsignedInteger('time_limit_seconds')->nullable();
            $table->json('config')->nullable(); // difficulty_min, difficulty_max, types
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quiz_id')->nullable()->constrained()->nullOnDelete(); // null = quick quiz
            $table->string('title', 150); // kept for the history, even if the quiz is renamed or deleted
            $table->string('scope_type', 32);
            $table->unsignedBigInteger('scope_id');
            $table->string('mode', 16);
            $table->string('status', 16); // in_progress, submitted, graded
            $table->boolean('timed_out')->default(false);
            $table->timestamp('started_at');
            $table->timestamp('expires_at')->nullable(); // the server enforces the time limit
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedSmallInteger('question_count');
            $table->unsignedSmallInteger('correct_count')->nullable();
            $table->decimal('score', 7, 2)->nullable();
            $table->decimal('max_score', 7, 2)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'started_at']); // history, newest first
            $table->index('quiz_id');
        });

        Schema::create('user_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_attempt_id')->constrained()->cascadeOnDelete();
            // Cascade rather than restrict: deleting a user removes their questions and their attempts in one
            // statement, and MySQL doesn't order those cascades. Questions are soft-deleted otherwise.
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->json('selected_option_ids')->nullable();
            $table->mediumText('answer_text')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->decimal('score', 5, 4)->nullable(); // 0-1
            $table->string('graded_by', 16)->nullable(); // auto, self (ai in Phase 7)
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->unique(['quiz_attempt_id', 'question_id']);
            $table->index('question_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_answers');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quizzes');
    }
};
