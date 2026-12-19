<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

interface PrincipalContext
{
    public function principal(): ?PrincipalUser;
}
