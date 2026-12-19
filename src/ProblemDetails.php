<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ProblemDetails implements JsonSerializable
{
    public const string VALIDATION_FAILED = 'validation.failed';

    public string $type;

    /** @var array<array-key, non-empty-list<FieldError>> */
    private array $errors;

    public ?string $detailKey;

    /** @var array<string, bool|float|int|string|null> */
    private array $titleParams;

    /** @var array<string, bool|float|int|string|null> */
    private array $detailParams;

    /**
     * @param  array<string, bool|float|int|string|null>  $titleParams
     * @param  array<string, bool|float|int|string|null>  $detailParams
     * @param  array<array-key, non-empty-list<FieldError>>  $errors
     */
    public function __construct(
        public string $code,
        public int $status,
        public string $title,
        public string $titleKey,
        public string $instance,
        array $titleParams = [],
        public ?string $detail = null,
        ?string $detailKey = null,
        array $detailParams = [],
        public ?RequestId $requestId = null,
        public ?CorrelationId $correlationId = null,
        array $errors = [],
    ) {
        if (! preg_match('/\A[a-z][a-z0-9_-]*(?:\.[a-z0-9_-]+)*\z/', $code)) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_problem_code');
        }

        if ($status < 400 || $status > 599) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_problem_status');
        }

        if ($title === '' || $titleKey === '' || $instance === '' || ($detail !== null && ($detailKey === null || $detailKey === ''))) {
            throw new InvalidArgumentException('platform-contracts::exceptions.missing_problem_fields');
        }

        if (($code === self::VALIDATION_FAILED) !== ($errors !== [])) {
            throw new InvalidArgumentException('platform-contracts::exceptions.invalid_problem_field_errors');
        }

        $this->errors = self::snapshotErrors($errors);
        $this->type = 'urn:beehive:problem:'.$code;
        $this->titleParams = ProblemParameters::snapshot($titleParams);
        $this->detailKey = $detail === null ? null : $detailKey;
        $this->detailParams = $detail === null ? [] : ProblemParameters::snapshot($detailParams);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $problem = [
            'type' => $this->type,
            'title' => $this->title,
            'title_key' => $this->titleKey,
            'status' => $this->status,
            'code' => $this->code,
            'instance' => $this->instance,
        ];

        if ($this->titleParams !== []) {
            $problem['title_params'] = $this->titleParams;
        }

        if ($this->detail !== null) {
            $problem['detail'] = $this->detail;
            $problem['detail_key'] = $this->detailKey;
            if ($this->detailParams !== []) {
                $problem['detail_params'] = $this->detailParams;
            }
        }

        if ($this->requestId !== null) {
            $problem['request_id'] = $this->requestId->value;
        }

        if ($this->correlationId !== null) {
            $problem['correlation_id'] = $this->correlationId->value;
        }

        if ($this->errors !== []) {
            $problem['errors'] = (object) array_map(
                static fn (array $errors): array => array_map(static fn (FieldError $error): array => $error->jsonSerialize(), $errors),
                $this->errors,
            );
        }

        return $problem;
    }

    /** @return array<array-key, non-empty-list<FieldError>> */
    private static function snapshotErrors(array $errors): array
    {
        $snapshot = [];
        foreach ($errors as $path => $failures) {
            if ($path === '' || ! is_array($failures) || ! array_is_list($failures) || $failures === []) {
                throw new InvalidArgumentException('platform-contracts::exceptions.invalid_field_error_list');
            }

            foreach ($failures as $failure) {
                if (! $failure instanceof FieldError) {
                    throw new InvalidArgumentException('platform-contracts::exceptions.invalid_field_error_type');
                }

                $snapshot[$path][] = $failure;
            }
        }

        return $snapshot;
    }
}
