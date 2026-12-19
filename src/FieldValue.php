<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use JsonSerializable;

final readonly class FieldValue implements JsonSerializable
{
    private function __construct(
        public bool $present,
        public null|bool|int|float|string|array $value,
    ) {}

    public static function absent(): self
    {
        return new self(false, null);
    }

    public static function present(mixed $value): self
    {
        return new self(true, AuditSnapshot::copy($value));
    }

    public function jsonSerialize(): array
    {
        return $this->present ? ['present' => true, 'value' => $this->value] : ['present' => false];
    }
}
