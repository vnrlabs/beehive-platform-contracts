<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;

/** @internal */
final class PermissionDefinitionRules
{
    public static function validate(PermissionDefinition $definition, ?PackageIdentity $owner): void
    {
        if (strlen($definition->abilityKey) > 255
            || ! preg_match('/\A[a-z][a-z0-9]*(?:-[a-z0-9]+)*(?:\.[a-z][a-z0-9]*(?:-[a-z0-9]+)*){2}\z/', $definition->abilityKey)
            || trim($definition->translationKey) === ''
            || ($definition->groupKey !== null && trim($definition->groupKey) === '')) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_permission_definition');
        }

        if ($owner !== null && ! str_starts_with($definition->abilityKey, $owner->shortName.'.')) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_permission_owner');
        }

        if ($definition->isAuditRead && ($owner === null || $definition->abilityKey !== $owner->shortName.'.audit.read')) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_audit_read_permission');
        }
    }
}
