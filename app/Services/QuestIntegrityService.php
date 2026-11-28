<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Completion integrity checks.
 *
 * Questify is an honour-system tracker: it cannot prove that someone actually
 * did the work. What it can do is make automated XP farming impractical. A
 * quest has to settle briefly before it pays out, and rolling one-hour and
 * 24-hour windows cap how many completions and how much XP one account can
 * claim. The decision logic is kept pure so the boundaries are unit-testable.
 */
final class QuestIntegrityService
{
    /**
     * @return array{min_age_seconds: int, completions_per_hour: int, completions_per_day: int, xp_per_day: int}
     */
    public static function limits(): array
    {
        $configured = (array) config('game.integrity', []);

        return [
            'min_age_seconds' => max(0, (int) ($configured['min_age_seconds'] ?? 0)),
            'completions_per_hour' => max(0, (int) ($configured['completions_per_hour'] ?? 0)),
            'completions_per_day' => max(0, (int) ($configured['completions_per_day'] ?? 0)),
            'xp_per_day' => max(0, (int) ($configured['xp_per_day'] ?? 0)),
        ];
    }

    /**
     * Decide whether a completion should be refused.
     *
     * Limits are checked from the broadest window down so a burst reads as a
     * rate limit rather than a cooling-off message. A limit of zero is off.
     *
     * @param array{age_seconds: int|null, completions_last_hour: int, completions_last_day: int, xp_last_day: int} $usage
     * @return array{code: string, message: string}|null
     */
    public static function violation(array $usage): ?array
    {
        $limits = self::limits();

        if ($limits['completions_per_hour'] > 0 && $usage['completions_last_hour'] >= $limits['completions_per_hour']) {
            return [
                'code' => 'hourly_completion_limit',
                'message' => sprintf(
                    "You've claimed %d quests in the last hour. Take a short break, then try again.",
                    $limits['completions_per_hour'],
                ),
            ];
        }

        if ($limits['completions_per_day'] > 0 && $usage['completions_last_day'] >= $limits['completions_per_day']) {
            return [
                'code' => 'daily_completion_limit',
                'message' => sprintf(
                    "You've claimed %d quests in the last 24 hours. The limit lifts as older completions age out.",
                    $limits['completions_per_day'],
                ),
            ];
        }

        if ($limits['xp_per_day'] > 0 && $usage['xp_last_day'] >= $limits['xp_per_day']) {
            return [
                'code' => 'daily_xp_limit',
                'message' => sprintf(
                    "You've claimed %d XP in the last 24 hours. XP rewards resume as older completions age out.",
                    $limits['xp_per_day'],
                ),
            ];
        }

        if (
            $limits['min_age_seconds'] > 0
            && $usage['age_seconds'] !== null
            && $usage['age_seconds'] < $limits['min_age_seconds']
        ) {
            return [
                'code' => 'quest_too_new',
                'message' => sprintf(
                    'This quest needs a little more time before you can claim it. Try again in %s.',
                    self::duration($limits['min_age_seconds'] - $usage['age_seconds']),
                ),
            ];
        }

        return null;
    }

    /**
     * Read one account's recent completion activity and evaluate it.
     *
     * @param array<string, mixed> $quest
     * @return array{code: string, message: string}|null
     */
    public function check(PDO $db, array $quest, int $userId): ?array
    {
        $usage = $this->usage($db, $quest, $userId);

        return self::violation($usage);
    }

    /**
     * @param array<string, mixed> $quest
     * @return array{age_seconds: int|null, completions_last_hour: int, completions_last_day: int, xp_last_day: int}
     */
    private function usage(PDO $db, array $quest, int $userId): array
    {
        $createdAt = (string) ($quest['created_at'] ?? '');
        $age = null;

        if ($createdAt !== '') {
            $created = new DateTimeImmutable($createdAt, new DateTimeZone('UTC'));
            $age = max(0, time() - $created->getTimestamp());
        }

        $statement = $db->prepare(
            "SELECT
                SUM(CASE WHEN created_at >= UTC_TIMESTAMP() - INTERVAL 1 HOUR THEN 1 ELSE 0 END) AS last_hour,
                COUNT(*) AS last_day,
                COALESCE(SUM(amount), 0) AS xp_last_day
             FROM xp_transactions
             WHERE user_id = ?
               AND source = 'quest_completion'
               AND created_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY",
        );
        $statement->execute([$userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return [
            'age_seconds' => $age,
            'completions_last_hour' => (int) ($row['last_hour'] ?? 0),
            'completions_last_day' => (int) ($row['last_day'] ?? 0),
            'xp_last_day' => (int) ($row['xp_last_day'] ?? 0),
        ];
    }

    private static function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ' second' . ($seconds === 1 ? '' : 's');
        }

        $minutes = (int) ceil($seconds / 60);

        return $minutes . ' minute' . ($minutes === 1 ? '' : 's');
    }
}
