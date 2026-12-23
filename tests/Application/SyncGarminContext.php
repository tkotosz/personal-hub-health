<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Days;
use App\Domain\HeartDay;
use App\Domain\Night;
use App\Domain\WeighIn;
use App\Infrastructure\InMemory\InMemoryHeartDays;
use App\Infrastructure\InMemory\InMemoryHrvNights;
use App\Infrastructure\InMemory\InMemoryNights;
use App\Infrastructure\InMemory\InMemoryNotices;
use App\Infrastructure\InMemory\InMemorySyncState;
use App\Infrastructure\InMemory\InMemoryWeighIns;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** What the SyncGarmin use case leaves behind (features/sync_garmin.feature). */
final class SyncGarminContext implements Context
{
    public function __construct(
        private readonly InMemoryWeighIns $weighIns,
        private readonly InMemoryNights $nights,
        private readonly InMemoryHeartDays $heartDays,
        private readonly InMemoryHrvNights $hrvNights,
        private readonly InMemorySyncState $state,
        private readonly InMemoryNotices $notices,
        private readonly TestClock $clock,
    ) {
    }

    #[Then('the hub has the weigh-ins:')]
    public function theHubHasTheWeighIns(TableNode $table): void
    {
        $has = array_map(static fn (WeighIn $w): array => [
            'day' => $w->reading->day->asString(),
            'weight' => sprintf('%.1f', $w->reading->weight->grams() / 1000),
        ], $this->weighIns->of(Days::all($this->clock->now())));
        Assert::same($has, $table->getHash());
    }

    #[Then('nothing is announced')]
    public function nothingIsAnnounced(): void
    {
        Assert::same($this->weighIns->announced, []);
        Assert::same($this->nights->announced, []);
    }

    #[Then('the hub has the nights:')]
    public function theHubHasTheNights(TableNode $table): void
    {
        Assert::same(array_map(static fn (Night $night): array => [
            'day' => $night->day()->asString(),
            'asleep' => sprintf('%.1f', $night->asleepSeconds / 3600),
        ], $this->nights->of(Days::all($this->clock->now()))), $table->getHash());
    }

    #[Then('the hub has the heart rates:')]
    public function theHubHasTheHeartRates(TableNode $table): void
    {
        Assert::same(array_map(fn (HeartDay $day): array => [
            'day' => $day->day()->asString(),
            'resting' => (string) $day->resting,
            'variability' => (string) $this->hrvNights->on($day->day())?->lastNight,
        ], $this->heartDays->of(Days::all($this->clock->now()))), $table->getHash());
    }

    #[Then('the night of :day is announced')]
    public function theNightIsAnnounced(string $day): void
    {
        Assert::same($this->nights->announced, [$day]);
    }

    #[Then('the problem names :kind')]
    public function theProblemNames(string $kind): void
    {
        Assert::endsWith($this->state->status()->problem->message ?? '', "(for: $kind)");
    }

    #[Then('a weigh-in is announced as :what')]
    public function aWeighInIsAnnouncedAs(string $what): void
    {
        Assert::same($this->weighIns->announced, ["health.weight.$what"]);
    }

    #[Then('the problem is kept')]
    public function theProblemIsKept(): void
    {
        Assert::notNull($this->state->status()->problem);
        Assert::notNull($this->state->status()->failingSince);
    }

    #[Then('there is no problem')]
    public function thereIsNoProblem(): void
    {
        Assert::null($this->state->status()->problem);
        Assert::null($this->state->status()->failingSince);
    }

    #[Then('the owner was told :times time(s)')]
    public function theOwnerWasTold(int $times): void
    {
        Assert::count($this->notices->told, $times);
    }
}
