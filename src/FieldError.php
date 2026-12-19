<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;
use JsonSerializable;

final readonly class FieldError implements JsonSerializable
{
    private array $messageParams;

    public function __construct(
        public string $code,
        public string $message,
        public string $messageKey,
        array $messageParams = [],
    ) {
        if ($code === '' || $message === '' || $messageKey === '') {
            throw new InvalidArgumentException('platform-contracts::exceptions.missing_field_error_fields');
        }

        $this->messageParams = ProblemParameters::snapshot($messageParams);
    }

    public function jsonSerialize(): array
    {
        $error = ['code' => $this->code, 'message' => $this->message, 'message_key' => $this->messageKey];
        if ($this->messageParams !== []) {
            $error['message_params'] = $this->messageParams;
        }

        return $error;
    }
}
