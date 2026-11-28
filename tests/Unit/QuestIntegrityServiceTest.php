<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\QuestIntegrityService;
use PHPUnit\Framework\TestCase;

/**
 * Completion integrity boundaries.
 *
 * The limits come from config/game.php; these tests pin the decision edges so
 * a change to the defaults cannot silently remove the guard or make it fire one
 * completion too early.
 */
final class QuestIntegrityServiceTest extends TestCase
{
    public function testAnAgedQuestUnderEveryLimitIsAllowed(): void
    {
        $limits = QuestIntegrityService::limits();

        $violation = QuestIntegrityService::violation([
            'age_seconds' => $limits['min_age_seconds'],
            'completions_last_hour' => $limits['completions_per_hour'] - 1,
            'completions_last_day' => $limits['completions_per_day'] - 1,
            'xp_last_day' => $limits['xp_per_day'] - 1,
        ]);

        $this->assertNull($violation);
    }

    public function testAQuestYoungerThanTheMinimumAgeIsRefused(): void
    {
        $limits = QuestIntegrityService::limits();

        $violation = QuestIntegrityService::violation([
            'age_seconds' => $limits['min_age_seconds'] - 1,
            'completions_last_hour' => 0,
            'completions_last_day' => 0,
            'xp_last_day' => 0,
        ]);

        $this->assertNotNull($violation);
        $this->assertSame('quest_too_new', $violation['code']);
        $this->assertStringContainsString('needs a little more time', $violation['message']);
    }

    public function testMissingCreationTimeSkipsTheAgeCheck(): void
    {
        $violation = QuestIntegrityService::violation([
            'age_seconds' => null,
            'completions_last_hour' => 0,
            'completions_last_day' => 0,
            'xp_last_day' => 0,
        ]);

        $this->assertNull($violation);
    }

    public function testTheHourlyCompletionLimitIsInclusive(): void
    {
        $limits = QuestIntegrityService::limits();

        $violation = QuestIntegrityService::violation([
            'age_seconds' => $limits['min_age_seconds'],
            'completions_last_hour' => $limits['completions_per_hour'],
            'completions_last_day' => 0,
            'xp_last_day' => 0,
        ]);

        $this->assertNotNull($violation);
        $this->assertSame('hourly_completion_limit', $violation['code']);
    }

    public function testTheDailyCompletionLimitIsInclusive(): void
    {
        $limits = QuestIntegrityService::limits();

        $violation = QuestIntegrityService::violation([
            'age_seconds' => $limits['min_age_seconds'],
            'completions_last_hour' => 0,
            'completions_last_day' => $limits['completions_per_day'],
            'xp_last_day' => 0,
        ]);

        $this->assertNotNull($violation);
        $this->assertSame('daily_completion_limit', $violation['code']);
    }

    public function testTheDailyXpLimitIsInclusive(): void
    {
        $limits = QuestIntegrityService::limits();

        $violation = QuestIntegrityService::violation([
            'age_seconds' => $limits['min_age_seconds'],
            'completions_last_hour' => 0,
            'completions_last_day' => 0,
            'xp_last_day' => $limits['xp_per_day'],
        ]);

        $this->assertNotNull($violation);
        $this->assertSame('daily_xp_limit', $violation['code']);
    }

    public function testTheBroadestLimitWinsWhenSeveralApply(): void
    {
        $limits = QuestIntegrityService::limits();

        $violation = QuestIntegrityService::violation([
            'age_seconds' => 0,
            'completions_last_hour' => $limits['completions_per_hour'],
            'completions_last_day' => $limits['completions_per_day'],
            'xp_last_day' => $limits['xp_per_day'],
        ]);

        $this->assertNotNull($violation);
        $this->assertSame('hourly_completion_limit', $violation['code']);
    }
}
