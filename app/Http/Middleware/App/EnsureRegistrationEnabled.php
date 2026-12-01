<?php

declare(strict_types=1);

namespace App\Http\Middleware\App;

use App\Models\Invite;
use App\SocialHq\Companies\CompanyRequests;
use App\SocialHq\Signup\SignupRules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class EnsureRegistrationEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! config('trypost.self_hosted') || SignupRules::isOpen() || CompanyRequests::enabled()) {
            return $next($request);
        }

        // `query` covers the GET form; `input` covers the invite field posted
        // with the registration form (a hidden input, not a query param).
        // Social HQ: the invite link's secret, never the invite's id (roles audit R-1).
        $token = $request->query('invite') ?? $request->input('invite') ?? $request->session()->get('pending_invite_token');

        if (is_string($token) && Invite::findOpenByToken($token) !== null) {
            $request->session()->put('pending_invite_token', $token);

            return $next($request);
        }

        throw new NotFoundHttpException;
    }
}
