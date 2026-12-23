<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListNights\Data\NightsQuery;
use App\Application\ListNights\ListNights;
use App\Application\ListNights\ReadModel\NightPage;
use App\Domain\Night;
use App\Tests\Support\Made;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ListNights use case (features/list_nights.feature). */
final class ListNightsContext implements Context
{
    private ?NightPage $page = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    /** @param int<1, 100> $first */
    #[When('the owner lists :first nights')]
    public function theOwnerLists(int $first): void
    {
        $this->list(new NightsQuery($first));
    }

    /** @param int<1, 100> $first */
    #[When('the owner lists the :first nights after them')]
    public function theOwnerListsTheNext(int $first): void
    {
        $shown = $this->page->nights ?? [];
        Assert::notEmpty($shown);
        $this->list(new NightsQuery($first, $shown[array_key_last($shown)]->day()));
    }

    #[When('the owner lists the nights from :from to :to')]
    public function theOwnerListsFromTo(string $from, string $to): void
    {
        $this->list(new NightsQuery(20, null, Made::day($from), Made::day($to)));
    }

    #[Then('the nights are :days of :total, and more follow')]
    public function andMoreFollow(string $days, int $total): void
    {
        $this->check($days, $total, true);
    }

    #[Then('the nights are :days of :total, and no more follow')]
    public function andNoMoreFollow(string $days, int $total): void
    {
        $this->check($days, $total, false);
    }

    private function check(string $days, int $total, bool $more): void
    {
        Assert::notNull($this->page);
        Assert::same(
            implode(', ', array_map(static fn (Night $n): string => $n->day()->asString(), $this->page->nights)),
            $days,
        );
        Assert::same($this->page->totalCount, $total);
        Assert::same($this->page->hasNextPage, $more);
    }

    private function list(NightsQuery $query): void
    {
        $page = $this->pipelines->run(ListNights::class, $query);
        Assert::isInstanceOf($page, NightPage::class);
        $this->page = $page;
    }
}
