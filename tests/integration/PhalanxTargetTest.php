<?php

namespace Risistar\Tests\Integration;

use ReflectionProperty;
use ShowPhalanxPage;
use template;

/**
 * Integration tests for the target of a phalanx scan.
 */
class PhalanxTargetTest extends MissionTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowPhalanxPage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        // IntegrationTestCase::setUpBeforeClass() loads vars.php inside a function, so its resource entries are not global.
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $GLOBALS['reslist']['ressources'] = [901, 902, 903, 911, 921];
        $GLOBALS['reslist']['resstype'] = [1 => [901, 902, 903], 2 => [911], 3 => [921]];
        // The scanner is in range of the target, with a phalanx and enough fuel
        $GLOBALS['PLANET']['galaxy'] = $this->target['galaxy'];
        $GLOBALS['PLANET']['system'] = $this->target['system'];
        $GLOBALS['PLANET']['phalanx'] = 2;
        $GLOBALS['PLANET']['deuterium'] = PHALANX_DEUTERIUM * 2;
        self::$db->update('UPDATE %%PLANETS%% SET deuterium = :fuel WHERE id = :id;', [':fuel' => PHALANX_DEUTERIUM * 2, ':id' => $GLOBALS['PLANET']['id']]);
        $GLOBALS['_REQUEST'] = ['galaxy' => $this->target['galaxy'], 'system' => $this->target['system'], 'planet' => $this->target['planet']];
    }

    public function testPlanetIsScannedAndFuelIsPaid(): void
    {
        $before = $this->fuel();

        $this->scan();

        $this->assertSame($this->target['name'], $this->assigned['name']);
        $this->assertEquals($before - PHALANX_DEUTERIUM, $this->fuel());
    }

    public function testEmptyPositionCostsNoFuel(): void
    {
        $GLOBALS['_REQUEST']['planet'] = 999;
        $before = $this->fuel();

        $this->scan();

        $this->assertArrayNotHasKey('name', $this->assigned);
        $this->assertEquals($before, $this->fuel());
    }

    public function testMoonIsNotScanned(): void
    {
        if (!$this->target['id_luna']) {
            \PlayerUtil::createMoon($this->target['universe'], $this->target['galaxy'], $this->target['system'],
                $this->target['planet'], $this->target['id_owner'], 20);
        }
        self::$db->delete('DELETE FROM %%PLANETS%% WHERE id = :id;', [':id' => $this->target['id']]);
        $before = $this->fuel();

        $this->scan();

        $this->assertArrayNotHasKey('name', $this->assigned);
        $this->assertEquals($before, $this->fuel());
    }

    public function testScanShowsBothIncomingGroupMembersWithoutTheirReturns(): void
    {
        $arrival = TIMESTAMP + 100;
        foreach ([1, 2] as $mission) {
            $fleet = $this->sendFleet($mission, [202 => 1], $arrival);
            self::$db->update('UPDATE %%FLEETS%% SET fleet_group = 42 WHERE fleet_id = :id;', [':id' => $fleet['fleet_id']]);
        }
        $this->scan();
        $this->assertSame([$arrival, $arrival], array_map('intval', array_column($this->assigned['fleetTable'], 'returntime')));
    }

    public function testScanKeepsForeignReturnButHidesCargo(): void
    {
        $fleet = $this->sendFleet(3, [202 => 1], TIMESTAMP + 100, [901 => 100]);
        self::$db->update('UPDATE %%FLEETS%% SET fleet_end_id = fleet_start_id, fleet_target_owner = fleet_owner,
            fleet_start_id = :planet, fleet_owner = :owner, fleet_mess = 1
            WHERE fleet_id = :id;', [':planet' => $this->target['id'], ':owner' => $this->target['id_owner'], ':id' => $fleet['fleet_id']]);
        $this->scan();
        $this->assertEquals([$fleet['fleet_end_time']], array_column($this->assigned['fleetTable'], 'returntime'));
        $table = new \FlyingFleetsTable();
        $table->setPhalanxMode();
        $this->assertFalse($table->canSeeCargo($this->target['id_owner']));
        $this->assertTrue($table->canSeeCargo($GLOBALS['USER']['id']));
    }

    public function testFuelShortageDoesNotChangeRangeOrChargeFuel(): void
    {
        $GLOBALS['PLANET']['deuterium'] = PHALANX_DEUTERIUM - 1;
        $before = $this->fuel();
        $this->assertTrue(ShowPhalanxPage::allowPhalanx($this->target['galaxy'], $this->target['system']));
        $this->scan();
        $this->assertArrayNotHasKey('fleetTable', $this->assigned);
        $this->assertEquals($before, $this->fuel());
    }

    private function scan(): void
    {
        $page = $this->page(ShowPhalanxPage::class, ['initTemplate', 'setWindow']);
        $tpl = $this->getMockBuilder(template::class)->disableOriginalConstructor()->onlyMethods(['loadscript'])->getMock();
        (new ReflectionProperty(ShowPhalanxPage::class, 'tplObj'))->setValue($page, $tpl);
        $this->callPage($page, 'show');
    }

    private function fuel(): float
    {
        return (float) self::$db->selectSingle('SELECT deuterium FROM %%PLANETS%% WHERE id = :id;', [':id' => $GLOBALS['PLANET']['id']], 'deuterium');
    }
}
