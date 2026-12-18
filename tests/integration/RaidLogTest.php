<?php

namespace Risistar\Tests\Integration;

use MissionCaseAttack;
use MissionCaseRecycling;

class RaidLogTest extends MissionTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach (['class.BuildFunctions', 'class.PlanetRessUpdate', 'class.MissionFunctions', 'AchievementService.class',
            'missions/Mission.interface', 'missions/MissionCaseRecycling.class', 'missions/MissionCaseAttack.class', 'missions/functions/calculateSteal'] as $file) {
            require_once self::rootPath().'includes/classes/'.$file.'.php';
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $GLOBALS['reslist']['ressources'] = [901, 902, 903, 911, 921];
        $GLOBALS['reslist']['resstype'] = [1 => [901, 902, 903], 2 => [911], 3 => [921]];
        self::$db->delete('DELETE FROM %%RAID_LOG%%');
    }

    private function logged(int $kind): array
    {
        return self::$db->select('SELECT * FROM %%RAID_LOG%% WHERE owner = :owner AND kind = :kind',
            [':owner' => $GLOBALS['USER']['id'], ':kind' => $kind]);
    }

    private function fleet(int $id): array
    {
        return self::$db->selectSingle('SELECT * FROM %%FLEETS%% WHERE fleet_id = :id', [':id' => $id]);
    }

    public function testAWonRaidLogsWhatTheFleetCarriesHome(): void
    {
        $empty = array_map(static fn($id) => '`'.$GLOBALS['resource'][$id].'` = 0',
            array_merge($GLOBALS['reslist']['fleet'], $GLOBALS['reslist']['defense']));
        self::$db->update('UPDATE %%PLANETS%% SET metal = 90000, crystal = 60000, deuterium = 30000, '.implode(', ', $empty)
            .' WHERE id = :id', [':id' => $this->target['id']]);
        $fleet = $this->sendFleet(1, [203 => 20], TIMESTAMP - 10);
        (new MissionCaseAttack($fleet))->TargetEvent();
        $home = $this->fleet((int) $fleet['fleet_id']);
        $rows = $this->logged(0);
        $this->assertCount(1, $rows);
        $this->assertGreaterThan(0, (int) $rows[0]['metal']);
        foreach (['metal', 'crystal', 'deuterium'] as $res) {
            $this->assertEqualsWithDelta((float) $home['fleet_resource_'.$res], (float) $rows[0][$res], 1, $res);
        }
        $this->assertEquals($fleet['fleet_start_time'], $rows[0]['at']);
    }

    public function testRecyclingLogsOnlyTheDebrisCollected(): void
    {
        self::$db->update('UPDATE %%PLANETS%% SET der_metal = 5000, der_crystal = 3000 WHERE id = :id',
            [':id' => $this->target['id']]);
        $fleet = $this->sendFleet(8, [209 => 1], TIMESTAMP - 10, [901 => 100]);
        (new MissionCaseRecycling($fleet))->TargetEvent();
        $home = $this->fleet((int) $fleet['fleet_id']);
        $rows = $this->logged(1);
        $this->assertCount(1, $rows);
        $this->assertEquals((float) $home['fleet_resource_metal'] - 100, (float) $rows[0]['metal']);
        $this->assertEquals((float) $home['fleet_resource_crystal'], (float) $rows[0]['crystal']);
        $this->assertGreaterThan(0, (int) $rows[0]['crystal']);
    }

    private function emptyTarget(array $set): void
    {
        $columns = array_map(static fn($id) => '`'.$GLOBALS['resource'][$id].'` = '.(int) ($set[$id] ?? 0),
            array_merge($GLOBALS['reslist']['fleet'], $GLOBALS['reslist']['defense']));
        self::$db->update('UPDATE %%PLANETS%% SET metal = 90000, crystal = 60000, deuterium = 30000, '.implode(', ', $columns)
            .' WHERE id = :id', [':id' => $this->target['id']]);
    }

    private function logRow(int $owner, int $kind): ?array
    {
        return self::$db->selectSingle('SELECT * FROM %%RAID_LOG%% WHERE owner = :owner AND kind = :kind',
            [':owner' => $owner, ':kind' => $kind]) ?: null;
    }

    public function testAFightLogsTheCostOfWhatEachSideLostAfterTheDefencesAreRebuilt(): void
    {
        $this->emptyTarget([401 => 200]);
        $fleet = $this->sendFleet(1, [204 => 400], TIMESTAMP - 10);
        (new MissionCaseAttack($fleet))->TargetEvent();
        $left = (int) self::$db->selectSingle('SELECT misil_launcher FROM %%PLANETS%% WHERE id = :id',
            [':id' => $this->target['id']], 'misil_launcher');
        $this->assertLessThan(200, $left);
        $defender = $this->logRow((int) $this->target['id_owner'], 2);
        $this->assertEquals((200 - $left) * $GLOBALS['pricelist'][401]['cost'][901], $defender['metal']);
        $this->assertEquals(0, $defender['crystal']);

        $home = self::$db->selectSingle('SELECT fleet_array FROM %%FLEETS%% WHERE fleet_id = :id', [':id' => $fleet['fleet_id']]);
        $survivors = $home ? (int) explode(',', $home['fleet_array'])[1] : 0;
        $attacker = $this->logRow((int) $GLOBALS['USER']['id'], 2);
        if ($survivors === 400) {
            $this->assertNull($attacker);
        } else {
            $this->assertEquals((400 - $survivors) * $GLOBALS['pricelist'][204]['cost'][902], $attacker['crystal']);
        }
    }

    public function testTheDefenderLogsWhatWasTakenAndLairLootStaysApart(): void
    {
        $this->emptyTarget([]);
        $fleet = $this->sendFleet(1, [203 => 20], TIMESTAMP - 10);
        (new MissionCaseAttack($fleet))->TargetEvent();
        $loot = $this->logRow((int) $GLOBALS['USER']['id'], 0);
        $stolen = $this->logRow((int) $this->target['id_owner'], 3);
        foreach (['metal', 'crystal', 'deuterium'] as $res) {
            $this->assertEqualsWithDelta($loot[$res], $stolen[$res], 1, $res);
        }

        self::$db->delete('DELETE FROM %%RAID_LOG%%');
        $fleet = $this->sendFleet(1, [203 => 5], TIMESTAMP - 10);
        calculateSteal([$fleet['fleet_id'] => ['unit' => [203 => 5], 'fleetDetail' => $fleet,
            'player' => ['id' => $GLOBALS['USER']['id'], 'factor' => ['ShipStorage' => 0]]]],
            ['lair_tier' => 1] + self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id', [':id' => $this->target['id']]));
        $this->assertNull($this->logRow((int) $GLOBALS['USER']['id'], 0));
        $this->assertGreaterThan(0, (int) $this->logRow((int) $GLOBALS['USER']['id'], 4)['metal']);
    }
}
