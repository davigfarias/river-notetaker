<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Data space of the logged-in user, resolved by EnsureUserAccessToken.
     */
    protected function accessTokenId(Request $request): int
    {
        $accessTokenId = $request->attributes->get('access_token_id');

        abort_unless(is_int($accessTokenId), 403);

        return $accessTokenId;
    }
}
