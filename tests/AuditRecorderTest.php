<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;
use VnrLabs\Beehive\PlatformContracts\FieldChange;
use VnrLabs\Beehive\PlatformContracts\FieldChangeCollection;
use VnrLabs\Beehive\PlatformContracts\FieldValue;

final class AuditRecorderTest extends TestCase
{
    public function test_the_same_domain_caller_works_with_two_recorders(): void
    {
        $time = new DateTimeImmutable('2026-12-08T10:00:00Z');
        $change = new FieldChange('status', FieldValue::present('open'), FieldValue::present('completed'));
        $entry = new AuditEntry('tasks.completed', 'task', '42', $time, changes: new FieldChangeCollection([$change]));

        $first = new class implements AuditRecorder
        {
            public array $entries = [];

            public function record(AuditEntry $entry): void
            {
                $this->entries[] = $entry;
            }
        };
        $second = new class implements AuditRecorder
        {
            public ?AuditEntry $latest = null;

            public function record(AuditEntry $entry): void
            {
                $this->latest = $entry;
            }
        };

        $publish = static fn (AuditRecorder $recorder) => $recorder->record($entry);
        $publish($first);
        $publish($second);

        $this->assertSame([$entry], $first->entries);
        $this->assertSame($entry, $second->latest);
        $this->assertSame([$change], [...$second->latest->changes]);
        $this->assertSame(['record'], get_class_methods(AuditRecorder::class));
    }

    public function test_recording_failure_reaches_the_caller(): void
    {
        $failure = new RuntimeException('Recorder unavailable');
        $recorder = new class($failure) implements AuditRecorder
        {
            public function __construct(private RuntimeException $failure) {}

            public function record(AuditEntry $entry): void
            {
                throw $this->failure;
            }
        };
        $entry = new AuditEntry('auth.login', 'session', '24', new DateTimeImmutable('2026-12-08T10:00:00Z'));

        try {
            $recorder->record($entry);
            $this->fail('Expected the recording failure to reach the caller.');
        } catch (RuntimeException $exception) {
            $this->assertSame($failure, $exception);
        }
    }
}
