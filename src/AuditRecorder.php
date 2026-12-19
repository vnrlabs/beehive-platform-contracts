<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

interface AuditRecorder
{
    /**
     * Append the supplied safe entry. Surface any recording failure to the caller.
     */
    public function record(AuditEntry $entry): void;
}
