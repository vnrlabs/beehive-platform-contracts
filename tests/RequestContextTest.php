<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;
use VnrLabs\Beehive\PlatformContracts\RequestContext;
use VnrLabs\Beehive\PlatformContracts\RequestId;

final class RequestContextTest extends TestCase
{
    #[DataProvider('identifiers')]
    public function test_identifiers_preserve_the_supplied_value_and_are_immutable(
        RequestId|CorrelationId $id,
        string $value,
    ): void {
        $this->assertSame($value, $id->value);

        try {
            $id->value = 'replacement';
            $this->fail('Expected the ID value to be read-only.');
        } catch (Error) {
            $this->assertSame($value, $id->value);
        }
    }

    public static function identifiers(): iterable
    {
        yield 'request' => [new RequestId('req-A1'), 'req-A1'];
        yield 'correlation' => [new CorrelationId('corr-demo-42'), 'corr-demo-42'];
    }

    public function test_independent_requests_and_background_work_share_correlation(): void
    {
        $first = new RequestId('req-A1');
        $second = new RequestId('req-B1');
        $correlation = new CorrelationId('corr-demo-42');

        $serviceA = $this->context($first, $correlation);
        $serviceB = $this->context($second, $correlation);
        $job = $this->context(null, $correlation);
        $unscoped = $this->context(null, null);
        $requestOnly = $this->context($first, null);

        $this->assertSame($first, $serviceA->requestId());
        $this->assertSame($second, $serviceB->requestId());
        $this->assertNotSame($serviceA->requestId()->value, $serviceB->requestId()->value);
        $this->assertSame($correlation, $serviceA->correlationId());
        $this->assertSame($correlation, $serviceB->correlationId());
        $this->assertSame($correlation, $job->correlationId());
        $this->assertNull($job->requestId());
        $this->assertNull($unscoped->requestId());
        $this->assertNull($unscoped->correlationId());
        $this->assertSame($first, $requestOnly->requestId());
        $this->assertNull($requestOnly->correlationId());
    }

    private function context(?RequestId $request, ?CorrelationId $correlation): RequestContext
    {
        return new readonly class($request, $correlation) implements RequestContext
        {
            public function __construct(
                private ?RequestId $request,
                private ?CorrelationId $correlation,
            ) {}

            public function requestId(): ?RequestId
            {
                return $this->request;
            }

            public function correlationId(): ?CorrelationId
            {
                return $this->correlation;
            }
        };
    }
}
