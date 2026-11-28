<?php

use Modules\Tenancy\Domain\Rules\ValidSubdomain;

function runValidSubdomain(string $value): array
{
    $errors = [];

    (new ValidSubdomain)->validate('subdomain', $value, function (string $message) use (&$errors): void {
        $errors[] = $message;
    });

    return $errors;
}

it('accepts a valid subdomain label', function (string $value) {
    expect(runValidSubdomain($value))->toBe([]);
})->with([
    'simple' => ['acme'],
    'digits' => ['acme-123'],
    'uppercase normalized' => ['ACME'],
    'surrounding spaces normalized' => ['  acme  '],
]);

it('rejects an invalid subdomain format with the format message', function (string $value) {
    expect(runValidSubdomain($value))->toContain(__('tenancy::validation.subdomain_format'));
})->with([
    'empty' => [''],
    'leading hyphen' => ['-acme'],
    'trailing hyphen' => ['acme-'],
    'underscore' => ['acme_corp'],
    'space inside' => ['acme corp'],
    'dot' => ['acme.corp'],
    'sql injection' => ["acme' OR '1'='1"],
    'too long' => [str_repeat('a', 64)],
]);

it('rejects a reserved subdomain with the reserved message', function (string $value) {
    expect(runValidSubdomain($value))->toContain(__('tenancy::validation.subdomain_reserved'));
})->with([
    'admin' => ['admin'],
    'www' => ['www'],
    'api' => ['api'],
    'reserved case-insensitive' => ['ADMIN'],
    'reserved with spaces' => ['  admin  '],
]);
