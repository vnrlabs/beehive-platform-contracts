<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use Closure;
use DateTimeImmutable;
use LogicException;

final class AuditEntryBuilder
{
    private ?ActorReference $actor;

    private ?ActorReference $effectiveActor;

    private ?string $operationId;

    /** @var array<string, mixed> */
    private array $metadata = [];

    private ?FieldChangeCollection $changes = null;

    /** @internal Use AuditEntryFactory to create a builder with trusted attribution. */
    public function __construct(
        private readonly string $packageName,
        private readonly string $action,
        private readonly string $subjectType,
        private readonly string $subjectId,
        private readonly DateTimeImmutable $occurredAt,
        private readonly AuditContext $context,
        private readonly ?Closure $recorder,
    ) {
        $this->actor = $context->actor;
        $this->effectiveActor = $context->effectiveActor;
        $this->operationId = $context->operationId;
    }

    public function withChanges(FieldChangeCollection $changes): self
    {
        $copy = clone $this;
        $copy->changes = $changes;

        return $copy;
    }

    /** @param array<string, mixed> $metadata */
    public function withMetadata(array $metadata): self
    {
        $copy = clone $this;
        $copy->metadata = AuditSnapshot::copy($metadata);

        return $copy;
    }

    public function withActor(?ActorReference $actor): self
    {
        $copy = clone $this;
        $copy->actor = $actor;

        return $copy;
    }

    public function withEffectiveActor(?ActorReference $actor): self
    {
        $copy = clone $this;
        $copy->effectiveActor = $actor;

        return $copy;
    }

    public function withOperationId(?string $operationId): self
    {
        $copy = clone $this;
        $copy->operationId = $operationId;

        return $copy;
    }

    public function build(): AuditEntry
    {
        return new AuditEntry(
            $this->action, $this->subjectType, $this->subjectId, $this->occurredAt,
            $this->actor, $this->context->requestId, $this->context->correlationId,
            $this->operationId, $this->context->tenantId, $this->metadata, $this->changes,
            $this->packageName, $this->effectiveActor,
        );
    }

    public function record(): void
    {
        $entry = $this->build();
        $recorder = $this->recorder === null ? null : ($this->recorder)();
        if ($recorder === null) {
            throw new LogicException('platform-contracts::exceptions.audit_recorder_missing');
        }

        $recorder->record($entry);
    }
}
