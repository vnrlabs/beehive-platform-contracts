<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

interface DescribesFailure
{
    public function failureInformation(): FailureInformation;
}
