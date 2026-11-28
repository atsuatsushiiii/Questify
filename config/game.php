<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

/**
 * Game economy rules. Levels, XP and streak thresholds live here so the
 * frontend and backend can never disagree about the numbers.
 */
return [
    'xp_per_difficulty' => [
        'easy' => 10,
        'medium' => 25,
        'hard' => 50,
        'epic' => 100,
    ],

    // Total XP required to reach level L = base * (L - 1)^2
    'level_curve_base' => 100,
    'max_level' => 100,

    'ranks' => [
        1 => 'Novice',
        5 => 'Adventurer',
        10 => 'Champion',
        20 => 'Legend',
        35 => 'Mythic',
    ],

    'streak_milestones' => [3, 7, 14, 30, 60, 100],

    /*
     * Completion integrity. Questify trusts people to report their own work,
     * so these limits target automated XP farming rather than lying: a quest
     * must settle briefly before it can pay out, and the rolling windows cap
     * how much a single account can claim. Zero disables a limit.
     */
    'integrity' => [
        'min_age_seconds' => max(0, (int) env('GAME_MIN_QUEST_AGE_SECONDS', 120)),
        'completions_per_hour' => max(0, (int) env('GAME_COMPLETIONS_PER_HOUR', 20)),
        'completions_per_day' => max(0, (int) env('GAME_COMPLETIONS_PER_DAY', 60)),
        'xp_per_day' => max(0, (int) env('GAME_XP_PER_DAY', 1000)),
    ],

    'avatar' => [
        'max_bytes' => 2 * 1024 * 1024,
        'min_dimension' => 64,
        'max_dimension' => 4096,
    ],

    'leaderboard' => [
        'per_page' => 20,
        'podium_size' => 3,
    ],

    'notifications' => [
        'recent_limit' => 5,
        'per_page' => 20,
    ],

    'difficulties' => ['easy', 'medium', 'hard', 'epic'],
    'recurrences' => ['once', 'daily', 'weekly'],
];
