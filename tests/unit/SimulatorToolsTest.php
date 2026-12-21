<?php

namespace Risistar\Tests\Unit;

class SimulatorToolsTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath().'includes/pages/game/AbstractGamePage.class.php';
        require_once self::rootPath().'includes/pages/game/ShowBattleSimulatorPage.class.php';
        require_once self::rootPath().'includes/classes/SimulatorTools.class.php';
    }

    public function testReplayKeepsAcsSlotsAndDestroyedStacks(): void
    {
        $first = ['attacker'=>[
            ['userID'=>7, 'ships'=>[202=>[12,1,1,1]]],
            ['userID'=>7, 'ships'=>[202=>[50]]],
        ], 'defender'=>[['userID'=>9, 'ships'=>[401=>[100]]]]];
        $last = $first;
        $last['attacker'][0]['ships'] = [];
        $last['attacker'][1]['ships'][202] = [28];
        [$slots, $real] = \ShowBattleSimulatorPage::replay([
            'players'=>[7=>['tech'=>[173.5,160,120]], 9=>['tech'=>[100,110,120]]],
            'rounds'=>[$first,$last],
        ], [202,401]);
        self::assertSame([109=>173.5,110=>160,111=>120,202=>50], $slots[1][0]);
        self::assertSame([[202=>0],[202=>28]], $real['attacker']);
    }

    public function testReplayCountsOnlyCarriedShipsFoughtOnTheirOwn(): void
    {
        $first = ['attacker'=>[
            ['userID'=>7, 'ships'=>[238=>[1], 226=>[2050]]],
            ['userID'=>7, 'ships'=>[226=>[30]]],
        ], 'defender'=>[['userID'=>9, 'ships'=>[401=>[100]]]]];
        [$slots] = \ShowBattleSimulatorPage::replay([
            'players'=>[7=>['tech'=>[100,100,100]], 9=>['tech'=>[100,100,100]]],
            'rounds'=>[$first,$first],
        ], [238,226,401], [238=>[226=>2000]]);
        self::assertSame(50, $slots[0][0][226]);
        self::assertSame(30, $slots[1][0][226]);
    }

    public function testSalvoIncludesChargeAndInterceptors(): void
    {
        global $pricelist, $CombatCaps;
        $before = [$pricelist, $CombatCaps];
        try {
            $pricelist = [401=>['cost'=>[901=>2000,902=>0]],407=>['cost'=>[901=>10000,902=>10000]]];
            $CombatCaps = [503=>['attack'=>1000]];
            // 4,200 structure, 2,000 damage per missile, 5 interceptions by the full small shield and 4 interceptors.
            self::assertSame(12, \SimulatorTools::missiles([401=>11,407=>1], 4, 10, 0));
        } finally {
            [$pricelist, $CombatCaps] = $before;
        }
    }
}
