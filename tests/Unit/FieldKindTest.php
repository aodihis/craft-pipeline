<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\FieldKind;
use CraftCms\Cms\Field\Assets;
use CraftCms\Cms\Field\ButtonGroup;
use CraftCms\Cms\Field\Checkboxes;
use CraftCms\Cms\Field\Color;
use CraftCms\Cms\Field\Contracts\FieldInterface;
use CraftCms\Cms\Field\Date;
use CraftCms\Cms\Field\Dropdown;
use CraftCms\Cms\Field\Entries;
use CraftCms\Cms\Field\Json;
use CraftCms\Cms\Field\Lightswitch;
use CraftCms\Cms\Field\Link;
use CraftCms\Cms\Field\Markdown;
use CraftCms\Cms\Field\Matrix;
use CraftCms\Cms\Field\Money;
use CraftCms\Cms\Field\MultiSelect;
use CraftCms\Cms\Field\Number;
use CraftCms\Cms\Field\PlainText;
use CraftCms\Cms\Field\RadioButtons;
use CraftCms\Cms\Field\Range;
use CraftCms\Cms\Field\Table;
use CraftCms\Cms\Field\Time;
use CraftCms\Cms\Field\Users;

it('maps Craft field classes to editor input kinds', function (
    string $fieldClass,
    array $config,
    string $expected,
): void {
    /** @var FieldInterface $field */
    $field = $config !== []
        ? new $fieldClass($config)
        : new ReflectionClass($fieldClass)->newInstanceWithoutConstructor();

    expect(FieldKind::of($field))->toBe($expected);
})->with([
    'plain text single line' => [PlainText::class, ['multiline' => false], 'text'],
    'plain text multiline' => [PlainText::class, ['multiline' => true], 'multiline'],
    'markdown' => [Markdown::class, [], 'multiline'],
    'lightswitch' => [Lightswitch::class, [], 'lightswitch'],
    'number' => [Number::class, [], 'number'],
    'range' => [Range::class, [], 'number'],
    'money' => [Money::class, [], 'number'],
    'date' => [Date::class, [], 'date'],
    'time' => [Time::class, [], 'time'],
    'color' => [Color::class, [], 'color'],
    'dropdown' => [Dropdown::class, [], 'select'],
    'radio buttons' => [RadioButtons::class, [], 'select'],
    'button group' => [ButtonGroup::class, [], 'select'],
    'checkboxes' => [Checkboxes::class, [], 'multiSelect'],
    'multi select' => [MultiSelect::class, [], 'multiSelect'],
    'assets' => [Assets::class, [], 'relation'],
    'entries' => [Entries::class, [], 'relation'],
    'users' => [Users::class, [], 'relation'],
    'link' => [Link::class, [], 'link'],
    'table' => [Table::class, [], 'table'],
    'matrix' => [Matrix::class, [], 'matrix'],
    'json' => [Json::class, [], 'json'],
]);

it('maps relation fields to their element kind and returns null for non-relations', function (
    string $fieldClass,
    ?string $expected,
): void {
    /** @var FieldInterface $field */
    $field = new ReflectionClass($fieldClass)->newInstanceWithoutConstructor();

    expect(FieldKind::relationType($field))->toBe($expected);
})->with([
    'assets' => [Assets::class, 'assets'],
    'entries' => [Entries::class, 'entries'],
    'users' => [Users::class, 'users'],
    'plain text' => [PlainText::class, null],
]);
