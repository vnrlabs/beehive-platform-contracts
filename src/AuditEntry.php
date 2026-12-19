<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class AuditEntry
{
    public DateTimeImmutable $occurredAt;

    /** @var array<string, mixed> */
    public array $metadata;

    /** @param array<string, mixed> $metadata */
    public function __construct(
        public string $action,
        public string $subjectType,
        public string $subjectId,
        DateTimeImmutable $occurredAt,
        public ?ActorReference $actor = null,
        public ?RequestId $requestId = null,
        public ?CorrelationId $correlationId = null,
        public ?string $operationId = null,
        public ?string $tenantId = null,
        array $metadata = [],
        public ?FieldChangeCollection $changes = null,
        public ?string $packageName = null,
        public ?ActorReference $effectiveActor = null,
    ) {
        if ($effectiveActor !== null && $actor === null) {
            throw new InvalidArgumentException('platform-contracts::exceptions.audit_effective_actor_requires_actor');
        }

        $this->occurredAt = DateTimeImmutable::createFromInterface($occurredAt);
        $this->metadata = AuditSnapshot::copy($metadata);
    }
}
