<?php

namespace App\Services\Interviews;

use App\Enums\AiGenerationKind;
use App\Enums\AiGenerationStatus;
use App\Enums\CodeLanguage;
use App\Enums\InterviewStatus;
use App\Enums\InterviewTrack;
use App\Enums\InterviewTurnKind;
use App\Enums\Seniority;
use App\Models\AiGeneration;
use App\Models\InterviewProfile;
use App\Models\InterviewResponse;
use App\Models\InterviewSession;
use App\Models\User;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Exceptions\GenerationFailed;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use App\Services\Ai\Prompts\PromptLibrary;
use App\Services\Ai\StructuredResponse;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Runs a mock interview turn by turn. Each turn is one synchronous AI call that evaluates the latest answer and
 * writes the next message. The server decides which kinds of message are allowed (a follow-up while the current
 * question has follow-ups left, a new question while questions are left and time remains, otherwise the end), so
 * the AI can't run past the settings.
 */
class InterviewConductor
{
    public const PROMPT = 'interview_turn/v1';

    private const LANGUAGES = ['none', 'javascript', 'python', 'php', 'typescript', 'sql', 'java', 'cpp'];

    public function __construct(
        private LlmClient $llm,
        private PromptLibrary $prompts,
        private InterviewContext $context,
    ) {}

    /**
     * @param  array{question_count: int, follow_up_depth: int, duration_minutes: int, include_coding: bool, learning_path_ids: list<int>}  $settings
     */
    public function start(User $user, InterviewTrack $track, Seniority $seniority, array $settings, ?InterviewProfile $profile = null): InterviewSession
    {
        $session = new InterviewSession;
        $session->user_id = $user->id;
        $session->interview_profile_id = $profile?->id;
        $session->track = $track;
        $session->seniority = $seniority;
        $session->settings = [...$settings, ...$this->context->choose($user, $settings['learning_path_ids'])];
        $session->status = InterviewStatus::InProgress;
        $session->started_at = now();
        $session->expires_at = now()->addMinutes($settings['duration_minutes']);

        // Ask first, then write: a failed AI call leaves no half-started session behind.
        $turn = $this->turn($user, $session, collect(), ['question'], evaluate: false);

        return DB::transaction(function () use ($session, $turn) {
            $session->save();
            $this->record($session, $turn['response']);
            $this->createResponse($session, $turn['next'], position: 0, parent: null);

            return $session;
        });
    }

    /**
     * @param  array{answer_text?: string|null, code?: string|null, code_language?: string|null, time_complexity?: string|null, space_complexity?: string|null}  $input
     */
    public function answer(User $user, InterviewSession $session, array $input): InterviewSession
    {
        if (! $session->isInProgress()) {
            throw new ConflictHttpException('This interview has ended.');
        }
        $responses = $session->responses()->get();
        $current = $responses->last();
        if (! $current || $current->isAnswered()) {
            throw new ConflictHttpException('There is no question waiting for an answer.');
        }

        $current->answer_text = $input['answer_text'] ?? null;
        $current->code = $current->is_coding ? ($input['code'] ?? null) : null;
        $current->code_language = $current->is_coding ? ($input['code_language'] ?? $current->code_language) : null;
        $current->stated_time_complexity = $current->is_coding ? ($input['time_complexity'] ?? null) : null;
        $current->stated_space_complexity = $current->is_coding ? ($input['space_complexity'] ?? null) : null;
        $current->answered_at = now();

        $turn = $this->turn($user, $session, $responses, $this->allowedNext($session, $responses), evaluate: true);

        return DB::transaction(function () use ($session, $responses, $current, $turn) {
            $evaluation = $turn['evaluation'];
            $current->score = $evaluation['score'];
            $current->evaluation = ['feedback' => $evaluation['feedback'], 'strengths' => $evaluation['strengths'], 'gaps' => $evaluation['gaps']];
            $current->evaluated_at = now();
            $current->save();
            $this->record($session, $turn['response']);

            if ($turn['next']['type'] === 'end') {
                $session->status = InterviewStatus::Evaluating;
                $session->ended_at = now();
                $session->report = ['closing' => $turn['next']['prompt']];
                $session->save();
            } else {
                $parent = $turn['next']['type'] === 'follow_up' ? $this->mainQuestion($responses) : null;
                $this->createResponse($session, $turn['next'], position: $current->position + 1, parent: $parent);
            }

            return $session;
        });
    }

    /** Ends the interview early. The unanswered question stays unanswered; the report is built next. */
    public function end(InterviewSession $session): InterviewSession
    {
        if (! $session->isInProgress()) {
            throw new ConflictHttpException('This interview has already ended.');
        }
        $session->status = InterviewStatus::Evaluating;
        $session->ended_at = now();
        $session->save();

        return $session;
    }

    /**
     * The kinds of message the interviewer may send next.
     *
     * @param  Collection<int, InterviewResponse>  $responses
     * @return list<string>
     */
    public function allowedNext(InterviewSession $session, Collection $responses): array
    {
        $settings = $session->settings;
        $expired = now()->greaterThanOrEqualTo($session->expires_at);
        $questions = $responses->where('kind', InterviewTurnKind::Question)->count();
        $main = $this->mainQuestion($responses);
        $followUps = $main ? $responses->where('parent_id', $main->id)->count() : 0;

        $allowed = [];
        if (! $expired && $main && $followUps < $settings['follow_up_depth']) {
            $allowed[] = 'follow_up';
        }
        if (! $expired && $questions < $settings['question_count']) {
            $allowed[] = 'question';
        } else {
            $allowed[] = 'end';
        }

        return $allowed;
    }

    /**
     * One AI call. Returns the validated evaluation (when asked for) and next message.
     *
     * @param  Collection<int, InterviewResponse>  $responses  the transcript; the last one is being answered
     * @param  list<string>  $allowed
     * @return array{evaluation: array{score: int, feedback: string, strengths: list<string>, gaps: list<string>}|null, next: array{type: string, prompt: string, is_coding: bool, code_language: string|null, topic_id: int|null, question_id: int|null}, response: StructuredResponse}
     */
    private function turn(User $user, InterviewSession $session, Collection $responses, array $allowed, bool $evaluate): array
    {
        $settings = $session->settings;
        $topics = $this->context->topics($settings['topic_ids']);
        $bank = $this->context->bankQuestions($user, $settings['question_ids']);
        $topicIds = [0, ...$topics->pluck('id')->all()];
        $bankIds = [0, ...$bank->pluck('id')->all()];
        $codingAllowed = $settings['include_coding'];

        $asked = $responses->where('kind', InterviewTurnKind::Question)->count();
        $minutesLeft = max(0, (int) now()->diffInMinutes($session->expires_at, false));
        $state = implode("\n", [
            'Interview state:',
            "- Main questions asked: {$asked} of {$settings['question_count']}.",
            "- Follow-ups allowed per main question: {$settings['follow_up_depth']}.",
            "- Minutes left: {$minutesLeft} of {$settings['duration_minutes']}.",
            '- Coding questions allowed: '.($codingAllowed ? 'yes' : 'no').'.',
            '- Allowed next message types: '.implode(', ', $allowed).'.',
            '- There is an answer to evaluate: '.($evaluate ? 'yes, the last turn in the transcript' : 'no, this is the start').'.',
        ]);

        $transcript = $responses->map(fn (InterviewResponse $r) => array_filter([
            'type' => $r->kind->value,
            'interviewer' => $r->prompt,
            'is_coding' => $r->is_coding ?: null,
            'candidate_answer' => $r->answer_text,
            'candidate_code' => $r->code,
            'code_language' => $r->code ? $r->code_language : null,
            'stated_time_complexity' => $r->stated_time_complexity,
            'stated_space_complexity' => $r->stated_space_complexity,
        ], fn ($v) => $v !== null))->values()->all();
        $json = fn (mixed $v) => (string) json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $message = implode("\n\n", array_filter([
            $state,
            $topics->isNotEmpty() ? PromptLibrary::data('topics', $json($topics->all())) : 'No topic list: use general knowledge of the subject.',
            $bank->isNotEmpty() ? PromptLibrary::data('bank_questions', $json($bank->all())) : null,
            PromptLibrary::data('transcript', $json($transcript)),
        ]));

        $schema = function (JsonSchema $s) use ($evaluate, $allowed, $topicIds, $bankIds, $codingAllowed) {
            $next = $s->object([
                'type' => $s->string()->enum($allowed)->required(),
                'prompt' => $s->string()->required(),
                'is_coding' => $s->boolean()->required(),
                'code_language' => $s->string()->enum($codingAllowed ? self::LANGUAGES : ['none'])->required(),
                'topic_id' => $s->integer()->enum($topicIds)->required(),
                'question_id' => $s->integer()->enum($bankIds)->required(),
            ])->withoutAdditionalProperties()->required();

            return $evaluate ? [
                'evaluation' => $s->object([
                    'score' => $s->integer()->min(0)->max(10)->required(),
                    'feedback' => $s->string()->required(),
                    'strengths' => $s->array()->items($s->string())->required(),
                    'gaps' => $s->array()->items($s->string())->required(),
                ])->withoutAdditionalProperties()->required(),
                'next' => $next,
            ] : ['next' => $next];
        };

        $response = $this->llm->structured(
            $this->prompts->render(self::PROMPT, ['track' => $session->track->label(), 'seniority' => $session->seniority->value]),
            [LlmMessage::user($message)],
            $schema,
            LlmOptions::sync(),
        );
        if ($response->data === []) {
            throw new GenerationFailed('The AI interviewer returned output that is not valid JSON.');
        }

        $validator = Validator::make($response->data, [
            'evaluation' => [$evaluate ? 'required' : 'prohibited', 'array'],
            'evaluation.score' => ['required_with:evaluation', 'integer', 'between:0,10'],
            'evaluation.feedback' => ['required_with:evaluation', 'string', 'max:3000'],
            'evaluation.strengths' => ['present_with:evaluation', 'array', 'max:5'],
            'evaluation.strengths.*' => ['string', 'max:300'],
            'evaluation.gaps' => ['present_with:evaluation', 'array', 'max:5'],
            'evaluation.gaps.*' => ['string', 'max:300'],
            'next' => ['required', 'array'],
            'next.type' => ['required', Rule::in($allowed)],
            'next.prompt' => ['required', 'string', 'max:4000'],
            'next.is_coding' => ['required', 'boolean'],
            'next.code_language' => ['required', Rule::in(self::LANGUAGES)],
            'next.topic_id' => ['required', 'integer', Rule::in($topicIds)],
            'next.question_id' => ['required', 'integer', Rule::in($bankIds)],
        ]);
        if ($validator->fails()) {
            throw new GenerationFailed('The AI interviewer returned an invalid turn: '.$validator->errors()->first());
        }
        $data = $validator->validated();
        $next = $data['next'];
        $coding = $codingAllowed && $next['type'] !== 'end' && $next['is_coding'];
        $language = $coding && $next['code_language'] !== 'none' ? $next['code_language'] : ($coding ? CodeLanguage::JavaScript->value : null);

        return [
            'evaluation' => $evaluate ? [
                'score' => (int) $data['evaluation']['score'],
                'feedback' => $data['evaluation']['feedback'],
                'strengths' => array_values($data['evaluation']['strengths']),
                'gaps' => array_values($data['evaluation']['gaps']),
            ] : null,
            'next' => [
                'type' => $next['type'],
                'prompt' => $next['prompt'],
                'is_coding' => $coding,
                'code_language' => $language,
                'topic_id' => $next['topic_id'] ?: null,
                'question_id' => $next['question_id'] ?: null,
            ],
            'response' => $response,
        ];
    }

    /**
     * @param  array{type: string, prompt: string, is_coding: bool, code_language: string|null, topic_id: int|null, question_id: int|null}  $next
     */
    private function createResponse(InterviewSession $session, array $next, int $position, ?InterviewResponse $parent): void
    {
        $response = new InterviewResponse;
        $response->interview_session_id = $session->id;
        $response->parent_id = $parent?->id;
        $response->kind = $parent ? InterviewTurnKind::FollowUp : InterviewTurnKind::Question;
        $response->position = $position;
        $response->prompt = $next['prompt'];
        $response->is_coding = $next['is_coding'];
        $response->code_language = $next['code_language'];
        // A follow-up is about the same topic as its question.
        $response->topic_id = $parent ? $parent->topic_id : $next['topic_id'];
        $response->question_id = $parent ? null : $next['question_id'];
        $response->save();
    }

    /**
     * The main question the conversation is currently on.
     *
     * @param  Collection<int, InterviewResponse>  $responses
     */
    private function mainQuestion(Collection $responses): ?InterviewResponse
    {
        return $responses->where('kind', InterviewTurnKind::Question)->last();
    }

    /** Records the turn's tokens as an `interview` generation, so they count toward the daily budget. */
    private function record(InterviewSession $session, StructuredResponse $response): void
    {
        $generation = new AiGeneration;
        $generation->user_id = $session->user_id;
        $generation->kind = AiGenerationKind::Interview;
        $generation->params = ['interview_session_id' => $session->id, 'prompt' => self::PROMPT];
        $generation->status = AiGenerationStatus::Succeeded;
        $generation->output = ['interview_session_id' => $session->id];
        $generation->provider = $response->provider;
        $generation->model = $response->model;
        $generation->input_tokens = $response->inputTokens;
        $generation->output_tokens = $response->outputTokens;
        $generation->completed_at = now();
        $generation->save();
    }
}
