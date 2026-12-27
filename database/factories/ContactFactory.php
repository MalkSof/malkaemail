<?php

namespace Database\Factories;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Contact> */
class ContactFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'email' => Str::lower(Str::random(12)).'@example.com',
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
        ];
    }
}
