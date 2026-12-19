<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\ActorReference;
use VnrLabs\Beehive\PlatformContracts\AuditContext;
use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\AuditEntryFactory;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;
use VnrLabs\Beehive\PlatformContracts\FieldChange;
use VnrLabs\Beehive\PlatformContracts\FieldChangeCollection;
use VnrLabs\Beehive\PlatformContracts\FieldValue;
use VnrLabs\Beehive\PlatformContracts\RequestId;

final class AuditEntryFactoryTest extends TestCase
{
    public function test_legacy_entries_keep_their_positional_and_named_behavior(): void
    {
        $time = new DateTimeImmutable('2026-12-11T01:00:00Z');
        $actor = new ActorReference('user', '7');
        $positional = new AuditEntry('legacy.long.event', 'task', '1', $time, $actor, null, null, 'op', 'tenant', ['input' => 3]);
        $named = new AuditEntry('legacy.long.event', 'task', '1', $time, actor: $actor, operationId: 'op', tenantId: 'tenant', metadata: ['input' => 3]);

        self::assertEquals($positional, $named);
        self::assertSame('legacy.long.event', $positional->action);
        self::assertSame($actor, $positional->actor);
        self::assertNull($positional->packageName);
        self::assertNull($positional->effectiveActor);
    }

    public function test_manifest_registration_reads_each_publisher_once_and_validates_identity(): void
    {
        $first = tempnam(sys_get_temp_dir(), 'audit-manifest-');
        $second = tempnam(sys_get_temp_dir(), 'audit-manifest-');
        try {
            file_put_contents($first, '{"name":"example/first"}');
            file_put_contents($second, '{"name":"example/second"}');
            $publishers = [AuditEntryFactory::fromManifest($first), AuditEntryFactory::fromManifest($second), new AuditEntryFactory('example/app')];
            file_put_contents($first, '{"name":"example/replaced"}');

            self::assertSame(['example/first', 'example/second', 'example/app'], array_map(
                static fn (AuditEntryFactory $publisher): ?string => $publisher->create('role.created', 'role', '1')->build()->packageName,
                $publishers,
            ));

            foreach (['{', '{"name":null}', '{"name":"bad package"}'] as $contents) {
                file_put_contents($second, $contents);
                $this->assertInvalid(fn () => AuditEntryFactory::fromManifest($second), str_contains($contents, 'bad package') ? 'invalid_audit_package' : 'invalid_audit_manifest');
            }
            $this->assertInvalid(fn () => AuditEntryFactory::fromManifest($first.'/missing'), 'invalid_audit_manifest');
            $this->assertInvalid(fn () => new AuditEntryFactory('Example/App'), 'invalid_audit_package');
        } finally {
            unlink($first);
            unlink($second);
        }
    }

    public function test_builders_snapshot_fresh_context_and_support_trusted_nullable_overrides(): void
    {
        $actual = new ActorReference('user', '1');
        $effective = new ActorReference('user', '2');
        $time = new DateTimeImmutable('2026-12-11T00:00:00Z');
        $context = new AuditContext($time, $actual, new RequestId('request'), new CorrelationId('correlation'), 'old-operation', 'tenant', $effective);
        $factory = new AuditEntryFactory('example/app', static function () use (&$context): AuditContext {
            return $context;
        });

        $first = $factory->create('role.permissions-changed', 'role', '7');
        $context = new AuditContext;
        $second = $factory->create('user.roles-changed', 'user', '8')->build();
        $entry = $first->build();
        self::assertSame('role.permissions-changed', $entry->action);
        self::assertSame('role', $entry->subjectType);
        self::assertSame('7', $entry->subjectId);
        self::assertEquals($time, $entry->occurredAt);
        self::assertSame($actual, $entry->actor);
        self::assertSame($effective, $entry->effectiveActor);
        self::assertSame('old-operation', $entry->operationId);
        self::assertSame('tenant', $entry->tenantId);
        self::assertEquals(new RequestId('request'), $entry->requestId);
        self::assertEquals(new CorrelationId('correlation'), $entry->correlationId);
        self::assertSame('UTC', $second->occurredAt->getTimezone()->getName());
        self::assertSame([null, null, null, null, null, null], [$second->actor, $second->effectiveActor, $second->operationId, $second->requestId, $second->correlationId, $second->tenantId]);
        $overridden = $first->withEffectiveActor(null)->withActor(null)->withOperationId(null)->build();
        self::assertSame([null, null, null], [$overridden->actor, $overridden->effectiveActor, $overridden->operationId]);
        self::assertSame('old-operation', $first->build()->operationId);
    }

    public function test_build_is_detached_and_does_not_resolve_or_require_a_recorder(): void
    {
        $role = 'member';
        $metadata = ['input' => ['role' => &$role]];
        $changes = new FieldChangeCollection([new FieldChange('role', FieldValue::absent(), FieldValue::present($metadata['input']))]);
        $publisher = new AuditEntryFactory('example/app');
        $builder = $publisher->create('role.created', 'role', '4')->withChanges($changes)->withMetadata($metadata);
        $role = 'changed';

        self::assertSame(['input' => ['role' => 'member']], $builder->build()->metadata);
        self::assertEquals($changes, $builder->build()->changes);
        $this->expectExceptionMessage('platform-contracts::exceptions.audit_recorder_missing');
        $builder->record();
    }

    public function test_record_resolves_selected_recorder_for_each_call_and_propagates_exact_failure(): void
    {
        $first = new AuditRecorderFixture;
        $second = new AuditRecorderFixture;
        $selected = $first;
        $resolutions = 0;
        $factory = new AuditEntryFactory('example/app', recorder: static function () use (&$selected, &$resolutions): ?AuditRecorder {
            $resolutions++;

            return $selected;
        });
        $actor = new ActorReference('cli', 'operator');
        $builder = $factory->create('role.created', 'role', '4')->withActor($actor);
        $builder->build();
        self::assertSame(0, $resolutions);
        $builder->record();
        $selected = $second;
        $builder->withEffectiveActor(new ActorReference('user', '12'))->record();
        self::assertCount(1, $first->entries);
        self::assertSame($actor, $first->entries[0]->actor);
        self::assertNull($first->entries[0]->effectiveActor);
        self::assertCount(1, $second->entries);
        self::assertSame('12', $second->entries[0]->effectiveActor?->id);
        self::assertSame(2, $resolutions);

        $failure = new RuntimeException('fixture write failed');
        $selected = $second;
        $selected->failure = $failure;
        try {
            $builder->record();
            self::fail('Expected a recorder failure.');
        } catch (RuntimeException $caught) {
            self::assertSame($failure, $caught);
        }

        $selected = null;
        $this->expectExceptionMessage('platform-contracts::exceptions.audit_recorder_missing');
        $builder->record();
    }

    public function test_invalid_event_names_and_actor_pairs_fail_before_submission(): void
    {
        $recorder = new AuditRecorderFixture;
        $publisher = new AuditEntryFactory('example/app', recorder: static fn (): AuditRecorder => $recorder);
        foreach (['role', 'role.created.extra', 'role..created', 'role-.created', 'Role.created', 'role.permission_changed'] as $action) {
            $this->assertInvalid(fn () => $publisher->create($action, 'role', '1'), 'invalid_audit_action');
        }
        $actor = new ActorReference('user', '1');
        $this->assertInvalid(fn () => $publisher->create('role.created', 'role', '1')->withEffectiveActor($actor)->record(), 'audit_effective_actor_requires_actor');
        $this->assertInvalid(fn () => new AuditEntry('legacy', 'role', '1', new DateTimeImmutable, effectiveActor: $actor), 'audit_effective_actor_requires_actor');
        self::assertSame([], $recorder->entries);
    }

    private function assertInvalid(Closure $call, string $key): void
    {
        try {
            $call();
            self::fail('Expected audit input rejection.');
        } catch (InvalidArgumentException $failure) {
            self::assertSame('platform-contracts::exceptions.'.$key, $failure->getMessage());
        }
    }
}

final class AuditRecorderFixture implements AuditRecorder
{
    public array $entries = [];

    public ?RuntimeException $failure = null;

    public function record(AuditEntry $entry): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $this->entries[] = $entry;
    }
}
