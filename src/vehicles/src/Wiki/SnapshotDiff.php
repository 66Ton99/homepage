<?php

declare(strict_types=1);

namespace App\Wiki;

/**
 * A field-level diff between two snapshots.
 *
 * Computed at render time rather than stored: the snapshots are the record,
 * and a diff derived from them cannot drift out of step with what actually
 * changed.
 */
final readonly class SnapshotDiff
{
    public const string ADDED = 'added';
    public const string REMOVED = 'removed';
    public const string CHANGED = 'changed';

    /**
     * @param list<array{section: string, key: string, kind: string, old: mixed, new: mixed}> $changes
     * @param int                                                                             $unchanged how many keys were identical, so the view can say what it collapsed
     */
    private function __construct(public array $changes, public int $unchanged)
    {
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     */
    public static function between(array $old, array $new): self
    {
        $changes = [];
        $unchanged = 0;

        foreach (['vehicle', 'variants', 'translations', 'values'] as $section) {
            $before = \is_array($old[$section] ?? null) ? $old[$section] : [];
            $after = \is_array($new[$section] ?? null) ? $new[$section] : [];

            foreach (self::keys($before, $after) as $key) {
                $a = $before[$key] ?? null;
                $b = $after[$key] ?? null;

                if (\is_array($a) && \is_array($b) ? VehicleSnapshot::equal($a, $b) : $a === $b) {
                    ++$unchanged;
                    continue;
                }

                $changes[] = [
                    'section' => $section,
                    'key' => $key,
                    'kind' => match (true) {
                        !\array_key_exists($key, $before) => self::ADDED,
                        !\array_key_exists($key, $after) => self::REMOVED,
                        default => self::CHANGED,
                    },
                    'old' => $a,
                    'new' => $b,
                ];
            }
        }

        return new self($changes, $unchanged);
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return list<string>
     */
    private static function keys(array $before, array $after): array
    {
        $keys = array_unique([...array_keys($before), ...array_keys($after)]);
        sort($keys);

        return $keys;
    }

    public function isEmpty(): bool
    {
        return [] === $this->changes;
    }

    /** @return list<array{section: string, key: string, kind: string, old: mixed, new: mixed}> */
    public function section(string $section): array
    {
        return array_values(array_filter(
            $this->changes,
            static fn (array $c): bool => $c['section'] === $section,
        ));
    }
}
