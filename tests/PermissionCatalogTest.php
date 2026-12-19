<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\PackageIdentity;
use VnrLabs\Beehive\PlatformContracts\PermissionCatalog;
use VnrLabs\Beehive\PlatformContracts\PermissionContributor;
use VnrLabs\Beehive\PlatformContracts\PermissionDefinition;
use VnrLabs\Beehive\PlatformContracts\PermissionDefinitionFactory;

final class PermissionCatalogTest extends TestCase
{
    public function test_catalogue_retains_legacy_and_owned_definitions_and_selects_only_explicit_audit_reads(): void
    {
        $tasks = new PermissionDefinitionFactory(new PackageIdentity('example/task-board'));
        $identity = new PermissionDefinitionFactory(new PackageIdentity('partner/identity'));
        $taskAudit = $tasks->auditRead();
        $identityAudit = $identity->create('audit', 'read', 'identity::permissions.audit_report');
        $taskRead = $tasks->create('task', 'read', 'tasks::permissions.read', 'tasks::permissions.group');
        $legacy = new PermissionDefinition('archive.audit.read', 'archive::permissions.read');

        $catalogue = new PermissionCatalog((static function () use ($taskRead, $taskAudit, $legacy, $identityAudit): iterable {
            yield self::contributor($taskRead, $taskAudit);
            yield self::contributor($legacy, $identityAudit);
        })());

        self::assertSame([
            'archive.audit.read' => $legacy,
            'identity.audit.read' => $identityAudit,
            'task-board.audit.read' => $taskAudit,
            'task-board.task.read' => $taskRead,
        ], $catalogue->discover());
        self::assertNull($legacy->packageName);
        self::assertSame('example/task-board', $taskAudit->packageName);
        self::assertSame(['task-board.audit.read' => $taskAudit], $catalogue->auditReadPermissions());
    }

    public function test_lazy_catalogue_resolves_current_sources_on_every_read(): void
    {
        $auditRead = new PermissionDefinitionFactory(new PackageIdentity('example/tasks'))->auditRead();
        $contributors = [self::contributor($auditRead)];
        $calls = 0;
        $catalogue = new PermissionCatalog(static function () use (&$contributors, &$calls): iterable {
            $calls++;

            yield from $contributors;
        });

        self::assertSame(0, $calls);
        self::assertSame(['tasks.audit.read' => $auditRead], $catalogue->auditReadPermissions());
        $new = new PermissionDefinition('tasks.task.read', 'tasks::permissions.read');
        $contributors = [self::contributor($new)];
        self::assertSame(['tasks.task.read' => $new], $catalogue->discover());
        self::assertSame([], $catalogue->auditReadPermissions());
        self::assertSame(3, $calls);
    }

    public function test_duplicate_keys_from_separate_vendors_are_rejected(): void
    {
        $first = new PermissionDefinitionFactory(new PackageIdentity('example/tasks'))->auditRead();
        $second = new PermissionDefinitionFactory(new PackageIdentity('partner/tasks'))->auditRead();
        $catalogue = new PermissionCatalog([self::contributor($first), self::contributor($second)]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('platform-contracts::exceptions.duplicate_permission_definition');

        $catalogue->discover();
    }

    #[DataProvider('invalidPermissions')]
    public function test_audit_discovery_validates_the_entire_catalogue(mixed $invalid, string $key): void
    {
        $valid = new PermissionDefinitionFactory(new PackageIdentity('example/tasks'))->auditRead();
        $catalogue = new PermissionCatalog([self::contributor($valid, $invalid)]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('platform-contracts::exceptions.'.$key);

        $catalogue->auditReadPermissions();
    }

    public static function invalidPermissions(): array
    {
        return [
            'wrong type' => ['tasks.task.read', 'invalid_permission_definition'],
            'malformed ability' => [new PermissionDefinition('tasks.task_read', 'read'), 'invalid_permission_definition'],
            'blank label' => [new PermissionDefinition('tasks.task.read', ''), 'invalid_permission_definition'],
            'blank group' => [new PermissionDefinition('tasks.task.read', 'read', ' '), 'invalid_permission_definition'],
            'invalid publisher name' => [new PermissionDefinition('tasks.task.read', 'read', packageName: 'tasks'), 'invalid_package_name'],
            'contradictory owner' => [new PermissionDefinition('tasks.task.read', 'read', packageName: 'example/reports'), 'invalid_permission_owner'],
            'unowned audit marker' => [new PermissionDefinition('reports.audit.read', 'read', isAuditRead: true), 'invalid_audit_read_permission'],
            'wrong key for audit marker' => [new PermissionDefinition('tasks.task.read', 'read', packageName: 'example/tasks', isAuditRead: true), 'invalid_audit_read_permission'],
        ];
    }

    #[DataProvider('invalidContributors')]
    public function test_catalogue_rejects_invalid_contributor_sources(Closure|array $source, string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('platform-contracts::exceptions.'.$key);

        new PermissionCatalog($source)->discover();
    }

    public static function invalidContributors(): array
    {
        return [
            'invalid contributor' => [[new stdClass], 'invalid_permission_contributor'],
            'invalid lazy source' => [static fn (): int => 0, 'invalid_permission_contributors'],
        ];
    }

    private static function contributor(mixed ...$definitions): PermissionContributor
    {
        return new class($definitions) implements PermissionContributor
        {
            public function __construct(private readonly array $definitions) {}

            public function permissions(): iterable
            {
                yield from $this->definitions;
            }
        };
    }
}
