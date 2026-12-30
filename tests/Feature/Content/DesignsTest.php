<?php

use App\Email\Starters;
use App\Models\Template;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
});

it('shows the designs ready to use and the templates of the company', function () {
    $template = within($this->team, fn () => Template::create(['name' => 'A', 'mjml' => Starters::mjml('blank', 'es')]));
    $this->actingAs($this->user);

    foreach ([...Starters::NAMES, $template->id] as $design) {
        expect($this->getJson(route('designs.show', [$this->team, $design]))->assertOk()->json('html'))->toContain('<body');
    }
});

it('does not show templates of another company, nor to people outside', function () {
    $other = User::factory()->create();
    $template = within($other->currentTeam, fn () => Template::create(['name' => 'A', 'mjml' => Starters::mjml('blank', 'es')]));

    $this->get(route('designs.show', [$this->team, 'newsletter']))->assertRedirect(route('login'));
    $this->actingAs($this->user);
    $this->getJson(route('designs.show', [$this->team, $template->id]))->assertNotFound();
    $this->getJson(route('designs.show', [$other->currentTeam, 'newsletter']))->assertForbidden();
    $this->getJson("/{$this->team->slug}/designs/otro")->assertNotFound();
});
