<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\PermissionContributor;
use VnrLabs\Beehive\PlatformContracts\PermissionDefinition;

final class PermissionContributorTest extends TestCase
{
    public function test_independent_contributors_may_return_arrays_generators_or_no_permissions(): void
    {
        $grouped = new PermissionDefinition('sample_tasks.read', 'sample-tasks::permissions.read', 'sample_tasks');
        $ungrouped = new PermissionDefinition('reports.view', 'reports::permissions.view');

        $arrayContributor = new class($grouped) implements PermissionContributor
        {
            public function __construct(private PermissionDefinition $definition) {}

            public function permissions(): iterable
            {
                return [$this->definition];
            }
        };
        $generatorContributor = new class($ungrouped) implements PermissionContributor
        {
            public function __construct(private PermissionDefinition $definition) {}

            public function permissions(): iterable
            {
                yield $this->definition;
            }
        };
        $emptyContributor = new class implements PermissionContributor
        {
            public function permissions(): iterable
            {
                return [];
            }
        };

        $this->assertSame([$grouped], [...$arrayContributor->permissions()]);
        $this->assertSame([$ungrouped], [...$generatorContributor->permissions()]);
        $this->assertSame([], [...$emptyContributor->permissions()]);
        $this->assertSame('sample_tasks.read', $grouped->abilityKey);
        $this->assertSame('sample-tasks::permissions.read', $grouped->translationKey);
        $this->assertSame('sample_tasks', $grouped->groupKey);
        $this->assertNull($ungrouped->groupKey);

        $this->expectException(Error::class);
        $grouped->abilityKey = 'sample_tasks.edit';
    }
}
