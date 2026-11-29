<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

/**
 * Verify that every account's cached XP and level match the append-only ledger.
 *
 * Usage:
 *   php scripts/reconcile-xp.php [--fix]
 *
 * The ledger (`xp_transactions`) is the source of truth. `users.xp_total` and
 * `users.level` are a cache written in the same transaction as each award or
 * reversal, so a crash, a manual SQL edit, or a database restore can leave them
 * out of step. Run this after a restore or any manual ledger work.
 *
 * Without --fix the script only reports drift and exits non-zero when it finds
 * any. With --fix it rewrites the cached values from the ledger and exits zero
 * on success.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is CLI only.\n");
}

use App\Core\App;
use App\Core\Database;
use App\Models\User;
use App\Support\XpReconciliation;

define('BASE_PATH', dirname(__DIR__));

$arguments = array_slice($argv, 1);
$fix = in_array('--fix', $arguments, true);
$help = in_array('--help', $arguments, true) || in_array('-h', $arguments, true);

if ($help) {
    echo "Usage: php scripts/reconcile-xp.php [--fix]\n\n";
    echo "  --fix  Rewrite users.xp_total and users.level from the ledger.\n";
    echo "  --help Show this help text.\n";
    exit(0);
}

foreach ($arguments as $argument) {
    if ($argument !== '--fix') {
        fwrite(STDERR, "Unknown option: {$argument}\n");
        fwrite(STDERR, "Usage: php scripts/reconcile-xp.php [--fix]\n");
        exit(1);
    }
}

require BASE_PATH . '/vendor/autoload.php';

App::boot(BASE_PATH, false);

$pdo = Database::connection();

$rows = $pdo->query(
    'SELECT u.id, u.username, u.display_name, u.xp_total, u.level,
            COALESCE(l.ledger_xp, 0) AS ledger_xp
     FROM users u
     LEFT JOIN (
         SELECT user_id, SUM(amount) AS ledger_xp
         FROM xp_transactions
         GROUP BY user_id
     ) l ON l.user_id = u.id
     ORDER BY u.id',
)->fetchAll(PDO::FETCH_ASSOC);

$drifted = [];

foreach ($rows as $row) {
    $comparison = XpReconciliation::compare($row, (int) $row['ledger_xp']);

    if ($comparison['drifted']) {
        $drifted[] = ['user' => $row, 'comparison' => $comparison];
    }
}

echo "Questify XP reconciliation\n";
echo "--------------------------\n";
echo 'Accounts scanned: ' . count($rows) . PHP_EOL;

if ($drifted === []) {
    echo "No drift found. Cached XP and levels match the ledger.\n";
    exit(0);
}

echo PHP_EOL;

foreach ($drifted as $entry) {
    $user = $entry['user'];
    $comparison = $entry['comparison'];

    echo sprintf(
        "  DRIFT #%d @%s (%s)\n",
        (int) $user['id'],
        (string) $user['username'],
        (string) $user['display_name'],
    );
    echo sprintf(
        "        cached: %d XP, level %d\n",
        $comparison['cached_xp'],
        $comparison['cached_level'],
    );
    echo sprintf(
        "        ledger: %d XP, level %d\n",
        $comparison['xp'],
        $comparison['level'],
    );
    echo sprintf(
        "        delta:  %+d XP, level %+d\n",
        $comparison['xp_delta'],
        $comparison['level_delta'],
    );
}

echo PHP_EOL . sprintf(
    "Found %d account%s with drift.\n",
    count($drifted),
    count($drifted) === 1 ? '' : 's',
);

if (!$fix) {
    echo "Run with --fix to rewrite the cached XP total and level from the ledger.\n";
    exit(1);
}

echo PHP_EOL . sprintf(
    "Fixing %d account%s...\n",
    count($drifted),
    count($drifted) === 1 ? '' : 's',
);

try {
    $pdo->beginTransaction();

    foreach ($drifted as $entry) {
        $user = $entry['user'];
        $comparison = $entry['comparison'];
        $userId = (int) $user['id'];

        User::updateProgression($pdo, $userId, $comparison['xp'], $comparison['level']);

        echo sprintf(
            "  FIXED #%d @%s -> %d XP, level %d\n",
            $userId,
            (string) $user['username'],
            $comparison['xp'],
            $comparison['level'],
        );
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, 'Reconciliation failed: ' . $exception->getMessage() . "\n");
    exit(1);
}

echo PHP_EOL . sprintf(
    "Corrected %d account%s. Cached values now match the ledger.\n",
    count($drifted),
    count($drifted) === 1 ? '' : 's',
);
exit(0);
