<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Tests\Support;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Field\Field;

/**
 * Minimal field stub whose class name triggers CKEditor kind detection.
 */
final class FakeCkeditorField extends Field
{
    public static function displayName(): string
    {
        return 'CKEditor';
    }

    public static function phpType(): string
    {
        return 'string';
    }

    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        return '';
    }
}
