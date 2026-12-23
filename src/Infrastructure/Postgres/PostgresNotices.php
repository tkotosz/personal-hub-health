<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\GarminProblem;
use App\Domain\Notices;
use DateTimeImmutable;
use DateTimeZone;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * The owner told through the notifier (personal-hub `contract/notifications.md`): a
 * `health.notification.requested` event in the outbox. Its dedupe key names the failing streak, so the
 * notifier sends one streak once.
 */
final readonly class PostgresNotices implements Notices
{
    public function __construct(private EventRecorder $events, private Transaction $transaction)
    {
    }

    public function tell(GarminProblem $problem, DateTimeImmutable $failingSince): void
    {
        $since = $failingSince->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s');
        $this->transaction->run(fn () => $this->events->record('health.notification.requested', 'garmin', [
            'dedupeKey' => "garmin-failing:$since",
            'title' => 'Health is not synced from Garmin',
            'text' => mb_strimwidth("$problem->message. $problem->whatToDo", 0, 300, '…'),
            'link' => '/connections',
            'urgency' => 'normal',
        ]), 'The notice could not be recorded');
    }
}
