<?php

namespace Vrok\SymfonyAddons\Util;

class ArrayUtil
{
    /**
     * This is used to merge arrays with regard to keeping values unique and ignoring numeric keys
     * (also meaning numeric keys are not preserved). Nested, equal arrays on different keys are
     * still kept.
     *
     * Reason:
     * 1) $a + $b goes by keys, if the key is already present in $a, the value from $b is skipped
     * 2) array_merge($a, $b) does not work with multidimensional arrays
     * 3) array_merge_recursive($a, $b) correctly ignores the numeric keys but duplicates equal
     *    values
     * 4) array_replace_recursive goes by keys, if the key is present in $a and $b, the value from
     *    $a is overwritten
     *
     * This function is meant to be used for example with ApiPlatformTestCase::assertDatasetHasKeys,
     * so we can combine different lists of (nested) keys that should be present in a response.
     *
     * @param array<mixed> ...$args 2 or more arrays to merge
     *
     * @return array<mixed>
     */
    public static function mergeValues(array ...$args): array
    {
        $merged = array_merge_recursive(...$args);

        // array_merge_recursive is the closest to what we want to achieve, we just need to
        // deduplicate values. We cannot use array_unique($merged, SORT_REGULAR) as this would also
        // remove equal arrays on different keys, but we want to keep those.
        $deduplicate = static function (array $list) use (&$deduplicate): array {
            $values = [];
            $deduplicated = [];
            foreach ($list as $k => $v) {
                if (\is_array($v)) {
                    $deduplicated[$k] = $deduplicate($v);
                    continue;
                }

                if (isset($values[$v])) {
                    continue;
                }

                $deduplicated[$k] = $v;
                $values[$v] = true;
            }

            return $deduplicated;
        };

        return $deduplicate($merged);
    }

    /**
     * Compares scalars strictly, so 1 and "1" are no duplicates. Objects are duplicates when they are
     * equal, arrays when they have the same keys with duplicate values.
     *
     * @param array<mixed> $array
     */
    public static function hasDuplicates(array $array): bool
    {
        $compounds = [];
        $scalars = [];

        foreach ($array as $value) {
            if (!\is_array($value) && !\is_object($value)) {
                if (\in_array($value, $scalars, true)) {
                    return true;
                }

                $scalars[] = $value;
                continue;
            }

            if (array_any($compounds, static fn (mixed $seen): bool => self::isDuplicate($seen, $value))) {
                return true;
            }

            $compounds[] = $value;
        }

        return false;
    }

    private static function isDuplicate(mixed $a, mixed $b): bool
    {
        if (\is_object($a) && \is_object($b)) {
            return $a == $b;
        }

        if (!\is_array($a) || !\is_array($b)) {
            return $a === $b;
        }

        return \count($a) === \count($b) && array_all(
            $a,
            static fn (mixed $value, int|string $key): bool => \array_key_exists($key, $b)
                && self::isDuplicate($value, $b[$key])
        );
    }
}
