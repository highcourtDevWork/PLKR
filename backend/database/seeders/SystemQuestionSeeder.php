<?php

namespace Database\Seeders;

use App\Enums\ContentSource;
use App\Enums\QuestionCategory as C;
use App\Enums\QuestionType as T;
use App\Models\LearningPath;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Topic;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Built-in, read-only questions (user_id = null) for the "Laravel Fundamentals" system path.
 * Runs after SystemContentSeeder. Skipped when the path already has system questions.
 */
class SystemQuestionSeeder extends Seeder
{
    private const PATH = 'Laravel Fundamentals';

    public function run(): void
    {
        $path = LearningPath::whereNull('user_id')->where('title', self::PATH)->first();
        if (! $path) {
            return;
        }

        $topics = Topic::whereHas('module', fn ($q) => $q->where('learning_path_id', $path->id))->pluck('id', 'title');
        if (Question::whereNull('user_id')->whereIn('topic_id', $topics)->exists()) {
            return;
        }

        DB::transaction(function () use ($topics) {
            foreach ($this->questions() as $q) {
                $question = new Question([
                    'topic_id' => $topics[$q['topic']],
                    'type' => $q['type'],
                    'category' => $q['category'],
                    'difficulty' => $q['difficulty'],
                    'stem' => $q['stem'],
                    'expected_answer' => $q['expected'] ?? null,
                    'explanation' => $q['explanation'],
                    'references' => $q['references'] ?? null,
                    'code_language' => $q['code_language'] ?? null,
                    'starter_code' => $q['starter_code'] ?? null,
                ]);
                $question->user_id = null;
                $question->source = ContentSource::Seed;
                $question->save();

                foreach ($q['options'] ?? [] as $position => [$body, $correct]) {
                    $question->options()->save(new QuestionOption(['body' => $body, 'is_correct' => $correct, 'position' => $position]));
                }
            }
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function questions(): array
    {
        $docs = fn (string $page, string $title) => [['title' => $title, 'url' => "https://laravel.com/docs/{$page}"]];

        return [
            // Getting started
            ['topic' => 'Request lifecycle', 'type' => T::SingleChoice, 'category' => C::Concept, 'difficulty' => 1,
                'stem' => 'Which file is the entry point for every HTTP request to a Laravel application?',
                'options' => [['`public/index.php`', true], ['`routes/web.php`', false], ['`bootstrap/app.php`', false], ['`artisan`', false]],
                'explanation' => 'The web server points every request at `public/index.php`, which loads the autoloader and creates the application from `bootstrap/app.php`.',
                'references' => $docs('lifecycle', 'Request Lifecycle')],
            ['topic' => 'Request lifecycle', 'type' => T::LongAnswer, 'category' => C::Interview, 'difficulty' => 3,
                'stem' => 'Walk through what happens between an HTTP request reaching Laravel and the response being sent.',
                'expected' => "1. `public/index.php` loads Composer's autoloader and builds the application.\n2. The HTTP kernel bootstraps the framework (config, error handling, facades, service providers).\n3. The request passes through the global middleware stack.\n4. The router matches a route and runs its route middleware.\n5. The controller or closure runs and returns a response.\n6. The response travels back out through the middleware and is sent; terminable middleware runs afterwards.",
                'explanation' => 'Service providers are the key bootstrapping step: they register and boot everything the app uses.',
                'references' => $docs('lifecycle', 'Request Lifecycle')],
            ['topic' => 'Binding', 'type' => T::SingleChoice, 'category' => C::Concept, 'difficulty' => 2,
                'stem' => 'What is the difference between `bind` and `singleton` in the service container?',
                'options' => [
                    ['`singleton` resolves the instance once and returns the same object afterwards; `bind` builds a new one each time', true],
                    ['`bind` caches the instance; `singleton` builds a new one each time', false],
                    ['`singleton` can only bind interfaces', false],
                    ['There is no difference', false],
                ],
                'explanation' => 'A singleton binding is resolved once per application lifecycle (per request under PHP-FPM).',
                'references' => $docs('container', 'Service Container')],
            ['topic' => 'Resolving and auto-wiring', 'type' => T::TrueFalse, 'category' => C::Concept, 'difficulty' => 2,
                'stem' => 'A controller that type-hints a concrete class in its constructor needs an explicit container binding to be resolved.',
                'options' => [['True', false], ['False', true]],
                'explanation' => 'Concrete classes without unresolvable primitive parameters are auto-wired through reflection. Bindings are needed for interfaces and custom construction.',
                'references' => $docs('container', 'Service Container')],
            ['topic' => 'Service providers', 'type' => T::SingleChoice, 'category' => C::Practical, 'difficulty' => 2,
                'stem' => 'Where should you register a container binding, and where should you register an event listener or a macro?',
                'options' => [
                    ['Bindings in `register()`, listeners and macros in `boot()`', true],
                    ['Both in `register()`', false],
                    ['Both in `boot()`', false],
                    ['Bindings in `boot()`, listeners in `register()`', false],
                ],
                'explanation' => '`register()` must only bind into the container; other providers may not be loaded yet. `boot()` runs after every provider has registered.',
                'references' => $docs('providers', 'Service Providers')],
            ['topic' => 'Configuration and environment', 'type' => T::SingleChoice, 'category' => C::Debugging, 'difficulty' => 3,
                'stem' => 'After `php artisan config:cache`, calls to `env(\'APP_KEY\')` in a controller start returning `null`. Why?',
                'options' => [
                    ['With a cached config the `.env` file is no longer loaded, so `env()` only works inside config files', true],
                    ['`config:cache` deletes the `.env` file', false],
                    ['`env()` only works in Blade views', false],
                    ['The key was rotated by the cache command', false],
                ],
                'explanation' => 'Read environment values in `config/*.php` and use `config()` everywhere else.',
                'references' => $docs('configuration', 'Configuration')],

            // Routing and HTTP
            ['topic' => 'Routing', 'type' => T::MultiChoice, 'category' => C::Concept, 'difficulty' => 2,
                'stem' => 'Which routes does `Route::apiResource(\'photos\', PhotoController::class)` register?',
                'options' => [['`GET /photos` (index)', true], ['`GET /photos/create` (create)', false], ['`PUT/PATCH /photos/{photo}` (update)', true], ['`GET /photos/{photo}/edit` (edit)', false], ['`DELETE /photos/{photo}` (destroy)', true]],
                'explanation' => '`apiResource` leaves out `create` and `edit`, the two routes that only show HTML forms.',
                'references' => $docs('controllers#api-resource-routes', 'API Resource Routes')],
            ['topic' => 'Routing', 'type' => T::ShortAnswer, 'category' => C::Practical, 'difficulty' => 2,
                'stem' => 'What does implicit route model binding do with `Route::get(\'/users/{user}\', fn (User $user) => $user)` when no user has the given id?',
                'expected' => 'It throws a ModelNotFoundException, which Laravel turns into a 404 response.',
                'explanation' => 'The `{user}` segment is resolved with `findOrFail`-like behaviour on the primary key (or a custom key).',
                'references' => $docs('routing#route-model-binding', 'Route Model Binding')],
            ['topic' => 'Middleware', 'type' => T::SingleChoice, 'category' => C::Concept, 'difficulty' => 2,
                'stem' => 'Code placed after `$response = $next($request);` in a middleware runs…',
                'options' => [['after the request has been handled, on the way out', true], ['before the controller runs', false], ['only when the request fails', false], ['only for terminable middleware', false]],
                'explanation' => 'Middleware wraps the rest of the pipeline: code before `$next` runs on the way in, code after it on the way out.',
                'references' => $docs('middleware', 'Middleware')],
            ['topic' => 'Controllers', 'type' => T::LongAnswer, 'category' => C::Architecture, 'difficulty' => 3,
                'stem' => 'A controller method has grown to 150 lines: validation, authorization, several database writes and an email. How would you restructure it?',
                'expected' => "- Move validation into a Form Request.\n- Move authorization into a Policy (`authorize` / `Gate`).\n- Move the business logic into a service or action class, with the writes wrapped in `DB::transaction`.\n- Send the email from a queued job or notification after the commit.\n- Return an API Resource. The controller ends up as a few lines that wire these together.",
                'explanation' => 'Thin controllers are easier to test and reuse; each piece gets its own unit or feature test.'],
            ['topic' => 'Form Request validation', 'type' => T::SingleChoice, 'category' => C::Concept, 'difficulty' => 2,
                'stem' => 'When validation in a Form Request fails for a JSON request, what does Laravel return?',
                'options' => [['A 422 response with `message` and an `errors` object keyed by field', true], ['A redirect back with the errors in the session', false], ['A 400 response with plain text', false], ['A 500 error', false]],
                'explanation' => 'For requests that expect JSON, the validation exception is rendered as a 422 JSON response instead of a redirect.',
                'references' => $docs('validation#form-request-validation', 'Form Request Validation')],
            ['topic' => 'Form Request validation', 'type' => T::TrueFalse, 'category' => C::Concept, 'difficulty' => 1,
                'stem' => 'Returning `false` from a Form Request\'s `authorize()` method produces a 403 response.',
                'options' => [['True', true], ['False', false]],
                'explanation' => 'A false `authorize()` throws an AuthorizationException, rendered as 403 Forbidden.'],
            ['topic' => 'API resources', 'type' => T::SingleChoice, 'category' => C::Practical, 'difficulty' => 3,
                'stem' => 'Inside a JsonResource, what does `$this->whenLoaded(\'comments\')` do when the relationship was not eager-loaded?',
                'options' => [['It leaves the key out of the response instead of triggering a query', true], ['It loads the relationship lazily', false], ['It returns an empty array', false], ['It throws an exception', false]],
                'explanation' => 'Conditional relationships keep resources from causing N+1 queries: the controller decides what to load.',
                'references' => $docs('eloquent-resources#conditional-relationships', 'Conditional Relationships')],

            // Eloquent ORM
            ['topic' => 'Models and conventions', 'type' => T::SingleChoice, 'category' => C::Concept, 'difficulty' => 1,
                'stem' => 'By convention, which table does the Eloquent model `OrderItem` use?',
                'options' => [['`order_items`', true], ['`order_item`', false], ['`OrderItems`', false], ['`orderitems`', false]],
                'explanation' => 'The snake_case, plural form of the class name, unless `$table` is set.'],
            ['topic' => 'Models and conventions', 'type' => T::ShortAnswer, 'category' => C::Concept, 'difficulty' => 2,
                'stem' => 'What is mass assignment, and how does Laravel protect against it?',
                'expected' => 'Filling a model from an array (e.g. `User::create($request->all())`). Laravel only fills attributes listed as fillable (or not guarded), so a request can\'t set columns like `is_admin`.',
                'explanation' => 'Pass validated data (`$request->validated()`) and keep the fillable list explicit.'],
            ['topic' => 'One-to-many', 'type' => T::SingleChoice, 'category' => C::Practical, 'difficulty' => 2,
                'stem' => 'A `Post` has many `Comment`s. Which table holds the foreign key?',
                'options' => [['`comments` (`post_id`)', true], ['`posts` (`comment_id`)', false], ['A pivot table `comment_post`', false], ['Both tables', false]],
                'explanation' => 'The "many" side stores the key of the "one" side.'],
            ['topic' => 'Many-to-many', 'type' => T::ShortAnswer, 'category' => C::Concept, 'difficulty' => 2,
                'stem' => 'What is the default name of the pivot table for a many-to-many relationship between `Role` and `User`?',
                'expected' => '`role_user`: both singular model names in alphabetical order, joined by an underscore.',
                'explanation' => 'Pass a second argument to `belongsToMany` to use another table name.'],
            ['topic' => 'Eager loading and N+1', 'type' => T::Coding, 'category' => C::Debugging, 'difficulty' => 3,
                'stem' => "This code runs 101 queries for 100 posts. Fix it.\n\n```php\n\$posts = Post::all();\nforeach (\$posts as \$post) {\n    echo \$post->author->name;\n}\n```",
                'code_language' => 'php',
                'starter_code' => "\$posts = Post::all();\nforeach (\$posts as \$post) {\n    echo \$post->author->name;\n}",
                'expected' => "\$posts = Post::with('author')->get();\nforeach (\$posts as \$post) {\n    echo \$post->author->name;\n}",
                'explanation' => 'Eager loading fetches all authors in one extra query (2 queries in total). `Model::preventLazyLoading()` makes N+1 fail loudly in development.',
                'references' => $docs('eloquent-relationships#eager-loading', 'Eager Loading')],
            ['topic' => 'Eager loading and N+1', 'type' => T::TrueFalse, 'category' => C::Concept, 'difficulty' => 2,
                'stem' => '`withCount(\'comments\')` loads every comment into memory to count them.',
                'options' => [['True', false], ['False', true]],
                'explanation' => 'It adds a `comments_count` column computed by a subquery; no comment models are loaded.'],
            ['topic' => 'Query scopes', 'type' => T::SingleChoice, 'category' => C::Practical, 'difficulty' => 2,
                'stem' => 'Given `public function scopePublished(Builder $query): void`, how do you call it?',
                'options' => [['`Post::published()->get()`', true], ['`Post::scopePublished()->get()`', false], ['`Post::where(\'published\')->get()`', false], ['`Post::scope(\'published\')`', false]],
                'explanation' => 'Local scopes are called without the `scope` prefix.'],
            ['topic' => 'Migrations and indexes', 'type' => T::LongAnswer, 'category' => C::Scenario, 'difficulty' => 4,
                'stem' => 'A list endpoint runs `WHERE user_id = ? ORDER BY created_at DESC LIMIT 20` and gets slow as the table grows. What index would you add, and how do you check that it is used?',
                'expected' => 'A composite index on `(user_id, created_at)`: the equality column first, then the sort column, so MySQL can read the newest rows for the user directly without a filesort. Check with `EXPLAIN` that the index is chosen and that "Using filesort" is gone.',
                'explanation' => 'Indexes are chosen from the actual WHERE and ORDER BY of the query; column order matters.'],
            ['topic' => 'Migrations and indexes', 'type' => T::SingleChoice, 'category' => C::Concept, 'difficulty' => 2,
                'stem' => 'What does `->constrained()->cascadeOnDelete()` on a foreign key column do?',
                'options' => [['Adds a foreign key to the referenced table and deletes child rows when the parent row is deleted', true], ['Soft-deletes the children', false], ['Prevents deleting the parent row', false], ['Only adds an index', false]],
                'explanation' => 'Use `restrictOnDelete()` to block the delete or `nullOnDelete()` to keep the child rows.'],

            // Testing
            ['topic' => 'Feature tests', 'type' => T::SingleChoice, 'category' => C::Practical, 'difficulty' => 2,
                'stem' => 'What does the `RefreshDatabase` trait do in a test?',
                'options' => [['Migrates the database once and wraps each test in a transaction that is rolled back', true], ['Drops and re-creates the database before every test', false], ['Seeds the database before every test', false], ['Uses an in-memory SQLite database', false]],
                'explanation' => 'Rolling back is much faster than re-migrating, which is why each test starts clean.'],
            ['topic' => 'Model factories', 'type' => T::ShortAnswer, 'category' => C::Practical, 'difficulty' => 2,
                'stem' => 'How do you create a user with three posts using factories in one statement?',
                'expected' => '`User::factory()->has(Post::factory()->count(3))->create();` (or the magic `->hasPosts(3)`).',
                'explanation' => 'Factory relationships create the related models with the correct foreign keys.'],
            ['topic' => 'Fakes: queue, mail and HTTP', 'type' => T::MultiChoice, 'category' => C::Practical, 'difficulty' => 3,
                'stem' => 'Which of these are real test fakes or helpers in Laravel?',
                'options' => [['`Queue::fake()` with `Queue::assertPushed()`', true], ['`Mail::fake()` with `Mail::assertSent()`', true], ['`Http::fake()` with `Http::assertSent()`', true], ['`Database::fake()`', false]],
                'explanation' => 'Fakes replace the real implementation and record calls, so you can assert on them without side effects.',
                'references' => $docs('mocking', 'Mocking')],
        ];
    }
}
