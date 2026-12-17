<?php

namespace Risistar\Tests\Unit;

use ShowRaportPage;

/**
 * Battle reports keep attack, hull and shield per ship only where they change (in practice the first round); the
 * report page puts them back.
 */
class BattleReportStorageTest extends UnitTestCase
{
    use LegacyBattleReportRounds;

    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/GeneralFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/functions/GenerateReport.php';
        require_once self::rootPath() . 'includes/pages/game/AbstractGamePage.class.php';
        require_once self::rootPath() . 'includes/pages/game/ShowRaportPage.class.php';
    }

    protected function setUp(): void
    {
        $GLOBALS['reslist'] = array(
            'defense' => array(401, 403),
            'missile' => array(502, 503),
        );
    }

    public function testExpandedRoundsEqualTheLegacyFormat(): void
    {
        $result = self::combatResult();
        $stored = unserialize(serialize(GenerateReport($result, self::reportInfo())));

        $this->assertSame(self::legacyRounds($result), ShowRaportPage::expandCombatReportRounds($stored['rounds']));
    }

    /**
     * Defences destroyed in a round and rebuilt after the battle come back in the last entry with their stats.
     */
    public function testRebuiltDefencesGetTheirStatsBack(): void
    {
        $result = self::combatResult();
        $report = GenerateReport($result, self::reportInfo());
        $last = count($report['rounds']) - 1;

        $this->assertArrayNotHasKey(401, $report['rounds'][$last - 1]['defender'][0]['ships']);
        $this->assertSame(array(210), $report['rounds'][$last]['defender'][0]['ships'][401]);

        $expanded = ShowRaportPage::expandCombatReportRounds($report['rounds']);
        $this->assertSame(array(210, 88.0, 220.0, 22.0), $expanded[$last]['defender'][0]['ships'][401]);
    }

    /**
     * Should the stats of a type change between rounds, the entry is written in full again and the rounds after it
     * read the new figures.
     */
    public function testStatsThatChangeAreWrittenAgain(): void
    {
        $result = self::combatResult();
        $result['rw'][2]['infoA'][11][204]['att'] = 200.0;
        $result['rw'][3]['infoA'][11][204]['att'] = 200.0;
        $report = GenerateReport($result, self::reportInfo());

        $this->assertSame(array(70, 200.0, 1100.0, 27.5), $report['rounds'][2]['attacker'][0]['ships'][204]);
        $this->assertSame(array(65), $report['rounds'][3]['attacker'][0]['ships'][204]);
        $this->assertSame(self::legacyRounds($result), ShowRaportPage::expandCombatReportRounds($report['rounds']));
    }

    /**
     * One ship type of a lone defender dies out in round 1: the report still shows every round until the end.
     */
    public function testReportGoesOnWhenOneTypeOfTheDefenderDiesOut(): void
    {
        $stats = array(
            203 => array('att' => 5.0, 'def' => 1200.0, 'shield' => 25.0),
            204 => array('att' => 50.0, 'def' => 400.0, 'shield' => 10.0),
            245 => array('att' => 2300.0, 'def' => 10500.0, 'shield' => 1050.0),
        );
        $counts = array(
            array(array(204 => 500), array(203 => 27, 245 => 31)),
            array(array(204 => 450), array(203 => 0, 245 => 30)),
            array(array(204 => 400), array(203 => 0, 245 => 12)),
            array(array(204 => 380), array(203 => 0, 245 => 0)),
        );
        $rw = array();
        foreach ($counts as $i => $round) {
            $attackers = array(11 => self::fleetEntry(5, $round[0]));
            $defenders = array(0 => self::fleetEntry(7, $round[1]));
            $rw[$i] = array(
                'attack' => 1000, 'attackShield' => 100, 'defense' => 1000, 'defShield' => 100,
                'attackAmount' => 0, 'defendAmount' => 0,
                'attackers' => $attackers, 'defenders' => $defenders,
                'infoA' => self::info($attackers, $stats), 'infoD' => self::info($defenders, $stats),
            );
        }
        $result = array('won' => 'a', 'debris' => array(), 'rw' => $rw, 'unitLost' => array('attacker' => 0, 'defender' => 0));

        $rounds = GenerateReport($result, self::reportInfo())['rounds'];

        $this->assertCount(4, $rounds);
        $this->assertSame(array(12), $rounds[2]['defender'][0]['ships'][245]);
        $this->assertSame(array(), $rounds[3]['defender'][0]['ships']);
    }

    public function testLegacyReportsAreLeftUntouched(): void
    {
        $legacy = self::legacyRounds(self::combatResult());

        $this->assertSame($legacy, ShowRaportPage::expandCombatReportRounds($legacy));
    }

    public function testAnEntryOfAnotherPlayerIsNotFilled(): void
    {
        $rounds = GenerateReport(self::combatResult(), self::reportInfo())['rounds'];
        $rounds[1]['attacker'][0]['userID'] = 99;

        $expanded = ShowRaportPage::expandCombatReportRounds($rounds);
        $this->assertSame(array(80), $expanded[1]['attacker'][0]['ships'][204]);
        $this->assertSame(array(80, 165.0, 1100.0, 27.5), $expanded[1]['attacker'][1]['ships'][204]);
    }

    /**
     * calculateAttack() output for two attacking fleets (the second destroyed in round 3) against a planet and an
     * allied fleet; the planet's defences fall in round 3 and are partly rebuilt after the battle.
     */
    private static function combatResult(): array
    {
        $attackStats = array(
            204 => array('att' => 165.0, 'def' => 1100.0, 'shield' => 27.5),
            207 => array('att' => 1100.0, 'def' => 6600.0, 'shield' => 220.0),
        );
        $defendStats = array(
            204 => array('att' => 165.0, 'def' => 1100.0, 'shield' => 27.5),
            207 => array('att' => 1100.0, 'def' => 6600.0, 'shield' => 220.0),
            401 => array('att' => 88.0, 'def' => 220.0, 'shield' => 22.0),
        );
        $counts = array(
            // attacker fleets 11 and 12, defender home fleet 0 and allied fleet 21
            array(array(204 => 100, 207 => 10), array(204 => 90), array(204 => 40, 401 => 300), array(207 => 5)),
            array(array(204 => 80, 207 => 10), array(204 => 80), array(204 => 30, 401 => 250), array(207 => 5)),
            array(array(204 => 70, 207 => 9), array(204 => 40), array(204 => 20, 401 => 100), array(207 => 4)),
            array(array(204 => 65, 207 => 9), array(204 => 0), array(204 => 12, 401 => 0), array(207 => 4)),
            array(array(204 => 65, 207 => 9), array(204 => 0), array(204 => 12, 401 => 210), array(207 => 4)),
        );
        $fire = array(
            array(19000, 3000, 9000, 2000),
            array(17000, 2500, 6000, 1500),
            array(15000, 2000, 3000, 1000),
            array(0, 0, 0, 0),
            array(0, 0, 0, 0),
        );

        $rw = array();
        foreach ($counts as $i => $round) {
            $fleets = array(
                'attackers' => array(11 => self::fleetEntry(5, $round[0]), 12 => self::fleetEntry(6, $round[1])),
                'defenders' => array(0 => self::fleetEntry(7, $round[2]), 21 => self::fleetEntry(8, $round[3])),
            );
            $rw[$i] = array(
                'attack' => $fire[$i][0],
                'attackShield' => $fire[$i][1],
                'defense' => $fire[$i][2],
                'defShield' => $fire[$i][3],
                'attackAmount' => 0,
                'defendAmount' => 0,
                'attackers' => $fleets['attackers'],
                'defenders' => $fleets['defenders'],
                'infoA' => self::info($fleets['attackers'], $attackStats),
                'infoD' => self::info($fleets['defenders'], $defendStats),
            );
        }
        return array(
            'won' => 'a',
            'debris' => array('attacker' => array(901 => 0, 902 => 0), 'defender' => array(901 => 0, 902 => 0)),
            'rw' => $rw,
            'unitLost' => array('attacker' => 1000, 'defender' => 2000),
        );
    }

    private static function fleetEntry(int $userId, array $units): array
    {
        return array(
            'player' => array('id' => $userId, 'username' => 'player' . $userId),
            'fleetDetail' => array('fleet_start_galaxy' => 1, 'fleet_start_system' => $userId % 400, 'fleet_start_planet' => 3, 'fleet_start_type' => 1),
            'techs' => array(1.1, 1.1, 1.1),
            'unit' => $units,
        );
    }

    /**
     * Stats per ship of the types still present, as updatePlayers() returns them.
     */
    private static function info(array $fleets, array $stats): array
    {
        $info = array();
        foreach ($fleets as $fleetId => $fleet) {
            foreach ($fleet['unit'] as $type => $count) {
                if ($count > 0) {
                    $info[$fleetId][$type] = $stats[$type];
                }
            }
        }
        return $info;
    }
}
