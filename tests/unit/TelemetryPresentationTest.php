<?php

namespace Risistar\Tests\Unit;

use DateTimeZone;
use PlayerTelemetry;
use TelemetryActivity;
use TelemetryPresentation;

class TelemetryPresentationTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        foreach (['TelemetryActivity', 'TelemetrySettings', 'TelemetryPresentation', 'PlayerTelemetry'] as $class) {
            require_once self::rootPath() . 'includes/classes/' . $class . '.class.php';
        }
    }

    public function testOverlappingConnectionsShareTheirMinutesAndRemovedOnesShareOneColour(): void
    {
        $GLOBALS['LNG'] = ['telemetry_ui_connection_expired' => 'expired'];
        $view = new TelemetryPresentation(new DateTimeZone('UTC'));
        $from = strtotime('2026-09-18 00:00 UTC');
        $at = $from + 3600;
        $day = '2026-09-18';
        $pc = TelemetryActivity::connection($day, '1.2.3.4', '', 'firefox');
        $phone = TelemetryActivity::connection($day, '5.6.7.8', '', 'safari');
        $daily = [['windows' => json_encode(TelemetryActivity::merge([
            [$at, $at + 120, $pc], [$at + 60, $at + 240, $phone], [$at + 7200, $at + 7200, 'removed'],
        ]))]];
        $network = [['day' => $day, 'ip' => '1.2.3.4', 'forwarded_ip' => '', 'client' => 'firefox'],
            ['day' => $day, 'ip' => '5.6.7.8', 'forwarded_ip' => '', 'client' => 'safari']];
        $colors = [];

        $bars = $view->connectionDays($daily, $network, $from, $from + 86399, $colors)[$day];

        $one = TelemetryPresentation::CONNECTION_COLORS;
        $this->assertSame([[$one[0]], [$one[0], $one[1]], [$one[1]], [TelemetryPresentation::EXPIRED_COLOR]],
            array_column($bars, 'colors'));
        $this->assertSame([60, 120, 120], array_map(fn($bar) => (int) round($bar['width'] * 864), array_slice($bars, 0, 3)));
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

    public function testHourlyRowsSplitActivityAtEachHour(): void
    {
        $view = new TelemetryPresentation(new DateTimeZone('Europe/Paris'));
        $from = strtotime('2026-12-22 00:00 Europe/Paris');
        // 20:45 to 21:15, the final minute included.
        $daily = [['windows' => json_encode([[$from + 20 * 3600 + 2700, $from + 21 * 3600 + 840]])]];

        $rows = array_values($view->activity($daily, $from, $from + 86340, 0, true)['days']);

        $this->assertCount(24, $rows);
        $this->assertSame([20 => 900, 21 => 900], array_filter(array_column($rows, 'seconds')));
        $this->assertSame([75.0, 25.0], [(float) $rows[20]['bars'][0]['start'], (float) $rows[20]['bars'][0]['width']]);
        $this->assertSame([0.0, 25.0], [(float) $rows[21]['bars'][0]['start'], (float) $rows[21]['bars'][0]['width']]);
    }

    public function testClientProfileIsStoredAsCodes(): void
    {
        $agent = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36';

        $this->assertSame('Chrome · Android · tablet', PlayerTelemetry::client($agent));
        $this->assertSame('ua:curl/8.5', PlayerTelemetry::client('curl/8.5'));
        $this->assertSame(64, strlen(PlayerTelemetry::client(str_repeat('x', 300))));
    }
}
