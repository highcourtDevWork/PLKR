<?php

// kind => [[title, level, instructions], ...]
return [
    'sentence' => [
        ['Daily stand-up', 'beginner', 'Write three sentences: what you finished yesterday, what you are doing today, and what is blocking you.'],
        ['Past simple or present perfect', 'intermediate', 'Write five sentences about your career. Use the past simple in some ("I joined in 2022") and the present perfect in others ("I have worked with Laravel for three years").'],
        ['Polite requests', 'intermediate', "Rewrite these as polite requests to a colleague:\n\n- Send me the logs.\n- Review my code today.\n- Tell me why the build failed.\n- Change the meeting time."],
        ['If something goes wrong', 'intermediate', 'Write four sentences with "if" about a software release. Include one about the past, such as "If we had tested it, we would have found the bug."'],
        ['Explain cause and effect', 'intermediate', 'Write four sentences about a bug you fixed. Use each once: because, so, therefore, as a result.'],
        ['Active and passive', 'advanced', "Write each idea twice, first active and then passive. Then say which one you would use in an incident report.\n\n- We deployed the fix at 3 pm.\n- A user reported the error.\n- Someone deleted the table."],
    ],
    'paragraph' => [
        ['Explain your project to a non-technical person', 'intermediate', 'In 80 to 120 words, explain what your current or last project does and who uses it. Do not use any technical words.'],
        ['A bug you will never forget', 'intermediate', 'In 100 to 150 words, tell the story of a difficult bug: what happened, how you found the cause, and what you learned.'],
        ['Compare two technologies', 'advanced', 'In 120 to 150 words, compare two tools you know, such as MySQL and MongoDB. Say when you would choose each one, and why.'],
        ['Pull request description', 'intermediate', 'Write a pull request description for a change you made recently: what changed, why, how you tested it, and what the reviewer should check.'],
        ['Incident summary', 'advanced', 'Your website was down for 30 minutes. Write 100 to 150 words for the company: what users saw, the cause, the fix, and how you will prevent it. Do not blame anyone.'],
        ['Remote work or office work', 'intermediate', 'In 100 to 150 words, say which you prefer. Give two reasons with examples, and mention one disadvantage.'],
    ],
    'email' => [
        ['Ask for a deadline extension', 'intermediate', 'Write to your manager. A feature needs three more days because an external API changed. Explain the reason, propose a new date, and say what you will deliver on time.'],
        ['Reply to an unhappy client', 'advanced', 'A client writes: "The export has been broken for two days and nobody answers." Reply: apologise, say what you know, what happens next, and when you will write again.'],
        ['Ask for clear requirements', 'intermediate', 'You received this ticket: "Make the dashboard faster." Write to the product manager with three or four questions you need answered before you start.'],
        ['Follow up after an interview', 'intermediate', 'Write a short thank-you email the day after an interview. Mention one topic you enjoyed discussing, and confirm your interest.'],
        ['Disagree politely', 'advanced', 'A senior colleague wants to rewrite a working service in a new language. Write why you disagree, show respect for the idea, and suggest an alternative.'],
        ['Ask for leave', 'beginner', 'Ask your manager for three days of leave. Give the dates, say who will cover your work, and how you can be reached in an emergency.'],
        ['Give bad news early', 'advanced', 'The release will be a week late. Write to stakeholders: the new date, the reason in one sentence, what you are doing about it, and what you need from them.'],
        ['Reply to a recruiter', 'intermediate', 'A recruiter offers a backend position. Show interest, ask about the role, the team, remote work and the salary range, and suggest two times for a call.'],
    ],
    'speaking' => [
        ['Your typical working day', 'beginner', 'Speak for one minute about a normal working day, from the morning to the evening. Use time words: first, then, after that, finally.'],
        ['Explain an API to a beginner', 'intermediate', 'Speak for one to two minutes. Explain what an API is to a person who has never written code. Use one example from daily life.'],
        ['Present your last project', 'intermediate', 'Speak for two minutes as if you were in a team meeting: the goal, your part, one problem and the result.'],
        ['A technology you like', 'intermediate', 'Speak for one to two minutes about a language or tool you enjoy. Say what it is good for, and what you would change.'],
        ['Convince your team', 'advanced', 'Speak for two minutes. Persuade your team to write automated tests, or to stop doing something. Give two reasons, and answer one objection.'],
        ['Describe a diagram', 'advanced', 'Think of a system you know. Speak for two minutes and describe its parts and how a request moves through it, so that a listener could draw it.'],
    ],
    'interview' => [
        ['Tell me about yourself', 'intermediate', "Answer in about 90 seconds: your present role, one or two past achievements with numbers, and why you want this job.\n\nLeave out family details and do not repeat your whole CV."],
        ['Explain your main project', 'intermediate', 'The interviewer says: "Walk me through a project you are proud of." Cover the problem, your own part ("I", not only "we"), one hard technical decision, and a result you can measure.'],
        ['Why do you want to work here?', 'intermediate', 'Choose a real company. Give two reasons linked to its products, technology or culture, and connect them to your skills.'],
        ['A conflict with a colleague', 'advanced', 'Answer with the STAR method: situation, task, action, result. Stay respectful about the other person, and finish with what you learned.'],
        ['Your biggest failure', 'advanced', 'Describe a real failure, not a hidden strength. Take responsibility, explain what you changed, and say how it helped later.'],
        ['What is your greatest weakness?', 'intermediate', 'Name a real weakness that does not make you unfit for the job. Say what you do about it, and give an example of progress.'],
        ['Why are you leaving your job?', 'intermediate', 'Answer in three to five sentences. Be honest and positive: talk about what you are looking for, not what you dislike.'],
        ['Do you have any questions for us?', 'intermediate', 'Write four good questions for the interviewer: about the work, the team, how success is measured, and growth. Avoid questions the website already answers.'],
        ['What are your salary expectations?', 'advanced', 'Answer politely. Give a range based on the market, or ask for their range first, and show that you are flexible.'],
    ],
];
