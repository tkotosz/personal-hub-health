<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowSleepTrend\Data\SleepTrendQuery;
use App\Application\ShowSleepTrend\ReadModel\SleepPeriod;
use App\Application\ShowSleepTrend\ReadModel\SleepTrend;
use App\Application\ShowSleepTrend\ShowSleepTrend;
use App\Application\ShowTrend\Data\PeriodLength;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowSleepTrend use case (features/show_sleep_trend.feature). */
final class ShowSleepTrendContext implements Context
{
    private ?SleepTrend $trend = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    #[When('the owner looks at the sleep by week')]
    public function byWeek(): void
    {
        $trend = $this->pipelines->run(ShowSleepTrend::class, new SleepTrendQuery(PeriodLength::Week));
        Assert::isInstanceOf($trend, SleepTrend::class);
        $this->trend = $trend;
    }

    #[Then('the sleep is:')]
    public function theSleepIs(TableNode $table): void
    {
        $hours = static fn (int|float $seconds): string => sprintf('%.1f', $seconds / 3600);
        Assert::same(array_map(static fn (SleepPeriod $p): array => [
            'from' => $p->startsOn->asString(),
            'average' => $hours($p->averageSeconds),
            'shortest' => $hours($p->shortestSeconds),
            'longest' => $hours($p->longestSeconds),
            'nights' => (string) $p->count,
        ], $this->trend->periods ?? []), $table->getHash());
    }
}
