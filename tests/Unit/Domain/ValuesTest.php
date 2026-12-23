<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Day;
use App\Domain\Days;
use App\Domain\InvalidValue;
use App\Domain\Weight;
use App\Tests\Support\Made;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The edges of the values: what is a weight, what is a day, which days a sync asks for. */
final class ValuesTest extends TestCase
{
    public function testAWeightIsMoreThanNothingAndAtMostTheMost(): void
    {
        self::assertInstanceOf(InvalidValue::class, Weight::fromGrams(0));
        self::assertInstanceOf(InvalidValue::class, Weight::fromGrams(-80000));
        self::assertInstanceOf(InvalidValue::class, Weight::fromGrams(Weight::MAX_GRAMS + 1));
        self::assertSame(1, Made::weight(1)->grams());
        self::assertSame(Weight::MAX_GRAMS, Made::weight(Weight::MAX_GRAMS)->grams());
    }

    /** @return iterable<array{string}> */
    public static function noDays(): iterable
    {
        yield [''];
        yield ['2026-02-29'];
        yield ['2026-13-01'];
        yield ['2026-1-1'];
        yield ["2026-12-21\n"];
        yield ['2026-12-21T06:30:00Z'];
    }

    #[DataProvider('noDays')]
    public function testATextThatIsNoDayIsRefused(string $text): void
    {
        self::assertInstanceOf(InvalidValue::class, Day::from($text));
    }

    public function testRecentDaysIncludeTheOwnersTomorrow(): void
    {
        $days = Days::recent(new DateTimeImmutable('2026-12-16T23:30:00Z'));

        self::assertFalse($days->include(Made::day('2026-11-15')));
        self::assertTrue($days->include(Made::day('2026-11-16')));
        self::assertTrue($days->include(Made::day('2026-12-17')), 'already the 17th where the owner is');
        self::assertFalse($days->include(Made::day('2026-12-18')));
    }
}
