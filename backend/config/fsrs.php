<?php

/*
 * FSRS-inspired scheduler (App\Services\Revision\FsrsScheduler). See docs/architecture.md §6.
 */
return [

    /*
     * FSRS-5 default weights w0..w18.
     * Source: https://github.com/open-spaced-repetition/fsrs4anki/wiki/The-Algorithm (FSRS-5 section).
     *   w0-w3   initial stability S0 for Again, Hard, Good, Easy (days)
     *   w4-w5   initial difficulty D0(G) = w4 - e^(w5·(G-1)) + 1
     *   w6-w7   difficulty update (step size, mean reversion to D0(Easy))
     *   w8-w10  stability after a successful recall
     *   w11-w14 stability after a lapse
     *   w15-w16 Hard penalty and Easy bonus
     *   w17-w18 short-term (same-day) stability, used during learning steps
     */
    'weights' => [
        0.40255, 1.18385, 3.173, 15.69105, 7.1949, 0.5345, 1.4604, 0.0046, 1.54575, 0.1192,
        1.01925, 1.9395, 0.11, 0.29605, 2.2698, 0.2315, 2.9898, 0.51655, 0.6621,
    ],

    // Short-term steps in minutes for new and relapsed items before they graduate to day intervals.
    'learning_steps' => [1, 10],

    // Longest interval in days.
    'maximum_interval' => 36500,

    // Day intervals of review items are spread by ±fuzz_range so items learned together don't stay together.
    'enable_fuzz' => true,
    'fuzz_range' => 0.05,
];
