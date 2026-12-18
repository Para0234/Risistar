<?php

namespace Risistar\Tests\Unit;

/**
 * Seeded S20 battles and isolated S19 controls.
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CombatEngineV2Test extends UnitTestCase
{
    const ATTACKER = 1001;
    const DEFENDER = 1002;
    const ATTACKER_FLEET = 1;
    const DEFENDER_FLEET = 2;

    const ID_CORVETTE = 280;
    const ID_INTERCEPTEUR = 222;
    const ID_SHOOTER = 204;
    const ID_TARGET = 207;
    const ID_FILLER = 401;

    protected function setUp(): void
    {
        $engine = $this->getName(false) === 'testS19Controls' ? 'opbe-s19' : 'ronch';
        require_once self::rootPath() . 'includes/libs/' . $engine . '/utils/includer.php';
    }

    /**
     * More than HIST_EXACT_UNITS units a side: the rounds go through the histogram, with rapid fire, defences,
     * shields and shots of very different sizes.
     */
    public function testMultiRoundMixedFireBattleKeepsWholeFallingCounts(): void
    {
        foreach (array(5, 6, 7) as $seed) {
            $report = $this->fight(array($this, 'mixedAttackers'), array($this, 'mixedDefenders'), $seed);
            $this->assertGreaterThan(HIST_EXACT_UNITS, $this->sideCount($report->getResultAttackersFleetOnRound(1), self::ATTACKER));

            $this->assertValidRounds($report);
            $this->assertGreaterThanOrEqual(3, $report->getLastRoundNumber());
            $this->assertGreaterThan(0, $report->getRound(1)->getAttackersFireCount());
            $this->assertGreaterThan(0, $report->getRound(1)->getDefendersFireCount());
            // shields absorb damage, the new engine measures it while the round is resolved
            $this->assertGreaterThan(0, $report->getRound(1)->getDefendersAssorbedDamage());
            $this->assertGreaterThan(0, $report->getRound(1)->getAttachersAssorbedDamage());
        }
    }

    public function testS19Controls(): void
    {
        foreach (array(1, 2, 3, 4) as $seed) {
            $report = $this->fight($this->corvettes(1000), $this->intercepteurs(1136), $seed);
            $this->assertSame(1136, $this->typeCount($report->getResultDefendersFleetOnRound(1), self::DEFENDER, self::ID_INTERCEPTEUR));
        }
        foreach (array(1, 600) as $n) {
            $target = $n === 1 ? $this->loneTarget() : $this->loneTargetWithFiller(599);
            for ($seed = 1; $seed <= 4; $seed++) {
                $report = $this->fight($this->shooters($n, 400), $target, $seed);
                $after = $report->getResultDefendersFleetOnRound(1);
                $this->assertSame(1, $this->typeCount($after, self::DEFENDER, self::ID_TARGET));
                if ($n === 600) {
                    $this->assertSame(599, $this->typeCount($after, self::DEFENDER, self::ID_FILLER));
                }
            }
        }
        $report = $this->fight(array($this, 'mixedAttackers'), array($this, 'mixedDefenders'), 5);

        $this->assertValidRounds($report);
        $this->assertGreaterThan(0, $report->getRound(1)->getDefendersAssorbedDamage());
    }

    /**
     * Dead zone: 1,136 Intercepteurs (2.5 times the value of 1,000 Corvettes) take 1,000 shots that each remove 28 %
     * of a hull. The original engine pools the stack: the mean hull stays above 70 % and no Intercepteur explodes in
     * round 1. Ships hit two or three times explode under V2.
     */
    public function testIntercepteursNoLongerSoakCorvetteFireAtZeroLoss(): void
    {
        foreach (array(1, 2, 3, 4) as $seed) {
            $v2 = $this->fight($this->corvettes(1000), $this->intercepteurs(1136), $seed);

            $lost = 1136 - $this->typeCount($v2->getResultDefendersFleetOnRound(1), self::DEFENDER, self::ID_INTERCEPTEUR);
            $this->assertGreaterThan(120, $lost);
            $this->assertLessThan(280, $lost);

            $this->assertValidRounds($v2);
        }
    }

    /**
     * A small battle is played shot by shot: the lone target takes all ten shots (10 x 10.1 % of its hull) and dies
     * in round 1, and the report counts the shots really fired.
     */
    public function testSmallBattleIsPlayedShotByShot(): void
    {
        for ($seed = 1; $seed <= 20; $seed++) {
            $report = $this->fight($this->shooters(10, 101), $this->loneTarget(), $seed);

            $this->assertSame(0, $this->typeCount($report->getResultDefendersFleetOnRound(1), self::DEFENDER, self::ID_TARGET));
            $this->assertEquals(10, $report->getRound(1)->getAttackersFireCount());
            $this->assertEquals(1010, $report->getRound(1)->getAttackersFirePower());
            $this->assertValidRounds($report);
        }
    }

    public function testExplosionChanceBelowSeventyPercentHull(): void
    {
        // Exactly one hit, no shield. The histogram stores the surviving share before any draw.
        $transit = new \ReflectionMethod(\ShipType::class, 'histTransit');
        foreach ([[0.3, 1.0], [0.4, 0.6], [0.9, 0.1]] as [$damage, $survival]) {
            $absorbed = 0.0;
            [$mass] = $transit->invokeArgs(null, [[[1.0], [1.0]], [0, 1], 1, 1, $damage, 0, 0, &$absorbed]);
            $this->assertEqualsWithDelta($survival, array_sum($mass), 1e-9);
        }
    }

    public function testLightBoltsAreCutAtTheTargetShield(): void
    {
        // A 3800 shield absorbs the 1600 shot but not the 4000 shot. Averaging the two loses that distinction.
        $target = new \Ship(self::ID_TARGET, 600, [], 3800, [100000, 0], 0);
        $target->receiveShots(['pool' => 600, 'pw' => [1600, 4000], 'c0' => [0, 1, 2],
            'c1' => [0, 1600, 5600], 'c2' => [0, 1600 ** 2, 1600 ** 2 + 4000 ** 2]]);
        [, $shots, $power] = $target->getRoundLoad();
        $this->assertEquals([0, 1, 1], $shots);
        $this->assertEquals([0, 1600, 4000], $power);
    }

    public function testSmallStackInALargeBattleIsResolvedShipByShip(): void
    {
        // The last target must take the one remaining lethal shot, once, without spreading it over 600 ships.
        $target = new \Ship(self::ID_TARGET, 1, [], 0, [10000, 0], 0);
        $draw = (object) ['pool' => 1, 'rem' => [1]];
        $target->receiveShots(['pool' => 600, 'pw' => [1000], 'c0' => [0, 600], 'c1' => [0, 600000],
            'c2' => [0, 600000000], 'draw' => $draw]);
        $this->assertSame([0], $draw->rem);
        $this->assertEquals(1, $target->cleanShips()->getExplodedShips());
        $this->assertEquals(0, $target->getCount());
    }

    /**
     * Every round: whole, non-negative counts that never rise and never exceed the starting count. The original
     * engine may hold a whole count as a float; V2 counts are integers.
     */
    private function assertValidRounds(\BattleReport $report): void
    {
        $strictInt = defined('HIST_BINS');
        $previous = array();
        for ($round = 0; $round <= $report->getLastRoundNumber(); $round++) {
            $groups = array(
                'a' => $report->getResultAttackersFleetOnRound($round),
                'd' => $report->getResultDefendersFleetOnRound($round),
            );
            $seen = array();
            foreach ($groups as $side => $group) {
                foreach ($group->getIterator() as $idPlayer => $player) {
                    foreach ($player->getIterator() as $idFleet => $fleet) {
                        foreach ($fleet->getIterator() as $idType => $shipType) {
                            $count = $shipType->getCount();
                            $key = $side . ':' . $idPlayer . ':' . $idFleet . ':' . $idType;
                            if ($strictInt) {
                                $this->assertIsInt($count, $key);
                            } else {
                                $this->assertEquals(floor($count), $count, $key);
                            }
                            $this->assertGreaterThanOrEqual(0, $count, $key);
                            if ($round > 0) {
                                $this->assertArrayHasKey($key, $previous, 'a type appeared during the battle');
                                $this->assertLessThanOrEqual($previous[$key], $count, $key);
                            }
                            $seen[$key] = $count;
                        }
                    }
                }
            }
            $previous = $seen;
            if ($round > 0) {
                $fire = $report->getRound($round);
                foreach (array($fire->getAttackersFirePower(), $fire->getDefendersFirePower(),
                    $fire->getAttachersAssorbedDamage(), $fire->getDefendersAssorbedDamage()) as $figure) {
                    $this->assertTrue(is_finite($figure));
                    $this->assertGreaterThanOrEqual(0, $figure);
                }
            }
        }
    }

    /**
     * @param callable $attackers returns the attacking ShipType list (a battle changes them: built for each run)
     * @param callable $defenders returns the defending ShipType list
     */
    private function fight(callable $attackers, callable $defenders, int $seed): \BattleReport
    {
        mt_srand($seed);
        $attackerGroup = new \PlayerGroup(array(new \Player(self::ATTACKER, array(new \Fleet(self::ATTACKER_FLEET, $attackers())))));
        $defenderGroup = new \PlayerGroup(array(new \Player(self::DEFENDER, array(new \Fleet(self::DEFENDER_FLEET, $defenders())))));
        $battle = new \Battle($attackerGroup, $defenderGroup);
        $battle->startBattle();

        return $battle->getReport();
    }

    private function sideCount(\PlayerGroup $group, int $idPlayer): int
    {
        return $group->existPlayer($idPlayer) ? (int) $group->getPlayer($idPlayer)->getTotalCount() : 0;
    }

    private function typeCount(\PlayerGroup $group, int $idPlayer, int $idType): int
    {
        if (!$group->existPlayer($idPlayer)) {
            return 0;
        }
        foreach ($group->getPlayer($idPlayer)->getIterator() as $fleet) {
            if ($fleet->existShipType($idType)) {
                return (int) $fleet->getShipType($idType)->getCount();
            }
        }
        return 0;
    }

    public function mixedAttackers(): array
    {
        return array(
            new \Ship(204, 3000, array(210 => 5), 50, array(6000, 4000), 150),
            new \Ship(207, 300, array(204 => 3), 200, array(45000, 15000), 1000),
            new \Ship(215, 80, array(207 => 7), 400, array(30000, 40000), 700),
        );
    }

    public function mixedDefenders(): array
    {
        return array(
            new \Defense(401, 4000, array(), 20, array(2000, 0), 80),
            new \Defense(403, 300, array(), 100, array(6000, 2000), 250),
            new \Ship(204, 1500, array(), 50, array(6000, 4000), 150),
            new \Ship(210, 500, array(), 0, array(0, 1000), 0),
        );
    }

    private function corvettes(int $count): callable
    {
        return function () use ($count) {
            return array(new \Ship(self::ID_CORVETTE, $count, array(), 600, array(20000, 0), 2750));
        };
    }

    private function intercepteurs(int $count): callable
    {
        return function () use ($count) {
            return array(new \Ship(self::ID_INTERCEPTEUR, $count, array(), 800, array(30000, 40000), 1800));
        };
    }

    /** Shooters without shield or rapid fire. */
    private function shooters(int $count, int $power): callable
    {
        return function () use ($count, $power) {
            return array(new \Ship(self::ID_SHOOTER, $count, array(), 0, array(4000, 0), $power));
        };
    }

    /** One unarmed ship of 1,000 hull and no shield. */
    private function loneTarget(): callable
    {
        return function () {
            return array(new \Ship(self::ID_TARGET, 1, array(), 0, array(10000, 0), 0));
        };
    }

    /** The lone target beside unarmed units no shot can hurt. */
    private function loneTargetWithFiller(int $filler): callable
    {
        return function () use ($filler) {
            return array(
                new \Ship(self::ID_TARGET, 1, array(), 0, array(10000, 0), 0),
                new \Defense(self::ID_FILLER, $filler, array(), 0, array(10000000, 0), 0),
            );
        };
    }
}
