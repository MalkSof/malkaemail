<?php

namespace Database\Factories;

use App\Models\SendingDomain;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SendingDomain> */
class SendingDomainFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->domainWord().'-'.Str::lower(Str::random(6)).'.example',
            'ownership_token' => Str::random(40),
        ];
    }

    public function verified(): static
    {
        return $this->state(['ownership_verified' => true, 'dkim_verified' => true, 'verified_at' => now()]);
    }
}
