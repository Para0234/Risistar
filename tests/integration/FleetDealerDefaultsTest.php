<?php

namespace Risistar\Tests\Integration;

use BuildFunctions;
use Config;
use RuntimeException;
use ShowFleetDealerPage;

/**
 * Integration tests for the fleet dealer settings of a new universe.
 */
class FleetDealerDefaultsTest extends GamePageTestCase
{

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/pages/game/ShowFleetDealerPage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $GLOBALS['reslist']['ressources'] = [901, 902, 903, 911, 921];
        $GLOBALS['reslist']['resstype'] = [1 => [901, 902, 903], 2 => [911], 3 => [921]];
    }

    private function sell(int $shipId, int $count): void
    {
        $this->message = null;
        $GLOBALS['_REQUEST'] = ['shipID' => $shipId, 'count' => $count];
        $page = $this->getMockBuilder(ShowFleetDealerPage::class)->disableOriginalConstructor()
            ->onlyMethods(['assign', 'display', 'redirectTo', 'printMessage'])->getMock();
        $page->method('printMessage')->willReturnCallback(function ($message) {
            $this->message = $message;
            throw new RuntimeException('page-stopped');
        });
        $this->callPage($page, 'send');
    }

    public function testDealerRejectsShipsExcludedByConfiguration(): void
    {
        global $reslist;

        $allowed = explode(',', Config::get(1)->trade_allowed_ships);
        $this->assertNotEmpty(array_filter($allowed));
        $this->assertSame([], array_diff($allowed, $reslist['fleet']), 'Only ships are sold by default.');

        Config::get(1)->trade_allowed_ships = implode(',', array_diff($allowed, [280]));
        $GLOBALS['PLANET']['corsair_corvette'] = 3;
        self::$db->update('UPDATE %%PLANETS%% SET corsair_corvette = 3 WHERE id = :id;', [':id' => $GLOBALS['PLANET']['id']]);
        try {
            $this->sell(280, 1);
        } finally {
            Config::get(1)->trade_allowed_ships = implode(',', $allowed);
        }
        $this->assertSame($GLOBALS['LNG']['tr_exchange_error'], $this->message);
        $this->assertEquals(3, $GLOBALS['PLANET']['corsair_corvette']);
    }

    public function testDealerPaysBackTheBuildPriceLessTheCharge(): void
    {
        // The hunter costs metal, crystal, deuterium and dark matter.
        $GLOBALS['PLANET']['hunter'] = 4;
        self::$db->update('UPDATE %%PLANETS%% SET hunter = 4 WHERE id = :id;', [':id' => $GLOBALS['PLANET']['id']]);
        $price = BuildFunctions::getElementPrice($GLOBALS['USER'], $GLOBALS['PLANET'], 235, false, 2);
        $this->assertGreaterThan(0, $price[903]);
        $this->assertGreaterThan(0, $price[921]);
        $before = [$GLOBALS['PLANET']['metal'], $GLOBALS['PLANET']['crystal'], $GLOBALS['PLANET']['deuterium'],
            $GLOBALS['USER']['darkmatter']];

        $this->sell(235, 2);

        $this->assertSame($GLOBALS['LNG']['tr_exchange_done'], $this->message);
        $share = 1 - Config::get(1)->trade_charge / 100;
        $this->assertGreaterThan(0, $share);
        $this->assertEqualsWithDelta([$before[0] + $share * $price[901], $before[1] + $share * $price[902],
            $before[2] + $share * $price[903], $before[3] + $share * $price[921]],
            [$GLOBALS['PLANET']['metal'], $GLOBALS['PLANET']['crystal'], $GLOBALS['PLANET']['deuterium'],
            $GLOBALS['USER']['darkmatter']], 0.001);
        $this->assertEquals(2, self::$db->selectSingle('SELECT hunter FROM %%PLANETS%% WHERE id = :id;',
            [':id' => $GLOBALS['PLANET']['id']], 'hunter'));
    }

    public function testDealerRefusesDefences(): void
    {
        $GLOBALS['PLANET']['misil_launcher'] = 4;

        $this->sell(401, 1);

        $this->assertSame($GLOBALS['LNG']['tr_exchange_error'], $this->message);
        $this->assertEquals(4, $GLOBALS['PLANET']['misil_launcher']);
    }
}
