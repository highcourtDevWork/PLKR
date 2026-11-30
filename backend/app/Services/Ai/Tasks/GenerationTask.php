<?php

namespace App\Services\Ai\Tasks;

use App\Models\AiGeneration;
use App\Models\Topic;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Exceptions\GenerationFailed;
use App\Services\Ai\LlmMessage;
use App\Services\Ai\LlmOptions;
use App\Services\Ai\Prompts\PromptLibrary;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Validator;

/**
 * A queued generation, run by RunAiGeneration. run() calls the model, validates the whole output, then
 * writes everything in one transaction: invalid output fails the generation with nothing inserted.
 */
abstract class GenerationTask
{
    public function __construct(
        protected LlmClient $llm,
        protected PromptLibrary $prompts,
    ) {}

    /**
     * @return array<string, mixed> the generation's output (created ids)
     *
     * @throws GenerationFailed
     */
    abstract public function run(AiGeneration $generation): array;

    /**
     * Calls the model for JSON and records usage on the generation at once, so tokens count even when the
     * output is then rejected.
     *
     * @param  Closure(JsonSchema): array<string, Type>  $schema
     * @return array<mixed>
     */
    protected function ask(AiGeneration $generation, string $system, string $prompt, Closure $schema): array
    {
        $response = $this->llm->structured($system, [LlmMessage::user($prompt)], $schema, LlmOptions::queued());

        $generation->provider = $response->provider;
        $generation->model = $response->model;
        $generation->input_tokens = $response->inputTokens;
        $generation->output_tokens = $response->outputTokens;

        if ($response->data === []) {
            throw new GenerationFailed('The AI returned output that is not valid JSON.');
        }

        return $response->data;
    }

    /**
     * @param  array<mixed>  $data
     * @param  array<string, mixed>  $rules
     * @param  string  $at  where $data sits in the whole output, for the error message (e.g. "questions.2")
     * @return array<string, mixed>
     *
     * @throws GenerationFailed
     */
    protected function validate(array $data, array $rules, string $at = ''): array
    {
        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            $key = (string) array_key_first($validator->errors()->messages());

            $this->fail(ltrim("{$at}.{$key}", '.'), $validator->errors()->first($key));
        }

        return $validator->validated();
    }

    /** @throws GenerationFailed */
    protected function fail(string $at, string $message): never
    {
        throw new GenerationFailed("The AI returned invalid output ({$at}): {$message}");
    }

    /** The generation's topic, which may have been deleted since it was requested. */
    protected function topic(AiGeneration $generation): Topic
    {
        return $generation->topic ?? throw new GenerationFailed('The topic no longer exists.');
    }
}
