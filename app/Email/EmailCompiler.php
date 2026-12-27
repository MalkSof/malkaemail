<?php

namespace App\Email;

use App\Models\Media;
use App\Models\Team;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Sanitizes a design and turns it into the final HTML and text, with the legal
 * footer. The work is done by resources/mjml/compile.mjs.
 */
class EmailCompiler
{
    /** @throws InvalidDesign */
    public function compile(string $mjml, Team $team, string $locale, ?string $preheader = null): CompiledEmail
    {
        $input = json_encode([
            'mjml' => $mjml,
            'mediaUrl' => Media::baseUrl(),
            'locale' => $locale,
            'preheader' => $preheader,
            'footer' => [
                'lines' => array_values(array_filter([
                    __('You receive this email because you subscribed to :company.', ['company' => $this->literal($team->name)], $locale),
                    $this->literal((string) $team->postal_address),
                ])),
                'unsubscribe' => __('Unsubscribe', locale: $locale),
                'poweredBy' => config('malka.powered_by') ? [
                    'label' => __('Sent with Malka Mail', locale: $locale),
                    'url' => config('malka.powered_by_url'),
                ] : null,
            ],
        ], JSON_THROW_ON_ERROR);

        $process = Process::timeout(20)->input($input)->run([config()->string('malka.node'), resource_path('mjml/dist/compile.mjs')]);
        $output = json_decode($process->output(), true);

        if (! $process->successful() || ! is_array($output)) {
            throw new RuntimeException('The email compiler failed: '.mb_substr($process->errorOutput(), 0, 500));
        }

        if (isset($output['error'])) {
            Log::info('Rejected email design', ['error' => $output['error'], 'detail' => $output['detail'] ?? null]);

            throw new InvalidDesign(match ($output['error']) {
                'empty' => __('The email is empty. Add some content.'),
                'too_complex' => __('The email has too many elements.'),
                default => __('The design is not valid. Undo the last change and try again.'),
            });
        }

        return new CompiledEmail($output['mjml'], $output['html'], $output['text']);
    }

    /** Company data must not be read as variables. */
    private function literal(string $text): string
    {
        return str_replace(['{', '}'], '', $text);
    }
}
