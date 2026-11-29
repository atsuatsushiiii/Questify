<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\XpReconciliation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The ledger is the source of truth for XP, so the reconciliation comparison
 * must detect both total and level drift without hiding negative or string
 * values that can arrive from PDO.
 */
final class XpReconciliationTest extends TestCase
{
    /**
     * @param array<string, mixed> $user
     * @param array<string, int|bool> $expected
     */
    #[DataProvider('comparisons')]
    public function testCompareReportsCachedAgainstLedger(array $user, int $ledgerXp, array $expected): void
    {
        $this->assertSame($expected, XpReconciliation::compare($user, $ledgerXp));
    }

    /** @return array<string, array{array<string, mixed>, int, array<string, int|bool>}> */
    public static function comparisons(): array
    {
        return [
            'clean level one' => [
                ['xp_total' => 0, 'level' => 1],
                0,
                [
                    'cached_xp' => 0,
                    'cached_level' => 1,
                    'xp' => 0,
                    'level' => 1,
                    'xp_delta' => 0,
                    'level_delta' => 0,
                    'drifted' => false,
                ],
            ],
            'clean level two' => [
                ['xp_total' => 100, 'level' => 2],
                100,
                [
                    'cached_xp' => 100,
                    'cached_level' => 2,
                    'xp' => 100,
                    'level' => 2,
                    'xp_delta' => 0,
                    'level_delta' => 0,
                    'drifted' => false,
                ],
            ],
            'PDO string values are clean' => [
                ['xp_total' => '400', 'level' => '3'],
                400,
                [
                    'cached_xp' => 400,
                    'cached_level' => 3,
                    'xp' => 400,
                    'level' => 3,
                    'xp_delta' => 0,
                    'level_delta' => 0,
                    'drifted' => false,
                ],
            ],
            'negative ledger clamps to zero' => [
                ['xp_total' => 0, 'level' => 1],
                -25,
                [
                    'cached_xp' => 0,
                    'cached_level' => 1,
                    'xp' => 0,
                    'level' => 1,
                    'xp_delta' => 0,
                    'level_delta' => 0,
                    'drifted' => false,
                ],
            ],
            'cached total is ahead of the ledger' => [
                ['xp_total' => 250, 'level' => 3],
                240,
                [
                    'cached_xp' => 250,
                    'cached_level' => 3,
                    'xp' => 240,
                    'level' => 2,
                    'xp_delta' => 10,
                    'level_delta' => 1,
                    'drifted' => true,
                ],
            ],
            'level alone is stale' => [
                ['xp_total' => 100, 'level' => 1],
                100,
                [
                    'cached_xp' => 100,
                    'cached_level' => 1,
                    'xp' => 100,
                    'level' => 2,
                    'xp_delta' => 0,
                    'level_delta' => -1,
                    'drifted' => true,
                ],
            ],
            'missing keys fall back to zero and drift' => [
                [],
                0,
                [
                    'cached_xp' => 0,
                    'cached_level' => 0,
                    'xp' => 0,
                    'level' => 1,
                    'xp_delta' => 0,
                    'level_delta' => -1,
                    'drifted' => true,
                ],
            ],
            'zero cached level drifts' => [
                ['xp_total' => 100, 'level' => 0],
                100,
                [
                    'cached_xp' => 100,
                    'cached_level' => 0,
                    'xp' => 100,
                    'level' => 2,
                    'xp_delta' => 0,
                    'level_delta' => -2,
                    'drifted' => true,
                ],
            ],
        ];
    }
}
