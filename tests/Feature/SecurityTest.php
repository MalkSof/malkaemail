<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('sends security headers', function () {
    $response = $this->get(route('login'));

    $response->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY');

    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);

    expect($match)->not->toBeEmpty();
    $response->assertSee('nonce="'.$match[1].'"', false);
});

it('shares only the needed user fields with the browser', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn ($page) => $page
        ->has('auth.user', fn ($shared) => $shared->hasAll('id', 'name', 'email', 'email_verified_at'))
        ->etc());
});

it('limits Horizon to administrators with two-factor authentication', function () {
    $user = User::factory()->withTwoFactor()->create();
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();
    $secureAdmin = User::factory()->withTwoFactor()->create();
    $secureAdmin->forceFill(['is_admin' => true])->save();

    expect(Gate::forUser($user)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser($secureAdmin)->allows('viewHorizon'))->toBeTrue();

    $this->get('/horizon')->assertForbidden();
});
