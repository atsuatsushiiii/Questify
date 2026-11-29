<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\XpAdjustmentService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reversal reason boundaries.
 *
 * The database-backed reversal flow is covered by the admin HTTP suite; this
 * pins the input rule so a future edit cannot silently accept an empty or
 * oversized explanation.
 */
final class XpAdjustmentServiceTest extends TestCase
{
    #[DataProvider('reasons')]
    public function testReasonErrorMatchesTheLengthRule(string $reason, bool $valid): void
    {
        $error = XpAdjustmentService::reasonError($reason);

        if ($valid) {
            $this->assertNull($error);

            return;
        }

        $this->assertNotNull($error);
    }

    /** @return array<string, array{string, bool}> */
    public static function reasons(): array
    {
        return [
            'empty' => ['', false],
            'whitespace only' => ['   ', false],
            'one character' => ['a', false],
            'two characters' => ['ab', false],
            'minimum after trimming' => ['  abc  ', true],
            'ordinary sentence' => ['Confirmed automated completion.', true],
            'maximum length' => [str_repeat('a', XpAdjustmentService::MAX_REASON_LENGTH), true],
            'too long' => [str_repeat('a', XpAdjustmentService::MAX_REASON_LENGTH + 1), false],
        ];
    }
}
