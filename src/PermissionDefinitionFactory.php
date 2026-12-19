<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

final readonly class PermissionDefinitionFactory
{
    public function __construct(private PackageIdentity $identity) {}

    public function create(string $resource, string $operation, string $translationKey, ?string $groupKey = null): PermissionDefinition
    {
        return $this->fromAbilityKey($this->identity->shortName.'.'.$resource.'.'.$operation, $translationKey, $groupKey);
    }

    public function fromAbilityKey(string $abilityKey, string $translationKey, ?string $groupKey = null): PermissionDefinition
    {
        $definition = new PermissionDefinition($abilityKey, $translationKey, $groupKey, $this->identity->fullName);
        PermissionDefinitionRules::validate($definition, $this->identity);

        return $definition;
    }

    public function auditRead(
        string $translationKey = 'platform-contracts::permissions.audit_read',
        string $groupKey = 'platform-contracts::permissions.audit_group',
    ): PermissionDefinition {
        $definition = new PermissionDefinition(
            $this->identity->shortName.'.audit.read',
            $translationKey,
            $groupKey,
            $this->identity->fullName,
            isAuditRead: true,
        );
        PermissionDefinitionRules::validate($definition, $this->identity);

        return $definition;
    }
}
