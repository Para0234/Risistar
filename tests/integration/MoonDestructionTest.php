<?php

namespace Risistar\Tests\Integration;

use Config;
use CorsairMoons;
use MissionCaseDestruction;

class MoonDestructionTest extends MoonDestructionTestCase
{
    public function testFleetsToTheMoonAndItsPlanetEndAtThePlanet(): void
    {
        $toMoon = $this->sendFleet(3, [202 => 1], TIMESTAMP + 1000);
        $nextDestruction = $this->sendFleet(9, [214 => 1], TIMESTAMP + 1000);
        $moon = $this->target;
        $this->target = $this->parentPlanet;
        $toPlanet = $this->sendFleet(3, [202 => 1], TIMESTAMP + 1000);
        $this->target = $moon;

        $this->destroyMoon();

        foreach ([$toMoon, $nextDestruction, $toPlanet] as $fleet) {
            $saved = self::$db->selectSingle('SELECT fleet_end_id, fleet_end_type, fleet_mission FROM %%FLEETS%% WHERE fleet_id = :id;', [':id' => $fleet['fleet_id']]);
            $this->assertEquals($this->parentPlanet['id'], $saved['fleet_end_id']);
            $this->assertEquals(1, $saved['fleet_end_type']);
            // A destruction mission cannot target a planet, so it becomes an attack
            $this->assertEquals($fleet === $nextDestruction ? 1 : 3, $saved['fleet_mission']);
        }
    }

    public function testDebrisIsAddedWhenTheMoonSurvives(): void
    {
        $this->assertDebrisAdded(10000, false);
    }

    public function testDebrisIsAddedWhenTheMoonIsDestroyed(): void
    {
        $this->assertDebrisAdded(4000, true);
    }

    private function assertDebrisAdded(int $diameter, bool $destroyed): void
    {
        self::$db->update('UPDATE %%PLANETS%% SET der_metal = 12345, der_crystal = 6789 WHERE id = :id;',
            [':id' => $this->parentPlanet['id']]);
        self::$db->update('UPDATE %%PLANETS%% SET diameter = :diameter, ' . $GLOBALS['resource'][202] . ' = 1, der_metal = 0, der_crystal = 0 WHERE id = :id;',
            [':diameter' => $diameter, ':id' => $this->target['id']]);
        $fleet = $this->sendFleet(9, [214 => 500, 233 => 100], TIMESTAMP - 10);
        (new MissionCaseDestruction($fleet))->TargetEvent();
        $moon = self::$db->selectSingle('SELECT id FROM %%PLANETS%% WHERE id = :id;', [':id' => $this->target['id']]);
        $this->assertSame($destroyed, empty($moon));
        // The owner who lost the moon earns the achievement, never the attacker.
        $this->assertEquals((int) $destroyed, self::$db->selectSingle(
            'SELECT ach_moon_destroyed FROM %%USERS%% WHERE id = :id',
            [':id' => $this->target['id_owner']], 'ach_moon_destroyed'));
        $this->assertEquals(0, self::$db->selectSingle(
            'SELECT ach_moon_destroyed FROM %%USERS%% WHERE id = :id',
            [':id' => $fleet['fleet_owner']], 'ach_moon_destroyed'));
        $reports = self::$db->select('SELECT raport FROM %%RW%% WHERE time = :time AND attacker = :owner;',
            [':time' => $fleet['fleet_start_time'], ':owner' => (string) $fleet['fleet_owner']]);
        $this->assertCount(1, $reports);
        require_once self::rootPath() . 'includes/classes/CombatReportCodec.class.php';
        $this->assertStringStartsWith(\CombatReportCodec::PREFIX, $reports[0]['raport'], 'stored in the compact format');
        $report = \CombatReportCodec::decode($reports[0]['raport']);
        $this->assertGreaterThan(0, array_sum($report['debris']));
        $planet = self::$db->selectSingle('SELECT der_metal, der_crystal FROM %%PLANETS%% WHERE id = :id;', [':id' => $this->parentPlanet['id']]);
        $this->assertEquals(12345 + $report['debris'][901], $planet['der_metal']);
        $this->assertEquals(6789 + $report['debris'][902], $planet['der_crystal']);
    }

    public function testItsOwnersFleetsComeHomeAndTheFleetsFlyingToItAreNotSentToThePlanetBelow(): void
    {
        $corsair = $this->players(3)[2];
        self::$db->update('UPDATE %%USERS%% SET class_corsair = 1 WHERE id = :id;', [':id' => $corsair['id']]);
        self::$db->update('UPDATE %%PLANETS%% SET id_owner = :owner, moon_role = :role WHERE id = :id;',
            [':owner' => $corsair['id'], ':role' => CorsairMoons::MOBILE, ':id' => $this->target['id']]);
        $this->target = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $this->target['id']]);

        // A fleet that left the moon for the planet below, and a transport flying to the moon.
        $fromMoon = $this->sendFleet(3, [202 => 1], TIMESTAMP + 1000);
        self::$db->update('UPDATE %%FLEETS%% SET fleet_owner = :owner, fleet_start_id = :moon, fleet_start_type = 3, fleet_start_planet = 99,
            fleet_end_id = :planet, fleet_end_type = 1 WHERE fleet_id = :id;', [':owner' => $corsair['id'],
            ':moon' => $this->target['id'], ':planet' => $this->parentPlanet['id'], ':id' => $fromMoon['fleet_id']]);
        $toMoon = $this->sendFleet(3, [202 => 1], TIMESTAMP + 1000);

        $config = Config::get(1);
        $respawn = $config->mobile_moon_respawn;
        $config->mobile_moon_respawn = 0;
        try {
            $this->destroyMoon();
        } finally {
            $config->mobile_moon_respawn = $respawn;
        }

        $back = self::$db->selectSingle('SELECT fleet_start_id, fleet_start_type, fleet_start_galaxy, fleet_start_system, fleet_start_planet FROM %%FLEETS%% WHERE fleet_id = :id;', [':id' => $fromMoon['fleet_id']]);
        $this->assertEquals($corsair['id_planet'], $back['fleet_start_id']);
        $this->assertEquals(1, $back['fleet_start_type']);
        $home = self::$db->selectSingle('SELECT galaxy, `system`, planet FROM %%PLANETS%% WHERE id = :id;', [':id' => $corsair['id_planet']]);
        foreach ($home as $field => $value) {
            $this->assertEquals($value, $back['fleet_start_'.$field]);
        }
        // Its target is gone: the fleet handler sends it home on arrival.
        $this->assertEquals($this->target['id'], self::$db->selectSingle('SELECT fleet_end_id FROM %%FLEETS%% WHERE fleet_id = :id;',
            [':id' => $toMoon['fleet_id']], 'fleet_end_id'));
    }
}
