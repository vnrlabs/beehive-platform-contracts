<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

final readonly class PermissionDefinition
{
    public function __construct(
        public string $abilityKey,
        public string $translationKey,
        public ?string $groupKey = null,
        public ?string $packageName = null,
        public bool $isAuditRead = false,
    ) {}
}
