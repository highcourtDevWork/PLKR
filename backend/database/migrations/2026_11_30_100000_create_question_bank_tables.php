<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Question bank (Module E). Content only: answers and scores live in quiz attempts (Phase 5).
 * user_id = null marks the seeded system bank. See docs/erd.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete(); // subject and module come through the topic
            $table->string('type', 32);
            $table->string('category', 32);
            $table->unsignedTinyInteger('difficulty'); // 1-5
            $table->text('stem');
            $table->mediumText('expected_answer')->nullable();
            $table->text('explanation')->nullable();
            $table->json('references')->nullable();
            $table->string('code_language', 32)->nullable();
            $table->text('starter_code')->nullable();
            $table->string('status', 16)->default('approved');
            $table->string('source', 16)->default('manual');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['topic_id', 'status', 'difficulty']); // quiz selection per topic
            $table->index(['user_id', 'status', 'created_at']);  // the user's bank, newest first
            $table->fullText(['stem']);
        });

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_correct')->default(false);
            $table->text('explanation')->nullable();
            $table->unsignedTinyInteger('position');

            $table->index(['question_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('questions');
    }
};
