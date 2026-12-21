<?php

namespace Risistar\Tests\Unit;

use DateTimeZone;
use PlayerTelemetry;
use TelemetryPresentation;

class TelemetryPresentationTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        foreach (['TelemetryActivity', 'TelemetrySettings', 'TelemetryPresentation', 'PlayerTelemetry'] as $class) {
            require_once self::rootPath() . 'includes/classes/' . $class . '.class.php';
        }
    }

    public function testActivityAcrossMidnightIsSplitBetweenBothDays(): void
    {
        $view = new TelemetryPresentation(new DateTimeZone('Europe/Paris'));
        $from = strtotime('2026-09-18 00:00 Europe/Paris');
        $at = $from + 86370;

        $activity = $view->activity([['windows' => json_encode([[$at, $at]])]], $from, $from + 2 * 86400 - 1);

        $this->assertSame(60, $activity['total_seconds']);
        foreach ($activity['days'] as $day) {
            $this->assertSame(30, $day['seconds']);
        }
    }

    public function testClockChangeDoesNotShiftTheHeatmap(): void
    {
        $view = new TelemetryPresentation(new DateTimeZone('Europe/Paris'));
        // 25 October 2026: 03:00 summer time becomes 02:00 winter time.
        $at = strtotime('2026-10-25 00:15 UTC');

        $activity = $view->activity(
            [['windows' => json_encode([[$at, $at], [$at + 3600, $at + 3600]])]],
            strtotime('2026-10-25 00:00 Europe/Paris'),
            strtotime('2026-10-25 23:59 Europe/Paris')
        );

        $bars = $activity['days']['2026-10-25']['bars'];
        $this->assertSame(120, $activity['total_seconds']);
        $this->assertCount(2, $bars);
        $this->assertSame($bars[0]['start'], $bars[1]['start'], 'Both actions happened at 02:15 local time.');
    }

    public function testClientProfileIsStoredAsCodes(): void
    {
        $agent = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36';

        $this->assertSame('Chrome · Android · tablet', PlayerTelemetry::client($agent));
        $this->assertSame('ua:curl/8.5', PlayerTelemetry::client('curl/8.5'));
        $this->assertSame(64, strlen(PlayerTelemetry::client(str_repeat('x', 300))));
    }
}
