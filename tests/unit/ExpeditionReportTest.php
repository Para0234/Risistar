<?php

namespace Risistar\Tests\Unit;

use Database;
use ExpeditionRules;

/**
 * Plays the real expedition stay event (tests/unit/fixtures/ExpeditionMissionHarness.php) with
 * settings that make the wanted case sure, or repeats it until the case happens.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class ExpeditionReportTest extends UnitTestCase
{
    // 100 small cargos: 400,000 points, 500,000 hold.
    private const FLEET = [202 => 100];

    private const CALM = [
        'black_hole_per_mille' => 0, 'incident_per_mille' => 0, 'pirate_per_mille' => 0,
        'minor_find_per_mille' => 0, 'flavour_per_mille' => 0,
        'find_ships_pct' => 0, 'find_resources_pct' => 0, 'big_find_pct' => 0, 'theft_chance_pct' => 0,
        'mines_per_mille' => 0, 'nebula_per_mille' => 0, 'current_pct' => 0, 'tow_pct' => 0, 'convoy_pct' => 0,
    ];

    protected function setUp(): void
    {
        require_once __DIR__.'/fixtures/ExpeditionMissionHarness.php';
        Database::reset();
        \ExpeditionHarnessMission::$lng = \expeditionHarnessLanguage('fr');
        $GLOBALS['pricelist'] = [
            202 => ['capacity' => 5000, 'cost' => [901 => 2000, 902 => 2000, 903 => 0]],
            210 => ['capacity' => 0, 'cost' => [901 => 0, 902 => 1000, 903 => 0]],
            240 => ['capacity' => 50, 'cost' => [901 => 2000, 902 => 1000, 903 => 0]],
            242 => ['capacity' => 800, 'cost' => [901 => 16000, 902 => 7000, 903 => 2000]],
            251 => ['capacity' => 1000, 'cost' => [901 => 80000, 902 => 30000, 903 => 0]],
        ];
    }

    private function run6(array $settings, array $ships = self::FLEET, array $cargo = []): array
    {
        return \expeditionHarnessRun($ships, 6, $cargo, $settings + self::CALM);
    }

    private static function points(array $fleet): float
    {
        return ExpeditionRules::fleetPoints(\FleetFunctions::unserialize($fleet['fleet_array']), $GLOBALS['pricelist']);
    }

    private static function carried(array $fleet): float
    {
        return $fleet['fleet_resource_metal'] + $fleet['fleet_resource_crystal'] + $fleet['fleet_resource_deuterium'];
    }

    public function testAResourceFindFillsTheHoldUpToItsCap(): void
    {
        $trip = $this->run6(['find_resources_pct' => 100]);

        self::assertGreaterThan(0, self::carried($trip['fleet']));

        // Six searches are worth more than 1 % of the fleet's points: the cap cuts them.
        $capped = self::carried($this->run6(['find_resources_pct' => 100, 'loot_cap_pct' => 1])['fleet']);
        self::assertGreaterThan(0, $capped);
        self::assertLessThanOrEqual(0.01 * 400000, $capped);
    }

    public function testAFullHoldIsRobbedOfEverything(): void
    {
        // A full hold is robbed of everything on the first calm hour; the searches find nothing.
        $trip = $this->run6(['theft_chance_pct' => 100, 'theft_share_pct' => 100], self::FLEET, [901 => 500000]);

        self::assertSame(0.0, (float) self::carried($trip['fleet']));
    }

    public function testCalmHoursAreDrawnWithoutProtection(): void
    {
        // Six calm hours in a row stay calm: no hour is turned into a small find.
        $trip = $this->run6([]);
        self::assertSame(0.0, (float) self::carried($trip['fleet']));
    }

    public function testSmallFindsGoStraightIntoTheFreeHold(): void
    {
        $trip = $this->run6(['minor_find_per_mille' => 1000, 'minor_find_value_pct' => 0.15]);

        // Six finds of 0.15 % x 0.5 to 1.5 of 400,000 points: 300 to 900 each.
        $carried = self::carried($trip['fleet']);
        self::assertGreaterThanOrEqual(6 * 300, $carried);
        self::assertLessThanOrEqual(6 * 900, $carried);
    }

    public function testAFleetWithoutRoomCarriesNothing(): void
    {
        $trip = $this->run6(['minor_find_per_mille' => 1000], [210 => 50]);

        self::assertSame(0.0, (float) self::carried($trip['fleet']));
    }

    public function testFlavourHoursAreTextOnly(): void
    {
        $trip = $this->run6(['flavour_per_mille' => 1000]);

        self::assertSame(self::FLEET, \FleetFunctions::unserialize($trip['fleet']['fleet_array']));
        self::assertSame(0.0, (float) self::carried($trip['fleet']));
    }

    public function testABigFindIsPaidAtTheGoalWithinItsCap(): void
    {
        $trip = $this->run6(['big_find_pct' => 100, 'loot_cap_pct' => 15]);

        $found = self::points($trip['fleet']) - 400000;
        self::assertGreaterThan(0, $found);
        // Ships found stay under the usual reward cap (15 % of the fleet here), big finds included.
        self::assertLessThanOrEqual(0.15 * 400000, $found);
    }

    public function testTheOwnersRadarLimitsTheShipsFound(): void
    {
        // Radar 0 opens the first tier only, whatever the budget; the other trips of this class fly with radar 5.
        $trip = \expeditionHarnessRun(self::FLEET, 6, [], ['big_find_pct' => 100] + self::CALM, ['exploration_radar' => 0]);
        $found = array_diff_key(\FleetFunctions::unserialize($trip['fleet']['fleet_array']), self::FLEET);

        self::assertSame([ExpeditionRules::SHIP_LADDER[1]], array_keys($found));
    }

    public function testOwnerRankAndLaunchValueBothSetAFloorEvenAfterLosses(): void
    {
        $ships = self::FLEET;
        $sent = ExpeditionRules::fleetPoints($ships, $GLOBALS['pricelist']);
        $points = $sent / \Config::$values['stat_settings'];
        $mission = new \ExpeditionHarnessMission(['fleet_owner' => 1]);
        $read = \Closure::bind(function () use ($sent) {
            $this->db = Database::get();
            $this->config = \Config::get();
            $this->sentPoints = $sent;
            return $this->ownerFleetPoints([202 => 1]);
        }, $mission, \MissionCaseExpedition::class);
        foreach ([0, $points / 2, 2 * $points] as $ranked) {
            Database::get()->fleetPoints = $ranked;
            self::assertEquals(max($points, $ranked), $read());
        }
    }

    public function testAMinefieldDestroysTheSmallestShipsFirstAndOneShipAlwaysSurvives(): void
    {
        $prices = $GLOBALS['pricelist'];
        // 20 % of 30,000 + 250,000 points: all 10 Essaims (3,000 each), then a few Frelons (25,000 each).
        $lost = ExpeditionRules::minefieldLosses([240 => 10, 242 => 10], $prices, 0.2, static fn ($min, $max) => $min);
        self::assertSame(10, $lost[240]);
        self::assertArrayHasKey(242, $lost);
        self::assertLessThan(10, $lost[242]);
        // A lone ship is never destroyed, a fleet keeps at least one ship.
        self::assertSame([], ExpeditionRules::minefieldLosses([251 => 1], $prices, 0.5));
        self::assertSame([240 => 2], ExpeditionRules::minefieldLosses([240 => 3], $prices, 1.0));
    }

    public function testAMinefieldTripLosesSmallShipsAndKeepsTheHoldWithinWhatIsLeft(): void
    {
        $trip = $this->run6(['mines_per_mille' => 1000], [240 => 20, 251 => 2]);
        $ships = \FleetFunctions::unserialize($trip['fleet']['fleet_array']);
        self::assertLessThan(20, $ships[240] ?? 0);
        self::assertSame(2, $ships[251]);
    }

    public function testANebulaHourFindsNothingAtTheEnd(): void
    {
        $trip = $this->run6(['nebula_per_mille' => 1000, 'find_ships_pct' => 100]);
        self::assertSame(self::FLEET, \FleetFunctions::unserialize($trip['fleet']['fleet_array']));
    }

    public function testLastHourEventsOnlyHappenInTheLastHourAndChangeTheFlightHome(): void
    {
        $plannedFlight = 3600;
        $trip = $this->run6(['current_pct' => 100]);
        $fleet = $trip['fleet'];
        $flight = $fleet['fleet_end_time'] - $fleet['fleet_end_stay'];
        self::assertGreaterThanOrEqual(0.7 * $plannedFlight - 1, $flight);
        self::assertLessThanOrEqual(0.9 * $plannedFlight + 1, $flight);

        $trip = $this->run6(['tow_pct' => 100]);
        $fleet = $trip['fleet'];
        self::assertGreaterThan(self::points(['fleet_array' => \MissionCaseExpedition::packFleet(self::FLEET)]), self::points($fleet), 'towed ships join the fleet');
        self::assertGreaterThanOrEqual($plannedFlight + 900, $fleet['fleet_end_time'] - $fleet['fleet_end_stay']);
        self::assertLessThanOrEqual(0.15 * 400000, self::points($fleet) - 400000, 'inside the reward cap');

        $trip = $this->run6(['convoy_pct' => 100]);
        $fleet = $trip['fleet'];
        self::assertGreaterThan(0, self::carried($fleet), 'the convoy pays in resources');
        self::assertLessThanOrEqual(0.15 * 400000, self::carried($fleet), 'inside the reward cap');
        self::assertGreaterThanOrEqual($plannedFlight + 900, $fleet['fleet_end_time'] - $fleet['fleet_end_stay']);
    }

    public function testIncidentReturnsWithAllLoadedResourcesAndNoFinalSearch(): void
    {
        $cargo = [901 => 33, 902 => 22, 903 => 11];
        $trip = $this->run6(['incident_per_mille' => 1000, 'find_ships_pct' => 100], self::FLEET, $cargo);
        $fleet = $trip['fleet'];
        self::assertEquals(FLEET_RETURN, $fleet['fleet_mess']);
        self::assertNull($fleet['fleet_expedition_state']);
        self::assertEquals(array_sum($cargo), self::carried($fleet));
        // No final search: the ships found at the goal never join.
        self::assertSame(self::FLEET, \FleetFunctions::unserialize($fleet['fleet_array']));
        // An incident can strike in the first hour, at its drawn minute.
        self::assertGreaterThanOrEqual($fleet['fleet_start_time'] + 60, $fleet['fleet_end_stay']);
        self::assertLessThanOrEqual($fleet['fleet_start_time'] + 6 * 3600, $fleet['fleet_end_stay']);
    }

    public function testNoRecoveryFlagSkipsHiddenRecoveryWhileKeepingGoalRewards(): void
    {
        $runWithState = function (bool $noRecovery, array $settings): array {
            $db = Database::get();
            $db->settings = json_encode($settings + self::CALM);
            $db->user = [
                'id' => 1, 'military_tech' => 0, 'defence_tech' => 0, 'shield_tech' => 0,
                'exploration_radar' => 0, 'quantum_radar' => 0, 'lang' => 'fr',
            ];
            \ExpeditionConfig::clearCache();
            \PlayerUtil::$messages = [];

            $survivors = [202 => 40]; // 160,000 pts left out of 400,000 sent => 240,000 pts lost.
            $start = 1000000;
            $state = [
                'hour' => 1, 'hadFight' => true, 'lines' => [], 'bigFinds' => [1 => !empty($settings['big_find_pct'])],
                'sentPoints' => 400000, 'pointsBefore' => 400000, 'cargoBefore' => 0,
                'fleetBefore' => self::FLEET, 'holdBefore' => [901 => 0, 902 => 0, 903 => 0],
                'breakdown' => 0.0, 'usedLines' => [], 'lastFight' => null, 'metPirates' => true,
                'nebula' => [], 'lastHour' => [], 'shipsLost' => [202 => 60], 'noRecovery' => $noRecovery,
            ];
            $fleet = [
                'fleet_id' => 1, 'fleet_owner' => 1, 'fleet_mission' => 15, 'fleet_universe' => 1,
                'fleet_array' => \MissionCaseExpedition::packFleet($survivors), 'fleet_amount' => 40,
                'start_time' => $start - 3600, 'fleet_start_time' => $start, 'fleet_end_stay' => $start + 3600,
                'fleet_end_time' => $start + 7200,
                'fleet_start_galaxy' => 1, 'fleet_start_system' => 1, 'fleet_start_planet' => 1, 'fleet_start_type' => 1,
                'fleet_end_galaxy' => 1, 'fleet_end_system' => 1, 'fleet_end_planet' => 16, 'fleet_end_type' => 1,
                'fleet_resource_metal' => 0, 'fleet_resource_crystal' => 0, 'fleet_resource_deuterium' => 0,
                'fleet_resource_darkmatter' => 0, 'fleet_mess' => FLEET_HOLD,
                'fleet_expedition_state' => json_encode($state),
            ];
            $mission = new \ExpeditionHarnessMission($fleet);
            $mission->EndStayEvent();
            return $mission->_fleet;
        };

        // 1 % cap on 160,000 surviving pts = 1,600 pts (below one 3,000-pt Essaim), while uncapped recovery is >= 60,000 pts.
        $withRecovery = $runWithState(false, ['find_ships_pct' => 100, 'loot_cap_pct' => 1]);
        self::assertGreaterThan(1600, self::points($withRecovery) - 160000);

        $withoutRecovery = $runWithState(true, ['find_ships_pct' => 100, 'loot_cap_pct' => 1]);
        self::assertLessThanOrEqual(1600, self::points($withoutRecovery) - 160000);

        // Normal goal rewards and spotted big finds are still paid when hidden recovery is waived.
        $normalPaid = $runWithState(true, ['find_ships_pct' => 100, 'big_find_pct' => 100, 'loot_cap_pct' => 15]);
        $gained = self::points($normalPaid) - 160000;
        self::assertGreaterThan(0, $gained);
        self::assertLessThanOrEqual(0.15 * 160000, $gained);
    }
}
