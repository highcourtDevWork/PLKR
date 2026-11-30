<?php

namespace App\Providers;

use App\Models\Note;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Drivers\FakeLlmClient;
use App\Services\Ai\Drivers\LaravelAiClient;
use App\Services\Revision\FsrsParameters;
use App\Services\Revision\FsrsScheduler;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The scheduler is pure: its parameters come from config/fsrs.php through a value object.
        $this->app->singleton(FsrsScheduler::class, fn () => new FsrsScheduler(FsrsParameters::fromArray(config('fsrs'))));

        // The LLM driver is chosen by config/learnos_ai.php. Tests swap in FakeLlmClient::bind().
        $this->app->singleton(LlmClient::class, fn () => match (config('learnos_ai.driver')) {
            'laravel' => new LaravelAiClient((string) config('learnos_ai.provider'), (string) config('learnos_ai.model')),
            'fake' => new FakeLlmClient,
            default => throw new InvalidArgumentException('Unknown AI driver ['.config('learnos_ai.driver').'].'),
        });
    }

    public function boot(): void
    {
        // Lazy loading, silently discarded attributes and missing attributes throw outside production (catches N+1 in tests).
        Model::shouldBeStrict(! $this->app->environment('production'));

        // Short, stable type names in polymorphic columns (taggables, AI conversation context) instead of class names.
        Relation::enforceMorphMap([
            'note' => Note::class,
            'question' => Question::class,
            'topic' => Topic::class,
            'user' => User::class,
        ]);

        // AI endpoints that call the provider (all behind auth:sanctum): per user, on top of the daily token budget.
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute((int) config('learnos_ai.rate_limit_per_minute'))
            ->by('ai:'.$request->user()->id));
    }
}
