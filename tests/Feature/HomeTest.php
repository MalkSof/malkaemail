<?php

use App\Models\User;

it('sends guests to the login page and users to their company', function () {
    $this->get('/')->assertRedirect('/login');

    $user = User::factory()->create();

    $this->actingAs($user)->followingRedirects()->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Dashboard'));
});
