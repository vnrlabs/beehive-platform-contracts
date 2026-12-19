<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class AuditEntryFactory
{
    private PackageIdentity $identity;

    /**
     * @param  ?Closure(): AuditContext  $context
     * @param  ?Closure(): ?AuditRecorder  $recorder
     */
    public function __construct(
        string|PackageIdentity $packageName,
        private ?Closure $context = null,
        private ?Closure $recorder = null,
    ) {
        try {
            $this->identity = is_string($packageName) ? new PackageIdentity($packageName) : $packageName;
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_audit_package');
        }
    }

    /**
     * @param  ?Closure(): AuditContext  $context
     * @param  ?Closure(): ?AuditRecorder  $recorder
     */
    public static function fromManifest(string $path, ?Closure $context = null, ?Closure $recorder = null): self
    {
        try {
            $identity = PackageIdentityResolver::fromManifest($path);
        } catch (InvalidArgumentException $failure) {
            $key = $failure->getMessage() === 'platform-contracts::exceptions.invalid_package_name'
                ? 'platform-contracts::exceptions.invalid_audit_package'
                : 'platform-contracts::exceptions.invalid_audit_manifest';

            throw new InvalidArgumentException($key, previous: $failure->getPrevious());
        }

        return new self($identity, $context, $recorder);
    }

    /** A trusted override lets an audit share attribution captured before a mutation. */
    public function create(string $action, string $subjectType, string $subjectId, ?AuditContext $context = null): AuditEntryBuilder
    {
        if (! preg_match('/\A[a-z][a-z0-9]*(?:-[a-z0-9]+)*\.[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/', $action)) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_audit_action');
        }

        $context ??= $this->context === null ? new AuditContext : ($this->context)();
        $occurredAt = $context->occurredAt ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return new AuditEntryBuilder($this->identity->fullName, $action, $subjectType, $subjectId, $occurredAt, $context, $this->recorder);
    }
}
