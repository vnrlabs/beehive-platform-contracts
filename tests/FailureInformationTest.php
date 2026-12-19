<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\DescribesFailure;
use VnrLabs\Beehive\PlatformContracts\FailureInformation;

final class FailureInformationTest extends TestCase
{
    public function test_domain_metadata_is_independent_from_exception_diagnostics(): void
    {
        $limit = 12;
        $information = new FailureInformation('tasks.limit', 'tasks::errors.limit', ['max' => &$limit]);
        $limit = 44;
        $failure = new class($information) extends RuntimeException implements DescribesFailure
        {
            public function __construct(private readonly FailureInformation $information)
            {
                parent::__construct('private diagnostic', previous: new LogicException('private cause'));
            }

            public function failureInformation(): FailureInformation
            {
                return $this->information;
            }
        };

        $this->assertSame('tasks.limit', $failure->failureInformation()->code);
        $this->assertSame('tasks::errors.limit', $failure->failureInformation()->titleKey);
        $this->assertSame(['max' => 12], $failure->failureInformation()->titleParameters);
        $this->assertStringNotContainsString('private', json_encode($failure->failureInformation(), JSON_THROW_ON_ERROR));
    }

    #[DataProvider('invalidMetadata')]
    public function test_invalid_metadata_is_rejected(string $code, string $key, array $parameters): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FailureInformation($code, $key, $parameters);
    }

    public static function invalidMetadata(): iterable
    {
        yield ['not valid', 'tasks::errors.limit', []];
        yield ['tasks.limit', 'Plain English', []];
        yield ['tasks.limit', 'tasks::errors.limit', ['secret' => new stdClass]];
    }
}
