<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\FieldChange;
use VnrLabs\Beehive\PlatformContracts\FieldChangeCollection;
use VnrLabs\Beehive\PlatformContracts\FieldValue;

final class FieldChangeTest extends TestCase
{
    public function test_collection_preserves_updates_creation_deletion_and_explicit_null(): void
    {
        $update = new FieldChange('designation', FieldValue::present('Engineer'), FieldValue::present('Senior Engineer'));
        $create = new FieldChange('manager_id', FieldValue::absent(), FieldValue::present(null));
        $delete = new FieldChange('department_id', FieldValue::present(null), FieldValue::absent());
        $changes = new FieldChangeCollection([$update, $create, $delete]);

        $this->assertSame([$update, $create, $delete], [...$changes]);
        $this->assertCount(3, $changes);
        $this->assertSame([
            'field' => 'designation',
            'before' => ['present' => true, 'value' => 'Engineer'],
            'after' => ['present' => true, 'value' => 'Senior Engineer'],
            'masked' => false,
        ], $update->jsonSerialize());
        $this->assertSame(['present' => false], $create->jsonSerialize()['before']);
        $this->assertSame(['present' => true, 'value' => null], $create->jsonSerialize()['after']);
        $this->assertSame(['present' => true, 'value' => null], $delete->jsonSerialize()['before']);
        $this->assertSame(['present' => false], $delete->jsonSerialize()['after']);
    }

    public function test_snapshots_are_immutable_even_with_nested_references(): void
    {
        $level = 3;
        $value = FieldValue::present(['roles' => [['level' => &$level]]]);
        $level = 8;

        $this->assertSame(['roles' => [['level' => 3]]], $value->value);
        $this->expectException(Error::class);
        $value->value['roles'][0]['level'] = 9;
    }

    public function test_publisher_allowlist_preserves_a_genuine_equally_masked_change(): void
    {
        $before = ['email' => 'before@example.com', 'password_hash' => 'excluded'];
        $after = ['email' => 'after@example.com', 'password_hash' => 'also-excluded'];
        $changes = [];

        if ($before['email'] !== $after['email']) {
            $changes[] = new FieldChange('email', FieldValue::present('[masked]'), FieldValue::present('[masked]'), masked: true);
        }

        $encoded = json_encode(new FieldChangeCollection($changes), JSON_THROW_ON_ERROR);
        $this->assertSame('[{"field":"email","before":{"present":true,"value":"[masked]"},"after":{"present":true,"value":"[masked]"},"masked":true}]', $encoded);
    }

    #[DataProvider('invalidChanges')]
    public function test_invalid_changes_are_rejected(Closure $build): void
    {
        $this->expectException(InvalidArgumentException::class);
        $build();
    }

    public static function invalidChanges(): iterable
    {
        yield 'both absent' => [static fn () => new FieldChange('x', FieldValue::absent(), FieldValue::absent())];
        yield 'equal unmasked' => [static fn () => new FieldChange('x', FieldValue::present(1), FieldValue::present(1))];
        yield 'equal map with reordered keys' => [static fn () => new FieldChange('x', FieldValue::present(['a' => 1, 'b' => 2]), FieldValue::present(['b' => 2, 'a' => 1]))];
        yield 'duplicate field' => [static function (): void {
            $change = new FieldChange('x', FieldValue::absent(), FieldValue::present(1));
            new FieldChangeCollection([$change, $change]);
        }];
        yield 'object' => [static fn () => FieldValue::present(['object' => new stdClass])];
        yield 'infinite number' => [static fn () => FieldValue::present(INF)];
    }
}
