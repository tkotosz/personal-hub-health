<?php

declare(strict_types=1);

namespace App\Application\SyncGarmin\Component;

use App\Application\SyncGarmin\Data\Followed;
use App\Application\SyncGarmin\Data\KindFollowed;
use App\Application\SyncGarmin\Data\Started;
use App\Domain\BurnedDays;
use App\Domain\Changes;
use App\Domain\DayAnswer;
use App\Domain\DayChanges;
use App\Domain\DayRecord;
use App\Domain\DayRecords;
use App\Domain\Days;
use App\Domain\Garmin;
use App\Domain\GarminProblem;
use App\Domain\HeartDays;
use App\Domain\HrvNights;
use App\Domain\Kind;
use App\Domain\Nights;
use App\Domain\Readings;
use App\Domain\WeighIns;

/**
 * Each kind made what Garmin has: the last days, or everything the first time and when the owner wants it. A
 * kind's first history is not announced. A problem with one kind leaves the others alone, except one only the
 * owner can solve: it is the account's, so Garmin is not asked for the rest.
 */
final readonly class FollowGarmin
{
    public function __construct(
        private Garmin $garmin,
        private WeighIns $weighIns,
        private Nights $nights,
        private HeartDays $heartDays,
        private HrvNights $hrvNights,
        private BurnedDays $burnedDays,
    ) {
    }

    public function __invoke(Started $started): Followed
    {
        $followed = [];
        $accounts = null;
        foreach (Kind::cases() as $kind) {
            $result = $accounts === null
                ? $this->follow($kind, $started)
                : new KindFollowed($kind, problem: $accounts);
            $accounts = $result->problem?->ownerMustAct === true ? $result->problem : null;
            $followed[] = $result;
        }

        return new Followed($started, $followed);
    }

    private function follow(Kind $kind, Started $started): KindFollowed
    {
        $recent = Days::recent($started->at);
        $days = $started->before->wantsHistoryOf($kind) ? Days::all($started->at) : $recent;
        $announce = $started->before->hasHistoryOf($kind);

        return match ($kind) {
            Kind::Weight => $this->weight($this->garmin->readings($days), $days, $announce),
            Kind::Sleep => $this->daily($kind, $this->nights, $this->garmin->nights($days), $days, $recent, $announce),
            Kind::HeartRate => $this->daily(
                $kind,
                $this->heartDays,
                $this->garmin->heartDays($days),
                $days,
                $recent,
                $announce,
            ),
            Kind::Hrv => $this->daily(
                $kind,
                $this->hrvNights,
                $this->garmin->hrvNights($days),
                $days,
                $recent,
                $announce,
            ),
            Kind::Calories => $this->daily(
                $kind,
                $this->burnedDays,
                $this->garmin->burnedDays($days),
                $days,
                $recent,
                $announce,
            ),
        };
    }

    private function weight(Readings|GarminProblem $answer, Days $days, bool $announce): KindFollowed
    {
        if ($answer instanceof GarminProblem) {
            return new KindFollowed(Kind::Weight, problem: $answer);
        }
        $changes = Changes::between($this->weighIns->of($days), $answer);
        if (!$changes->none()) {
            $this->weighIns->apply($changes, $announce);
        }

        return new KindFollowed(
            Kind::Weight,
            count($changes->added),
            count($changes->changed),
            count($changes->removed),
            $answer->notUnderstood,
        );
    }

    /**
     * @template T of DayRecord
     * @param DayRecords<T> $records
     * @param DayAnswer<T>|GarminProblem $answer
     */
    private function daily(
        Kind $kind,
        DayRecords $records,
        DayAnswer|GarminProblem $answer,
        Days $days,
        Days $recent,
        bool $announce,
    ): KindFollowed {
        if ($answer instanceof GarminProblem) {
            return new KindFollowed($kind, problem: $answer);
        }
        $changes = DayChanges::between($records->of($days), $answer, $recent->from);
        if (!$changes->none()) {
            $records->apply($changes, $announce);
        }

        return new KindFollowed(
            $kind,
            count($changes->added),
            count($changes->changed),
            count($changes->removed),
            $answer->notUnderstood,
        );
    }
}
