<?php

namespace Risistar\Tests\Integration;

use Config;
use CorsairMoons;
use DomainException;
use FlyingFleetHandler;
use MissionCaseDestruction;

/**
 * Integration tests for the moons of the Corsair class: the mobile moon of player 1 and its Bastion.
 * Player 0 sends the fleets.
 */
class CorsairMoonsTest extends MoonDestructionTestCase
{
    private array $owner = [];
    private array $stop = [];
    private string $modules = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/class.FlyingFleetHandler.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        // The Corsair class works while the Corsairs module is on.
        $this->modules = Config::get(1)->moduls;
        $modules = array_pad(explode(';', $this->modules), MODULE_AMOUNT, 1);
        $modules[MODULE_CORSAIRS] = 1;
        Config::get(1)->moduls = implode(';', $modules);
        self::$db->update('UPDATE %%USERS%% SET class_corsair = 1 WHERE id = :id;', [':id' => $this->target['id_owner']]);
        self::$db->update('UPDATE %%PLANETS%% SET moon_role = :role, ' . $GLOBALS['resource'][41] . ' = 3, metal = 5000, '
            . $GLOBALS['resource'][204] . ' = 40 WHERE id = :id;', [':role' => CorsairMoons::MOBILE, ':id' => $this->target['id']]);
        $this->target = $this->planet($this->target['id']);
        $this->owner = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $this->target['id_owner']]);
        $this->stop = $this->createColony($this->owner);
    }

    protected function tearDown(): void
    {
        Config::get(1)->moduls = $this->modules;
        parent::tearDown();
    }

    public function testDepartureTurnsBackIncomingShipsAndNotifiesTheirOwnerOnce(): void
    {
        $attack = $this->sendFleet(1, [204 => 2], TIMESTAMP + 600);
        $spy = $this->sendFleet(6, [210 => 1], TIMESTAMP + 300);
        $before = $this->messageCount($attack['fleet_owner']);
        foreach ([$attack, $spy] as $fleet) {
            self::$db->update('UPDATE %%FLEETS%% SET start_time = :start WHERE fleet_id = :id;',
                [':start' => TIMESTAMP - 70, ':id' => $fleet['fleet_id']]);
        }
        CorsairMoons::move($this->owner, (int) $this->target['id'], (int) $this->stop['id']);
        foreach ([$attack, $spy] as $fleet) {
            $row = self::$db->selectSingle('SELECT f.*, e.time AS due FROM %%FLEETS%% f JOIN %%FLEETS_EVENT%% e
                ON e.fleetID = f.fleet_id WHERE f.fleet_id = :id;', [':id' => $fleet['fleet_id']]);
            $this->assertEquals(FLEET_RETURN, $row['fleet_mess']);
            $this->assertEquals(TIMESTAMP + 70, $row['fleet_end_time']);
            $this->assertEquals($row['fleet_end_time'], $row['due']);
            $this->assertSame($fleet['fleet_array'], $row['fleet_array']);
        }
        $this->assertSame($before + 1, $this->messageCount($attack['fleet_owner']));
    }

    public function testDepartureCannotDodgeAnImpactAlreadyDue(): void
    {
        $this->sendFleet(1, [204 => 1], TIMESTAMP);
        $this->assertMoveRefused('cm_fleets');
    }

    public function testMoveIsRefusedWhileAnOwnersFleetFliesToTheMoonOrBackToIt(): void
    {
        $toMoon = $this->sendFleet(3, [202 => 1], TIMESTAMP + 1000);
        self::$db->update('UPDATE %%FLEETS%% SET fleet_owner = :owner WHERE fleet_id = :id;',
            [':owner' => $this->owner['id'], ':id' => $toMoon['fleet_id']]);
        $this->assertMoveRefused('cm_fleets');

        self::$db->delete('DELETE FROM %%FLEETS%% WHERE fleet_id = :id;', [':id' => $toMoon['fleet_id']]);
        $back = $this->sendFleet(3, [202 => 1], TIMESTAMP + 1000);
        // A fleet of the moon on its way back to it.
        self::$db->update('UPDATE %%FLEETS%% SET fleet_start_id = :moon, fleet_end_id = :planet, fleet_mess = :back WHERE fleet_id = :id;',
            [':moon' => $this->target['id'], ':planet' => $this->stop['id'], ':back' => FLEET_RETURN, ':id' => $back['fleet_id']]);
        $this->assertMoveRefused('cm_fleets');
        $this->assertEquals(0, $this->planet($this->target['id'])['moon_arrival']);
        $this->assertEquals($this->target['id'], $this->planet($this->parentPlanet['id'])['id_luna']);

        self::$db->delete('DELETE FROM %%FLEETS%% WHERE fleet_id = :id;', [':id' => $back['fleet_id']]);
        CorsairMoons::move($this->owner, (int) $this->target['id'], (int) $this->stop['id']);
        $this->assertEquals($this->stop['planet'], $this->planet($this->target['id'])['planet']);
    }

    public function testTheMovedMoonIsAwayForTheTripThenAtItsStopOnly(): void
    {
        $this->assertSame([], array_filter(CorsairMoons::destinations($this->owner), fn ($stop) => $stop['id'] == $this->parentPlanet['id']),
            'a planet with a moon is no stop');

        CorsairMoons::move($this->owner, (int) $this->target['id'], (int) $this->stop['id']);

        $moon = $this->planet($this->target['id']);
        $this->assertSame([$this->stop['galaxy'], $this->stop['system'], $this->stop['planet']],
            [$moon['galaxy'], $moon['system'], $moon['planet']]);
        $this->assertSame([(int) $this->stop['id']], array_map('intval', array_column(
            self::$db->select('SELECT id FROM %%PLANETS%% WHERE id_luna = :moon;', [':moon' => $moon['id']]), 'id')));
        $this->assertTrue(CorsairMoons::away($moon));
        $this->assertTrue(CorsairMoons::away($moon, TIMESTAMP + CorsairMoons::trip(1) - 1));
        $this->assertFalse(CorsairMoons::away($moon, TIMESTAMP + CorsairMoons::trip(1)));
        $this->assertMoveRefused('cm_away', (int) $this->parentPlanet['id']);

        // Giving the Corsair its moons again never makes a second mobile moon.
        CorsairMoons::ensure($this->owner);
        $this->assertEquals(1, self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%PLANETS%% WHERE id_owner = :owner AND moon_role = :role;',
            [':owner' => $this->owner['id'], ':role' => CorsairMoons::MOBILE], 'n'));
    }

    public function testADestroyedMobileMoonComesBackWhereItFellWithItsBuildings(): void
    {
        $fleet = $this->sendFleet(9, [214 => 500, 233 => 100], TIMESTAMP - 10);
        (new MissionCaseDestruction($fleet))->TargetEvent();

        $moon = $this->planet($this->target['id']);
        $this->assertNotEmpty($moon);
        $this->assertSame([$this->target['galaxy'], $this->target['system'], $this->target['planet']],
            [$moon['galaxy'], $moon['system'], $moon['planet']]);
        $this->assertEquals($moon['id'], $this->planet($this->parentPlanet['id'])['id_luna']);
        $this->assertEquals(3, $moon[$GLOBALS['resource'][41]]);
        $this->assertEquals(0, $moon[$GLOBALS['resource'][204]]);
        $this->assertEquals(0, $moon['metal']);
        $this->assertEquals($fleet['fleet_start_time'] + 3600 * Config::get(1)->corsair_moon_respawn, $moon['moon_arrival']);

        // A fleet that reaches it before it is back turns round, without a fight.
        $attack = $this->sendFleet(1, [204 => 5], TIMESTAMP - 5);
        $this->runFleets($attack['fleet_id']);
        $saved = self::$db->selectSingle('SELECT fleet_mess, fleet_array FROM %%FLEETS%% WHERE fleet_id = :id;', [':id' => $attack['fleet_id']]);
        $this->assertEquals(FLEET_RETURN, $saved['fleet_mess']);
        $this->assertSame($attack['fleet_array'], $saved['fleet_array']);
    }

    public function testTheBastionStandsAtZeroPercent(): void
    {
        self::$db->update('UPDATE %%PLANETS%% SET moon_role = :role WHERE id = :id;', [':role' => CorsairMoons::BASTION, ':id' => $this->target['id']]);
        $this->withBastionChance(0, function () {
            $this->assertSame(0.0, (float) MissionCaseDestruction::chances(4000, 500, 100, $this->bastionFactor())['moon']);
            $fleet = $this->sendFleet(9, [214 => 500, 233 => 100], TIMESTAMP - 10);
            (new MissionCaseDestruction($fleet))->TargetEvent();
        });
        $moon = $this->planet($this->target['id']);
        $this->assertNotEmpty($moon);
        $this->assertEquals(0, $moon['moon_arrival']);
    }

    public function testTheBastionKeepsTenPercentOfTheChanceAndFallsForGoodToALargeFleet(): void
    {
        self::$db->update('UPDATE %%PLANETS%% SET moon_role = :role WHERE id = :id;', [':role' => CorsairMoons::BASTION, ':id' => $this->target['id']]);
        // The account has its mobile moon, on another colony.
        $colony = $this->createColony($this->owner);
        $mobile = \PlayerUtil::createMoon($this->owner['universe'], $colony['galaxy'], $colony['system'], $colony['planet'], $this->owner['id'], 1);
        self::$db->update('UPDATE %%PLANETS%% SET moon_role = :role WHERE id = :id;', [':role' => CorsairMoons::MOBILE, ':id' => $mobile]);
        $this->withBastionChance(10, function () {
            $normal = MissionCaseDestruction::chances(8000, 0, 1)['moon'];
            $this->assertGreaterThan(5, $normal);
            $this->assertEqualsWithDelta($normal / 10, MissionCaseDestruction::chances(8000, 0, 1, $this->bastionFactor())['moon'], 0.05);
            $this->assertGreaterThan(MissionCaseDestruction::chances(8000, 0, 1, $this->bastionFactor())['moon'],
                MissionCaseDestruction::chances(8000, 0, 4, $this->bastionFactor())['moon']);
            // Mobile moons keep the whole chance by default.
            $this->assertSame(1.0, CorsairMoons::destroyFactor(['moon_role' => CorsairMoons::MOBILE], 1));

            $fleet = $this->sendFleet(9, [214 => 500, 233 => 100], TIMESTAMP - 10);
            (new MissionCaseDestruction($fleet))->TargetEvent();
        });
        $this->assertEmpty($this->planet($this->target['id']));
        $this->assertEquals(0, $this->planet($this->parentPlanet['id'])['id_luna']);
        // Giving the Corsair its moons again does not bring the Bastion back.
        CorsairMoons::ensure($this->owner);
        $this->assertEquals(0, self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%PLANETS%% WHERE id_owner = :owner AND moon_role = :role;',
            [':owner' => $this->owner['id'], ':role' => CorsairMoons::BASTION], 'n'));
    }

    public function testANewCorsairGetsItsBastionWithCorvettesAndAsManyEquippedMobileMoonsAsSet(): void
    {
        global $resource;
        $this->freshStops(2);
        self::$db->update('UPDATE %%PLANETS%% SET moon_role = 0 WHERE id = :id;', [':id' => $this->target['id']]);
        $this->withConfig(['corsair_mobile_moons' => 2], function () {
            $this->assertTrue(CorsairMoons::ensure($this->owner));
        });

        // The Bastion starts with the buildings and 1 000 Corvettes.
        $bastion = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id_owner = :owner AND moon_role = :role;',
            [':owner' => $this->owner['id'], ':role' => CorsairMoons::BASTION]);
        $this->assertNotEmpty($bastion);
        $this->assertEquals(CorsairMoons::BASTION_CORVETTES, $bastion[$resource[280]]);
        foreach (CorsairMoons::BUILDINGS as $element => $level) {
            $this->assertGreaterThanOrEqual($level, $bastion[$resource[$element]]);
        }
        $this->assertLessThanOrEqual(CalculateMaxPlanetFields($bastion), $bastion['field_current']);

        $mobiles = self::$db->select('SELECT * FROM %%PLANETS%% WHERE id_owner = :owner AND moon_role = :role;',
            [':owner' => $this->owner['id'], ':role' => CorsairMoons::MOBILE]);
        $this->assertCount(2, $mobiles);
        foreach ($mobiles as $moon) {
            $this->assertEquals(array_sum(CorsairMoons::BUILDINGS), $moon['field_current']);
            $this->assertLessThanOrEqual(CalculateMaxPlanetFields($moon), $moon['field_current']);
            $this->assertEquals(0, $moon[$resource[280]]);
        }
    }

    public function testStaleOwnerCannotRepeatACompletedGrant(): void
    {
        $this->freshStops(1);
        $stop = CorsairMoons::destinations($this->owner)[0];
        self::$db->update('UPDATE %%USERS%% SET corsair_moons_given = 1 WHERE id = :id;', [':id' => $this->owner['id']]);
        $this->withConfig(['corsair_mobile_moons' => 2], function () use ($stop) {
            $this->assertTrue(CorsairMoons::ensure($this->owner));
            $this->assertEmpty($this->planet($stop['id'])['id_luna']);
        });
    }

    public function testPartialGrantRetriesWhenAStopOpens(): void
    {
        $this->freshStops(1);
        $stop = CorsairMoons::destinations($this->owner)[0];
        self::$db->update('UPDATE %%PLANETS%% SET moon_role = 0 WHERE id = :id;', [':id' => $this->target['id']]);
        $this->withConfig(['corsair_mobile_moons' => 2], function () use ($stop) {
            $this->assertFalse(CorsairMoons::ensure($this->owner));
            $this->assertNotEmpty($this->planet($stop['id'])['id_luna']);
            $next = $this->createColony($this->owner);
            $this->assertTrue(CorsairMoons::ensure($this->owner));
            $this->assertNotEmpty($this->planet($next['id'])['id_luna']);
        });
    }

    public function testTheSoldeGoesEachNightToTheBastionOfACorsairOnly(): void
    {
        $corvettes = $GLOBALS['resource'][280];
        self::$db->update("UPDATE %%PLANETS%% SET $corvettes = 5 WHERE id = :id;", [":id" => $this->target["id"]]);
        $this->withConfig(["corsair_daily_corvettes" => 100], function () use ($corvettes) {
            CorsairMoons::payDaily(1);
            $this->assertEquals(5, $this->planet($this->target["id"])[$corvettes]);

            self::$db->update("UPDATE %%PLANETS%% SET moon_role = :role WHERE id = :id;", [":role" => CorsairMoons::BASTION, ":id" => $this->target["id"]]);
            CorsairMoons::payDaily(1);
            $this->assertEquals(105, $this->planet($this->target["id"])[$corvettes]);

            self::$db->update("UPDATE %%USERS%% SET class_corsair = 0 WHERE id = :id;", [":id" => $this->owner["id"]]);
            CorsairMoons::payDaily(1);
            $this->assertEquals(105, $this->planet($this->target["id"])[$corvettes]);
        });
        self::$db->update("UPDATE %%USERS%% SET class_corsair = 1 WHERE id = :id;", [":id" => $this->owner["id"]]);
        $this->withConfig(["corsair_daily_corvettes" => 0], function () use ($corvettes) {
            CorsairMoons::payDaily(1);
            $this->assertEquals(105, $this->planet($this->target["id"])[$corvettes]);
        });
    }

    public function testAMobileMoonDestroyedForGoodIsNotGivenAgain(): void
    {
        $this->freshStops(1);
        self::$db->update('UPDATE %%PLANETS%% SET moon_role = 0 WHERE id = :id;', [':id' => $this->target['id']]);
        $this->assertTrue(CorsairMoons::ensure($this->owner));
        $mobile = self::$db->selectSingle('SELECT id FROM %%PLANETS%% WHERE id_owner = :owner AND moon_role = :role;',
            [':owner' => $this->owner['id'], ':role' => CorsairMoons::MOBILE]);
        self::$db->update('UPDATE %%PLANETS%% SET id_luna = 0 WHERE id_luna = :moon;', [':moon' => $mobile['id']]);
        self::$db->delete('DELETE FROM %%PLANETS%% WHERE id = :moon;', [':moon' => $mobile['id']]);

        // The next session sees a completed grant even though the moon is gone.
        $owner = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $this->owner['id']]);
        $this->assertTrue(CorsairMoons::ensure($owner));
        $this->assertEquals(0, self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%PLANETS%% WHERE id_owner = :owner AND moon_role = :role;',
            [':owner' => $this->owner['id'], ':role' => CorsairMoons::MOBILE], 'n'));
    }

    public function testTheAdminAddsAMobileMoonToACorsairOnly(): void
    {
        $this->freshStops(1);
        CorsairMoons::addFor(1, $this->owner['id']);
        $this->assertEquals(2, self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%PLANETS%% WHERE id_owner = :owner AND moon_role = :role;',
            [':owner' => $this->owner['id'], ':role' => CorsairMoons::MOBILE], 'n'));
        // Giving the Corsair its moons again keeps the extra one.
        CorsairMoons::ensure($this->owner);
        $this->assertEquals(2, self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%PLANETS%% WHERE id_owner = :owner AND moon_role = :role;',
            [':owner' => $this->owner['id'], ':role' => CorsairMoons::MOBILE], 'n'));

        try {
            CorsairMoons::addFor(1, $this->players(2)[0]['id']);
            $this->fail('Only a Corsair gets a mobile moon');
        } catch (DomainException $e) {
            $this->assertSame('cm_not_corsair', $e->getMessage());
        }
    }

    public function testEachKindOfMoonComesBackOrNotAsSet(): void
    {
        $fleet = $this->sendFleet(9, [214 => 500, 233 => 100], TIMESTAMP - 10);
        $this->withConfig(['mobile_moon_respawn' => 0], function () use ($fleet) {
            (new MissionCaseDestruction($fleet))->TargetEvent();
        });
        $this->assertEmpty($this->planet($this->target['id']));

        $colony = $this->createColony($this->owner);
        $bastion = \PlayerUtil::createMoon($this->owner['universe'], $colony['galaxy'], $colony['system'], $colony['planet'],
            $this->owner['id'], 1);
        self::$db->update('UPDATE %%PLANETS%% SET moon_role = :role WHERE id = :id;', [':role' => CorsairMoons::BASTION, ':id' => $bastion]);
        $this->target = $this->planet($bastion);
        $fleet = $this->sendFleet(9, [214 => 500, 233 => 100], TIMESTAMP - 10);
        $this->withConfig(['bastion_chance' => 100, 'bastion_respawn' => 1, 'corsair_moon_respawn' => 5], function () use ($fleet) {
            (new MissionCaseDestruction($fleet))->TargetEvent();
        });
        $moon = $this->planet($bastion);
        $this->assertNotEmpty($moon);
        $this->assertEquals($fleet['fleet_start_time'] + 5 * 3600, $moon['moon_arrival']);
    }

    public function testAPlayersPlanetIsAStopOnlyWithTheSettingAndItsOwnerIsTold(): void
    {
        $player = $this->players(2)[0];
        $planet = $this->createColony($player);
        $lair = $this->createColony($player);
        self::$db->update('UPDATE %%PLANETS%% SET lair_tier = 1 WHERE id = :id;', [':id' => $lair['id']]);

        $this->withMoonStops(CorsairMoons::STOPS_LAIRS, function () use ($planet) {
            $this->assertNotContains((int) $planet['id'], array_map('intval', array_column(CorsairMoons::destinations($this->owner), 'id')));
            $this->assertMoveRefused('cm_bad_target', (int) $planet['id']);
        });
        $this->withMoonStops(CorsairMoons::STOPS_PLAYERS, function () use ($player, $planet, $lair) {
            $stops = array_map('intval', array_column(CorsairMoons::destinations($this->owner), 'id'));
            $this->assertContains((int) $planet['id'], $stops);
            $this->assertLessThan(array_search((int) $planet['id'], $stops), array_search((int) $lair['id'], $stops),
                'lairs come before players\' planets');

            // Too many players' planets for a list: a stop is typed by its coordinates.
            $this->assertSame((int) $planet['id'], CorsairMoons::planetAt($this->owner, $planet['galaxy'], $planet['system'], $planet['planet']));
            $messages = $this->messageCount($player['id']);
            CorsairMoons::move($this->owner, (int) $this->target['id'], (int) $planet['id']);
            $this->assertEquals($this->target['id'], $this->planet($planet['id'])['id_luna']);
            $this->assertEquals($planet['planet'], $this->planet($this->target['id'])['planet']);
            $this->assertSame($messages + 1, $this->messageCount($player['id']));

            // A lair stop tells nobody.
            self::$db->update('UPDATE %%PLANETS%% SET moon_arrival = 0 WHERE id = :id;', [':id' => $this->target['id']]);
            $messages = $this->messageCount($player['id']);
            CorsairMoons::move($this->owner, (int) $this->target['id'], (int) $lair['id']);
            $this->assertSame($messages, $this->messageCount($player['id']));
            $this->assertEquals(0, $this->planet($planet['id'])['id_luna']);
        });
    }

    public function testAMoonMadeBeforeTheMobileMoonArrivesSendsItBackOnceThereItBlocksTheMoon(): void
    {
        $player = $this->players(2)[0];
        $planet = $this->createColony($player);
        $this->withMoonStops(CorsairMoons::STOPS_PLAYERS, function () use ($player, $planet) {
            CorsairMoons::move($this->owner, (int) $this->target['id'], (int) $planet['id']);
            // One hour flown.
            self::$db->update('UPDATE %%PLANETS%% SET moon_departure = :departure WHERE id = :id;',
                [':departure' => TIMESTAMP - 3600, ':id' => $this->target['id']]);

            $moonId = \PlayerUtil::createMoon($planet['universe'], $planet['galaxy'], $planet['system'], $planet['planet'], $player['id'], 20);
            $this->assertNotFalse($moonId);
            $this->assertEquals($moonId, $this->planet($planet['id'])['id_luna']);
            // Back to the planet it left, one hour away.
            $moon = $this->planet($this->target['id']);
            $this->assertEquals($this->target['id'], $this->planet($this->parentPlanet['id'])['id_luna']);
            $this->assertSame([$this->parentPlanet['galaxy'], $this->parentPlanet['system'], $this->parentPlanet['planet']],
                [$moon['galaxy'], $moon['system'], $moon['planet']]);
            $this->assertEquals(TIMESTAMP + 3600, $moon['moon_arrival']);

            // There, it keeps its planet from getting a moon.
            self::$db->update('UPDATE %%PLANETS%% SET moon_arrival = 0 WHERE id = :id;', [':id' => $this->target['id']]);
            $parent = $this->planet($this->parentPlanet['id']);
            $this->assertFalse(\PlayerUtil::createMoon($parent['universe'], $parent['galaxy'], $parent['system'], $parent['planet'],
                $this->owner['id'], 20));
        });
    }

    public function testTheTripLastsAsLongAsSet(): void
    {
        $this->withConfig(['corsair_moon_trip' => 3], function () {
            CorsairMoons::move($this->owner, (int) $this->target['id'], (int) $this->stop['id']);
            $this->assertEquals(TIMESTAMP + 3 * 3600, $this->planet($this->target['id'])['moon_arrival']);
        });
    }

    public function testWithItsOriginTakenTheMobileMoonGoesToTheNearestStop(): void
    {
        $player = $this->players(2)[0];
        $planet = $this->createColony($player);
        $this->withMoonStops(CorsairMoons::STOPS_PLAYERS, function () use ($player, $planet) {
            CorsairMoons::move($this->owner, (int) $this->target['id'], (int) $planet['id']);
            // The planet it left is gone meanwhile.
            self::$db->update('UPDATE %%PLANETS%% SET destruyed = 1 WHERE id = :id;', [':id' => $this->parentPlanet['id']]);
            $nearest = min(array_map(fn ($stop) => $this->distanceFromOrigin($stop), CorsairMoons::destinations($this->owner)));
            $this->assertMoonMadeAt($planet, $player);
            $this->assertSame($nearest, $this->distanceFromOrigin($this->planet($this->target['id'])));
        });
    }

    public function testWithNoStopLeftTheMobileMoonStillLeavesThePlayersMoonItsPlace(): void
    {
        $player = $this->players(2)[0];
        $planet = $this->createColony($player);
        $this->withMoonStops(CorsairMoons::STOPS_PLAYERS, fn () => CorsairMoons::move($this->owner, (int) $this->target['id'], (int) $planet['id']));
        $this->withMoonStops(CorsairMoons::STOPS_LAIRS, function () use ($player, $planet) {
            foreach (CorsairMoons::destinations($this->owner) as $stop) {
                self::$db->update('UPDATE %%PLANETS%% SET destruyed = 1 WHERE id = :id;', [':id' => $stop['id']]);
            }
            $this->assertSame([], CorsairMoons::destinations($this->owner));
            $this->assertMoonMadeAt($planet, $player);
        });
        $under = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id_luna = :moon;', [':moon' => $this->target['id']]);
        $this->assertNotEquals($this->owner['id'], $under['id_owner']);
        $this->assertNotEquals($planet['id'], $under['id']);
    }

    private function assertMoonMadeAt(array $planet, array $player): void
    {
        $moonId = \PlayerUtil::createMoon($planet['universe'], $planet['galaxy'], $planet['system'], $planet['planet'], $player['id'], 20);
        $this->assertNotFalse($moonId);
        $this->assertEquals($moonId, $this->planet($planet['id'])['id_luna']);
        $moon = $this->planet($this->target['id']);
        $under = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id_luna = :moon;', [':moon' => $moon['id']]);
        $this->assertSame([$under['galaxy'], $under['system'], $under['planet']], [$moon['galaxy'], $moon['system'], $moon['planet']]);
    }

    private function distanceFromOrigin(array $planet): int
    {
        $place = fn ($p) => [$p['galaxy'], $p['system'], $p['planet']];
        return (int) \FleetFunctions::GetTargetDistance($place($this->parentPlanet), $place($planet));
    }

    public function testADestroyedMobileMoonWaitingToComeBackStillBlocksTheMoon(): void
    {
        CorsairMoons::respawn((int) $this->target['id'], TIMESTAMP, 1);
        $this->assertTrue(CorsairMoons::away($this->planet($this->target['id'])));
        $this->assertFalse(CorsairMoons::onItsWay((int) $this->target['id']));
        $parent = $this->planet($this->parentPlanet['id']);
        $this->assertFalse(\PlayerUtil::createMoon($parent['universe'], $parent['galaxy'], $parent['system'], $parent['planet'],
            $this->owner['id'], 20));
    }

    public function testReleaseSkipsEveryPlanetBeingDeleted(): void
    {
        $this->createColony($this->owner);
        [$first, $next] = CorsairMoons::destinations($this->owner);

        CorsairMoons::release([$this->parentPlanet['id'], $first['id']]);

        $this->assertEmpty($this->planet($first['id'])['id_luna']);
        $this->assertEquals($this->target['id'], $this->planet($next['id'])['id_luna']);
    }

    public function testDeletingThePlanetUnderTheMobileMoonSendsTheMoonToAnotherStop(): void
    {
        $player = $this->players(2)[0];
        $planet = $this->createColony($player);
        $this->withMoonStops(CorsairMoons::STOPS_PLAYERS, function () use ($planet) {
            CorsairMoons::move($this->owner, (int) $this->target['id'], (int) $planet['id']);
            \PlayerUtil::deletePlanet((int) $planet['id']);
        });

        $moon = $this->planet($this->target['id']);
        $this->assertNotEmpty($moon);
        $this->assertEmpty($this->planet($planet['id']));
        // The first free stop: a planet of the Corsair, where the moon now is.
        $under = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id_luna = :moon;', [':moon' => $moon['id']]);
        $this->assertEquals($this->owner['id'], $under['id_owner']);
        $this->assertSame([$under['galaxy'], $under['system'], $under['planet']], [$moon['galaxy'], $moon['system'], $moon['planet']]);
        $this->assertTrue(CorsairMoons::away($moon));
    }

    private function messageCount($userId): int
    {
        return (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%MESSAGES%% WHERE message_owner = :id;', [':id' => $userId], 'n');
    }

    private function withMoonStops(int $stops, callable $test): void
    {
        $config = Config::get(1);
        $before = $config->corsair_moon_stops;
        $config->corsair_moon_stops = $stops;
        try {
            $test();
        } finally {
            $config->corsair_moon_stops = $before;
        }
    }

    // The stop of setUp() shares its coordinate with the test moon, so no moon can be made there: $count new stops.
    private function freshStops(int $count): void
    {
        self::$db->update('UPDATE %%PLANETS%% SET destruyed = 1 WHERE id = :id;', [':id' => $this->stop['id']]);
        for ($i = 0; $i < $count; $i++) {
            $this->createColony($this->owner);
        }
    }

    private function withConfig(array $values, callable $test): void
    {
        $config = Config::get(1);
        $before = [];
        foreach ($values as $key => $value) {
            $before[$key] = $config->$key;
            $config->$key = $value;
        }
        try {
            $test();
        } finally {
            foreach ($before as $key => $value) {
                $config->$key = $value;
            }
        }
    }

    private function bastionFactor(): float
    {
        return CorsairMoons::destroyFactor($this->planet($this->target['id']), 1);
    }

    private function withBastionChance(int $percent, callable $test): void
    {
        $config = Config::get(1);
        $before = $config->bastion_chance;
        $config->bastion_chance = $percent;
        try {
            $test();
        } finally {
            $config->bastion_chance = $before;
            $config->save();
        }
    }

    private function assertMoveRefused(string $reason, ?int $to = null): void
    {
        try {
            CorsairMoons::move($this->owner, (int) $this->target['id'], $to ?? (int) $this->stop['id']);
            $this->fail('The move should be refused: ' . $reason);
        } catch (DomainException $e) {
            $this->assertSame($reason, $e->getMessage());
        }
    }

    private function planet(int $id)
    {
        return self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
    }

    private function runFleets(int $fleetId): void
    {
        self::$db->update('UPDATE %%FLEETS_EVENT%% SET `lock` = :token WHERE fleetID = :id;', [':token' => 'corsair-moons-test', ':id' => $fleetId]);
        $handler = new FlyingFleetHandler();
        $handler->setToken('corsair-moons-test');
        $handler->run();
    }
}
