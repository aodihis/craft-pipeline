<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Data;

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

/**
 * Classifies Craft custom fields into editor input kinds and relation types.
 */
final class FieldKind
{
    /** @var array<class-string, string> */
    private const array KINDS = [
        Markdown::class => 'multiline',
        Lightswitch::class => 'lightswitch',
        Number::class => 'number',
        Range::class => 'number',
        Money::class => 'number',
        Date::class => 'date',
        Time::class => 'time',
        Color::class => 'color',
        Dropdown::class => 'select',
        RadioButtons::class => 'select',
        ButtonGroup::class => 'select',
        Checkboxes::class => 'multiSelect',
        MultiSelect::class => 'multiSelect',
        Assets::class => 'relation',
        Entries::class => 'relation',
        Users::class => 'relation',
        Link::class => 'link',
        Table::class => 'table',
        Matrix::class => 'matrix',
        Json::class => 'json',
    ];

    /** @var array<class-string, string> */
    private const array RELATIONS = [
        Assets::class => 'assets',
        Entries::class => 'entries',
        Users::class => 'users',
    ];

    public static function of(FieldInterface $field): string
    {
        if ($field instanceof PlainText) {
            return $field->multiline ? 'multiline' : 'text';
        }

        $mapped = self::KINDS[$field::class] ?? null;

        if ($mapped !== null) {
            return $mapped;
        }

        return str_contains(strtolower($field::class), 'ckeditor') ? 'richtext' : 'text';
    }

    public static function relationType(FieldInterface $field): ?string
    {
        return self::RELATIONS[$field::class] ?? null;
    }
}
