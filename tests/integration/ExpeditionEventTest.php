<?php

namespace Risistar\Tests\Integration;

use ExpeditionRules;
use FleetFunctions;
use MissionCaseExpedition;

/**
 * Runs the expedition stay event on a fleet that is not saved, then a real fight. Everything is rolled back.
 */
class ExpeditionEventTest extends IntegrationTestCase
{
    private static array $player = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (self::$db === null) {
            return;
        }

        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/classes/class.MissionFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/Mission.interface.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseExpedition.class.php';
        self::$player = self::$db->selectSingle(
            'SELECT u.id, p.galaxy, p.`system`, p.planet FROM %%USERS%% u JOIN %%PLANETS%% p ON p.id = u.id_planet WHERE u.universe = 1 ORDER BY u.id LIMIT 1;'
        );
    }

    protected function setUp(): void
    {
        $this->requireDatabase();
        // IntegrationTestCase::setUpBeforeClass() loads vars.php inside a function, so its resource entries are not global.
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
    }

    public function testFightLossesIncludeShipsLostSinceLaunch(): void
    {
        self::$db->beginTransaction();
        try {
            // The same easy win is costly only if a third of the original fleet was already lost.
            // Both are below the 50% retreat threshold (tested separately in testFightVerdicts).
            $this->assertSame([ExpeditionRules::VERDICT_CONTINUE, 'clean'], $this->smallFight([207 => 2000], [207 => 2000]));
            $this->assertSame([ExpeditionRules::VERDICT_CONTINUE, 'costly'], $this->smallFight([207 => 3000], [207 => 2000]));
        } finally {
            self::$db->rollBack();
        }
    }

    public function testTheCorsairFightsWithItsAccountAndReceivesTheReport(): void
    {
        self::$db->beginTransaction();
        try {
            $corsair = self::$db->selectSingle(
                'SELECT id FROM %%USERS%% WHERE universe = 1 AND id <> :player ORDER BY id LIMIT 1;',
                [':player' => self::$player['id']]
            );
            self::$db->update('UPDATE %%USERS%% SET is_corsair = 1, class_corsair = 1, military_tech = 30, shield_tech = 30, defence_tech = 30 WHERE id = :id;',
                [':id' => $corsair['id']]);
            self::$db->update('UPDATE %%USERS%% SET is_corsair = 0, class_corsair = 0 WHERE universe = 1 AND id NOT IN (:id, :player);',
                [':id' => $corsair['id'], ':player' => self::$player['id']]);

            $mission = $this->runStay([207 => 50], 1);
            [$picked, $hall, $defender] = \Closure::bind(function () {
                global $pricelist;
                $this->lines = [];
                $this->cfg['corsair_pct'] = 100;
                $picked = $this->corsairOpponent();
                [$units] = self::prepareCombatUnits(
                    FleetFunctions::unserialize($this->_fleet['fleet_array']), $this->db, $pricelist, 100, 'swarm');
                $this->fight(1, $units, \ExpeditionCorsair::fleet($units, $pricelist, 100), 100, $picked);
                $hall = $this->db->selectSingle('SELECT rid, category, kind FROM %%TOPKB%% ORDER BY time DESC, rid DESC LIMIT 1;');
                $defender = $this->db->selectSingle('SELECT uid, username FROM %%TOPKB_USERS%% WHERE rid = :rid AND role = 2;',
                    [':rid' => $hall['rid']]);
                return [$picked, $hall, $defender];
            }, $mission, MissionCaseExpedition::class)();
            [$report, $category, $kind] = [$hall['rid'], (int) $hall['category'], (int) $hall['kind']];

            self::assertSame((int) $corsair['id'], (int) $picked['id']);
            self::assertSame((int) $corsair['id'], (int) $defender['uid']);
            // Filed with the lairs and expeditions, never in the players' list.
            require_once 'includes/classes/BattleHall.class.php';
            self::assertSame(\BattleHall::LISTS['pve'], $category);
            self::assertSame(\BattleHall::KIND_EXPEDITION, $kind);
            // Its techs, not the player's: the report carries the Corsair's 30 levels.
            $raport = \CombatReportCodec::decode(self::$db->selectSingle('SELECT raport FROM %%RW%% WHERE rid = :rid;',
                [':rid' => $report], 'raport'));
            self::assertSame($corsair['username'] ?? $raport['players'][$corsair['id']]['name'], $raport['players'][$corsair['id']]['name']);
            self::assertGreaterThanOrEqual(300, $raport['players'][$corsair['id']]['tech'][0]);
            self::assertGreaterThan($raport['players'][self::$player['id']]['tech'][0], $raport['players'][$corsair['id']]['tech'][0]);
            // Both sides got the report message.
            foreach ([self::$player['id'], $corsair['id']] as $owner) {
                self::assertStringContainsString($report, (string) self::$db->selectSingle(
                    'SELECT message_text FROM %%MESSAGES%% WHERE message_owner = :owner AND message_type = 3 ORDER BY message_id DESC LIMIT 1;',
                    [':owner' => $owner], 'message_text'));
            }

            // The Corsair's own expeditions never meet it.
            self::$db->update('UPDATE %%USERS%% SET is_corsair = 1 WHERE id = :id;', [':id' => self::$player['id']]);
            $own = $this->runStay([207 => 50], 1);
            self::assertNull(\Closure::bind(function () {
                $this->cfg['corsair_pct'] = 100;
                return $this->corsairOpponent();
            }, $own, MissionCaseExpedition::class)());
        } finally {
            self::$db->rollBack();
        }
    }

    /** One fight against a 5 % swarm, for a fleet sent as $launched that is down to $flying. */
    private function smallFight(array $launched, array $flying): array
    {
        $mission = $this->runStay($launched, 1);
        $fleetArray = '';
        foreach ($flying as $shipId => $amount) {
            $fleetArray .= $shipId . ',' . $amount . ';';
        }
        $mission->_fleet['fleet_array'] = $fleetArray;

        return \Closure::bind(function () {
            global $pricelist;
            $this->lines = [];
            [$units, $pirates] = self::prepareCombatUnits(
                FleetFunctions::unserialize($this->_fleet['fleet_array']), $this->db, $pricelist, 5, 'swarm', static fn ($min, $max) => $max);

            $verdict = $this->fight(1, $units, $pirates, 5);
            return [$verdict, $this->lastFight['kind'] ?? null];
        }, $mission, MissionCaseExpedition::class)();
    }

    private function runStay(array $ships, int $hours): MissionCaseExpedition
    {
        $fleetArray = '';
        foreach ($ships as $shipId => $amount) {
            $fleetArray .= $shipId . ',' . $amount . ';';
        }
        $stay = (int) round($hours * 3600 / \Config::get(1)->halt_speed);
        $mission = new MissionCaseExpedition([
            'fleet_id' => 999999999,
            'fleet_owner' => self::$player['id'],
            'fleet_universe' => 1,
            'fleet_mission' => 15,
            'fleet_mess' => FLEET_HOLD,
            'fleet_array' => $fleetArray,
            'fleet_amount' => array_sum($ships),
            'fleet_start_id' => 0,
            'fleet_start_galaxy' => self::$player['galaxy'],
            'fleet_start_system' => self::$player['system'],
            'fleet_start_planet' => self::$player['planet'],
            'fleet_start_type' => 1,
            'fleet_end_id' => 0,
            'fleet_end_galaxy' => self::$player['galaxy'],
            'fleet_end_system' => self::$player['system'],
            'fleet_end_planet' => 16,
            'fleet_end_type' => 1,
            'fleet_start_time' => TIMESTAMP,
            'fleet_end_stay' => TIMESTAMP + $stay,
            'fleet_end_time' => TIMESTAMP + 3600,
            'fleet_resource_metal' => 0,
            'fleet_resource_crystal' => 0,
            'fleet_resource_deuterium' => 0,
            'fleet_resource_darkmatter' => 0,
        ]);
        $mission->EndStayEvent();

        return $mission;
    }
}
