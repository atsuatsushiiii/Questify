<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Append-only XP ledger. The unique key on (quest_id, period_key) is the last
 * line of defence against awarding the same quest twice in one period; rows
 * survive quest deletion (quest_id becomes NULL) so the audit trail is never
 * lost. Administrator reversals are negative entries that reference the
 * original award through `reversed_transaction_id`.
 */
final class XpTransaction
{
    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $statement = Database::connection()->prepare(
            'SELECT * FROM xp_transactions WHERE id = ? LIMIT 1',
        );
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @param array{user_id: int, quest_id: int, quest_title: string, amount: int, level_before: int, level_after: int, period_key?: string} $data
     */
    public static function create(PDO $db, array $data): int
    {
        $statement = $db->prepare(
            'INSERT INTO xp_transactions
                (user_id, quest_id, quest_title, source, period_key, amount, level_before, level_after, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
        );
        $statement->execute([
            $data['user_id'],
            $data['quest_id'],
            $data['quest_title'],
            'quest_completion',
            $data['period_key'] ?? 'once',
            $data['amount'],
            $data['level_before'],
            $data['level_after'],
        ]);

        return (int) $db->lastInsertId();
    }

    /**
     * Append a negative ledger entry that undoes an earlier award.
     *
     * The reversal deliberately has no quest_id: the original award already
     * links back to its quest, and leaving it NULL avoids the
     * (quest_id, period_key) unique key while still allowing the ledger to be
     * reconstructed after a quest is deleted.
     *
     * @param array{user_id: int, quest_title: string, amount: int, level_before: int, level_after: int, reason: string, reversed_transaction_id: int} $data
     */
    public static function createReversal(PDO $db, array $data): int
    {
        $statement = $db->prepare(
            'INSERT INTO xp_transactions
                (user_id, quest_id, quest_title, source, period_key, amount, level_before, level_after, reason, reversed_transaction_id, created_at)
             VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
        );
        $statement->execute([
            $data['user_id'],
            $data['quest_title'],
            'admin_reversal',
            'reversal',
            $data['amount'],
            $data['level_before'],
            $data['level_after'],
            $data['reason'],
            $data['reversed_transaction_id'],
        ]);

        return (int) $db->lastInsertId();
    }

    public static function existsForQuest(int $questId): bool
    {
        $statement = Database::connection()->prepare(
            'SELECT 1 FROM xp_transactions WHERE quest_id = ? LIMIT 1',
        );
        $statement->execute([$questId]);

        return (bool) $statement->fetchColumn();
    }

    /** @return array<string, mixed>|null */
    public static function forQuest(int $questId): ?array
    {
        $statement = Database::connection()->prepare(
            "SELECT t.*, r.id AS reversal_id, r.reason AS reversal_reason, r.created_at AS reversed_at
             FROM xp_transactions t
             LEFT JOIN xp_transactions r ON r.reversed_transaction_id = t.id
             WHERE t.quest_id = ? AND t.source <> 'admin_reversal'
             ORDER BY t.created_at DESC, t.id DESC
             LIMIT 1",
        );
        $statement->execute([$questId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public static function reversalFor(int $awardId): ?array
    {
        $statement = Database::connection()->prepare(
            'SELECT * FROM xp_transactions WHERE reversed_transaction_id = ? LIMIT 1',
        );
        $statement->execute([$awardId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function recentForUser(int $userId, int $limit = 6): array
    {
        $limit = max(1, min(50, $limit));

        $statement = Database::connection()->prepare(
            'SELECT * FROM xp_transactions
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT ' . $limit,
        );
        $statement->execute([$userId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function totalForUser(int $userId): int
    {
        $statement = Database::connection()->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM xp_transactions WHERE user_id = ?',
        );
        $statement->execute([$userId]);

        return (int) $statement->fetchColumn();
    }
}
