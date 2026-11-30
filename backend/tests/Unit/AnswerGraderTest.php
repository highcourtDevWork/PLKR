<?php

use App\Enums\QuestionType;
use App\Services\Quizzes\AnswerGrader;

beforeEach(fn () => $this->grader = new AnswerGrader);

it('grades single choice', function (?array $selected, bool $correct) {
    expect($this->grader->grade(QuestionType::SingleChoice, [2], $selected, null))
        ->toBe(['is_correct' => $correct, 'score' => $correct ? 1.0 : 0.0]);
})->with([
    'right' => [[2], true],
    'wrong' => [[3], false],
    'unanswered' => [null, false],
    'empty' => [[], false],
]);

it('grades multiple choice all-or-nothing, in any order', function (array $selected, bool $correct) {
    expect($this->grader->grade(QuestionType::MultiChoice, [1, 3], $selected, null)['is_correct'])->toBe($correct);
})->with([
    'exact set' => [[1, 3], true],
    'other order' => [[3, 1], true],
    'duplicates' => [[3, 1, 3], true],
    'missing one' => [[1], false],
    'one too many' => [[1, 2, 3], false],
]);

it('leaves written answers to self-grading, but scores an empty one 0', function (QuestionType $type) {
    expect($this->grader->grade($type, [], null, 'My answer'))->toBeNull()
        ->and($this->grader->grade($type, [], null, "  \n"))->toBe(['is_correct' => false, 'score' => 0.0])
        ->and($this->grader->grade($type, [], null, null))->toBe(['is_correct' => false, 'score' => 0.0]);
})->with([QuestionType::ShortAnswer, QuestionType::LongAnswer, QuestionType::Coding]);

it('counts only a full self-grade as correct', function () {
    expect($this->grader->selfGrade(1.0))->toBe(['is_correct' => true, 'score' => 1.0])
        ->and($this->grader->selfGrade(0.5))->toBe(['is_correct' => false, 'score' => 0.5]);
});
