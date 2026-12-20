<?php

/**
 * The admin speaks Arabic everywhere: every string Filament ships in English
 * has an Arabic line, from Filament's own translation or from
 * lang/vendor/filament-{forms,tables,…}/ar. A Filament upgrade that adds strings fails here
 * until they are translated.
 */
function flattenLines(array $lines, string $prefix = ''): array
{
    $flat = [];
    foreach ($lines as $key => $value) {
        $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
        $flat += is_array($value) ? flattenLines($value, $path) : [$path => $value];
    }

    return $flat;
}

it('has an Arabic line for every Filament string', function () {
    $missing = [];

    foreach (glob(base_path('vendor/filament/*/resources/lang/en/*.php')) ?: [] as $file) {
        preg_match('#vendor/filament/([^/]+)/resources/lang/en/([^/]+)\.php$#', str_replace('\\', '/', $file), $match);
        $namespace = match ($match[1]) {
            'filament' => 'filament-panels',
            'support' => 'filament',
            default => 'filament-'.$match[1],
        };
        $group = $match[2];

        foreach (array_keys(flattenLines(require $file)) as $key) {
            $line = "{$namespace}::{$group}.{$key}";
            if (! trans()->hasForLocale($line, 'ar')) {
                $missing[] = $line;
            }
        }
    }

    expect($missing)->toBe([]);
});

it('keeps Filament\'s own Arabic where it has one', function () {
    app()->setLocale('ar');

    expect(__('filament-forms::components.select.placeholder'))->toBe('اختر')
        ->and(__('filament-forms::components.select.required_description'))->toBe('اختر خيارًا.');
});
