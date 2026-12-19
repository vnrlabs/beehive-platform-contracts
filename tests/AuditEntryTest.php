<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\ActorReference;
use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;
use VnrLabs\Beehive\PlatformContracts\FieldChange;
use VnrLabs\Beehive\PlatformContracts\FieldChangeCollection;
use VnrLabs\Beehive\PlatformContracts\FieldValue;
use VnrLabs\Beehive\PlatformContracts\RequestId;

final class AuditEntryTest extends TestCase
{
    public function test_entry_preserves_distinct_identifiers_and_snapshots_approved_data(): void
    {
        $actor = new ActorReference('user', '007');
        $request = new RequestId('req-A1');
        $correlation = new CorrelationId('corr-1');
        $time = new DateTimeImmutable('2026-12-08T10:00:00+05:30');
        $input = ['source' => 'admin_portal', 'token' => 'excluded-secret'];
        $metadata = ['context' => ['source' => &$input['source']]];
        $status = new FieldChange('status', FieldValue::present('open'), FieldValue::present('completed'));
        $changes = [$status];

        $entry = new AuditEntry(
            'sample_tasks.task.completed', 'task', '0042', $time, $actor, $request, $correlation,
            operationId: 'op-1',
            tenantId: 'tenant-1',
            metadata: $metadata,
            changes: new FieldChangeCollection($changes),
        );
        $input['source'] = 'replacement';
        $changes[0] = new FieldChange('title', FieldValue::absent(), FieldValue::present('New'));

        $this->assertSame('sample_tasks.task.completed', $entry->action);
        $this->assertSame('task', $entry->subjectType);
        $this->assertSame('0042', $entry->subjectId);
        $this->assertSame('user', $entry->actor->type);
        $this->assertSame('007', $entry->actor->id);
        $this->assertEquals($time, $entry->occurredAt);
        $this->assertSame($actor, $entry->actor);
        $this->assertSame($request, $entry->requestId);
        $this->assertSame($correlation, $entry->correlationId);
        $this->assertSame('op-1', $entry->operationId);
        $this->assertSame('tenant-1', $entry->tenantId);
        $this->assertSame(['context' => ['source' => 'admin_portal']], $entry->metadata);
        $this->assertSame([$status], [...$entry->changes]);
    }

    public function test_missing_context_stays_absent_for_a_background_event(): void
    {
        $entry = new AuditEntry('auth.login', 'session', '24', new DateTimeImmutable('2026-12-08T10:00:00Z'));

        $this->assertNull($entry->actor);
        $this->assertNull($entry->requestId);
        $this->assertNull($entry->correlationId);
        $this->assertNull($entry->operationId);
        $this->assertNull($entry->tenantId);
        $this->assertNull($entry->changes);
        $this->assertSame([], $entry->metadata);
    }

    public function test_audit_entry_is_readonly(): void
    {
        $entry = new AuditEntry('auth.login', 'session', '24', new DateTimeImmutable('2026-12-08T10:00:00Z'));

        $this->expectException(Error::class);
        $entry->metadata['source'] = 'replacement';
    }

    public function test_actor_reference_is_readonly(): void
    {
        $actor = new ActorReference('user', '7');

        $this->expectException(Error::class);
        $actor->id = '8';
    }

    public function test_metadata_rejects_live_objects(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('platform-contracts::exceptions.invalid_audit_snapshot_value');
        new AuditEntry('auth.login', 'session', '24', new DateTimeImmutable('2026-12-08T10:00:00Z'), metadata: [
            'model' => new stdClass,
        ]);
    }

    public function test_changes_reject_live_objects(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FieldChangeCollection([new stdClass]);
    }
}
