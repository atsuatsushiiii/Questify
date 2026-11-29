<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

return new class {
    public function up(PDO $db): void
    {
        // Reversals are append-only negative ledger entries. `amount` must be
        // signed so a reversal can subtract the original award, and the unique
        // key guarantees that an award can only be reversed once.
        $db->exec(<<<'SQL'
            ALTER TABLE xp_transactions
                MODIFY COLUMN amount SMALLINT NOT NULL,
                ADD COLUMN reason VARCHAR(500) DEFAULT NULL AFTER period_key,
                ADD COLUMN reversed_transaction_id BIGINT UNSIGNED DEFAULT NULL AFTER reason,
                ADD UNIQUE KEY uq_xp_reversal (reversed_transaction_id),
                ADD CONSTRAINT fk_xp_reversal
                    FOREIGN KEY (reversed_transaction_id) REFERENCES xp_transactions (id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            SQL);
    }

    public function down(PDO $db): void
    {
        // Negative amounts only come from reversals, so remove them before
        // restoring the original unsigned column.
        $db->exec("DELETE FROM xp_transactions WHERE source = 'admin_reversal'");
        $db->exec('ALTER TABLE xp_transactions DROP FOREIGN KEY fk_xp_reversal');
        $db->exec('ALTER TABLE xp_transactions DROP INDEX uq_xp_reversal');
        $db->exec('ALTER TABLE xp_transactions DROP COLUMN reversed_transaction_id');
        $db->exec('ALTER TABLE xp_transactions DROP COLUMN reason');
        $db->exec('ALTER TABLE xp_transactions MODIFY COLUMN amount SMALLINT UNSIGNED NOT NULL');
    }
};
