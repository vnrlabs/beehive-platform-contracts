<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use Closure;
use InvalidArgumentException;

final readonly class PermissionCatalog
{
    /** @var list<mixed>|Closure(): iterable */
    private array|Closure $contributors;

    /** @param iterable<PermissionContributor>|Closure(): iterable<PermissionContributor> $contributors */
    public function __construct(iterable|Closure $contributors)
    {
        $this->contributors = $contributors instanceof Closure ? $contributors : iterator_to_array($contributors, preserve_keys: false);
    }

    /** @return array<string, PermissionDefinition> */
    public function discover(): array
    {
        $contributors = $this->contributors instanceof Closure ? ($this->contributors)() : $this->contributors;
        if (! is_iterable($contributors)) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_permission_contributors');
        }

        $definitions = [];
        foreach ($contributors as $contributor) {
            if (! $contributor instanceof PermissionContributor) {
                throw new InvalidArgumentException('platform-contracts::exceptions.invalid_permission_contributor');
            }

            foreach ($contributor->permissions() as $definition) {
                if (! $definition instanceof PermissionDefinition) {
                    throw new InvalidArgumentException('platform-contracts::exceptions.invalid_permission_definition');
                }
                $owner = $definition->packageName === null ? null : new PackageIdentity($definition->packageName);
                PermissionDefinitionRules::validate($definition, $owner);

                if (isset($definitions[$definition->abilityKey])) {
                    throw new InvalidArgumentException('platform-contracts::exceptions.duplicate_permission_definition');
                }
                $definitions[$definition->abilityKey] = $definition;
            }
        }

        ksort($definitions, SORT_STRING);

        return $definitions;
    }

    /** @return array<string, PermissionDefinition> */
    public function auditReadPermissions(): array
    {
        return array_filter($this->discover(), static fn (PermissionDefinition $definition): bool => $definition->isAuditRead);
    }
}
