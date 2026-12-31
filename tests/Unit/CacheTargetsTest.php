<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\CacheTargets;

it('parses, trims and deduplicates allowlisted Craft cache targets', function (): void {
    expect(CacheTargets::parseTargets(null))
        ->toBe([])
        ->and(CacheTargets::parseTargets(''))
        ->toBe([])
        ->and(CacheTargets::parseTargets([]))
        ->toBe([])
        ->and(CacheTargets::parseTargets([' template ', 'graphql', 'template', '', 'elements']))
        ->toBe(['template', 'graphql', 'elements'])
        ->and(CacheTargets::parseTargets('transformIndexes, compiledTemplates, compiledViews, transformIndexes'))
        ->toBe(['transformIndexes', 'compiledTemplates', 'compiledViews']);
});

it('rejects disallowed cache targets including data and invalid types', function (
    mixed $input,
    string $expectedMessage,
): void {
    expect(static fn() => CacheTargets::parseTargets($input))
        ->toThrow(InvalidArgumentException::class, $expectedMessage);
})->with([
    'data target excluded to protect TargetLock' => [['data'], 'Unsupported cache target: "data"'],
    'temp-files target excluded' => [['temp-files'], 'Unsupported cache target: "temp-files"'],
    'unknown target' => [['bogus'], 'Unsupported cache target: "bogus"'],
    'non-string target element' => [[123], 'Cache target names must be strings'],
    'non-list input' => [42, 'Cache targets must be a list of target names'],
]);
