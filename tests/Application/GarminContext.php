<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SyncWeighIns\Data\Synced;
use App\Application\SyncWeighIns\Data\SyncNow;
use App\Application\SyncWeighIns\SyncWeighIns;
use App\Domain\GarminProblem;
use App\Infrastructure\InMemory\InMemoryGarmin;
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

    #[Given('Garmin has a weigh-in that is not understood')]
    public function garminHasAWeighInNotUnderstood(): void
    {
        $this->garmin->notUnderstood = 1;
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
    }

    #[Given('the hub has followed Garmin before')]
    #[When('the hub follows Garmin')]
    public function theHubFollowsGarmin(): void
    {
        Assert::isInstanceOf($this->pipelines->run(SyncWeighIns::class, new SyncNow()), Synced::class);
    }

    #[When('an hour later the hub follows Garmin again')]
    public function anHourLater(): void
    {
        $this->clock->pass(3600);
        $this->theHubFollowsGarmin();
    }
}
