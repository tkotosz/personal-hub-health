<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AskSync\AskSync;
use App\Application\AskSync\Data\SyncWish;
use App\Application\ShowStatus\Data\StatusQuery;
use App\Application\ShowStatus\ShowStatus;
use App\Domain\Kind;
use App\Domain\SyncStatus;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the AskSync use case (features/ask_sync.feature), and what is due after it (ShowStatus). */
final class AskSyncContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly TestClock $clock)
    {
    }

    #[When('the owner asks for a sync')]
    public function theOwnerAsksForASync(): void
    {
        $this->ask(false);
    }

    #[When('the owner asks for the whole history')]
    public function theOwnerAsksForTheWholeHistory(): void
    {
        $this->ask(true);
    }

    #[Then('a sync is due')]
    public function aSyncIsDue(): void
    {
        Assert::true($this->status()->isDueAt($this->clock->now()));
    }

    #[Then('no sync is due')]
    public function noSyncIsDue(): void
    {
        Assert::false($this->status()->isDueAt($this->clock->now()));
    }

    #[Then('the whole history is due')]
    public function theWholeHistoryIsDue(): void
    {
        $this->aSyncIsDue();
        foreach (Kind::cases() as $kind) {
            Assert::true($this->status()->wantsHistoryOf($kind));
        }
    }

    private function ask(bool $wholeHistory): void
    {
        $status = $this->pipelines->run(AskSync::class, new SyncWish($wholeHistory));
        Assert::isInstanceOf($status, SyncStatus::class);
        Assert::true($status->asked);
    }

    private function status(): SyncStatus
    {
        $status = $this->pipelines->run(ShowStatus::class, new StatusQuery());
        Assert::isInstanceOf($status, SyncStatus::class);

        return $status;
    }
}
