<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\FieldValueCast;
use CraftCms\Cms\Field\Checkboxes;
use CraftCms\Cms\Field\Entries;
use CraftCms\Cms\Field\Lightswitch;
use CraftCms\Cms\Field\PlainText;

it('parses positive integers and rejects zero, negatives, booleans and non-numeric values', function (
    mixed $input,
    ?int $expected,
): void {
    expect(FieldValueCast::positiveInt($input))->toBe($expected);
})->with([
    'int' => [42, 42],
    'numeric string' => ['7', 7],
    'zero' => [0, null],
    'negative' => [-3, null],
    'true boolean' => [true, null],
    'false boolean' => [false, null],
    'float string' => ['3.14', null],
    'text' => ['abc', null],
    'null' => [null, null],
]);

it('casts arrays, JSON arrays, comma lists and scalars to positive integer IDs', function (
    mixed $input,
    array $expected,
): void {
    expect(FieldValueCast::toIds($input))->toBe($expected);
})->with([
    'mixed array' => [[1, '2', 0, -5, 'bad', true], [1, 2]],
    'json array string' => ['[10, "20", 0, "nope"]', [10, 20]],
    'comma separated string' => [' 3 , 4 , -1 ', [3, 4]],
    'single scalar' => [9, [9]],
    'empty string' => ['   ', []],
    'null' => [null, []],
]);

it('casts booleans and truthy or falsy strings for lightswitch fields', function (mixed $input, bool $expected): void {
    expect(FieldValueCast::forField(new Lightswitch(), $input))->toBe($expected);
})->with([
    'bool true' => [true, true],
    'bool false' => [false, false],
    'one' => ['1', true],
    'yes' => ['yes', true],
    'on' => ['on', true],
    'empty' => ['   ', false],
    'zero' => ['0', false],
    'false uppercase' => ['FALSE', false],
    'no' => ['no', false],
    'off' => ['off', false],
    'null string' => ['null', false],
]);

it('casts arrays, JSON arrays and comma lists to trimmed non-empty strings for multi-option fields', function (
    mixed $input,
    array $expected,
): void {
    expect(FieldValueCast::forField(new Checkboxes(), $input))->toBe($expected);
})->with([
    'array with blanks' => [[' a ', '', '  ', 'b'], ['a', 'b']],
    'json array' => ['["red", " blue ", ""]', ['red', 'blue']],
    'comma list' => ['one, two , ,three', ['one', 'two', 'three']],
    'malformed json falls back to csv' => ['[not-json, ok', ['[not-json', 'ok']],
    'null' => [null, []],
]);

it('dispatches field casting by Craft field type', function (): void {
    $entries = new ReflectionClass(Entries::class)->newInstanceWithoutConstructor();

    expect(FieldValueCast::forField($entries, '1, 2'))
        ->toBe([1, 2])
        ->and(FieldValueCast::forField(new Lightswitch(), 'off'))
        ->toBeFalse()
        ->and(FieldValueCast::forField(new Checkboxes(), 'a, b'))
        ->toBe(['a', 'b'])
        ->and(FieldValueCast::forField(new PlainText(), 'raw'))
        ->toBe('raw');
});

it('safely handles array values for lightswitch, nested arrays for multi-option fields, and parameterized image MIME types', function (): void {
    expect(FieldValueCast::forField(new Lightswitch(), ['unexpected']))
        ->toBeTrue()
        ->and(FieldValueCast::forField(new Lightswitch(), []))
        ->toBeFalse()
        ->and(FieldValueCast::forField(new Checkboxes(), ['a', ['nested'], 'b']))
        ->toBe(['a', 'b'])
        ->and(\aodihis\craftpipeline\Data\ImageAssetSpec::formatFromMime('image/jpeg; charset=binary'))
        ->toBe('jpg');
});
