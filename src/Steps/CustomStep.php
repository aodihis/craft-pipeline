<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

/**
 * Optional base class for custom steps that declare editor metadata, fields and outputs.
 */
abstract class CustomStep extends BaseStep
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
     *     type?: 'text'|'textarea'|'number'|'select'|'checkbox',
     *     options?: list<array{value: string, label: string}>,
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
     * Validates a step's settings before saving a pipeline. Return an error message to reject, or null when valid.
     *
     * @param array<string, mixed> $settings
     */
    public static function validateSettings(array $settings): ?string
    {
        return null;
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
