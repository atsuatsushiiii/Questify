<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.
/**
 * Shared administrator XP ledger list.
 *
 * @var list<array<string, mixed>> $transactions
 * @var string $returnTo
 * @var string $emptyMessage
 */
?>
<?php if ($transactions === []): ?>
    <p class="rounded-sm border border-dashed border-line bg-white/[0.01] px-4 py-6 text-center text-[11px] text-muted"><?= e($emptyMessage) ?></p>
<?php else: ?>
    <ul class="space-y-2">
        <?php foreach ($transactions as $transaction): ?>
            <?php
            $transactionId = (int) $transaction['id'];
            $amount = (int) $transaction['amount'];
            $isReversed = isset($transaction['reversal_id']);
            $reason = trim((string) ($transaction['reversal_reason'] ?? ''));
            $reasonId = 'reverse_reason_' . $transactionId;
            ?>
            <li class="rounded-sm border border-line bg-white/[0.015] px-3 py-2.5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold text-slate-300">
                            <?= $amount > 0 ? '+' : '' ?><?= e((string) $amount) ?> XP
                            <span class="font-normal text-muted-dim">· <?= e((string) ($transaction['period_key'] ?? 'once')) ?></span>
                        </p>
                        <?php if (trim((string) ($transaction['quest_title'] ?? '')) !== ''): ?>
                            <p class="mt-0.5 truncate text-[11px] text-muted"><?= e((string) $transaction['quest_title']) ?></p>
                        <?php endif; ?>
                        <p class="mt-0.5 text-[10px] text-muted-dim">
                            Level <?= e((string) ($transaction['level_before'] ?? 1)) ?> → <?= e((string) ($transaction['level_after'] ?? 1)) ?>
                            · <?= e((string) format_datetime((string) ($transaction['created_at'] ?? ''), 'UTC', 'j M Y, H:i')) ?> UTC
                        </p>
                        <?php if ($isReversed): ?>
                            <p class="mt-1.5 text-[10px] leading-relaxed text-ember-300/90">
                                <span class="font-semibold">Reversed</span>
                                <?php if (isset($transaction['reversed_at'])): ?>
                                    <?= e((string) format_datetime((string) $transaction['reversed_at'], 'UTC', 'j M Y, H:i')) ?> UTC
                                <?php endif; ?>
                                <?php if ($reason !== ''): ?>
                                    — <?= e($reason) ?>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                    </div>
                    <span class="shrink-0 rounded-sm border px-2 py-0.5 font-mono text-[9px] font-semibold uppercase tracking-[0.12em] <?= $isReversed
                        ? 'border-ember-400/30 bg-ember-500/[0.06] text-ember-300'
                        : 'border-aqua-400/30 bg-aqua-500/[0.06] text-aqua-300' ?>">
                        <?= $isReversed ? 'Reversed' : 'Awarded' ?>
                    </span>
                </div>

                <?php if (!$isReversed && $amount > 0 && (string) ($transaction['source'] ?? '') !== 'admin_reversal'): ?>
                    <details class="mt-2 border-t border-line pt-2">
                        <summary class="cursor-pointer font-mono text-[10px] font-semibold uppercase tracking-[0.1em] text-muted transition hover:text-ember-300">
                            Reverse this award
                        </summary>
                        <form
                            method="POST"
                            action="<?= e(url('/admin/xp/' . $transactionId . '/reverse')) ?>"
                            class="mt-2 space-y-2"
                            data-confirm="Reverse this XP award? The account will lose <?= e((string) $amount) ?> XP and receive a notification."
                        >
                            <?= csrf_field() ?>
                            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <label for="<?= e($reasonId) ?>" class="field-label">Reason (required)</label>
                            <textarea
                                id="<?= e($reasonId) ?>"
                                name="reason"
                                rows="2"
                                required
                                minlength="3"
                                maxlength="500"
                                class="app-field resize-y"
                                placeholder="Explain why this award is being reversed."
                            ></textarea>
                            <button type="submit" class="btn px-3 py-2 text-xs text-ember-300 hover:bg-ember-500/10 hover:text-ember-200">
                                <i data-lucide="undo-2" class="h-3.5 w-3.5"></i>
                                Reverse award
                            </button>
                        </form>
                    </details>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
