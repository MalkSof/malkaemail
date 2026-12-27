<?php

/*
 * Fails when a dependency does not have a license known to be compatible
 * with AGPL-3.0. Review the license before adding it to the list.
 */

const ALLOWED = [
    'MIT', 'MIT-0', 'ISC', '0BSD', 'BSD-2-Clause', 'BSD-3-Clause', 'Apache-2.0', 'Zlib', 'BlueOak-1.0.0',
    'CC0-1.0', 'Unlicense', 'Python-2.0', 'MPL-2.0',
    'LGPL-2.1-or-later', 'LGPL-3.0-or-later', 'GPL-3.0-or-later', 'GPL-3.0-only', 'AGPL-3.0-only', 'AGPL-3.0-or-later',
];

/** Reviewed one by one. */
const EXCEPTIONS = [
    'npm node_modules/caniuse-lite' => 'CC-BY-4.0 allows including it in GPL-3.0 works. Only used to build.',
    'npm node_modules/slick' => 'MIT, written as a link.',
];

/** Accepts "MIT", "(MIT OR GPL-2.0)" and "MIT AND ISC". */
function isAllowed(string $expression): bool
{
    foreach (preg_split('/\s+OR\s+/', trim($expression, '() ')) as $option) {
        $parts = preg_split('/\s+AND\s+/', trim($option, '() '));

        if (array_diff($parts, ALLOWED) === []) {
            return true;
        }
    }

    return false;
}

$root = dirname(__DIR__);
$licenses = [];

$composer = json_decode(file_get_contents("$root/composer.lock"), true, flags: JSON_THROW_ON_ERROR);

foreach ([...$composer['packages'], ...$composer['packages-dev']] as $package) {
    // Composer lists alternatives: any of them can be chosen.
    $licenses["composer {$package['name']}"] = implode(' OR ', $package['license'] ?? []);
}

$npm = json_decode(file_get_contents("$root/package-lock.json"), true, flags: JSON_THROW_ON_ERROR);

foreach ($npm['packages'] as $path => $package) {
    if ($path !== '') {
        $licenses["npm $path"] = $package['license'] ?? '';
    }
}

$rejected = array_filter(array_diff_key($licenses, EXCEPTIONS), fn (string $license): bool => ! isAllowed($license));

foreach ($rejected as $name => $license) {
    fwrite(STDERR, "$name: ".($license ?: 'no license declared').PHP_EOL);
}

echo count($licenses).' dependencies checked, '.count($rejected).' rejected.'.PHP_EOL;

exit($rejected === [] ? 0 : 1);
