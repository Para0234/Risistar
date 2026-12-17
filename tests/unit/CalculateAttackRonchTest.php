<?php

namespace Risistar\Tests\Unit;

class CalculateAttackRonchTest extends UnitTestCase
{
    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testDebrisUsesUniverseRatesForBothSides()
    {
        $GLOBALS['LNG'] = ['tech' => [202 => 'Attacker', 203 => 'Defender', 401 => 'Defense']];
        require self::rootPath() . 'includes/classes/missions/functions/calculateAttack.php';
        require_once self::rootPath() . 'includes/classes/Database.class.php';
        $db = $this->createMock(\Database::class);
        $db->method('selectSingle')->willReturn(['nodebris' => 0]);
        (new \ReflectionProperty(\Database::class, 'instance'))->setValue(null, $db);

        $player = [
            'id' => 1000, 'military_tech' => 0, 'defence_tech' => 0, 'shield_tech' => 0,
            'factor' => ['Attack' => 0, 'Defensive' => 0, 'Shield' => 0],
        ];
        // One unit type per side, no rapid fire, and enough damage to destroy any target.
        foreach ([202, 203, 401] as $id) {
            $GLOBALS['CombatCaps'][$id] = ['attack' => 10000, 'shield' => 1, 'sd' => []];
        }
        $GLOBALS['pricelist'][202]['cost'] = [901 => 100, 902 => 40];
        $GLOBALS['pricelist'][203]['cost'] = [901 => 200, 902 => 80];
        $GLOBALS['pricelist'][401]['cost'] = [901 => 300, 902 => 120];

        foreach ([203, 401] as $defenderType) {
            $attackers = [1 => ['player' => $player, 'unit' => [202 => 10]]];
            $defenders = [0 => ['player' => ['id' => 1001] + $player, 'unit' => [$defenderType => 10]]];
            $result = \calculateAttack($attackers, $defenders, 25, 0);

            // The combat engine draws which units die at random, so the debris is checked
            // against the units actually lost (calculateAttack writes the survivors back).
            $attackerLost = 10 - (int) $attackers[1]['unit'][202];
            $this->assertGreaterThan(0, $attackerLost);
            $this->assertEquals([901 => 25 * $attackerLost, 902 => 10 * $attackerLost], $result['debris']['attacker']);
            $this->assertGreaterThan(0, $result['unitLost']['defender']);
            if ($defenderType === 203) {
                $defenderLost = 10 - (int) $defenders[0]['unit'][203];
                $this->assertGreaterThan(0, $defenderLost);
                $expected = [901 => 50 * $defenderLost, 902 => 20 * $defenderLost];
            } else {
                $expected = [901 => 0, 902 => 0];
            }
            $this->assertEquals($expected, $result['debris']['defender']);
        }
    }

    /**
     * Officer and achievement combat bonuses smaller than 10% (e.g. +3% Amiral, +1% blindage, +15% Bunker)
     * must scale unit stats in RONCH rather than being truncated by intval().
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testFractionalTechBonusesAreNotTruncated()
    {
        $GLOBALS['LNG'] = ['tech' => [202 => 'Attacker', 203 => 'Defender']];
        require self::rootPath() . 'includes/classes/missions/functions/calculateAttack.php';
        require_once self::rootPath() . 'includes/classes/Database.class.php';
        $db = $this->createMock(\Database::class);
        $db->method('selectSingle')->willReturn(['nodebris' => 0]);
        (new \ReflectionProperty(\Database::class, 'instance'))->setValue(null, $db);

        $GLOBALS['CombatCaps'][202] = ['attack' => 1000, 'shield' => 1000, 'sd' => []];
        $GLOBALS['CombatCaps'][203] = ['attack' => 10, 'shield' => 10, 'sd' => []];
        // Base hull = (metal + crystal) * 0.1 = 1000 for 202.
        $GLOBALS['pricelist'][202]['cost'] = [901 => 6000, 902 => 4000];
        $GLOBALS['pricelist'][203]['cost'] = [901 => 1000, 902 => 1000];

        $attacker = [
            'id' => 1000, 'military_tech' => 10, 'defence_tech' => 10, 'shield_tech' => 10,
            'factor' => ['Attack' => 0.03, 'Defensive' => 0.01, 'Shield' => 0.15],
        ];
        $defender = [
            'id' => 1001, 'military_tech' => 0, 'defence_tech' => 0, 'shield_tech' => 0,
            'factor' => ['Attack' => 0, 'Defensive' => 0, 'Shield' => 0],
        ];

        $attackers = [1 => ['player' => $attacker, 'unit' => [202 => 5]]];
        $defenders = [0 => ['player' => $defender, 'unit' => [203 => 5]]];
        $result = \calculateAttack($attackers, $defenders, 30, 0, 42);

        $stats = $result['rw'][0]['infoA'][1][202];
        $this->assertEqualsWithDelta(2030.0, $stats['att'], 1e-6);
        $this->assertEqualsWithDelta(2150.0, $stats['shield'], 1e-6);
        $this->assertEqualsWithDelta(2010.0, $stats['def'], 1e-6);
        $this->assertEqualsWithDelta(5 * 2030.0, $result['rw'][0]['attack'], 1e-6);
    }
}
