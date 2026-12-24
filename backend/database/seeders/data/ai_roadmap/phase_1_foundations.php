<?php

// Weekends 1-4. In `questions`, the correct option comes first; the seeder changes the order.
return [
    [
        'title' => 'What AI is and how LLMs write text',
        'goal' => 'Know what AI, machine learning and LLM mean, count tokens and costs, and make your first LLM call from Laravel.',
        'lessons' => [
            [
                'title' => 'AI, machine learning and generative AI',
                'objectives' => [
                    'Explain the difference between AI, machine learning, deep learning and generative AI',
                    'Say when a simple rule is better than a model',
                    'Name AI features that a normal web application can offer',
                ],
                'lesson' => <<<'MD'
**Artificial intelligence (AI)** is the wide field: software that does tasks that normally need human thinking. The other words are parts of it.

| Term | Meaning | Example |
|---|---|---|
| Machine learning (ML) | The program finds the rule from examples | Spam filter |
| Deep learning | ML with large neural networks | Speech recognition |
| Generative AI | Models that create new content | Image generators, chat assistants |
| Large language model (LLM) | A generative model trained on a huge amount of text | Claude, GPT, Gemini |

In normal code **you write the rules**, and the computer applies them to data. In machine learning **you give data and answers**, and the computer finds the rules.

Rules are not old-fashioned:

- Use a **rule** when the logic is clear and must always be right: tax, permissions, prices.
- Use **classic ML** when the input is messy, you have many examples, and a few mistakes are acceptable: spam, categories, forecasts.
- Use an **LLM** when the input or the output is free text: summaries, drafts, questions about documents.

A rule is also your **baseline**. If a model is not clearly better than ten lines of code, do not ship the model.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 2,
                    'task' => 'Write `isRefundRequest(message)`. It returns `true` when the message contains `refund`, `money back` or `cancel my order`, in any letter case. Then find two real messages that your rule gets wrong.',
                    'examples' => [
                        ["isRefundRequest('I want my MONEY BACK')", 'true'],
                        ["isRefundRequest('Where is my order?')", 'false'],
                        ["isRefundRequest('I do not need a refund, thanks')", 'true'],
                    ],
                    'starter' => 'function isRefundRequest(message) {}',
                    'solution' => <<<'JS'
const PHRASES = ['refund', 'money back', 'cancel my order'];

function isRefundRequest(message) {
  const text = message.toLowerCase();
  return PHRASES.some((phrase) => text.includes(phrase));
}
JS,
                    'explanation' => 'The rule is fast, free and easy to test, but it reads words and not meaning. The third example is a false alarm, and "The shoes are too small, what can I do?" is missed. This gap is the reason for machine learning.',
                ],
                'project' => '**Contact form sorter.** Take 50 real messages from a contact form and let your rule mark the refund requests. Count the mistakes. This number is the score that every AI solution has to beat.',
                'links' => ['Introduction to machine learning (Google)' => 'https://developers.google.com/machine-learning/intro-to-ml'],
                'questions' => [
                    ['What is the main difference between normal programming and machine learning?', ['ML finds the rule from examples; in normal code you write it', 'ML programs work without any data or examples', 'Normal code cannot work with text, and ML can', 'ML programs always give more exact results than rules'], 'You give an ML algorithm inputs with the correct answers, and it finds a rule that connects them.'],
                    ['Which feature should be a plain rule and not a model?', ['Calculating the tax on an invoice', 'Finding the topic of a customer email', 'Describing what is on a photo', 'Writing a first draft of a product text'], 'Tax has one exact answer that you can test. A model that is right in 98% of the cases is worse than the formula.'],
                    ['Which order goes from the widest term to the narrowest?', ['AI, machine learning, deep learning, LLM', 'Machine learning, AI, LLM, deep learning', 'LLM, deep learning, machine learning, AI', 'Deep learning, AI, LLM, machine learning'], 'LLMs are large neural networks (deep learning), deep learning is a part of machine learning, and machine learning is a part of AI.'],
                    ['Your new model sorts 82% of the messages correctly. A ten-line keyword rule reaches 81%. What is the best decision?', ['Keep the rule: one point does not pay for a model', 'Ship the model, because models always win in the long run', 'Ship both and choose one at random for each message', 'Delete the rule, because rules cannot be tested'], 'A baseline protects you from complicated solutions that bring almost nothing. Go on with the model only when it is clearly better.'],
                ],
            ],
            [
                'title' => 'Tokens, context windows and temperature',
                'objectives' => [
                    'Explain how an LLM writes a text, one token at a time',
                    'Estimate the tokens and the cost of a request',
                    'Choose a temperature that fits the task',
                ],
                'lesson' => <<<'MD'
An LLM does one thing: it reads the text so far and predicts the **next token**. It adds this token to the text and repeats, until the answer is finished.

A **token** is a piece of text: a short word, a part of a long word, or a punctuation mark. In English one token is about 4 characters, so 100 tokens are about 75 words. Code and other languages often need more.

Three numbers matter in every project:

- **Context window:** the maximum number of tokens in one request. Instructions, chat history, documents and the answer share it.
- **Price:** you pay for input tokens and for output tokens. Output tokens usually cost several times more.
- **Temperature:** how much chance the model uses when it picks the next token. Use a low value (0 to 0.3) for facts and data, and a higher one (0.7 to 1) for ideas. Some newer models accept only their default value, so check the documentation.

Two results that surprise beginners:

1. The model **does not look up facts**. It writes a likely text, so it can be wrong and still sound sure. This is called a **hallucination**.
2. The model **remembers nothing** between two requests. Your application sends the whole conversation every time.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 2,
                    'task' => 'Write `estimateCost(prompt, outputTokens, price)`. Estimate the input tokens as the number of characters divided by 4, rounded up. `price` is `{ input, output }` in dollars per 1 million tokens. Return the cost in dollars.',
                    'examples' => [
                        ["estimateCost('a'.repeat(4000), 500, { input: 2, output: 10 })", '0.007'],
                        ["estimateCost('', 0, { input: 2, output: 10 })", '0'],
                        ["10_000 * estimateCost('a'.repeat(4000), 500, { input: 2, output: 10 })", '70'],
                    ],
                    'starter' => 'function estimateCost(prompt, outputTokens, price) {}',
                    'solution' => <<<'JS'
function estimateCost(prompt, outputTokens, price) {
  const inputTokens = Math.ceil(prompt.length / 4);
  return (inputTokens * price.input + outputTokens * price.output) / 1_000_000;
}
JS,
                    'explanation' => 'In the first example the output is only a third of the tokens, but more than two thirds of the cost. So a shorter answer often saves more than a shorter prompt. The rule with 4 characters is only an estimate: every API response tells you the real number of tokens.',
                ],
                'project' => '**AI price calculator.** A small web page: paste a prompt, choose a model and enter the requests per month. It shows the monthly cost. Take the prices from the price page of the provider and show the date when you copied them.',
                'links' => [
                    'Large language models (Google ML Crash Course)' => 'https://developers.google.com/machine-learning/crash-course/llm',
                    'Tokens in the Gemini API' => 'https://ai.google.dev/gemini-api/docs/tokens',
                ],
                'questions' => [
                    ['What does an LLM do at each step while it writes an answer?', ['It predicts the next token from all the text so far', 'It searches the internet for the best sentence', 'It copies a matching answer from its database', 'It writes the whole answer at once and then checks it'], 'Everything an LLM writes comes from repeating this one step. There is no database of answers behind it.'],
                    ['A chatbot forgets what the user said two messages ago. What is the most likely cause?', ['The application did not send the earlier messages', 'The temperature is too high', 'The model needs more training on this user', 'The answer was streamed'], 'A model has no memory between requests. The application has to send the conversation again each time.'],
                    ['You extract invoice numbers from text with an LLM. Which setting fits best?', ['A low temperature, because there is one correct answer', 'A high temperature, because numbers need variety', 'A long answer, because numbers have many digits', 'A second model that writes the numbers as words'], 'Chance is useful for ideas and harmful for facts. A low temperature makes the result more stable, but you still have to check it.'],
                    ['A document of 3,000 tokens is sent with every question. The answers have 200 tokens, and output tokens cost five times more. What saves the most money?', ['Send only the parts of the document that matter', 'Ask for answers with 100 tokens instead of 200', 'Set the temperature to 0', 'Write the question in fewer words'], 'The input costs 3,000 units and the output 200 × 5 = 1,000 units, so the document is the largest part. Sending only the useful parts is the idea behind RAG (weekends 10 to 12).'],
                ],
            ],
        ],
        'build' => [
            'title' => 'AI Help Desk project and your first LLM call',
            'intro' => 'You build one project for 24 weekends: the **AI Help Desk**, a support system for an online shop. Every weekend adds one feature. At the end it is a complete portfolio project with Laravel, MySQL, JavaScript and a REST API.',
            'steps' => [
                'Create the project with `composer create-project laravel/laravel ai-help-desk` and a MySQL database. Push it to GitHub, and check that `.env` is not in the repository.',
                'Create the table `tickets`: `customer_name`, `customer_email`, `subject`, `body`, `category` (nullable) and `status` (`open`, `answered`, `closed`).',
                'Write 30 realistic tickets in a seeder: late parcels, refunds, broken products, invoices, login problems. Real texts matter more than many texts.',
                'Add the API: `GET /api/tickets` with pagination, `GET /api/tickets/{ticket}`, and `POST /api/tickets` with a Form Request.',
                'Install the AI SDK: `composer require laravel/ai`, `php artisan vendor:publish --provider="Laravel\Ai\AiServiceProvider"` and `php artisan migrate`. Create an API key (Google AI Studio has a free plan) and put it into `.env` as `GEMINI_API_KEY`.',
                <<<'MD'
Add a command to `routes/console.php`:

```php
use Illuminate\Support\Facades\Artisan;
use Laravel\Ai\Enums\Lab;

use function Laravel\Ai\agent;

Artisan::command('ai:ask {question}', function (string $question) {
    $response = agent('You are a support assistant. Answer in two sentences.')
        ->prompt($question, provider: Lab::Gemini);

    $this->line($response->text);
    $this->comment("Tokens: {$response->usage->inputTokens} in, {$response->usage->outputTokens} out");
});
```
MD,
            ],
            'done' => [
                '`php artisan ai:ask "What is a refund?"` prints an answer and both token counts.',
                '`GET /api/tickets` returns the seeded tickets as JSON.',
                'The API key is only in `.env`, and `.env` is not in Git.',
            ],
            'extra' => 'Ask the same creative question three times and compare the answers. Then ask three times for a fact. Write down what changes and what stays the same.',
            'question' => [
                'Explain what happens between `php artisan ai:ask "What is a refund?"` and the printed answer. Name every step, and say where the tokens are counted.',
                <<<'MD'
1. Artisan reads the argument and runs the closure of the command.
2. The SDK builds a request: the instructions (system message), the question (user message), the model name and the API key from the configuration.
3. It sends an HTTPS request to the provider.
4. The provider splits the text into tokens. These are the **input tokens**: instructions plus question.
5. The model predicts one token after the other until it is finished. These are the **output tokens**.
6. The provider returns JSON with the text, the finish reason and the usage.
7. The SDK turns the JSON into a response object, and the command prints the text and the token counts.

Nothing is stored at the model: the next call starts from zero.
MD,
                'A good answer names both kinds of tokens and says that the instructions are paid for in every request. Many beginners think that only their question costs money.',
            ],
        ],
        'milestone' => [
            'title' => 'First LLM call',
            'outcomes' => [
                'Explain AI, machine learning and LLM to a colleague in one minute',
                'Estimate the tokens and the cost of a request',
                'Call an LLM from Laravel and read its token usage',
            ],
            'question' => [
                'What is a hallucination, and how do you deal with it in a product?',
                <<<'MD'
A hallucination is an answer that sounds right but is not true or not supported by any source. It happens because an LLM predicts likely text. It does not look up facts, and it has no reliable feeling for what it does not know.

You cannot remove it completely, so you design for it:

- **Give the facts:** put the right documents into the prompt (RAG) and ask for sources.
- **Allow "I don't know":** say in the prompt what to answer when the information is missing.
- **Check in code:** numbers, dates and ids against the database.
- **Keep a person in the loop** for important decisions.
- **Measure:** a set of test questions with known answers shows how often it happens.
MD,
                'Interviewers want to hear that you treat it as a normal property of the technology and build protection around it, not that a better prompt solves it.',
            ],
        ],
    ],

    [
        'title' => 'Vectors and a little Python',
        'goal' => 'Compare texts with numbers, the base of search and recommendations, and read the Python that most AI examples use.',
        'lessons' => [
            [
                'title' => 'Vectors and cosine similarity',
                'objectives' => [
                    'Describe a text or a product as a list of numbers',
                    'Calculate the cosine similarity of two vectors',
                    'Find the most similar items in a list',
                ],
                'lesson' => <<<'MD'
Computers compare numbers, not meaning. So AI turns things into **vectors**: lists of numbers. A simple vector for a text counts its words:

| | delivery | late | refund |
|---|---|---|---|
| Ticket A | 2 | 1 | 0 |
| Ticket B | 1 | 1 | 0 |
| Ticket C | 0 | 0 | 3 |

A and B point in a similar direction, and C points somewhere else. **Cosine similarity** measures the angle between two vectors:

`cosine(a, b) = (a · b) / (|a| × |b|)`

- `a · b` is the **dot product**: multiply the numbers at the same position and add the results.
- `|a|` is the **length** of the vector: the square root of `a · a`.
- 1 means the same direction, 0 means nothing in common, −1 means opposite.

For A and B: `(2×1 + 1×1 + 0×0) / (√5 × √2) = 3 / 3.16 = 0.95`. For A and C: `0`.

Cosine similarity ignores the length of the vectors. So a short ticket and a long ticket about the same problem are still similar.

The same formula is behind semantic search, recommendations and RAG. Only the vectors get better: in weekend 9 a model creates them, and then they describe the meaning.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 3,
                    'task' => 'Write `cosine(a, b)` and `topK(query, items, k)`. Each item is `{ id, vector }`. `topK` returns the ids of the `k` most similar items, best first. A vector with only zeros has the similarity 0 with everything.',
                    'examples' => [
                        ['cosine([1, 0], [1, 0])', '1'],
                        ['cosine([0, 0], [1, 1])', '0'],
                        ['topK([2, 1, 0], [{ id: 1, vector: [1, 1, 0] }, { id: 2, vector: [0, 0, 3] }, { id: 3, vector: [2, 1, 0] }], 2)', '[3, 1]'],
                    ],
                    'starter' => "function cosine(a, b) {}\n\nfunction topK(query, items, k) {}",
                    'solution' => <<<'JS'
function cosine(a, b) {
  let dot = 0;
  let lengthA = 0;
  let lengthB = 0;
  for (let i = 0; i < a.length; i++) {
    dot += a[i] * b[i];
    lengthA += a[i] ** 2;
    lengthB += b[i] ** 2;
  }
  return lengthA && lengthB ? dot / Math.sqrt(lengthA * lengthB) : 0;
}

function topK(query, items, k) {
  return items
    .map(({ id, vector }) => ({ id, score: cosine(query, vector) }))
    .sort((a, b) => b.score - a.score)
    .slice(0, k)
    .map(({ id }) => id);
}
JS,
                    'explanation' => '**Time** O(n × d + n log n) for n items with d numbers each. This is fine for some thousands of items. For millions of items, vector databases use an index that finds *almost* the best items much faster.',
                ],
                'project' => '**"You may also like".** For an online shop, describe every product as a vector: one column for each category, colour and price group, with 0 or 1. Show the three most similar products on the product page.',
                'links' => ['Embeddings (Google ML Crash Course)' => 'https://developers.google.com/machine-learning/crash-course/embeddings'],
                'questions' => [
                    ['What is the dot product of `[2, 0, 1]` and `[3, 5, 4]`?', ['10', '14', '15', '6'], '2×3 + 0×5 + 1×4 = 10. The zero removes the 5 completely.'],
                    ['Two word-count vectors have a cosine similarity of 0. What does this mean?', ['The two texts share no words', 'The two texts are identical', 'One text is twice as long as the other', 'One of the texts has no meaning'], 'The dot product is 0 only when no position has a value in both vectors. For word counts this means: no word in common.'],
                    ['Why does cosine similarity work well for texts of different length?', ['It compares only the direction of the vectors', 'It cuts both texts to the same number of words', 'It gives longer texts a bonus', 'It counts only the first ten words'], 'A text repeated twice has a vector that is twice as long but has the same direction, so the similarity is 1.'],
                    ['You compare a query with 2 million stored vectors, one by one, for every search. What is the usual fix?', ['A vector index for approximate neighbours', 'Sorting the vectors by their id before the search', 'Storing each vector twice', 'A larger page size for the results'], 'An index such as HNSW looks at only a small part of the vectors. It can miss a few of the best matches, but it answers in milliseconds.'],
                ],
            ],
            [
                'title' => 'Python for PHP and JavaScript developers',
                'objectives' => [
                    'Read and write simple Python: functions, lists, dictionaries and loops',
                    'Use list comprehensions and `Counter`',
                    'Create a virtual environment and install a package',
                ],
                'lesson' => <<<'MD'
You do not need Python to build AI features in Laravel. But most AI examples, notebooks and training tools use it, so you should **read** it well and write small scripts.

```python
import re

def normalise(text):                             # no braces: the indentation is the block
    words = re.findall(r"[a-z]+", text.lower())
    return [w for w in words if len(w) > 2]      # list comprehension

ticket = {"id": 7, "body": "My parcel is late"}  # dictionary
print(normalise(ticket["body"]))                 # ['parcel', 'late']
```

| PHP or JavaScript | Python |
|---|---|
| `null` | `None` |
| `$a && !$b` | `a and not b` |
| `count($a)`, `a.length` | `len(a)` |
| `array_map(…)`, `a.map(…)` | `[f(x) for x in a]` |
| `` `Hi ${name}` `` | `f"Hi {name}"` |
| `['id' => 7]`, `{ id: 7 }` | `{"id": 7}` |
| Composer, npm | pip |

Every project keeps its own packages in a **virtual environment**:

```bash
python -m venv .venv
.venv\Scripts\activate       # Windows (Linux and macOS: source .venv/bin/activate)
pip install requests
```

Two traps: the indentation is part of the syntax, so do not mix tabs and spaces. And `=` copies the reference: after `b = a`, a change in the list `b` is also visible in `a`.

For this lesson you do not have to install Python: the **Code** tab runs it in the browser.
MD,
                'exercise' => [
                    'language' => 'python',
                    'difficulty' => 2,
                    'task' => 'Write `top_words(texts, k)`. It returns the `k` most frequent words of all texts as a list of `(word, count)`. Ignore the letter case and the words in `STOP`. Words with the same count are sorted from A to Z.',
                    'examples' => [
                        ['top_words(["Late delivery", "The delivery is late", "Refund please"], 2)', '[("delivery", 2), ("late", 2)]'],
                        ['top_words([], 3)', '[]'],
                    ],
                    'starter' => "import re\nfrom collections import Counter\n\nSTOP = {\"the\", \"is\", \"a\", \"my\", \"i\", \"and\", \"to\"}\n\ndef top_words(texts, k):\n    pass",
                    'solution' => <<<'PY'
import re
from collections import Counter

STOP = {"the", "is", "a", "my", "i", "and", "to"}

def top_words(texts, k):
    counts = Counter()
    for text in texts:
        counts.update(w for w in re.findall(r"[a-z]+", text.lower()) if w not in STOP)
    return sorted(counts.items(), key=lambda pair: (-pair[1], pair[0]))[:k]
PY,
                    'explanation' => '`Counter` is a dictionary that counts. The sort key `(-count, word)` sorts by the count from high to low, and then by the word. `counts.most_common(k)` is shorter, but it leaves words with the same count in the order in which they appeared.',
                ],
                'project' => '**Weekly word report.** Export the support messages or product reviews of one month as CSV, and let a Python script print the 20 most frequent words for each product. New problems show up here first.',
                'links' => [
                    'The Python tutorial' => 'https://docs.python.org/3/tutorial/',
                    'collections: Counter' => 'https://docs.python.org/3/library/collections.html',
                ],
                'questions' => [
                    ['What does `[x * 2 for x in [1, 2, 3] if x > 1]` return?', ['`[4, 6]`', '`[2, 4, 6]`', '`[1, 4, 6]`', '`[2, 3]`'], 'The condition keeps 2 and 3, and the first part doubles them.'],
                    ['How does Python know which lines belong to a function?', ['By their indentation', 'By curly braces', 'By the word `end`', 'By a semicolon after the last line'], 'The block ends where the indentation goes back. This is why mixed tabs and spaces cause errors.'],
                    ['Why do you create a virtual environment for a Python project?', ['Each project keeps its own package versions', 'The code runs faster in it', 'It protects the source code from others', 'Python does not start without it'], 'It is similar to the `vendor` or `node_modules` folder: an update in one project cannot break another one.'],
                    ['After `b = a` and `b.append(4)`, the list `a` also has the 4. Why?', ['Both names point to the same list', '`append` changes all lists in the file', 'Python copies the list back at the end', 'The names are sorted from A to Z'], 'An assignment does not copy a list. Use `b = a.copy()` when you need a second one. PHP copies arrays here, and JavaScript behaves like Python.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Similar tickets with word counts',
            'intro' => 'Support agents answer the same problem many times. Show them older tickets about the same problem. You use no AI service yet, only your own vectors.',
            'steps' => [
                'Create `App\Services\TextVector` with `fromText(string $text): array`. It returns word counts such as `[\'delivery\' => 2, \'late\' => 1]`. Use lowercase, and skip stop words and words with fewer than three letters.',
                <<<'MD'
Add the similarity. Only words that are in both texts change the dot product:

```php
public static function cosine(array $a, array $b): float
{
    $dot = 0;
    foreach (array_intersect_key($a, $b) as $word => $count) {
        $dot += $count * $b[$word];
    }
    $square = fn (array $v) => array_sum(array_map(fn (int $n) => $n ** 2, $v));
    $length = sqrt($square($a) * $square($b));

    return $length > 0 ? $dot / $length : 0.0;
}
```
MD,
                'Add `GET /api/tickets/{ticket}/similar`. It returns the five most similar tickets with `id`, `subject` and `score` (two decimals), and never the ticket itself.',
                'Write tests: two delivery tickets are more similar to each other than a delivery ticket and an invoice ticket.',
                'Measure the time with 30 and with 5,000 tickets (`Benchmark::measure()`), and write both numbers in the README.',
            ],
            'done' => [
                'The endpoint finds sensible tickets for three tickets that you choose yourself.',
                'The tests pass.',
                'You know from your two measurements how the time grows with the number of tickets.',
            ],
            'extra' => 'Words that are in almost every ticket ("order", "hello") say little. Give rare words more weight with TF-IDF: `count × log(number of tickets / tickets with this word)`.',
            'question' => [
                'Your endpoint compares one ticket with every other ticket on every request. What does this cost, and what do you change when there are 500,000 tickets?',
                <<<'MD'
For n tickets with about w words the cost is O(n × w), and the request also has to load all the texts from the database. With 500,000 tickets it is far too slow.

Improvements, in this order:

1. **Do the work once:** calculate the vector when a ticket is saved (in a queued job) and store it.
2. **Compare fewer tickets:** only the same language, the same category and the last 12 months, or take the best 200 from a full-text index first.
3. **Cache** the result for each ticket.
4. **Use an index:** embeddings in a database with a vector index (pgvector, MariaDB, Qdrant) answer in milliseconds.

Word counts also have a limit in quality: "parcel" and "package" share no word, so the similarity is 0. Embeddings solve this.
MD,
                'Start with the cheap steps. Filtering and calculating once often bring more than a new database.',
            ],
        ],
        'milestone' => [
            'title' => 'Text as numbers',
            'outcomes' => [
                'Calculate a cosine similarity on paper and explain it',
                'Read a short Python script and change it',
                'Offer "similar items" in a web application without an external service',
            ],
            'question' => [
                'How would you build a simple "related articles" feature for a blog without any AI service?',
                <<<'MD'
**Version 1:** articles with the same tags, sorted by the number of common tags and then by date. One SQL query, easy to explain.

**Version 2:** compare the text. Turn each article into a word vector (lowercase, no stop words, rare words count more with TF-IDF) and use the cosine similarity.

**Performance:** calculate the related articles when an article is saved, in a queued job, and store the five ids in a table. The page only reads them.

**Quality:** check 20 articles by hand, or measure how often visitors click on the suggestions.

**Limit:** it matches words, not meaning. When this is not good enough, replace the word vectors with embeddings. The rest of the design stays the same.
MD,
                'The strong points here are the simple first version, the work done in advance, and a way to measure the quality.',
            ],
        ],
    ],

    [
        'title' => 'Classic machine learning',
        'goal' => 'Train and test a small text classifier in PHP, without a library, and judge it with the right numbers.',
        'lessons' => [
            [
                'title' => 'Supervised learning with naive Bayes',
                'objectives' => [
                    'Explain training data, labels, features and models',
                    'Train a naive Bayes classifier from scratch',
                    'Explain why the data is split into a training part and a test part',
                ],
                'lesson' => <<<'MD'
**Supervised learning** needs examples together with the correct answer, the **label**:

| Text (the features) | Label |
|---|---|
| my parcel is late | delivery |
| send me the invoice again | billing |

**Training** turns the examples into a **model**. The model then predicts the label of texts that it has never seen.

**Naive Bayes** is a good first model for text. For every label it asks: how frequent is this label, and how likely are these words in it? The label with the highest score wins:

`score(label) = log P(label) + sum of log P(word | label)`

- `P(label)` is the share of the training texts with this label.
- `P(word | label) = (count of the word in this label + 1) / (all words of this label + number of different words)`.
- The **+1** is called *Laplace smoothing*. Without it, one word that a label has never had would make the whole probability 0.
- The logarithm turns a product of very small numbers into a sum, so the result does not become 0 in the computer.

It is *naive* because it treats all words as independent. This is wrong, but it works surprisingly well for sorting texts.

**Always split your data:** train with about 80% and test with the other 20%. A model that is tested on its own training data only shows that it can remember. When it is very good on the training data and bad on new data, it is **overfitted**.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write a naive Bayes classifier: `train(array $examples): array` and `classify(array $model, string $text): string`. Every example is `[text, label]`. The label with the highest score wins: `score(label) = log P(label) + sum of log P(word | label)`, with `P(word | label) = (count of the word in this label + 1) / (all words of this label + number of different words)`.',
                    'setup' => <<<'PHP'
$model = train([
    ['my parcel is late', 'delivery'],
    ['parcel did not arrive', 'delivery'],
    ['send me the invoice', 'billing'],
    ['wrong amount on the invoice', 'billing'],
]);
PHP,
                    'examples' => [
                        ["classify(\$model, 'the parcel is lost')", "'delivery'"],
                        ["classify(\$model, 'I need an invoice')", "'billing'"],
                    ],
                    'starter' => "function train(array \$examples): array {}\n\nfunction classify(array \$model, string \$text): string {}",
                    'solution' => <<<'PHP'
function words(string $text): array
{
    preg_match_all('/[a-z]+/', strtolower($text), $matches);

    return $matches[0];
}

function train(array $examples): array
{
    $model = ['texts' => [], 'words' => [], 'vocabulary' => []];
    foreach ($examples as [$text, $label]) {
        $model['texts'][$label] = ($model['texts'][$label] ?? 0) + 1;
        foreach (words($text) as $word) {
            $model['words'][$label][$word] = ($model['words'][$label][$word] ?? 0) + 1;
            $model['vocabulary'][$word] = true;
        }
    }

    return $model;
}

function classify(array $model, string $text): string
{
    $scores = [];
    foreach ($model['texts'] as $label => $count) {
        $counts = $model['words'][$label] ?? [];
        $total = array_sum($counts) + count($model['vocabulary']);
        $scores[$label] = log($count / array_sum($model['texts']));
        foreach (words($text) as $word) {
            $scores[$label] += log((($counts[$word] ?? 0) + 1) / $total);
        }
    }
    arsort($scores);

    return array_key_first($scores);
}
PHP,
                    'explanation' => 'Training only counts words, so it takes milliseconds. "lost" and "need" are not in the training data: with smoothing they get a small chance in every label and hardly change the result.',
                ],
                'project' => '**Spam filter for a contact form.** Train it with 200 old messages that you marked as `spam` or `ok`. A button "This is spam" in the admin area adds new examples, and a nightly command trains the model again.',
                'links' => ['Supervised learning (Google)' => 'https://developers.google.com/machine-learning/intro-to-ml'],
                'questions' => [
                    ['What is a label in supervised learning?', ['The correct answer for a training example', 'The name of the file with the model', 'A word that appears in many texts', 'The number of training rounds'], 'The algorithm learns the connection between the input (features) and this answer.'],
                    ['Why does naive Bayes add 1 to every word count?', ['So one unknown word does not turn the result into 0', 'So that longer texts get a higher score than short ones', 'To remove stop words from the text', 'To make all labels equally frequent'], 'The probabilities are multiplied. A single 0 would delete all the other evidence for this label.'],
                    ['A model is right in 99% of its training examples and in 61% of new examples. What is this called?', ['Overfitting', 'Smoothing', 'Tokenizing', 'Hallucination'], 'The model has remembered the examples and not the general rule. More varied data or a simpler model helps.'],
                    ['You have 1,000 labelled tickets. Which test gives an honest result?', ['Train with 800 tickets and test with the other 200', 'Train with all 1,000 and test with 200 of them', 'Train with 1,000 and test with the same 1,000', 'Train with 990 and test with the 10 easiest'], 'Test data must be new for the model. And with only 10 easy examples the result is mostly luck.'],
                ],
            ],
            [
                'title' => 'Accuracy, precision, recall and F1',
                'objectives' => [
                    'Read a confusion matrix',
                    'Calculate precision, recall and F1 for one class',
                    'Choose the number that fits the business problem',
                ],
                'lesson' => <<<'MD'
**Accuracy** is the share of correct predictions, and it can lie. When 98 of 100 payments are honest, a model that always says "honest" has an accuracy of 98% and finds no fraud at all.

So count four cases for the class that you care about, here *fraud*:

| | Model says fraud | Model says honest |
|---|---|---|
| **It is fraud** | true positive (TP) | false negative (FN), missed |
| **It is honest** | false positive (FP), false alarm | true negative (TN) |

- **Precision** = TP / (TP + FP). When the model says "fraud", how often is it right?
- **Recall** = TP / (TP + FN). How much of the real fraud does it find?
- **F1** = 2 × P × R / (P + R). One number that is only high when both are high.

Precision and recall pull against each other. When the model raises the alarm more easily, it finds more fraud (recall goes up) but also accuses more honest customers (precision goes down). The business decides what is worse:

- A spam filter needs high **precision**. One lost customer email is worse than one spam mail in the inbox.
- A search for dangerous products needs high **recall**. One missed case is worse than one extra check.

You will meet the same thinking again for search (weekend 12) and for testing LLMs (weekend 21).
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write `metrics(array $actual, array $predicted, string $class): array`. Both lists have the same length. Return `precision`, `recall` and `f1`, rounded to two decimals. Return 0.0 where you would divide by zero.',
                    'examples' => [
                        ["metrics(['fraud', 'fraud', 'ok', 'fraud'], ['fraud', 'ok', 'ok', 'ok'], 'fraud')", "['precision' => 1.0, 'recall' => 0.33, 'f1' => 0.5]"],
                        ["metrics(['ok', 'ok'], ['ok', 'ok'], 'fraud')", "['precision' => 0.0, 'recall' => 0.0, 'f1' => 0.0]"],
                    ],
                    'starter' => 'function metrics(array $actual, array $predicted, string $class): array {}',
                    'solution' => <<<'PHP'
function metrics(array $actual, array $predicted, string $class): array
{
    $tp = $fp = $fn = 0;
    foreach ($actual as $i => $label) {
        if ($predicted[$i] === $class) {
            $label === $class ? $tp++ : $fp++;
        } elseif ($label === $class) {
            $fn++;
        }
    }
    $precision = $tp + $fp > 0 ? $tp / ($tp + $fp) : 0.0;
    $recall = $tp + $fn > 0 ? $tp / ($tp + $fn) : 0.0;
    $f1 = $precision + $recall > 0 ? 2 * $precision * $recall / ($precision + $recall) : 0.0;

    return ['precision' => round($precision, 2), 'recall' => round($recall, 2), 'f1' => round($f1, 2)];
}
PHP,
                    'explanation' => 'In the first example the model is always right when it says "fraud", so the precision is 1. But it finds only one of three cases, so the recall is 0.33. A report that shows only the precision would hide this problem.',
                ],
                'project' => '**Review moderation report.** Mark 100 product reviews by hand as `ok` or `abusive`, let a keyword filter do the same, and show the confusion matrix, precision and recall on one page. Then decide if the filter may hide reviews on its own.',
                'links' => ['Accuracy, precision, recall (Google ML Crash Course)' => 'https://developers.google.com/machine-learning/crash-course/classification/accuracy-precision-recall'],
                'questions' => [
                    ['A model marks 10 tickets as urgent, and 8 of them really are. In total there were 16 urgent tickets. What are precision and recall?', ['Precision 80%, recall 50%', 'Precision 50%, recall 80%', 'Precision 80%, recall 80%', 'Precision 62%, recall 50%'], 'Precision = 8 / 10. Recall = 8 / 16. The model is careful, but it misses half of the urgent tickets.'],
                    ['When is accuracy a misleading number?', ['When one class is much more frequent than the others', 'When there are more than 100 examples in the test data', 'When the model is very fast', 'When all classes have the same size'], 'Always answering with the frequent class already gives a high accuracy, although the model is useless.'],
                    ['A filter deletes spam at once and nobody checks it. Which number matters most?', ['A high precision, so no real mail is deleted', 'A high recall, so every spam mail is deleted', 'A high accuracy on the training data', 'A low F1 score'], 'A false alarm cannot be repaired here. If the mails only went to a spam folder, a lower precision would be acceptable.'],
                    ['You lower the limit at which the model says "fraud". What usually happens?', ['Recall goes up and precision goes down', 'Recall goes down and precision goes up', 'Both go up', 'Both stay the same'], 'More payments are marked: more real fraud is found, and more honest customers are accused.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Ticket category classifier',
            'intro' => 'Sort new tickets into categories with your own model. It runs in PHP, costs nothing, and no data leaves your server.',
            'steps' => [
                'Label your tickets: `delivery`, `billing`, `returns`, `account` or `product`. You need at least 100, so write more examples. You can ask `ai:ask` for drafts, but read and correct each one.',
                'Put `train` and `classify` into `App\Services\NaiveBayes` and write a unit test.',
                'Split the data in a fixed way: tickets with an id that can be divided by 5 are the test part (20%), and all others are the training part.',
                '`php artisan tickets:train` trains the model and saves it as JSON in `storage/app/private`.',
                '`php artisan tickets:evaluate` classifies the test part and prints the accuracy, and a table with precision and recall for each category.',
                'Set the category of a new ticket in `POST /api/tickets`. Add `PATCH /api/tickets/{ticket}`, so an agent can correct it.',
            ],
            'done' => [
                '`tickets:evaluate` prints precision and recall for every category.',
                'The accuracy is better than the simplest baseline: always the most frequent category.',
                'A corrected category is used in the next training.',
            ],
            'extra' => 'Turn the scores into probabilities, and leave the category empty when the model is not sure. Which limit gives the best mix of correct and empty categories?',
            'question' => [
                'Your classifier has an accuracy of 85%, but the category "account" has a recall of only 20%. What does this mean, and what do you do?',
                <<<'MD'
The model finds only one of five "account" tickets. The other four go to a wrong category and wait in the wrong list. The accuracy hides it, because "account" is probably rare.

Steps:

1. **Look at the confusion matrix:** where do these tickets go? If most of them land in "product", the two categories may overlap.
2. **Count the examples.** With 8 training tickets for "account" the model cannot learn much. Collect or write more real ones.
3. **Read the wrong tickets.** Maybe people write "password" and "login", and these words are missing in the training data. Maybe the labels are wrong.
4. **Train again** and compare the numbers of all categories, not only this one.

Until it is better: leave the category empty when the model is not sure, so that a person decides.
MD,
                'The point is to go from a number to the real examples. Most problems of small models are problems of the data.',
            ],
        ],
        'milestone' => [
            'title' => 'Your own model',
            'outcomes' => [
                'Train and test a text classifier without a library',
                'Read a confusion matrix and choose the right number for a problem',
                'Explain overfitting and the reason for test data',
            ],
            'question' => [
                'What is the difference between precision and recall? Give an example where each one matters more.',
                <<<'MD'
Both look at one class, for example "fraud".

- **Precision:** of all cases that the model marked, how many are really fraud? It shows the false alarms.
- **Recall:** of all real fraud cases, how many did the model find? It shows the missed cases.

**Precision matters more** when a false alarm is expensive: a filter that deletes emails, or a system that blocks customers.

**Recall matters more** when a missed case is expensive: a medical test, or a search for dangerous products. A person can check the false alarms afterwards.

You can move the balance with the limit of the model: a lower limit gives more recall and less precision. F1 combines both into one number, but I always look at the two values, because the business has to choose between them.
MD,
                'Give the definitions in your own words and connect them to a cost. This shows that you can use the numbers and not only repeat formulas.',
            ],
        ],
    ],

    [
        'title' => 'Neural networks and transformers',
        'goal' => 'Understand how a network learns and what happens inside an LLM, well enough to explain it to others.',
        'lessons' => [
            [
                'title' => 'How a neural network learns',
                'objectives' => [
                    'Describe a neuron with weights, bias and activation function',
                    'Explain loss, gradient descent and learning rate',
                    'Train a very small model in JavaScript',
                ],
                'lesson' => <<<'MD'
A **neuron** multiplies each input by a **weight**, adds a **bias**, and sends the sum through an **activation function**:

`output = activation(w1 × x1 + w2 × x2 + b)`

A **neural network** is many neurons in layers. Its weights and biases are the **parameters**: a large LLM has billions of them. The activation function, for example ReLU (`max(0, x)`), is important. Without it, many layers together could only do what one layer can do.

Training repeats four steps:

1. **Predict** with the current weights.
2. Measure the error with a **loss**, for example the mean of `(prediction − correct)²`.
3. Find the **gradient**: how does the loss change when a weight goes up a little? For many layers this is done with *backpropagation*.
4. Move every weight a small step in the other direction: `w = w − rate × gradient`.

The **learning rate** is the size of the step. When it is too small, the training takes forever. When it is too large, the loss jumps around or explodes.

For one weight and one bias, `error = w × x + b − y`. The gradients are the mean of `2 × error × x` for `w`, and the mean of `2 × error` for `b`. This is all you need for the exercise. An LLM learns with the same loop. Only the network and the amount of data are much larger.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 3,
                    'task' => 'Write `fitLine(points, rate = 0.05, steps = 2000)`. `points` is a list of `[x, y]`. Start with `w = 0` and `b = 0`, run gradient descent, and return `{ w, b }` rounded to two decimals.',
                    'examples' => [
                        ['fitLine([[0, 1], [1, 3], [2, 5], [3, 7]])', '{ w: 2, b: 1 }'],
                        ['fitLine([[1, 10], [2, 8], [3, 6]])', '{ w: -2, b: 12 }'],
                    ],
                    'starter' => 'function fitLine(points, rate = 0.05, steps = 2000) {}',
                    'solution' => <<<'JS'
function fitLine(points, rate = 0.05, steps = 2000) {
  let w = 0;
  let b = 0;
  for (let step = 0; step < steps; step++) {
    let gradientW = 0;
    let gradientB = 0;
    for (const [x, y] of points) {
      const error = w * x + b - y;
      gradientW += (2 * error * x) / points.length;
      gradientB += (2 * error) / points.length;
    }
    w -= rate * gradientW;
    b -= rate * gradientB;
  }
  const round = (n) => Math.round(n * 100) / 100;
  return { w: round(w), b: round(b) };
}
JS,
                    'explanation' => 'Try `rate = 0.3` with the first points: every step is too large, the numbers explode, and the result is `NaN`. Then try 5 steps instead of 2,000: the line is not ready yet. These are the two most common problems in real training too.',
                ],
                'project' => '**Delivery time forecast.** Use old orders (distance, weight, weekday) to predict the delivery days with a small linear model, and show "Usually arrives in 3 days" on the order page. Compare it with the simple average.',
                'links' => [
                    'Gradient descent (Google ML Crash Course)' => 'https://developers.google.com/machine-learning/crash-course/linear-regression/gradient-descent',
                    'Neural networks, explained with animations (3Blue1Brown)' => 'https://www.3blue1brown.com/topics/neural-networks',
                ],
                'questions' => [
                    ['What does training change in a neural network?', ['Its weights and biases', 'Its programming language', 'The training examples', 'The number of layers'], 'The structure and the data stay the same. Only the parameters move, step by step, to lower the loss.'],
                    ['The loss jumps up and down and then becomes `NaN`. What do you try first?', ['A smaller learning rate', 'A larger learning rate', 'More layers', 'Fewer examples'], 'The steps are too large and jump over the lowest point, further away each time.'],
                    ['Why does a network need activation functions?', ['Without them, many layers are no better than one', 'They make the training data smaller', 'They translate words into tokens', 'They stop the training at the right moment'], 'Layers of weighted sums without an activation function are together only one weighted sum. The function between the layers makes curves and complicated decisions possible.'],
                    ['What is the loss?', ['A number that says how wrong the predictions are', 'The number of deleted weights', 'The tokens that do not fit into the context window', 'The time for one training step'], 'Training means changing the weights so that this number gets smaller.'],
                ],
            ],
            [
                'title' => 'Transformers and attention',
                'objectives' => [
                    'Explain what attention does with an example sentence',
                    'Describe the way from a text to the next token',
                    'Show with numbers what the temperature changes',
                ],
                'lesson' => <<<'MD'
Today's LLMs are **transformers**. The way from a text to the next token:

1. **Tokenize:** split the text into tokens. Each token has a number.
2. **Embed:** turn every token into a vector that also knows its position.
3. **Attention layers,** many of them: every token collects information from the other tokens.
4. **Scores:** the last vector gives one score (a *logit*) for every token that the model knows.
5. **Softmax:** turn the scores into probabilities and pick one token.

**Attention** answers the question "which other words matter for this word?" In *"The shoe does not fit into the box because it is too small"*, the word *it* has to look at *box*. For this, every token has a *query* (what do I look for?), a *key* (what do I offer?) and a *value* (my information). The better a query matches a key, the more of that value is used. An LLM looks only at **earlier** tokens, because during training it must not see the word that it has to predict.

Simple attention compares every token with every earlier token. Twice the text means about four times the work. This is one reason why long contexts are slow and expensive.

**Softmax with temperature:** `p = exp(score / T) / sum of all exp(score / T)`

| Scores 2, 1, 0 | first | second | third |
|---|---|---|---|
| T = 0.5 | 0.87 | 0.12 | 0.02 |
| T = 1 | 0.67 | 0.24 | 0.09 |
| T = 2 | 0.51 | 0.31 | 0.19 |

A low temperature makes the best token stronger. A high temperature gives the others a chance.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 3,
                    'task' => 'Write `softmax(scores, temperature = 1)`. Return the probabilities, rounded to two decimals. It must also work for large scores: `Math.exp(1000)` is `Infinity`.',
                    'examples' => [
                        ['softmax([2, 1, 0])', '[0.67, 0.24, 0.09]'],
                        ['softmax([2, 1, 0], 0.5)', '[0.87, 0.12, 0.02]'],
                        ['softmax([1000, 1000])', '[0.5, 0.5]'],
                    ],
                    'starter' => 'function softmax(scores, temperature = 1) {}',
                    'solution' => <<<'JS'
function softmax(scores, temperature = 1) {
  const max = Math.max(...scores);
  const exps = scores.map((score) => Math.exp((score - max) / temperature));
  const sum = exps.reduce((a, b) => a + b, 0);
  return exps.map((value) => Math.round((value / sum) * 100) / 100);
}
JS,
                    'explanation' => 'Subtracting the largest score does not change the result, because every value is divided by the same factor. But it prevents `Infinity / Infinity = NaN`. A temperature of 0 would divide by zero, so real systems treat it as "always take the best token".',
                ],
                'project' => '**Next-word demo.** A page that shows bars with the probabilities of the next word for a short sentence, and a slider for the temperature. With it you can explain an LLM to a customer in one minute.',
                'links' => [
                    'The illustrated transformer (Jay Alammar)' => 'https://jalammar.github.io/illustrated-transformer/',
                    'Transformers, explained with animations (3Blue1Brown)' => 'https://www.3blue1brown.com/topics/neural-networks',
                ],
                'questions' => [
                    ['What is attention for?', ['Each token can use information from other tokens', 'The model checks whether its answer is true', 'Rare words are removed before the training', 'The model knows how long the user is reading'], 'The meaning of a word depends on its neighbours. Attention decides how much each neighbour counts.'],
                    ['What does softmax do?', ['It turns scores into probabilities', 'It splits the text into tokens', 'It shortens the prompt', 'It saves the weights to the disk'], 'The model gives a score for every possible next token. After softmax the scores can be used to choose one.'],
                    ['The temperature goes from 1 to 0.2. What happens to the most likely token?', ['It becomes even more likely', 'It becomes less likely', 'It is never chosen', 'Nothing changes'], 'Dividing by a small number makes the differences between the scores larger, so the best token wins more often.'],
                    ['Why may an LLM look only at earlier tokens during the training?', ['Later tokens contain the answer to predict', 'Later tokens use another alphabet', 'Earlier tokens are always more important', 'Later tokens do not have a vector'], 'If it could see the next word, it would simply copy it and learn nothing.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Reply autocomplete with a small language model',
            'intro' => 'Build a very small language model that predicts the next word from the last word. It uses counts instead of a neural network, but the idea is the one behind an LLM: text in, next token out.',
            'steps' => [
                'Collect text: write or export 50 support replies into `storage/app/private/replies.txt`.',
                'Create the table `bigrams` with `word`, `next_word` and `count`, and a unique index on (`word`, `next_word`). A command reads the file and counts which word follows which word.',
                'Add `GET /api/autocomplete?text=thank`. It returns the three most likely next words with their probabilities.',
                'Add a page with a text area. Ask for suggestions 300 ms after the last key press, and insert the first one with the Tab key.',
                'Write `php artisan bigrams:write thank --words=20`: the model writes a text by choosing one next word after the other.',
            ],
            'done' => [
                'Suggestions appear in less than 100 ms, and `EXPLAIN` shows that the query uses the index.',
                'The written text sounds almost right, but it has no meaning. You can explain why.',
            ],
            'extra' => 'Use the last two words instead of one (a trigram model) and compare the texts. Then add a temperature to the choice with your softmax idea.',
            'question' => [
                'Your small model and an LLM both predict the next token. Name three differences that explain why the LLM writes so much better.',
                <<<'MD'
1. **Context.** My model sees one word. After "the" it does not know whether the text is about parcels or invoices. An LLM uses thousands of earlier tokens, and attention finds the important ones.
2. **Similar words share knowledge.** For my table, "parcel" and "package" are two unrelated entries, and a pair that never appeared has the count 0. An LLM turns words into vectors, so it can use what it learned about one word for a similar one.
3. **Size.** 50 replies and a few hundred counts against a huge part of the public text and billions of parameters.

A fourth difference: after this training, an LLM is trained again to follow instructions and to answer helpfully. A pure next-word model only continues the text.
MD,
                'The most important point is the context. If you can explain why one word of context is not enough, you have understood what attention is for.',
            ],
        ],
        'milestone' => [
            'title' => 'Inside an LLM',
            'outcomes' => [
                'Explain how a model learns: prediction, loss, gradient, step',
                'Draw the way from a text to the next token',
                'Explain the temperature with numbers',
            ],
            'question' => [
                'Explain to a product manager how an LLM produces an answer, and why the answer can be wrong.',
                <<<'MD'
"Think of a very good autocomplete. The model has read a huge amount of text and learned which words usually follow which others, in which context. When you ask a question, it writes the most fitting next word, then the next one, until the answer is complete.

This is why it is so good with language: summaries, translations, drafts.

It is also why it can be wrong. It does not look into a database. When it does not know something, it still writes what a good answer would look like, and it sounds just as sure. It also does not know our prices, our customers, or what happened after its training.

So for our product this means: we give it the right documents with each question, we show the source, and a person decides when money is involved."
MD,
                'Avoid technical words here. The interviewer checks whether you can explain the risk and the consequence for the product.',
            ],
        ],
    ],
];
