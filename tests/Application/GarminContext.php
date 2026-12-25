<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SyncGarmin\Data\Synced;
use App\Application\SyncGarmin\Data\SyncNow;
use App\Application\SyncGarmin\SyncGarmin;
use App\Domain\GarminProblem;
use App\Domain\Kind;
use App\Infrastructure\InMemory\InMemoryGarmin;
use App\Infrastructure\InMemory\InMemoryWeighIns;
use App\Tests\Support\Made;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps more than one feature uses: the time, what Garmin has, and the hub following it. */
final class GarminContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryGarmin $garmin,
        private readonly InMemoryWeighIns $weighIns,
        private readonly TestClock $clock,
    ) {
    }

    #[Given('it is the morning of :day')]
    public function itIsTheMorningOf(string $day): void
    {
        $this->clock->set("{$day}T08:00:00Z");
    }

    #[When(':minutes minutes pass')]
    public function minutesPass(int $minutes): void
    {
        $this->clock->pass($minutes * 60);
    }

    #[Given('Garmin has a weigh-in of :kilograms kg on :day')]
    #[Given('the weigh-in of :day is corrected in Garmin to :kilograms kg')]
    public function garminHasAWeighIn(float $kilograms, string $day): void
    {
        $this->garmin->readings[$day] = Made::reading("{$day}T06:30:00Z", (int) round($kilograms * 1000));
    }

    #[Given('the weigh-in of :day is deleted in Garmin')]
    public function theWeighInIsDeletedInGarmin(string $day): void
    {
        unset($this->garmin->readings[$day]);
    }

    #[Given('a weigh-in of :kilograms kg on :day was imported')]
    public function aWeighInWasImported(float $kilograms, string $day): void
    {
        $this->weighIns->import(Made::reading("{$day}T06:00:00Z", (int) round($kilograms * 1000)));
    }

    #[Given('Garmin has a weigh-in that is not understood')]
    public function garminHasAWeighInNotUnderstood(): void
    {
        $this->garmin->notUnderstood = 1;
    }

    #[Given('Garmin has a night of :hours hours on :day')]
    #[Given('the night of :day is corrected in Garmin to :hours hours')]
    public function garminHasANight(float $hours, string $day): void
    {
        $this->garmin->nights[$day] = Made::night($day, (int) round($hours * 3600));
    }

    #[Given('the night of :day is gone from Garmin')]
    public function theNightIsGone(string $day): void
    {
        unset($this->garmin->nights[$day]);
    }

    #[Given('Garmin has a resting heart rate of :resting and a variability of :milliseconds ms on :day')]
    public function garminHasAHeartRate(int $resting, int $milliseconds, string $day): void
    {
        $this->garmin->heartDays[$day] = Made::heartDay($day, $resting);
        $this->garmin->hrvNights[$day] = Made::hrvNight($day, $milliseconds);
    }

    #[Given('Garmin has a resting heart rate of :resting on :day, without a night')]
    public function garminHasAHeartRateOnly(int $resting, string $day): void
    {
        $this->garmin->heartDays[$day] = Made::heartDay($day, $resting);
    }

    #[Given('Garmin has :total calories burned on :day, :active of them by moving')]
    public function garminHasCaloriesBurned(int $total, string $day, int $active): void
    {
        $this->garmin->burnedDays[$day] = Made::burnedDay($day, $total, $active);
    }

    #[Given('Garmin has :total calories burned on each day from :from through :through')]
    public function garminHasCaloriesBurnedOnEachDay(int $total, string $from, string $through): void
    {
        for ($day = Made::day($from); !Made::day($through)->isBefore($day); $day = $day->plus(1)) {
            $this->garminHasCaloriesBurned($total, $day->asString(), 400);
        }
    }

    #[Given('Garmin has trouble with sleep')]
    public function garminHasTroubleWithSleep(): void
    {
        $this->garmin->problems[Kind::Sleep->value] = new GarminProblem('No answer', 'Nothing, if it passes.');
    }

    #[Given('Garmin refuses the key')]
    public function garminRefusesTheKey(): void
    {
        $this->garmin->problem = new GarminProblem('The key is refused', 'Make a new one.', true);
    }

    #[Given('Garmin does not answer')]
    public function garminDoesNotAnswer(): void
    {
        $this->garmin->problem = new GarminProblem('No answer', 'Nothing, if it passes.');
    }

    #[When('Garmin works again')]
    public function garminWorksAgain(): void
    {
        $this->garmin->problem = null;
        $this->garmin->problems = [];
    }

    #[Given('the hub has followed Garmin before')]
    #[When('the hub follows Garmin')]
    public function theHubFollowsGarmin(): void
    {
        Assert::isInstanceOf($this->pipelines->run(SyncGarmin::class, new SyncNow()), Synced::class);
    }

    #[When('an hour later the hub follows Garmin again')]
    public function anHourLater(): void
    {
        $this->clock->pass(3600);
        $this->theHubFollowsGarmin();
    }
}
