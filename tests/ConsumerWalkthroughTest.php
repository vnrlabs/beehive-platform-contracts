<?php

declare(strict_types=1);

use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

final class ConsumerWalkthroughTest extends TestCase
{
    public function test_both_walkthrough_problems_conform_to_the_shared_schema(): void
    {
        $payloads = require __DIR__.'/../examples/consumer-walkthrough.php';
        $schema = json_decode(file_get_contents(__DIR__.'/../schemas/problem-details.v1.json'), flags: JSON_THROW_ON_ERROR);
        $validator = new Validator;

        $this->assertCount(2, $payloads);
        foreach ($payloads as $payload) {
            $this->assertTrue($validator->validate($payload, $schema)->isValid());
        }
    }
}
