<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

interface PermissionContributor
{
    /** @return iterable<PermissionDefinition> */
    public function permissions(): iterable;
}
