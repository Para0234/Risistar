<?php

namespace Risistar\Tests\Integration;

use Config;
use DomainException;
use FleetFunctions;
use Lairs;
use PlayerUtil;

class LairMoveTest extends GamePageTestCase
{
    private ?string $modules = null;
    private array $template = [];
    private int $renewal = 0;
    private int $savedStart = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $config = Config::get(1);
        $this->modules = $config->moduls;
        $modules = array_pad(explode(';', $this->modules), MODULE_AMOUNT, 1);
        $modules[MODULE_CORSAIRS] = 1;
        $config->moduls = implode(';', $modules);
        $this->template = Lairs::settings(1);
        self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET move_every = 1, move_radius = 10, renewal_hour = 23 WHERE tier = :tier;',
            [':tier' => $this->template['tier']]);
        // A lair day two days ahead, well into the season.
        $this->renewal = Lairs::nextRenewal(TIMESTAMP + 2 * 86400, 23);
        $this->savedStart = (int) $config->lair_start;
        $config->lair_start = $this->renewal - 5 * 86400;
    }

    protected function tearDown(): void
    {
        $config = Config::get(1);
        $config->moduls = $this->modules;
        $config->lair_start = $this->savedStart;
        parent::tearDown();
    }

    // A lair at position 8 of an empty system with free systems around, with some debris.
    private function lair(): array
    {
        $config = Config::get(1);
        for ($system = $config->max_system - 11; $system > 11; $system--) {
            $around = (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%PLANETS%% WHERE galaxy = 1
                AND `system` BETWEEN :from AND :to;', [':from' => $system - 10, ':to' => $system + 10], 'n');
            if ($around === 0) {
                $id = PlayerUtil::createPlanet(1, $system, 8, 1, $this->template['owner_id'], 'Lair');
                self::$db->update('UPDATE %%PLANETS%% SET lair_tier = :tier, lair_home_galaxy = 1, lair_home_system = :system,
                    der_metal = 1000, der_crystal = 500 WHERE id = :id;', [':tier' => $this->template['tier'], ':system' => $system, ':id' => $id]);
                return $this->planet($id);
            }
        }
        $this->fail('No empty stretch of systems for a lair.');
    }

    private function planet(int $id): array
    {
        return self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
    }

    private function move(array $lair): array
    {
        return Lairs::move(Lairs::settings(1), Lairs::start(1), (int) $lair['id'], $this->renewal + 60);
    }

    // The abandoned planet at the position $lair had, if any.
    private function abandoned(array $lair): ?array
    {
        return self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE universe = 1 AND galaxy = :galaxy AND `system` = :system
            AND planet = :planet AND planet_type = 1 AND abandoned_until != 0;',
            [':galaxy' => $lair['galaxy'], ':system' => $lair['system'], ':planet' => $lair['planet']]) ?: null;
    }

    // A fleet of the player to $lair landing at $arrival: an attack, or $mission to its planet $type.
    private function fleet(array $lair, int $arrival, int $mission = 1, int $type = 1, array $ships = [202 => 1]): int
    {
        $home = $GLOBALS['PLANET'];
        FleetFunctions::sendFleet($ships, $mission, $GLOBALS['USER']['id'], $home['id'], $home['galaxy'], $home['system'],
            $home['planet'], 1, $lair['id_owner'], $lair['id'], $lair['galaxy'], $lair['system'], $lair['planet'], $type,
            [901 => 0, 902 => 0, 903 => 0], $arrival, $arrival, $arrival + 3600);
        return (int) self::$db->selectSingle('SELECT MAX(fleet_id) AS id FROM %%FLEETS%% WHERE fleet_owner = :owner;',
            [':owner' => $GLOBALS['USER']['id']], 'id');
    }

    public function testALairLeavesForAFreeSpotNearItsHomeAndLeavesItsDebrisOnAnAbandonedPlanet(): void
    {
        $lair = $this->lair();
        $move = $this->move($lair);
        Lairs::moveTick(1, $move['block'] - 1);
        $this->assertFalse(Lairs::leaving((int) $lair['id'], $move['block'] - 1));
        $this->assertTrue(Lairs::leaving((int) $lair['id'], $move['block']));
        // Spies go on while fleets may still land.
        $this->assertFalse(Lairs::leaving((int) $lair['id'], $move['late'] - 1, 6));
        $this->assertTrue(Lairs::leaving((int) $lair['id'], $move['late'], 6));
        $this->assertSame($lair['system'], $this->planet((int) $lair['id'])['system']);

        // Its debris stay whole until it leaves.
        Lairs::moveTick(1, $move['leave'] - 1);
        $this->assertEquals(1000, $this->planet((int) $lair['id'])['der_metal']);
        $this->assertEquals(500, $this->planet((int) $lair['id'])['der_crystal']);
        $this->assertNull($this->abandoned($lair));
        $lairs = count(Lairs::lairs(1));
        Lairs::moveTick(1, $move['leave']);
        $moved = $this->planet((int) $lair['id']);
        $this->assertNotEquals($lair['system'], $moved['system']);
        $this->assertEquals(1, $moved['galaxy']);
        $this->assertLessThanOrEqual(10, abs($moved['system'] - $lair['system']));
        $this->assertEquals(0, $moved['der_metal']);
        $this->assertEquals(0, $moved['der_crystal']);
        $this->assertEquals($lair['system'], $moved['lair_home_system']);
        $this->assertFalse(Lairs::leaving((int) $lair['id'], $move['leave'] + 60));

        // Its debris stay behind, whole, on an abandoned planet of the lair account, which is no lair.
        $abandoned = $this->abandoned($lair);
        $this->assertNotNull($abandoned);
        $this->assertEquals(1000, $abandoned['der_metal']);
        $this->assertEquals(500, $abandoned['der_crystal']);
        $this->assertEquals($lair['id_owner'], $abandoned['id_owner']);
        $this->assertEquals(0, $abandoned['lair_tier']);
        $this->assertEquals(strtotime('+1 day', $move['leave']), $abandoned['abandoned_until']);
        $this->assertCount($lairs, Lairs::lairs(1));
        $this->assertNotContains((int) $abandoned['id'], array_map('intval', array_column(Lairs::lairs(1), 'id')));
        // It holds the position: no colony, no other lair there while it lasts.
        $this->assertFalse(PlayerUtil::isPositionFree(1, (int) $lair['galaxy'], (int) $lair['system'], (int) $lair['planet']));

        // Once a day only.
        Lairs::moveTick(1, $move['leave'] + 3600);
        $this->assertSame($moved['system'], $this->planet((int) $lair['id'])['system']);
    }

    public function testALairWithoutDebrisLeavesNoAbandonedPlanet(): void
    {
        $lair = $this->lair();
        self::$db->update('UPDATE %%PLANETS%% SET der_metal = 0, der_crystal = 0 WHERE id = :id;', [':id' => $lair['id']]);
        $move = $this->move($lair);
        Lairs::moveTick(1, $move['block']);
        Lairs::moveTick(1, $move['leave']);
        $this->assertNotEquals($lair['system'], $this->planet((int) $lair['id'])['system']);
        $this->assertNull($this->abandoned($lair));
        $this->assertTrue(PlayerUtil::isPositionFree(1, (int) $lair['galaxy'], (int) $lair['system'], (int) $lair['planet']));
    }

    public function testRecyclersFlyingToALairThatLeavesGoOnToItsAbandonedPlanet(): void
    {
        $lair = $this->lair();
        $move = $this->move($lair);
        $attack = $this->fleet($lair, $move['leave'] + 600);
        $recycler = $this->fleet($lair, $move['leave'] + 600, 8, 2, [209 => 1]);
        Lairs::moveTick(1, $move['block']);
        Lairs::moveTick(1, $move['leave']);
        $fleet = fn (int $id) => self::$db->selectSingle('SELECT fleet_mess, fleet_end_id FROM %%FLEETS%% WHERE fleet_id = :id;',
            [':id' => $id]);
        $this->assertEquals(FLEET_RETURN, $fleet($attack)['fleet_mess']);
        $this->assertEquals(0, $fleet($recycler)['fleet_mess']);
        $this->assertEquals($this->abandoned($lair)['id'], $fleet($recycler)['fleet_end_id']);
    }

    public function testRecyclersTurnBackWhenALairLeavesWithoutDebris(): void
    {
        $lair = $this->lair();
        self::$db->update('UPDATE %%PLANETS%% SET der_metal = 0, der_crystal = 0 WHERE id = :id;', [':id' => $lair['id']]);
        $move = $this->move($lair);
        $recycler = $this->fleet($lair, $move['leave'] + 600, 8, 2, [209 => 1]);
        Lairs::moveTick(1, $move['block']);
        $this->assertEquals(0, self::$db->selectSingle('SELECT fleet_mess FROM %%FLEETS%% WHERE fleet_id = :id;',
            [':id' => $recycler], 'fleet_mess'));
        Lairs::moveTick(1, $move['leave']);
        $this->assertEquals(FLEET_RETURN, self::$db->selectSingle('SELECT fleet_mess FROM %%FLEETS%% WHERE fleet_id = :id;',
            [':id' => $recycler], 'fleet_mess'));
    }

    public function testFriendsAndCorsairsMayHoldAtALair(): void
    {
        global $resource;
        $lair = [$resource[Lairs::HOLD_BUILDING] => 1] + $this->lair();
        $at = ['galaxy' => $lair['galaxy'], 'system' => $lair['system'], 'planet' => $lair['planet'], 'planettype' => 1,
            'IsAKS' => 0, 'Ship' => [204 => 1]];
        $missions = fn(): array => FleetFunctions::GetAvailableMissions($GLOBALS['USER'], $at, $lair);
        $this->assertNotContains(5, $missions());

        self::$db->insert('INSERT INTO %%BUDDY%% SET sender = :sender, owner = :owner, universe = 1;',
            [':sender' => $GLOBALS['USER']['id'], ':owner' => $lair['id_owner']]);
        $id = self::$db->lastInsertId();
        self::$db->insert('INSERT INTO %%BUDDY_REQUEST%% SET id = :id, text = :text;', [':id' => $id, ':text' => '']);
        $this->assertNotContains(5, $missions());

        self::$db->delete('DELETE FROM %%BUDDY_REQUEST%% WHERE id = :id;', [':id' => $id]);
        $this->assertContains(5, $missions());
        self::$db->delete('DELETE FROM %%BUDDY%% WHERE id = :id;', [':id' => $id]);
        $this->assertNotContains(5, $missions());

        $GLOBALS['USER']['class_corsair'] = 1;
        $this->assertContains(5, $missions());
    }

    public function testACorsairHoldsAtADepotOrOnAMoon(): void
    {
        global $USER, $reslist;
        // Every player may build the Dépôt de Faction (34) on a moon to enable allied defense (mission 5).
        $this->assertContains(34, \ClassAbilities::allowedBuildings($USER, $reslist, 3));
        $at = fn(int $type): array => ['galaxy' => 1, 'system' => 1, 'planet' => 1, 'planettype' => $type, 'IsAKS' => 0, 'Ship' => [204 => 1]];
        $host = ['id_owner' => $USER['id'] + 1, 'ally_deposit' => 0];
        $this->assertFalse(FleetFunctions::mayHoldAt($USER, 0, false));
        $this->assertNotContains(5, FleetFunctions::GetAvailableMissions($USER, $at(3), $host));
        $this->assertContains(5, FleetFunctions::GetAvailableMissions($USER, $at(3), ['ally_deposit' => 1] + $host));

        $corsair = ['class_corsair' => 1] + $USER;
        $this->assertTrue(FleetFunctions::mayHoldAt($corsair, 0, false));
        $this->assertNotContains(5, FleetFunctions::GetAvailableMissions($corsair, $at(1), $host));
        $this->assertContains(5, FleetFunctions::GetAvailableMissions($corsair, $at(1), ['ally_deposit' => 1] + $host));
        $this->assertContains(5, FleetFunctions::GetAvailableMissions($corsair, $at(3), $host));
    }

    public function testAnAbandonedPlanetTakesOnlyRecyclers(): void
    {
        $lair = $this->lair();
        $move = $this->move($lair);
        Lairs::moveTick(1, $move['block']);
        Lairs::moveTick(1, $move['leave']);
        $abandoned = $this->abandoned($lair);
        $at = ['galaxy' => $lair['galaxy'], 'system' => $lair['system'], 'planet' => $lair['planet'], 'IsAKS' => 0];
        $all = [202 => 1, 208 => 1, 209 => 1, 210 => 1, 214 => 1];
        $this->assertSame([], FleetFunctions::GetAvailableMissions($GLOBALS['USER'], $at + ['planettype' => 1, 'Ship' => $all], $abandoned));
        $this->assertSame([], FleetFunctions::GetAvailableMissions($GLOBALS['USER'], $at + ['planettype' => 1, 'Ship' => [210 => 1]], $abandoned));
        $this->assertSame([8], FleetFunctions::GetAvailableMissions($GLOBALS['USER'], $at + ['planettype' => 2, 'Ship' => [209 => 1]], $abandoned));
        foreach ([1, 2, 3, 4, 5, 6, 7, 9, 10] as $mission) {
            $this->assertFalse(Lairs::takes($abandoned, $mission, 1));
        }
        // The mobile moon of a Corsair never stops there.
        $this->assertNotContains((int) $abandoned['id'], array_map('intval', array_column(\CorsairMoons::destinations(
            ['id' => $lair['id_owner'], 'universe' => 1]), 'id')));
    }

    public function testAnAbandonedPlanetEmptiedByRecyclersGoesAwayAtOnce(): void
    {
        foreach (['class.MissionFunctions', 'missions/Mission.interface', 'missions/MissionCaseRecycling.class'] as $file) {
            require_once self::rootPath().'includes/classes/'.$file.'.php';
        }
        $lair = $this->lair();
        $move = $this->move($lair);
        Lairs::moveTick(1, $move['block']);
        Lairs::moveTick(1, $move['leave']);
        $abandoned = $this->abandoned($lair);
        $first = $this->fleet(['id' => $abandoned['id']] + $lair, $move['leave'] + 600, 8, 2, [209 => 1]);
        $second = $this->fleet(['id' => $abandoned['id']] + $lair, $move['leave'] + 1200, 8, 2, [209 => 1]);

        (new \MissionCaseRecycling(self::$db->selectSingle('SELECT * FROM %%FLEETS%% WHERE fleet_id = :id;',
            [':id' => $first])))->TargetEvent();

        $this->assertNull($this->abandoned($lair));
        $mess = fn (int $id) => (int) self::$db->selectSingle('SELECT fleet_mess FROM %%FLEETS%% WHERE fleet_id = :id;',
            [':id' => $id], 'fleet_mess');
        $this->assertSame(FLEET_RETURN, $mess($first));
        $this->assertEquals(1500, array_sum(array_map('floatval', self::$db->selectSingle('SELECT fleet_resource_metal,
            fleet_resource_crystal FROM %%FLEETS%% WHERE fleet_id = :id;', [':id' => $first]))));
        $this->assertSame(FLEET_RETURN, $mess($second));
    }

    public function testAnAbandonedPlanetGoesAwayTheNextDayAndTheFleetsFlyingThereTurnBack(): void
    {
        $lair = $this->lair();
        $move = $this->move($lair);
        Lairs::moveTick(1, $move['block']);
        Lairs::moveTick(1, $move['leave']);
        $abandoned = $this->abandoned($lair);
        $until = (int) $abandoned['abandoned_until'];
        $recycler = $this->fleet(['id' => $abandoned['id']] + $lair, $until + 600, 8, 2, [209 => 1]);

        $this->assertSame(0, Lairs::expire(1, $until - 1));
        $this->assertNotNull($this->abandoned($lair));
        $this->assertSame(1, Lairs::expire(1, $until));
        $this->assertNull($this->abandoned($lair));
        $this->assertSame(FLEET_RETURN, (int) self::$db->selectSingle('SELECT fleet_mess FROM %%FLEETS%% WHERE fleet_id = :id;',
            [':id' => $recycler], 'fleet_mess'));
        $this->assertGreaterThan(0, (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%MESSAGES%% WHERE message_owner = :owner
            AND message_type = :type AND message_text LIKE :text;', [':owner' => $GLOBALS['USER']['id'], ':type' => \MessageKind::FLEET_TYPE,
            ':text' => '%['.$lair['galaxy'].':'.$lair['system'].':'.$lair['planet'].']%'], 'n'));
        // The position is free again, and the moved lair stays.
        $this->assertTrue(PlayerUtil::isPositionFree(1, (int) $lair['galaxy'], (int) $lair['system'], (int) $lair['planet']));
        $this->assertNotNull($this->planet((int) $lair['id']));
    }

    public function testFleetsLandingInTheLastHourTurnBackAndTheOthersLand(): void
    {
        $lair = $this->lair();
        $move = $this->move($lair);
        $early = $this->fleet($lair, $move['late'] - 60);
        $late = $this->fleet($lair, $move['late'] + 60);
        Lairs::moveTick(1, $move['block']);
        $state = fn ($id) => (int) self::$db->selectSingle('SELECT fleet_mess FROM %%FLEETS%% WHERE fleet_id = :id;', [':id' => $id], 'fleet_mess');
        $this->assertSame(FLEET_OUTWARD, $state($early));
        $this->assertSame(FLEET_RETURN, $state($late));
        $this->assertGreaterThan(0, (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%MESSAGES%% WHERE message_owner = :owner
            AND message_type = :type AND message_text LIKE :text;', [':owner' => $GLOBALS['USER']['id'], ':type' => \MessageKind::FLEET_TYPE,
            ':text' => '%['.$lair['galaxy'].':'.$lair['system'].':'.$lair['planet'].']%'], 'n'));
    }

    public function testTheLairKeepsYesterdaysDoctrineUntilItLeaves(): void
    {
        $lair = $this->lair();
        $move = $this->move($lair);
        $doctrine = fn ($time) => Lairs::state($this->planet((int) $lair['id']), $time)['doctrine']['name'];
        $yesterday = $doctrine($move['start'] - 60);
        $today = $doctrine($move['leave'] + 60);
        $this->assertSame($yesterday, $doctrine($move['leave'] - 60));
        self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET move_every = 0 WHERE tier = :tier;', [':tier' => $this->template['tier']]);
        $this->assertSame($today, $doctrine($move['leave'] - 60));
    }

    public function testAMobileMoonOverTheLairKeepsItInPlace(): void
    {
        $lair = $this->lair();
        $move = $this->move($lair);
        self::$db->update('UPDATE %%PLANETS%% SET id_luna = 1 WHERE id = :id;', [':id' => $lair['id']]);
        $this->assertFalse(Lairs::leaving((int) $lair['id'], $move['block']));
        Lairs::moveTick(1, $move['leave']);
        $this->assertSame($lair['system'], $this->planet((int) $lair['id'])['system']);
    }

    public function testALairWhoseMoveWasMissedStaysAndTakesFleetsAgain(): void
    {
        $lair = $this->lair();
        $move = $this->move($lair);
        Lairs::moveTick(1, $move['leave'] + 3600);
        $this->assertSame($lair['system'], $this->planet((int) $lair['id'])['system']);
        $this->assertEquals(1000, $this->planet((int) $lair['id'])['der_metal']);
        $this->assertFalse(Lairs::leaving((int) $lair['id'], $move['leave'] + 3600));
    }

    public function testTheStaffSetsHowOftenAndHowFarLairsMove(): void
    {
        Lairs::saveMoves(1, '3', '7');
        $template = Lairs::settings(1);
        $this->assertEquals(3, $template['move_every']);
        $this->assertEquals(7, $template['move_radius']);
        foreach ([['-1', '7'], ['256', '7'], ['1', '0'], ['1', 'x']] as [$every, $radius]) {
            try {
                Lairs::saveMoves(1, $every, $radius);
                $this->fail("Accepted $every / $radius.");
            } catch (DomainException $e) {
                $this->assertSame('lairs_bad_moves', $e->getMessage());
            }
        }
    }
}
