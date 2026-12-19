<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\ActorReference;
use VnrLabs\Beehive\PlatformContracts\AuditContext;
use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\AuditEntryFactory;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;
use VnrLabs\Beehive\PlatformContracts\PackageIdentity;
use VnrLabs\Beehive\PlatformContracts\PackageIdentityResolver;

final class PackageIdentityTest extends TestCase
{
    public function test_resolved_identity_retains_full_and_short_names_after_the_manifest_changes(): void
    {
        $first = tempnam(sys_get_temp_dir(), 'publisher-');
        $second = tempnam(sys_get_temp_dir(), 'publisher-');
        try {
            file_put_contents($first, '{"name":"example/task-board"}');
            file_put_contents($second, '{"name":"partner/task-board"}');
            $example = PackageIdentityResolver::fromManifest($first);
            $partner = PackageIdentityResolver::fromManifest($second);
            $host = new PackageIdentity(fullName: 'example/host-app');

            file_put_contents($first, '{"name":"example/renamed"}');

            self::assertSame('example/task-board', $example->fullName);
            self::assertSame('partner/task-board', $partner->fullName);
            self::assertSame('task-board', $example->shortName);
            self::assertSame('task-board', $partner->shortName);
            self::assertSame('example/host-app', $host->fullName);
            self::assertSame('host-app', $host->shortName);

            $this->expectException(Error::class);
            $example->shortName = 'renamed';
        } finally {
            unlink($first);
            unlink($second);
        }
    }

    #[DataProvider('invalidManifests')]
    public function test_invalid_manifests_are_rejected(string $contents, string $key): void
    {
        $manifest = tempnam(sys_get_temp_dir(), 'publisher-');
        try {
            file_put_contents($manifest, $contents);

            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('platform-contracts::exceptions.'.$key);
            PackageIdentityResolver::fromManifest($manifest);
        } finally {
            unlink($manifest);
        }
    }

    public static function invalidManifests(): array
    {
        return [
            'malformed JSON' => ['{', 'invalid_package_manifest'],
            'missing name' => ['{}', 'invalid_package_manifest'],
            'nonstring name' => ['{"name":42}', 'invalid_package_manifest'],
            'invalid name' => ['{"name":"example/Not Valid"}', 'invalid_package_name'],
        ];
    }

    public function test_missing_manifest_reports_a_localization_key(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('platform-contracts::exceptions.invalid_package_manifest');

        PackageIdentityResolver::fromManifest(__FILE__.'/composer.json');
    }

    public function test_explicit_identity_rejects_an_invalid_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('platform-contracts::exceptions.invalid_package_name');

        new PackageIdentity('task-board');
    }

    public function test_audit_factory_accepts_resolved_identity_and_preserves_legacy_registration(): void
    {
        $manifest = dirname(__DIR__).'/composer.json';
        $identity = PackageIdentityResolver::fromManifest($manifest);
        $actor = new ActorReference('user', '12');
        $context = static fn (): AuditContext => new AuditContext(
            occurredAt: new DateTimeImmutable('2026-12-11T00:00:00Z'),
            actor: $actor,
            operationId: '42',
        );
        $recorder = new class implements AuditRecorder
        {
            /** @var list<AuditEntry> */
            public array $entries = [];

            public function record(AuditEntry $entry): void
            {
                $this->entries[] = $entry;
            }
        };
        $resolveRecorder = static fn (): AuditRecorder => $recorder;
        $factories = [
            new AuditEntryFactory(packageName: $identity->fullName, context: $context, recorder: $resolveRecorder),
            AuditEntryFactory::fromManifest($manifest, $context, $resolveRecorder),
            new AuditEntryFactory($identity, $context, $resolveRecorder),
        ];

        foreach ($factories as $factory) {
            $factory->create('task.updated', 'task', '7')->record();
        }

        [$legacy, $manifestEntry, $resolved] = $recorder->entries;
        self::assertCount(3, $recorder->entries);
        self::assertEquals($legacy, $manifestEntry);
        self::assertEquals($legacy, $resolved);
        self::assertSame('vnrlabs/platform-contracts', $resolved->packageName);
        self::assertSame('task.updated', $resolved->action);
        self::assertSame('42', $resolved->operationId);
        self::assertSame($actor, $resolved->actor);
    }
}
