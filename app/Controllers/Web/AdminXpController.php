<?php

// Code © 2026 Kevin Cyril Maraño, MIT license.

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Auth;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\XpAdjustmentService;

/**
 * Administrator XP corrections.
 *
 * A reversal always returns the administrator to the page they acted from:
 * either a quest ledger or an account ledger.
 */
final class AdminXpController
{
    public function reverse(Request $request, string $id): Response
    {
        $awardId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($awardId === false) {
            throw HttpException::notFound('That XP award could not be found.');
        }

        $actor = Auth::user();

        if ($actor === null) {
            throw HttpException::unauthorized();
        }

        $reason = $request->input('reason', '');
        $reason = is_string($reason) ? trim($reason) : '';
        $result = (new XpAdjustmentService())->reverse($actor, (int) $awardId, $reason, $request->ip());

        if ($result['ok']) {
            Flash::success($result['message']);
        } else {
            if (($result['status'] ?? 0) === 404) {
                throw HttpException::notFound($result['message']);
            }

            Flash::error($result['message']);
        }

        return redirect($this->returnPath($request));
    }

    private function returnPath(Request $request): string
    {
        $value = $request->input('return_to', '');

        if (is_string($value) && preg_match('#^/admin/(?:quests|users)/[1-9][0-9]*$#', $value) === 1) {
            return $value;
        }

        return '/admin';
    }
}
