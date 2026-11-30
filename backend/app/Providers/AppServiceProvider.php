<?php

namespace App\Providers;

use App\Models\Note;
use App\Models\Question;
use App\Models\User;
use App\Services\Revision\FsrsParameters;
use App\Services\Revision\FsrsScheduler;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The scheduler is pure: its parameters come from config/fsrs.php through a value object.
        $this->app->singleton(FsrsScheduler::class, fn () => new FsrsScheduler(FsrsParameters::fromArray(config('fsrs'))));
    }

    public function boot(): void
    {
        // Lazy loading, silently discarded attributes and missing attributes throw outside production (catches N+1 in tests).
        Model::shouldBeStrict(! $this->app->environment('production'));

        // Short, stable type names in polymorphic columns (taggables) instead of class names.
        Relation::enforceMorphMap([
            'note' => Note::class,
            'question' => Question::class,
            'user' => User::class,
        ]);
    }
}
