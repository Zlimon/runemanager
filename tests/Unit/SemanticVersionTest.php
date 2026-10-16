<?php

use App\Support\SemanticVersion;

it('parses MAJOR.MINOR.PATCH and ignores a leading v and a pre-release or build suffix', function (string $version, array $parts) {
    expect(SemanticVersion::parse($version))->toBe($parts);
})->with([
    ['1.4.0', [1, 4, 0]],
    ['10.0.12', [10, 0, 12]],
    ['1.4.0-beta.1', [1, 4, 0]],
    ['1.4.0+build.7', [1, 4, 0]],
    ['v1.4.0', [1, 4, 0]],
    [' 1.4.0 ', [1, 4, 0]],
]);

it('parses anything else to null', function (mixed $version) {
    expect(SemanticVersion::parse($version))->toBeNull();
})->with([null, '', '1.4', 'V1.4.0', '1.4.x', 'latest', '1.4.0.1', '1234567890.0.0', 140]);

it('compares numerically and never across an unparseable side', function (mixed $version, mixed $minimum, bool $below) {
    expect(SemanticVersion::isBelow($version, $minimum))->toBe($below);
})->with([
    ['1.9.0', '1.10.0', true],
    ['1.10.0', '1.9.0', false],
    ['1.4.0', '1.4.0', false],
    ['1.4.0-beta', '1.4.0', false],
    ['0.9.9', '1.0.0', true],
    [null, '1.0.0', false],
    ['garbage', '1.0.0', false],
    ['0.1.0', null, false],
    ['0.1.0', 'garbage', false],
]);
