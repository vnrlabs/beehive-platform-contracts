<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformContracts;

use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/** @implements IteratorAggregate<int, FieldChange> */
final readonly class FieldChangeCollection implements Countable, IteratorAggregate, JsonSerializable
{
    /** @var list<FieldChange> */
    private array $changes;

    /** @param iterable<FieldChange> $changes */
    public function __construct(iterable $changes = [])
    {
        $items = [];
        $fields = [];
        foreach ($changes as $change) {
            if (! $change instanceof FieldChange) {
                throw new InvalidArgumentException('platform-contracts::exceptions.invalid_field_change_type');
            }

            if (isset($fields[$change->field])) {
                throw new InvalidArgumentException('platform-contracts::exceptions.duplicate_field_change');
            }

            $fields[$change->field] = true;
            $items[] = $change;
        }

        $this->changes = $items;
    }

    public function count(): int
    {
        return count($this->changes);
    }

    public function getIterator(): Traversable
    {
        yield from $this->changes;
    }

    public function jsonSerialize(): array
    {
        return array_map(static fn (FieldChange $change): array => $change->jsonSerialize(), $this->changes);
    }
}
