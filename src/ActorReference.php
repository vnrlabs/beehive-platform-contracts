<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

final readonly class ActorReference
{
    public function __construct(
        public string $type,
        public string $id,
    ) {}
}
