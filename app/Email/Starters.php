<?php

namespace App\Email;

/** Designs to start from: resources/mjml/starters/{locale}/{name}.mjml */
class Starters
{
    public const NAMES = ['blank', 'newsletter', 'promotion', 'announcement'];

    /** @return list<array{name: string, label: string, description: string}> */
    public static function options(): array
    {
        $texts = [
            'blank' => [__('Blank'), __('Only a text, to start from zero.')],
            'newsletter' => [__('Newsletter'), __('Several news with a link each.')],
            'promotion' => [__('Promotion'), __('A big offer with a button.')],
            'announcement' => [__('Announcement'), __('A short message, like a letter.')],
        ];

        return array_map(fn (string $name) => [
            'name' => $name, 'label' => $texts[$name][0], 'description' => $texts[$name][1],
        ], self::NAMES);
    }

    /** @param value-of<self::NAMES> $name */
    public static function mjml(string $name, string $locale): string
    {
        $path = resource_path("mjml/starters/{$locale}/{$name}.mjml");

        return (string) file_get_contents(is_file($path) ? $path : resource_path("mjml/starters/en/{$name}.mjml"));
    }
}
