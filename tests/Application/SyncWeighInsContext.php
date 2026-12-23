<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Days;
use App\Domain\WeighIn;
use App\Infrastructure\InMemory\InMemoryNotices;
use App\Infrastructure\InMemory\InMemorySyncState;
use App\Infrastructure\InMemory\InMemoryWeighIns;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** What the SyncWeighIns use case leaves behind (features/sync_weigh_ins.feature). */
final class SyncWeighInsContext implements Context
{
    public function __construct(
        private readonly InMemoryWeighIns $weighIns,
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
