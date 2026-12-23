<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowTrend\Data\PeriodLength;
use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Period;
use App\Application\ShowTrend\ReadModel\Trend;
use App\Application\ShowTrend\ShowTrend;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowTrend use case (features/show_trend.feature). */
final class ShowTrendContext implements Context
{
    private ?Trend $trend = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    #[When('the owner looks at the weight by week')]
    public function byWeek(): void
    {
        $this->look(PeriodLength::Week);
    }

    #[When('the owner looks at the weight by month')]
    public function byMonth(): void
    {
        $this->look(PeriodLength::Month);
    }

    #[Then('the periods are:')]
    public function thePeriodsAre(TableNode $table): void
    {
        Assert::notNull($this->trend);
        $kilograms = static fn (int|float $grams): string => sprintf('%.1f', $grams / 1000);
        Assert::same(array_map(static fn (Period $p): array => [
            'from' => $p->startsOn->asString(),
            'average' => $kilograms($p->averageGrams),
            'lowest' => $kilograms($p->lowestGrams),
            'highest' => $kilograms($p->highestGrams),
            'weigh-ins' => (string) $p->count,
        ], $this->trend->periods), $table->getHash());
    }

    private function look(PeriodLength $by): void
    {
        $trend = $this->pipelines->run(ShowTrend::class, new TrendQuery($by));
        Assert::isInstanceOf($trend, Trend::class);
        $this->trend = $trend;
    }
}
