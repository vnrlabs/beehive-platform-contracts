<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;
use JsonSerializable;

final readonly class FieldChange implements JsonSerializable
{
    public function __construct(
        public string $field,
        public FieldValue $before,
        public FieldValue $after,
        public bool $masked = false,
    ) {
        if ($field === '' || (! $before->present && ! $after->present)) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_field_change');
        }

        if (! $masked && $before->present && $after->present && AuditSnapshot::equals($before->value, $after->value)) {
            throw new InvalidArgumentException('platform-contracts::exceptions.unchanged_field');
        }
    }

    public function jsonSerialize(): array
    {
        return [
            'field' => $this->field,
            'before' => $this->before->jsonSerialize(),
            'after' => $this->after->jsonSerialize(),
            'masked' => $this->masked,
        ];
    }
}
