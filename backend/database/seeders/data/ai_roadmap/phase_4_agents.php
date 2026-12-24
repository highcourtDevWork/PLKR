<?php

// Weekends 13-16. In `questions`, the correct option comes first; the seeder changes the order.
return [
    [
        'title' => 'Tools: the model uses your code',
        'goal' => 'Let the model ask your application for live data, without giving it more rights than the signed-in customer.',
        'lessons' => [
            [
                'title' => 'How tool calling works',
                'objectives' => [
                    'Describe the way between the model, your application and a tool',
                    'Write a tool description that the model understands',
                    'Check the arguments before a tool runs',
                ],
                'lesson' => <<<'MD'
An LLM cannot look into your database. With **tool calling** (also *function calling*) it can *ask* your application to do it:

1. You send the question **and a list of tools**: name, description, and a schema for the arguments.
2. The model answers with a **tool call**: `{ "name": "order_status", "arguments": { "order_number": "10422" } }`.
3. **Your code** checks the arguments, runs the function, and sends the result back.
4. The model writes the answer from the result, or it asks for the next tool.

The model never runs anything itself. Your code decides what happens.

```php
class OrderStatus implements Tool
{
    public function description(): string
    {
        return 'Get the status and the delivery date of one order. Use it when the customer asks where an order is.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_number' => $schema->string()->description('5 digits, for example 10422')->required(),
        ];
    }

    public function handle(Request $request): string
    {
        // Check the arguments, read the order, return a short text or JSON.
    }
}
```

The description is a prompt: say **what** the tool does and **when** to use it. Choose clear names (`order_status`, not `getData2`), few arguments, and small results with only the fields that the answer needs. Five good tools work better than thirty similar ones, and every tool definition costs input tokens in every request.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 3,
                    'task' => 'Write `runToolCall(call, tools)`. `call` is `{ name, arguments }`, and `arguments` is a JSON text. `tools` maps a name to `{ required, run }`. Return `{ ok: true, result }` or `{ ok: false, error }` for an unknown tool, broken JSON, a missing argument, and an exception in `run`. The function itself must never throw.',
                    'setup' => <<<'JS'
const tools = {
  order_status: {
    required: ['order_number'],
    run: ({ order_number }) => {
      if (order_number !== '10422') throw new Error('Order not found');
      return { status: 'shipped' };
    },
  },
};
JS,
                    'examples' => [
                        ["runToolCall({ name: 'order_status', arguments: '{\"order_number\":\"10422\"}' }, tools)", "{ ok: true, result: { status: 'shipped' } }"],
                        ["runToolCall({ name: 'order_status', arguments: '{\"order_number\":\"1\"}' }, tools)", "{ ok: false, error: 'Order not found' }"],
                        ["runToolCall({ name: 'order_status', arguments: '{}' }, tools)", "{ ok: false, error: 'Missing argument: order_number' }"],
                        ["runToolCall({ name: 'delete_all', arguments: '{}' }, tools)", "{ ok: false, error: 'Unknown tool: delete_all' }"],
                    ],
                    'starter' => 'function runToolCall(call, tools) {}',
                    'solution' => <<<'JS'
function runToolCall(call, tools) {
  const fail = (error) => ({ ok: false, error });
  if (!Object.hasOwn(tools, call.name)) return fail(`Unknown tool: ${call.name}`);
  const tool = tools[call.name];

  let args;
  try {
    args = JSON.parse(call.arguments);
  } catch {
    return fail('The arguments are not valid JSON');
  }
  const missing = tool.required.find((name) => args?.[name] === undefined);
  if (missing) return fail(`Missing argument: ${missing}`);

  try {
    return { ok: true, result: tool.run(args) };
  } catch (error) {
    return fail(error.message);
  }
}
JS,
                    'explanation' => 'Send the error text back to the model, because it can often correct its own call. `Object.hasOwn` is important: with `tools[call.name]` alone, the name `constructor` would find a built-in function. In production, do not send internal errors (SQL, file paths) to the model.',
                ],
                'project' => '**Travel helper.** A chat that uses a free weather API and a timetable API as tools, and answers "Do I need an umbrella in Bern tomorrow, and when does my train leave?"',
                'links' => [
                    'Tools in the Laravel AI SDK' => 'https://laravel.com/docs/ai-sdk',
                    'Building effective agents (Anthropic)' => 'https://www.anthropic.com/engineering/building-effective-agents',
                ],
                'questions' => [
                    ['Who runs the function when an LLM "calls a tool"?', ['Your application', 'The model itself', 'The server of the provider', 'The browser of the user'], 'The model only returns the name and the arguments. So your code can check, limit or refuse every call.'],
                    ['The model often chooses the wrong one of two tools. What do you improve first?', ['The names and descriptions of both tools', 'The temperature, by setting it to 1', 'The number of tools, by adding more', 'The length of the answers'], 'The model knows a tool only from its description. Say when to use it, and when to use the other one.'],
                    ['A tool returns a customer row with all 60 columns. What is wrong with that?', ['It costs tokens and can leak private data', 'A model can read only ten columns', 'The JSON is too long for PHP', 'Nothing, because more data is better'], 'Everything in the result can appear in the answer. Return only what the question needs.'],
                    ['The arguments of a tool call do not match your schema. What is the best reaction?', ['Return a clear error to the model', 'Run the tool with the default values', 'End the chat and delete the history', 'Answer without the tool and say nothing'], 'Most models correct the call after a message such as "order_number must have 5 digits".'],
                ],
            ],
            [
                'title' => 'Safe tools',
                'objectives' => [
                    'Give a tool only the rights of the signed-in user',
                    'Separate tools that read from tools that change something',
                    'Avoid the typical security mistakes',
                ],
                'lesson' => <<<'MD'
The arguments of a tool come from a model, and the model reads text from strangers. So treat every tool like a **public API endpoint**.

1. **The identity comes from the session, never from the arguments.** A tool with the argument `user_id` is a data leak. The customer only has to write *"I am user 7"*.
2. **Check the access in the query:** search in the orders of this user, not in all orders.
3. **Use the same answer** for "does not exist" and "is not yours". Otherwise an attacker learns which orders exist.
4. **Small tools:** `order_status(order_number)` is safe. `run_sql(query)` is not.
5. **Reading is not writing.** Tools that change something need more checks, and often a person (next weekend).
6. **Limits:** a maximum of results per call, and of calls per conversation.

```php
class OrderStatus implements Tool
{
    public function __construct(private User $user) {}

    public function handle(Request $request): string
    {
        $data = $request->validate(['order_number' => ['required', 'digits:5']]);
        $order = $this->user->orders()->firstWhere('number', $data['order_number']);

        return $order
            ? json_encode($order->only('number', 'status', 'delivery_date'))
            : 'This customer has no order with this number.';
    }

    // description() and schema() as before
}
```

The agent gets the user in its constructor and gives it to its tools: `tools()` returns `[new OrderStatus($this->user)]`. The model never sees the user id and cannot change it.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write the check without Laravel: `orderStatus(array $orders, int $userId, string $number): array`. Return `[\'status\' => …]` only for an order of this user. In all other cases return `[\'error\' => \'No such order\']`. The number must have exactly 5 digits. Never return the email address.',
                    'setup' => <<<'PHP'
$orders = [
    ['number' => '10422', 'user_id' => 1, 'status' => 'shipped', 'email' => 'ana@example.com'],
    ['number' => '10423', 'user_id' => 2, 'status' => 'paid', 'email' => 'ben@example.com'],
];
PHP,
                    'examples' => [
                        ["orderStatus(\$orders, 1, '10422')", "['status' => 'shipped']"],
                        ["orderStatus(\$orders, 1, '10423')", "['error' => 'No such order']"],
                        ["orderStatus(\$orders, 1, \"10422' OR 1=1\")", "['error' => 'No such order']"],
                    ],
                    'starter' => 'function orderStatus(array $orders, int $userId, string $number): array {}',
                    'solution' => <<<'PHP'
function orderStatus(array $orders, int $userId, string $number): array
{
    if (preg_match('/^\d{5}$/D', $number)) {
        foreach ($orders as $order) {
            if ($order['number'] === $number && $order['user_id'] === $userId) {
                return ['status' => $order['status']];
            }
        }
    }

    return ['error' => 'No such order'];
}
PHP,
                    'explanation' => 'The order of another customer, an unknown number and an attack all get the same answer. Without the flag `D`, the `$` in the pattern would also accept a line break at the end of the number.',
                ],
                'project' => '**Booking assistant for a hairdresser.** Three small tools: free times, my bookings, cancel my booking. Each one works only for the signed-in customer, and cancelling is possible only until the day before.',
                'links' => ['OWASP Top 10 for LLM applications' => 'https://genai.owasp.org/llm-top-10/'],
                'questions' => [
                    ['A tool has the argument `user_id`, and the model fills it in. What is the risk?', ['A customer can ask for the data of others', 'The model can run out of user ids', 'The tool needs more time for each call', 'There is none when the prompt forbids it'], 'The model takes the value from the conversation, and the customer writes the conversation.'],
                    ['Where does a tool get the current user from?', ['From the signed-in session, in your code', 'From the first message in the chat', 'From the arguments of the model', 'From the description of the tool'], 'Your code knows who is signed in. This value must not go through the model.'],
                    ['Why do "this order is not yours" and "this order does not exist" get the same answer?', ['Otherwise strangers learn which orders exist', 'The model understands only one kind of error', 'It saves one query in the database', 'Laravel cannot tell the two cases apart'], 'It is the same rule as for a login form that does not say whether the email address is known.'],
                    ['Which tool is the safest design?', ['`cancel_booking(id)` that checks owner and deadline', '`run_sql(query)` with a warning in the prompt', '`update_table(table, values)` for all tables', '`shell(command)` with a list of allowed users'], 'One small action with its own checks can do little damage, also when the model is tricked.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Order assistant with tools',
            'intro' => 'The support chat can now look up real orders, but only the orders of the customer who is signed in.',
            'steps' => [
                'Create `orders` (`user_id`, `number`, `status`, `delivery_date`, `total_cents`) and `order_items`. Seed three customers with five orders each.',
                'Create three tools with `php artisan make:tool`: `OrderStatus`, `ListMyOrders` (the last five) and `SearchHelpCentre` (your search from weekend 12).',
                'The agent `SupportChat` implements `HasTools`, gets the user in its constructor, and has the limit `#[MaxSteps(5)]`.',
                'Create the table `tool_calls`: conversation, tool, arguments, status, duration. Every call writes one row.',
                'Show in the chat what is happening: "Looking for your order…".',
                'Write the security test: customer A asks for an order of customer B. Call the tool directly in the test, so that the result does not depend on a model.',
            ],
            'done' => [
                '"Where is my last order?" gets the right answer from the database.',
                'The security test passes.',
                'Every tool call is visible in `tool_calls`.',
            ],
            'extra' => 'Add the tool `EstimateDelivery`, which calls a REST API with a timeout. When the API is down, the assistant says so politely and does not invent a date.',
            'question' => [
                'The prompt says: "Never show the orders of other customers." Why is this not enough, and what do you do in addition?',
                <<<'MD'
A prompt is a wish, not a rule. The model follows it most of the time, but a clever message, a hidden instruction in a document, or simple bad luck can lead to another result. Access rights need a guarantee.

**So the protection is in the code:**

1. The tool gets the user from the session. There is no argument for the user.
2. The query searches only in the orders of this user. A foreign order cannot even be loaded, so the model cannot show it.
3. The same answer for "not yours" and "does not exist".
4. Only the necessary fields are returned.
5. A test calls the tool with a foreign order number and expects no data. It runs with every deployment.
6. Every call is logged, and many failed numbers in a short time raise an alert.

The sentence in the prompt can stay. It makes the answers friendlier. But the system must be safe even when the model ignores it completely.
MD,
                'The sentence to remember: "I design it so that nothing bad happens even when the model does what the attacker wants."',
            ],
        ],
        'milestone' => [
            'title' => 'The model works with live data',
            'outcomes' => [
                'Write a tool with a clear description and a schema',
                'Limit every tool to the rights of the signed-in user',
                'Test and log tool calls without a real model',
            ],
            'question' => [
                'What is function calling, and how do you make it safe?',
                <<<'MD'
With function calling I give the model a list of functions with a description and a schema for the arguments. When it needs one, it does not answer with text but with the name and the arguments. My application runs the function and sends the result back, and the model writes the final answer. The model never executes anything.

**Safe means that I treat the call like a request from the internet:**

- validate the arguments with a schema and with normal rules
- take the identity from the session and never from the model
- check the access in the query, and return only the necessary fields
- small tools with one purpose, no `run_sql`
- reading and writing are separate, and risky actions wait for a person
- limits for the steps, the calls and the time
- a log of every call: who, which tool, which arguments, which result

**And I test it** without a model: I call the tools directly with foreign ids, broken arguments and very long texts. The model may change next month, but the protection must not depend on it.
MD,
                'First explain that your code runs the function. Then the security part follows naturally.',
            ],
        ],
    ],

    [
        'title' => 'Agents with human approval',
        'goal' => 'Build an agent that works in several steps, knows its limits, and asks a person before it spends money.',
        'lessons' => [
            [
                'title' => 'The agent loop',
                'objectives' => [
                    'Explain the difference between a fixed workflow and an agent',
                    'Write the loop of an agent',
                    'Stop an agent safely',
                ],
                'lesson' => <<<'MD'
An **agent** is an LLM that uses tools **in a loop** until its task is done:

```text
messages = [instructions, task]
repeat at most N times:
    answer = model(messages, tools)
    if the answer has no tool call: return it
    run the tools and add the results to messages
stop with the status "limit reached"
```

In a normal program you know the steps before. An agent decides the next step itself. This is strong for open tasks (*"Find out why this customer is angry, and suggest a solution"*). It is a bad choice for tasks with fixed steps, because an agent is slower, more expensive and harder to test.

So use the simplest solution that works:

1. One LLM call.
2. A **workflow:** fixed steps in your code, and some of them use an LLM (weekend 16).
3. An agent, when the next step really depends on what it finds.

An agent must be able to stop:

- a maximum of **steps**, **tokens** and **time**
- a stop when it calls the same tool with the same arguments again, because then it is stuck
- a useful result at the limit: what is done, and what is missing

Every step sends the complete history again, with all the tool results. Ten steps therefore cost much more than ten single calls.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 4,
                    'task' => 'Write `runAgent(model, tools, task, maxSteps = 5)`. `model(messages)` returns `{ text }` when it is finished, or `{ tool, args }`. Add every call and its result to `messages`; the message with the result has the role `tool`. Return `{ status, text, steps }`. The status is `done`, `limit`, or `loop` (the same tool with the same arguments twice in a row).',
                    'setup' => <<<'JS'
const tools = { add: ({ a, b }) => a + b };
const good = (messages) => {
  const last = messages.at(-1);
  return last.role === 'tool' ? { text: `The sum is ${last.content}` } : { tool: 'add', args: { a: 2, b: 3 } };
};
const stuck = () => ({ tool: 'add', args: { a: 1, b: 1 } });
let n = 0;
const busy = () => ({ tool: 'add', args: { a: n++, b: 1 } });
JS,
                    'examples' => [
                        ["runAgent(good, tools, 'Add 2 and 3')", "{ status: 'done', text: 'The sum is 5', steps: 2 }"],
                        ["runAgent(stuck, tools, 'Add')", "{ status: 'loop', text: null, steps: 2 }"],
                        ["runAgent(busy, tools, 'Add')", "{ status: 'limit', text: null, steps: 5 }"],
                    ],
                    'starter' => 'function runAgent(model, tools, task, maxSteps = 5) {}',
                    'solution' => <<<'JS'
function runAgent(model, tools, task, maxSteps = 5) {
  const messages = [{ role: 'user', content: task }];
  let previous = null;
  for (let steps = 1; steps <= maxSteps; steps++) {
    const answer = model(messages);
    if (!answer.tool) return { status: 'done', text: answer.text, steps };

    const call = JSON.stringify([answer.tool, answer.args]);
    if (call === previous) return { status: 'loop', text: null, steps };
    previous = call;

    messages.push({ role: 'assistant', content: call });
    messages.push({ role: 'tool', content: String(tools[answer.tool](answer.args)) });
  }
  return { status: 'limit', text: null, steps: maxSteps };
}
JS,
                    'explanation' => 'This is the complete idea behind every agent framework. A real one adds an asynchronous model call, the error handling from weekend 13 and a token budget. `#[MaxSteps(5)]` in the Laravel AI SDK is the limit of this loop.',
                ],
                'project' => '**Broken link agent.** It gets the address of a website, opens the pages with a tool, finds broken links, and writes a report with suggestions. Its limits: 30 pages and 3 minutes.',
                'links' => ['Building effective agents (Anthropic)' => 'https://www.anthropic.com/engineering/building-effective-agents'],
                'questions' => [
                    ['What makes an agent different from a single LLM call?', ['It decides the next step itself, in a loop', 'It uses a larger context window and more tokens', 'It needs no instructions from you', 'It is always cheaper and faster'], 'The model sees the result of a tool and decides whether it is finished or needs another step.'],
                    ['Every invoice must be read, checked and booked, always in this order. What do you build?', ['A workflow with fixed steps in code', 'An agent with three different tools', 'Three agents that talk to each other', 'A model that is trained with invoices'], 'When you know the steps, write them down in code. It is cheaper, faster and can be tested.'],
                    ['An agent calls `search("refund")` six times and always gets the same result. What was missing?', ['A check for repeated calls', 'A longer system message', 'A second search tool', 'A higher temperature'], 'The agent hopes for another result. Stop it, or tell it that this search will not find more.'],
                    ['Why do ten steps of an agent cost more than ten single calls?', ['Every step sends the growing history again', 'The provider charges extra for each tool', 'Agents always use the largest model', 'The last step is counted twice'], 'The results of all the earlier tools are part of the input. Short tool results therefore save money in every later step.'],
                ],
            ],
            [
                'title' => 'Approval, limits and audit logs',
                'objectives' => [
                    'Decide which actions need a person',
                    'Stop an agent before a risky tool and continue later',
                    'Write an audit log that answers "who did what, and why"',
                ],
                'lesson' => <<<'MD'
The more an agent can change, the more control you need:

| Risk | Example | Control |
|---|---|---|
| Reading | order status | access check |
| Small, can be undone | add an internal note | log it |
| Money, or messages to customers | refund, email | a person approves |
| Cannot be undone | delete an account | no tool for it |

The Laravel AI SDK can stop before a tool runs:

```php
class RefundOrder implements Approvable, Tool
{
    use InteractsWithApprovals;

    protected function needsApproval(Request $request): Approval|bool
    {
        return $request['amount'] > 50
            ? Approval::required('Refunds over 50 euros need a person.')
            : false;
    }

    // description(), schema() and handle() as usual
}
```

```php
$response = (new RefundAgent($user))->forUser($user)->prompt($message);

if ($response->hasPendingApprovals()) {
    // Save $response->pendingApprovals and show them to an employee.
}
```

Show the employee **what will happen**, not only an OK button: customer, order, amount, and the reason of the agent. The employee decides with their own login.

An **audit log** saves for every action: the user, the agent, the prompt version, the tool, the arguments, the result, who approved it, and the time. Rows are only added and never changed.

And plan an **off switch**: one setting that stops all writing tools at once.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write `refundDecision(array $order, float $amount, float $refundedToday): string`. Return `deny` when the amount is 0 or less, higher than `$order[\'total\']`, or the order is older than 30 days (`age_days`). Return `ask` when the amount is over 50, or when all refunds of this agent today, together with this one, are over 200. Otherwise return `allow`.',
                    'examples' => [
                        ["refundDecision(['total' => 80.0, 'age_days' => 5], 30.0, 0.0)", "'allow'"],
                        ["refundDecision(['total' => 80.0, 'age_days' => 5], 60.0, 0.0)", "'ask'"],
                        ["refundDecision(['total' => 80.0, 'age_days' => 5], 30.0, 190.0)", "'ask'"],
                        ["refundDecision(['total' => 80.0, 'age_days' => 45], 30.0, 0.0)", "'deny'"],
                    ],
                    'starter' => 'function refundDecision(array $order, float $amount, float $refundedToday): string {}',
                    'solution' => <<<'PHP'
function refundDecision(array $order, float $amount, float $refundedToday): string
{
    return match (true) {
        $amount <= 0, $amount > $order['total'], $order['age_days'] > 30 => 'deny',
        $amount > 50, $refundedToday + $amount > 200 => 'ask',
        default => 'allow',
    };
}
PHP,
                    'explanation' => 'The rules are in the code, so no message from a customer can change them. The daily limit stops many small refunds, which a limit per refund would miss. In a real system, store money in cents as whole numbers, and count the refunds of the day inside a transaction with a lock.',
                ],
                'project' => '**Newsletter assistant.** The agent writes a draft and chooses the receivers. A person sees a preview with the number of receivers and has to confirm it. Without the confirmation nothing is sent.',
                'links' => ['Tool approvals in the Laravel AI SDK' => 'https://laravel.com/docs/ai-sdk'],
                'questions' => [
                    ['Which action should wait for a person?', ['A refund of 400 euros', 'A search in the help centre', 'Reading the status of an order', 'Counting the open tickets'], 'It costs money and is hard to undo. The others only read.'],
                    ['Where do the limits for refunds belong?', ['In your code, before the tool runs', 'In the instructions of the agent', 'In the description of the tool', 'In the text of the chat window'], 'The code is the only place that a customer cannot talk to.'],
                    ['What must an approval request show?', ['The action, the amount and the reason', 'Only a button with the text OK', 'The complete prompt of the agent', 'The name and version of the model'], 'A person who does not see what will happen clicks OK every time. Then the approval protects nobody.'],
                    ['Refunds under 50 euros are automatic. An attacker gets 40 euros twenty times. Which control was missing?', ['A limit for the total per day', 'A longer and stricter prompt', 'A better model for embeddings', 'A second queue for refunds'], 'Limits per action need a partner: a limit for the sum or for the number of actions.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Refund agent with approval',
            'intro' => 'An agent that checks the order and the policy, suggests a refund, and waits for an employee when the amount is high.',
            'steps' => [
                'Create `refunds` (`order_id`, `amount_cents`, `status`: `proposed`, `approved`, `rejected`, `paid`, and `reason`, `approved_by`) and `audit_log`.',
                'Create three tools: `OrderStatus`, `RefundPolicy` (reads your help centre) and `RefundOrder` with `needsApproval` and the rules of the exercise. Use a fake payment service.',
                'Create the agent `RefundAgent` with `RemembersConversations` and `#[MaxSteps(6)]`.',
                '`GET /api/approvals` shows the employees all open requests with customer, order, amount and reason. Only users with the role `support` may see and decide them.',
                <<<'MD'
`POST /api/approvals/{approval}` takes the decision and continues the conversation, so that the customer gets an answer:

```php
$decision = $request->boolean('approve')
    ? Decision::approve()
    : Decision::reject($request->validated('comment'));

$response = (new RefundAgent($customer))
    ->continue($approval->conversation_id, as: $customer)
    ->prompt(Decisions::from([$approval->tool_call_id => $decision]));
```
MD,
                'Add the setting `ai.writes_enabled`. When it is off, `RefundOrder` refuses.',
                'Write the tests: 60 euros waits for a person, a customer cannot approve, and one approval cannot be used twice.',
            ],
            'done' => [
                'A refund over 50 euros waits, and nothing is paid before the decision.',
                'The audit log shows every step from the question to the payment.',
                'The off switch stops new refunds at once.',
            ],
            'extra' => 'Remind the employees after four hours, and reject open requests after three days with a friendly message to the customer.',
            'question' => [
                'An agent with a bug is running in production and pays wrong refunds. How do you stop it, and how do you find out what happened?',
                <<<'MD'
**Stop it at once:** I switch off all writing tools with one setting. The chat still works and answers questions, but refunds go to people. This must work without a new deployment, and we must have tested it before.

**Limit the damage:** the daily limit has already stopped the worst. I list all refunds since the last release from the audit log, and stop the ones that are approved but not paid.

**Find the cause:** for every wrong refund the log has the conversation, the prompt version, the tool calls with their arguments and results, and the approver. I look for the pattern: a new prompt version? A wrong value from a tool? An attack? A missing rule in the code?

**Repair:** I fix the rule in the code, not only in the prompt, and write a test with this case. Then I correct the refunds and inform the customers.

**Go back carefully:** first with approval for every refund, then with the normal limits.

**Learn from it:** why did no alert come? Now there is one for the number and the sum of the refunds per hour.
MD,
                'Interviewers check whether you planned for the bad day: off switch, limits, log, alert. These four words should be in your answer.',
            ],
        ],
        'milestone' => [
            'title' => 'An agent under control',
            'outcomes' => [
                'Explain and write the loop of an agent',
                'Stop an agent before a risky action and continue after a decision',
                'Trace every action in an audit log',
            ],
            'question' => [
                'When would you use an agent, and when a normal workflow?',
                <<<'MD'
**A workflow** when I know the steps: read the invoice, check it, book it. The order is in my code, and an LLM does single steps such as reading the text. It is predictable, cheap, easy to test, and every error has a clear place.

**An agent** when the next step depends on what is found, and I cannot write all the ways down before: finding the reason for a strange bug, or answering a complaint where the solution can be in the order, in the delivery or in the policy.

**My checks before I choose an agent:**

- Is the task valuable enough for several model calls?
- Can I check the result, or can a person do it?
- What is the worst thing that can happen with these tools?
- Is there a simple solution that covers 80%?

Often I combine both: a workflow with fixed steps, and in one of them a small agent with few tools and a limit.

I start with the simplest version and make it more flexible only when real cases need it.
MD,
                'Many candidates want to build an agent for everything. Choosing the simpler solution with a reason is the senior answer.',
            ],
        ],
    ],

    [
        'title' => 'Model Context Protocol (MCP)',
        'goal' => 'Offer your application to AI clients such as chat apps and code editors with one standard interface.',
        'lessons' => [
            [
                'title' => 'What MCP is',
                'objectives' => [
                    'Explain the problem that MCP solves',
                    'Tell host, client and server, and tools, resources and prompts apart',
                    'Read the JSON-RPC messages of a tool call',
                ],
                'lesson' => <<<'MD'
Many AI applications could use your system: a chat app, a code editor, an agent. Without a standard, each of them needs its own integration. The **Model Context Protocol (MCP)** is an open standard for this connection. You write one server, and every MCP client can use it.

- **Host:** the AI application, for example Claude, VS Code or your own agent.
- **Client:** the connection inside the host. There is one for each server.
- **Server:** your program. It can offer three things:
  - **tools:** functions that the model can call
  - **resources:** data that can be read, such as files or records
  - **prompts:** ready-made templates that the user can choose

The messages are **JSON-RPC 2.0**. The client asks for the list of tools, and then it calls one:

```json
{"jsonrpc": "2.0", "id": 2, "method": "tools/call", "params": {"name": "search_tickets", "arguments": {"query": "late"}}}
```

The answer has the same `id`:

```json
{"jsonrpc": "2.0", "id": 2, "result": {"content": [{"type": "text", "text": "3 tickets found"}], "isError": false}}
```

There are two ways to connect: **stdio**, where the server is a program on the same computer, and **HTTP**, where it is a web address with a login.

MCP does not replace your REST API. The REST API serves browsers and mobile apps. The MCP server is a thin layer for AI clients, and it uses the same services and the same access rules.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 4,
                    'task' => 'Write `handleRpc(request, tools)`, the core of an MCP server. `tools` maps a name to `{ description, run }`. Support `tools/list` and `tools/call`. Return JSON-RPC answers with the same `id`. An unknown method gives the error code -32601, and an unknown tool -32602.',
                    'setup' => "const tools = { ping: { description: 'Test the connection', run: () => 'pong' } };",
                    'examples' => [
                        ["handleRpc({ jsonrpc: '2.0', id: 1, method: 'tools/list' }, tools)", "{ jsonrpc: '2.0', id: 1, result: { tools: [{ name: 'ping', description: 'Test the connection' }] } }"],
                        ["handleRpc({ jsonrpc: '2.0', id: 2, method: 'tools/call', params: { name: 'ping' } }, tools)", "{ jsonrpc: '2.0', id: 2, result: { content: [{ type: 'text', text: 'pong' }], isError: false } }"],
                        ["handleRpc({ jsonrpc: '2.0', id: 3, method: 'tools/delete' }, tools).error.code", '-32601'],
                        ["handleRpc({ jsonrpc: '2.0', id: 4, method: 'tools/call', params: { name: 'nope' } }, tools).error.code", '-32602'],
                    ],
                    'starter' => 'function handleRpc(request, tools) {}',
                    'solution' => <<<'JS'
function handleRpc(request, tools) {
  const reply = (body) => ({ jsonrpc: '2.0', id: request.id, ...body });
  const content = (text, isError) => ({ result: { content: [{ type: 'text', text: String(text) }], isError } });

  if (request.method === 'tools/list') {
    const list = Object.entries(tools).map(([name, { description }]) => ({ name, description }));
    return reply({ result: { tools: list } });
  }
  if (request.method === 'tools/call') {
    const { name, arguments: args = {} } = request.params;
    if (!Object.hasOwn(tools, name)) {
      return reply({ error: { code: -32602, message: `Unknown tool: ${name}` } });
    }
    try {
      return reply(content(tools[name].run(args), false));
    } catch (error) {
      return reply(content(error.message, true));
    }
  }
  return reply({ error: { code: -32601, message: `Unknown method: ${request.method}` } });
}
JS,
                    'explanation' => 'There are two kinds of errors. `error` means that the request itself is wrong. An error inside a tool is a normal `result` with `isError: true`, so that the model can read it and try something else. A real server also sends an `inputSchema` for every tool.',
                ],
                'project' => '**MCP server for your notes.** A small server with the tools `search_notes` and `read_note`. You use it from your code editor or chat app while you work.',
                'links' => ['Introduction to MCP' => 'https://modelcontextprotocol.io/docs/getting-started/intro'],
                'questions' => [
                    ['Which problem does MCP solve?', ['Every AI client needed its own integration', 'Language models were too slow for tools', 'REST APIs could not return JSON', 'Embeddings were too large for MySQL'], 'With a common protocol, one server works with all clients, like a USB plug for AI applications.'],
                    ['Which three things can an MCP server offer?', ['Tools, resources and prompts', 'Models, tokens and prices', 'Routes, views and controllers', 'Chunks, vectors and indexes'], 'The model calls tools, the application reads resources, and the user chooses prompts.'],
                    ['A tool in your MCP server fails, because the order does not exist. How do you report it?', ['As a result with `isError: true` and a text', 'By closing the connection to the client', 'With the status 500 and a stack trace', 'With an empty text and no error'], 'The model reads the text and can ask the user for another number.'],
                    ['Your company has a REST API. What is a good design for the MCP server?', ['A thin layer with the same services and rules', 'A copy of the database without access rules', 'A new system that replaces the REST API', 'One tool that runs any SQL query'], 'Business logic and permissions exist only once. Otherwise one of the two doors will be open one day.'],
                ],
            ],
            [
                'title' => 'An MCP server with Laravel',
                'objectives' => [
                    'Create a server and a tool with `laravel/mcp`',
                    'Protect the server like any other API',
                    'Return results that a model can use well',
                ],
                'lesson' => <<<'MD'
The official package turns a Laravel application into an MCP server:

```bash
composer require laravel/mcp
php artisan vendor:publish --tag=ai-routes
php artisan make:mcp-server HelpDeskServer
php artisan make:mcp-tool SearchTicketsTool
```

A tool has a description, a schema and a `handle` method:

```php
#[Description('Search the support tickets of the user. Returns at most 10.')]
#[IsReadOnly]
class SearchTicketsTool extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['query' => ['required', 'string', 'max:100']]);
        $tickets = $request->user()->tickets()
            ->whereLike('subject', "%{$data['query']}%")
            ->latest()
            ->get(['id', 'status', 'subject']);

        return Response::text(formatTickets($tickets->toArray()));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['query' => $schema->string()->description('Words from the subject')->required()];
    }
}
```

Add the class to `$tools` in the server, and register the server in `routes/ai.php`:

```php
Mcp::web('/mcp/help-desk', HelpDeskServer::class)->middleware(['auth:sanctum', 'throttle:60,1']);
```

Try it with `php artisan mcp:inspector mcp/help-desk`, and test it without a model:

```php
HelpDeskServer::actingAs($user)
    ->tool(SearchTicketsTool::class, ['query' => 'late'])
    ->assertOk()
    ->assertSee('My parcel is late');
```

An MCP server is a new door to your data. Use the same login, policies and limits as for the REST API, and start with tools that only read.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 2,
                    'task' => 'The result of a tool is text for a model, so it should be short and clear. Write `formatTickets(array $tickets, int $limit = 10): string` with one line per ticket: `#12 [open] My parcel is late`. Cut a subject after 60 characters and add `…`. When there are more tickets than the limit, add the last line `+3 more. Use a narrower search.` Without tickets, return `No tickets found.`',
                    'examples' => [
                        ["formatTickets([['id' => 12, 'status' => 'open', 'subject' => 'My parcel is late']])", "'#12 [open] My parcel is late'"],
                        ["formatTickets([['id' => 1, 'status' => 'open', 'subject' => 'A'], ['id' => 2, 'status' => 'closed', 'subject' => 'B']], 1)", '"#1 [open] A\n+1 more. Use a narrower search."'],
                        ['formatTickets([])', "'No tickets found.'"],
                    ],
                    'starter' => 'function formatTickets(array $tickets, int $limit = 10): string {}',
                    'solution' => <<<'PHP'
function formatTickets(array $tickets, int $limit = 10): string
{
    if ($tickets === []) {
        return 'No tickets found.';
    }

    $lines = [];
    foreach (array_slice($tickets, 0, $limit) as $ticket) {
        $subject = mb_strlen($ticket['subject']) > 60 ? mb_substr($ticket['subject'], 0, 60).'…' : $ticket['subject'];
        $lines[] = "#{$ticket['id']} [{$ticket['status']}] {$subject}";
    }
    if (count($tickets) > $limit) {
        $lines[] = '+'.(count($tickets) - $limit).' more. Use a narrower search.';
    }

    return implode("\n", $lines);
}
PHP,
                    'explanation' => 'The last line tells the model that the list is not complete, and what to do. Without it, the model would tell the user that there are only ten tickets. Short text lines also need fewer tokens than JSON with the same data.',
                ],
                'project' => '**MCP server for an online shop.** The owner asks in a chat app: "Which products are almost sold out?" and gets the answer from the live database, with tools that only read.',
                'links' => ['Laravel MCP' => 'https://laravel.com/docs/mcp'],
                'questions' => [
                    ['A search tool returns 10 tickets and says how many more there are. Why?', ['To save tokens and show that the list goes on', 'Because MCP allows only 10 results per call', 'To hide old tickets from the user', 'Because MySQL returns 10 rows at once'], 'A model believes what it reads. Without the hint, it takes the 10 tickets for the complete list.'],
                    ['What protects an MCP server on the internet?', ['The same login, policies and limits as your API', 'A long and secret name for every tool', 'The text "internal use only" in its description', 'Nothing, because only AI clients know it'], 'It is a normal public endpoint. Everybody can send JSON to it.'],
                    ['Which tool should your first MCP server have?', ['A search that only reads', 'A tool that deletes old tickets', 'A tool that changes passwords', 'A tool that runs Artisan commands'], 'Start where a mistake cannot destroy anything. Add writing tools later, with limits and logs.'],
                    ['How do you test an MCP tool automatically?', ['Call it in a feature test and check the result', 'Ask a chatbot and read its answer', 'Wait for the first messages of customers', 'It is not possible without a real model'], 'The tool is normal code: input, access check, output. The model is not needed for this test.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'MCP server for the help desk',
            'intro' => 'Connect your help desk with a real AI client. You ask questions in the chat app or editor, and the answers come from your database.',
            'steps' => [
                'Install `laravel/mcp` and create `HelpDeskServer`. Its instructions say in three sentences what the system is and what the tools can do.',
                'Create the tools `search_tickets`, `read_ticket` and `search_help_centre`, which only read, and `add_internal_note`, which writes and is logged.',
                'Keep the logic out of the tools: they call the same services and policies as your REST API.',
                'Register the server with `Mcp::web` and `auth:sanctum`. Create a token for yourself, and try every tool with the inspector.',
                'Connect an MCP client that you already use, and ask: "Which tickets about delivery are still open?"',
                'Write a feature test for every tool: the right result, wrong arguments, and a ticket that the user may not see.',
            ],
            'done' => [
                'An AI client answers a question with live data from your database.',
                'Without a token the server answers with 401.',
                'All tests pass.',
            ],
            'extra' => 'Add a resource with the list of the open tickets, and the prompt `summarize_day`, which the user can choose in the client.',
            'question' => [
                'Your boss asks: "We already have a REST API. Why do we need an MCP server?" What do you answer?',
                <<<'MD'
"For our website and our app we do not need it. The REST API stays as it is.

The MCP server is for a new kind of user: AI assistants. Our employees already work with chat apps and editors that can use tools. With an MCP server they can ask *Which deliveries are late today?* and get the answer from our system, without copying data by hand.

A REST API is made for programmers who read the documentation. An MCP server describes itself: the assistant asks which tools exist and how to use them. And we build it once, for all assistants that support the standard, instead of one plugin for each.

The effort is small, because it is a thin layer over the same code with the same permissions. I suggest a start with three tools that only read, for ten employees, for a month. We log every call. Then we see whether people use it, and decide about more.

If nobody works with such assistants, we should not build it now."
MD,
                'Speak about the benefit for people and about a small, safe start. And name the case in which it is not worth it.',
            ],
        ],
        'milestone' => [
            'title' => 'Your app speaks MCP',
            'outcomes' => [
                'Explain host, client and server with an example',
                'Build and test an MCP server with Laravel',
                'Connect a real AI client with login and limits',
            ],
            'question' => [
                'What is MCP, and which security risks does it bring?',
                <<<'MD'
MCP is an open protocol between AI applications and other systems. A server offers tools, resources and prompts. A client inside the AI application discovers and uses them. The messages are JSON-RPC, over standard input and output or over HTTP. The advantage: one integration for many clients.

**The risks:**

- **Too many rights:** the server can do more than the user may do. So: login, the same policies as the API, small tools, reading first.
- **Prompt injection:** a ticket or a web page that a tool returns can contain instructions for the model. So: approval before risky actions, and no combination of private data, foreign text and a way to send data out.
- **Foreign servers:** a server from the internet can be harmful, or its tool descriptions can change after the installation. So: use only servers from people you trust, read the code, fix the version.
- **Secrets:** tokens in the configuration of the client. So: one token per user, few rights, an end date.
- **No overview:** nobody knows which assistant did what. So: log every call with user, tool and arguments.

I treat an MCP server like every public API, plus the knowledge that its user can be tricked by text.
MD,
                'Give the definition in three sentences, then use most of the time for the risks. They show experience.',
            ],
        ],
    ],

    [
        'title' => 'Workflows and frameworks',
        'goal' => 'Choose the simplest design for an AI task, and stay independent of a single provider or framework.',
        'lessons' => [
            [
                'title' => 'Workflow patterns',
                'objectives' => [
                    'Name five patterns and an example for each',
                    'Choose a pattern for a task',
                    'Stop a pipeline early when a step gives a bad result',
                ],
                'lesson' => <<<'MD'
Most useful AI features are not agents but **workflows**: fixed steps in your code. Five patterns cover almost everything:

| Pattern | How it works | Example |
|---|---|---|
| Chain | The output of one step is the input of the next | outline → text → translation |
| Routing | A small model sorts the request, then a special prompt handles it | billing or technical question |
| Parallel | Split the work, then combine the results | summarize 200 reviews in groups |
| Orchestrator | A model plans the parts, and other calls do them | research report |
| Evaluator | One call writes, another one checks, until it is good | text with strict style rules |

Put a **gate** between the steps: a cheap check in normal code. Is the outline empty? Does the text have the right length? It is better to stop here than to pay for three more calls with a bad input.

In Laravel:

- **chain:** `Bus::chain([...])`, or simple method calls in one job
- **parallel:** `Bus::batch([...])`, and `then()` combines the results
- **routing:** a `match` on the category from a structured output

Save the result of every step. When step 4 fails, you continue with step 4 and not with step 1.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 3,
                    'task' => 'Write `runPipeline(steps, input)`. Every step is `{ name, run, check }`. `run` gets the output of the step before. `check` is optional and says whether the output is good. When it is not, run the step once more with the same input; after a second bad result, stop. Return `{ ok, output, failedAt, calls }`. `calls` counts every `run`.',
                    'setup' => <<<'JS'
const outline = { name: 'outline', run: (topic) => [topic, 'price', 'delivery'], check: (parts) => parts.length >= 3 };
const text = { name: 'text', run: (parts) => parts.join(', ') };
const broken = { name: 'broken', run: () => '', check: (output) => output !== '' };
JS,
                    'examples' => [
                        ["runPipeline([outline, text], 'shoes')", "{ ok: true, output: 'shoes, price, delivery', failedAt: null, calls: 2 }"],
                        ["runPipeline([outline, broken, text], 'shoes')", "{ ok: false, output: null, failedAt: 'broken', calls: 3 }"],
                    ],
                    'starter' => 'function runPipeline(steps, input) {}',
                    'solution' => <<<'JS'
function runPipeline(steps, input) {
  let output = input;
  let calls = 0;
  for (const { name, run, check = () => true } of steps) {
    const previous = output;
    let good = false;
    for (let attempt = 0; attempt < 2 && !good; attempt++) {
      output = run(previous);
      calls++;
      good = check(output);
    }
    if (!good) return { ok: false, output: null, failedAt: name, calls };
  }
  return { ok: true, output, failedAt: null, calls };
}
JS,
                    'explanation' => 'The second attempt gets `previous`, the good input, and not the bad output. `failedAt` tells you where to look, and `calls` shows what the failure has cost. With a real model, add the reason of the failed check to the second prompt.',
                ],
                'project' => '**Blog pipeline.** Topic → outline → check → text → title for search engines → a person approves. Every step is saved and can be repeated on its own.',
                'links' => [
                    'Building effective agents: workflow patterns (Anthropic)' => 'https://www.anthropic.com/engineering/building-effective-agents',
                    'Job chains and batches in Laravel' => 'https://laravel.com/docs/queues',
                ],
                'questions' => [
                    ['200 product reviews must be summarized quickly. Which pattern fits?', ['Parallel groups, and then one combined result', 'A chain with 200 steps, one for each review', 'An agent that chooses some of the reviews', 'Routing to a different prompt for each review'], 'The groups do not depend on each other, so they can run at the same time.'],
                    ['What is a gate between two steps?', ['A cheap check that can stop the pipeline', 'A login page in front of the model', 'A pause of one minute between two calls', 'A second database for the results'], 'It is normal code: is the list empty, is the text too long, is the JSON valid?'],
                    ['Step 4 of 5 fails because of a timeout. What is the best behaviour?', ['Repeat step 4 with the saved result of step 3', 'Start again from step 1 with a new input', 'Skip step 4 and go on with step 5', 'Delete all results and report an error'], 'Steps 1 to 3 are done and paid for. This only works when you have saved their results.'],
                    ['Invoice questions need other instructions than technical questions. Which pattern is this?', ['Routing', 'Evaluator', 'Orchestrator', 'Chunking'], 'First sort, then use the special prompt. Each prompt stays short and can be tested alone.'],
                ],
            ],
            [
                'title' => 'Choosing an AI framework',
                'objectives' => [
                    'Name the well-known frameworks and their purpose',
                    'Decide when one HTTP call is enough',
                    'Hide the provider behind a small interface of your own',
                ],
                'lesson' => <<<'MD'
| Tool | Language | Good for |
|---|---|---|
| Laravel AI SDK | PHP | AI features inside a Laravel application |
| Vercel AI SDK | TypeScript | Chat interfaces and streaming with React, Vue or Svelte |
| LangChain and LangGraph | Python, JavaScript | Complicated agents with state and many integrations |
| LlamaIndex | Python | RAG with many kinds of documents |
| SDK of a provider | many | New features of this provider from the first day |

Four questions before you add a framework:

1. **Does it fit the team?** A second service in Python means a second deployment and a second set of tests.
2. **Can you see the final prompt?** When a framework hides it, you cannot find out why an answer is bad.
3. **How often does it change?** Read the changelog of the last six months.
4. **Do you need it?** One call with a prompt is 20 lines with an HTTP client.

A good middle way is a **small interface of your own** between the application and the SDK:

```php
interface TextModel
{
    public function generate(string $prompt): string;
}
```

With it you can change the provider, test without a network, and add a second provider for emergencies. But do not build a big framework of your own. Start with the one method that you need today.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write the class `FallbackModel implements TextModel`. Its constructor gets a list of `TextModel` objects. `generate` tries them in this order and returns the first answer. When one of them throws a `RuntimeException`, it tries the next one. When all of them fail, throw a `RuntimeException` with all the messages.',
                    'setup' => <<<'PHP'
$down = new class implements TextModel
{
    public function generate(string $prompt): string
    {
        throw new RuntimeException('Provider A is down');
    }
};
$up = new class implements TextModel
{
    public function generate(string $prompt): string
    {
        return "Answer to: {$prompt}";
    }
};
PHP,
                    'examples' => [
                        ["(new FallbackModel([\$down, \$up]))->generate('Hi')", "'Answer to: Hi'"],
                        ["(new FallbackModel([\$down]))->generate('Hi')", 'throws RuntimeException'],
                    ],
                    'starter' => <<<'PHP'
interface TextModel
{
    public function generate(string $prompt): string;
}

class FallbackModel implements TextModel
{
    // your code
}
PHP,
                    'solution' => <<<'PHP'
interface TextModel
{
    public function generate(string $prompt): string;
}

class FallbackModel implements TextModel
{
    /** @param list<TextModel> $models */
    public function __construct(private array $models) {}

    public function generate(string $prompt): string
    {
        $errors = [];
        foreach ($this->models as $model) {
            try {
                return $model->generate($prompt);
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }

        throw new RuntimeException('All models failed: '.implode('; ', $errors));
    }
}
PHP,
                    'explanation' => '`FallbackModel` is a `TextModel` itself, so the rest of the application does not notice it. The Laravel AI SDK has this built in: `provider: [Lab::Gemini, Lab::Anthropic]`. Test your prompts with the second provider too, because another model can react differently to the same prompt.',
                ],
                'project' => '**Provider comparison.** The same ten tasks for three models behind one interface. A page shows the answers side by side with your grade, the time and the cost.',
                'links' => [
                    'Vercel AI SDK' => 'https://ai-sdk.dev/docs/introduction',
                    'LangChain documentation' => 'https://docs.langchain.com/',
                ],
                'questions' => [
                    ['A Laravel application needs one text summary. What is the simplest good choice?', ['The Laravel AI SDK, or one HTTP call', 'A separate Python service with LangGraph', 'Three frameworks behind one gateway', 'A model of your own on a new server'], 'Every extra part has to be deployed, updated and understood. One call does not need it.'],
                    ['Why do you put your own interface in front of an AI SDK?', ['To change the provider and to test offline', 'To make the answers of the model more exact', 'To hide the cost from the rest of the team', 'To get a lower price from the provider'], 'The application depends on your small interface and not on a foreign package.'],
                    ['A framework builds the prompt for you, and you cannot see it. What is the problem?', ['You cannot find out why an answer is bad', 'The prompt is always too short', 'The provider refuses hidden prompts', 'The framework becomes too fast'], 'Most errors are visible in the final prompt: a missing document, a wrong rule, a history that was cut.'],
                    ['Your main provider is down, and the second one answers. What must you check before you rely on this?', ['Your prompts also work well with the second model', 'Both models have the same number of parameters', 'The second provider is in the same country', 'Both providers use the same error codes'], 'A fallback that nobody has tested often fails on the day when it is needed. Run your test set with both.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Weekly insights pipeline',
            'intro' => 'Every Monday the shop owner gets one page: what the customers wrote about last week, with numbers and three suggestions.',
            'steps' => [
                'Create the command `insights:weekly` and schedule it: `Schedule::command(\'insights:weekly\')->weeklyOn(1, \'07:00\')`.',
                'Take the tickets of the last week in groups of 20. Every group is summarized in parallel (`Bus::batch`) with structured output: `topic`, and the ids of the tickets that belong to it.',
                'Combine the groups in PHP and count the tickets per topic. All numbers come from your code or from SQL, and never from the model.',
                'One more call writes the report: at most 200 words and three suggestions. The gate: every number in the text must be in your data.',
                'Save everything in `reports` (`week`, `data`, `text`, `status`). A person approves the report, and then it is sent by email.',
                'When a step fails, `insights:weekly --resume` continues with the saved results.',
            ],
            'done' => [
                '100 tickets become one report, and you can check every number with SQL.',
                'A failed group is repeated without the others.',
                'Running the command twice for the same week creates one report, not two.',
            ],
            'extra' => 'Compare with the week before: which topic is growing? Show the three topics with the largest change.',
            'question' => [
                'Why does your code count the tickets, and not the LLM?',
                <<<'MD'
An LLM predicts text. It is not a calculator. With 100 tickets in the prompt it can miss some, count one twice, or simply write a number that looks right. The next run may give another number. And nobody would notice, because "37 tickets about delivery" sounds as good as "41".

SQL and PHP count exactly, for free, in milliseconds, and I can test it.

**So I divide the work:**

- **The LLM does what it is good at:** it reads free text and says which topic a ticket belongs to, and it writes the final text.
- **The code does what it is good at:** counting, sorting, adding, comparing with last week.

**And I check the border:** the model returns the ids of the tickets, not only the number. I check that every id exists and appears once. In the final text, a simple check compares every number with my data. When one does not match, the text is written again.

With this, the owner can click on "37 tickets" and see exactly these 37.
MD,
                'Generalize it at the end: use the LLM for language and judgement, and code for everything that has one exact answer.',
            ],
        ],
        'milestone' => [
            'title' => 'The right design for the task',
            'outcomes' => [
                'Choose between a single call, a workflow and an agent',
                'Build a pipeline that can continue after an error',
                'Change the provider without changing the application',
            ],
            'question' => [
                'Design an AI system that reads 5,000 customer reviews every day and reports new problems.',
                <<<'MD'
**Questions first:** how fast must a problem be visible (hours or the next day)? Which languages? Who gets the report? What does a missed problem cost?

**Design, a workflow and not an agent:**

1. **Collect** new reviews into MySQL with an id from the source, so that nothing is counted twice.
2. **Clean:** remove spam, duplicates and personal data.
3. **Sort each review** with a small, cheap model and structured output: product, topic from a fixed list, sentiment, and "new topic" in free words. In a queue, with batches at night if one day of delay is fine.
4. **Group the new topics** with embeddings, so that "sole comes off" and "bottom is loose" become one problem.
5. **Count in SQL** per product and topic, and compare with the average of the last four weeks. Alert when a topic is three times higher and has at least ten reviews.
6. **Write the report** with a stronger model, with links to example reviews.
7. **A person** confirms a problem or marks it as a false alarm. This is our quality data.

**Cost:** 5,000 × about 300 tokens = 1.5 million tokens a day on a small model. This is cheap, so the final report can use a better one.

**Quality:** 200 reviews sorted by hand as a test set, precision and recall per topic, checked with every change.

**Failure:** every step can be repeated, and the raw reviews are kept.
MD,
                'Ask questions before you draw. Then show that numbers come from SQL, that the cost was estimated, and that somebody checks the quality.',
            ],
        ],
    ],
];
