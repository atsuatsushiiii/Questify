<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

namespace App\Support;

/**
 * Compare the cached XP total and level with the append-only ledger.
 *
 * The ledger is the source of truth. `users.xp_total` and `users.level` are a
 * cache written inside the same transaction as each award or reversal, so a
 * crash, manual SQL edit, or restore can leave them out of step. This helper
 * keeps the comparison rule in one place for the CLI and the unit suite.
 */
final class XpReconciliation
{
    /**
     * @return array{xp: int, level: int}
     */
    public static function expected(int $ledgerXp): array
    {
        $xp = max(0, $ledgerXp);

        return [
            'xp' => $xp,
            'level' => Progression::levelForXp($xp),
        ];
    }

    /**
     * @param array<string, mixed> $user
     * @return array{
     *     cached_xp: int,
     *     cached_level: int,
     *     xp: int,
     *     level: int,
     *     xp_delta: int,
     *     level_delta: int,
     *     drifted: bool
     * }
     */
    public static function compare(array $user, int $ledgerXp): array
    {
        $expected = self::expected($ledgerXp);
        $cachedXp = (int) ($user['xp_total'] ?? 0);
        $cachedLevel = (int) ($user['level'] ?? 0);

        return [
            'cached_xp' => $cachedXp,
            'cached_level' => $cachedLevel,
            'xp' => $expected['xp'],
            'level' => $expected['level'],
            'xp_delta' => $cachedXp - $expected['xp'],
            'level_delta' => $cachedLevel - $expected['level'],
            'drifted' => $cachedXp !== $expected['xp'] || $cachedLevel !== $expected['level'],
        ];
    }
}
