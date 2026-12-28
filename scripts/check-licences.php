<?php

declare(strict_types=1);

// composer licenses --format=json | php scripts/check-licences.php
// Only free and open source licences that are compatible with this project.
const ALLOWED = ['MIT', 'BSD-2-Clause', 'BSD-3-Clause', 'Apache-2.0', 'ISC', '0BSD', 'Unlicense', 'CC0-1.0'];

$report = json_decode((string) stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$dependencies = $report['dependencies'] ?? [];
$refused = array_filter($dependencies, static fn (array $package): bool => array_intersect($package['license'], ALLOWED) === []);

foreach ($refused as $name => $package) {
    fwrite(STDERR, "{$name}: ".(implode(', ', $package['license']) ?: 'no licence')."\n");
}
if ($dependencies === []) {
    fwrite(STDERR, "No dependencies in the report.\n");
}
echo count($dependencies).' packages, '.count($refused)." refused\n";
exit($refused === [] && $dependencies !== [] ? 0 : 1);
