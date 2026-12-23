<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Contracts\Step;

/**
 * Optional base class for custom steps that declare editor metadata, fields and outputs.
 */
abstract class CustomStep implements Step
{
    public static function about(): string
    {
        return '';
    }

    public static function group(): string
    {
        return 'Custom';
    }

    public static function icon(): string
    {
        return 'puzzle-piece';
    }

    /**
     * Settings fields shown in the control panel editor.
     *
     * @return list<array{
     *     key: string,
     *     label: string,
     *     optional?: bool,
     *     plain?: bool,
     *     editor?: 'expression'|'template',
     *     help?: string,
     * }>
     */
    public static function fields(): array
    {
        return [];
    }

    /**
     * Output keys exposed to later steps in the editor's Insert data list.
     *
     * @return list<string>
     */
    public static function outputs(): array
    {
        return [];
    }
}
