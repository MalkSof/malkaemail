<?php

use App\Models\User;

it('creates the first administrator and does not run twice', function () {
    $this->artisan('malka:install')
        ->expectsQuestion('Company name', 'Acme')
        ->expectsQuestion('Your name', 'Ana')
        ->expectsQuestion('Email address', 'Ana@Example.com')
        ->expectsQuestion('Password', 'a-long-password')
        ->assertSuccessful();

    $admin = User::sole();

    expect($admin->is_admin)->toBeTrue()
        ->and($admin->email)->toBe('ana@example.com')
        ->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and($admin->currentTeam->name)->toBe('Acme');

    $this->artisan('malka:install')->assertSuccessful();

    expect(User::count())->toBe(1);
});
