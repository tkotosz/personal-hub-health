<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowBurned\Data\BurnedQuery;
use App\Application\ShowBurned\ReadModel\BurnedCourse;
use App\Application\ShowBurned\ReadModel\BurnedOn;
use App\Application\ShowBurned\ShowBurned;
use App\Tests\Support\Made;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowBurned use case (features/show_burned.feature). */
final class ShowBurnedContext implements Context
{
    private ?BurnedCourse $course = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    #[When('the owner looks at the calories burned from :from through :through')]
    public function looks(string $from, string $through): void
    {
        $course = $this->pipelines->run(ShowBurned::class, new BurnedQuery(Made::day($from), Made::day($through)));
        Assert::isInstanceOf($course, BurnedCourse::class);
        $this->course = $course;
    }

    #[Then('the calories burned are:')]
    public function theCaloriesBurnedAre(TableNode $table): void
    {
        Assert::same(array_map(static fn (BurnedOn $on): array => [
            'day' => $on->day->asString(),
            'total' => (string) $on->burned?->total,
            'resting' => (string) $on->burned?->resting(),
            'active' => (string) $on->burned?->active,
            'usual' => (string) $on->usual,
        ], $this->course->days ?? []), $table->getHash());
    }

    #[Then('the usual calories are:')]
    public function theUsualCaloriesAre(TableNode $table): void
    {
        $usual = [];
        foreach ($this->course->days ?? [] as $on) {
            $usual[$on->day->asString()] = (string) $on->usual;
        }
        foreach ($table->getHash() as $row) {
            Assert::same($usual[$row['day']] ?? 'no such day', $row['usual']);
        }
    }
}
