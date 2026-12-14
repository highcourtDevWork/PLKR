<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The topic page's Diagram and Code tabs: a user's own Mermaid diagrams and code solutions on a topic.
 * Always user-owned, also on system topics, and soft-deleted like other user-authored content.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diagrams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->mediumText('source'); // Mermaid definition
            $table->timestamps();
            $table->softDeletes();

            $table->index(['topic_id', 'user_id']); // the topic tab lists the user's own
        });

        Schema::create('code_solutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('language', 16); // php, javascript, typescript, python, html, sql, java, cpp
            $table->mediumText('code');
            $table->mediumText('review')->nullable(); // latest AI review (Markdown)
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['topic_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('code_solutions');
        Schema::dropIfExists('diagrams');
    }
};
