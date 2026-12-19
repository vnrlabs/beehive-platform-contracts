<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\PackageIdentity;
use VnrLabs\Beehive\PlatformContracts\PermissionDefinition;
use VnrLabs\Beehive\PlatformContracts\PermissionDefinitionFactory;

final class PermissionDefinitionFactoryTest extends TestCase
{
    public function test_legacy_definitions_keep_their_fields_and_default_metadata(): void
    {
        $positional = new PermissionDefinition('task-board.task.read', 'task-board::permissions.read', 'task-board::permissions.tasks');
        $named = new PermissionDefinition(
            abilityKey: 'task-board.task.read',
            translationKey: 'task-board::permissions.read',
            groupKey: 'task-board::permissions.tasks',
        );

        self::assertEquals($positional, $named);
        self::assertSame('task-board.task.read', $named->abilityKey);
        self::assertNull($named->packageName);
        self::assertFalse($named->isAuditRead);
    }

    public function test_factories_attribute_generated_keys_and_existing_constants(): void
    {
        $tasks = new PermissionDefinitionFactory(new PackageIdentity('example/task-board'));
        $identity = new PermissionDefinitionFactory(new PackageIdentity('partner/identity'));
        $read = $tasks->create('task', 'read', 'tasks::permissions.read', 'tasks::permissions.group');
        $login = $identity->fromAbilityKey('identity.session.sign-in', 'identity::permissions.sign_in');

        self::assertEquals($read, $tasks->fromAbilityKey('task-board.task.read', 'tasks::permissions.read', 'tasks::permissions.group'));
        self::assertSame('example/task-board', $read->packageName);
        self::assertSame('tasks::permissions.group', $read->groupKey);
        self::assertSame('partner/identity', $login->packageName);
        self::assertSame('identity.session.sign-in', $login->abilityKey);
        self::assertFalse($login->isAuditRead);

        $this->expectException(Error::class);
        $login->packageName = 'example/task-board';
    }

    public function test_only_explicit_audit_read_factory_calls_mark_definitions(): void
    {
        $tasks = new PermissionDefinitionFactory(new PackageIdentity('example/task-board'));
        $identity = new PermissionDefinitionFactory(new PackageIdentity('partner/identity'));
        $taskAudit = $tasks->auditRead();
        $identityAudit = $identity->auditRead('identity::permissions.audit_read', 'identity::permissions.audit_group');
        $ordinary = $tasks->create('audit', 'read', 'tasks::permissions.audit_report');

        self::assertSame('task-board.audit.read', $taskAudit->abilityKey);
        self::assertSame('example/task-board', $taskAudit->packageName);
        self::assertSame('platform-contracts::permissions.audit_read', $taskAudit->translationKey);
        self::assertSame('platform-contracts::permissions.audit_group', $taskAudit->groupKey);
        self::assertTrue($taskAudit->isAuditRead);
        self::assertSame('identity.audit.read', $identityAudit->abilityKey);
        self::assertSame('partner/identity', $identityAudit->packageName);
        self::assertSame('identity::permissions.audit_read', $identityAudit->translationKey);
        self::assertSame('identity::permissions.audit_group', $identityAudit->groupKey);
        self::assertTrue($identityAudit->isAuditRead);
        self::assertSame($taskAudit->abilityKey, $ordinary->abilityKey);
        self::assertFalse($ordinary->isAuditRead);
    }

    #[DataProvider('invalidDefinitions')]
    public function test_invalid_owned_definitions_are_rejected(string $key, string $label, ?string $group, string $message): void
    {
        $factory = new PermissionDefinitionFactory(new PackageIdentity('example/task-board'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('platform-contracts::exceptions.'.$message);

        $factory->fromAbilityKey($key, $label, $group);
    }

    public static function invalidDefinitions(): array
    {
        return [
            'wrong owner' => ['task-board-other.task.read', 'label', null, 'invalid_permission_owner'],
            'invalid resource' => ['task-board.my_task.read', 'label', null, 'invalid_permission_definition'],
            'extra segment' => ['task-board.task.find.read', 'label', null, 'invalid_permission_definition'],
            'too long' => ['task-board.task.'.str_repeat('a', 240), 'label', null, 'invalid_permission_definition'],
            'blank label' => ['task-board.task.read', ' ', null, 'invalid_permission_definition'],
            'blank group' => ['task-board.task.read', 'label', ' ', 'invalid_permission_definition'],
        ];
    }
}
