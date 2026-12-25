<?php

namespace Risistar\Tests\Unit;

use ExpeditionConfig;
use ExpeditionRules;

require_once __DIR__.'/../../includes/classes/ExpeditionRules.class.php';
require_once __DIR__.'/../../includes/classes/ExpeditionPirateFleet.class.php';
require_once __DIR__.'/../../includes/classes/ExpeditionConfig.class.php';

/**
 * The mechanics of ExpeditionRules. Tuning values are passed in explicitly (or read from the defaults), so a
 * balance change in ExpeditionRules does not break these tests; only a change of the rules does.
 */
class ExpeditionRulesTest extends UnitTestCase
{
    // Hourly odds the trip tests play with, whatever the S20 defaults are.
    private const ODDS = [
        'black_hole_per_mille' => 3, 'incident_per_mille' => 20, 'pirate_per_mille' => 70,
        'minor_find_per_mille' => 100, 'flavour_per_mille' => 80,
        'mines_per_mille' => 0, 'nebula_per_mille' => 0, 'current_pct' => 0, 'tow_pct' => 0, 'convoy_pct' => 0,
    ];

    // Test prices of the ladder tiers, cheapest first (M + C + D points): 3,000, 25,000, 110,000, 132,500,
    // 137,000, 13.5 M and 565 M.
    private const TIER_COSTS = [
        1 => [901 => 2000, 902 => 1000, 903 => 0],
        2 => [901 => 16000, 902 => 7000, 903 => 2000],
        3 => [901 => 80000, 902 => 30000, 903 => 0],
        4 => [901 => 40000, 902 => 42500, 903 => 50000],
        5 => [901 => 60000, 902 => 60000, 903 => 17000],
        6 => [901 => 10000000, 902 => 2000000, 903 => 1500000],
        7 => [901 => 375000000, 902 => 130000000, 903 => 60000000],
    ];

    /** @var array<int, array{cost: array<int, int>}> ladder ship => price */
    private $prices = [];

    protected function setUp(): void
    {
        $this->prices = [];
        foreach (ExpeditionRules::SHIP_LADDER as $tier => $shipId) {
            self::assertArrayHasKey($tier, self::TIER_COSTS, 'The test prices cover every ladder tier.');
            $this->prices[$shipId] = ['cost' => self::TIER_COSTS[$tier]];
        }
    }

    /** The ship of a ladder tier. */
    private static function ship(int $tier): int
    {
        return ExpeditionRules::SHIP_LADDER[$tier];
    }

    /** A random source that replays $values, then fails the test if asked for more. */
    private function sequence(array $values): callable
    {
        return function (int $min, int $max) use (&$values): int {
            self::assertNotEmpty($values, 'Asked for more draws than the test planned.');
            $value = array_shift($values);
            self::assertGreaterThanOrEqual($min, $value);
            self::assertLessThanOrEqual($max, $value);
            return $value;
        };
    }

    /** A random source that answers the top of the range first, then 1. */
    private function topThenOne(): callable
    {
        $first = true;
        return static function (int $min, int $max) use (&$first): int {
            if ($first) {
                $first = false;
                return $max;
            }
            return max($min, min(1, $max));
        };
    }

    public function testHourlyDrawsFollowThePerThousandOddsInOrder(): void
    {
        // Rolls 1 to 1,000 give each event as many rolls as its odds, black hole first and calm last.
        $order = [ExpeditionRules::EVENT_BLACK_HOLE, ExpeditionRules::EVENT_INCIDENT, ExpeditionRules::EVENT_PIRATES,
            ExpeditionRules::EVENT_MINOR_FIND, ExpeditionRules::EVENT_FLAVOUR, ExpeditionRules::EVENT_MINES,
            ExpeditionRules::EVENT_NEBULA, ExpeditionRules::EVENT_CONTINUE];
        $odds = ExpeditionConfig::defaults();
        $expected = array_filter(array_combine($order, [
            $odds['black_hole_per_mille'], $odds['incident_per_mille'], $odds['pirate_per_mille'],
            $odds['minor_find_per_mille'], $odds['flavour_per_mille'], $odds['mines_per_mille'],
            $odds['nebula_per_mille'], ExpeditionConfig::calmPerMille($odds),
        ]));

        $counts = [];
        $previous = 0;
        for ($roll = 1; $roll <= 1000; $roll++) {
            $event = ExpeditionRules::hourEvent($roll);
            $counts[$event] = ($counts[$event] ?? 0) + 1;
            $rank = array_search($event, $order, true);
            self::assertGreaterThanOrEqual($previous, $rank, "roll $roll");
            $previous = $rank;
        }
        self::assertSame($expected, $counts);
    }

    public function testOneDrawPerHourHeldAndTheGoalAfterTheLastHour(): void
    {
        $continued = [];
        $trip = ExpeditionRules::runHours(
            6,
            function () { self::fail('No pirates were drawn.'); },
            function (int $hour) use (&$continued) { $continued[] = $hour; },
            $this->sequence([500000, 94000, 1000000, 200000, 777000, 999000]),
            self::ODDS
        );
        self::assertSame(ExpeditionRules::OUTCOME_GOAL, $trip['outcome']);
        self::assertSame(6, $trip['hours']);
        self::assertSame([1, 2, 3, 4, 5, 6], $continued);
        self::assertCount(6, $trip['events']);
    }

    public function testAWonFightCarriesOnAndTheNextHoursAreStillDrawn(): void
    {
        $fights = [];
        $trip = ExpeditionRules::runHours(
            3,
            function (int $hour) use (&$fights) { $fights[] = $hour; return ExpeditionRules::VERDICT_CONTINUE; },
            function () {},
            $this->sequence([50000, 24000, 500000]),
            self::ODDS
        );
        self::assertSame(ExpeditionRules::OUTCOME_GOAL, $trip['outcome']);
        self::assertSame([1, 2], $fights);
        self::assertSame([1 => 'pirates', 2 => 'pirates', 3 => 'continue'], $trip['events']);
    }

    public function testIncidentEndsTheTripWithoutFurtherDraws(): void
    {
        $trip = ExpeditionRules::runHours(5, function () { self::fail('No pirates.'); }, function () {}, $this->sequence([500000, 5000]), self::ODDS);
        self::assertSame(['outcome' => ExpeditionRules::OUTCOME_INCIDENT, 'hours' => 2, 'events' => [1 => 'continue', 2 => 'incident']], $trip);
    }

    public function testBlackHoleEndsTheTrip(): void
    {
        $trip = ExpeditionRules::runHours(4, function () { self::fail('No pirates.'); }, function () {}, $this->sequence([999000, 999000, 1000]), self::ODDS);
        self::assertSame(ExpeditionRules::OUTCOME_BLACK_HOLE, $trip['outcome']);
        self::assertSame(3, $trip['hours']);
    }

    public function testFightThatSendsTheFleetHomeOrDestroysItEndsTheTrip(): void
    {
        $home = ExpeditionRules::runHours(6, function () { return ExpeditionRules::VERDICT_HOME; }, function () {}, $this->sequence([999000, 60000]), self::ODDS);
        self::assertSame([ExpeditionRules::OUTCOME_HOME, 2], [$home['outcome'], $home['hours']]);

        $lost = ExpeditionRules::runHours(6, function () { return ExpeditionRules::VERDICT_DESTROYED; }, function () {}, $this->sequence([60000]), self::ODDS);
        self::assertSame([ExpeditionRules::OUTCOME_DESTROYED, 1], [$lost['outcome'], $lost['hours']]);
    }

    public function testIncidentRiskIsPerTripAndOnlyCombatRaisesIt(): void
    {
        $base = ExpeditionRules::INCIDENT_PER_MILLE / 1000;
        foreach (range(1, ExpeditionRules::MAX_HOLD_HOURS) as $hours) {
            foreach ([false, true] as $hadFight) {
                $hourly = ExpeditionRules::incidentChance($hours, $hadFight);
                self::assertEqualsWithDelta($base * ($hadFight ? 2 : 1), 1 - (1 - $hourly) ** $hours, 1e-10);
            }
        }
        $cfg = ['incident_per_mille' => 100, 'pirate_per_mille' => 500, 'black_hole_per_mille' => 0];
        foreach ([ExpeditionRules::VERDICT_CONTINUE, ExpeditionRules::VERDICT_BRIBED] as $verdict) {
            $hour = ExpeditionRules::playHour(1, fn () => $verdict, fn () => null, $this->sequence([300000]), $cfg, null, 0, 2);
            self::assertSame($verdict !== ExpeditionRules::VERDICT_BRIBED, $hour['hadFight']);
            $next = ExpeditionRules::playHour(2, fn () => $verdict, fn () => null, $this->sequence([75000]),
                $cfg, null, 0, 2, $hour['hadFight']);
            self::assertSame($hour['hadFight'], $next['event'] === ExpeditionRules::EVENT_INCIDENT);
        }
    }

    public function testIncidentDetoursDependOnTheKindAndTheOutwardFlight(): void
    {
        self::assertSame(0, ExpeditionRules::incidentDetour(3, 600, $this->sequence([])));
        self::assertSame(1200, ExpeditionRules::incidentDetour(1, 600, $this->sequence([1200])));
        $short = ExpeditionRules::incidentDetour(2, 1, $this->sequence([50]));
        $long = ExpeditionRules::incidentDetour(2, 100000, $this->sequence([50]));
        self::assertSame($short, ExpeditionRules::incidentDetour(2, 2, $this->sequence([50])));
        self::assertSame($long, ExpeditionRules::incidentDetour(2, 200000, $this->sequence([50])));
        self::assertSame(2 * ExpeditionRules::incidentDetour(2, 3000, $this->sequence([50])),
            ExpeditionRules::incidentDetour(2, 6000, $this->sequence([50])));
    }

    public function testHoursHeldComeFromTheStayAndTheHoldSpeed(): void
    {
        $cap = ['max_hold_hours' => 6];
        self::assertSame(1, ExpeditionRules::holdHours(3600, 1, false, $cap));
        self::assertSame(6, ExpeditionRules::holdHours(6 * 3600, 1, false, $cap));
        // A hold speed of 2 halves the real stay of each hour.
        self::assertSame(4, ExpeditionRules::holdHours(2 * 3600, 2, false, $cap));
        // Never below one hour, never above the cap.
        self::assertSame(1, ExpeditionRules::holdHours(60, 1, false, $cap));
        self::assertSame(6, ExpeditionRules::holdHours(32 * 3600, 1, false, $cap));
    }

    public function testAnUnmetRequirementClosesItsShipAndEveryShipAbove(): void
    {
        $top = count(ExpeditionRules::SHIP_LADDER);
        $all = function ($shipId) { return true; };
        self::assertSame($top, ExpeditionRules::reachableTier($top, $all));
        self::assertSame(3, ExpeditionRules::reachableTier(3, $all), 'never above the radar tier');

        // The Mirage (tier 4) lacks its drive: the radar's tier 6 falls to the Epervier, tier 3.
        $noMirage = function ($shipId) { return $shipId !== ExpeditionRules::SHIP_LADDER[4]; };
        self::assertSame(3, ExpeditionRules::reachableTier(6, $noMirage));
        self::assertSame(2, ExpeditionRules::reachableTier(2, $noMirage));

        // Nothing met: the Essaim stays open.
        self::assertSame(1, ExpeditionRules::reachableTier($top, function ($shipId) { return false; }));
    }

    public function testLadderTiersRunFromOneWithoutRepeats(): void
    {
        $ladder = ExpeditionRules::SHIP_LADDER;
        self::assertSame(range(1, count($ladder)), array_keys($ladder));
        self::assertSame(array_values($ladder), array_values(array_unique($ladder)));
    }

    public function testEachRadarLevelReachesExactlyItsTiers(): void
    {
        // A budget that buys anything; the top tier draw gives maxTier, then every tier below gets ships.
        $budget = 1e12;
        foreach ([0, 1] as $quantum) {
            for ($radar = 0; $radar <= ExpeditionRules::RAGNAROK_RADAR_LEVEL + 1; $radar++) {
                $top = ExpeditionRules::maxTier($radar, $quantum);
                $found = ExpeditionRules::findShips($budget, $top, $this->prices, $this->topThenOne());
                $ships = array_reverse(array_values(array_slice(ExpeditionRules::SHIP_LADDER, 0, $top)));
                self::assertSame($ships, array_keys($found), "radar $radar quantum $quantum");
                self::assertGreaterThan(0, min($found));
            }
        }
    }

    public function testFindBudgetSpendsDownTheLadder(): void
    {
        $budget = 400000;
        $found = ExpeditionRules::findShips($budget, 4, $this->prices, $this->topThenOne());
        foreach (range(4, 2) as $tier) {
            $ship = self::ship($tier);
            $cost = ExpeditionRules::points($this->prices[$ship]['cost']);
            $affordable = intdiv($budget, $cost);
            self::assertSame(max(1, intdiv($affordable, 2)), $found[$ship]); // topThenOne keeps a single one
            $budget -= $found[$ship] * $cost;
        }
        self::assertLessThanOrEqual($budget, ExpeditionRules::fleetPoints([self::ship(1) => $found[self::ship(1)]], $this->prices));
        self::assertSame(15, ExpeditionRules::lastRungAmount(20, $this->sequence([725, 500000])));
        self::assertSame(14, ExpeditionRules::lastRungAmount(20, $this->sequence([725, 500001])));
    }

    public function testShipBudgetUsesTheDrawnBand(): void
    {
        $shares = ExpeditionRules::SHIP_BUDGET_SHARES;
        $roll = 0;
        foreach (ExpeditionRules::SHIP_BUDGET_WEIGHTS as $band => $weight) {
            $roll += $weight;
            self::assertEquals(floor(8000 * $shares[$band]), ExpeditionRules::shipBudget(8000, $this->sequence([$roll])), "roll $roll");
        }
    }

    public function testRollBudgetSplitsTheMultiplierOverTheHours(): void
    {
        // The multiplier table covers every hour up to the longest hold.
        self::assertSame(range(1, ExpeditionRules::MAX_HOLD_HOURS), array_keys(ExpeditionRules::FIND_MULTIPLIER));
        foreach (ExpeditionRules::FIND_MULTIPLIER as $hours => $multiplier) {
            self::assertEqualsWithDelta($multiplier * 1000 / $hours, ExpeditionRules::rollBudget(1000, $hours), 1e-9, "$hours h");
        }
        // The table is tuned on the gain per hour of trip (pirates and recovery included), not on the budget per
        // roll: from 2 h on, a longer hold still has a larger budget per roll.
        for ($hours = 3; $hours <= ExpeditionRules::MAX_HOLD_HOURS; $hours++) {
            self::assertGreaterThan(ExpeditionRules::rollBudget(1000, $hours - 1), ExpeditionRules::rollBudget(1000, $hours), "$hours h");
        }
    }

    public function testExpeditionPointsCountDeuterium(): void
    {
        self::assertEquals((132500 + 25000 * 2) / 10, ExpeditionRules::expeditionPoints([self::ship(4) => 1, self::ship(2) => 2], $this->prices));
    }

    public function testRewardRollIsShipsResourcesOrNothing(): void
    {
        $odds = ExpeditionConfig::defaults();
        $expected = array_filter([
            ExpeditionRules::REWARD_SHIPS => $odds['find_ships_pct'],
            ExpeditionRules::REWARD_RESOURCES => $odds['find_resources_pct'],
            ExpeditionRules::REWARD_NOTHING => ExpeditionConfig::nothingPercent($odds),
        ]);
        $counts = [];
        for ($roll = 1; $roll <= 100; $roll++) {
            $kind = ExpeditionRules::rewardKind($roll);
            $counts[$kind] = ($counts[$kind] ?? 0) + 1;
        }
        self::assertSame($expected, $counts);
        self::assertSame(ExpeditionRules::REWARD_RESOURCES, ExpeditionRules::rewardKind(90, ['find_ships_pct' => 85, 'find_resources_pct' => 8]));
    }

    public function testResourceFindPicksOneResource(): void
    {
        // Common band factor 30; type roll 1 then 4: metal at full rate.
        self::assertEquals([901 => 30 * ExpeditionRules::resourceBase(2000000)], ExpeditionRules::findResources(2000000, $this->sequence([50, 30, 1, 4])));
        // Type roll 1 then 2: crystal at half rate.
        self::assertEquals([902 => 15 * ExpeditionRules::resourceBase(2000000)], ExpeditionRules::findResources(2000000, $this->sequence([50, 30, 1, 2])));
        // Type roll 1 then 1: deuterium at a third, jackpot band factor 150.
        self::assertEquals([903 => 50 * ExpeditionRules::resourceBase(2000000)], ExpeditionRules::findResources(2000000, $this->sequence([0, 150, 1, 1])));
        // Type roll 2: metal only.
        self::assertEquals([901 => 60 * ExpeditionRules::resourceBase(2000000)], ExpeditionRules::findResources(2000000, $this->sequence([5, 60, 2])));
    }

    public function testRewardCapsKeepShipsAndResourcesUnderTheirLimit(): void
    {
        // 300,000 points of room: 2 tier 4 ships fit (265,000), then 11 tier 1 ships (33,000).
        self::assertSame([self::ship(4) => 2, self::ship(1) => 11], ExpeditionRules::capShips([self::ship(4) => 5, self::ship(1) => 20], $this->prices, 300000));
        self::assertSame([], ExpeditionRules::capShips([self::ship(6) => 1], $this->prices, 1000000));

        self::assertEquals([901 => 500, 902 => 250, 903 => 0], ExpeditionRules::capResources([901 => 2000, 902 => 1000, 903 => 0], 750));
        self::assertEquals([901 => 20, 902 => 0, 903 => 5], ExpeditionRules::capResources([901 => 20, 902 => 0, 903 => 5], 750));
    }

    public function testBribeIsAShareOfThePiratePointsAcceptedByChance(): void
    {
        $cfg = ['ransom_pct' => 20, 'ransom_accept_pct' => 50];
        self::assertEquals(floor(0.2 * (3 * 132500 + 2 * 3000)), ExpeditionRules::bribeDemand([self::ship(4) => 3, self::ship(1) => 2], $this->prices, $cfg));

        self::assertTrue(ExpeditionRules::bribeAccepted(1000, 1000, $this->sequence([50]), $cfg));
        self::assertFalse(ExpeditionRules::bribeAccepted(1000, 1000, $this->sequence([51]), $cfg));
        // Too little cargo: no offer, no draw.
        self::assertFalse(ExpeditionRules::bribeAccepted(999, 1000, $this->sequence([]), $cfg));
        self::assertFalse(ExpeditionRules::bribeAccepted(0, 0, $this->sequence([]), $cfg));

        self::assertEquals([901 => 3000, 902 => 1000, 903 => 0], ExpeditionRules::takeFromCargo([901 => 6000, 902 => 2000, 903 => 0], 4000));
    }

    public function testRansomAppliesOnlyToMediumBandsAndChargesExactlyTheHigherDemand(): void
    {
        foreach (array_keys(\ExpeditionPirateFleet::SIZE_BANDS) as $size) {
            self::assertSame($size >= 30 && $size <= 75, ExpeditionRules::canBribe($size));
        }
        $pirates = [self::ship(1) => 5];
        $minimum = ExpeditionRules::bribeDemand($pirates, $this->prices);
        self::assertFalse(ExpeditionRules::bribeAccepted(1, $minimum, $this->sequence([])));
        $cargo = [901 => 200003, 902 => 112343, 903 => 10001];
        $total = array_sum($cargo);
        $demand = ExpeditionRules::bribeDemand($pirates, $this->prices, null, $total);
        self::assertEquals(max($minimum, floor(ExpeditionRules::CARGO_RANSOM_SHARE * $total)), $demand);
        self::assertEquals($total - $demand, array_sum(ExpeditionRules::takeFromCargo($cargo, $demand)));
    }

    public function testRobberyChanceGrowsWithHoldFill(): void
    {
        $cfg = ['theft_chance_pct' => 4];
        // Full hold: 4 % (40,000 in a million).
        self::assertTrue(ExpeditionRules::robberyHappens(1000, 1000, $this->sequence([40000]), $cfg));
        self::assertFalse(ExpeditionRules::robberyHappens(1000, 1000, $this->sequence([40001]), $cfg));
        // Quarter full: 1 %.
        self::assertTrue(ExpeditionRules::robberyHappens(250, 1000, $this->sequence([10000]), $cfg));
        self::assertFalse(ExpeditionRules::robberyHappens(250, 1000, $this->sequence([10001]), $cfg));
        // Empty hold: never, without a draw.
        self::assertFalse(ExpeditionRules::robberyHappens(0, 1000, $this->sequence([]), $cfg));
    }

    public function testFightVerdicts(): void
    {
        $cfg = ['retreat_loss_pct' => 50];
        self::assertSame('continue', ExpeditionRules::fightVerdict('a', 0.5, 10, $cfg));
        // A costly win or a draw goes home half the time.
        $home = static fn() => 50;
        $on = static fn() => 51;
        self::assertSame('home', ExpeditionRules::fightVerdict('a', 0.51, 10, $cfg, $home));
        self::assertSame('continue', ExpeditionRules::fightVerdict('a', 0.51, 10, $cfg, $on));
        // A draw is judged like a win.
        self::assertSame('continue', ExpeditionRules::fightVerdict('w', 0.5, 10, $cfg, $home));
        self::assertSame('home', ExpeditionRules::fightVerdict('w', 0.51, 10, $cfg, $home));
        self::assertSame('continue', ExpeditionRules::fightVerdict('w', 0.51, 10, $cfg, $on));
        self::assertSame('home', ExpeditionRules::fightVerdict('r', 0.9, 1, $cfg));
        self::assertSame('destroyed', ExpeditionRules::fightVerdict('r', 1.0, 0, $cfg));

        // In the last hour, a costly win or draw never retreats: the retreat half waives hidden recovery instead.
        self::assertSame(ExpeditionRules::VERDICT_CONTINUE_NO_RECOVERY, ExpeditionRules::fightVerdict('a', 0.51, 10, $cfg, $home, true));
        self::assertSame(ExpeditionRules::VERDICT_CONTINUE_NO_RECOVERY, ExpeditionRules::fightVerdict('w', 0.51, 10, $cfg, $home, true));
        self::assertSame(ExpeditionRules::VERDICT_CONTINUE, ExpeditionRules::fightVerdict('a', 0.51, 10, $cfg, $on, true));
        self::assertSame(ExpeditionRules::VERDICT_CONTINUE, ExpeditionRules::fightVerdict('w', 0.51, 10, $cfg, $on, true));
        self::assertSame(ExpeditionRules::VERDICT_CONTINUE, ExpeditionRules::fightVerdict('a', 0.5, 10, $cfg, $home, true));
        // A defeat or wipe still ends the trip in the last hour.
        self::assertSame(ExpeditionRules::VERDICT_HOME, ExpeditionRules::fightVerdict('r', 0.9, 1, $cfg, $home, true));
        self::assertSame(ExpeditionRules::VERDICT_DESTROYED, ExpeditionRules::fightVerdict('r', 1.0, 0, $cfg, $home, true));
    }

    public function testLastHourContinueNoRecoveryStillReachesTheGoal(): void
    {
        $carriedOn = [];
        $played = ExpeditionRules::playHour(
            3,
            static fn() => ExpeditionRules::VERDICT_CONTINUE_NO_RECOVERY,
            static function () { self::fail('Pirate hour should not call onContinue.'); },
            $this->sequence([30000]),
            self::ODDS,
            static function (int $hour) use (&$carriedOn) { $carriedOn[] = $hour; },
            0.0,
            3,
            false
        );
        self::assertNull($played['outcome']);
        self::assertTrue($played['hadFight']);
        self::assertSame([3], $carriedOn);
    }

    public function testHoursWithoutPiratesPassTheirEventAndEveryHourCarriedOnIsReported(): void
    {
        $continued = [];
        $carriedOn = [];
        $trip = ExpeditionRules::runHours(
            5,
            function () { return ExpeditionRules::VERDICT_CONTINUE; },
            function (int $hour, string $event) use (&$continued) { $continued[$hour] = $event; },
            $this->sequence([100000, 200000, 24000, 900000, 5000]),
            self::ODDS,
            function (int $hour) use (&$carriedOn) { $carriedOn[] = $hour; }
        );
        self::assertSame(ExpeditionRules::OUTCOME_INCIDENT, $trip['outcome']);
        self::assertSame([1 => 'minor_find', 2 => 'flavour', 4 => 'continue'], $continued);
        // The pirate hour the fleet won carries on too; the incident hour does not.
        self::assertSame([1, 2, 3, 4], $carriedOn);

        $carriedOn = [];
        ExpeditionRules::runHours(3, function () { return ExpeditionRules::VERDICT_DESTROYED; }, function () {},
            $this->sequence([500000, 30000]), self::ODDS, function (int $hour) use (&$carriedOn) { $carriedOn[] = $hour; });
        self::assertSame([1], $carriedOn);
    }

    public function testEveryHourIsDrawnOnItsOwnWithoutCalmProtection(): void
    {
        // Six calm draws in a row stay six calm hours.
        $trip = ExpeditionRules::runHours(6, function () { self::fail('No pirates.'); }, function () {},
            $this->sequence([500000, 600000, 700000, 800000, 900000, 1000000]), self::ODDS);
        self::assertSame(array_fill(1, 6, ExpeditionRules::EVENT_CONTINUE), $trip['events']);
    }

    public function testMinorFindIsASmallShareOfTheFleetInOneResource(): void
    {
        $cfg = ['minor_find_value_pct' => 0.15];
        // 0.15 % of 1,000,000 points x 1.0 = 1,500; kind 4 to 6 is metal.
        self::assertEquals([901 => 1500], ExpeditionRules::minorFind(1000000, 1e9, $this->sequence([1000, 4]), $cfg));
        // x 0.5, kind 2 or 3: crystal.
        self::assertEquals([902 => 750], ExpeditionRules::minorFind(1000000, 1e9, $this->sequence([500, 2]), $cfg));
        // x 1.5, kind 1: deuterium, same amount (the value is counted in points).
        self::assertEquals([903 => 2250], ExpeditionRules::minorFind(1000000, 1e9, $this->sequence([1500, 1]), $cfg));
        // Another value share.
        self::assertEquals([901 => 10000], ExpeditionRules::minorFind(1000000, 1e9, $this->sequence([1000, 6]), ['minor_find_value_pct' => 1]));
    }

    public function testMinorFindOnlyFillsTheFreeHold(): void
    {
        self::assertEquals([901 => 1000], ExpeditionRules::minorFind(1000000, 1000, $this->sequence([1000, 5]), ['minor_find_value_pct' => 0.15]));
        // No room: nothing, and no draw.
        self::assertSame([], ExpeditionRules::minorFind(1000000, 0, $this->sequence([])));
        self::assertSame([], ExpeditionRules::minorFind(1000000, 0.5, $this->sequence([])));
        self::assertSame([], ExpeditionRules::minorFind(1000000, -20, $this->sequence([])));
    }

    public function testBigFindChanceBudgetAndCap(): void
    {
        // 0.15 %: 1,500 in a million.
        self::assertTrue(ExpeditionRules::bigFindHappens($this->sequence([1500]), ['big_find_pct' => 0.15]));
        self::assertFalse(ExpeditionRules::bigFindHappens($this->sequence([1501]), ['big_find_pct' => 0.15]));
        self::assertTrue(ExpeditionRules::bigFindHappens($this->sequence([30000]), ['big_find_pct' => 3]));
        self::assertFalse(ExpeditionRules::bigFindHappens($this->sequence([]), ['big_find_pct' => 0]));

        self::assertEqualsWithDelta(50000, ExpeditionRules::bigFindBudget(1000000, ['big_find_value_pct' => 5]), 1e-9);
    }

    public function testBigFindsArePaidOnlyWhenTheTripReachesTheGoal(): void
    {
        $spotted = [2 => true, 5 => true];
        self::assertSame($spotted, ExpeditionRules::bigFindsKept($spotted, ExpeditionRules::OUTCOME_GOAL));
        foreach ([ExpeditionRules::OUTCOME_DESTROYED, ExpeditionRules::OUTCOME_BLACK_HOLE,
                  ExpeditionRules::OUTCOME_INCIDENT, ExpeditionRules::OUTCOME_HOME] as $outcome) {
            self::assertSame([], ExpeditionRules::bigFindsKept($spotted, $outcome), $outcome);
        }
    }

    public function testTripBalanceCountsShipsAndHold(): void
    {
        // Ships found, hold filled: a gain.
        self::assertEquals(['net' => 15000, 'share' => 0.015, 'ships' => 10000, 'cargo' => 5000],
            ExpeditionRules::tripBalance(1000000, 0, 1010000, 5000));
        // Salvage that does not make up for the ships lost: a loss.
        self::assertEquals(['net' => -20000, 'share' => -0.02, 'ships' => -50000, 'cargo' => 30000],
            ExpeditionRules::tripBalance(1000000, 0, 950000, 30000));
        // A lost fleet loses its ships and its cargo.
        self::assertEquals(['net' => -1002000, 'share' => -1.002, 'ships' => -1000000, 'cargo' => -2000],
            ExpeditionRules::tripBalance(1000000, 2000, 0, 0));
        self::assertEquals(['net' => 0, 'share' => 0, 'ships' => 0, 'cargo' => 0], ExpeditionRules::tripBalance(0, 0, 0, 0));
    }

    public function testSalvageNeverTakesMoreThanTheDebris(): void
    {
        // Share set to 100 % and the highest draw (1.5): still at most what the fight left.
        $high = static function ($min, $max) { return $max; };
        $cfg = ExpeditionConfig::defaults();
        $cfg['debris_share_pct'] = 100;

        self::assertSame([901 => 1000.0, 902 => 400.0, 903 => 0],
            ExpeditionRules::salvage(1000000, [901 => 1000, 902 => 400], $cfg, $high));
    }

    public function testEffectiveFleetPointsProgressiveCurve(): void
    {
        $cfg = ['diminishing_start_m' => 50, 'diminishing_floor_pct' => 75];
        // At or below threshold: 100 %.
        self::assertSame(0.0, ExpeditionRules::effectiveFleetPoints(0, $cfg));
        self::assertSame(10_000_000.0, ExpeditionRules::effectiveFleetPoints(10_000_000, $cfg));
        self::assertSame(50_000_000.0, ExpeditionRules::effectiveFleetPoints(50_000_000, $cfg));

        // Above threshold: smoothly diminishing, strictly increasing, bounded below by floor * F.
        $e100 = ExpeditionRules::effectiveFleetPoints(100_000_000, $cfg);
        $e500 = ExpeditionRules::effectiveFleetPoints(500_000_000, $cfg);
        $e5000 = ExpeditionRules::effectiveFleetPoints(5_000_000_000, $cfg);
        self::assertEqualsWithDelta(96_164_339.75, $e100, 1.0);
        self::assertGreaterThan(50_000_000.0, $e100);
        self::assertLessThan(100_000_000.0, $e100);
        self::assertGreaterThan($e100, $e500);
        self::assertGreaterThan($e500, $e5000);
        self::assertGreaterThan(0.75 * 5_000_000_000, $e5000);
        self::assertLessThan(0.77 * 5_000_000_000, $e5000);

        // Disabled when start = 0 or floor = 100 %.
        self::assertSame(500_000_000.0, ExpeditionRules::effectiveFleetPoints(500_000_000, ['diminishing_start_m' => 0, 'diminishing_floor_pct' => 75]));
        self::assertSame(500_000_000.0, ExpeditionRules::effectiveFleetPoints(500_000_000, ['diminishing_start_m' => 50, 'diminishing_floor_pct' => 100]));
    }
}
