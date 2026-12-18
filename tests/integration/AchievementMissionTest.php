<?php

namespace Risistar\Tests\Integration;

use AchievementCatalog;
use AchievementService;
use MissionCaseAttack;
use MissionCaseExpedition;
use MissionCaseRecycling;
use MissionCaseStayAlly;

class AchievementMissionTest extends MissionTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach (['class.BuildFunctions', 'class.PlanetRessUpdate', 'class.MissionFunctions', 'AchievementService.class',
            'missions/Mission.interface', 'missions/MissionCaseStayAlly.class', 'missions/MissionCaseRecycling.class',
            'missions/MissionCaseExpedition.class', 'missions/MissionCaseAttack.class'] as $file) {
            require_once self::rootPath().'includes/classes/'.$file.'.php';
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $GLOBALS['reslist']['ressources'] = [901, 902, 903, 911, 921];
        $GLOBALS['reslist']['resstype'] = [1 => [901, 902, 903], 2 => [911], 3 => [921]];
    }

    private function sender(): array
    {
        return self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id', [':id' => $GLOBALS['USER']['id']]);
    }

    public function testHeldFleetEarnsTheAllyAchievementOnlyByFightingForItsHost(): void
    {
        [$helper, $host, $raider] = $this->players(3);
        self::$db->update('UPDATE %%USERS%% SET ally_id = 42 WHERE id IN (:helper, :host)',
            [':helper' => $helper['id'], ':host' => $host['id']]);
        $arrival = TIMESTAMP - 10;
        $held = $this->sendFleet(5, [202 => 1], $arrival);
        self::$db->update('UPDATE %%FLEETS%% SET fleet_end_stay = :until WHERE fleet_id = :id',
            [':until' => TIMESTAMP + 500, ':id' => $held['fleet_id']]);
        $held['fleet_end_stay'] = TIMESTAMP + 500;
        (new MissionCaseStayAlly($held))->TargetEvent();
        // Arriving is not enough.
        $this->assertEquals(0, $this->sender()['ach_stay_ally_done']);

        $this->setUser($raider);
        $attack = $this->sendFleet(1, [204 => 1], $arrival);
        (new MissionCaseAttack($attack))->TargetEvent();
        $flags = array_column($this->players(3), 'ach_stay_ally_done', 'id');
        $this->assertEquals(1, $flags[$helper['id']]);
        $this->assertEquals(0, $flags[$host['id']]);
        $this->assertEquals(0, $flags[$raider['id']]);
        $this->assertTrue(AchievementService::claim($helper['id'], 'achievements_community3'));
    }

    public function testExpeditionRequiresFiveTripsThatExplored(): void
    {
        $this->assertEquals(0, $this->sender()['ach_expedition_done']);
        for ($i = 1; $i <= 5; $i++) {
            $fleet = $this->sendFleet(15, [202 => 1], TIMESTAMP - 10);
            // Arriving is not enough: a fleet recalled on arrival has explored nothing.
            (new MissionCaseExpedition($fleet))->TargetEvent();
            $this->assertEquals($i - 1, $this->sender()['ach_expedition_done']);
            $this->assertFalse(AchievementService::claim($fleet['fleet_owner'], 'achievements_fleet2'));
            // The first hour of the hold is played: the trip counts.
            $held = self::$db->selectSingle('SELECT * FROM %%FLEETS%% WHERE fleet_id = :id', [':id' => $fleet['fleet_id']]);
            (new MissionCaseExpedition($held))->EndStayEvent();
            $this->assertEquals($i, $this->sender()['ach_expedition_done']);
        }
        $this->assertTrue(AchievementService::claim($fleet['fleet_owner'], 'achievements_fleet2'));
    }

    public function testRecyclingRequiresBothResourcesOnOneTrip(): void
    {
        $haul = AchievementCatalog::RECYCLE;
        $ships = (int) ceil(array_sum($haul) / $GLOBALS['pricelist'][209]['capacity']);
        self::$db->update('UPDATE %%PLANETS%% SET recycler = :ships WHERE id = :id',
            [':ships' => $ships * 2, ':id' => $GLOBALS['PLANET']['id']]);
        foreach ([1, 0] as $missing) {
            self::$db->update('UPDATE %%PLANETS%% SET der_metal = :metal, der_crystal = :crystal WHERE id = :id',
                [':metal' => $haul['metal'], ':crystal' => $haul['crystal'] - $missing, ':id' => $this->target['id']]);
            $fleet = $this->sendFleet(8, [209 => $ships], TIMESTAMP - 10);
            (new MissionCaseRecycling($fleet))->TargetEvent();
            $this->assertEquals(1 - $missing, $this->sender()['ach_recycling_done']);
        }
        $this->assertTrue(AchievementService::claim($GLOBALS['USER']['id'], 'achievements_fleet4'));
    }

    public static function groupedAttacks(): array
    {
        return [
            'solo ACS' => [false, true, false],
            'empty target' => [true, false, false],
            'two attackers in combat' => [true, true, true],
        ];
    }

    /** @dataProvider groupedAttacks */
    public function testGroupedCombatCountsOncePerAttacker(bool $partner, bool $defended, bool $earned): void
    {
        $arrival = TIMESTAMP - 10;
        $leader = $this->sendFleet(1, [204 => 1], $arrival);
        [$first, $host, $second] = $this->players(3);
        if ($partner) {
            $this->setUser($second);
        }
        if ($defended) {
            $ship = $GLOBALS['resource'][204];
            self::$db->update("UPDATE %%PLANETS%% SET `$ship` = 10 WHERE id = :id", [':id' => $this->target['id']]);
        }
        $member = $this->sendFleet(2, [204 => 1], $arrival);
        self::$db->insert('INSERT INTO %%AKS%% (name, target, ankunft) VALUES (:name, :target, :time)',
            [':name' => 'Test', ':target' => $this->target['id'], ':time' => $arrival]);
        $leader['fleet_group'] = self::$db->lastInsertId();
        self::$db->update('UPDATE %%FLEETS%% SET fleet_group = :group WHERE fleet_id IN (:first, :second)',
            [':group' => $leader['fleet_group'], ':first' => $leader['fleet_id'], ':second' => $member['fleet_id']]);
        $this->setUser($first);
        $before = $this->sender();
        $this->assertEquals(0, $before['ach_acs_done']);
        (new MissionCaseAttack($leader))->TargetEvent();
        $this->assertEquals($before['ach_attacks'] + 1, $this->sender()['ach_attacks']);
        $flags = array_map('intval', array_column($this->players(3), 'ach_acs_done'));
        $this->assertSame([(int) $earned, 0, (int) $earned], $flags);
        $this->assertSame($earned, AchievementService::claim($first['id'], 'achievements_fleet3'));
    }

    public function testForeignDebrisCannotBeCollectedOnArrival(): void
    {
        self::$db->update('UPDATE %%PLANETS%% SET universe = 2, der_metal = 100 WHERE id = :id', [':id' => $this->target['id']]);
        $fleet = $this->sendFleet(8, [209 => 1], TIMESTAMP - 10);
        (new MissionCaseRecycling($fleet))->TargetEvent();
        $this->assertEquals(100, self::$db->selectSingle('SELECT der_metal FROM %%PLANETS%% WHERE id = :id',
            [':id' => $this->target['id']], 'der_metal'));
    }

    public function testSpyPreservesFuelSpentAfterSnapshot(): void
    {
        require_once self::rootPath().'includes/classes/missions/MissionCaseSpy.class.php';
        $id = $this->target['id'];
        self::$db->commit();
        try {
            $this->withStaleSnapshot('UPDATE '.PLANETS.' SET deuterium = 123, last_update = :now WHERE id = :id',
                [':id' => $id, ':now' => TIMESTAMP - 10], function () use ($id) {
                    // The snapshot helper started the transaction directly on PDO.
                    $depth = new \ReflectionProperty(self::$db, 'transactionDepth');
                    $depth->setValue(self::$db, 1);
                    try {
                        $fleet = $this->sendFleet(6, [210 => 1], TIMESTAMP - 10);
                        (new \MissionCaseSpy($fleet))->TargetEvent();
                    } finally {
                        $depth->setValue(self::$db, 0);
                    }
                    $this->assertEquals(123, self::$db->selectSingle('SELECT deuterium FROM %%PLANETS%% WHERE id = :id FOR UPDATE',
                        [':id' => $id], 'deuterium'));
                });
        } finally {
            self::$db->update('UPDATE %%PLANETS%% SET deuterium = :fuel, last_update = :last WHERE id = :id',
                [':id' => $id, ':fuel' => $this->target['deuterium'], ':last' => $this->target['last_update']]);
        }
    }
}
