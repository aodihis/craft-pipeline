<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\FieldKind;
use aodihis\craftpipeline\Tests\Support\FakeCkeditorField;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Field\Field;
use CraftCms\Cms\Field\PlainText;

it('distinguishes single-line and multiline plain text fields', function (): void {
    expect(FieldKind::of(new PlainText(['multiline' => false])))
        ->toBe('text')
        ->and(FieldKind::of(new PlainText(['multiline' => true])))
        ->toBe('multiline');
});

it('detects CKEditor fields by class name and falls back to text for unknown fields', function (): void {
    $unknown = new class extends Field {
        public static function displayName(): string
        {
            return 'Custom';
        }

        public static function phpType(): string
        {
            return 'mixed';
        }

        protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
        {
            return '';
        }
    };

    $ckeditor = new ReflectionClass(FakeCkeditorField::class)->newInstanceWithoutConstructor();

    expect(FieldKind::of($ckeditor))->toBe('richtext')->and(FieldKind::of($unknown))->toBe('text');
});
