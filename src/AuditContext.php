<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use DateTimeImmutable;

/** The trusted host attribution available when an audit entry is prepared. */
final readonly class AuditContext
{
    public function __construct(
        public ?DateTimeImmutable $occurredAt = null,
        public ?ActorReference $actor = null,
        public ?RequestId $requestId = null,
        public ?CorrelationId $correlationId = null,
        public ?string $operationId = null,
        public ?string $tenantId = null,
        public ?ActorReference $effectiveActor = null,
    ) {}
}
