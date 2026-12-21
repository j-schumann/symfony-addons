<?php

namespace Vrok\SymfonyAddons\Tests\Util;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;
use Vrok\SymfonyAddons\Util\ArrayUtil;

/**
 * The tests don't use assertSame or assertArraySubset as the indexes change and only matter for
 * nested arrays. They check that the expected values exist and that there are no more entries.
 */
final class ArrayUtilTest extends TestCase
{
    private const array A = ['a', 'b', 's' => ['d', 'e']];
    private const array B = ['b', 'c', 's' => ['e', 'f']];
    private const array C = [1 => '1', 'k' => 'v', 'a' => ['g']];

    public function testMergeValuesKeepsAllValues(): void
    {
        $result = ArrayUtil::mergeValues(self::A, self::B);

        self::assertCount(4, $result);

        foreach (['a', 'b', 'c'] as $value) {
            self::assertContains($value, $result);
        }

        self::assertArrayHasKey('s', $result);
        self::assertCount(3, $result['s']);

        foreach (['d', 'e', 'f'] as $value) {
            self::assertContains($value, $result['s']);
        }
    }

    public function testMergeValuesWith3Arrays(): void
    {
        $result = ArrayUtil::mergeValues(self::A, self::B, self::C);

        self::assertCount(7, $result);

        foreach (['a', 'b', 'c', '1', 'v'] as $value) {
            self::assertContains($value, $result);
        }

        self::assertArrayHasKey('s', $result);
        self::assertCount(3, $result['s']);

        foreach (['d', 'e', 'f'] as $value) {
            self::assertContains($value, $result['s']);
        }

        self::assertArrayHasKey('a', $result);
        self::assertCount(1, $result['a']);
        self::assertContains('g', $result['a']);
    }

    public function testMergeValuesWithEqualNestedArraysOnDifferentKeys(): void
    {
        $result = ArrayUtil::mergeValues(
            ['key1' => self::A],
            [0 => self::A]
        );

        foreach (['key1', 0] as $key) {
            self::assertArrayHasKey($key, $result);
            self::assertSame(self::A, $result[$key]);
        }

        $result2 = ArrayUtil::mergeValues(
            ['key1' => ['a' => self::A]],
            ['key1' => ['a' => self::A, 'b' => self::A]],
        );

        self::assertArrayHasKey('key1', $result2);
        self::assertArrayHasKey('a', $result2['key1']);
        self::assertSame(self::A, $result2['key1']['a']);
        self::assertArrayHasKey('b', $result2['key1']);
        self::assertSame(self::A, $result2['key1']['b']);
    }

    public function testMergeValuesExpectsArrayAsFirstParam(): void
    {
        $this->expectException(\TypeError::class);
        ArrayUtil::mergeValues('a', self::B, self::C);
    }

    public function testMergeValuesExpectsArrayAsSecondParam(): void
    {
        $this->expectException(\TypeError::class);
        ArrayUtil::mergeValues(self::B, 'a', self::C);
    }

    /**
     * @param \DateTimeImmutable[]|string[][]|string[]|int[] $value
     */
    #[DataProvider('provideNonDuplicates')]
    public function testHasDuplicatesWithoutDuplicates(array $value): void
    {
        self::assertFalse(ArrayUtil::hasDuplicates($value));
    }

    /**
     * @param \DateTimeImmutable[]|string[][]|string[]|int[] $value
     */
    #[DataProvider('provideDuplicates')]
    public function testHasDuplicates(array $value): void
    {
        self::assertTrue(ArrayUtil::hasDuplicates($value));
    }

    public function testHasDuplicatesExpectsArrayAsFirstParam(): void
    {
        $this->expectException(\TypeError::class);
        ArrayUtil::hasDuplicates('a');
    }

    /**
     * @return \Iterator<array{list<mixed>}>
     */
    public static function provideNonDuplicates(): \Iterator
    {
        yield [['a', 1, 'b']];
        yield [[new DatePoint('2026-01-01 10:00:00'), new DatePoint('2026-01-01 10:00:01')]];
        yield [[['a'], ['b']]];
        yield [[[1 => 'a'], [2 => 'a']]];
        yield [['a', 1, '1']];
        yield [['000001', '0000001']];
        yield [['1e3', '1000']];
        yield [[['1e3'], ['1000']]];
        yield [[null, false, 0, '']];
    }

    /**
     * @return \Iterator<array{list<mixed>}>
     */
    public static function provideDuplicates(): \Iterator
    {
        $dt = new DatePoint('2026-01-01 10:00:00');
        yield [['a', 1, 'a']];
        yield [[1, 'a', 1]];
        yield [[['a'], ['a']]];
        yield [[$dt, 'a', $dt]];
        yield [[new DatePoint('2026-01-01 10:00:00'), new DatePoint('2026-01-01 10:00:00')]];
        yield [[['a' => 1, 'b' => $dt], ['b' => clone $dt, 'a' => 1]]];
        yield [['1e3', '1000', '1e3']];
        yield [[null, null]];
    }
}
