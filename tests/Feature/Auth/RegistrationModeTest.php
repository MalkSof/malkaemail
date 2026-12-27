<?php

use App\Models\TeamInvitation;
use App\Models\User;

function register(string $email, ?string $invitation = null)
{
    return test()->post(route('register.store'), [
        'name' => 'Ana',
        'email' => $email,
        'password' => 'password',
        'password_confirmation' => 'password',
        'invitation' => $invitation,
    ]);
}

it('rejects everyone when registration is closed', function () {
    config(['malka.registration' => 'closed']);
    $invitation = TeamInvitation::factory()->create(['email' => 'ana@example.com']);

    $this->get(route('register', ['invitation' => $invitation->code]))->assertRedirect(route('login'));
    register('ana@example.com', $invitation->code)->assertSessionHasErrors('email');

    expect(User::where('email', 'ana@example.com')->exists())->toBeFalse();
});

it('accepts only the invited email address when registration is by invitation', function () {
    config(['malka.registration' => 'invite']);
    $invitation = TeamInvitation::factory()->create(['email' => 'ana@example.com']);

    $this->get(route('register'))->assertRedirect(route('login'));
    $this->get(route('register', ['invitation' => $invitation->code]))->assertOk();

    register('ana@example.com')->assertSessionHasErrors('email');
    register('other@example.com', $invitation->code)->assertSessionHasErrors('email');
    register('ana@example.com', $invitation->code)->assertSessionHasNoErrors();

    $this->assertAuthenticated();
});

it('rejects expired invitations', function () {
    config(['malka.registration' => 'invite']);
    $invitation = TeamInvitation::factory()->expired()->create(['email' => 'ana@example.com']);

    register('ana@example.com', $invitation->code)->assertSessionHasErrors('email');
});

it('does not reveal whether an email address has an account', function () {
    $user = User::factory()->create();

    $known = $this->post(route('password.email'), ['email' => $user->email]);
    $unknown = $this->post(route('password.email'), ['email' => 'nobody@example.com']);

    $known->assertSessionHasNoErrors();
    $unknown->assertSessionHasNoErrors()->assertSessionHas('status', __('passwords.sent'));
});

it('never makes a new user administrator', function () {
    $this->post(route('register.store'), [
        'name' => 'Ana',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'is_admin' => true,
    ]);

    expect(User::sole()->is_admin)->toBeFalse();
});
