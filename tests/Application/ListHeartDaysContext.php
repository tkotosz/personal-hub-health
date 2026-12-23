<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListHeartDays\Data\HeartDaysQuery;
use App\Application\ListHeartDays\ListHeartDays;
use App\Application\ListHeartDays\ReadModel\HeartDayPage;
use App\Application\ListHeartDays\ReadModel\ListedHeartDay;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ListHeartDays use case (features/list_heart_days.feature). */
final class ListHeartDaysContext implements Context
{
    private ?HeartDayPage $page = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    /** @param int<1, 100> $first */
    #[When('the owner lists :first days')]
    public function theOwnerLists(int $first): void
    {
        $this->list(new HeartDaysQuery($first));
    }

    /** @param int<1, 100> $first */
    #[When('the owner lists the :first days after them')]
    public function theOwnerListsTheNext(int $first): void
    {
        $shown = $this->page->days ?? [];
        Assert::notEmpty($shown);
        $this->list(new HeartDaysQuery($first, $shown[array_key_last($shown)]->heartRate->day()));
    }

    #[Then('the days are:')]
    public function theDaysAre(TableNode $table): void
    {
        Assert::same(array_map(static fn (ListedHeartDay $day): array => [
            'day' => $day->heartRate->day()->asString(),
            'resting' => (string) $day->heartRate->resting,
            'variability' => (string) $day->hrv?->lastNight,
        ], $this->page->days ?? []), $table->getHash());
    }

    #[Then('there are :total days, and more follow')]
    public function andMoreFollow(int $total): void
    {
        Assert::same([$this->page?->totalCount, $this->page?->hasNextPage], [$total, true]);
    }

    #[Then('there are :total days, and no more follow')]
    public function andNoMoreFollow(int $total): void
    {
        Assert::same([$this->page?->totalCount, $this->page?->hasNextPage], [$total, false]);
    }

    private function list(HeartDaysQuery $query): void
    {
        $page = $this->pipelines->run(ListHeartDays::class, $query);
        Assert::isInstanceOf($page, HeartDayPage::class);
        $this->page = $page;
    }
}
