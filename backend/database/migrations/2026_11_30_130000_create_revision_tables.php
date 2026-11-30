<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revision engine (Module D). Flashcards are content; schedules and logs are per-user progress.
 * See docs/erd.md (flashcards, revision_schedules, revision_logs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flashcards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // null = system
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('note_id')->nullable()->constrained()->nullOnDelete(); // card made from a note
            $table->text('front');
            $table->text('back');
            $table->string('hint', 255)->nullable();
            $table->string('source', 16)->default('manual');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'topic_id']); // the user's cards, per topic
        });

        Schema::create('revision_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Exactly one of flashcard_id / question_id (CHECK below). ON DELETE CASCADE: MySQL only rejects CHECK
            // columns whose FK action rewrites them (SET NULL, ON UPDATE CASCADE), and RESTRICT would block account
            // deletion (the user's items and schedules cascade in no guaranteed order). Items are soft-deleted otherwise.
            $table->foreignId('flashcard_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete(); // denormalized from the item
            $table->unsignedTinyInteger('state')->default(0); // 0 new, 1 learning, 2 review, 3 relearning
            $table->unsignedTinyInteger('step')->default(0); // current learning step (learning/relearning)
            $table->double('stability')->nullable(); // FSRS S, days
            $table->double('difficulty')->nullable(); // FSRS D, 1-10
            $table->dateTime('due_at'); // UTC
            $table->dateTime('last_reviewed_at')->nullable();
            $table->unsignedInteger('reps')->default(0);
            $table->unsignedInteger('lapses')->default(0);
            $table->boolean('is_suspended')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'flashcard_id']); // MySQL allows many NULLs, so both uniques hold
            $table->unique(['user_id', 'question_id']);
            $table->index(['user_id', 'is_suspended', 'due_at']); // the review queue and forecast
            $table->index(['user_id', 'topic_id']); // per-topic queue filter, weak topics (Phase 6)
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE revision_schedules ADD CONSTRAINT revision_schedules_one_item_check CHECK ((flashcard_id IS NULL) <> (question_id IS NULL))');
        }

        Schema::create('revision_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('revision_schedule_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating'); // 1 Again, 2 Hard, 3 Good, 4 Easy
            $table->string('source', 16)->default('review'); // review, quiz
            $table->unsignedTinyInteger('state_before');
            $table->double('stability_before')->nullable();
            $table->double('stability_after');
            $table->double('difficulty_before')->nullable();
            $table->double('difficulty_after');
            $table->double('retrievability')->nullable(); // R at review time (null for a new item)
            $table->double('elapsed_days');
            $table->double('scheduled_days');
            $table->unsignedInteger('duration_ms');
            $table->dateTime('reviewed_at');

            $table->index(['user_id', 'reviewed_at']); // today's counts (daily limits), history
            $table->index(['revision_schedule_id', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revision_logs');
        Schema::dropIfExists('revision_schedules');
        Schema::dropIfExists('flashcards');
    }
};
