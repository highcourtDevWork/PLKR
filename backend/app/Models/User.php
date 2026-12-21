<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name', 'email', 'password',
    'timezone', 'desired_retention', 'daily_new_limit', 'daily_review_limit', 'ai_use_notes_context', 'settings',
    'study_weekdays', 'study_minutes_per_day',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Mirrors the column defaults so a freshly created model (e.g. right after registration) has them in memory.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timezone' => 'UTC',
        'desired_retention' => 0.90,
        'daily_new_limit' => 20,
        'daily_review_limit' => 200,
        'ai_use_notes_context' => true,
        'settings' => null,
        'study_weekdays' => null,
        'study_minutes_per_day' => 180,
    ];

    protected static function booted(): void
    {
        // Remove revision schedules (and, by cascade, their logs) before the user's other rows cascade.
        // Schedules are reachable from users three ways (directly, via flashcards, via questions) with logs
        // one level below; MySQL 9's SQL-layer foreign keys (innodb_native_foreign_keys=OFF) leave orphaned
        // schedules in that shape. Deleting them first is correct on every MySQL version.
        static::deleting(fn (User $user) => $user->revisionSchedules()->delete());
    }

    /** @return HasMany<AiConversation, $this> */
    public function aiConversations(): HasMany
    {
        return $this->hasMany(AiConversation::class);
    }

    /** @return HasMany<AiGeneration, $this> */
    public function aiGenerations(): HasMany
    {
        return $this->hasMany(AiGeneration::class);
    }

    /** @return HasMany<Flashcard, $this> */
    public function flashcards(): HasMany
    {
        return $this->hasMany(Flashcard::class);
    }

    /** @return HasMany<LearningPath, $this> */
    public function learningPaths(): HasMany
    {
        return $this->hasMany(LearningPath::class);
    }

    /** @return HasMany<LearningResource, $this> */
    public function resources(): HasMany
    {
        return $this->hasMany(LearningResource::class);
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /** @return HasMany<Quiz, $this> */
    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    /** @return HasMany<RevisionSchedule, $this> */
    public function revisionSchedules(): HasMany
    {
        return $this->hasMany(RevisionSchedule::class);
    }

    /** @return HasMany<RevisionLog, $this> */
    public function revisionLogs(): HasMany
    {
        return $this->hasMany(RevisionLog::class);
    }

    /** @return HasMany<InterviewProfile, $this> */
    public function interviewProfiles(): HasMany
    {
        return $this->hasMany(InterviewProfile::class);
    }

    /** @return HasMany<UserVocabulary, $this> */
    public function vocabulary(): HasMany
    {
        return $this->hasMany(UserVocabulary::class);
    }

    /** @return HasMany<PracticeSubmission, $this> */
    public function practiceSubmissions(): HasMany
    {
        return $this->hasMany(PracticeSubmission::class);
    }

    /** @return HasMany<InterviewSession, $this> */
    public function interviewSessions(): HasMany
    {
        return $this->hasMany(InterviewSession::class);
    }

    /** @return HasMany<WeeklyPlan, $this> */
    public function weeklyPlans(): HasMany
    {
        return $this->hasMany(WeeklyPlan::class);
    }

    /**
     * The ISO weekdays (1 = Monday ... 7 = Sunday) the user studies on, sorted. Saturday and Sunday by default.
     *
     * @return list<int>
     */
    public function studyWeekdays(): array
    {
        $days = array_values(array_unique(array_map('intval', $this->study_weekdays ?: [6, 7])));
        sort($days);

        return $days;
    }

    /** @return HasMany<Tag, $this> */
    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'desired_retention' => 'float',
            'daily_new_limit' => 'integer',
            'daily_review_limit' => 'integer',
            'ai_use_notes_context' => 'boolean',
            'settings' => 'array',
            'study_weekdays' => 'array',
            'study_minutes_per_day' => 'integer',
        ];
    }
}
