<?php

namespace Tests;

use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tenant::set(null);
    }

    protected function signUp(string $email = 'asha@example.com', string $organization = 'Acme'): User
    {
        $this->app['auth']->forgetGuards();
        $this->postJson('/auth/register', ['name' => ucfirst(strtok($email, '@')), 'email' => $email, 'password' => 'a-long-test-password1',
            'password_confirmation' => 'a-long-test-password1', 'organization' => $organization])->assertCreated();

        return User::where('email', $email)->firstOrFail();
    }

    /** Adds someone to the signed-in admin's organization through a real invitation, then signs back in as the admin. */
    protected function member(User $admin, string $email, string $role): User
    {
        $link = $this->actingAs($admin)->postJson('/app-api/invitations', compact('email', 'role'))->assertCreated()->json('link');
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->postJson('/auth/register', ['name' => ucfirst(strtok($email, '@')), 'email' => $email, 'password' => 'a-long-test-password1',
            'password_confirmation' => 'a-long-test-password1', 'invite' => basename($link)])->assertCreated();
        $user = User::where('email', $email)->firstOrFail();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin);

        return $user;
    }

    protected function lead(array $data = []): int
    {
        return $this->postJson('/app-api/leads', $data + ['name' => 'Ravi Kumar'])->assertCreated()->json('id');
    }
}
