<?php

use App\Models\LearningPath;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LearningPathSeeder;

it('gives each user the full set of paths once', function () {
    $user = User::factory()->create();

    $this->seed([LearningPathSeeder::class, LearningPathSeeder::class]);

    $paths = $user->learningPaths()->withCount('modules', 'topics')->get();
    expect($paths)->toHaveCount(14)
        ->and($paths->sum('modules_count'))->toBe(110)
        ->and($paths->sum('topics_count'))->toBe(622)
        ->and(Topic::whereNotNull('parent_id')->count())->toBe(144)
        ->and(Question::where('user_id', $user->id)->count())->toBe(5);
});

it('does not bring back a path the user deleted', function () {
    $user = User::factory()->create();
    $this->seed(LearningPathSeeder::class);
    $user->learningPaths()->where('title', 'System design')->firstOrFail()->delete();

    $this->seed(LearningPathSeeder::class);

    expect(LearningPath::where('title', 'System design')->exists())->toBeFalse();
});

it('can run the full database seeder twice', function () {
    $this->seed([DatabaseSeeder::class, DatabaseSeeder::class]);

    $user = User::where('email', 'test@example.com')->sole();
    expect($user->learningPaths()->count())->toBe(14);
});
