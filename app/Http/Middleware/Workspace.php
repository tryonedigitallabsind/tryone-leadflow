<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Resolves the organization and role for a request. Session users use their current organization; API tokens are bound to one. */
class Workspace
{
    public function handle(Request $request, Closure $next, string $via = 'session')
    {
        Tenant::set(null);
        if ($via === 'token') {
            $token = ApiToken::where('token_hash', hash('sha256', (string) $request->bearerToken()))->first();
            abort_unless($request->bearerToken() && $token, 401, 'Invalid API token.');
            Auth::setUser(User::findOrFail($token->user_id));
            $token->forceFill(['last_used_at' => now()])->save();
            $organization = $token->organization_id;
        } else {
            abort_unless($request->user(), 401, 'Sign in first.');
            $organization = $request->user()->current_organization_id;
        }

        $member = OrganizationMember::where('organization_id', $organization)->where('user_id', Auth::id())->first();
        if (! $member && $via === 'session') {
            // Removed from the current organization: fall back to another one.
            $member = OrganizationMember::where('user_id', Auth::id())->first();
            if ($member) {
                $request->user()->forceFill(['current_organization_id' => $member->organization_id])->save();
            }
        }
        abort_unless($member, 403, 'You do not belong to an organization.');

        Tenant::set($member->organization_id);
        $request->attributes->set('member', $member);
        try {
            return $next($request);
        } finally {
            Tenant::set(null);
        }
    }
}
