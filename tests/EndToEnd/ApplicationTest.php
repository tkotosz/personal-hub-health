<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Infrastructure\InMemory\InMemoryGarmin;
use App\Presentation\Cli\Worker\Schedule;
use App\Tests\Support\Made;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = (string) $kernel->handle(Requests::get('/metrics'))->getBody();
        $tools = $kernel->handle(Requests::get('/mcp-tools/admin.graphql'));

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("health_outbox_pending 0\n", $metrics);
        self::assertStringContainsString("health_weigh_ins 0\n", $metrics);
        self::assertStringContainsString("health_nights 0\n", $metrics);
        self::assertStringContainsString("health_heart_days 0\n", $metrics);
        self::assertStringContainsString("health_burned_days 0\n", $metrics);
        self::assertStringContainsString("health_sync_failing 0\n", $metrics);
        self::assertStringContainsString('@mcpTool(name: "health_weigh_ins"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testAWeighInInGarminIsReadThroughTheApi(): void
    {
        $kernel = TestContainer::kernel();
        $container = $kernel->container();
        $container->get(InMemoryGarmin::class)->readings['a'] = Made::reading('2026-12-15T06:30:00Z', 80100);

        $container->get(Schedule::class)->look();
        $answer = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ weighIns { nodes { weightKilograms } totalCount } healthStatus { historyRead } }',
        ]));

        self::assertSame(['data' => [
            'weighIns' => ['nodes' => [['weightKilograms' => 80.1]], 'totalCount' => 1],
            'healthStatus' => ['historyRead' => true],
        ]], Responses::json($answer));
    }
}
