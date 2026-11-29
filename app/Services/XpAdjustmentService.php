<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\XpTransaction;
use App\Support\Progression;
use PDOException;
use Throwable;

/**
 * Administrator XP corrections.
 *
 * Questify keeps an append-only ledger, so a reversal never edits or deletes
 * the original award. It appends a negative entry that points at the award,
 * recomputes the cached total and level, records an audit entry, and tells the
 * affected account why its XP changed.
 */
final class XpAdjustmentService
{
    public const MIN_REASON_LENGTH = 3;

    public const MAX_REASON_LENGTH = 500;

    /**
     * Validate an administrator's reversal reason without touching the
     * database, so the boundary is covered by the DB-free unit suite.
     */
    public static function reasonError(string $reason): ?string
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            return 'Give a reason of at least ' . self::MIN_REASON_LENGTH . ' characters for the reversal.';
        }

        if (mb_strlen($reason) > self::MAX_REASON_LENGTH) {
            return 'The reversal reason must be ' . self::MAX_REASON_LENGTH . ' characters or fewer.';
        }

        return null;
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{ok: bool, status?: int, message: string}
     */
    public function reverse(array $actor, int $awardId, string $reason, string $ipAddress): array
    {
        $reason = trim($reason);
        $reasonError = self::reasonError($reason);

        if ($reasonError !== null) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => $reasonError,
            ];
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $award = XpTransaction::find($awardId);

            if ($award === null) {
                $pdo->rollBack();

                return ['ok' => false, 'status' => 404, 'message' => 'That XP award could not be found.'];
            }

            if ((string) ($award['source'] ?? '') === 'admin_reversal') {
                $pdo->rollBack();

                return ['ok' => false, 'status' => 422, 'message' => 'A reversal entry cannot be reversed.'];
            }

            $amount = (int) ($award['amount'] ?? 0);

            if ($amount <= 0) {
                $pdo->rollBack();

                return ['ok' => false, 'status' => 422, 'message' => 'Only a positive XP award can be reversed.'];
            }

            $userId = (int) ($award['user_id'] ?? 0);
            $user = User::findForUpdate($pdo, $userId);

            if ($user === null) {
                $pdo->rollBack();

                return ['ok' => false, 'status' => 404, 'message' => 'The account that earned this award no longer exists.'];
            }

            if (XpTransaction::reversalFor($awardId) !== null) {
                $pdo->rollBack();

                return ['ok' => false, 'status' => 409, 'message' => 'This XP award has already been reversed.'];
            }

            $xpBefore = XpTransaction::totalForUser($userId);
            $xpAfter = max(0, $xpBefore - $amount);
            $levelBefore = Progression::levelForXp($xpBefore);
            $levelAfter = Progression::levelForXp($xpAfter);

            try {
                $reversalId = XpTransaction::createReversal($pdo, [
                    'user_id' => $userId,
                    'quest_title' => (string) ($award['quest_title'] ?? 'Quest'),
                    'amount' => -$amount,
                    'level_before' => $levelBefore,
                    'level_after' => $levelAfter,
                    'reason' => $reason,
                    'reversed_transaction_id' => $awardId,
                ]);
            } catch (PDOException $exception) {
                if (($exception->errorInfo[1] ?? null) === 1062) {
                    $pdo->rollBack();

                    return ['ok' => false, 'status' => 409, 'message' => 'This XP award has already been reversed.'];
                }

                throw $exception;
            }

            User::updateProgression($pdo, $userId, $xpAfter, $levelAfter);

            AuditLog::record([
                'actor_user_id' => (int) $actor['id'],
                'action' => 'xp.reversed',
                'target_type' => 'user',
                'target_id' => $userId,
                'summary' => sprintf(
                    'Reversed %d XP from %s @%s for quest “%s”',
                    $amount,
                    (string) ($user['display_name'] ?? 'account'),
                    (string) ($user['username'] ?? 'unknown'),
                    (string) ($award['quest_title'] ?? 'Quest'),
                ),
                'metadata' => [
                    'award_transaction_id' => $awardId,
                    'reversal_transaction_id' => $reversalId,
                    'quest_id' => isset($award['quest_id']) ? (int) $award['quest_id'] : null,
                    'quest_title' => (string) ($award['quest_title'] ?? 'Quest'),
                    'amount' => $amount,
                    'reason' => $reason,
                    'xp_before' => $xpBefore,
                    'xp_after' => $xpAfter,
                    'level_before' => $levelBefore,
                    'level_after' => $levelAfter,
                ],
                'ip_address' => $ipAddress,
            ]);

            NotificationService::xpReversed(
                $pdo,
                $userId,
                $awardId,
                $amount,
                (string) ($award['quest_title'] ?? 'Quest'),
                $reason,
                $xpAfter,
            );

            $pdo->commit();

            return [
                'ok' => true,
                'message' => sprintf(
                    'Reversed %d XP from %s. The account was notified and the correction is in the audit log.',
                    $amount,
                    (string) ($user['display_name'] ?? 'the account'),
                ),
            ];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }
}
