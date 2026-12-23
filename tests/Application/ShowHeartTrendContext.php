<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowHeartTrend\Data\HeartTrendQuery;
use App\Application\ShowHeartTrend\ReadModel\HeartPeriod;
use App\Application\ShowHeartTrend\ReadModel\HeartTrend;
use App\Application\ShowHeartTrend\ShowHeartTrend;
use App\Application\ShowTrend\Data\PeriodLength;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowHeartTrend use case (features/show_heart_trend.feature). */
final class ShowHeartTrendContext implements Context
{
    private ?HeartTrend $trend = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    #[When('the owner looks at the heart rate by month')]
    public function byMonth(): void
    {
        $trend = $this->pipelines->run(ShowHeartTrend::class, new HeartTrendQuery(PeriodLength::Month));
        Assert::isInstanceOf($trend, HeartTrend::class);
        $this->trend = $trend;
    }

    #[Then('the heart rate is:')]
    public function theHeartRateIs(TableNode $table): void
    {
        Assert::same(array_map(static fn (HeartPeriod $p): array => [
            'from' => $p->startsOn->asString(),
            'average' => sprintf('%.1f', $p->averageResting),
            'lowest' => (string) $p->lowestResting,
            'highest' => (string) $p->highestResting,
            'variability' => sprintf('%.1f', $p->averageHrv),
            'days' => (string) $p->count,
        ], $this->trend->periods ?? []), $table->getHash());
    }
}
