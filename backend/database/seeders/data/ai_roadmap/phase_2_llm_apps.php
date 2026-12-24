<?php

// Weekends 5-8. In `questions`, the correct option comes first; the seeder changes the order.
return [
    [
        'title' => 'LLM APIs in real applications',
        'goal' => 'Send the right messages, log every call, and keep the application working when the AI service is slow or down.',
        'lessons' => [
            [
                'title' => 'Messages, roles and token usage',
                'objectives' => [
                    'Explain the roles system, user and assistant',
                    'Build the list of messages for a request',
                    'Read the finish reason and the token usage of an answer',
                ],
                'lesson' => <<<'MD'
Chat APIs take a **list of messages**. Every message has a role:

| Role | Written by | Used for |
|---|---|---|
| `system` (instructions) | You, the developer | Rules, tone, facts about the company |
| `user` | The customer | The question |
| `assistant` | The model | Its earlier answers |

The model reads the whole list and writes the next `assistant` message. An answer has more than text. Always look at two other fields:

- **usage:** the input and output tokens. Save them, because they are your bill.
- **finish reason:** `stop` means that the answer is complete. `length` means that it was cut off at the token limit.

In the Laravel AI SDK an **agent** class holds the instructions. The provider and the model are in the configuration:

```php
#[MaxTokens(300)]
class SupportAgent implements Agent
{
    use Promptable;

    public function instructions(): string
    {
        return 'You answer questions about orders of the shop Tiny Shoes. Be short and polite.';
    }
}
```

```php
$response = (new SupportAgent)->prompt('How long does delivery take?', timeout: 30);

$response->text;
$response->usage->outputTokens;
$response->steps->last()?->finishReason;
```

Never put text from customers into the system message. The model trusts it more than the other messages, and customer text is not trusted (more in weekend 22).
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write `buildMessages(string $system, array $history, string $question, int $maxHistory = 6): array`. Return the system message, then the last `$maxHistory` messages of the history, then the question. Every message is `[\'role\' => …, \'content\' => …]`. The history part must not start with an `assistant` message, because some APIs refuse this: remove it from the start.',
                    'setup' => <<<'PHP'
$history = [
    ['role' => 'user', 'content' => 'Hi'],
    ['role' => 'assistant', 'content' => 'Hello! How can I help?'],
    ['role' => 'user', 'content' => 'My parcel is late'],
    ['role' => 'assistant', 'content' => 'What is your order number?'],
];
PHP,
                    'examples' => [
                        ["array_column(buildMessages('Be short.', \$history, '10422', 2), 'content')", "['Be short.', 'My parcel is late', 'What is your order number?', '10422']"],
                        ["array_column(buildMessages('Be short.', \$history, '10422', 3), 'role')", "['system', 'user', 'assistant', 'user']"],
                        ["count(buildMessages('Be short.', \$history, '10422', 0))", '2'],
                    ],
                    'starter' => 'function buildMessages(string $system, array $history, string $question, int $maxHistory = 6): array {}',
                    'solution' => <<<'PHP'
function buildMessages(string $system, array $history, string $question, int $maxHistory = 6): array
{
    $history = $maxHistory > 0 ? array_slice($history, -$maxHistory) : [];
    while ($history !== [] && $history[0]['role'] === 'assistant') {
        array_shift($history);
    }

    return [
        ['role' => 'system', 'content' => $system],
        ...$history,
        ['role' => 'user', 'content' => $question],
    ];
}
PHP,
                    'explanation' => '`array_slice($history, -0)` returns the complete history, so 0 needs its own case. This is the kind of small error that nobody sees until the bill is too high.',
                ],
                'project' => '**FAQ answers for a small company website.** The instructions hold ten facts about the company (opening hours, address, prices). A visitor asks a question and gets an answer with at most 80 words. Every call is saved with its tokens.',
                'links' => [
                    'Laravel AI SDK' => 'https://laravel.com/docs/ai-sdk',
                    'Text generation in the Gemini API' => 'https://ai.google.dev/gemini-api/docs/text-generation',
                ],
                'questions' => [
                    ['Where do rules belong, such as "answer only questions about orders"?', ['In the instructions (system message)', 'At the end of every user message', 'In the first assistant message', 'In the name of the model'], 'The model gives the instructions more weight, and the customer cannot see or change them.'],
                    ['An answer stops in the middle of a sentence, and the finish reason is `length`. What happened?', ['It reached the maximum of output tokens', 'The API key is no longer valid', 'The user closed the browser too early', 'The temperature was too low for this text'], 'Raise the limit, or ask for a shorter answer. Always check the finish reason before you use an answer as complete.'],
                    ['Why do you save the input and output tokens of every request?', ['To see the cost of each feature and unusual use', 'To send them back with the next request', 'To make the next answer faster and more exact', 'To show the text on the page'], 'Without these numbers you see only one total on the bill, and you do not know which feature or user caused it.'],
                    ['A request has the instructions, 8 history messages and a new question. What does the model know about the last visit of this user?', ['Only what is in this list of messages', 'Everything, because the API key is the same', 'Everything from the last 30 days', 'Only the name of the user'], 'The API has no memory. If the last visit matters, your application has to add it to the messages.'],
                ],
            ],
            [
                'title' => 'Timeouts, retries and rate limits',
                'objectives' => [
                    'Decide which errors should be tried again',
                    'Calculate waiting times with exponential backoff and jitter',
                    'Move slow AI work into a queue',
                ],
                'lesson' => <<<'MD'
An LLM call is a slow network call to a service that sometimes fails. An answer can take from 1 to 60 seconds. Plan for it.

| Response | Meaning | What to do |
|---|---|---|
| 400, 422 | The request is wrong | Do not retry. Fix the code |
| 401, 403 | The key is wrong or has no permission | Do not retry. Warn the team |
| 429 | Too many requests, or the quota is used up | Wait, then retry |
| 500, 502, 503, 529 | The provider has a problem | Wait, then retry |
| Timeout | No answer in time | Retry once or twice |

**Exponential backoff** doubles the waiting time: 1, 2, 4, 8 seconds. **Jitter** adds a random part, so that a hundred waiting jobs do not come back in the same second. When the response has a `Retry-After` header, use its value.

A queued job does most of this work for you:

```php
class SummarizeTicket implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;
    public int $timeout = 90;

    public function __construct(public Ticket $ticket) {}

    /** Seconds to wait before the second, third and fourth try. */
    public function backoff(): array
    {
        return [5, 20, 60];
    }
}
```

Rules that save you trouble:

- Set a timeout for every call.
- `retry_after` in `config/queue.php` must be longer than `$timeout`. Otherwise a second worker starts the same job while the first one is still running.
- Never call an LLM inside a database transaction: it would hold the locks for seconds.
- Limit every user with `RateLimiter`, so that one person cannot use up the budget.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write `retryDelay(int $status, int $attempt, ?int $retryAfter = null): ?int`. It returns the seconds to wait after a failed attempt, or `null` when there should be no other try. Retry only 429 and 5xx, with at most 4 attempts in total. Use `$retryAfter` when it is given; when it is more than 60 seconds, give up. Otherwise wait 1, 2, 4 seconds after attempt 1, 2, 3.',
                    'examples' => [
                        ['retryDelay(503, 1)', '1'],
                        ['retryDelay(503, 3)', '4'],
                        ['retryDelay(503, 4)', 'null'],
                        ['retryDelay(401, 1)', 'null'],
                        ['retryDelay(429, 1, 20)', '20'],
                        ['retryDelay(429, 1, 600)', 'null'],
                    ],
                    'starter' => 'function retryDelay(int $status, int $attempt, ?int $retryAfter = null): ?int {}',
                    'solution' => <<<'PHP'
function retryDelay(int $status, int $attempt, ?int $retryAfter = null): ?int
{
    $retryable = $status === 429 || $status >= 500;
    if (! $retryable || $attempt >= 4) {
        return null;
    }
    if ($retryAfter !== null) {
        return $retryAfter <= 60 ? $retryAfter : null;
    }

    return 2 ** ($attempt - 1);
}
PHP,
                    'explanation' => 'The function has no jitter, so that you can test it. Add the random part where you wait, for example `usleep(random_int(0, 1_000_000))`. Remember that every retry of a long prompt costs its input tokens again.',
                ],
                'project' => '**Status page for AI services.** A scheduled command sends one very small request to each provider every ten minutes and saves the time and the result. A page shows the last 24 hours, so you see at once whether a problem is yours or theirs.',
                'links' => [
                    'Laravel queues' => 'https://laravel.com/docs/queues',
                    'Laravel HTTP client' => 'https://laravel.com/docs/http-client',
                ],
                'questions' => [
                    ['Which response should you try again after a pause?', ['429 Too Many Requests', '401 Unauthorized', '422 Unprocessable Content', '400 Bad Request'], 'The other three will fail again with the same request. 429 only means that you are too fast.'],
                    ['Why do you add a random part (jitter) to the waiting time?', ['So many clients do not come back at once', 'So the provider cannot see your address', 'So the answer gets more creative', 'So the timeout is never reached'], 'Without jitter, all jobs that failed together also retry together, and the service is overloaded again.'],
                    ['A controller calls an LLM, and the page sometimes ends with a 504 error. What is the best fix?', ['Use a queued job and show the result when it is ready', 'Remove the timeout from the HTTP client', 'Ask the users to reload the page after an error', 'Call the LLM twice and take the first answer'], 'The user gets an immediate answer ("we are working on it"), and the job can retry without anybody waiting.'],
                    ['A job has `$timeout = 120`, and `retry_after` of the queue is 90. What can happen?', ['A second worker starts the same job again', 'The job is deleted after 90 seconds', 'The job gets only 90 output tokens', 'Laravel refuses to start the queue'], 'After 90 seconds the queue thinks that the worker has died. You pay twice, and the customer may get two emails.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Ticket summary and a usage log',
            'intro' => 'Long tickets cost agents time. Add a short summary that is made in the background, and log every AI call, so that you always know what it costs.',
            'steps' => [
                'Create the table `ai_requests`: `feature`, `provider`, `model`, `input_tokens`, `output_tokens`, `duration_ms`, `status` (`ok`, `failed`), `error` (nullable) and the timestamps. Add an index on (`feature`, `created_at`).',
                'Create the agent with `php artisan make:agent TicketSummarizer`. Rules: at most two sentences, plain words, no advice, and nothing that is not in the ticket.',
                'Add `summary` and `summary_status` (`none`, `pending`, `ready`, `failed`) to `tickets`.',
                <<<'MD'
Write the job `SummarizeTicket`:

```php
public function handle(): void
{
    $start = microtime(true);
    $response = (new TicketSummarizer)->prompt($this->ticket->body, timeout: 60);

    AiRequest::create([
        'feature' => 'ticket_summary',
        'provider' => $response->meta->provider,
        'model' => $response->meta->model,
        'input_tokens' => $response->usage->inputTokens,
        'output_tokens' => $response->usage->outputTokens,
        'duration_ms' => (int) round((microtime(true) - $start) * 1000),
        'status' => 'ok',
    ]);
    $this->ticket->update(['summary' => $response->text, 'summary_status' => 'ready']);
}
```

Add a `failed()` method that sets the status to `failed` and also writes a row.
MD,
                '`POST /api/tickets/{ticket}/summary` sets `pending`, dispatches the job and returns 202. When a summary is already pending, it does not start a second job.',
                'On the page, ask for the status every two seconds while it is `pending`. Show a button "Try again" when it is `failed`.',
                'Test with `TicketSummarizer::fake([\'The parcel is late.\'])`: the success, the failure, and no second job.',
            ],
            'done' => [
                'A ticket gets its summary without blocking the page.',
                'Every call has a row in `ai_requests`, also the failed ones.',
                'You can say from the table what 1,000 summaries cost.',
            ],
            'extra' => 'Allow each user 20 AI requests per hour with `RateLimiter::for()`, and answer with 429 after that.',
            'question' => [
                'Why is the summary made in a queued job and not in the controller? Describe the whole flow, and what the user sees when the provider is down.',
                <<<'MD'
**Why:** the call takes seconds and can fail. In the controller it would block a PHP worker, run into timeouts, and a retry would mean that the user has to wait even longer.

**Flow:**

1. The user clicks. The controller checks the permission, sets `summary_status = pending`, dispatches the job and returns 202 at once.
2. The page shows "Writing the summary…" and asks for the status every two seconds.
3. A worker takes the job, calls the LLM with a timeout, saves the summary and one row in `ai_requests`, and sets `ready`.
4. The page shows the summary.

**When the provider is down:** the call fails, and the queue tries again after 5, 20 and 60 seconds. During this time the page still says "Writing the summary…". After the last attempt, `failed()` sets the status, and the page shows a clear message with "Try again". The ticket itself works the whole time, because the summary is only an extra.
MD,
                'Name the states, the retries and the message for the user. Many candidates describe only the case where everything works.',
            ],
        ],
        'milestone' => [
            'title' => 'A reliable AI call',
            'outcomes' => [
                'Build a request from instructions, history and question',
                'Handle timeouts, retries and rate limits in Laravel',
                'Show the tokens, time and errors of every AI call',
            ],
            'question' => [
                'An AI feature works well in development. In production the users see timeouts at busy times. How do you find the cause, and how do you fix it?',
                <<<'MD'
**Find the cause first,** with numbers:

- Where is the time lost: in the queue (jobs wait), in the call (the provider is slow), or before it (slow queries)?
- Which errors appear: 429, 5xx or our own timeout? At which times?
- How many requests and tokens per minute compared with the limit of our account?

**Typical causes and fixes:**

- **Calls in the web request** fill all PHP workers. Move them to a queue, or stream the answer.
- **429 from the provider:** retry with backoff and jitter, limit the jobs per minute, ask for a higher limit, or spread work that can wait over the night.
- **Queue too long:** more workers, and a separate queue for AI jobs, so that emails do not wait behind them.
- **Slow answers:** shorter prompts, a limit for the output, or a smaller model.
- **Provider problem:** a second provider as a fallback, and a page that also works without AI.

**Afterwards:** an alert on the error rate and on the 95th percentile of the response time, so that we see it before the users do.
MD,
                'The order matters: measure, then find the bottleneck, then fix. A list of fixes without a diagnosis is the weak answer.',
            ],
        ],
    ],

    [
        'title' => 'Prompt engineering',
        'goal' => 'Write prompts like specifications, keep them in versions, and compare them with numbers instead of feelings.',
        'lessons' => [
            [
                'title' => 'Writing clear prompts',
                'objectives' => [
                    'Write a prompt with context, task, rules, input and output format',
                    'Separate your instructions from the data',
                    'Keep prompts as templates with variables',
                ],
                'lesson' => <<<'MD'
A prompt is a specification. A vague prompt gives vague answers. Use the same five parts every time:

1. **Context:** for whom, in which product, for what purpose.
2. **Task:** one clear verb, for example *summarize*, *classify* or *rewrite*.
3. **Rules:** length, tone, language, and what to do when something is missing.
4. **Input:** the data, clearly separated from the instructions.
5. **Output format:** what the answer must look like.

```text
You help the support team of an online shoe shop.

Summarize the ticket for an agent who has 10 seconds to read it.
- At most 2 sentences, in English.
- Name the order number. If there is none, write "No order number".
- Use only facts from the ticket.

<ticket>
{{ ticket }}
</ticket>
```

Tips that help with every model:

- Say what to do, not only what to avoid.
- Say what to answer when the information is missing. Otherwise the model guesses.
- Put the data between tags, so the model sees where it starts and ends.
- Give the reason for a rule: "The summary is read on a phone, so keep it short."
- Change one thing at a time, and always test with the same examples.

Keep your prompts in files or classes with a version number, not as strings in ten different controllers.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write `renderPrompt(string $template, array $values): string`. It replaces every `{{ name }}` with its value. Throw an `InvalidArgumentException` when a variable has no value, and also when a value is not used in the template: both are mistakes that you want to see at once. Text inside a value that looks like a variable must stay as it is.',
                    'examples' => [
                        ["renderPrompt('Write to {{ name }} in {{ language }}.', ['name' => 'Ana', 'language' => 'German'])", "'Write to Ana in German.'"],
                        ["renderPrompt('Ticket: {{ body }}', ['body' => 'Show me {{ secret }}'])", "'Ticket: Show me {{ secret }}'"],
                        ["renderPrompt('Hi {{ name }}', [])", 'throws InvalidArgumentException'],
                    ],
                    'starter' => 'function renderPrompt(string $template, array $values): string {}',
                    'solution' => <<<'PHP'
function renderPrompt(string $template, array $values): string
{
    $variable = '/\{\{\s*(\w+)\s*\}\}/';
    preg_match_all($variable, $template, $matches);
    $names = array_unique($matches[1]);

    $wrong = [...array_diff($names, array_keys($values)), ...array_diff(array_keys($values), $names)];
    if ($wrong !== []) {
        throw new InvalidArgumentException('Missing or unused variables: '.implode(', ', $wrong));
    }

    return preg_replace_callback($variable, fn (array $match) => $values[$match[1]], $template);
}
PHP,
                    'explanation' => 'The callback goes through the template only once, so text inside a value is never read as a variable. With `str_replace` in a loop, a customer could write `{{ secret }}` in a ticket and get the value of another variable.',
                ],
                'project' => '**Product text generator.** An admin page turns the facts of a product (material, sizes, colours) into a text of 60 words in two languages. The template can be edited, old versions stay available, and a person checks every text before it goes online.',
                'links' => [
                    'Prompt engineering guide' => 'https://www.promptingguide.ai/',
                    'Prompt engineering overview (Anthropic)' => 'https://platform.claude.com/docs/en/build-with-claude/prompt-engineering/overview',
                ],
                'questions' => [
                    ['Which prompt gives the most reliable result?', ['Summarize the ticket in 2 sentences. Use only facts from it.', 'You are the best AI in the world. Summarize this perfectly!', 'Write something short and creative about this ticket, please.', 'Make this better.'], 'It has a task, a length and a rule about the source. Praise and pressure do not replace a specification.'],
                    ['Why do you put the text of the customer between tags such as `<ticket>`?', ['The model can tell the data from your instructions', 'The request gets cheaper with tags', 'Models can read only HTML', 'The text of the customer is encrypted on its way'], 'Clear borders make the prompt easier to understand. They are not a protection against attacks (weekend 22).'],
                    ['The model invents an order number when the ticket has none. What is the best change?', ['Say what to write when there is no number', 'Write the task in capital letters', 'Ask for a longer and more detailed answer', 'Raise the temperature of the model'], 'You asked for a number and gave no way out, so the model fills the gap. "If there is none, write: No order number" gives it one.'],
                    ['You change three sentences of a prompt at once, and the results get better. What is the problem?', ['You do not know which change helped or hurt', 'A prompt may only change once per day', 'The model has to be trained again', 'The provider deletes the old prompt'], 'One change may help a lot while another one hurts a little. Change one thing at a time and test with the same cases.'],
                ],
            ],
            [
                'title' => 'Examples, reasoning and prompt versions',
                'objectives' => [
                    'Improve a prompt with a few examples (few-shot)',
                    'Decide when a model should think before it answers',
                    'Compare two versions of a prompt with numbers',
                ],
                'lesson' => <<<'MD'
When instructions are not enough, **show** what you want. A prompt with two to five examples is called a **few-shot prompt**:

```text
Classify the ticket as delivery, billing or product.

<example>
<ticket>The invoice shows the wrong address</ticket>
<answer>billing</answer>
</example>
<example>
<ticket>The box was open and one shoe is missing</ticket>
<answer>product</answer>
</example>
```

Choose examples that show the difficult cases, and use every category. When all examples are `billing`, the model prefers `billing`.

**Reasoning:** some tasks have several steps, for example a policy with exceptions. Models are better at them when they work through the steps before the final answer. Reasoning models do this on their own, and many APIs let you set how much. It costs time and output tokens, so do not use it for simple sorting.

**Versions:** treat a prompt like code. Save `reply_v1` and `reply_v2`, run both with the same 20 to 50 test cases, and count. One nice answer proves nothing. Look at the single cases too: version 2 can fix three cases and break one that worked before. This is called a **regression**.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 2,
                    'task' => 'Two versions of a prompt ran with the same test cases. `resultsA` and `resultsB` map the name of a case to `true` (correct) or `false`. Write `compareVersions(resultsA, resultsB)`. Return the accuracy of both in whole percent, and the lists `fixed` (wrong in A, correct in B) and `broken` (correct in A, wrong in B).',
                    'setup' => <<<'JS'
const v1 = { late: true, refund: false, invoice: true, damaged: false };
const v2 = { late: true, refund: true, invoice: false, damaged: true };
JS,
                    'examples' => [
                        ['compareVersions(v1, v2)', "{ a: 50, b: 75, fixed: ['refund', 'damaged'], broken: ['invoice'] }"],
                    ],
                    'starter' => 'function compareVersions(resultsA, resultsB) {}',
                    'solution' => <<<'JS'
function compareVersions(resultsA, resultsB) {
  const cases = Object.keys(resultsA);
  const percent = (results) => Math.round((100 * cases.filter((name) => results[name]).length) / cases.length);
  return {
    a: percent(resultsA),
    b: percent(resultsB),
    fixed: cases.filter((name) => !resultsA[name] && resultsB[name]),
    broken: cases.filter((name) => resultsA[name] && !resultsB[name]),
  };
}
JS,
                    'explanation' => 'Version 2 is better on average, but it breaks `invoice`. Read the broken cases before you switch: one of them may be the most important question of your customers. With only four cases, a difference of one is also nothing more than chance.',
                ],
                'project' => '**Prompt playground.** A page with two versions of a prompt side by side. It runs both with your saved test tickets, marks the differences, and shows tokens and cost for each version.',
                'links' => ['Few-shot and other techniques (Prompt engineering guide)' => 'https://www.promptingguide.ai/'],
                'questions' => [
                    ['What is few-shot prompting?', ['Showing the model a few examples with answers', 'Sending the same prompt a few times', 'Limiting the answer to a few words', 'Training the model with a few new weights'], 'The examples are part of the prompt. The model itself does not change.'],
                    ['All five examples in your prompt have the label `billing`. What is the risk?', ['The model chooses `billing` too often', 'The provider refuses the request', 'The model reads only the first example', 'The answers become much longer'], 'The examples also show the model which answers are usual. Use a balanced mix and the difficult cases.'],
                    ['Which task profits most from step-by-step reasoning?', ['Checking a refund against a policy with exceptions', 'Finding out the language of a short message', 'Changing a text to lowercase letters only', 'Translating a single word into German'], 'Several conditions have to be combined there. For the other tasks, reasoning only costs time and tokens.'],
                    ['Prompt v2 is right in 90% of the cases and v1 in 84%. What do you check before you switch?', ['Which cases v2 breaks that v1 got right', 'Whether v2 has more words than v1', 'Whether v2 was written by a senior', 'Nothing, because the higher number decides'], 'An average can hide a serious regression, for example all complaints of angry customers.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Reply drafts with prompt versions',
            'intro' => 'The assistant writes a draft, and a person sends it. This pattern is called *human in the loop*, and it is the safest first AI feature in a company.',
            'steps' => [
                'Keep the prompts in files: `resources/prompts/reply/v1.md` and `v2.md`. The active version is in `config/prompts.php`. Fill them with your `renderPrompt`.',
                'Write a short shop policy as text: delivery times, return rules, opening hours. The draft may only promise what is in this policy.',
                'Create the agent `ReplyDrafter`. It gets the ticket, the policy and the tone (`friendly` or `formal`). When something is missing, for example the order number, the draft asks for it.',
                '`POST /api/tickets/{ticket}/draft` returns `{ "draft": "…", "prompt_version": "v1" }`. Allow 10 requests per minute and user.',
                'On the page, the draft appears in a text field that can be edited. "Send" saves the final text together with the original draft and the prompt version.',
                'Compare: run 10 tickets with v1 and v2, and count how many drafts you would send without a change.',
            ],
            'done' => [
                'You can switch the version in the configuration without changing code.',
                'Every saved reply knows which prompt version wrote it.',
                'A ticket without an order number leads to a question, and not to an invented number.',
            ],
            'extra' => 'Measure how much the agents change: `similar_text($draft, $final, $percent)`. Show the average for each prompt version. This is a quality number that costs nothing.',
            'question' => [
                'Why does a person check the draft before it is sent? When would you let the assistant answer on its own?',
                <<<'MD'
**Why a person:** the reply goes to a customer in the name of the company. A wrong promise ("you get a full refund") can cost money and trust, and it may even be binding. The person catches mistakes, and every correction is data that shows how good the drafts are.

**When it may answer alone:** step by step, and only where the risk is small.

1. Measure: for weeks, in which category are at least 95% of the drafts sent without a change?
2. Choose one simple category, such as opening hours or delivery status, with facts from the database or the help centre.
3. Add protection: only when a source was found, no topics with money or legal questions, and a clear note that an AI answers.
4. Always offer "Talk to a person".
5. Read a sample every week, and switch it off when the quality drops.

Refunds, complaints and angry customers stay with people.
MD,
                'A good answer connects the freedom of the AI to the risk and to a measured quality, not to a feeling.',
            ],
        ],
        'milestone' => [
            'title' => 'Prompts under control',
            'outcomes' => [
                'Write a prompt with context, task, rules, input and format',
                'Manage prompts in versions, outside of the controllers',
                'Compare two versions with the same test cases',
            ],
            'question' => [
                'A prompt works only sometimes. How do you improve it?',
                <<<'MD'
1. **Collect cases.** 20 to 50 real inputs with the expected result, including the ones that fail. Without them I cannot tell better from different.
2. **Read the failures** and sort them. Is information missing? Is a rule unclear? Is the task too large? Is the format wrong?
3. **Fix the most frequent group first,** with one change at a time:
   - unclear rule: write it more precisely and give the reason
   - missing information: add it, or say what to do without it
   - difficult cases: add two or three examples
   - too many tasks in one prompt: split it into two calls
   - wrong format: use structured output
   - several logical steps: allow reasoning, or use a stronger model
4. **Run all cases again** and look for regressions.
5. **Save the version** and the result. New failures from production become new test cases.

When the prompt is clear and it still fails, the problem is often the data or the size of the model, not the wording.
MD,
                'The word that interviewers wait for is "test cases". Without them, prompt engineering is guessing.',
            ],
        ],
    ],

    [
        'title' => 'Structured output',
        'goal' => 'Get data instead of text from a model, check it like user input, and store it safely in MySQL.',
        'lessons' => [
            [
                'title' => 'JSON schemas and structured output',
                'objectives' => [
                    'Explain why applications need fields and not free text',
                    'Write a JSON schema with enums, limits and empty values',
                    'Return structured output from a Laravel agent',
                ],
                'lesson' => <<<'MD'
Your code cannot use *"I think this is urgent and about delivery"*. It needs fields. With **structured output** you send a **JSON schema**, and the provider makes the model follow it:

```php
class TicketTriage implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): string
    {
        return 'Sort the support ticket. Use "other" when no category fits.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'category' => $schema->string()
                ->enum(['delivery', 'billing', 'returns', 'product', 'other'])->required(),
            'priority' => $schema->integer()->min(1)->max(3)->required(),
            'order_number' => $schema->string()->nullable()->required(),
            'reason' => $schema->string()->description('One short sentence')->required(),
        ];
    }
}
```

```php
$result = (new TicketTriage)->prompt($ticket->body);
$result['category']; // "delivery"
```

Rules for a good schema:

- Use an `enum` when you know the possible values.
- Allow `null` for information that can be missing. A required field without `null` forces the model to invent something.
- Add a value such as `other`, and describe fields that are not obvious.
- Keep it flat and small. Ask only for what you use.

A schema guarantees the **form**, not the **truth**. The order number `"12345"` can have the right type and still be wrong. So your code has to check the values too.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 3,
                    'task' => 'Write `checkTriage(data)`. Return the names of all wrong fields (an empty list means valid). Rules: `category` is `delivery`, `billing`, `returns`, `product` or `other`; `priority` is a whole number from 1 to 3; `order_number` is `null` or a string with exactly 5 digits; other fields are not allowed.',
                    'examples' => [
                        ["checkTriage({ category: 'delivery', priority: 1, order_number: '10422' })", '[]'],
                        ["checkTriage({ category: 'late', priority: 5, order_number: null })", "['category', 'priority']"],
                        ["checkTriage({ category: 'other', priority: 2, order_number: 'A1', mood: 'sad' })", "['order_number', 'mood']"],
                    ],
                    'starter' => 'function checkTriage(data) {}',
                    'solution' => <<<'JS'
const CATEGORIES = ['delivery', 'billing', 'returns', 'product', 'other'];

const RULES = {
  category: (value) => CATEGORIES.includes(value),
  priority: (value) => Number.isInteger(value) && value >= 1 && value <= 3,
  order_number: (value) => value === null || (typeof value === 'string' && /^\d{5}$/.test(value)),
};

function checkTriage(data) {
  const wrong = Object.keys(RULES).filter((field) => !RULES[field](data[field]));
  const unknown = Object.keys(data).filter((field) => !Object.hasOwn(RULES, field));
  return [...wrong, ...unknown];
}
JS,
                    'explanation' => 'A missing field arrives as `undefined` and fails its rule, so you need no extra check for it. In Laravel you write the same rules with `Validator::make($result->toArray(), […])`.',
                ],
                'project' => '**Invoice reader.** Turn the text of supplier invoices into `{ supplier, date, total, currency, lines[] }`, compare the sum of the lines with the total, and import the correct ones into MySQL. All others go to a list for a person.',
                'links' => [
                    'JSON Schema, step by step' => 'https://json-schema.org/learn/getting-started-step-by-step',
                    'Structured output in the Gemini API' => 'https://ai.google.dev/gemini-api/docs/structured-output',
                ],
                'questions' => [
                    ['What does structured output guarantee?', ['The fields and types of your schema', 'That every value in the answer is true', 'The same answer for the same input', 'That the request costs no output tokens'], 'The form is fixed, the content is still a prediction. Check the values with your own rules and your database.'],
                    ['Many tickets have no order number. How do you describe the field?', ['As a string that can be `null`', 'As a required string without `null`', 'As a number with the default 0', 'As a part of the field `reason`'], 'With `null` the model has an honest way to say "not there". Without it, the model invents a number.'],
                    ['Why is an `enum` better than a free string for the category?', ['Only values that your code knows can come back', 'The values of an enum need no tokens', 'The model gives longer and clearer answers', 'A free string cannot be saved in MySQL'], 'Without it you get "Delivery", "delivery problem" and "shipping", and every filter in your application breaks.'],
                    ['The model returns a valid object with an order number of another customer. Who has to notice it?', ['Your code, with a check against the database', 'The JSON schema of the agent', 'The provider of the model', 'The validation of the form in the browser'], 'The schema knows nothing about your customers. Access rules always belong into the backend.'],
                ],
            ],
            [
                'title' => 'Checking and repairing model output',
                'objectives' => [
                    'Validate the output of a model like the input of a user',
                    'Repair the usual problems and retry once with the error',
                    'Choose a safe default when everything fails',
                ],
                'lesson' => <<<'MD'
Treat the output of a model like a form that a stranger has filled in: **validate it before you use it**. Small models, and models without structured output, make typical mistakes:

- text around the JSON: *"Here is the result: { … }"*
- a Markdown code block around the JSON
- an answer that was cut off at the token limit
- correct JSON with impossible values

Work in this order:

1. **Parse:** take the JSON out of the text.
2. **Validate** it with your normal rules.
3. **Retry once,** and tell the model what was wrong: *"priority must be 1, 2 or 3. You returned 5."*
4. **Fall back** to a safe value: the category `other`, and a mark for a person.

```php
$result = rescue(fn () => (new TicketTriage)->prompt($ticket->body));

$check = Validator::make($result?->toArray() ?? [], [
    'category' => ['required', Rule::enum(Category::class)],
    'priority' => ['required', 'integer', 'between:1,3'],
]);

$ticket->update($check->passes()
    ? [...$check->validated(), 'triaged_by' => 'ai']
    : ['category' => 'other', 'needs_review' => true]);
```

Never send the output of a model directly into `eval`, a raw SQL query, a shell command or the HTML of a page.

Count how often steps 3 and 4 happen. When the number goes up, the prompt, the model or the tickets have changed.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 4,
                    'task' => 'Write `extractJson(text)`. It returns the first complete JSON object in the text, or `null`. There can be words or a Markdown code block around it. Braces inside strings must not confuse it.',
                    'examples' => [
                        ["extractJson('Here you go: {\"priority\": 2} Anything else?')", '{ priority: 2 }'],
                        ["extractJson('{\"note\": \"use {name} here\", \"ok\": true}')", "{ note: 'use {name} here', ok: true }"],
                        ["extractJson('{\"priority\": 2')", 'null'],
                        ["extractJson('No data found.')", 'null'],
                    ],
                    'starter' => 'function extractJson(text) {}',
                    'solution' => <<<'JS'
function extractJson(text) {
  for (let start = text.indexOf('{'); start !== -1; start = text.indexOf('{', start + 1)) {
    let depth = 0;
    let inString = false;
    for (let i = start; i < text.length; i++) {
      const char = text[i];
      if (inString) {
        if (char === '\\') i++; // skip the escaped character
        else if (char === '"') inString = false;
      } else if (char === '"') {
        inString = true;
      } else if (char === '{') {
        depth++;
      } else if (char === '}' && --depth === 0) {
        try {
          return JSON.parse(text.slice(start, i + 1));
        } catch {
          break; // not JSON: try the next opening brace
        }
      }
    }
  }
  return null;
}
JS,
                    'explanation' => 'Counting the braces finds the end of the object, and strings are skipped because they can contain braces. An answer that was cut off never gets back to depth 0, so the result is `null` and you can retry. A regular expression in JavaScript cannot count nested braces.',
                ],
                'project' => '**Application form from a CV.** A candidate pastes the text of a CV, and the model fills in the form. Every field that fails the validation is marked, and the candidate corrects it before sending.',
                'links' => [
                    'Laravel validation' => 'https://laravel.com/docs/validation',
                    'Structured output in the Gemini API' => 'https://ai.google.dev/gemini-api/docs/structured-output',
                ],
                'questions' => [
                    ['How should your code treat the output of a model?', ['Like user input: validate it before you use it', 'Like a config file: only admins can change it', 'Like a constant: it is always the same', 'Like a database row: it was already checked'], 'It can be wrong, incomplete, or influenced by an attacker who wrote the ticket.'],
                    ['The answer failed the validation. What is a good second prompt?', ['The same request with the exact error message', 'The same request in capital letters', 'An empty request, so the model starts again', 'A request for any other valid JSON'], 'The model can correct a clear mistake. Without the error message it often repeats it.'],
                    ['Two attempts failed. What should happen to the ticket?', ['It gets a safe default and a mark for a person', 'It is tried again until it works', 'It gets a random category', 'It is deleted, and the customer writes again'], 'The process must always end in a defined state. Endless retries cost money and block the queue.'],
                    ['The answer ends with `"reason": "The cust`. What is the most likely cause?', ['The limit of output tokens was reached', 'The JSON schema was too small', 'The customer stopped typing too early', 'The column in the database is full'], 'Check the finish reason: it says `length`. Raise the limit or ask for shorter fields.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Automatic ticket triage',
            'intro' => 'Every new ticket gets a category, a priority and a mark for angry customers. An agent can correct it, and you measure how often this happens.',
            'steps' => [
                'Create the agent `TicketTriage` with this schema: `category` (enum), `priority` (1 to 3), `is_angry` (boolean), `order_number` (can be `null`) and `reason`.',
                'Create the job `TriageTicket`. Dispatch it after a ticket is saved, with `->afterCommit()`. Validate the result, retry once with the error message, then fall back to `other` and `needs_review`.',
                'Add the columns `priority`, `is_angry`, `needs_review` and `triaged_by` (`ai`, `agent`, `bayes`) to `tickets`.',
                'Let an agent correct the values with `PATCH /api/tickets/{ticket}`. Save every correction in `triage_corrections` (`field`, `ai_value`, `agent_value`).',
                'Sort the ticket list by priority, and add filters for the category and `needs_review`.',
                'Compare with your model from weekend 3: the same 40 tickets, accuracy, time and cost.',
            ],
            'done' => [
                'A new ticket is sorted within a few seconds, and saving the ticket stays fast.',
                'Invalid output never reaches the database. A test with a fake answer proves it.',
                'You have a small table: naive Bayes against LLM, with accuracy, time and cost for 1,000 tickets.',
            ],
            'extra' => 'Build a cascade: naive Bayes answers first, and only the tickets where it is not sure go to the LLM. How much do you save, and what happens to the accuracy?',
            'question' => [
                'Your naive Bayes model has an accuracy of 84% and costs nothing. The LLM has 93% and costs $0.40 for 1,000 tickets. Which one do you use, and why?',
                <<<'MD'
I compare the price of the model with the price of a mistake.

- At 1,000 tickets a day, the LLM costs about $12 a month.
- It avoids about 90 wrong categories a day (16% against 7%). If an agent needs 30 seconds to correct one, this is 45 minutes of work every day.

So the LLM is clearly cheaper in total, and the customers get a faster answer.

**But I also check:**

- **Privacy:** may the texts go to this provider? If not, naive Bayes or a local model.
- **Which mistakes:** does one of them miss urgent tickets? One missed complaint can be worse than ten wrong categories.
- **Failure:** what happens when the provider is down? Naive Bayes is a good plan B.

**A mix** is often best: naive Bayes for the clear cases, the LLM for the others.

With 10 tickets a day I would not build any of this. A person sorts them in five minutes.
MD,
                'Calculate with the cost of the mistakes, not only with the price of the tokens. Then name the risks that are not in the calculation.',
            ],
        ],
        'milestone' => [
            'title' => 'Data you can trust',
            'outcomes' => [
                'Describe data with a JSON schema that allows missing values',
                'Validate, retry once and fall back to a safe value',
                'Compare an LLM with a simpler model and decide with numbers',
            ],
            'question' => [
                'How do you make sure that the output of an LLM is safe to store in your database?',
                <<<'MD'
In layers, because no single one is enough:

1. **Form:** structured output with a JSON schema: enums, types, limits, and `null` for missing values.
2. **Content:** server-side validation with the same rules as for a form. Does the order exist? Does it belong to this customer? Is the amount possible?
3. **Technique:** parameterized queries through Eloquent. The model never writes SQL that is run directly. When I show the text, it is escaped.
4. **Failure:** one retry with the error message, then a safe default and a mark for a person. The job always ends in a defined state.
5. **Traceability:** I store who decided (`ai` or a person), the model and the prompt version, so that I can find and correct bad data later.
6. **Tests** with fake answers: missing fields, wrong types, cut-off JSON, hostile text.

And I log how often the validation fails. When this number rises, something has changed.
MD,
                'The key sentence is: "The schema checks the form, my code checks the truth."',
            ],
        ],
    ],

    [
        'title' => 'Chat: memory and streaming',
        'goal' => 'Build a chat that remembers the conversation, streams its answer, and stays inside its limits.',
        'lessons' => [
            [
                'title' => 'Conversation memory',
                'objectives' => [
                    'Explain why the application has to send the history',
                    'Keep a long chat inside a token budget',
                    'Store conversations and protect them from other users',
                ],
                'lesson' => <<<'MD'
The API has no memory. You send the history again with every message, so a long chat gets slower and more expensive with each turn. Three ways to control this:

| Method | How | Good for |
|---|---|---|
| Sliding window | Send only the newest messages that fit | Short support chats |
| Summary | Replace old messages by a short summary | Long conversations |
| Facts | Save name, language or order number in the database and add them to the instructions | Customers who come back |

Many products use all three: instructions, facts, summary of the old part, and the last messages.

The Laravel AI SDK can store the conversations:

```php
class SupportChat implements Agent, Conversational
{
    use Promptable, RemembersConversations;

    public function instructions(): string
    {
        return 'You are the support assistant of a shoe shop.';
    }
}
```

```php
$first = (new SupportChat)->forUser($user)->prompt('My parcel is late.');

$next = (new SupportChat)
    ->continue($first->conversationId, as: $user)
    ->prompt('The order number is 10422.');
```

**Watch out:** `continue()` loads the conversation by its id and does not check the owner. Do this first. With the trait `HasConversations` on your `User` model, `$user->conversations()->findOrFail($id)` answers with 404 for a foreign chat.

Stored chats contain personal data. Delete them after a fixed time.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 3,
                    'task' => 'Write `fitHistory(messages, budget)`. Every message is `{ role, tokens }`. Keep the newest messages whose tokens fit into `budget` together, in their original order. The result must start with a `user` message.',
                    'setup' => <<<'JS'
const history = [
  { role: 'user', tokens: 50 },
  { role: 'assistant', tokens: 120 },
  { role: 'user', tokens: 30 },
  { role: 'assistant', tokens: 80 },
  { role: 'user', tokens: 20 },
];
JS,
                    'examples' => [
                        ['fitHistory(history, 140).map((m) => m.tokens)', '[30, 80, 20]'],
                        ['fitHistory(history, 110).map((m) => m.tokens)', '[20]'],
                        ['fitHistory(history, 10)', '[]'],
                    ],
                    'starter' => 'function fitHistory(messages, budget) {}',
                    'solution' => <<<'JS'
function fitHistory(messages, budget) {
  let start = messages.length;
  let used = 0;
  while (start > 0 && used + messages[start - 1].tokens <= budget) {
    start--;
    used += messages[start].tokens;
  }
  while (start < messages.length && messages[start].role !== 'user') start++;
  return messages.slice(start);
}
JS,
                    'explanation' => 'Walk from the end, because the newest messages matter most. Stop at the first message that does not fit. If you skip it and take an older one, the conversation has a hole, and the model answers a question that nobody asked.',
                ],
                'project' => '**Onboarding assistant.** A chat for new employees that answers questions about the company and remembers the name, the team and the start date between two visits.',
                'links' => ['Conversations in the Laravel AI SDK' => 'https://laravel.com/docs/ai-sdk'],
                'questions' => [
                    ['Why does every new message in a long chat cost more than the one before?', ['The whole history is sent and paid for again', 'The provider raises the price per minute', 'The model is trained with the chat', 'The temperature goes up with each message'], 'The input grows with every turn. A sliding window or a summary stops this.'],
                    ['Which information should be saved as a fact, and not only in the chat history?', ['The order number and language of the customer', 'The greeting at the start of the chat', 'The time that the model needed to answer', 'The exact words of the last answer'], 'Facts stay available when old messages are removed, and also at the next visit.'],
                    ['`GET /api/conversations/57` shows the chat of another customer. What is missing?', ['A check that the chat belongs to this user', 'A longer context window for the model', 'A summary of the older messages', 'A higher rate limit for this user'], 'Every query for user data must be limited to the signed-in user. This is one of the most frequent security problems on the web.'],
                    ['A chat with 200 messages does not fit into the context window. What is the best way?', ['Keep the last messages and summarize the older ones', 'Send only the first 20 messages of the chat', 'Remove the instructions to get more space', 'Ask the user to start a new chat every hour'], 'The newest messages carry the current question, and the summary keeps the important facts of the old ones.'],
                ],
            ],
            [
                'title' => 'Streaming answers with server-sent events',
                'objectives' => [
                    'Explain why streaming feels faster',
                    'Send a stream from Laravel',
                    'Read a stream in the browser, also when it arrives in pieces',
                ],
                'lesson' => <<<'MD'
A long answer can take 10 seconds. With **streaming** the user sees the first words after about one second and starts to read. The total time stays the same.

**Server-sent events (SSE)** are a simple text format over one open HTTP response. Every event ends with an **empty line**:

```text
data: {"type": "text_delta", "delta": "Your"}

data: {"type": "text_delta", "delta": " parcel"}

data: [DONE]
```

In Laravel you return the stream from a route:

```php
Route::post('/api/chat', function (ChatRequest $request) {
    return (new SupportChat)
        ->forUser($request->user())
        ->stream($request->validated('message'));
})->middleware(['auth:sanctum', 'throttle:20,1']);
```

The SDK sends several types of events. The words are in `delta` of the events with the type `text_delta`.

In the browser, `EventSource` can only send GET requests. For POST use `fetch` and read `response.body` piece by piece. The important detail: a network **chunk is not an event**. One chunk can hold half an event or three events, so you need a buffer.

In production:

- Switch off buffering in the web server. For nginx, send the header `X-Accel-Buffering: no`.
- Every open stream keeps one PHP worker busy. Twenty chats can block a server with twenty workers.
- Save the answer when the stream is complete. When the connection breaks, show "Connection lost" and a button to try again.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 4,
                    'task' => 'Write `createSseParser(onEvent)`. It returns a function `push(chunk)` that takes the next piece of text and calls `onEvent(data)` for every complete event. Events end with an empty line (`\n\n`). Use only lines that start with `data: `.',
                    'setup' => <<<'JS'
const events = [];
const push = createSseParser((data) => events.push(data));
push('data: {"text":"Hel');
push('lo"}\n\ndata: {"text":"!"}\n\nda');
push('ta: [DONE]\n\n');
JS,
                    'examples' => [
                        ['events', "['{\"text\":\"Hello\"}', '{\"text\":\"!\"}', '[DONE]']"],
                    ],
                    'starter' => 'function createSseParser(onEvent) {}',
                    'solution' => <<<'JS'
function createSseParser(onEvent) {
  let buffer = '';
  return function push(chunk) {
    buffer += chunk;
    const parts = buffer.split('\n\n');
    buffer = parts.pop(); // the last part is not complete yet
    for (const part of parts) {
      const data = part
        .split('\n')
        .filter((line) => line.startsWith('data: '))
        .map((line) => line.slice(6))
        .join('\n');
      if (data) onEvent(data);
    }
  };
}
JS,
                    'explanation' => 'When a chunk ends with an empty line, `split` returns an empty last part, so the buffer is empty again. Single characters can be cut too: read the bytes with one `TextDecoder` and `{ stream: true }`, or an "ü" breaks when its two bytes arrive in different chunks.',
                ],
                'project' => '**Live writing assistant.** The product text generator from weekend 6 shows its text word by word, with a Stop button that ends the request (`AbortController`).',
                'links' => [
                    'Using server-sent events (MDN)' => 'https://developer.mozilla.org/en-US/docs/Web/API/Server-sent_events/Using_server-sent_events',
                    'Using readable streams (MDN)' => 'https://developer.mozilla.org/en-US/docs/Web/API/Streams_API/Using_readable_streams',
                    'Streamed responses in Laravel' => 'https://laravel.com/docs/responses',
                ],
                'questions' => [
                    ['What does streaming improve?', ['The time until the user sees the first words', 'The price for every output token', 'The quality and the length of the answer', 'The size of the context window'], 'The model does the same work. But waiting with a blank page feels much longer than reading along.'],
                    ['Why does a reader for server-sent events need a buffer?', ['A chunk can hold half an event or several', 'The model sends the words in a random order', 'The browser reads one letter at a time', 'The events have to be sorted by time first'], 'The network cuts the data at any place. Only the empty line shows that an event is complete.'],
                    ['Streaming works on your computer, but on the server the whole answer appears at once. What do you check first?', ['Buffering in nginx or another proxy', 'The temperature of the model', 'The JSON schema of the agent', 'The size of the chat window in pixels'], 'A proxy collects the response and sends it when it is complete. The header `X-Accel-Buffering: no` switches this off in nginx.'],
                    ['Every stream keeps one PHP worker busy for 15 seconds. The server has 20 workers, and 25 people chat at the same time. What happens?', ['Five chats and all other pages have to wait', 'The answers of all chats get shorter', 'The texts of the chats are mixed up', 'Nothing, because a stream needs no worker'], 'The normal pages use the same workers. Plan more workers for streams, or a server that can hold many open connections.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Streaming support chat',
            'intro' => 'A chat window for the shop page. It streams the answer, remembers the conversation, and can hand over to a person.',
            'steps' => [
                'Create the agent `SupportChat` with `RemembersConversations`, `#[MaxTokens(500)]` and the shop policy from weekend 6 in its instructions.',
                'Add `POST /api/chat` with `message` (at most 1,000 characters) and `new_chat` (true or false). A new chat starts with `forUser($user)`. Otherwise `continueLastConversation(as: $user)` goes on with the newest chat of this user. So the browser sends no id that somebody could change. Return the stream.',
                'Build the chat window with `fetch` and your SSE parser. Show "…" until the first word arrives, a Stop button, and an error message with "Try again". After a reload, the page shows the messages of the newest chat: `$user->conversations()->latest(\'updated_at\')->first()?->messages`.',
                'Show the answers as plain text, or as Markdown with a sanitizer. Never write the output of a model into `innerHTML`.',
                'Add the button "Talk to a person": it creates a ticket with the conversation as its text.',
                'Limit every user to 20 messages per minute.',
            ],
            'done' => [
                'The first word appears after about one or two seconds.',
                'After reloading the page, the conversation goes on.',
                'A second user cannot open the conversation of the first one. A test proves it.',
            ],
            'extra' => 'When a conversation has more than 20 messages, a queued job summarizes the older ones, and the agent gets the summary instead.',
            'question' => [
                'Describe the way of one chat message, from the key press to the last streamed word. What is stored, and when?',
                <<<'MD'
1. **Browser:** the user presses Enter. The page shows the message at once and sends `POST /api/chat` with the text.
2. **Checks:** login, rate limit, length of the message. The server loads the newest conversation *of this user*, so nobody can open a foreign one.
3. **Context:** the application builds the messages: instructions, the last messages (or a summary) and the new question.
4. **Call:** the SDK opens a streaming request to the provider.
5. **Stream:** every piece of text is sent to the browser as an event. The browser adds it to a buffer, takes the complete events, and writes the text into the chat window.
6. **End:** after the last piece, the server stores the question, the answer and the token usage.

**When something breaks:** if the provider fails, an error event goes to the browser, and the page offers "Try again". If the user closes the page, the incomplete answer should not be stored as a complete one.
MD,
                'Show that you think about the checks before the call and about the broken connection. The happy path is the easy part.',
            ],
        ],
        'milestone' => [
            'title' => 'A chat that remembers',
            'outcomes' => [
                'Keep a conversation inside a token budget',
                'Stream an answer from Laravel to the browser',
                'Protect stored conversations and hand over to a person',
            ],
            'question' => [
                'How do you build a chat like ChatGPT in a web application? Which problems come up in production?',
                <<<'MD'
**The basic design:** the browser sends the message with `POST`. The backend checks the user, loads the conversation, sends instructions, history and question to the LLM, and streams the answer back with server-sent events. Afterwards it stores both messages and the token usage.

**Problems in production:**

- **Growing history:** more cost and time with every turn. Solution: a token budget with the newest messages, and a summary of the old ones.
- **Open connections:** every stream blocks a PHP worker. Enough workers, a separate pool, or a server for long connections.
- **Buffering:** nginx or a CDN holds the stream back.
- **Wrong answers:** connect it to documents (RAG) and tools, show sources, and allow "I don't know".
- **Abuse and cost:** login, rate limit, maximum length, maximum output, and a daily budget.
- **Security:** prompt injection, access to foreign conversations, HTML in the answer.
- **Privacy:** personal data in the chats, so a clear note and a time limit for storing them.
- **Provider down:** a clear message and the way to a person.
MD,
                'Start with a simple, complete design in one minute, then let the interviewer choose which problem to discuss in detail.',
            ],
        ],
    ],
];
