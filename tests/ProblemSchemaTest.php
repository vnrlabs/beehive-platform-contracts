<?php

declare(strict_types=1);

use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;
use VnrLabs\Beehive\PlatformContracts\FieldError;
use VnrLabs\Beehive\PlatformContracts\ProblemDetails;
use VnrLabs\Beehive\PlatformContracts\RequestId;

final class ProblemSchemaTest extends TestCase
{
    public function test_validation_errors_preserve_multiple_failures_and_translation_data(): void
    {
        $english = $this->payload();
        $french = $this->payload('Trop long.');
        $this->assertTrue($this->conforms($english));
        $this->assertTrue($this->conforms($french));
        $this->assertSame(['title', 'owner.id'], array_keys(get_object_vars($english->errors)));
        $this->assertSame(['too_long', 'invalid'], array_column($english->errors->title, 'code'));

        $error = $english->errors->title[0];
        $localized = $french->errors->title[0];
        $this->assertSame($error->code, $localized->code);
        $this->assertSame($error->message_key, $localized->message_key);
        $this->assertSame((array) $error->message_params, (array) $localized->message_params);
        $this->assertNotSame($error->message, $localized->message);

        $catalog = ['tasks::validation.max' => 'Maximum :max caractères.'];
        $this->assertSame('Maximum 12 caractères.', strtr($catalog[$error->message_key] ?? $error->message, [
            ':max' => (string) $error->message_params->max,
        ]));
        $this->assertSame('Too long.', ([][$error->message_key] ?? $error->message));
    }

    public function test_schema_rejects_missing_and_malformed_fields(): void
    {
        $ordinary = $this->decode(new ProblemDetails('access.denied', 403, 'Denied', 'access::errors.denied', '/tasks'));
        $this->assertObjectNotHasProperty('errors', $ordinary);
        $this->assertTrue($this->conforms($ordinary));
        $ordinary->errors = $this->payload()->errors;
        $this->assertFalse($this->conforms($ordinary));

        $problem = $this->payload();
        unset($problem->title_key);
        $this->assertFalse($this->conforms($problem));

        $problem = $this->payload();
        $problem->errors->title = $problem->errors->title[0];
        $this->assertFalse($this->conforms($problem));

        $problem = $this->payload();
        unset($problem->errors->title[0]->message_key);
        $this->assertFalse($this->conforms($problem));
    }

    private function conforms(object $data): bool
    {
        $schema = json_decode(file_get_contents(__DIR__.'/../schemas/problem-details.v1.json'), flags: JSON_THROW_ON_ERROR);

        return new Validator()->validate($data, $schema)->isValid();
    }

    private function payload(string $maxMessage = 'Too long.'): object
    {
        return $this->decode(new ProblemDetails(
            ProblemDetails::VALIDATION_FAILED, 422, 'Invalid input', 'tasks::validation.title', '/tasks',
            titleParams: ['fields' => 2],
            requestId: new RequestId('req-42'),
            correlationId: new CorrelationId('corr-42'),
            errors: [
                'title' => [
                    new FieldError('too_long', $maxMessage, 'tasks::validation.max', ['max' => 12]),
                    new FieldError('invalid', 'Use a valid title.', 'tasks::validation.invalid'),
                ],
                'owner.id' => [new FieldError('required', 'Choose an owner.', 'tasks::validation.owner')],
            ],
        ));
    }

    private function decode(ProblemDetails $problem): object
    {
        return json_decode(json_encode($problem, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
    }
}
