<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\Invitation;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Organizations;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController
{
    private function registrationOpen(): bool { return config('leadflow.registration') || ! User::exists(); }

    private function passwordRule(): array { return ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()]; }

    public function state(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return ['user' => null, 'registration_open' => $this->registrationOpen()];
        }
        $memberships = OrganizationMember::where('user_id', $user->id)->get();
        $names = Organization::whereIn('id', $memberships->pluck('organization_id'))->get()->keyBy('id');
        $current = $memberships->firstWhere('organization_id', $user->current_organization_id) ?? $memberships->first();

        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
            'organization' => $current ? $names[$current->organization_id] : null,
            'role' => $current?->role,
            'organizations' => $memberships->map(fn ($m) => ['id' => $m->organization_id, 'name' => $names[$m->organization_id]->name, 'role' => $m->role]),
        ];
    }

    public function register(Request $request)
    {
        $invitation = $this->invitation((string) $request->input('invite'));
        abort_unless($invitation || $this->registrationOpen(), 403, 'Registration is closed. Ask an admin for an invitation.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => $this->passwordRule(),
            'organization' => [$invitation ? 'nullable' : 'required', 'string', 'max:100'],
        ]);
        if ($invitation && strcasecmp($invitation->email, $data['email']) !== 0) {
            throw ValidationException::withMessages(['email' => 'This invitation was sent to a different email address.']);
        }
        $user = DB::transaction(function () use ($data, $invitation) {
            $user = User::create(['name' => $data['name'], 'email' => strtolower($data['email']), 'password' => $data['password']]);
            $invitation ? $this->join($user, $invitation) : Organizations::create($user, $data['organization']);

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['ok' => true], 201);
    }

    private function invitation(string $token): ?Invitation
    {
        return $token === '' ? null : Invitation::withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first();
    }

    private function join(User $user, Invitation $invitation): void
    {
        OrganizationMember::firstOrCreate(['organization_id' => $invitation->organization_id, 'user_id' => $user->id], ['role' => $invitation->role]);
        $user->forceFill(['current_organization_id' => $invitation->organization_id])->save();
        Tenant::run($invitation->organization_id, fn () => $invitation->delete());
    }

    public function invite(string $token)
    {
        $invitation = $this->invitation($token);
        abort_unless($invitation, 404, 'This invitation is invalid or has expired.');

        return ['email' => $invitation->email, 'organization' => Organization::find($invitation->organization_id)->name, 'has_account' => User::where('email', $invitation->email)->exists()];
    }

    public function accept(Request $request)
    {
        $invitation = $this->invitation((string) $request->input('invite'));
        abort_unless($invitation && strcasecmp($invitation->email, $request->user()->email) === 0, 404, 'This invitation is invalid for your account.');
        $this->join($request->user(), $invitation);

        return ['ok' => true];
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::attempt(['email' => strtolower($data['email']), 'password' => $data['password']])) {
            throw ValidationException::withMessages(['email' => 'These details do not match an account.']);
        }
        $request->session()->regenerate();

        return ['ok' => true];
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['ok' => true];
    }

    public function forgot(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink(['email' => strtolower($data['email'])]);

        return ['message' => 'If that account exists, a reset link has been sent.'];
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['token' => ['required'], 'email' => ['required', 'email'], 'password' => $this->passwordRule()]);
        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            ApiToken::where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This reset link is invalid or has expired.']);
        }

        return ['message' => 'Password changed. Sign in with the new password.'];
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'current_password' => ['required', 'string'],
            'password' => ['nullable', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
        ]);
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is wrong.']);
        }
        $user->fill(['name' => $data['name'], 'email' => strtolower($data['email'])]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        }
        $user->save();

        return ['ok' => true];
    }

    public function createOrganization(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        abort_unless(config('leadflow.registration'), 403, 'Creating organizations is turned off on this installation.');
        Organizations::create($request->user(), $data['name']);

        return response()->json(['ok' => true], 201);
    }

    public function switchOrganization(Request $request)
    {
        $id = (int) $request->input('organization_id');
        abort_unless(OrganizationMember::where('organization_id', $id)->where('user_id', Auth::id())->exists(), 404);
        $request->user()->forceFill(['current_organization_id' => $id])->save();

        return ['ok' => true];
    }
}
