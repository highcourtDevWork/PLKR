<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI foundation (Module I). Conversations and messages for the assistant; generations for queued (and
 * recorded synchronous) AI work. Token columns feed the per-user daily budget. See docs/erd.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 32); // assistant, explain, tutor (kb_qa, interview later)
            $table->string('title', 200)->nullable();
            // Loose context (topic or note): no FK, a deleted context just drops out of the prompt.
            $table->string('context_type', 32)->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->string('provider', 32);
            $table->string('model', 64);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'updated_at']); // the list, newest first; today's conversations for the budget
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16); // user, assistant
            $table->mediumText('content');
            $table->unsignedInteger('input_tokens')->nullable(); // set on assistant messages
            $table->unsignedInteger('output_tokens')->nullable();
            $table->json('meta')->nullable(); // finish reason, model
            $table->timestamp('created_at')->nullable();

            $table->index(['ai_conversation_id', 'id']); // history in order, the newest N
        });

        Schema::create('ai_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32); // questions, notes, flashcards, examples, explain, evaluation
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_type', 32)->nullable(); // e.g. quiz_attempt for an evaluation
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('params'); // validated request params + prompt version
            $table->string('status', 16); // queued, running, succeeded, failed
            $table->json('output')->nullable(); // created ids / result
            $table->text('error')->nullable();
            $table->string('provider', 32);
            $table->string('model', 64);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at']); // list filtered by status
            $table->index(['user_id', 'created_at']);           // list newest first; daily token budget
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('ai_generation_id')->nullable()->after('source')->constrained()->nullOnDelete();
        });

        Schema::table('user_answers', function (Blueprint $table) {
            $table->text('ai_feedback')->nullable()->after('graded_by'); // Markdown, kept after a self-grade override
        });
    }

    public function down(): void
    {
        Schema::table('user_answers', function (Blueprint $table) {
            $table->dropColumn('ai_feedback');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_generation_id');
        });

        Schema::dropIfExists('ai_generations');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};
