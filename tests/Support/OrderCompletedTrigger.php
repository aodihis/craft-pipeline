<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Tests\Support;

use aodihis\craftpipeline\Triggers\CustomTrigger;

/**
 * Sample custom trigger with fields, validation, matching, hydration and sample payload.
 */
final class OrderCompletedTrigger extends CustomTrigger
{
    public static function type(): string
    {
        return 'orderCompleted';
    }

    public static function label(): string
    {
        return 'Order completed';
    }

    public static function about(): string
    {
        return 'Fires when a storefront order is completed';
    }

    public static function icon(): string
    {
        return 'cart';
    }

    public static function fields(): array
    {
        return [
            ['key' => 'minTotal', 'label' => 'Minimum total', 'type' => 'number', 'optional' => true],
            [
                'key' => 'currency',
                'label' => 'Currency',
                'type' => 'select',
                'optional' => true,
                'options' => [
                    ['value' => 'USD', 'label' => 'USD'],
                    ['value' => 'EUR', 'label' => 'EUR'],
                ],
                'help' => 'Restrict to one currency.',
            ],
            ['key' => 'vipOnly', 'label' => 'VIP orders only', 'type' => 'checkbox'],
            ['key' => 'sections', 'label' => 'Storefront tag', 'type' => 'text', 'optional' => true],
        ];
    }

    public static function validateSettings(array $settings): ?string
    {
        if ((float) ($settings['minTotal'] ?? 0) < 0) {
            return 'Minimum total cannot be negative.';
        }

        $currency = (string) ($settings['currency'] ?? '');

        return $currency !== '' && !in_array($currency, ['USD', 'EUR'], strict: true)
            ? 'Currency must be USD or EUR.'
            : null;
    }

    public static function outputs(): array
    {
        return ['orderId', 'total', 'currency', 'summary'];
    }

    public function matches(array $settings, array $payload): bool
    {
        $currency = (string) ($settings['currency'] ?? '');

        return !in_array(
            false,
            [
                (float) ($payload['total'] ?? 0) >= (float) ($settings['minTotal'] ?? 0),
                in_array($currency, ['', (string) ($payload['currency'] ?? '')], strict: true),
                in_array(
                    (bool) ($settings['vipOnly'] ?? false),
                    [false, (bool) ($payload['vip'] ?? false)],
                    strict: true,
                ),
            ],
            strict: true,
        );
    }

    public function hydratePayload(array $payload, array $settings): array
    {
        $merged = array_merge(['orderId' => '0', 'currency' => 'USD', 'total' => '0'], $settings, $payload);

        return [
            ...$payload,
            'summary' => "Order #{$merged['orderId']} ({$merged['currency']} {$merged['total']})",
        ];
    }

    public function samplePayload(array $settings): array
    {
        $currency = (string) ($settings['currency'] ?? 'USD');

        return [
            'orderId' => 1001,
            'total' => 125,
            'currency' => $currency,
            'summary' => "Sample order #1001 ({$currency} 125)",
        ];
    }
}
