<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

final readonly class RequestId
{
    public function __construct(public string $value) {}
}
