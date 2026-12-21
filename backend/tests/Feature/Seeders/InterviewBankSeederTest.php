<?php

use App\Enums\QuestionType;
use App\Models\LearningPath;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\InterviewBankSeeder;
use Database\Seeders\LearningPathSeeder;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->seed([LearningPathSeeder::class, InterviewBankSeeder::class]);
});

it('adds topics and a valid question bank to the user\'s own paths', function () {
    $questions = Question::where('user_id', $this->user->id)->where('source', 'seed')->with('options', 'topic.module')->get();
    $dsa = LearningPath::where('title', 'DSA interview preparation')->sole();

    expect($questions)->toHaveCount(110)
        ->and($dsa->topics()->count())->toBe(59 + 29)
        ->and($questions->where('topic.module.learning_path_id', $dsa->id))->toHaveCount(85);

    foreach ($questions as $question) {
        expect($question->explanation)->not->toBeEmpty();
        match ($question->type) {
            QuestionType::SingleChoice => expect($question->options->where('is_correct', true))->toHaveCount(1),
            QuestionType::Coding => expect($question->expected_answer)->toContain('```javascript')
                ->and($question->starter_code)->not->toBeEmpty(),
            default => expect($question->expected_answer)->not->toBeEmpty(),
        };
    }

    $subtopic = Topic::where('title', 'Trapping rain water')->sole();
    expect($subtopic->parent->title)->toBe('Two pointers');
});

it('adds nothing on a second run and does not bring back deleted content', function () {
    Topic::where('title', 'LFU cache')->sole()->delete();
    Question::where('source', 'seed')->whereHas('topic', fn ($q) => $q->where('title', '3Sum'))->sole()->delete();
    $before = [Topic::count(), Question::count()];

    $this->seed(InterviewBankSeeder::class);

    expect([Topic::count(), Question::count()])->toBe($before);
});
