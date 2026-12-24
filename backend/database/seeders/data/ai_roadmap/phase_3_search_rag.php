<?php

// Weekends 9-12. In `questions`, the correct option comes first; the seeder changes the order.
return [
    [
        'title' => 'Embeddings and semantic search',
        'goal' => 'Search by meaning instead of exact words, and store the vectors in MySQL.',
        'lessons' => [
            [
                'title' => 'Embeddings',
                'objectives' => [
                    'Explain what an embedding is and what it is used for',
                    'Create embeddings with Laravel',
                    'Build a search with a minimum similarity',
                ],
                'lesson' => <<<'MD'
In weekend 2 your vectors counted words. *"Where is my package?"* and *"The parcel has not arrived"* share no word, so their similarity was 0.

An **embedding model** solves this. It turns a text into a vector with, for example, 768 or 1,536 numbers. Texts with a **similar meaning** get similar vectors, also when the words are different. Many models even do this across languages.

```php
use Laravel\Ai\Embeddings;

$response = Embeddings::for([
    'Where is my package?',
    'The parcel has not arrived',
])->dimensions(768)->generate();

$response->embeddings; // [[0.12, -0.03, …], [0.11, -0.05, …]]
```

Semantic search has two parts:

1. **Before the search:** create the embedding of every document once, and store it.
2. **For every search:** create the embedding of the question, and find the stored vectors with the highest cosine similarity.

Rules:

- Compare only vectors from the **same model with the same size**. When you change the model, create all of them again.
- Send many texts in one request. This is much faster than one request per text.
- Create a new embedding only when the text has changed.
- There is always a "best" result, even for a senseless question. So use a **minimum similarity**, and test which value fits your model and your texts.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write `searchByVector(array $query, array $documents, int $limit = 3, float $minimum = 0.5): array`. Every document is `[\'id\' => …, \'embedding\' => […]]`. Return `[id => cosine similarity]` with the best matches first, rounded to two decimals, without matches below the minimum.',
                    'setup' => <<<'PHP'
$documents = [
    ['id' => 1, 'embedding' => [1.0, 0.0]],
    ['id' => 2, 'embedding' => [0.6, 0.8]],
    ['id' => 3, 'embedding' => [0.0, 1.0]],
];
PHP,
                    'examples' => [
                        ['searchByVector([1.0, 0.0], $documents)', '[1 => 1.0, 2 => 0.6]'],
                        ['searchByVector([0.0, 2.0], $documents, limit: 1)', '[3 => 1.0]'],
                        ['searchByVector([-1.0, 0.0], $documents)', '[]'],
                    ],
                    'starter' => 'function searchByVector(array $query, array $documents, int $limit = 3, float $minimum = 0.5): array {}',
                    'solution' => <<<'PHP'
function cosine(array $a, array $b): float
{
    $dot = $lengthA = $lengthB = 0.0;
    foreach ($a as $i => $value) {
        $dot += $value * $b[$i];
        $lengthA += $value ** 2;
        $lengthB += $b[$i] ** 2;
    }

    return $lengthA > 0 && $lengthB > 0 ? $dot / sqrt($lengthA * $lengthB) : 0.0;
}

function searchByVector(array $query, array $documents, int $limit = 3, float $minimum = 0.5): array
{
    $scores = [];
    foreach ($documents as $document) {
        $score = cosine($query, $document['embedding']);
        if ($score >= $minimum) {
            $scores[$document['id']] = $score;
        }
    }
    arsort($scores);

    return array_map(fn (float $score) => round($score, 2), array_slice($scores, 0, $limit, preserve_keys: true));
}
PHP,
                    'explanation' => 'Without `preserve_keys`, `array_slice` numbers the results from 0 and you lose the ids. Round at the end: when you round first, two close results can change places. Some providers return vectors with the length 1. Then the dot product alone is the cosine similarity, which is faster.',
                ],
                'project' => '**Smart help page.** Visitors find the right help article with their own words. Log the searches without a result: this list shows which articles are missing.',
                'links' => [
                    'Embeddings in the Gemini API' => 'https://ai.google.dev/gemini-api/docs/embeddings',
                    'Embeddings (Google ML Crash Course)' => 'https://developers.google.com/machine-learning/crash-course/embeddings',
                ],
                'questions' => [
                    ['Two texts have very similar embeddings. What does this tell you?', ['The texts have a similar meaning', 'The texts have the same length', 'The texts come from the same author', 'The texts start with the same word'], 'The embedding describes the meaning. The words, the length and even the language can be different.'],
                    ['You change from embedding model A to model B. What happens to the stored vectors?', ['All of them must be created again with B', 'Nothing, because vectors are compatible', 'They must be rounded to two decimals', 'New ones from B can be mixed with the old ones'], 'Every model has its own space of numbers. A comparison between two models gives a number, but it means nothing.'],
                    ['A visitor searches for "pizza" in your shoe shop and gets three help articles. Why?', ['There is no minimum similarity', 'The model was trained with pizza', 'The index of the table is broken', 'The search word is too short'], 'Some vector is always the nearest one. Without a minimum, the search shows it even when it has nothing to do with the question.'],
                    ['When do you create the embedding of a help article?', ['When the article is saved or changed', 'For every search, for all articles', 'When a visitor opens the article', 'Every night, for all articles again'], 'The text decides the vector. As long as the text is the same, the stored vector stays correct.'],
                ],
            ],
            [
                'title' => 'Storing and searching vectors',
                'objectives' => [
                    'Store embeddings in MySQL in a compact form',
                    'Explain what a vector index does',
                    'Choose between MySQL, PostgreSQL, MariaDB and a vector database',
                ],
                'lesson' => <<<'MD'
An embedding with 768 numbers needs about 3 KB as 32-bit numbers (4 bytes each). As JSON text it needs about five times more, and it must be parsed for every search.

| Store | How it searches | Good for |
|---|---|---|
| MySQL and PHP | Load the vectors and compare them in PHP | Up to about 2,000 vectors per search |
| PostgreSQL with pgvector | In SQL, with a vector index | Most projects that need more |
| MariaDB 11.7 or newer | In SQL, with a vector index | Projects that already use MariaDB |
| Qdrant and other vector databases | An extra server | Millions of vectors with many filters |

MySQL 9 has a `VECTOR` column type, but the free Community version cannot calculate the distance in SQL. So you compare in PHP, which takes roughly 0.1 seconds for 1,000 vectors.

A **vector index** (often *HNSW*) does not compare every vector. It walks through a network of neighbours and finds *almost* the best matches in milliseconds. You give up a little accuracy for a lot of speed.

With PostgreSQL or MariaDB, Laravel searches in the database:

```php
// Migration
$table->vector('embedding', dimensions: 768)->index();

// Search
$articles = Article::query()
    ->whereVectorSimilarTo('embedding', $questionVector, minSimilarity: 0.6)
    ->limit(5)
    ->get();
```

Before you add a new database, **filter first**. "Only articles in the language of the visitor, from this category" can turn 50,000 candidates into 500.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 2,
                    'task' => 'Write `packVector(array $vector): string` and `unpackVector(string $binary): array`. Use 32-bit floats in little-endian order: the format `g` of PHP\'s `pack()`. Every number then needs exactly 4 bytes.',
                    'examples' => [
                        ['strlen(packVector([0.5, -1.25, 3.0]))', '12'],
                        ['unpackVector(packVector([0.5, -1.25, 3.0]))', '[0.5, -1.25, 3.0]'],
                        ['round(unpackVector(packVector([0.1]))[0], 6)', '0.1'],
                    ],
                    'starter' => "function packVector(array \$vector): string {}\n\nfunction unpackVector(string \$binary): array {}",
                    'solution' => <<<'PHP'
function packVector(array $vector): string
{
    return pack('g*', ...$vector);
}

function unpackVector(string $binary): array
{
    return array_values(unpack('g*', $binary));
}
PHP,
                    'explanation' => '`unpack` starts its keys at 1, so you need `array_values`. A 32-bit number keeps about 7 digits: 0.1 comes back as 0.10000000149. This makes no difference for the similarity. Save the result in a binary column. It is the same format that `STRING_TO_VECTOR` uses in MySQL 9.',
                ],
                'project' => '**Duplicate finder for a CRM.** Find companies that are almost the same ("Müller GmbH" and "Mueller GmbH & Co.") with embeddings, show the pairs in a list, and let a person confirm every merge.',
                'links' => [
                    'pgvector' => 'https://github.com/pgvector/pgvector',
                    'Search in Laravel, with vectors' => 'https://laravel.com/docs/search',
                    'Qdrant documentation' => 'https://qdrant.tech/documentation/',
                ],
                'questions' => [
                    ['How many bytes do 768 numbers need as 32-bit floats?', ['3,072', '768', '6,144', '24,576'], '32 bits are 4 bytes, and 768 × 4 = 3,072. The number 24,576 would be the bits.'],
                    ['What does an HNSW index give up to be so fast?', ['It can miss a few of the best matches', 'It cannot store the text of the document', 'It works only with English texts', 'It forgets the oldest vectors'], 'It is an *approximate* search. For a help page nobody notices when match number 4 is missing.'],
                    ['Your help centre has 400 articles in MySQL. What is a good first version?', ['Vectors in MySQL, compared in PHP', 'A cluster with three vector databases', 'All 400 articles in every prompt', 'A model that is trained with the articles'], 'Comparing 400 vectors takes about 50 milliseconds in PHP. Start simple, measure, and change when the numbers say so.'],
                    ['A vector search over 50,000 rows is too slow. What do you try before a new database?', ['Filter by language and category first', 'Store the vectors as JSON text instead', 'Sort all rows by their title', 'Compare every vector twice'], 'Fewer candidates means less work, and the results get better at the same time.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Semantic help search',
            'intro' => 'Give the shop a help centre that finds the right article, even when the customer uses other words.',
            'steps' => [
                'Create the table `articles`: `title`, `body`, `category`, `language`, `embedding` (`$table->binary(\'embedding\')->nullable()`), `content_hash` and `embedded_at`. Write 30 short help articles: delivery, returns, sizes, payment, account.',
                'The job `EmbedArticle` runs after an article is saved. It embeds the title together with the text, and stops when `content_hash` has not changed.',
                '`php artisan articles:embed` creates all missing embeddings, 50 texts per request.',
                '`GET /api/articles/search?q=…` returns the five best articles with their score. Cache the embedding of a question for one day.',
                'Find the minimum similarity: print the scores of 10 good and 10 senseless questions, and choose a value between the two groups.',
                'Compare with `LIKE \'%…%\'`: 10 questions in other words than the articles. How often is the right article in the top 3?',
            ],
            'done' => [
                '"My package is lost" finds the article "Track your delivery".',
                '"What is the capital of France?" finds nothing.',
                'The comparison with `LIKE` is a table in the README.',
            ],
            'extra' => 'Start PostgreSQL with pgvector in Docker, load the same articles, and compare the code and the search time.',
            'question' => [
                'When are PHP and MySQL enough for a vector search, and when do you change to pgvector or to a vector database?',
                <<<'MD'
**PHP and MySQL are enough** for up to about 2,000 vectors per search. With a filter (customer, language, category) the table can be much larger, because only the candidates count. The advantages: no new server, normal backups, normal transactions, and exact results.

**Signs that it is time to change:**

- the search takes more than about 200 ms, although it filters first
- every request loads many megabytes of vectors into PHP
- the number of documents grows quickly

**Next step:** PostgreSQL with pgvector or MariaDB. The search runs in SQL with an index, and vectors stay next to the other data. This covers most business applications, up to millions of rows.

**A special vector database** makes sense for many millions of vectors, complicated filters at high load, or features such as built-in hybrid search. The price: one more system to run, and the data has to be kept in sync.

I decide with a measurement of my own data, not with a benchmark from the internet.
MD,
                'The main point is that every new system costs work every month. Show that you know the signs, and that you measure first.',
            ],
        ],
        'milestone' => [
            'title' => 'Search by meaning',
            'outcomes' => [
                'Explain embeddings with an example',
                'Create, store and compare vectors in Laravel and MySQL',
                'Set a minimum similarity from your own data',
            ],
            'question' => [
                'Explain embeddings and semantic search to a backend developer who has never used them.',
                <<<'MD'
"An embedding model is a function: text in, list of numbers out, for example 768 numbers. It is trained so that texts with a similar meaning get similar lists. *Parcel is late* and *package not arrived* are close to each other, and *invoice address* is far away.

Semantic search uses this. When you save an article, you call the model once and store the numbers next to the article. When somebody searches, you turn the question into numbers with the same model, and take the rows with the highest cosine similarity. It is like `ORDER BY similarity DESC LIMIT 5`.

What you have to know:

- Use the same model for both sides. A new model means new vectors for everything.
- There is always a nearest row, so set a minimum.
- It is weak with exact codes such as `TS-4410`. For those you keep the normal keyword search next to it.
- One or two thousand rows can be compared in PHP. For more, use an index, for example pgvector."
MD,
                'Compare the new thing with something that the listener knows, here a column and `ORDER BY`. Then name the limits.',
            ],
        ],
    ],

    [
        'title' => 'Preparing documents',
        'goal' => 'Turn long documents into good, small pieces, and keep the search index up to date with queues.',
        'lessons' => [
            [
                'title' => 'Splitting documents into chunks',
                'objectives' => [
                    'Explain why long documents are split',
                    'Choose a size and an overlap for the chunks',
                    'Keep the information that a chunk needs to make sense alone',
                ],
                'lesson' => <<<'MD'
One vector for a manual with 40 pages is useless: it is an average of all subjects. Very small pieces are bad too: *"It takes 14 days."* What takes 14 days?

So you split documents into **chunks**: pieces that make sense on their own. Good values to start with are 200 to 400 words, with an **overlap** of 10 to 20%, so that a sentence at the border is complete in at least one chunk. Then test with real questions (weekend 12).

Three ways, from simple to good:

1. **Fixed size:** always N words. Easy, but it cuts through lists and tables.
2. **By structure:** split at headings and paragraphs, and cut a part only when it is too long. This is the best start for manuals, Markdown and HTML.
3. **With context:** put the title and the heading at the start of every chunk: *"Returns policy > Shoes: It takes 14 days."* This small step helps a lot, because the vector then knows the subject.

Save this with every chunk: the document, the heading, the page, the language, the position, and **who may read it**. You need it for filters, for the link to the source, and to delete the chunk again.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 3,
                    'task' => 'Write `chunkWords(text, size, overlap)`. Every chunk has at most `size` words and starts with the last `overlap` words of the chunk before. Do not add a last chunk that has only repeated words. Throw a `RangeError` when the overlap is not smaller than the size.',
                    'examples' => [
                        ["chunkWords('a b c d e f g', 3, 1)", "['a b c', 'c d e', 'e f g']"],
                        ["chunkWords('a b c d', 3, 1)", "['a b c', 'c d']"],
                        ["chunkWords('', 5, 1)", '[]'],
                        ["chunkWords('a b c', 2, 2)", 'throws RangeError'],
                    ],
                    'starter' => 'function chunkWords(text, size, overlap) {}',
                    'solution' => <<<'JS'
function chunkWords(text, size, overlap) {
  if (overlap >= size) throw new RangeError('The overlap must be smaller than the size');
  const words = text.split(/\s+/).filter(Boolean);
  const chunks = [];
  for (let start = 0; start < words.length; start += size - overlap) {
    chunks.push(words.slice(start, start + size).join(' '));
    if (start + size >= words.length) break;
  }
  return chunks;
}
JS,
                    'explanation' => 'The step is `size - overlap`. With an overlap of the same size the step would be 0 and the loop would never end, so the check comes first. The `break` prevents a last chunk such as "g" that is already part of the one before.',
                ],
                'project' => '**Contract search.** Split the contracts of a small company by clause, and find every clause about "notice period" with a link to the page. Each chunk knows its contract, its number and who may read it.',
                'links' => ['Contextual retrieval (Anthropic)' => 'https://www.anthropic.com/engineering/contextual-retrieval'],
                'questions' => [
                    ['Why is one embedding for a manual with 40 pages a bad idea?', ['The vector mixes all subjects of the manual', 'Embedding models cannot read numbers', 'MySQL cannot store texts of this length', 'Long texts always get a vector of zeros'], 'A question about returns is only a little similar to a mix of returns, sizes, payment and history of the company.'],
                    ['What is the overlap between two chunks for?', ['Sentences at the border stay complete', 'The chunks get shorter and cheaper', 'Duplicate documents are found', 'The headings are removed'], 'Without it, one half of the answer can be in chunk 4 and the other half in chunk 5.'],
                    ['A chunk says only "It takes 14 days." What is the best improvement?', ['Add the title and the heading to the chunk', 'Make every chunk exactly one sentence long', 'Delete all the short chunks', 'Raise the minimum similarity'], '"Returns policy > Refund: It takes 14 days." can be found and understood.'],
                    ['A text has 1,000 words. The chunks have 250 words and an overlap of 50. How many chunks are there?', ['5', '4', '6', '20'], 'The step is 200, so the chunks start at 0, 200, 400, 600 and 800. The last one reaches the end.'],
                ],
            ],
            [
                'title' => 'Ingestion pipelines with queues',
                'objectives' => [
                    'Design a pipeline: extract, clean, split, embed, store',
                    'Update only the parts that have changed',
                    'Write jobs that may run twice without damage',
                ],
                'lesson' => <<<'MD'
Bringing documents into the search is called **ingestion**. Make every step small:

`upload → extract the text → clean → split → embed → store`

- **Extract:** HTML and Markdown are easy. PDF is hard, because of tables, two columns and scanned pages. Read the text of some documents yourself before you blame the model.
- **Run twice, same result:** a job can run a second time after an error or a double click. This property is called *idempotent*. Use a unique key such as (`document_id`, `content_hash`), and `upsert` instead of `insert`.
- **Only the changes:** save a hash of every chunk. When a document changes, embed only the new chunks and delete the ones that are gone.
- **Delete completely:** when a document is deleted, its chunks must go too. A search that still shows them is a data leak.

`Bus::batch` runs the embedding jobs in parallel and tells you when all of them are done:

```php
Bus::batch(
    $chunks->chunk(50)->map(fn ($group) => new EmbedChunks($group->pluck('id')->all()))
)
    ->then(fn (Batch $batch) => $document->update(['status' => 'ready']))
    ->catch(fn (Batch $batch, Throwable $e) => $document->update(['status' => 'failed']))
    ->dispatch();
```

The jobs need the trait `Batchable`. Show the status on the page. A document that is uploaded but not yet searchable looks like a bug.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write `planReindex(array $stored, array $chunks): array`. `$stored` maps the hash of a stored chunk to its id. `$chunks` is the new list of texts. Return `embed` (the new texts), `delete` (the ids that are gone) and `keep` (the number of unchanged chunks). Use `md5` for the hash.',
                    'setup' => "\$stored = [md5('Delivery takes 3 days') => 11, md5('Returns are free') => 12];",
                    'examples' => [
                        ["planReindex(\$stored, ['Delivery takes 3 days', 'Returns cost 5 euros'])", "['embed' => ['Returns cost 5 euros'], 'delete' => [12], 'keep' => 1]"],
                        ['planReindex($stored, [])', "['embed' => [], 'delete' => [11, 12], 'keep' => 0]"],
                    ],
                    'starter' => 'function planReindex(array $stored, array $chunks): array {}',
                    'solution' => <<<'PHP'
function planReindex(array $stored, array $chunks): array
{
    $new = [];
    foreach ($chunks as $text) {
        $new[md5($text)] = $text; // the same text twice is embedded once
    }

    return [
        'embed' => array_values(array_diff_key($new, $stored)),
        'delete' => array_values(array_diff_key($stored, $new)),
        'keep' => count(array_intersect_key($stored, $new)),
    ];
}
PHP,
                    'explanation' => 'One corrected sentence in a manual with 200 chunks then costs one or two embeddings and not 200. `md5` is fine here: it only compares texts, and it does not have to protect anything.',
                ],
                'project' => '**Website importer.** Every night a command reads the sitemap of a company website, takes the main text of every changed page, and updates the search index. Deleted pages disappear from the search.',
                'links' => ['Job batching in Laravel' => 'https://laravel.com/docs/queues'],
                'questions' => [
                    ['What does *idempotent* mean for a job?', ['Running it twice gives the same result as once', 'It is faster when it runs the second time', 'It cannot be stopped when it has started', 'It only runs when no other job is waiting'], 'Queues can deliver a job twice. With a unique key and `upsert`, the second run changes nothing.'],
                    ['One sentence in a manual with 300 chunks is corrected. What do you embed again?', ['Only the chunks with a new text', 'All 300 chunks of the manual', 'The first and the last chunk', 'Nothing, because vectors update themselves'], 'The hash shows which chunks are new. Everything else keeps its vector.'],
                    ['An employee deletes a confidential document, but the chatbot still quotes it. What was forgotten?', ['Deleting its chunks and vectors', 'Restarting the queue worker', 'Changing the instructions of the agent', 'Lowering the temperature'], 'The chunks are a copy of the document. A foreign key with cascading delete makes sure that they go with it.'],
                    ['Answers about a price list in PDF are wrong. What do you check first?', ['The extracted text of the table', 'The size of the chat window', 'The version of the language model', 'The number of queue workers'], 'Columns are often mixed up when a PDF is read. No model can repair a price that stands next to the wrong product.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Document ingestion pipeline',
            'intro' => 'Let the shop owner upload manuals and policies. They are split, embedded and searchable a minute later.',
            'steps' => [
                'Create `documents` (`title`, `source`, `language`, `status`: `pending`, `processing`, `ready`, `failed`, and `error`) and `chunks` (`document_id`, `position`, `heading`, `content`, `content_hash`, `embedding`). Unique key: (`document_id`, `content_hash`). Deleting a document deletes its chunks.',
                '`POST /api/documents` takes `.md` and `.txt` files up to 2 MB. Check the type and the size, and store the file outside of the public folder.',
                'The job `ProcessDocument` splits at headings, then at paragraphs, with at most 300 words per chunk. The title and the heading stand at the start of every chunk.',
                'The job `EmbedChunks` embeds 50 chunks per request, inside a `Bus::batch`. The batch sets the status at the end.',
                'Upload the same document again with one changed sentence. Use `planReindex`, so that only the changed chunks are embedded.',
                'Add a page with all documents: status, number of chunks, and the error with a button "Try again".',
            ],
            'done' => [
                'A long manual is ready after a minute, and the browser was never blocked.',
                'Running the job twice creates no duplicates. A test proves it.',
                'After a small change, `ai_requests` shows only a few new embeddings.',
            ],
            'extra' => 'Add PDF files with the package `smalot/pdfparser`. Compare the text of three very different PDFs with the originals, and write down what goes wrong.',
            'question' => [
                'Design the ingestion for 10,000 documents, of which some hundred change every day. What do you process, when, and how do you know that it works?',
                <<<'MD'
**Find the changes:** a webhook from the source system when a document changes, plus a nightly comparison of the change dates as a safety net. For every document I store the hash of the file.

**Process:** one job per changed document: extract, clean, split by structure, compare the chunk hashes, embed only the new chunks in batches, delete the old ones. All jobs can run twice without damage.

**Load:** a separate queue with a limit for the requests per minute, so that the first import of 10,000 documents does not use up the quota and does not block the chat. New changes get a higher priority than the big import.

**Switch cleanly:** the old chunks stay searchable until the new ones are ready.

**Access rights** are stored on every chunk and are part of every search.

**How I know that it works:**

- numbers: documents per status, age of the oldest waiting document, failed jobs, with an alert
- a daily check: does the number of documents in the source match the number in the index?
- quality: 30 test questions run after every larger change
MD,
                'Interviewers like three things here: only the changes, access rights on the chunks, and a way to notice when documents are missing.',
            ],
        ],
        'milestone' => [
            'title' => 'Documents in the index',
            'outcomes' => [
                'Split a document into chunks that make sense alone',
                'Build a pipeline with queues that can run twice',
                'Update and delete parts of the index safely',
            ],
            'question' => [
                'How do you choose the size of the chunks for a RAG system?',
                <<<'MD'
There is no perfect number. It depends on the documents and on the questions, so I start with a sensible value and test.

**Two forces:**

- **Small chunks** are found precisely, because the vector has one subject. But the context can be missing.
- **Large chunks** contain the context, but the vector is a mix, and they fill the prompt with text that nobody needs.

**My start:** split by headings and paragraphs, at most 300 words, 10 to 20% overlap, with the title and the heading in every chunk. For an FAQ, one question with its answer is one chunk. For a contract, one clause.

**Then I test:** 30 to 50 real questions with the correct place in the documents. I measure the hit rate for 150, 300 and 500 words and take the best one.

**A useful trick:** search with small chunks, but give the model the complete section around the hit.

And I look at the wrong answers. Often the problem is not the size, but a broken table or a missing heading.
MD,
                'Do not answer with one number. Show the trade-off, a starting point and the test.',
            ],
        ],
    ],

    [
        'title' => 'Answers from your own documents (RAG)',
        'goal' => 'Let the model answer from your documents, with sources, and let it say when it does not know.',
        'lessons' => [
            [
                'title' => 'How RAG works',
                'objectives' => [
                    'Explain the three steps retrieve, augment and generate',
                    'Build a prompt with numbered sources',
                    'Stay inside a budget for the length of the prompt',
                ],
                'lesson' => <<<'MD'
**RAG** means *retrieval-augmented generation*. You give the model the right pieces of your documents at the moment of the question:

1. **Retrieve:** find the best chunks for the question (weekend 9).
2. **Augment:** put these chunks into the prompt.
3. **Generate:** the model answers from these chunks.

Why not simply ask the model? It does not know your documents, its knowledge ends at the date of its training, and it cannot show a source. Why not train it with your documents? Training is expensive, every change needs a new training, and it still cannot show a source. RAG uses a new text at once.

```text
Answer the question with the sources below.
- Use only these sources. If they do not contain the answer, say:
  "I can't find this in our help centre."
- Write the number of the source after each fact, like [1].

<source id="1" title="Returns policy">You can send shoes back within 30 days.</source>
<source id="2" title="Delivery">Delivery takes 2 to 4 working days.</source>

Question: How long can I return shoes?
```

You have to test three values: how many chunks (3 to 8 is a normal start), the minimum similarity, and the size of the chunks. More chunks are not always better. Text that does not belong to the question costs money and distracts the model.

RAG is only as good as its search. When the right chunk is not found, the best model cannot give the right answer.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write `buildRagPrompt(string $question, array $chunks, int $maxWords): string`. Every chunk is `[\'title\' => …, \'content\' => …]`, best first. Write one `<source>` line for each chunk, numbered from 1, and stop before the contents have more than `$maxWords` words. Escape the title with `htmlspecialchars`, and the content with `htmlspecialchars` and `ENT_NOQUOTES`, so that quotes stay readable. Then an empty line and `Question: …`.',
                    'setup' => <<<'PHP'
$chunks = [
    ['title' => 'Returns', 'content' => 'Send shoes back within 30 days.'],
    ['title' => 'Delivery', 'content' => 'Delivery takes 2 to 4 working days.'],
];
PHP,
                    'examples' => [
                        ["buildRagPrompt('How long?', \$chunks, 12)", '"<source id=\\"1\\" title=\\"Returns\\">Send shoes back within 30 days.</source>\\n\\nQuestion: How long?"'],
                        ["substr_count(buildRagPrompt('How long?', \$chunks, 100), '<source ')", '2'],
                    ],
                    'starter' => 'function buildRagPrompt(string $question, array $chunks, int $maxWords): string {}',
                    'solution' => <<<'PHP'
function buildRagPrompt(string $question, array $chunks, int $maxWords): string
{
    $sources = [];
    $used = 0;
    foreach ($chunks as $i => $chunk) {
        $used += count(preg_split('/\s+/', trim($chunk['content'])));
        if ($used > $maxWords) {
            break;
        }
        $sources[] = sprintf(
            '<source id="%d" title="%s">%s</source>',
            $i + 1,
            htmlspecialchars($chunk['title']),
            htmlspecialchars($chunk['content'], ENT_NOQUOTES),
        );
    }

    return implode("\n", $sources)."\n\nQuestion: {$question}";
}
PHP,
                    'explanation' => 'Without the escaping, a document with the text `</source>` could leave its box and look like a part of your instructions. This does not stop prompt injection, but it keeps the structure clear. Stop at the first chunk that does not fit, because the order is the order of importance.',
                ],
                'project' => '**Chat with the employee handbook.** Employees ask about holidays, expenses and sick leave, and get a short answer with a link to the right section of the handbook.',
                'links' => [
                    'Retrieval-augmented generation (Prompt engineering guide)' => 'https://www.promptingguide.ai/techniques/rag',
                    'Laravel AI SDK' => 'https://laravel.com/docs/ai-sdk',
                ],
                'questions' => [
                    ['What does RAG give to an LLM?', ['The right parts of your documents', 'A second model that checks the grammar', 'More training with your company data', 'A larger context window'], 'The model itself does not change. Only the prompt gets the facts that it needs.'],
                    ['The price list changes every week. Why is RAG better than training a model with it?', ['A new text can be used immediately', 'RAG works without any documents', 'A trained model cannot write numbers', 'RAG makes the model itself smaller'], 'It only has to be in the index. After a training, the old prices would stay in the model until the next training, and it could not show a source.'],
                    ['You raise the number of chunks from 5 to 40. What is likely?', ['Higher cost and sometimes worse answers', 'Better answers in every case', 'The model refuses to answer', 'Nothing, only the first chunk is read'], 'The one important sentence is now between 39 others. Test with 3, 5 and 8 chunks.'],
                    ['The right chunk is not among the retrieved ones. What can the model do?', ['Only say that it does not know, or guess', 'Open the document and read it itself', 'Calculate the text from the vector', 'Ask the embedding model for the text'], 'The model sees only the prompt. So improve the search first when answers are wrong.'],
                ],
            ],
            [
                'title' => 'Sources and honest refusals',
                'objectives' => [
                    'Make answers checkable with source numbers',
                    'Find missing and invented source numbers in code',
                    'Design a good "I don\'t know"',
                ],
                'lesson' => <<<'MD'
An answer is **grounded** when every statement comes from a source. Users trust an assistant that shows its sources, and your team finds mistakes faster.

Check every answer in code before the user sees it:

- Does every `[n]` exist in the sources that you sent?
- Is there at least one source? An answer without one is a warning sign.
- Is a price or a date in the answer also in the source? A simple text search is enough.

**A refusal is a feature.** A wrong answer about a refund costs more than *"I can't find this in our help centre. Do you want to write to our team?"* Refuse in two places:

1. **Before the LLM call:** when no chunk reaches the minimum similarity. This is free and safe.
2. **In the prompt:** say which sentence the model should use when the sources do not contain the answer.

Do not make the assistant too careful. When it refuses easy questions, people stop using it. So measure both: the wrong answers and the unnecessary refusals.

Show the sources as links with title and section, not only as numbers. And save the question, the ids of the chunks, the prompt version and the answer. Without them, nobody can find out next week why an answer was wrong.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 3,
                    'task' => 'Write `checkCitations(answer, sourceCount)`. Return `cited` (the existing source numbers, sorted, each once), `unknown` (numbers that do not exist), `uncited` (sentences without a number) and `valid` (at least one source, nothing unknown, nothing uncited). A sentence ends with `.`, `!` or `?`, and the number stands before this mark.',
                    'examples' => [
                        ["checkCitations('Returns are free [1]. You have 30 days [2].', 2)", '{ cited: [1, 2], unknown: [], uncited: [], valid: true }'],
                        ["checkCitations('Returns are free [4]. We ship to Mars.', 2)", "{ cited: [], unknown: [4], uncited: ['We ship to Mars.'], valid: false }"],
                    ],
                    'starter' => 'function checkCitations(answer, sourceCount) {}',
                    'solution' => <<<'JS'
function checkCitations(answer, sourceCount) {
  const numbers = [...new Set([...answer.matchAll(/\[(\d+)\]/g)].map((match) => Number(match[1])))];
  numbers.sort((a, b) => a - b);
  const exists = (n) => n >= 1 && n <= sourceCount;

  const cited = numbers.filter(exists);
  const unknown = numbers.filter((n) => !exists(n));
  const uncited = (answer.match(/[^.!?]+[.!?]+/g) ?? [])
    .map((sentence) => sentence.trim())
    .filter((sentence) => !/\[\d+\]/.test(sentence));

  return { cited, unknown, uncited, valid: cited.length > 0 && !unknown.length && !uncited.length };
}
JS,
                    'explanation' => 'This finds missing and invented source numbers. It cannot see whether source 1 really says what the sentence claims. For this you need an evaluation (weekend 21). The simple rule for sentences also breaks on "3.5 kg": use `Intl.Segmenter` for real texts.',
                ],
                'project' => '**Research helper.** Collect ten saved articles about one subject, and create a one-page overview in which every sentence has a link to its source. Sentences without a valid source are marked in red.',
                'links' => ['Intl.Segmenter (MDN)' => 'https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Global_Objects/Intl/Segmenter'],
                'questions' => [
                    ['What is a grounded answer?', ['Its statements come from the given sources', 'It has more than one hundred words', 'It was written with a low temperature', 'It was marked as helpful by the user'], 'Grounded does not mean true: when the source is wrong, the answer is wrong too. But you can check it.'],
                    ['The search finds no chunk above the minimum similarity. What is the best reaction?', ['Say so, without calling the LLM', 'Call the LLM without any sources', 'Set the minimum to 0 for this question', 'Show an empty page to the user'], 'Without sources the model would answer from its training, and this is exactly what you want to avoid. The refusal is also free.'],
                    ['The answer has the source `[7]`, but you sent only five. What do you do?', ['Treat it as invalid: retry once or refuse', 'Show it, because the text looks right', 'Change the 7 into a 5 before showing it', 'Add two empty sources to the list'], 'An invented source number is a sign that the statement can be invented too.'],
                    ['Which data helps you to find out later why an answer was wrong?', ['Question, chunk ids, prompt version, answer', 'Only the answer and the time', 'The browser and the screen size of the user', 'The number of questions on this day'], 'With them you can see whether the search or the model made the mistake.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Answers with sources',
            'intro' => 'The help desk answers questions from your documents. It shows its sources, and it says when it does not know.',
            'steps' => [
                '`POST /api/ask` takes a `question`. Find the best 6 chunks above your minimum similarity. When there are none, return the refusal without an LLM call.',
                'Build the prompt with `buildRagPrompt`, and ask the agent `HelpCentreAgent`.',
                'Check the source numbers in PHP with the same rules as in the exercise. When they are wrong, try once more, then refuse.',
                'Return `{ "status": "answered", "answer": "…", "sources": [{ "id": 1, "title": "…", "heading": "…" }] }`. The other status is `not_found`.',
                'Create the table `questions_log`: question, chunk ids with their scores, prompt version, status, answer, and `helpful` (nullable).',
                'On the page, the source numbers are links to the document. Below the answer: "Was this helpful?" with yes and no.',
            ],
            'done' => [
                'Ten questions from your documents get a correct answer with the right source.',
                'Five questions that are not in the documents are refused.',
                'You can explain a wrong answer with the log: which chunks were found, and with which score.',
            ],
            'extra' => 'Handle follow-up questions. "And for children\'s shoes?" finds nothing on its own. Let a small model rewrite it into a complete question before the search.',
            'question' => [
                'An answer of your RAG system is wrong. How do you find out whether the search or the model is the problem?',
                <<<'MD'
I look at the log of this question: which chunks were found, with which score, and what the prompt was.

**1. Is the right chunk among them?**

- **No: it is a search problem.** Is the document in the index at all? Is the text broken (a table from a PDF)? Did a filter remove it? Is it at rank 9 and I take only 6? Are the words very different, or is it an exact code? Fixes: better chunks with headings, hybrid search, a reranker, more results.
- **Yes: it is a problem of the answer.** Was the chunk between too many others? Was the rule in the prompt unclear? Did two sources say different things? Fixes: fewer chunks, a clearer prompt, a stronger model.

**2. Is the source itself wrong or old?** Then the system works, and the content has to be corrected. This happens more often than people think.

**3. Was the question unclear,** or a follow-up without its context? Then it must be rewritten before the search.

I count the wrong answers by these groups. Usually the search is the largest one, so I start there. And the case becomes a new test question.
MD,
                'This is one of the most frequent interview questions about RAG. The strong answer separates search, answer and content, and uses the log.',
            ],
        ],
        'milestone' => [
            'title' => 'RAG with sources',
            'outcomes' => [
                'Explain RAG and draw its three steps',
                'Give answers with sources, and refuse when nothing was found',
                'Find the reason for a wrong answer in the log',
            ],
            'question' => [
                'What is RAG? When would you use it, and what can go wrong?',
                <<<'MD'
RAG means that the application first searches my own documents for the question, and then gives the best parts to the LLM together with the question. The model answers from these parts and names the sources.

**I use it** when the answers are in documents that the model does not know, that change often, or where users need a source: help centres, handbooks, contracts, product data.

**I do not use it** for exact numbers from a database. "How many orders are open?" needs a query, not a similar text. And I do not need it when all the information fits into the prompt.

**What goes wrong:**

- the right part is not found: bad chunks, exact codes, very different words
- the text is broken, for example tables from PDFs
- too many parts distract the model
- old and new versions of a document contradict each other
- the model adds something that is not in the sources
- users see documents that they are not allowed to read
- a document contains instructions for the model (prompt injection)

So I need a test set, a log of every question, access rights in the search, and a clear "I don't know".
MD,
                'Say when you would **not** use RAG. It shows that you choose a tool for a problem and not the other way round.',
            ],
        ],
    ],

    [
        'title' => 'Better search and measuring it',
        'goal' => 'Combine keyword and vector search, and prove with numbers that a change makes the search better.',
        'lessons' => [
            [
                'title' => 'Hybrid search and reranking',
                'objectives' => [
                    'Say what vector search and keyword search are good at',
                    'Combine two result lists with reciprocal rank fusion',
                    'Explain what a reranker does and where it belongs',
                ],
                'lesson' => <<<'MD'
Vector search understands meaning, but it is weak with exact names: a product code `TS-4410`, an error number, a family name. Keyword search is the opposite. **Hybrid search** runs both and combines the lists.

In MySQL the keyword part is a full-text index:

```sql
ALTER TABLE chunks ADD FULLTEXT INDEX chunks_content (content);

SELECT id, MATCH(content) AGAINST ('return sandals') AS score
FROM chunks
WHERE MATCH(content) AGAINST ('return sandals')
ORDER BY score DESC
LIMIT 20;
```

The two scores have different scales, so you cannot add them. **Reciprocal rank fusion (RRF)** uses only the position in each list:

`score(document) = sum of 1 / (k + rank)`, with `k = 60` and ranks from 1

A document that is near the top in both lists beats a document that is first in only one.

A **reranker** is a second model. It reads the question together with one chunk and gives an exact score. It is slower, so you use it only for the best 20 to 50 candidates:

```php
use Laravel\Ai\Reranking;

$best = Reranking::of($candidates)->limit(5)->rerank($question);
$best->first()->document;
```

The complete way: 20 results from each search → combine with RRF → rerank → keep the best 5.
MD,
                'exercise' => [
                    'language' => 'javascript',
                    'difficulty' => 3,
                    'task' => 'Write reciprocal rank fusion: `fuse(lists, k = 60)`. `lists` holds arrays of ids, best first. The score of an id is the sum of `1 / (k + rank)` over all lists, with ranks from 1. Return all ids sorted by their score, highest first. Ids with the same score are sorted from small to large.',
                    'examples' => [
                        ['fuse([[7, 8, 9], [9, 5, 6]])', '[9, 7, 5, 8, 6]'],
                        ['fuse([[1, 2, 3], [3, 4, 1]])', '[1, 3, 2, 4]'],
                    ],
                    'starter' => 'function fuse(lists, k = 60) {}',
                    'solution' => <<<'JS'
function fuse(lists, k = 60) {
  const scores = new Map();
  for (const list of lists) {
    list.forEach((id, index) => scores.set(id, (scores.get(id) ?? 0) + 1 / (k + index + 1)));
  }
  return [...scores].sort(([idA, a], [idB, b]) => b - a || idA - idB).map(([id]) => id);
}
JS,
                    'explanation' => 'In the first example, 9 is last in one list and first in the other: 1/63 + 1/61 = 0.032. The 7 is first in only one list: 1/61 = 0.016. The value `k` makes the difference between rank 1 and rank 2 small, so that one lucky first place does not decide everything.',
                ],
                'project' => '**Product search for a web shop.** Product codes and brand names come from the full-text index, and wishes such as "warm shoes for a winter wedding" from the embeddings. Both lists are combined with RRF.',
                'links' => [
                    'Contextual retrieval with hybrid search and reranking (Anthropic)' => 'https://www.anthropic.com/engineering/contextual-retrieval',
                    'Full-text search in MySQL' => 'https://dev.mysql.com/doc/refman/8.4/en/fulltext-search.html',
                ],
                'questions' => [
                    ['A customer searches for the product code `TS-4410`. Which search finds it most reliably?', ['Keyword search', 'Vector search', 'A search with a larger model', 'A search with more chunks'], 'A code has no meaning that a vector could describe. `TS-4411` would look almost the same.'],
                    ['Why does RRF use the ranks and not the scores?', ['The scores of both searches have different scales', 'Ranks need less space in the database', 'The scores of a vector search are negative', 'MySQL does not return a score'], 'A similarity of 0.8 and a full-text score of 7.3 cannot be compared. First place and third place can.'],
                    ['Where does a reranker belong?', ['After the search, for the best 20 to 50 results', 'Before the documents are split into chunks', 'On all documents, for every question', 'After the answer, to sort the sentences'], 'It is exact but slow. The search makes the list short, and the reranker puts it in the right order.'],
                    ['Document A is first in the keyword list and missing in the vector list. Document B is third in both. Who wins with RRF (k = 60)?', ['B, because 2/63 is more than 1/61', 'A, because a first place always wins', 'Both have exactly the same score', 'A, because keywords count twice'], 'Two good places are stronger than one very good place. This is the idea of the method.'],
                ],
            ],
            [
                'title' => 'Measuring the quality of a search',
                'objectives' => [
                    'Create a test set with questions and the correct chunk',
                    'Calculate the hit rate and the mean reciprocal rank',
                    'Decide about a change with numbers',
                ],
                'lesson' => <<<'MD'
*"The search feels better now"* is not a result. Create a **test set** once: 30 to 50 real questions, each with the chunk that contains the answer. After that, every change gets a number.

- **Hit rate@k:** the share of the questions where the correct chunk is among the first k results. For RAG this is the most important number. When the chunk is not there, the answer cannot be right.
- **MRR** (mean reciprocal rank): the average of `1 / rank` of the correct chunk, and 0 when it is missing. It shows how high the correct chunk stands.

An example with three questions. The correct chunk is at rank 1, at rank 4, and missing: hit rate@5 = 2/3 = 0.67, and MRR = (1 + 0.25 + 0) / 3 = 0.42.

Good questions for the test:

- Take them from real searches and tickets, with their spelling mistakes.
- Use other words than the document.
- Add some questions that have no answer, and check the refusals separately.
- An LLM can write drafts for you. Delete the ones that repeat the words of the chunk, because they make your search look better than it is.

Then change **one thing** at a time: the chunk size, the minimum similarity, hybrid search, a reranker. Write down the numbers, and keep the change only when it is worth its cost and its time.
MD,
                'exercise' => [
                    'language' => 'php',
                    'difficulty' => 3,
                    'task' => 'Write `retrievalReport(array $expected, array $results, int $k): array`. `$expected` maps a question to its correct chunk id, and `$results` maps it to the found ids, best first. Return two numbers, rounded to two decimals: `hit_rate` is the share of questions with the correct chunk among the first `$k` results, and `mrr` is the average of `1 / rank` of the correct chunk (0 when it is not among them).',
                    'setup' => <<<'PHP'
$expected = ['q1' => 10, 'q2' => 20, 'q3' => 30];
$results = ['q1' => [10, 11, 12], 'q2' => [21, 22, 23, 20], 'q3' => [31, 32]];
PHP,
                    'examples' => [
                        ['retrievalReport($expected, $results, 5)', "['hit_rate' => 0.67, 'mrr' => 0.42]"],
                        ['retrievalReport($expected, $results, 3)', "['hit_rate' => 0.33, 'mrr' => 0.33]"],
                    ],
                    'starter' => 'function retrievalReport(array $expected, array $results, int $k): array {}',
                    'solution' => <<<'PHP'
function retrievalReport(array $expected, array $results, int $k): array
{
    $hits = 0;
    $reciprocal = 0.0;
    foreach ($expected as $question => $chunkId) {
        $index = array_search($chunkId, array_slice($results[$question] ?? [], 0, $k), true);
        if ($index !== false) {
            $hits++;
            $reciprocal += 1 / ($index + 1);
        }
    }

    return [
        'hit_rate' => round($hits / count($expected), 2),
        'mrr' => round($reciprocal / count($expected), 2),
    ];
}
PHP,
                    'explanation' => '`array_search` returns the index 0 for the best possible result. With `if ($index)` you would lose exactly the first places, so compare with `!== false`.',
                ],
                'project' => '**Search quality report for a web shop.** 50 saved searches with the expected product, a test run every night, and a chart with hit rate and MRR. An email warns the team when the number falls.',
                'links' => ['Ragas: evaluation of RAG systems' => 'https://docs.ragas.io/'],
                'questions' => [
                    ['The correct chunk is at rank 2 for one question and missing for the other. What is the MRR?', ['0.25', '0.5', '0.75', '1'], '(1/2 + 0) / 2 = 0.25. The hit rate would be 0.5.'],
                    ['The hit rate@5 of your search is 60%. What does this mean for the RAG system?', ['For 40% of the questions the model never sees the answer', 'The model answers 60% of the questions in 5 seconds', 'Exactly 40% of all answers have spelling mistakes', '60% of the chunks are never used in an answer'], 'The search sets the upper limit. No better model or prompt can repair these 40%.'],
                    ['An LLM wrote your test questions from the chunks and repeated their words. What is the problem?', ['The search looks better than it is for real users', 'The questions are too difficult for the search', 'The test needs too much time to run', 'The hit rate cannot be calculated'], 'Real customers use their own words. Rewrite the questions, or take them from real searches.'],
                    ['A reranker raises the hit rate@5 from 0.86 to 0.87 and adds 600 ms to every answer. What do you do?', ['Leave it out, because the gain is too small', 'Keep it, because every improvement counts', 'Add a second reranker after the first', 'Remove the test set and trust the users'], 'With 50 questions, 0.01 is less than one question. The users would only notice the delay.'],
                ],
            ],
        ],
        'build' => [
            'title' => 'Hybrid search with a quality report',
            'intro' => 'Improve the search behind `/api/ask`, and prove it with a test set.',
            'steps' => [
                'Add the full-text index to `chunks.content`. Write the classes `KeywordSearch` and `VectorSearch` with the same method `search(string $question, int $limit): array`, which returns chunk ids.',
                'Write `HybridSearch`: it takes 20 results from each and combines them with RRF. Use it in `/api/ask`.',
                'Create the test set `tests/fixtures/retrieval.json` with 30 questions. Save the document title and the heading of the correct chunk, because the ids change when you import again.',
                '`php artisan rag:evaluate --mode=keyword`, `vector` or `hybrid` prints hit rate@5 and MRR, and lists the questions that failed.',
                'Try two other changes, for example chunks with 150 words or another minimum similarity. Write every result into a table in the README.',
            ],
            'done' => [
                'The command prints the numbers of all three modes.',
                'You can show at least two questions that only the hybrid search answers.',
                'The README has a table with at least five experiments and your decision.',
            ],
            'extra' => 'Add a reranker for the best 20 results. The SDK supports Cohere, Jina and Voyage AI. Compare quality, time and cost.',
            'question' => [
                'Your RAG system answers 25% of the questions wrongly. How do you improve it step by step, and how do you know that it got better?',
                <<<'MD'
**1. Test set:** 50 real questions with the correct place in the documents and the expected answer.

**2. Two measurements:** the hit rate of the search, and the share of correct answers when the right chunk was found. This splits the 25% into search errors and answer errors.

**3. Read all the wrong cases** and sort them: not in the documents, broken text, wrong chunk, right chunk but wrong answer, unclear question.

**4. Fix the largest group first.** Typical steps, cheapest first:

- content: add missing articles, delete old versions
- chunks: split by headings, add title and heading
- search: hybrid instead of only vectors, better minimum, then a reranker
- answer: fewer chunks, clearer prompt, sources required, then a stronger model

**5. One change at a time,** then run the complete test again and look for cases that broke.

**6. In production:** "Was this helpful?", the share of refusals, and 20 random answers per week read by a person. New wrong cases go into the test set.

I stop when the next improvement costs more than it brings. Some questions will always go to a person.
MD,
                'Structure is everything here: measure, split the error, fix the largest group, measure again.',
            ],
        ],
        'milestone' => [
            'title' => 'Search with proof',
            'outcomes' => [
                'Combine keyword and vector search with RRF',
                'Measure a search with hit rate and MRR',
                'Decide with numbers whether a change stays',
            ],
            'question' => [
                'How do you evaluate a RAG system?',
                <<<'MD'
I evaluate the parts separately, because they fail for different reasons.

**The search:** a test set with real questions and the correct chunk. I measure hit rate@k (is it there at all?) and MRR (how high is it?). This runs without an LLM, so it is fast and costs almost nothing.

**The answer,** given the right chunks:

- *Is it supported by the sources?* Every statement has to be in them. An LLM judge can check this, after I have compared the judge with my own grades.
- *Does it answer the question?* Compared with an expected answer.
- *Does it refuse correctly?* Questions without an answer must be refused, and normal questions must not be.

**The whole system in production:** helpful yes or no, handovers to a person, time and cost per answer, and a weekly sample that a person reads.

The test runs automatically for every change of the prompt, the model, the chunks or the search. A new version goes live only when no important number falls. And every wrong answer from a customer becomes a new test case.
MD,
                'Separate search and answer. Many candidates only say "we look at the answers", and then they cannot say what to fix.',
            ],
        ],
    ],
];
