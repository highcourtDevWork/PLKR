<?php

$incident = <<<'MD'
> **Incident report: slow checkout, 12 May**
>
> Between 14:05 and 14:50, about 20% of customers could not finish their purchase. The cause was a report that a new colleague started by hand. It locked the orders table while it ran. We stopped the report at 14:42, and checkout recovered eight minutes later.
>
> No orders were lost, although some customers were charged only after a delay. From now on, reports will run on a replica. We also considered banning manual reports, but the finance team depends on them.
MD;

$review = <<<'MD'
> **Maya:** Nice work! One thought: could we move this query out of the loop? With 500 orders, it runs 500 times.
>
> **Tom:** Good catch. I assumed we would never have more than 20 orders per page, but the export has no limit. Fixed.
>
> **Maya:** Thanks. Nit: `getData` is a bit vague. Not a blocker, though. Approving.
MD;

$docs = <<<'MD'
> **Retries**
>
> If your endpoint does not return a 2xx status within 10 seconds, we send the event again, up to five times over 24 hours. You may therefore receive the same event more than once. Use the `event_id` to detect duplicates. Unless you enable ordered delivery, events may arrive in any order.
MD;

$job = <<<'MD'
> **Backend engineer**
>
> You have at least three years of experience with PHP or a similar language, and you are comfortable with SQL. Knowledge of Kubernetes is a plus. You will share on-call duty with five colleagues, about one week in six. The position is hybrid: we expect you in the office on Tuesdays, and the other days are up to you.
MD;

// module => [[topic, summary, level, minutes, questions: [stem, options (first is correct), explanation]], ...]
return [
    'title' => 'English for software developers',
    'description' => 'Grammar, phrases and reading practice from daily work in software teams and interviews.',
    'modules' => [
        'Grammar at work' => [
            ['Present simple and present continuous', "Use the **present simple** for facts and routines: *The job runs every night.*\n\nUse the **present continuous** for what is happening now or for a limited time: *I am working on the login page this week.*\n\nSome verbs are rarely continuous: know, want, need, understand, believe.", 'beginner', 15, [
                ['Choose the best sentence for a stand-up meeting.', ['I am working on the payment bug today.', 'I work on the payment bug today.', 'I working on the payment bug today.', 'I am work on the payment bug today.'], 'Something in progress around now takes the present continuous: *am/is/are* + verb with *-ing*.'],
                ['Which sentence is correct?', ['I don\'t understand this error.', 'I am not understanding this error.', 'I not understand this error.', 'I doesn\'t understand this error.'], '*Understand* describes a state, so it is normally used in the simple form. The same goes for know, want, need and believe.'],
            ]],
            ['Past simple and present perfect', "Use the **past simple** for a finished time: *I joined in 2022. We fixed it yesterday.*\n\nUse the **present perfect** when the time is not given, or when it continues until now: *I have fixed the bug. I have worked here for three years.*\n\nWords such as yesterday, last week and in 2022 need the past simple.", 'intermediate', 20, [
                ['Complete the interview answer: "I ___ with Laravel for four years, and I still use it every day."', ['have worked', 'worked', 'am working', 'work'], 'It started in the past and continues now, so use the present perfect. "I worked for four years" suggests that you stopped.'],
                ['Which sentence is correct?', ['We deployed the fix yesterday.', 'We have deployed the fix yesterday.', 'We had deploy the fix yesterday.', 'We did deployed the fix yesterday.'], '*Yesterday* is a finished time, so use the past simple. Without a time, "We have deployed the fix" is right.'],
            ]],
            ['Future forms and deadlines', "- **will** for a decision made now or a promise: *I will send it today.*\n- **going to** for a plan: *We are going to replace the cache.*\n- **present continuous** for an arrangement: *I am meeting the client at three.*\n\n**By** Friday means at any time up to Friday. **Until** Friday means the whole time up to Friday.", 'intermediate', 15, [
                ['Your manager needs the report on Friday at the latest. What do you say?', ['I will finish it by Friday.', 'I will finish it until Friday.', 'I will finish it since Friday.', 'I finish it to Friday.'], '*By* gives the latest moment for one action. *Until* describes something that continues: "I will be on leave until Friday."'],
                ['Which sentence is correct?', ['I will call you when the build finishes.', 'I will call you when the build will finish.', 'I call you when the build will finish.', 'I will call you when the build will finished.'], 'After when, if, before, after and as soon as, use the present simple for the future.'],
            ]],
            ['Articles: a, an, the', "- **a / an**: one of many, or mentioned for the first time: *I found a bug.*\n- **the**: both of us know which one: *The bug you reported is fixed.*\n- **no article**: things in general: *Users hate slow pages.*\n\nChoose *a* or *an* by sound: *an API, an hour, a URL, a user*.", 'intermediate', 15, [
                ['Choose the correct sentence.', ['We need an API with a unique URL.', 'We need a API with an unique URL.', 'We need an API with an unique URL.', 'We need a API with a unique URL.'], 'The sound decides. *API* starts with the vowel sound "ay", so *an API*. *Unique* and *URL* start with a "you" sound, so *a unique URL*.'],
                ['Complete: "I opened ___ ticket yesterday. ___ ticket is still unassigned."', ['a / The', 'the / A', 'a / A', 'the / no article'], 'The first mention takes *a*. The second time, we both know which ticket, so it takes *the*.'],
            ]],
            ['Prepositions in the workplace', "- **on** a team (US) or **in** a team (UK), **on** a project, **on** a call\n- **at** 3 pm, **on** Monday, **in** March\n- depend **on**, consist **of**, responsible **for**, familiar **with**, interested **in**\n- **discuss** a topic, with no preposition", 'intermediate', 15, [
                ['Which sentence is correct?', ['Let\'s discuss the design.', 'Let\'s discuss about the design.', 'Let\'s discuss on the design.', 'Let\'s discuss for the design.'], '*Discuss* takes a direct object. *Talk about the design* and *a discussion about the design* do use a preposition.'],
                ['Complete: "I was responsible ___ the database, and the service depended ___ it."', ['for / on', 'of / from', 'for / of', 'to / on'], 'These pairs must be learned together: responsible **for**, depend **on**.'],
            ]],
            ['Countable and uncountable nouns', "These have **no plural** and take no *a*: information, feedback, advice, software, hardware, equipment, knowledge, progress, research.\n\nSay *a piece of feedback* or *some feedback*. Use *much* with uncountable nouns and *many* with countable ones.", 'intermediate', 10, [
                ['Which sentence is correct?', ['Thank you for your feedback.', 'Thank you for your feedbacks.', 'Thank you for a feedback.', 'Thank you for these feedbacks.'], '*Feedback* is uncountable. For one item, say "a piece of feedback" or "one comment".'],
                ['Complete: "We don\'t have ___ information, and there are ___ open questions."', ['much / many', 'many / much', 'much / much', 'many / many'], '*Information* cannot be counted, so *much*. *Questions* can, so *many*.'],
            ]],
            ['Conditionals', "- **Real:** *If the tests pass, we will deploy.*\n- **Unreal now:** *If we had more time, we would refactor it.*\n- **Unreal past:** *If we had checked the logs, we would have found it earlier.*\n\nDo not put *will* or *would* in the *if* part.", 'intermediate', 20, [
                ['After an outage, which sentence says what you wish had happened?', ['If we had monitored the disk, we would have avoided the outage.', 'If we monitored the disk, we will avoid the outage.', 'If we would have monitored the disk, we had avoided the outage.', 'If we monitor the disk, we avoided the outage.'], 'An imagined past needs *if* + *had* + past participle, then *would have* + past participle.'],
                ['Complete: "If I ___ you, I ___ add an index first."', ['were / would', 'am / will', 'would be / would', 'was / will'], '"If I were you, I would …" is a common and polite way to give advice.'],
            ]],
            ['Polite requests and modal verbs', "From direct to polite:\n\n1. *Send me the file.*\n2. *Can you send me the file?*\n3. *Could you send me the file, please?*\n4. *Would you mind sending me the file?*\n\n**Must** sounds strong. For advice, use *should* or *might want to*.", 'intermediate', 15, [
                ['Which request to a client is the most polite?', ['Could you please confirm the date?', 'Confirm the date.', 'You must confirm the date.', 'I want that you confirm the date.'], '*Could you please …?* is polite and safe in nearly every situation. "I want that you …" is also a grammar mistake: say "I want you to …".'],
                ['Complete: "Would you mind ___ the meeting to Tuesday?"', ['moving', 'to move', 'move', 'moved'], '*Mind* is followed by the *-ing* form. To agree, answer "Not at all", because the question means "Is it a problem for you?".'],
            ]],
            ['Passive voice', "Form: *be* + past participle: *The server **was restarted**.*\n\nUse it when the action matters more than the person, or when you do not want to blame anyone. In most other cases, the active voice is shorter and clearer.", 'intermediate', 15, [
                ['Which sentence fits an incident report that should not blame a person?', ['The table was deleted by mistake during maintenance.', 'Ravi deleted the table by mistake.', 'The table deleted by mistake.', 'The table was delete by mistake.'], 'The passive (*was deleted*) keeps the focus on the event. The third option has no *was*, and the fourth uses the wrong verb form.'],
                ['What is the passive form of "We will release the update on Monday"?', ['The update will be released on Monday.', 'The update will released on Monday.', 'The update will be release on Monday.', 'The update is release on Monday.'], 'For the future: *will be* + past participle.'],
            ]],
            ['Word order in questions', "**Direct:** question word + helping verb + subject: *Why **does the job fail**?*\n\n**Indirect** (more polite), with normal word order: *Could you tell me why **the job fails**?*\n\nWithout a question word, use *if* or *whether*: *Do you know if the server is down?*", 'intermediate', 15, [
                ['Which question is correct?', ['Could you tell me when the release is?', 'Could you tell me when is the release?', 'Could you tell me when does the release is?', 'Could you tell me the release is when?'], 'After an introduction such as "Could you tell me", use normal word order: subject, then verb.'],
                ['Which question is correct?', ['Why did the build fail?', 'Why the build failed?', 'Why did the build failed?', 'Why failed the build?'], 'Use *did* + subject + the basic verb. The *did* already shows the past, so *fail* does not change.'],
            ]],
        ],
        'Clear communication' => [
            ['Phrases that confuse international teams', "Some phrases are common in one region but unclear elsewhere:\n\n| Instead of | Write |\n|---|---|\n| Please do the needful | Please approve the request |\n| Please revert | Please reply |\n| Prepone the meeting | Move the meeting earlier |\n| I have a doubt | I have a question |\n| Today itself | Today |", 'intermediate', 15, [
                ['You need an answer to your email. Which sentence is clear to every reader?', ['Please reply by Thursday.', 'Please revert by Thursday.', 'Kindly do the needful by Thursday.', 'Please revert back by Thursday.'], 'For many readers, and in software, *revert* means "change back to an earlier state". Name the action you need.'],
                ['In a call with a US team, you did not understand something. What is best to say?', ['I have a question about the second step.', 'I have a doubt in the second step.', 'I am having one doubt.', 'My doubt is not clear.'], 'In most English-speaking countries, *a doubt* means that you do not believe something. When you want to understand, say *question*.'],
            ]],
            ['Status updates', "Put the most important point first:\n\n1. **State:** on track, at risk or late.\n2. **Done** since the last update.\n3. **Next.**\n4. **Help needed:** from whom, and by when.\n\nAvoid empty phrases such as *working on it* or *almost done*. Give a date or a number.", 'intermediate', 15, [
                ['Which status update is the most useful?', ['The import is at risk: I need database access by Tuesday to finish by Thursday.', 'I am working on the import. Almost done.', 'The import is going well, but there are some issues.', 'Many things were done on the import this week.'], 'It gives the state, what is needed, and both dates. The others leave the reader with questions.'],
                ['Your task is late. When should you tell your manager?', ['As soon as you see the risk, with a new estimate', 'On the day of the deadline', 'Only if they ask', 'After you have finished it'], 'Early bad news leaves time to change the plan. Say what changed, the new date, and the options.'],
            ]],
            ['Code review comments', "Comment on the **code**, not the person. Give a reason, and say how important it is.\n\n- *Could we …?* and *What do you think about …?* invite a discussion.\n- *Nit:* marks a small point that does not block.\n- Praise good work too.", 'intermediate', 15, [
                ['Which review comment is the best?', ['Could we add an index here? This query scans the whole table.', 'You always forget the index.', 'This is wrong.', 'Why would anyone write it like this?'], 'It suggests an action, gives the reason, and talks about the code instead of the author.'],
                ['A reviewer writes "Nit: extra space". What does it mean?', ['A small detail that does not block the approval', 'A serious error that you must fix', 'A new feature request', 'A question that needs a meeting'], '*Nit* comes from *nitpick*: to complain about tiny details. Fixing it is nice but optional.'],
            ]],
        ],
        'Reading for developers' => [
            ['Reading an incident report', 'Find four things quickly: what users noticed, the cause, the fix, and how it will be prevented. Words such as *although*, *but* and *however* often introduce the important detail.', 'intermediate', 15, [
                ["Read the report, then answer.\n\n{$incident}\n\nHow long did customers have problems?", ['45 minutes', '37 minutes', '8 minutes', '20 minutes'], 'The problems lasted from 14:05 to 14:50. The report was stopped at 14:42, after 37 minutes, but checkout needed eight more to recover.'],
                ["Read the report, then answer.\n\n{$incident}\n\nWhat will change?", ['Reports will run on a different copy of the database', 'Nobody may run reports by hand', 'The finance team will stop using reports', 'Customers will be charged later'], '"Reports will run on a replica." Banning manual reports was only *considered*, and the word *but* shows that it was rejected.'],
            ]],
            ['Reading a code review thread', 'Look for the tone and for what is really required. *Nit*, *not a blocker* and *one thought* mark suggestions. *Good catch* means "you found a real problem, thank you".', 'intermediate', 10, [
                ["Read the thread, then answer.\n\n{$review}\n\nWhy did Tom change the code?", ['The export can contain far more orders than he expected', 'Maya refused to approve it', 'The page shows more than 20 orders', 'The function name was wrong'], 'Tom writes that he assumed at most 20 orders, "but the export has no limit".'],
                ["Read the thread, then answer.\n\n{$review}\n\nMust Tom rename `getData` before merging?", ['No, it is an optional suggestion', 'Yes, Maya blocks the merge until then', 'Yes, because it causes an error', 'No, because Maya likes the name'], '*Nit* and *not a blocker* mean it is optional, and Maya approves in the same comment.'],
            ]],
            ['Reading API documentation', 'Small words carry the rules: *must* (required), *should* (recommended), *may* (possible), *unless* (except if), *up to* (at most), *therefore* (for this reason).', 'advanced', 15, [
                ["Read the text, then answer.\n\n{$docs}\n\nYour endpoint takes 15 seconds and then returns 200. What happens?", ['The event is sent again', 'The event counts as delivered', 'The event is lost', 'Ordered delivery is turned on'], 'The answer must arrive *within* 10 seconds. A late 200 counts as a failure, so you should reply first and do the work later.'],
                ["Read the text, then answer.\n\n{$docs}\n\nWhat does the last sentence mean?", ['Order is guaranteed only if you turn on ordered delivery', 'Order is always guaranteed', 'Order is never guaranteed', 'Ordered delivery sends events at random'], '*Unless* means *except if*. Without ordered delivery, do not rely on the order.'],
            ]],
            ['Reading a job description', 'Separate what is required (*you have*, *at least*, *must*) from what is optional (*a plus*, *nice to have*, *ideally*). Do not skip a job because you miss an optional point.', 'intermediate', 10, [
                ["Read the advertisement, then answer.\n\n{$job}\n\nYou have four years of Python, good SQL and no Kubernetes. Do you meet the requirements?", ['Yes, if Python counts as a similar language', 'No, because PHP is required', 'No, because Kubernetes is required', 'No, because you need five years'], '"PHP **or a similar language**" allows others, and "a plus" means that Kubernetes is optional.'],
                ["Read the advertisement, then answer.\n\n{$job}\n\nHow often must you be in the office?", ['Once a week', 'Never', 'Every day', 'One week in six'], '"In the office on Tuesdays, and the other days are up to you." One week in six is the on-call duty.'],
            ]],
        ],
    ],
];
