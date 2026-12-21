<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9, English: shared vocabulary and practice prompts (seeded, read-only), and per user the words they
 * have met and the texts they have written or spoken. See docs/erd.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vocabulary_words', function (Blueprint $table) {
            $table->id(); // also the order in which words are introduced
            $table->string('word', 100)->unique();
            $table->string('part_of_speech', 32);
            $table->string('cefr_level', 4);
            $table->string('domain', 32); // it, professional, interview
            $table->string('ipa', 100);
            $table->text('definition');
            $table->text('example');
            $table->timestamps();
        });

        Schema::create('user_vocabulary', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vocabulary_word_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flashcard_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16); // new, learning, known
            $table->date('introduced_on')->nullable(); // the user's local day; null when picked from the word list
            $table->timestamps();

            $table->unique(['user_id', 'vocabulary_word_id']);
            $table->index(['user_id', 'introduced_on']); // today's words
        });

        Schema::create('practice_prompts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 32); // sentence, paragraph, email, speaking, interview
            $table->string('title', 200);
            $table->string('level', 16);
            $table->text('body');
            $table->timestamps();

            $table->unique(['kind', 'title']);
        });

        Schema::create('practice_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('practice_prompt_id')->nullable()->constrained()->nullOnDelete(); // null = the user's own text
            $table->string('kind', 32);
            $table->text('response_text');
            $table->boolean('is_spoken')->default(false); // dictated: punctuation and spelling are not judged
            $table->json('feedback')->nullable();
            $table->unsignedTinyInteger('score')->nullable(); // 0-100
            $table->dateTime('evaluated_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']); // history, newest first
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('practice_submissions');
        Schema::dropIfExists('practice_prompts');
        Schema::dropIfExists('user_vocabulary');
        Schema::dropIfExists('vocabulary_words');
    }
};
