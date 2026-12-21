<?php

namespace App\Services;

use Illuminate\Http\Request;

class SolverResultService
{
    /**
     * Validate the shared solver webhook token using a timing-safe comparison.
     */
    public static function tokenIsValid(Request $request): bool
    {
        $expectedToken = config('alocacao.solver.api_token');

        if (! is_string($expectedToken) || $expectedToken === '') {
            return false;
        }

        $providedToken = $request->header('X-Webhook-Token');

        if (! is_string($providedToken) || $providedToken === '') {
            return false;
        }

        return hash_equals($expectedToken, $providedToken);
    }
}
