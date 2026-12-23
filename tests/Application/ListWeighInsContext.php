<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ListWeighIns;
use App\Application\ListWeighIns\ReadModel\WeighInPage;
use App\Domain\WeighIn;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ListWeighIns use case (features/list_weigh_ins.feature). */
final class ListWeighInsContext implements Context
{
    private ?WeighInPage $page = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    /** @param int<1, 100> $first */
    #[When('the owner lists :first weigh-ins')]
    public function theOwnerLists(int $first): void
    {
        $this->list(new WeighInsQuery($first));
    }

    /** @param int<1, 100> $first */
    #[When('the owner lists the :first after them')]
    public function theOwnerListsTheNext(int $first): void
    {
        $shown = $this->page->weighIns ?? [];
        Assert::notEmpty($shown);
        $this->list(new WeighInsQuery($first, $shown[array_key_last($shown)]->id));
    }

    #[When('the owner lists the weigh-ins from :from to :to')]
    public function theOwnerListsFromTo(string $from, string $to): void
    {
        $this->list(new WeighInsQuery(
            20,
            null,
            new DateTimeImmutable("{$from}T00:00:00Z"),
            new DateTimeImmutable("{$to}T00:00:00Z"),
        ));
    }

    #[Then('the list has :weights of :total, and more follow')]
    public function theListHasAndMoreFollow(string $weights, int $total): void
    {
        $this->check($weights, $total, true);
    }

    #[Then('the list has :weights of :total, and no more follow')]
    public function theListHasAndNoMoreFollow(string $weights, int $total): void
    {
        $this->check($weights, $total, false);
    }

    private function check(string $weights, int $total, bool $more): void
    {
        Assert::notNull($this->page);
        Assert::same(implode(', ', array_map(
            static fn (WeighIn $w): string => sprintf('%.1f', $w->reading->weight->grams() / 1000),
            $this->page->weighIns,
        )), $weights);
        Assert::same($this->page->totalCount, $total);
        Assert::same($this->page->hasNextPage, $more);
    }

    private function list(WeighInsQuery $query): void
    {
        $page = $this->pipelines->run(ListWeighIns::class, $query);
        Assert::isInstanceOf($page, WeighInPage::class);
        $this->page = $page;
    }
}
