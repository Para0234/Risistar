<?php

namespace Risistar\Tests\Unit;

use ShowRaportPage;

/**
 * The game's way into both combat engines, end to end: calculateAttack() (2Moons adapter), GenerateReport(), and the report as the
 * report page reads it back. Only one engine can be loaded, so each test runs in its own
 * process: one with the new engine, one with the rollback switch.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CombatEngineAdapterTest extends UnitTestCase
{
    use LegacyBattleReportRounds;

    public function testEngineV2RunsTheGameAdapterAndReport(): void
    {
        self::loadGame();
        $this->assertTrue(defined('HIST_BINS'));

        $result = $this->runAcsBattle();

        $stats = calculateAttackStats();
        $this->assertSame('ronch', $stats['engine']);
        $this->assertFalse($stats['fallback']);
        $this->assertNull($stats['fallbackReason']);
        $this->assertSame(2, $stats['attackerPlayers']);
        $this->assertSame(2, $stats['defenderPlayers']);

        $this->assertCountsAreWhole($result, true);
        $this->assertStoredReportReadsAsTheLegacyFormat($result);
    }

    public function testS19RunsTheOriginalEngine(): void
    {
        self::loadGame(0);
        $this->assertFalse(defined('HIST_BINS'));

        $result = $this->runAcsBattle();

        $stats = calculateAttackStats();
        $this->assertSame('original', $stats['engine']);
        $this->assertFalse($stats['fallback']);
        // the original engine draws as it always did: no seed, in the result or in the report
        $this->assertArrayNotHasKey('seed', $result);
        $this->assertNull($stats['seed']);
        $this->assertArrayNotHasKey('seed', GenerateReport($result, self::reportInfo()));

        $this->assertCountsAreWhole($result, false);
        $this->assertStoredReportReadsAsTheLegacyFormat($result);

        // the original pooled stack: 1,136 Intercepteurs lose nothing in round 1
        foreach (array(1, 2, 3) as $seed) {
            $this->assertSame(1136, $this->runCorvettesAgainstIntercepteurs($seed));
        }
    }

    /**
     * The losses count metal, crystal and deuterium, as the points do: a lost Corvette (20,000 metal, 30,000 deuterium)
     * counts 50,000. The battle and the debris (metal and crystal only) are the same as with no deuterium in the price.
     */
    public function testLossesCountTheDeuterium(): void
    {
        self::loadGame();

        $this->assertLostCorvetteCountsItsDeuterium();
    }

    /**
     * The same rule with the original engine (rollback switch): it is a display and a statistic, not the battle.
     */
    public function testLossesCountTheDeuteriumWithTheOriginalEngine(): void
    {
        self::loadGame(0);

        $this->assertLostCorvetteCountsItsDeuterium();
    }

    /**
     * The class repair reads the users row of every real player, whatever its id: the pirate class gets everything
     * back. The column of the former Assure (class_ability_lucky, now the Fantôme) repairs nothing. An NPC without
     * account (id 0) and an id without a row get none, without a warning; id 0 is never looked up.
     */
    public function testClassRepairOfPlayersWhateverTheirId(): void
    {
        self::loadGame();
        \Database::$users = array(
            1500 => array('class_ability_lucky' => 5, 'npc_class_pirate' => 0),
            1600 => array('class_ability_lucky' => 0, 'npc_class_pirate' => 1),
            0 => array('class_ability_lucky' => 5, 'npc_class_pirate' => 1),
        );
        $ship = getShipType(204, 10);
        $defence = getShipType(401, 10);

        $this->assertEqualsWithDelta(SHIP_REPAIR_PROB, $ship->getRepairProb(new \Player(1500)), 1e-12);
        $this->assertEqualsWithDelta(DEFENSE_REPAIR_PROB, $defence->getRepairProb(new \Player(1500)), 1e-12);
        $this->assertSame(1, $ship->getRepairProb(new \Player(1600)));
        $this->assertSame(1, $defence->getRepairProb(new \Player(1600)));
        $this->assertEqualsWithDelta(SHIP_REPAIR_PROB, $ship->getRepairProb(new \Player(1700)), 1e-12);
        $this->assertEqualsWithDelta(DEFENSE_REPAIR_PROB, $defence->getRepairProb(new \Player(1700)), 1e-12);

        \Database::$queries = array();
        $this->assertEqualsWithDelta(SHIP_REPAIR_PROB, $ship->getRepairProb(new \Player(0)), 1e-12);
        $this->assertEqualsWithDelta(DEFENSE_REPAIR_PROB, $defence->getRepairProb(new \Player(0)), 1e-12);
        $this->assertSame(array(), \Database::$queries);

        // through a battle: the pirate class player 1600 gets every lost ship back
        $result = $this->runLosingAttack(1600, false);
        $this->assertEquals(0, $result['unitLost']['attacker']);
        $this->assertSame(100, (int) end($result['rw'])['attackers'][11]['unit'][204]);
    }

    /**
     * A player of the battle simulator has no database identity: its id (1001, 1002... 2001...) is only a key and
     * can be a real player's id. No users row is read for it, so the real player 1001's pirate class does not apply,
     * as in S19; the flag survives the copies the battle makes of its players.
     */
    public function testSimulatedPlayerNeverReadsAUserRow(): void
    {
        self::loadGame();
        \Database::$users = array(1001 => array('class_ability_lucky' => 5, 'npc_class_pirate' => 1));

        $player = new \Player(1001);
        $player->setSimulated(true);
        $this->assertTrue($player->cloneMe()->isSimulated());
        $this->assertEqualsWithDelta(SHIP_REPAIR_PROB, getShipType(204, 10)->getRepairProb($player), 1e-12);

        \Database::$queries = array();
        $simulated = $this->runLosingAttack(1001, true);
        $this->assertSame(array(), array_values(array_filter(\Database::$queries, function ($sql) {
            return strpos($sql, '%%USERS%%') !== false;
        })));
        $this->assertGreaterThan(0, $simulated['unitLost']['attacker']);

        // the same battle as a real attack of player 1001: the pirate class applies
        $real = $this->runLosingAttack(1001, false);
        $this->assertEquals(0, $real['unitLost']['attacker']);
    }

    /**
     * The new engine keeps the seed of each battle in the result and in the report: the same fleets and the same seed
     * give the same battle again.
     */
    public function testEngineV2ReplaysABattleFromItsSeed(): void
    {
        self::loadGame();

        $first = $this->runAcsBattle();
        $this->assertIsInt($first['seed']);
        $this->assertSame($first['seed'], calculateAttackStats()['seed']);
        $this->assertSame($first['seed'], GenerateReport($first, self::reportInfo())['seed']);

        mt_srand(987);
        $replayed = $this->runAcsBattle($first['seed']);
        $this->assertSame(serialize($first), serialize($replayed));

        $other = $this->runAcsBattle($first['seed'] + 1);
        $this->assertSame($first['seed'] + 1, $other['seed']);
        $this->assertNotSame(serialize($first['rw']), serialize($other['rw']));

        // the draws after the battle (moon chance) do not follow from the seed kept in the report
        $after = array();
        foreach (array(5, 6) as $before) {
            mt_srand($before);
            $this->runAcsBattle($first['seed']);
            $after[] = mt_rand();
        }
        $this->assertNotSame($after[0], $after[1]);
    }

    /** Sends the PHP error log of this test process to a temporary file and returns its path. */
    private static function quietErrorLog(): string
    {
        $log = tempnam(sys_get_temp_dir(), 'combat');
        ini_set('error_log', $log);
        return $log;
    }

    public function testFailedBattleLeavesInputsIntactAndRecordsEveryAttempt(): void
    {
        self::loadGame();
        $log = self::quietErrorLog();
        \Database::$failReads = 3;
        $attackers = array(11 => self::fleet(self::player(1012), array(204 => 100)));
        $defenders = array(0 => self::fleet(self::player(1034), array(401 => 1000)));
        $before = array($attackers, $defenders);
        $level = ob_get_level();
        $this->assertNull(calculateAttack($attackers, $defenders, 30, 10, 123, 'destruction'));
        $this->assertSame($before, array($attackers, $defenders));
        $this->assertSame($level, ob_get_level());
        $this->assertNull(calculateAttackStats());
        $rows = \Database::$failures;
        $this->assertSame(array(1, 2, 3), array_column($rows, ':attempt'));
        // each failed attempt also leaves a line in the PHP error log, even if the request is undone later
        $this->assertSame(3, substr_count((string) file_get_contents($log), 'Combat engine failure'));
        unlink($log);
        $this->assertCount(3, array_unique(array_column($rows, ':seed')));
        $this->assertSame('destruction', $rows[0][':source']);
        $this->assertSame(123, $rows[0][':seed']);
        $this->assertSame(100, json_decode($rows[0][':input'], true)['attackers'][11]['unit'][204]);
    }

    public function testTransientFailureIsRecordedAndWinningSeedReplays(): void
    {
        self::loadGame();
        self::quietErrorLog();
        \Database::$failReads = 1;
        $result = $this->runAcsBattle(21);
        $this->assertCount(1, \Database::$failures);
        $this->assertNotSame(21, $result['seed']);
        $this->assertSame($result, $this->runAcsBattle($result['seed']));
    }

    public function testS19StopsAfterOneFailure(): void
    {
        self::loadGame(0);
        self::quietErrorLog();
        \Database::$failReads = 1;
        $this->assertNull($this->runAcsBattle());
        $this->assertCount(1, \Database::$failures);
    }

    /**
     * A unit that costs neither metal nor crystal has no hull: any damage that passes its shield destroys it, in a
     * battle too large to be played shot by shot as well.
     */
    public function testUnitWithoutHullIsDestroyedInALargeBattle(): void
    {
        self::loadGame();

        $attackers = array(11 => self::fleet(self::player(1012), array(290 => 1000)));
        $defenders = array(0 => self::fleet(self::player(1034), array(204 => 2000)));
        mt_srand(4);
        $result = calculateAttack($attackers, $defenders, 50, 0);

        $this->assertSame('ronch', calculateAttackStats()['engine']);
        $this->assertLessThan(400, $result['rw'][1]['attackers'][11]['unit'][290]);
    }

    /**
     * The report as stored (serialized) keeps the per-ship stats in the first round only, and reads back exactly as
     * the old format once ShowRaportPage has expanded it.
     */
    private function assertStoredReportReadsAsTheLegacyFormat(array $result): void
    {
        $report = GenerateReport($result, self::reportInfo());
        $stored = unserialize(serialize($report));
        $legacy = self::legacyRounds($result);

        $this->assertGreaterThanOrEqual(3, count($stored['rounds']));
        $first = true;
        foreach ($stored['rounds'] as $round) {
            foreach (array('attacker', 'defender') as $side) {
                foreach ($round[$side] as $player) {
                    foreach ($player['ships'] as $shipData) {
                        $this->assertCount($first ? 4 : 1, $shipData);
                    }
                }
            }
            $first = false;
        }

        $this->assertSame($legacy, ShowRaportPage::expandCombatReportRounds($stored['rounds']));

        $legacyReport = $report;
        $legacyReport['rounds'] = $legacy;
        $this->assertLessThan(strlen(serialize($legacyReport)), strlen(serialize($report)));
    }

    /**
     * Whole, non-negative counts. The rounds fought by V2 hold integers; the last entry is after the defence rebuild
     * (original code in both engines), which may hold a whole float.
     */
    private function assertCountsAreWhole(array $result, bool $strictInt): void
    {
        $this->assertContains($result['won'], array('a', 'r', 'w'));
        $this->assertGreaterThanOrEqual(3, count($result['rw']));
        $last = count($result['rw']) - 1;
        foreach ($result['rw'] as $i => $round) {
            foreach (array('attackers', 'defenders') as $side) {
                foreach ($round[$side] as $fleet) {
                    foreach ($fleet['unit'] as $count) {
                        if ($strictInt && $i < $last) {
                            $this->assertIsInt($count);
                        }
                        $this->assertEquals(floor($count), $count);
                        $this->assertGreaterThanOrEqual(0, $count);
                    }
                }
            }
            foreach (array('attack', 'defense', 'attackShield', 'defShield') as $figure) {
                $this->assertTrue(is_finite($round[$figure]));
                $this->assertGreaterThanOrEqual(0, $round[$figure]);
            }
        }
        foreach ($result['debris'] as $side) {
            foreach ($side as $amount) {
                $this->assertTrue(is_finite($amount));
                $this->assertGreaterThanOrEqual(0, $amount);
            }
        }
    }

    /**
     * Three attacking fleets of two players against a planet (ships and defences) and one allied fleet.
     */
    private function runAcsBattle(?int $seed = null): ?array
    {
        $attackers = array(
            11 => self::fleet(self::player(1012, array(10, 10, 10)), array(207 => 400, 215 => 200, 204 => 3000)),
            12 => self::fleet(self::player(1012, array(10, 10, 10)), array(202 => 1500)),
            13 => self::fleet(self::player(1056, array(12, 12, 12)), array(222 => 300, 204 => 2000)),
        );
        $defenders = array(
            0 => self::fleet(self::player(1034, array(9, 9, 9)), array(401 => 10000, 403 => 500, 204 => 2000)),
            21 => self::fleet(self::player(1078, array(8, 8, 8)), array(215 => 100, 207 => 100)),
        );
        if ($seed === null) {
            mt_srand(21);
        }

        return calculateAttack($attackers, $defenders, 50, 0, $seed);
    }

    /**
     * 1 Corvette against 300 Chasseurs légers, then the same battle with the Corvette's deuterium taken out of the price.
     */
    private function assertLostCorvetteCountsItsDeuterium(): void
    {
        $results = array();
        foreach (array(30000, 0) as $deuterium) {
            $GLOBALS['pricelist'][280]['cost'][903] = $deuterium;
            $attackers = array(11 => self::fleet(self::player(1012), array(280 => 1)));
            $defenders = array(0 => self::fleet(self::player(1034), array(204 => 300)));
            mt_srand(7);
            $results[$deuterium] = calculateAttack($attackers, $defenders, 50, 0);
        }
        $GLOBALS['pricelist'][280]['cost'][903] = 30000;
        $lost = $results[30000];
        $free = $results[0];

        $this->assertSame(0, (int) (end($lost['rw'])['attackers'][11]['unit'][280] ?? 0));
        $this->assertEquals(50000, $lost['unitLost']['attacker']);
        $this->assertEquals(20000, $free['unitLost']['attacker']);
        $this->assertEquals($free['unitLost']['defender'], $lost['unitLost']['defender']);
        $this->assertSame(serialize($free['debris']), serialize($lost['debris']));
        $this->assertSame(serialize($free['rw']), serialize($lost['rw']));
        $this->assertSame($free['won'], $lost['won']);
    }

    /**
     * 100 Chasseurs legers of $idPlayer (a simulator player when $simulated) against 400 battleships: the attacker
     * loses ships.
     */
    private function runLosingAttack(int $idPlayer, bool $simulated): array
    {
        $player = self::player($idPlayer);
        if ($simulated) {
            $player['simulated'] = true;
        }
        $attackers = array(11 => self::fleet($player, array(204 => 100)));
        $defenders = array(0 => self::fleet(self::player(1034), array(207 => 400)));
        mt_srand(5);

        return calculateAttack($attackers, $defenders, 50, 0);
    }

    /**
     * 1,000 Corvettes against 1,136 Intercepteurs, no techs: Intercepteurs left after round 1.
     */
    private function runCorvettesAgainstIntercepteurs(int $seed): int
    {
        $attackers = array(11 => self::fleet(self::player(1012), array(280 => 1000)));
        $defenders = array(0 => self::fleet(self::player(1034), array(222 => 1136)));
        mt_srand($seed);
        $result = calculateAttack($attackers, $defenders, 50, 0);

        return (int) $result['rw'][1]['defenders'][0]['unit'][222];
    }

    /**
     * Combat through the game's include, with the units below. The engine is selected before loading its classes.
     */
    private static function loadGame(?int $level = null): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/CombatEngine.class.php';
        \CombatEngine::defineLevel($level);
        require_once self::rootPath() . 'tests/unit/fixtures/CombatDatabaseStub.php';

        $GLOBALS['LNG'] = array('tech' => array());
        $GLOBALS['pricelist'] = array();
        $GLOBALS['CombatCaps'] = array();
        // id => metal, crystal, attack, shield, rapid fire[, deuterium]
        $units = array(
            202 => array(2000, 2000, 50, 10, array()),
            204 => array(6000, 4000, 150, 25, array(202 => 3)),
            207 => array(45000, 15000, 1000, 200, array(204 => 3)),
            215 => array(30000, 40000, 700, 400, array(207 => 7, 204 => 4)),
            222 => array(30000, 40000, 1800, 800, array(215 => 10, 204 => 5)),
            235 => array(30000, 42500, 2500, 1500, array()),
            243 => array(50000, 30000, 1000, 800, array()),
            252 => array(40000, 42500, 2750, 2000, array(243 => 5)),
            280 => array(20000, 0, 2750, 600, array(), 30000),
            290 => array(0, 0, 100, 0, array()),
            401 => array(2000, 0, 80, 20, array()),
            403 => array(6000, 2000, 250, 100, array()),
        );
        foreach ($units as $id => $unit) {
            $GLOBALS['pricelist'][$id]['cost'] = array(901 => $unit[0], 902 => $unit[1], 903 => $unit[5] ?? 0);
            $GLOBALS['CombatCaps'][$id] = array('attack' => $unit[2], 'shield' => $unit[3], 'sd' => $unit[4]);
        }

        require_once self::rootPath() . 'includes/classes/missions/functions/calculateAttack.php';
        require_once self::rootPath() . 'includes/classes/missions/functions/GenerateReport.php';
        require_once self::rootPath() . 'includes/pages/game/AbstractGamePage.class.php';
        require_once self::rootPath() . 'includes/pages/game/ShowRaportPage.class.php';
    }

    private static function player(int $id, array $techs = array(0, 0, 0)): array
    {
        return array(
            'id' => $id,
            'username' => 'player' . $id,
            'military_tech' => $techs[0],
            'shield_tech' => $techs[1],
            'defence_tech' => $techs[2],
            'factor' => array('Attack' => 0, 'Shield' => 0, 'Defensive' => 0),
        );
    }

    private static function fleet(array $player, array $units): array
    {
        return array(
            'player' => $player,
            'unit' => $units,
            'fleetDetail' => array('fleet_start_galaxy' => 1, 'fleet_start_system' => 2, 'fleet_start_planet' => 3, 'fleet_start_type' => 1),
        );
    }
}
