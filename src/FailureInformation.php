<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;

final readonly class FailureInformation
{
    /** @var array<string, bool|float|int|string|null> */
    public array $titleParameters;

    /** @var array<string, bool|float|int|string|null> */
    public array $detailParameters;

    public function __construct(
        public string $code,
        public string $titleKey,
        array $titleParameters = [],
        public ?string $detailKey = null,
        array $detailParameters = [],
    ) {
        $keyPattern = '/\A[a-zA-Z][a-zA-Z0-9_-]*::[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)+\z/';
        if (! preg_match('/\A[a-z][a-z0-9_-]*(?:\.[a-z0-9_-]+)*\z/', $code)
            || $code === ProblemDetails::VALIDATION_FAILED || ! preg_match($keyPattern, $titleKey)
            || ($detailKey !== null && ! preg_match($keyPattern, $detailKey))
            || ($detailKey === null && $detailParameters !== [])) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_failure_information');
        }

        $this->titleParameters = ProblemParameters::snapshot($titleParameters);
        $this->detailParameters = ProblemParameters::snapshot($detailParameters);
    }
}
