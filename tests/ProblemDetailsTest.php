<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;
use VnrLabs\Beehive\PlatformContracts\ProblemDetails;
use VnrLabs\Beehive\PlatformContracts\RequestId;

final class ProblemDetailsTest extends TestCase
{
    public function test_machine_fields_stay_stable_across_languages(): void
    {
        $english = new ProblemDetails('access.denied', 403, 'Access denied', 'access::errors.denied', '/tasks');
        $french = new ProblemDetails('access.denied', 403, 'Accès refusé', 'access::errors.denied', '/tasks');

        $expected = [
            'type' => 'urn:beehive:problem:access.denied',
            'title' => 'Access denied',
            'title_key' => 'access::errors.denied',
            'status' => 403,
            'code' => 'access.denied',
            'instance' => '/tasks',
        ];

        $this->assertSame($expected, json_decode(json_encode($english, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(array_replace($expected, ['title' => 'Accès refusé']), $french->jsonSerialize());
    }

    public function test_clients_can_translate_or_display_readable_fallback(): void
    {
        $problem = new ProblemDetails(
            'access.denied', 403, 'Access denied', 'access::errors.denied', '/tasks',
            detail: 'Only 2 projects are allowed.',
            detailKey: 'access::errors.project_limit',
            detailParams: ['max' => 2],
            requestId: new RequestId('req-A1'),
            correlationId: new CorrelationId('corr-1'),
        );
        $payload = $problem->jsonSerialize();

        $catalog = ['access::errors.project_limit' => 'Maximum :max projets.'];
        $translated = strtr($catalog[$payload['detail_key']] ?? $payload['detail'], [':max' => (string) $payload['detail_params']['max']]);
        $this->assertSame('Maximum 2 projets.', $translated);
        $this->assertSame('access::errors.project_limit', $payload['detail_key']);
        $this->assertSame('Only 2 projects are allowed.', $payload['detail']);
        $this->assertSame('Access denied', $catalog[$payload['title_key']] ?? $payload['title']);
        $this->assertSame('req-A1', $payload['request_id']);
        $this->assertSame('corr-1', $payload['correlation_id']);
    }

    public function test_safe_parameters_are_snapshotted_and_detail_can_be_omitted(): void
    {
        $input = ['max' => 2, 'token' => 'private-token'];
        $approved = ['max' => &$input['max']];
        $problem = new ProblemDetails(
            'access.denied', 403, 'Access denied', 'access::errors.denied', '/tasks',
            titleParams: $approved,
        );
        $input['max'] = 9;
        $payload = $problem->jsonSerialize();

        $this->assertSame(['max' => 2], $payload['title_params']);
        $this->assertStringNotContainsString('private-token', json_encode($problem, JSON_THROW_ON_ERROR));
        foreach (['detail', 'detail_key', 'detail_params', 'request_id', 'correlation_id'] as $field) {
            $this->assertArrayNotHasKey($field, $payload);
        }

        $this->expectException(Error::class);
        $problem->title = 'Replacement';
    }
}
