<?php

namespace Risistar\Tests\Integration;

use Config;
use FleetFunctions;
use Lairs;
use MissionCaseAttack;
use PlayerUtil;

class LairCombatTest extends GamePageTestCase
{
    private array $config = [];
    private array $lair = [];
    private array $template = [];
    private array $players = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/classes/class.PlanetRessUpdate.php';
        require_once self::rootPath() . 'includes/classes/class.MissionFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/Mission.interface.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseAttack.class.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseSpy.class.php';
        require_once self::rootPath() . 'includes/classes/SpyReportStore.class.php';
        require_once self::rootPath() . 'includes/classes/PlanetActivity.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Fixed draws: these tests check exact garrisons and depots.
        self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET size_min = 1, size_max = 1, depot_min = 1, depot_max = 1, mix_spread = 0;');
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $GLOBALS['reslist']['ressources'] = [901, 902, 903, 911, 921];
        $GLOBALS['reslist']['resstype'] = [1 => [901, 902, 903], 2 => [911], 3 => [921]];
        $this->players = $this->players(3);
        $config = Config::get(1);
        foreach (['moduls', 'Fleet_Cdr', 'moon_factor', 'moon_chance', 'metal_basic_income', 'crystal_basic_income',
            'deuterium_basic_income', 'energy_basic_income', 'lair_start'] as $key) {
            $this->config[$key] = $config->$key;
        }
        $config->Fleet_Cdr = 30;
        $this->setCorsairs(true);

        // Fixed mode at 80,000 per raid: doctrines put their ships as entered, whatever the season day.
        $tier = Lairs::settings(1)['tier'];
        self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET scaling = 0, value = 80000 WHERE tier = :tier;', [':tier' => $tier]);
        $this->template = Lairs::template($tier);
        // One doctrine, so the garrison does not depend on the time.
        $this->doctrines(['204,40;205,10']);
        $owner = $this->players[1];
        self::$db->update('UPDATE %%USERS%% SET is_corsair = 1 WHERE id = :id;', [':id' => $owner['id']]);
        [$galaxy, $system, $position] = $this->freePosition();
        $id = PlayerUtil::createPlanet($galaxy, $system, $position, 1, $owner['id'], 'Lair');
        self::$db->update('UPDATE %%PLANETS%% SET lair_tier = :tier, der_metal = 0, der_crystal = 0 WHERE id = :id;',
            [':tier' => $this->template['tier'], ':id' => $id]);
        $this->lair = $this->planet($id);
        Lairs::reset($this->lair);
    }

    protected function tearDown(): void
    {
        $config = Config::get(1);
        foreach ($this->config as $key => $value) {
            $config->$key = $value;
        }
        parent::tearDown();
    }

    private function setCorsairs(bool $enabled): void
    {
        $modules = array_pad(explode(';', $this->config['moduls']), MODULE_AMOUNT, 1);
        $modules[MODULE_CORSAIRS] = (int) $enabled;
        Config::get(1)->moduls = implode(';', $modules);
    }

    private function doctrines(array $garrisons): void
    {
        self::$db->delete('DELETE FROM %%LAIR_DOCTRINES%% WHERE tier = :tier;', [':tier' => $this->template['tier']]);
        foreach ($garrisons as $n => $garrison) {
            self::$db->insert('INSERT INTO %%LAIR_DOCTRINES%% SET tier = :tier, slot = :slot, name = :name, min_day = 1, garrison = :garrison;',
                [':tier' => $this->template['tier'], ':slot' => $n + 1, ':name' => 'D' . ($n + 1), ':garrison' => $garrison]);
        }
    }

    // Ships the lair holds at a time: the doctrine plus the Grands Transporteurs of its depot.
    private function garrison(?int $time = null): array
    {
        return Lairs::state($this->lair, $time ?? TIMESTAMP)['garrison'];
    }

    // The usual debris of ships: Fleet_Cdr % of their metal and crystal.
    private function debris(array $ships): array
    {
        $cost = $this->cost($ships);
        $rate = Config::get(1)->Fleet_Cdr / 100;
        return [901 => $cost[901] * $rate, 902 => $cost[902] * $rate];
    }

    private function assertDebris(array $expected, array $planet): void
    {
        $this->assertEqualsWithDelta($expected[901], $planet['der_metal'], 1);
        $this->assertEqualsWithDelta($expected[902], $planet['der_crystal'], 1);
    }

    private function freePosition(): array
    {
        $config = Config::get(1);
        for ($system = $config->max_system; $system > 0; $system--) {
            if (PlayerUtil::isPositionFree(1, 1, $system, 8)) {
                return [1, $system, 8];
            }
        }
        $this->fail('No free position in galaxy 1.');
    }

    private function planet(int $id): array
    {
        return self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
    }

    private function send(array $ships, int $mission, array $owner, int $start, int $stay, int $end): array
    {
        $home = $this->planet($owner['id_planet']);
        FleetFunctions::sendFleet($ships, $mission, $owner['id'], $home['id'], $home['galaxy'], $home['system'],
            $home['planet'], 1, $this->lair['id_owner'], $this->lair['id'], $this->lair['galaxy'], $this->lair['system'],
            $this->lair['planet'], 1, [901 => 0, 902 => 0, 903 => 0], $start, $stay, $end);
        return self::$db->selectSingle('SELECT * FROM %%FLEETS%% WHERE fleet_owner = :owner ORDER BY fleet_id DESC LIMIT 1;',
            [':owner' => $owner['id']]);
    }

    // Moves the renewal hour the way the admin page does, keeping the lair name and season day 1.
    private function renewAt($hour): void
    {
        $start = Config::get(1)->lair_start;
        Lairs::saveSeason(1, Lairs::template($this->template['tier'])['name'], $start ? date('Y-m-d', $start) : '', $hour);
    }

    private function attack(?int $time = null): void
    {
        // Prototypes take no losses from these garrisons, so every number below is exact.
        $time ??= TIMESTAMP;
        $fleet = $this->send([214 => 1000], 1, $this->players[0], $time, $time, $time + 3600);
        (new MissionCaseAttack($fleet))->TargetEvent();
    }

    private function cost(array $ships): array
    {
        $cost = [901 => 0, 902 => 0];
        foreach ($ships as $element => $count) {
            foreach ($cost as $resource => $amount) {
                $cost[$resource] += $count * $GLOBALS['pricelist'][$element]['cost'][$resource];
            }
        }
        return $cost;
    }

    public function testLairIsResetAfterCombatWithTheUsualDebrisAndNoMoon(): void
    {
        global $resource;
        self::$db->update('UPDATE %%PLANETS%% SET der_metal = 1000, der_crystal = 500 WHERE id = :id;', [':id' => $this->lair['id']]);
        $this->attack();

        $after = $this->planet($this->lair['id']);
        foreach ($this->garrison() as $element => $count) {
            $this->assertEquals($count, $after[$resource[$element]]);
        }
        $depot = Lairs::depot($this->template, (int) $this->lair['planet']);
        $this->assertEquals([$depot[901], $depot[902], $depot[903]], [$after['metal'], $after['crystal'], $after['deuterium']]);
        // The whole garrison, cargo ships included, leaves the debris of any fleet.
        $debris = $this->debris($this->garrison());
        $this->assertDebris([901 => 1000 + $debris[901], 902 => 500 + $debris[902]], $after);
        // Check the actual chance instead of depending on a random moon roll.
        $this->assertGreaterThan(0, round(array_sum($debris) / 100000 * Config::get(1)->moon_factor));
        $this->assertSame(0, $this->latestReport()['moon']['moonChance']);
        $this->assertEquals(0, $after['id_luna']);
        $this->assertEquals(1000, FleetFunctions::unserialize($this->latestAttack()['fleet_array'])[214]);
        $this->assertSame([1, 1], [$this->reports($this->players[0]), $this->reports($this->players[1])]);
    }

    public function testTheGalaxyMarkFollowsTheActivityMode(): void
    {
        $LNG = ['gl_activity' => '(*)', 'gl_activity_inactive' => '(%d min)'];
        $config = Config::get(1);
        $before = [$config->activity_mode, $config->activity_galaxy_minutes];
        $config->activity_galaxy_minutes = 20;
        $expected = [
            \PlanetActivity::GALAXY => ['(*)', '(15 min)', '(59 min)', ''],
            \PlanetActivity::HYBRID => ['(*)', '(*)', '', ''],
            \PlanetActivity::REPORTS => ['', '', '', ''],
        ];
        try {
            foreach ($expected as $mode => $marks) {
                $config->activity_mode = $mode;
                $this->assertSame($marks, array_map(fn($m) => \PlanetActivity::galaxyMark($m, $LNG), [14, 15, 59, 60]));
            }
        } finally {
            [$config->activity_mode, $config->activity_galaxy_minutes] = $before;
        }
    }

    public function testASpyReportTellsTheActivityBeforeItsOwnProbe(): void
    {
        $spy = function (int $time): ?int {
            $fleet = $this->send([210 => 1], 6, $this->players[0], $time, $time, $time + 3600);
            (new \MissionCaseSpy($fleet))->TargetEvent();
            $payload = self::$db->selectSingle('SELECT payload FROM %%SPY_REPORTS%% WHERE owner_id = :owner ORDER BY report_id DESC LIMIT 1;',
                [':owner' => $this->players[0]['id']], 'payload');
            return \SpyReportStore::activity(\SpyReportStore::decodePayload($payload));
        };
        $quiet = fn() => self::$db->update('UPDATE %%PLANETS%% SET last_update = :time WHERE id = :id;',
            [':time' => TIMESTAMP - 43 * 60, ':id' => $this->lair['id']]);
        $config = Config::get(1);
        $before = (int) $config->activity_mode;
        try {
            $config->activity_mode = 0;
            $quiet();
            $this->assertNull($spy(TIMESTAMP - 600));

            $config->activity_mode = 1;
            $quiet();
            $this->assertSame(33, $spy(TIMESTAMP - 600));
            // The first probe leaves its own mark: the next report cannot tell it from the player.
            $this->assertSame(10, $spy(TIMESTAMP));
            $this->assertSame(0, $spy(TIMESTAMP));
        } finally {
            $config->activity_mode = $before;
        }
    }

    public function testTheGarrisonFightsWithTheBonusOfTheSeasonDay(): void
    {
        global $resource;
        require_once self::rootPath() . 'includes/classes/CombatReportCodec.class.php';
        require_once self::rootPath() . 'includes/classes/SpyReportStore.class.php';
        $owner = $this->players[1]['id'];
        // Fixed mode: the lair account fights with its own techs and bonuses only.
        $this->attack(TIMESTAMP - 60);
        $plain = $this->latestReport()['players'][$owner]['tech'];

        // Calendar lair days; season day 6 sits halfway between the bonuses of 10 % and 30 %.
        self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET scaling = 1, renewal_hour = 0, curve = :curve WHERE tier = :tier;',
            [':curve' => '1:80000:3.0:10;11:160000:5.0:30', ':tier' => $this->template['tier']]);
        Config::get(1)->lair_start = strtotime('-5 days', strtotime('today', TIMESTAMP));
        $this->attack();
        $raised = $this->latestReport()['players'][$owner]['tech'];
        foreach ([0, 1, 2] as $n) {
            $this->assertEqualsWithDelta($plain[$n] + 20, $raised[$n], 1e-6);
        }

        // A spy who sees the research sees the same bonus.
        self::$db->update('UPDATE %%USERS%% SET `' . $resource[106] . '` = 20 WHERE id = :id;', [':id' => $this->players[0]['id']]);
        self::$db->update('UPDATE %%USERS%% SET `' . $resource[106] . '` = 0 WHERE id = :id;', [':id' => $owner]);
        $fleet = $this->send([210 => 25], 6, $this->players[0], TIMESTAMP, TIMESTAMP, TIMESTAMP + 3600);
        (new \MissionCaseSpy($fleet))->TargetEvent();
        $payload = self::$db->selectSingle('SELECT payload FROM %%SPY_REPORTS%% WHERE owner_id = :owner ORDER BY report_id DESC LIMIT 1;',
            [':owner' => $this->players[0]['id']], 'payload');
        $seen = \SpyReportStore::combatBonus(\SpyReportStore::decodePayload($payload));
        $account = getFactors(self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $owner]), 'basic', TIMESTAMP);
        $this->assertEqualsWithDelta(100 * $account['Attack'] + 20, $seen[109], 0.01);
        $this->assertEqualsWithDelta(100 * $account['Defensive'] + 20, $seen[110], 0.01);
        $this->assertEqualsWithDelta(100 * $account['Shield'] + 20, $seen[111], 0.01);
    }

    private function latestReport(): array
    {
        $raport = self::$db->selectSingle('SELECT raport FROM %%RW%% WHERE attacker = :owner ORDER BY time DESC LIMIT 1;',
            [':owner' => (string) $this->players[0]['id']], 'raport');
        return \CombatReportCodec::decode($raport);
    }

    public function testDriftedLairIsResetBeforeItsNextFight(): void
    {
        global $resource;
        // A garrison this large would destroy the attackers, and the defences would add to the debris.
        self::$db->update('UPDATE %%PLANETS%% SET `' . $resource[204] . '` = 1000000, `' . $resource[401] . '` = 50,
            `' . $resource[503] . '` = 7, metal = 1, crystal = 2, deuterium = 3 WHERE id = :id;', [':id' => $this->lair['id']]);
        $this->attack();

        $after = $this->planet($this->lair['id']);
        $this->assertEquals($this->garrison()[204], $after[$resource[204]]);
        $this->assertEquals([0, 0], [$after[$resource[401]], $after[$resource[503]]]);
        $this->assertDebris($this->debris($this->garrison()), $after);
        $this->assertEquals(1000, FleetFunctions::unserialize($this->latestAttack()['fleet_array'])[214]);
    }

    public function testStationedFleetsKeepTheirLossesAndTheirDebris(): void
    {
        global $resource;
        $guard = $this->send([204 => 30], 5, $this->players[2], TIMESTAMP - 60, TIMESTAMP + 3600, TIMESTAMP + 7200);
        $this->attack();

        $this->assertFalse(self::$db->selectSingle('SELECT fleet_id FROM %%FLEETS%% WHERE fleet_id = :id;', [':id' => $guard['fleet_id']]));
        // The fleet map shows it there until the fight, not until the end of its stay.
        $this->assertEquals($this->latestAttack()['fleet_start_time'], self::$db->selectSingle('SELECT fleet_end_stay FROM %%LOG_FLEETS%%
            WHERE fleet_id = :id;', [':id' => $guard['fleet_id']], 'fleet_end_stay'));
        $after = $this->planet($this->lair['id']);
        foreach ($this->garrison() as $element => $count) {
            $this->assertEquals($count, $after[$resource[$element]]);
        }
        $garrison = $this->debris($this->garrison());
        $guard = $this->debris([204 => 30]);
        $this->assertDebris([901 => $garrison[901] + $guard[901], 902 => $garrison[902] + $guard[902]], $after);
    }

    public function testAnAttackerDoesNotFightTheirOwnStationedFleet(): void
    {
        $own = $this->send([204 => 30], 5, $this->players[0], TIMESTAMP - 60, TIMESTAMP + 3600, TIMESTAMP + 7200);
        $this->attack();

        $this->assertEquals('204,30', trim(self::$db->selectSingle('SELECT fleet_array FROM %%FLEETS%% WHERE fleet_id = :id;',
            [':id' => $own['fleet_id']], 'fleet_array'), ';'));
        $report = self::$db->selectSingle('SELECT attacker, defender FROM %%RW%% ORDER BY time DESC LIMIT 1;');
        $this->assertEquals([$this->players[0]['id'], $this->lair['id_owner']], [$report['attacker'], $report['defender']]);
    }

    public function testTheResetKeepsTheDoctrineOfTheDay(): void
    {
        $this->doctrines(['204,40', '205,10', '206,5', '207,2']);
        // Two lair days in which this lair holds different doctrines.
        $now = Lairs::doctrine($this->lair, TIMESTAMP);
        for ($days = 1; Lairs::doctrine($this->lair, TIMESTAMP + $days * 86400)['slot'] == $now['slot']; $days++) {
            $this->assertLessThan(60, $days);
        }
        $other = Lairs::doctrine($this->lair, TIMESTAMP + $days * 86400);
        $this->assertNotEquals($now['garrison'], $other['garrison']);

        Lairs::reset($this->lair, TIMESTAMP + $days * 86400);
        $this->assertEquals($this->garrison(TIMESTAMP + $days * 86400), $this->ships());
        Lairs::reset($this->lair);
        $this->assertEquals($this->garrison(), $this->ships());

        // Whoever spied it in this lair day sees the same garrison after any number of fights in it.
        $this->attack();
        $this->assertEquals($this->garrison(), $this->ships());
        $this->attack();
        $this->assertEquals($this->garrison(), $this->ships());
        $this->assertEquals($now, Lairs::doctrine($this->lair, TIMESTAMP));
    }

    public function testFleetsAtTenFiftyFivePmAndElevenOFivePmFightTheOldAndTheNewDoctrines(): void
    {
        $this->doctrines(['204,40', '205,10', '206,5', '207,2']);
        $this->renewAt('23');
        $this->assertSame(23, Lairs::renewalHour(Lairs::template($this->template['tier'])));
        // A past day on which this lair changes doctrine at the 23:00 renewal.
        for ($days = 1; ; $days++) {
            $this->assertLessThan(60, $days);
            $day = strtotime('-' . $days . ' days', strtotime('today', TIMESTAMP));
            [$before, $after] = [strtotime('22:55', $day), strtotime('23:05', $day)];
            if (Lairs::doctrine($this->lair, $before)['slot'] != Lairs::doctrine($this->lair, $after)['slot']) {
                break;
            }
        }
        // One doctrine from 23:00 the evening before to 22:59, the next one from 23:00 to 22:59 the day after.
        $this->assertSame(Lairs::doctrine($this->lair, strtotime('-1 day 23:00', $day)), Lairs::doctrine($this->lair, $before));
        $this->assertSame(Lairs::doctrine($this->lair, strtotime('06:00', $day)), Lairs::doctrine($this->lair, $before));
        $this->assertSame(Lairs::doctrine($this->lair, strtotime('+1 day 22:59', $day)), Lairs::doctrine($this->lair, $after));

        $this->attack($before);
        $this->assertEquals($this->garrison($before), $this->ships());
        $this->assertSame([1, 1], [$this->reports($this->players[0]), $this->reports($this->players[1])]);
        $this->attack($after);
        $this->assertEquals($this->garrison($after), $this->ships());
        $this->assertNotEquals($this->garrison($before), $this->garrison($after));
    }

    public function testAutoScalingFollowsTheSeasonDayOfTheFleet(): void
    {
        // Calendar lair days, so the day count below holds at any hour the test runs.
        self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET scaling = 1, value = 1, renewal_hour = 0, curve = :curve WHERE tier = :tier;',
            [':curve' => '1:80000:3.0;11:160000:5.0', ':tier' => $this->template['tier']]);
        // Today is season day 6, halfway between the two milestones.
        Config::get(1)->lair_start = strtotime('-5 days', strtotime('today', TIMESTAMP));
        Lairs::reset($this->lair);
        $value = round(80000 * sqrt(2));
        // The doctrine is scaled to value x 4.0, the force halfway between the milestones.
        $worth = Lairs::shipCost([204 => 40, 205 => 10]);
        $factor = $value * 4.0 / $worth;
        $cargo = Lairs::cargo(Lairs::depot(['value' => $value] + $this->template, (int) $this->lair['planet']));
        $this->assertEquals([204 => round(40 * $factor), 205 => round(10 * $factor)] + $cargo, $this->ships());
        $planet = $this->planet($this->lair['id']);
        $this->assertEquals(round(Lairs::DEPOT_FACTOR * $value), $planet['metal'] + 2 * $planet['crystal'] + 4 * $planet['deuterium']);

        // A fleet that hit the lair on day 1 fought the day-1 lair, and left the debris of that garrison.
        $dayOne = strtotime('-5 days', TIMESTAMP);
        $this->attack($dayOne);
        $ships = Lairs::scaledGarrison(['garrison' => '204,40;205,10'], ['value' => 80000, 'force' => 3.0]);
        $factor = 80000 * 3.0 / $worth;
        $this->assertEquals([204 => round(40 * $factor), 205 => round(10 * $factor)], $ships);
        $ships += Lairs::cargo(Lairs::depot(['value' => 80000] + $this->template, (int) $this->lair['planet']));
        $this->assertEquals($ships, $this->ships());
        $after = $this->planet($this->lair['id']);
        $this->assertEquals(round(Lairs::DEPOT_FACTOR * 80000), $after['metal'] + 2 * $after['crystal'] + 4 * $after['deuterium']);
        $this->assertDebris($this->debris($ships), $after);

        // Past the last milestone the lair stays on its plateau.
        Lairs::reset($this->lair, strtotime('+30 days', TIMESTAMP));
        $factor = 160000 * 5.0 / $worth;
        $cargo = Lairs::cargo(Lairs::depot(['value' => 160000] + $this->template, (int) $this->lair['planet']));
        $this->assertEquals([204 => round(40 * $factor), 205 => round(10 * $factor)] + $cargo, $this->ships());

        // A doctrine force factor multiplies the combat ships only.
        self::$db->update('UPDATE %%LAIR_DOCTRINES%% SET force_factor = 2 WHERE tier = :tier;', [':tier' => $this->template['tier']]);
        Lairs::reset($this->lair, strtotime('+30 days', TIMESTAMP));
        $this->assertEquals([204 => round(80 * $factor), 205 => round(20 * $factor)] + $cargo, $this->ships());
    }

    public function testASpySeesTheCurrentDoctrine(): void
    {
        global $resource;
        $this->doctrines(['204,40', '205,10', '206,5']);
        // The planet still holds an older garrison and a looted depot.
        $stale = 'UPDATE %%PLANETS%% SET `' . $resource[204] . '` = 0, `' . $resource[205] . '` = 0, `' . $resource[206] . '` = 0,
            `' . $resource[203] . '` = 0, `' . $resource[207] . '` = 9, metal = 1 WHERE id = :id;';
        self::$db->update($stale, [':id' => $this->lair['id']]);
        $fleet = $this->send([210 => 1], 6, $this->players[0], TIMESTAMP, TIMESTAMP, TIMESTAMP + 3600);
        (new \MissionCaseSpy($fleet))->TargetEvent();

        $this->assertEquals($this->garrison(), $this->ships());
        $depot = Lairs::depot($this->template, (int) $this->lair['planet']);
        $this->assertEquals($depot[901], $this->planet($this->lair['id'])['metal']);

        // Lairs stay frozen while the module is off.
        $this->setCorsairs(false);
        self::$db->update($stale, [':id' => $this->lair['id']]);
        $fleet = $this->send([210 => 1], 6, $this->players[0], TIMESTAMP, TIMESTAMP, TIMESTAMP + 3600);
        (new \MissionCaseSpy($fleet))->TargetEvent();
        $this->assertEquals([207 => 9], $this->ships());
    }

    public function testLateDoctrinesStayOutOfTheRotationUntilTheirDay(): void
    {
        $this->doctrines(['204,40', '205,10']);
        self::$db->update('UPDATE %%LAIR_DOCTRINES%% SET min_day = 7 WHERE tier = :tier AND slot = 2;', [':tier' => $this->template['tier']]);
        $dayOne = strtotime('today', TIMESTAMP);
        Config::get(1)->lair_start = $dayOne;
        // Days 1 to 6 hold the first doctrine only; from day 7 both come up.
        $seen = [];
        for ($slot = 0; $slot < 12; $slot++) {
            $seen[] = Lairs::doctrine($this->lair, strtotime('+' . intdiv($slot, 2) . ' days ' . ($slot % 2 ? '18:00' : '06:00'), $dayOne))['name'];
        }
        $this->assertSame(['D1'], array_values(array_unique($seen)));
        $seen = [];
        for ($slot = 0; $slot < 60; $slot++) {
            $seen[] = Lairs::doctrine($this->lair, strtotime('+' . (6 + intdiv($slot, 2)) . ' days ' . ($slot % 2 ? '18:00' : '06:00'), $dayOne))['name'];
        }
        $this->assertEqualsCanonicalizing(['D1', 'D2'], array_values(array_unique($seen)));
    }

    private function ships(): array
    {
        global $resource, $reslist;
        $planet = $this->planet($this->lair['id']);
        $ships = [];
        foreach ($reslist['fleet'] as $element) {
            if ($planet[$resource[$element]] > 0) {
                $ships[$element] = (float) $planet[$resource[$element]];
            }
        }
        return $ships;
    }

    public function testLairsAreFrozenWhileTheModuleIsOff(): void
    {
        $this->setCorsairs(false);
        $before = $this->planet($this->lair['id']);
        $this->attack();

        $this->assertEquals($before, $this->planet($this->lair['id']));
        $fleet = $this->latestAttack();
        $this->assertEquals(FLEET_RETURN, $fleet['fleet_mess']);
        $this->assertSame('214,1000', $fleet['fleet_array']);
        $this->assertSame([0, 0], [$this->reports($this->players[0]), $this->reports($this->players[1])]);
    }

    public function testOrdinaryPlanetsKeepTheirLosses(): void
    {
        global $resource;
        // Enough debris to guarantee a moon with a factor that fits FLOAT(2,1).
        Config::get(1)->moon_factor = 9;
        Config::get(1)->moon_chance = 100;
        self::$db->update('UPDATE %%PLANETS%% SET lair_tier = 0, `' . $resource[204] . '` = 1000 WHERE id = :id;', [':id' => $this->lair['id']]);
        $this->attack();

        $after = $this->planet($this->lair['id']);
        foreach ($this->garrison() as $element => $count) {
            $this->assertEquals(0, $after[$resource[$element]]);
        }
        $this->assertNotEquals(0, $after['id_luna']);
    }

    public function testLairPlanetsProduceNothingWhetherTheModuleIsOnOrOff(): void
    {
        $config = Config::get(1);
        foreach (['metal', 'crystal', 'deuterium', 'energy'] as $resource) {
            $config->{$resource . '_basic_income'} = 1000;
        }
        $owner = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $this->lair['id_owner']]);
        $owner['factor'] = getFactors($owner, 'basic', TIMESTAMP);
        $hourAgo = 'UPDATE %%PLANETS%% SET last_update = :time WHERE id = :id;';
        self::$db->update($hourAgo, [':time' => TIMESTAMP - 3600, ':id' => $this->lair['id']]);
        $planet = $this->planet($this->lair['id']);
        (new \ResourceUpdate())->CalcResource($owner, $planet, true, TIMESTAMP);

        $after = $this->planet($this->lair['id']);
        foreach (['metal', 'crystal', 'deuterium'] as $resource) {
            $this->assertEquals($planet[$resource], $after[$resource]);
            $this->assertEquals(0, $after[$resource . '_perhour']);
        }
        $this->assertEquals([0, 0, TIMESTAMP], [$after['energy'], $after['energy_used'], $after['last_update']]);

        $this->setCorsairs(false);
        self::$db->update($hourAgo, [':time' => TIMESTAMP - 3600, ':id' => $this->lair['id']]);
        (new \ResourceUpdate())->CalcResource($owner, $this->planet($this->lair['id']), true, TIMESTAMP);
        $after = $this->planet($this->lair['id']);
        foreach (['metal', 'crystal', 'deuterium'] as $resource) {
            $this->assertEquals($planet[$resource], $after[$resource]);
        }
    }

    private function reports(array $user): int
    {
        return (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%MESSAGES%% WHERE message_owner = :id AND message_type = 3;',
            [':id' => $user['id']], 'n');
    }

    private function latestAttack(): array
    {
        return self::$db->selectSingle('SELECT * FROM %%FLEETS%% WHERE fleet_owner = :owner ORDER BY fleet_id DESC LIMIT 1;',
            [':owner' => $this->players[0]['id']]);
    }
}
