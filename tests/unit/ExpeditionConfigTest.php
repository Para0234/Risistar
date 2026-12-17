<?php

namespace Risistar\Tests\Unit;

use ExpeditionConfig;
use ExpeditionRules;

require_once __DIR__.'/../../includes/classes/ExpeditionRules.class.php';
require_once __DIR__.'/../../includes/classes/ExpeditionConfig.class.php';

class ExpeditionConfigTest extends UnitTestCase
{
    protected function setUp(): void
    {
        ExpeditionConfig::clearCache();
    }

    /** A random source that always answers $value. */
    private function always(int $value): callable
    {
        return function (int $min, int $max) use ($value): int {
            return max($min, min($max, $value));
        };
    }

    public function testEveryFieldHasARangeHoldingItsDefault(): void
    {
        self::assertSame(array_keys(ExpeditionConfig::defaults()), array_keys(ExpeditionConfig::FIELDS));
        foreach (ExpeditionConfig::FIELDS as $field => [$type, $min, $max]) {
            $default = ExpeditionConfig::defaults()[$field];
            self::assertGreaterThanOrEqual($min, $default, $field);
            self::assertLessThanOrEqual($max, $default, $field);
            self::assertSame($type === 'int' ? 'integer' : 'double', gettype($default), $field);
        }
    }

    public function testSanitizeKeepsDefaultsForMissingOrJunkFields(): void
    {
        self::assertSame(ExpeditionConfig::defaults(), ExpeditionConfig::sanitize([]));
        self::assertSame(ExpeditionConfig::defaults(), ExpeditionConfig::sanitize([
            'max_hold_hours' => 'abc',
            'pirate_per_mille' => null,
            'ransom_pct' => ['20'],
            'theft_share_pct' => '',
            'loot_cap_pct' => 'NaN',
            'unknown_field' => 12,
        ]));
    }

    public function testSanitizeClampsEveryFieldToItsRange(): void
    {
        $low = [];
        $high = [];
        foreach (array_keys(ExpeditionConfig::FIELDS) as $field) {
            $low[$field] = -5000;
            $high[$field] = max(5000, ExpeditionConfig::FIELDS[$field][2] + 1);
        }

        $clampedLow = ExpeditionConfig::sanitize($low);
        $grouped = array_merge(ExpeditionConfig::EVENTS, ExpeditionConfig::FINDS, ExpeditionConfig::LAST_HOUR);
        $clampedHigh = ExpeditionConfig::sanitize(array_diff_key($high, array_flip($grouped)));
        foreach (ExpeditionConfig::FIELDS as $field => [$type, $min, $max]) {
            self::assertEquals($min, $clampedLow[$field], "$field low");
            if (!in_array($field, $grouped, true)) {
                self::assertEquals($max, $clampedHigh[$field], "$field high");
            }
        }
    }

    public function testSanitizeReadsFormStringsAndRoundsWholeNumbers(): void
    {
        $settings = ExpeditionConfig::sanitize([
            'max_hold_hours' => ' 8 ',
            'big_find_value_pct' => '2,5',
            'loot_cap_pct' => '12.344',
            'ransom_pct' => '20.6',
        ]);

        self::assertSame(8, $settings['max_hold_hours']);
        self::assertSame(2.5, $settings['big_find_value_pct']);
        self::assertSame(12.34, $settings['loot_cap_pct']);
        self::assertSame(21, $settings['ransom_pct']);
    }

    public function testSanitizeKeepsTheHourlyEventsWithinOneThousand(): void
    {
        $settings = ExpeditionConfig::sanitize([
            'black_hole_per_mille' => 600,
            'incident_per_mille' => 300,
            'pirate_per_mille' => 400,
        ]);

        self::assertSame(600, $settings['black_hole_per_mille']);
        self::assertSame(300, $settings['incident_per_mille']);
        self::assertSame(100, $settings['pirate_per_mille'], 'pirates are cut after the small finds and flavour');
        self::assertSame(0, $settings['minor_find_per_mille']);
        self::assertSame(0, $settings['flavour_per_mille']);
        self::assertSame(0, ExpeditionConfig::calmPerMille($settings));

        $settings = ExpeditionConfig::sanitize(['black_hole_per_mille' => 3, 'incident_per_mille' => 20, 'pirate_per_mille' => 800,
            'minor_find_per_mille' => 100, 'flavour_per_mille' => 80]);
        self::assertSame([800, 100, 77], [$settings['pirate_per_mille'], $settings['minor_find_per_mille'], $settings['flavour_per_mille']], 'flavour is cut first');

        $settings = ExpeditionConfig::sanitize(['black_hole_per_mille' => 1000, 'incident_per_mille' => 50, 'pirate_per_mille' => 50]);
        self::assertSame([1000, 0, 0], [$settings['black_hole_per_mille'], $settings['incident_per_mille'], $settings['pirate_per_mille']]);

        self::assertSame(727, ExpeditionConfig::calmPerMille(['black_hole_per_mille' => 3, 'incident_per_mille' => 20,
            'pirate_per_mille' => 70, 'minor_find_per_mille' => 100, 'flavour_per_mille' => 80, 'mines_per_mille' => 0, 'nebula_per_mille' => 0]));
        self::assertSame(717, ExpeditionConfig::calmPerMille(['black_hole_per_mille' => 3, 'incident_per_mille' => 20,
            'pirate_per_mille' => 70, 'minor_find_per_mille' => 100, 'flavour_per_mille' => 80, 'mines_per_mille' => 5, 'nebula_per_mille' => 5]));

        // A fully sanitized config is accepted by the rules as it is.
        $cfg = ExpeditionConfig::sanitize(['black_hole_per_mille' => 3, 'incident_per_mille' => 20, 'pirate_per_mille' => 977,
            'find_ships_pct' => 100]);
        self::assertSame(ExpeditionRules::EVENT_PIRATES, ExpeditionRules::hourEvent(1000, $cfg));
        self::assertSame(ExpeditionRules::REWARD_SHIPS, ExpeditionRules::rewardKind(100, $cfg));
        self::assertSame(0, $cfg['find_resources_pct']);
    }

    public function testSanitizeKeepsTheFindsWithinOneHundred(): void
    {
        $settings = ExpeditionConfig::sanitize(['find_ships_pct' => 80, 'find_resources_pct' => 50]);

        self::assertSame(80, $settings['find_ships_pct']);
        self::assertSame(20, $settings['find_resources_pct'], 'resources are cut first');
        self::assertSame(0, ExpeditionConfig::nothingPercent($settings));
        self::assertSame(15, ExpeditionConfig::nothingPercent(['find_ships_pct' => 85, 'find_resources_pct' => 0]));
    }

    public function testValidateReportsOutOfRangeAndBadSums(): void
    {
        $input = ExpeditionConfig::defaults();
        $input['max_hold_hours'] = 25;
        $input['ransom_pct'] = '12.5';
        $input['theft_share_pct'] = '';
        self::assertSame([
            ['range', 'max_hold_hours'],
            ['range', 'ransom_pct'],
            ['range', 'theft_share_pct'],
        ], ExpeditionConfig::validate($input));

        $input = ExpeditionConfig::defaults();
        $input['black_hole_per_mille'] = 500;
        $input['pirate_per_mille'] = 501;
        $input['find_ships_pct'] = 60;
        $input['find_resources_pct'] = 41;
        self::assertSame([['events_sum', 'events'], ['finds_sum', 'finds']], ExpeditionConfig::validate($input));
    }

    public function testRulesHonourCustomHourlyOdds(): void
    {
        $cfg = ['black_hole_per_mille' => 0, 'incident_per_mille' => 100, 'pirate_per_mille' => 400,
            'minor_find_per_mille' => 100, 'flavour_per_mille' => 80, 'mines_per_mille' => 0, 'nebula_per_mille' => 0];

        self::assertSame(ExpeditionRules::EVENT_INCIDENT, ExpeditionRules::hourEvent(1, $cfg));
        self::assertSame(ExpeditionRules::EVENT_INCIDENT, ExpeditionRules::hourEvent(100, $cfg));
        self::assertSame(ExpeditionRules::EVENT_PIRATES, ExpeditionRules::hourEvent(101, $cfg));
        self::assertSame(ExpeditionRules::EVENT_PIRATES, ExpeditionRules::hourEvent(500, $cfg));
        self::assertSame(ExpeditionRules::EVENT_MINOR_FIND, ExpeditionRules::hourEvent(501, $cfg));
        self::assertSame(ExpeditionRules::EVENT_FLAVOUR, ExpeditionRules::hourEvent(601, $cfg));
        self::assertSame(ExpeditionRules::EVENT_CONTINUE, ExpeditionRules::hourEvent(681, $cfg));
        $quiet = ['minor_find_per_mille' => 0, 'flavour_per_mille' => 0] + $cfg;
        self::assertSame(ExpeditionRules::EVENT_CONTINUE, ExpeditionRules::hourEvent(501, $quiet));

        // A sure black hole ends the first hour.
        $trip = ExpeditionRules::runHours(4, function () {
            self::fail('No pirates expected.');
        }, function () {
            self::fail('No calm hour expected.');
        }, $this->always(500), ['black_hole_per_mille' => 1000]);
        self::assertSame(ExpeditionRules::OUTCOME_BLACK_HOLE, $trip['outcome']);
        self::assertSame(1, $trip['hours']);

        // No events at all: every hour is calm.
        $calm = 0;
        $trip = ExpeditionRules::runHours(3, function () {
            self::fail('No pirates expected.');
        }, function () use (&$calm) {
            $calm++;
        }, $this->always(1), ['black_hole_per_mille' => 0, 'incident_per_mille' => 0, 'pirate_per_mille' => 0,
            'minor_find_per_mille' => 0, 'flavour_per_mille' => 0]);
        self::assertSame(ExpeditionRules::OUTCOME_GOAL, $trip['outcome']);
        self::assertSame(3, $calm);
    }

    public function testRulesHonourCustomHoldCap(): void
    {
        // A lower cap shortens every hold the radar allows; a higher one never adds to the radar's limit.
        $short = ['max_hold_hours' => 3];
        $long = ['max_hold_hours' => 24];
        for ($radar = 0; $radar <= 12; $radar++) {
            self::assertSame(min(3, ExpeditionRules::maxHoldHours($radar)), ExpeditionRules::maxHoldHours($radar, $short), "radar $radar");
            self::assertSame(1, ExpeditionRules::maxHoldHours($radar, ['max_hold_hours' => 1]), "radar $radar");
            self::assertSame(ExpeditionRules::maxHoldHours($radar), ExpeditionRules::maxHoldHours($radar, $long), "radar $radar");
        }
        // The hours held follow the configured cap.
        self::assertSame(3, ExpeditionRules::holdHours(10 * 3600, 1, false, $short));
        self::assertSame(10, ExpeditionRules::holdHours(10 * 3600, 1, false, $long));
        self::assertSame(ExpeditionRules::holdCap(), ExpeditionRules::holdHours(30 * 3600, 1), 'defaults cap at the default hold');
    }

    public function testFindMultiplierExtendsPastTheTable(): void
    {
        $table = ExpeditionRules::FIND_MULTIPLIER;
        $last = max(array_keys($table));
        self::assertSame($table[$last], ExpeditionRules::findMultiplier($last));
        $step = $table[$last] - $table[$last - 1];
        self::assertEqualsWithDelta($table[$last] + 2 * $step, ExpeditionRules::findMultiplier($last + 2), 1e-9);

        $long = ['max_hold_hours' => $last + 2];
        self::assertEqualsWithDelta(1000 * ExpeditionRules::findMultiplier($last + 2) / ($last + 2), ExpeditionRules::rollBudget(1000, $last + 2, $long), 1e-9);
        $cap = ExpeditionRules::holdCap();
        self::assertEqualsWithDelta(1000 * ExpeditionRules::findMultiplier($cap) / $cap, ExpeditionRules::rollBudget(1000, $cap + 2), 1e-9, 'defaults clamp to the default hold');
        // Each extra hour keeps raising the per-hour budget.
        self::assertGreaterThan(ExpeditionRules::rollBudget(1000, $last, $long), ExpeditionRules::rollBudget(1000, $last + 2, $long));
    }
}
