<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Cli\Worker;

use App\Domain\GarminProblem;
use App\Infrastructure\InMemory\InMemoryGarmin;
use App\Infrastructure\InMemory\InMemorySyncState;
use App\Presentation\Cli\Worker\Schedule;
use App\Tests\Support\Made;
use App\Tests\Support\TestClock;
use App\Tests\TestContainer;
use Closure;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;
use Tkotosz\Container\Container;
use Turnout\Pipelines;

use function Safe\json_encode;

/** The worker's schedule: when it looks, what it starts, and that its log has no weight in it. */
final class ScheduleTest extends TestCase
{
    /** @var list<string> */
    private array $lines = [];

    public function testGarminIsFollowedWhenDueAndTheLogSaysHowMany(): void
    {
        $container = TestContainer::create();
        $garmin = $container->get(InMemoryGarmin::class);
        $garmin->readings['a'] = Made::reading('2026-12-15T06:30:00Z', 80123);
        $schedule = $this->schedule($container);

        $schedule->look();
        $container->get(TestClock::class)->pass(60);
        $schedule->look();

        self::assertCount(1, $garmin->askedFor, 'not due again after a minute');
        self::assertSame(['info Garmin followed {"added":1,"changed":0,"removed":0}'], $this->lines);
    }

    public function testAWishIsSeenWithinSeconds(): void
    {
        $container = TestContainer::create();
        $clock = $container->get(TestClock::class);
        $garmin = $container->get(InMemoryGarmin::class);
        $schedule = $this->schedule($container);
        $schedule->look();
        $container->get(InMemorySyncState::class)->ask(false, $clock->now());

        $clock->pass(14);
        $schedule->look();
        $after14 = count($garmin->askedFor);
        $clock->pass(1);
        $schedule->look();

        self::assertSame([1, 2], [$after14, count($garmin->askedFor)]);
    }

    public function testAProblemOutThereIsAWarning(): void
    {
        $container = TestContainer::create();
        $container->get(InMemoryGarmin::class)->problem = new GarminProblem('No answer', 'Wait.');

        $this->schedule($container)->look();

        self::assertSame(['warning Garmin was not followed: {problem} {"problem":"No answer"}'], $this->lines);
    }

    public function testWhatWasNotUnderstoodIsAWarning(): void
    {
        $container = TestContainer::create();
        $container->get(InMemoryGarmin::class)->notUnderstood = 2;

        $this->schedule($container)->look();

        self::assertSame('warning Garmin sent weigh-ins that were not understood {"count":2}', $this->lines[0]);
    }

    private function schedule(Container $container): Schedule
    {
        $keep = function (string $line): void {
            $this->lines[] = $line;
        };
        $logger = new class ($keep) extends AbstractLogger {
            /** @param Closure(string): void $keep */
            public function __construct(private readonly Closure $keep)
            {
            }

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                ($this->keep)((is_string($level) ? $level : '') . " $message " . json_encode($context));
            }
        };

        return new Schedule($container->get(Pipelines::class), $container->get(TestClock::class), $logger);
    }
}
