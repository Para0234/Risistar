<?php

namespace Risistar\Tests\Unit;

use Lairs;

class LairsTest extends UnitTestCase
{
    // Worth 80,000 in metal + 2 crystal + 4 deuterium per raid.
    private const TEMPLATE = ['value' => 80000, 'leaning' => '0.50'];
    private const DOCTRINE = ['garrison' => '204,40;205,10'];
    private const CURVE = '1:80000:3.0:10;3:160000:3.8:20;7:720000:3.65:40;14:1440000:3.65:60;24:2780000:4.4:80;40:5580000:6.0:100;63:11800000:9.4:150;100:17700000:19.3:200';
    private const PRICES = [
        204 => ['cost' => [901 => 3000, 902 => 1000, 903 => 0]],
        205 => ['cost' => [901 => 6000, 902 => 4000, 903 => 0]],
        206 => ['cost' => [901 => 20000, 902 => 7000, 903 => 2000]],
        207 => ['cost' => [901 => 45000, 902 => 15000, 903 => 0]],
        215 => ['cost' => [901 => 30000, 902 => 40000, 903 => 15000]],
        280 => ['cost' => [901 => 20000, 902 => 0, 903 => 30000]],
    ];

    private ?string $zone = null;
    private $prices = null;
    private $reslist = null;

    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/class.FleetFunctions.php';
        require_once self::rootPath() . 'includes/classes/Lairs.class.php';
    }

    protected function setUp(): void
    {
        $this->zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');
        $this->prices = $GLOBALS['pricelist'] ?? null;
        $GLOBALS['pricelist'] = self::PRICES;
        $this->reslist = $GLOBALS['reslist'] ?? null;
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->zone);
        $GLOBALS['pricelist'] = $this->prices;
        $GLOBALS['reslist'] = $this->reslist;
    }

    private static function value(array $depot): float
    {
        return $depot[901] + 2 * $depot[902] + 4 * $depot[903];
    }

    public function testDepotHoldsTheDepotFactorTimesTheValueLeaningToThePositionResource(): void
    {
        // A third of the depot in each resource, then the leaning share of the whole moves to the position's
        // resource; values count metal + 2 crystal + 4 deuterium, the metal takes the rounding.
        $units = [901 => 1, 902 => 2, 903 => 4];
        foreach ([80000, 160000, 720000, 1440000, 2780000, 5580000, 11800000, 17700000, 12345] as $value) {
            $total = round(Lairs::DEPOT_FACTOR * $value);
            foreach ([0, 0.33, 0.5, 1] as $leaning) {
                foreach (range(1, 15) as $position) {
                    $depot = Lairs::depot(['value' => $value, 'leaning' => $leaning], $position);
                    $this->assertEquals($total, self::value($depot), "$value $leaning $position");
                    $this->assertGreaterThanOrEqual(0, min($depot));
                    foreach ($units as $resource => $unit) {
                        $share = (1 - $leaning) / 3 + ($resource === Lairs::leaning($position) ? $leaning : 0);
                        $this->assertEqualsWithDelta($share * $total, $unit * $depot[$resource], 8, "$value $leaning $position $resource");
                    }
                }
            }
        }
    }

    public function testGarrisonKeepsKnownShipsOnly(): void
    {
        $GLOBALS['reslist']['fleet'] = [202, 204, 205];
        $this->assertEquals([204 => 40, 205 => 10], Lairs::garrison(self::DOCTRINE));
        $this->assertEquals([204 => 3], Lairs::garrison(['garrison' => '204,3;401,5;202,0']));
        $this->assertSame([], Lairs::garrison(['garrison' => '']));
    }

    public function testTheSeasonDayTurnsAtMidnightServerTime(): void
    {
        $start = mktime(15, 30, 0, 3, 20, 2027);
        $this->assertSame(1, Lairs::seasonDay(mktime(0, 0, 0, 3, 20, 2027), $start));
        $this->assertSame(1, Lairs::seasonDay(mktime(23, 59, 59, 3, 20, 2027), $start));
        $this->assertSame(2, Lairs::seasonDay(mktime(0, 0, 0, 3, 21, 2027), $start));
        // Summer time starts on 28 March 2027: that day has 23 hours, and the next one still turns at midnight.
        $this->assertSame(9, Lairs::seasonDay(mktime(0, 0, 0, 3, 28, 2027), $start));
        $this->assertSame(9, Lairs::seasonDay(mktime(23, 59, 59, 3, 28, 2027), $start));
        $this->assertSame(10, Lairs::seasonDay(mktime(0, 0, 0, 3, 29, 2027), $start));
        // And winter time on 31 October 2027, with its 25-hour day.
        $this->assertSame(226, Lairs::seasonDay(mktime(23, 59, 59, 10, 31, 2027), $start));
        $this->assertSame(227, Lairs::seasonDay(mktime(0, 0, 0, 11, 1, 2027), $start));
        // Before day 1 it is still day 1.
        $this->assertSame(1, Lairs::seasonDay(mktime(12, 0, 0, 3, 1, 2027), $start));
    }

    public function testDoctrinesRenewOnceADayAtTheRenewalHour(): void
    {
        // At 23:00 the draw opens the next day, which runs until 22:59:59.
        $this->assertSame('2027-03-10', Lairs::rotationSlot(mktime(22, 59, 59, 3, 10, 2027), 23));
        $this->assertSame('2027-03-11', Lairs::rotationSlot(mktime(23, 0, 0, 3, 10, 2027), 23));
        $this->assertSame('2027-03-11', Lairs::rotationSlot(mktime(0, 0, 0, 3, 11, 2027), 23));
        $this->assertSame('2027-03-11', Lairs::rotationSlot(mktime(12, 0, 0, 3, 11, 2027), 23));
        $this->assertSame('2027-03-11', Lairs::rotationSlot(mktime(22, 59, 59, 3, 11, 2027), 23));
        $this->assertSame('2027-03-12', Lairs::rotationSlot(mktime(23, 0, 0, 3, 11, 2027), 23));
        // At 0 the lair days are the calendar days; before noon the renewal opens the day it falls on.
        $this->assertSame('2027-03-10', Lairs::rotationSlot(mktime(0, 0, 0, 3, 10, 2027)));
        $this->assertSame('2027-03-10', Lairs::rotationSlot(mktime(23, 59, 59, 3, 10, 2027), 0));
        $this->assertSame('2027-03-09', Lairs::rotationSlot(mktime(5, 59, 59, 3, 10, 2027), 6));
        $this->assertSame('2027-03-10', Lairs::rotationSlot(mktime(6, 0, 0, 3, 10, 2027), 6));
        $this->assertSame('2027-03-10', Lairs::rotationSlot(mktime(11, 0, 0, 3, 10, 2027), 12));
        $this->assertSame('2027-03-11', Lairs::rotationSlot(mktime(12, 0, 0, 3, 10, 2027), 12));
        // The wall clock decides, summer time or not: 28 March 2027 has 23 hours, 31 October 25.
        $this->assertSame('2027-03-28', Lairs::rotationSlot(mktime(22, 59, 59, 3, 28, 2027), 23));
        $this->assertSame('2027-03-29', Lairs::rotationSlot(mktime(23, 0, 0, 3, 28, 2027), 23));
        $this->assertSame('2027-10-31', Lairs::rotationSlot(mktime(22, 59, 59, 10, 31, 2027), 23));
        $this->assertSame('2027-11-01', Lairs::rotationSlot(mktime(23, 0, 0, 10, 31, 2027), 23));
        $this->assertSame('2027-01-01', Lairs::rotationSlot(mktime(23, 30, 0, 12, 31, 2026), 23));
    }

    public function testTheSeasonDayTurnsWithTheDraw(): void
    {
        $start = mktime(15, 30, 0, 3, 20, 2027);
        // Day 2 starts at 23:00 on day 1, with the draw of its doctrine.
        $this->assertSame(1, Lairs::seasonDay(mktime(22, 59, 59, 3, 20, 2027), $start, 23));
        $this->assertSame(2, Lairs::seasonDay(mktime(23, 0, 0, 3, 20, 2027), $start, 23));
        $this->assertSame(2, Lairs::seasonDay(mktime(22, 59, 59, 3, 21, 2027), $start, 23));
        $this->assertSame(9, Lairs::seasonDay(mktime(23, 0, 0, 3, 27, 2027), $start, 23));
        $this->assertSame(10, Lairs::seasonDay(mktime(23, 0, 0, 3, 28, 2027), $start, 23));
        // The evening before day 1 is already day 1, and nothing comes before it.
        $this->assertSame(1, Lairs::seasonDay(mktime(23, 0, 0, 3, 19, 2027), $start, 23));
        $this->assertSame(1, Lairs::seasonDay(mktime(22, 0, 0, 3, 19, 2027), $start, 23));
        $this->assertSame(Lairs::seasonDay(mktime(23, 59, 59, 3, 25, 2027), $start),
            Lairs::seasonDay(mktime(23, 59, 59, 3, 25, 2027), $start, 0));
    }

    public function testTheNextRenewalIsTheNextRenewalHour(): void
    {
        $this->assertSame(mktime(23, 0, 0, 3, 10, 2027), Lairs::nextRenewal(mktime(9, 0, 0, 3, 10, 2027), 23));
        $this->assertSame(mktime(23, 0, 0, 3, 11, 2027), Lairs::nextRenewal(mktime(23, 0, 0, 3, 10, 2027), 23));
        $this->assertSame(mktime(23, 0, 0, 3, 28, 2027), Lairs::nextRenewal(mktime(23, 30, 0, 3, 27, 2027), 23));
        $this->assertSame(mktime(0, 0, 0, 10, 31, 2027), Lairs::nextRenewal(mktime(23, 0, 0, 10, 30, 2027), 0));
        $this->assertSame(23, Lairs::renewalHour([]));
        $this->assertSame(0, Lairs::renewalHour(['renewal_hour' => '0']));
        $this->assertSame(23, Lairs::renewalHour(['renewal_hour' => '40']));
    }

    public function testTheDrawIsFixedPerSlotAndVariesAcrossSlotsAndLairs(): void
    {
        $picks = [];
        $time = mktime(0, 0, 0, 1, 1, 2027);
        for ($n = 0; $n < 400; $n++) {
            $slot = Lairs::rotationSlot($time + $n * 86400, 23);
            $pick = Lairs::draw($slot, 42, 3, [1, 1, 1, 1]);
            $this->assertSame($pick, Lairs::draw($slot, 42, 3, [1, 1, 1, 1]));
            $this->assertGreaterThanOrEqual(0, $pick);
            $this->assertLessThan(4, $pick);
            $picks[] = $pick;
        }
        // Every doctrine comes up.
        $this->assertCount(4, array_unique($picks));
        // A whole lair day is one draw.
        $this->assertSame(Lairs::draw(Lairs::rotationSlot(mktime(23, 0, 0, 1, 1, 2027), 23), 42, 3, array_fill(0, 6, 1)),
            Lairs::draw(Lairs::rotationSlot(mktime(22, 59, 59, 1, 2, 2027), 23), 42, 3, array_fill(0, 6, 1)));

        $lairs = array_map(fn ($planet) => Lairs::draw('2027-01-01', $planet, 3, array_fill(0, 6, 1)), range(1, 40));
        $this->assertGreaterThan(1, count(array_unique($lairs)));
        $this->assertSame(0, Lairs::draw('2027-01-01', 42, 3, [1]));
        $this->assertSame(0, Lairs::draw('2027-01-01', 42, 3, []));
    }

    public function testDrawsFollowTheWeightsAndStayInTheirRange(): void
    {
        for ($n = 0; $n < 50; $n++) {
            $slot = Lairs::rotationSlot(mktime(0, 0, 0, 1, 1, 2027) + $n * 86400, 23);
            // A doctrine without weight never comes up.
            $this->assertSame(1, Lairs::draw($slot, 42, 3, [0, 5]));
            $size = Lairs::spread($slot, 42, 'size', 0.6, 1.4);
            $this->assertGreaterThanOrEqual(0.6, $size);
            $this->assertLessThanOrEqual(1.4, $size);
            $this->assertSame($size, Lairs::spread($slot, 42, 'size', 0.6, 1.4));
            foreach (Lairs::mix([240 => 100, 252 => 10], $slot, 42, 0.3) as $ship => $count) {
                $this->assertEqualsWithDelta([240 => 100, 252 => 10][$ship], $count, 0.3 * [240 => 100, 252 => 10][$ship] + 1e-9);
            }
        }
        $this->assertSame(0.8, Lairs::spread('2027-01-01', 42, 'size', 0.8, 0.8));
    }

    public function testDoctrinesEnterTheRotationOnTheirDay(): void
    {
        $doctrines = [
            ['slot' => 1, 'name' => 'Essaim', 'min_day' => '1'],
            ['slot' => 2, 'name' => 'Ligne', 'min_day' => '1'],
            ['slot' => 3, 'name' => 'Anti-capital', 'min_day' => '7'],
        ];
        $this->assertSame(['Essaim', 'Ligne'], array_column(Lairs::activeDoctrines($doctrines, 6), 'name'));
        $this->assertSame(['Essaim', 'Ligne', 'Anti-capital'], array_column(Lairs::activeDoctrines($doctrines, 7), 'name'));
        // Should none have started yet, the earliest ones stand in.
        $late = [['name' => 'A', 'min_day' => 5], ['name' => 'B', 'min_day' => 3], ['name' => 'C', 'min_day' => 3]];
        $this->assertSame(['B', 'C'], array_column(Lairs::activeDoctrines($late, 1), 'name'));
        $this->assertSame([], Lairs::activeDoctrines([], 10));
    }

    public function testTheCurveParsesSortsAndSkipsMalformedPoints(): void
    {
        $points = Lairs::curve(self::CURVE);
        $this->assertCount(8, $points);
        $this->assertEquals([1, 80000, 3.0, 10], $points[0]);
        $this->assertEquals([100, 17700000, 19.3, 200], $points[7]);
        $this->assertSame(self::CURVE, Lairs::serializeCurve($points));

        // A stored curve of three columns still loads, with a bonus of 0.
        $this->assertEquals([[2, 10, 1.5, 0], [9, 90, 2.0, 12.5]],
            Lairs::curve(' 9:90:2:12.5 ; 2:10:1.5;0:5:1;3:-1:1;4:5:0;x:1:1;5:5;6:5:1:-1;7:5:1:1:1;8:5:1:x;;'));
        $this->assertSame('2:10:1.5:0;9:90:2.0:12.5', Lairs::serializeCurve(Lairs::curve('9:90:2:12.5;2:10:1.5')));
        $this->assertSame([], Lairs::curve(''));
    }

    public function testTheCurveIsFlatOutsideItsMilestonesAndSmoothBetweenThem(): void
    {
        $points = Lairs::curve(self::CURVE);
        // On a milestone, its own value, force and bonus.
        foreach ($points as [$day, $value, $force, $bonus]) {
            $point = Lairs::interpolate($points, $day);
            $this->assertEqualsWithDelta($value, $point['value'], 0.001, "day $day");
            $this->assertEqualsWithDelta($force, $point['force'], 0.000001, "day $day");
            $this->assertEqualsWithDelta($bonus, $point['bonus'], 0.000001, "day $day");
        }
        // Clamped before the first milestone, plateau after the last.
        $this->assertEquals(['value' => 80000, 'force' => 3.0, 'bonus' => 5], Lairs::interpolate([[5, 80000, 3.0, 5], [9, 160000, 4.0, 9]], 1));
        $this->assertEquals(['value' => 17700000, 'force' => 19.3, 'bonus' => 200], Lairs::interpolate($points, 250));
        // Day 2 sits halfway between day 1 and day 3: geometric mean of the values, mean of the forces and bonuses.
        $day2 = Lairs::interpolate($points, 2);
        $this->assertEqualsWithDelta(sqrt(80000 * 160000), $day2['value'], 0.001);
        $this->assertEqualsWithDelta(3.4, $day2['force'], 0.000001);
        $this->assertEqualsWithDelta(15, $day2['bonus'], 0.000001);
        // Day 10: 3/7 of the way from day 7 to day 14, the value doubling over that stretch.
        $day10 = Lairs::interpolate($points, 10);
        $this->assertEqualsWithDelta(720000 * 2 ** (3 / 7), $day10['value'], 0.001);
        $this->assertEqualsWithDelta(3.65, $day10['force'], 0.000001);
        $this->assertEqualsWithDelta(40 + 20 * 3 / 7, $day10['bonus'], 0.000001);
        // The value grows every day up to the plateau.
        for ($day = 2; $day <= 100; $day++) {
            $this->assertGreaterThan(Lairs::interpolate($points, $day - 1)['value'], Lairs::interpolate($points, $day)['value']);
        }
        $this->assertNull(Lairs::interpolate([], 5));
        $this->assertEquals(['value' => 5000, 'force' => 2.0, 'bonus' => 0], Lairs::interpolate([[3, 5000, 2.0]], 50));
    }

    public function testStrengthFollowsTheCurveOrTheFixedValue(): void
    {
        $auto = ['scaling' => 1, 'value' => 999, 'curve' => self::CURVE];
        $this->assertEquals(['value' => 80000, 'force' => 3.0, 'bonus' => 10], Lairs::strength($auto, 1));
        $this->assertEquals(['value' => round(sqrt(80000 * 160000)), 'force' => 3.4, 'bonus' => 15], Lairs::strength($auto, 2));
        $this->assertEquals(['value' => 17700000, 'force' => 19.3, 'bonus' => 200], Lairs::strength($auto, 400));
        // Fixed mode, or auto without a usable curve: the fixed value, ships as entered, no bonus.
        $this->assertEquals(['value' => 999, 'force' => null, 'bonus' => 0], Lairs::strength(['scaling' => 0] + $auto, 2));
        $this->assertEquals(['value' => 999, 'force' => null, 'bonus' => 0], Lairs::strength(['curve' => ''] + $auto, 2));
    }

    public function testTheBonusRaisesWeaponsShieldsAndArmourAsTechsDo(): void
    {
        // 15 % is worth 1.5 tech levels (+10 % a level) on each of the three, on top of what the account has.
        $factor = Lairs::combatFactor(['Attack' => 0.1, 'Shield' => 0, 'Defensive' => 0.05, 'SpyPower' => 1], 15);
        $this->assertEqualsWithDelta(0.25, $factor['Attack'], 1e-12);
        $this->assertEqualsWithDelta(0.15, $factor['Shield'], 1e-12);
        $this->assertEqualsWithDelta(0.2, $factor['Defensive'], 1e-12);
        $this->assertSame(1, $factor['SpyPower']);
    }

    public function testDoctrinesScaleToTheGarrisonTargetKeepingTheirProportions(): void
    {
        $GLOBALS['reslist']['fleet'] = [204, 205, 206, 207];
        // 40 light fighters (5,000 each) and 10 heavy fighters (14,000 each) are worth 340,000.
        $this->assertEquals(340000, Lairs::shipCost([204 => 40, 205 => 10]));
        $this->assertEquals(42000 + 75000, Lairs::shipCost([206 => 1, 207 => 1]));
        $this->assertEquals([204 => 80, 205 => 20], Lairs::scaleGarrison([204 => 40, 205 => 10], 680000));
        $this->assertEquals([204 => 20, 205 => 5], Lairs::scaleGarrison([204 => 40, 205 => 10], 170000));
        // Every ship type keeps at least one unit.
        $this->assertEquals([204 => 1, 205 => 1], Lairs::scaleGarrison([204 => 40, 205 => 10], 1000));
        $this->assertEquals([], Lairs::scaleGarrison([], 1000));

        // Day 1 of the season curve: 80,000 x 3.0 = 240,000 of garrison, built from the day-7 Canon.
        $canon = ['garrison' => '207,24;206,19'];
        $this->assertEquals([207 => 2, 206 => 2], Lairs::scaledGarrison($canon, ['value' => 80000, 'force' => 3.0]));
        $this->assertEquals([207 => 24, 206 => 19], Lairs::scaledGarrison($canon, ['value' => 720000, 'force' => null]));
        $scaled = Lairs::scaledGarrison(self::DOCTRINE, ['value' => 17700000, 'force' => 19.3]);
        $this->assertEqualsWithDelta(17700000 * 19.3, Lairs::shipCost($scaled), 0.001 * 17700000 * 19.3);
        $this->assertEqualsWithDelta(4, $scaled[204] / $scaled[205], 0.01);
    }

    public function testTheDoctrineForceMultipliesTheCombatShips(): void
    {
        $GLOBALS['reslist']['fleet'] = [204, 205, 215];
        $plain = Lairs::scaledGarrison(self::DOCTRINE, ['value' => 720000, 'force' => 3.65]);
        $strong = Lairs::scaledGarrison(['force_factor' => '1.25'] + self::DOCTRINE, ['value' => 720000, 'force' => 3.65]);
        $this->assertEqualsWithDelta(720000 * 3.65 * 1.25, Lairs::shipCost($strong), 0.01 * 720000 * 3.65);
        $this->assertEqualsWithDelta(1.25 * Lairs::shipCost($plain), Lairs::shipCost($strong), 0.01 * Lairs::shipCost($plain));
        // Ships as entered in fixed mode, whatever the factor; a missing or broken factor is 1.
        $this->assertEquals([204 => 40, 205 => 10], Lairs::scaledGarrison(['force_factor' => '3'] + self::DOCTRINE, ['value' => 1, 'force' => null]));
        $this->assertSame(1.0, Lairs::doctrineForce(self::DOCTRINE));
        $this->assertSame(1.0, Lairs::doctrineForce(['force_factor' => '0']));
        $this->assertSame(1.25, Lairs::doctrineForce(['force_factor' => '1.25']));
    }

    public function testGrandsTransporteursCarryTheWholeDepot(): void
    {
        $GLOBALS['pricelist'][203] = ['cost' => [901 => 6000, 902 => 6000, 903 => 0], 'capacity' => 25000];
        // Enough ships of 25,000 for every unit of the depot, and not one more.
        $depot = Lairs::depot(self::TEMPLATE, 8);
        $ships = (int) ceil(array_sum($depot) / 25000);
        $this->assertSame([203 => $ships], Lairs::cargo($depot));
        $this->assertSame([203 => 3], Lairs::cargo([901 => 25000, 902 => 25000, 903 => 25000]));
        $this->assertSame([203 => 1], Lairs::cargo([901 => 1, 902 => 0, 903 => 0]));
        $this->assertSame([], Lairs::cargo([901 => 0, 902 => 0, 903 => 0]));
        // Cargo comes on top of the combat ships, and on top of cargo ships a doctrine already holds.
        $this->assertSame([244 => 2, 203 => $ships], Lairs::withCargo([244 => 2], $depot));
        $this->assertSame([203 => 2 + $ships], Lairs::withCargo([203 => 2], $depot));
        // The capacity is read from the game data.
        $GLOBALS['pricelist'][203]['capacity'] = 50000;
        $this->assertSame([203 => (int) ceil(array_sum($depot) / 50000)], Lairs::cargo($depot));
        unset($GLOBALS['pricelist'][203]);
        $this->assertSame([], Lairs::cargo($depot));
    }

    public function testARaidTakesAtMostLootPlusTheGarrisonDebris(): void
    {
        // The loot share of the depot, plus the debris of the whole garrison at the universe rate, uncapped.
        $loot = Lairs::LOOT_SHARE * Lairs::DEPOT_FACTOR;
        // 100 battleships: 100 x (45,000 + 2 x 15,000) = 7,500,000 of metal and crystal on a raid of 80,000.
        $this->assertEqualsWithDelta($loot + 0.5 * 7500000 / 80000, Lairs::maxRaid([207 => 100], 80000, 0.5), 1e-9);
        // 2 fighters: 2 x (3,000 + 2 x 1,000) = 10,000, at 30 % of debris.
        $this->assertEqualsWithDelta($loot + 3000 / 80000, Lairs::maxRaid([204 => 2], 80000, 0.3), 1e-9);
        // Ships without debris give none.
        $this->assertEqualsWithDelta($loot, Lairs::maxRaid([204 => 2], 80000, 0.5, [204 => 0]), 1e-9);
        $this->assertSame(0.0, Lairs::maxRaid([204 => 2], 0, 0.5));
    }

    public function testAnAbandonedPlanetTakesNoMissionAndAPlainPlanetAny(): void
    {
        $abandoned = ['lair_tier' => 0, 'abandoned_until' => 1];
        $this->assertSame([], Lairs::targetMissions($abandoned));
        foreach ([1, 2, 3, 4, 5, 6, 7, 9, 10, 15] as $mission) {
            $this->assertFalse(Lairs::takes($abandoned, $mission));
        }
        $this->assertNull(Lairs::targetMissions(['lair_tier' => 0, 'abandoned_until' => 0]));
        $this->assertNull(Lairs::targetMissions(null));
        $this->assertTrue(Lairs::takes(['lair_tier' => 0, 'abandoned_until' => 0], 10));
    }

    public function testLairsMoveEveryFewDaysButNeverOnTheFirstOne(): void
    {
        $start = mktime(0, 0, 0, 3, 1, 2027);
        $this->assertNull(Lairs::move(['move_every' => 0, 'renewal_hour' => 23], $start, 1, mktime(12, 0, 0, 3, 10, 2027)));
        $this->assertNull(Lairs::move(['move_every' => 1, 'renewal_hour' => 23], $start, 1, mktime(12, 0, 0, 3, 1, 2027)));
        $this->assertSame(range(2, 10), $this->moveDays(1, $start, 1, 10));
    }

    public function testLairsMovingEveryThreeDaysEachKeepTheirDayAndDoNotAllMoveTogether(): void
    {
        $start = mktime(0, 0, 0, 3, 1, 2027);
        $firstDays = [];
        foreach (range(1, 18) as $id) {
            $days = $this->moveDays(3, $start, $id, 30);
            $this->assertGreaterThanOrEqual(2, $days[0]);
            $this->assertLessThanOrEqual(4, $days[0]);
            $this->assertSame(range($days[0], 30, 3), $days);
            $firstDays[$days[0]] = true;
        }
        $this->assertGreaterThan(1, count($firstDays));
    }

    // Season days, from 1 to $last, on which lair $id moves.
    private function moveDays(int $every, int $start, int $id, int $last): array
    {
        $days = [];
        for ($day = 1; $day <= $last; $day++) {
            if (Lairs::move(['move_every' => $every, 'renewal_hour' => 23], $start, $id, mktime(12, 0, 0, 3, $day, 2027))) {
                $days[] = $day;
            }
        }
        return $days;
    }

    public function testAMovingLairTakesAFreeSpotOfAnotherSystemNearItsHome(): void
    {
        $lair = ['galaxy' => 1, 'system' => 50, 'planet' => 8, 'lair_home_galaxy' => 1, 'lair_home_system' => 52];
        $planets = [
            ['galaxy' => 1, 'system' => 50, 'planet' => 8, 'lair_tier' => 1],
            // Another lair and a Corsair planet keep their systems.
            ['galaxy' => 1, 'system' => 53, 'planet' => 3, 'lair_tier' => 1],
            ['galaxy' => 1, 'system' => 54, 'planet' => 1, 'class_corsair' => 1],
            // An active player in 51 and a fleet target in 55 take position 8 only.
            ['galaxy' => 1, 'system' => 51, 'planet' => 8, 'active' => 1],
            ['galaxy' => 1, 'system' => 55, 'planet' => 8],
            ['galaxy' => 2, 'system' => 52, 'planet' => 8, 'lair_tier' => 1],
        ];
        $first = fn ($min, $max) => $min;
        $last = fn ($min, $max) => $max;
        $this->assertSame([1, 49, 1], Lairs::relocation($planets, $lair, 3, 499, 15, $first));
        $this->assertSame([1, 55, 15], Lairs::relocation($planets, $lair, 3, 499, 15, $last));
        $choices = null;
        Lairs::relocation($planets, $lair, 3, 499, 15, function ($min, $max) use (&$choices) {
            $choices ??= $max + 1;
            return $min;
        });
        // The empty systems 49, 52 and 55 before 51; never its own one, 53 or 54.
        $this->assertSame(3, $choices);
        // Position 8 is taken in 55.
        $this->assertSame([1, 55, 9], Lairs::relocation([['galaxy' => 1, 'system' => 55, 'planet' => 8]], $lair, 3, 499, 15,
            fn ($min, $max) => $max === 13 ? 7 : $max));
        // No empty system: inactive or vacationing players before active ones.
        $settled = [['galaxy' => 1, 'system' => 51, 'planet' => 1, 'active' => 1], ['galaxy' => 1, 'system' => 53, 'planet' => 1, 'active' => 0],
            ['galaxy' => 1, 'system' => 52, 'planet' => 8, 'lair_tier' => 1]];
        $near = ['galaxy' => 1, 'system' => 52, 'planet' => 8, 'lair_home_galaxy' => 0, 'lair_home_system' => 0];
        $this->assertSame([1, 53, 2], Lairs::relocation($settled, $near, 1, 499, 15, $first));
        $this->assertSame([1, 53, 15], Lairs::relocation($settled, $near, 1, 499, 15, $last));
        $full = [['galaxy' => 1, 'system' => 51, 'planet' => 1, 'lair_tier' => 1], ['galaxy' => 1, 'system' => 53, 'planet' => 1, 'lair_tier' => 1]];
        $this->assertNull(Lairs::relocation($full, ['galaxy' => 1, 'system' => 52, 'planet' => 8, 'lair_home_galaxy' => 0,
            'lair_home_system' => 0], 1, 499, 15, $first));
    }

    public function testInstallAndMigrationsShipTheSameLairAndDoctrines(): void
    {
        $install = file_get_contents(self::rootPath() . 'install/install.sql');
        $migration = file_get_contents(self::rootPath() . 'install/migrations/migration_10.sql');

        // The same default doctrines after a fresh install and after the migrations.
        $pattern = '/INSERT INTO `%PREFIX%lair_doctrines` .*?;\n/s';
        $this->assertSame(1, preg_match($pattern, $install, $doctrines));
        $this->assertSame(1, preg_match($pattern, $migration, $fromMigration));
        $this->assertSame($doctrines[0], $fromMigration[0]);
        // No Corvette corsaire, no cargo ship: cargo is added on top. Every ship is still a fleet unit of the game data.
        $this->assertGreaterThan(0, preg_match_all("/'(\d+,\d+(?:;\d+,\d+)*)'/", $doctrines[0], $garrisons));
        $ships = [];
        foreach ($garrisons[1] as $garrison) {
            $ships = array_merge($ships, array_keys(\FleetFunctions::unserialize($garrison)));
        }
        foreach ($ships as $ship) {
            $this->assertArrayNotHasKey((int) $ship, Lairs::NPC_ONLY_SHIPS);
            $this->assertNotSame(Lairs::CARGO_SHIP, (int) $ship);
            $this->assertMatchesRegularExpression("/^\($ship, '\w+', 200, /m", $install);
        }

        // The same default curve for a fresh install and an upgraded universe.
        $curve = "/INSERT INTO `%PREFIX%lair_templates` .*?'(\d+:[\d.:;]+)'/s";
        $this->assertSame(1, preg_match($curve, $install, $fresh));
        $this->assertSame(1, preg_match($curve, $migration, $upgraded));
        $this->assertSame($fresh[1], $upgraded[1]);
        $this->assertSame($fresh[1], Lairs::serializeCurve(Lairs::curve($fresh[1])));
    }
}
