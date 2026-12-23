<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\BurnedDay;
use App\Domain\Day;
use App\Domain\Days;
use App\Domain\HeartDay;
use App\Domain\HrvNight;
use App\Domain\InvalidValue;
use App\Domain\Night;
use App\Domain\SleepPhases;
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

    public function testDaysAreSplitIntoSpansFromTheNewest(): void
    {
        $spans = [];
        foreach (Days::recent(new DateTimeImmutable('2026-12-16T08:00:00Z'))->spans(31) as $span) {
            $spans[] = $span->from->asString() . ' to ' . $span->to->asString();
        }

        self::assertSame(['2026-11-17 to 2026-12-17', '2026-11-16 to 2026-11-16'], $spans);
    }

    public function testANightIsSleepBetweenTwoTimes(): void
    {
        $night = static fn (string $end, int $asleep, string $bedtime = '23:10', int $nap = 0) => Night::from(
            Made::day('2026-12-15'),
            new DateTimeImmutable('2026-12-14T22:10:00Z'),
            new DateTimeImmutable($end),
            $bedtime,
            '06:30',
            $asleep,
            $nap,
        );

        self::assertInstanceOf(Night::class, $night('2026-12-15T05:30:00Z', 1));
        self::assertInstanceOf(Night::class, $night('2026-12-15T05:30:00Z', 86_400));
        self::assertInstanceOf(InvalidValue::class, $night('2026-12-15T05:30:00Z', 0));
        self::assertInstanceOf(InvalidValue::class, $night('2026-12-15T05:30:00Z', 86_401));
        self::assertInstanceOf(InvalidValue::class, $night('2026-12-14T22:10:00Z', 25_000));
        self::assertInstanceOf(InvalidValue::class, $night('2026-12-15T05:30:00Z', 25_000, '24:10'));
        self::assertInstanceOf(InvalidValue::class, $night('2026-12-15T05:30:00Z', 25_000, ''));
        self::assertInstanceOf(InvalidValue::class, $night('2026-12-15T05:30:00Z', 25_000, '23:10', -1));
    }

    public function testNightsAreEqualWhenEverythingIs(): void
    {
        $phases = new SleepPhases(5400, 14400, 6000, 900);
        $night = Made::night('2026-12-15', 25800, $phases, 81, 51);

        self::assertTrue($night->equals(Made::night('2026-12-15', 25800, clone $phases, 81, 51)));
        self::assertFalse($night->equals(Made::night('2026-12-14', 25800, $phases, 81, 51)));
        self::assertFalse($night->equals(Made::night('2026-12-15', 25860, $phases, 81, 51)));
        $restless = new SleepPhases(5400, 14400, 6000, 0);
        self::assertFalse($night->equals(Made::night('2026-12-15', 25800, $restless, 81, 51)));
        self::assertFalse($night->equals(Made::night('2026-12-15', 25800, null, 81, 51)));
        self::assertFalse($night->equals(Made::night('2026-12-15', 25800, $phases, 80, 51)));
        self::assertFalse($night->equals(Made::night('2026-12-15', 25800, $phases, 81, 52)));
        self::assertFalse($night->equals(Made::heartDay('2026-12-15', 51)));
    }

    /** @return iterable<string, array{int, int, bool}> total, by moving, whether that can be a day */
    public static function burned(): iterable
    {
        yield 'a day without moving' => [1, 0, true];
        yield 'all by moving' => [30_000, 30_000, true];
        yield 'nothing' => [0, 0, false];
        yield 'too much' => [30_001, 500, false];
        yield 'more by moving than in all' => [2000, 2001, false];
        yield 'less than nothing by moving' => [2000, -1, false];
    }

    #[DataProvider('burned')]
    public function testCaloriesBurnedAreThoseOfADay(int $total, int $active, bool $isOne): void
    {
        $day = BurnedDay::from(Made::day('2026-12-15'), $total, $active);

        self::assertSame($isOne, $day instanceof BurnedDay);
    }

    public function testCaloriesBurnedAreEqualWhenEverythingIs(): void
    {
        $day = Made::burnedDay('2026-12-15', 2500, 400);

        self::assertSame(2100, $day->resting());
        self::assertTrue($day->equals(Made::burnedDay('2026-12-15', 2500, 400)));
        self::assertFalse($day->equals(Made::burnedDay('2026-12-14', 2500, 400)));
        self::assertFalse($day->equals(Made::burnedDay('2026-12-15', 2501, 400)));
        self::assertFalse($day->equals(Made::burnedDay('2026-12-15', 2500, 401)));
        self::assertFalse($day->equals(Made::heartDay('2026-12-15', 51)));
    }

    public function testAWeekStartsOnMonday(): void
    {
        self::assertSame('2026-12-14', Made::day('2026-12-14')->monday()->asString());
        self::assertSame('2026-12-14', Made::day('2026-12-20')->monday()->asString());
        self::assertSame('2026-12-28', Made::day('2027-01-01')->monday()->asString());
    }

    public function testAHeartRateIsOneOfAPerson(): void
    {
        $day = Made::day('2026-12-15');

        self::assertInstanceOf(HeartDay::class, HeartDay::from($day, null, 45, 45));
        self::assertInstanceOf(HeartDay::class, HeartDay::from($day, 300, 1, 300));
        self::assertInstanceOf(InvalidValue::class, HeartDay::from($day, 50, 0, 150));
        self::assertInstanceOf(InvalidValue::class, HeartDay::from($day, 50, 45, 44));
        self::assertInstanceOf(InvalidValue::class, HeartDay::from($day, 50, 45, 301));
        self::assertInstanceOf(InvalidValue::class, HeartDay::from($day, 0, 45, 150));
        self::assertInstanceOf(InvalidValue::class, HeartDay::from($day, 301, 45, 150));
        self::assertInstanceOf(InvalidValue::class, HrvNight::from($day, 0));
    }
}
