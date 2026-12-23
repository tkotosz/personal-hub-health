<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\SyncGarmin;

use App\Application\SyncGarmin\Data\KindFollowed;
use App\Application\SyncGarmin\Data\Synced;
use App\Application\SyncGarmin\Data\SyncNow;
use App\Application\SyncGarmin\SyncGarmin;
use App\Domain\GarminProblem;
use App\Domain\Kind;
use App\Infrastructure\InMemory\InMemoryGarmin;
use App\Infrastructure\InMemory\InMemoryNotices;
use App\Infrastructure\InMemory\InMemorySyncState;
use App\Tests\Support\Made;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Tkotosz\Container\Container;
use Turnout\Pipelines;

/** What several kinds failing differently comes to. */
final class FollowGarminTest extends TestCase
{
    private Container $container;
    private InMemoryGarmin $garmin;

    protected function setUp(): void
    {
        $this->container = TestContainer::create();
        $this->garmin = $this->container->get(InMemoryGarmin::class);
    }

    public function testAProblemWithTheKeyStopsAskingForTheRest(): void
    {
        $this->garmin->problem = new GarminProblem('Refused', 'A new key.', true);

        $kinds = $this->sync();

        self::assertSame([Kind::Weight], $this->garmin->askedFor);
        self::assertCount(count(Kind::cases()), $kinds);
        self::assertSame($this->garmin->problem, $kinds[3]->problem);
        self::assertSame('Refused', $this->container->get(InMemorySyncState::class)->status()->problem?->message);
    }

    public function testTheOwnersToSolveComesBeforeWhatMayPass(): void
    {
        $this->garmin->problems['weight'] = new GarminProblem('No answer', 'Wait.');
        $this->garmin->problems['heart_rate'] = new GarminProblem('Refused', 'A new key.', true);

        $this->sync();
        $status = $this->container->get(InMemorySyncState::class)->status();

        self::assertSame(
            'Refused (for: weight, heart rate, heart rate variability, calories burned)',
            $status->problem?->message,
        );
        self::assertCount(1, $this->container->get(InMemoryNotices::class)->told);
        self::assertSame([Kind::Sleep], $status->historiesRead);
    }

    public function testWhatIsKeptIsCounted(): void
    {
        $this->garmin->nights['a'] = Made::night('2026-12-15');
        $this->garmin->nights['b'] = Made::night('2026-12-14');
        $this->sync();
        $this->garmin->nights['a'] = Made::night('2026-12-15', 20000);
        unset($this->garmin->nights['b']);
        $this->garmin->nights['c'] = Made::night('2026-12-16');

        self::assertEquals(new KindFollowed(Kind::Sleep, 1, 1, 1), $this->sync()[1]);
    }

    /** @return list<KindFollowed> */
    private function sync(): array
    {
        $synced = $this->container->get(Pipelines::class)->run(SyncGarmin::class, new SyncNow());
        self::assertInstanceOf(Synced::class, $synced);

        return $synced->kinds;
    }
}
