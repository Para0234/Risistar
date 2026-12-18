<?php

namespace Risistar\Tests\Integration;

class FleetDispatchTargetTest extends FleetDispatchTestCase
{
    public function testRecycleAtEmptyPositionDoesNotLaunch(): void
    {
        self::$db->delete('DELETE FROM %%PLANETS%% WHERE id = :id;', [':id' => $this->target['id']]);
        $GLOBALS['PLANET']['recycler'] = 1;
        $GLOBALS['_REQUEST']['mission'] = 8;
        $GLOBALS['_SESSION']['fleet']['dispatch-token']['fleet'] = [209 => 1];
        $GLOBALS['_SESSION']['fleet']['dispatch-token']['targetType'] = 2;

        $this->sendFleet();

        $this->assertNotNull($this->message);
        $this->assertEquals(1, $GLOBALS['PLANET']['recycler']);
        $this->assertEquals(1000000, $GLOBALS['PLANET']['deuterium']);
        $this->assertEquals(0, \FleetFunctions::GetCurrentFleets($GLOBALS['USER']['id']));
    }

    public function testAnEmptyPositionOffersColonisation(): void
    {
        // No planet row there: the lookup gives false.
        $this->assertSame([7], \FleetFunctions::GetAvailableMissions($GLOBALS['USER'],
            ['planet' => 8, 'planettype' => 1, 'Ship' => [208 => 1]], false));
    }

    public function testMissingMoonFailsTargetCheck(): void
    {
        require_once self::rootPath() . 'includes/pages/game/ShowFleetStep1Page.class.php';
        $GLOBALS['_REQUEST'] = ['galaxy' => $this->target['galaxy'], 'system' => $this->target['system'],
            'planet' => $this->target['planet'], 'planet_type' => 3];
        $page = $this->page(\ShowFleetStep1Page::class, ['sendJSON']);
        $page->expects($this->once())->method('sendJSON')->with($this->logicalNot($this->equalTo('OK')))
            ->willThrowException(new \RuntimeException('page-stopped'));
        $this->callPage($page, 'checkTarget');
    }

    public function testMoonMissingAtDispatchDoesNotLaunch(): void
    {
        $GLOBALS['_SESSION']['fleet']['dispatch-token']['targetType'] = 3;
        $this->sendFleet();
        $this->assertNotNull($this->message);
        $this->assertEquals(0, \FleetFunctions::GetCurrentFleets($GLOBALS['USER']['id']));
    }
}
