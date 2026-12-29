<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Models\Concerns;

use Closure;

/**
 * Alert email settings and validation for pipeline failure and auto-pause notifications.
 */
trait HasAlertSettings
{
    public ?string $alertEmails = null;

    public bool $notifyOnRunFailure = false;

    /** @return array<string, list<string|Closure>> */
    protected static function alertRules(): array
    {
        return [
            'alertEmails' => ['nullable', 'string', 'max:500', self::validateAlertEmails(...)],
            'notifyOnRunFailure' => ['boolean'],
        ];
    }

    private static function validateAlertEmails(string $attribute, mixed $value, Closure $fail): void
    {
        $trimmed = is_string($value) ? trim($value) : '';

        if ($trimmed === '' || str_starts_with($trimmed, '$')) {
            return;
        }

        foreach (explode(',', $trimmed) as $item) {
            $email = trim($item);

            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $fail("The {$attribute} field contains an invalid email address: {$email}.");

                return;
            }
        }
    }
}
