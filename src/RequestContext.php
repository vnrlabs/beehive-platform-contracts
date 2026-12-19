<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

interface RequestContext
{
    public function requestId(): ?RequestId;

    public function correlationId(): ?CorrelationId;
}
