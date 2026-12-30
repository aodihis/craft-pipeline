<?php

declare(strict_types=1);

use aodihis\craftpipeline\Data\FieldValueSerializer;
use aodihis\craftpipeline\Data\UserPayload;

it('serializes scalars, dates, arrays, JsonSerializable, Stringable and unsupported objects safely', function (): void {
    $date = new DateTimeImmutable('2026-05-01T12:00:00+00:00');

    $jsonObj = new class implements JsonSerializable {
        /** @return array{k: string} */
        public function jsonSerialize(): array
        {
            return ['k' => 'v'];
        }
    };

    $stringable = new class implements Stringable {
        public function __toString(): string
        {
            return 'plain-text';
        }
    };

    expect(FieldValueSerializer::serialize(null))
        ->toBeNull()
        ->and(FieldValueSerializer::serialize(42))
        ->toBe(42)
        ->and(FieldValueSerializer::serialize($date))
        ->toBe('2026-05-01T12:00:00+00:00')
        ->and(FieldValueSerializer::serialize([$date, 'ok']))
        ->toBe(['2026-05-01T12:00:00+00:00', 'ok'])
        ->and(FieldValueSerializer::serialize($jsonObj))
        ->toBe(['k' => 'v'])
        ->and(FieldValueSerializer::serialize($stringable))
        ->toBe('plain-text')
        ->and(FieldValueSerializer::serialize(new stdClass()))
        ->toBeNull()
        ->and(UserPayload::isSensitiveAttribute('password'))
        ->toBeTrue()
        ->and(UserPayload::isSensitiveAttribute('unverifiedEmail'))
        ->toBeTrue()
        ->and(UserPayload::isSensitiveAttribute('fullName'))
        ->toBeFalse();
});
