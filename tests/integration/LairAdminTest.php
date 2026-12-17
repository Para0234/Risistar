<?php

namespace Risistar\Tests\Integration;

use Config;
use DomainException;
use FleetFunctions;
use Lairs;

class LairAdminTest extends GamePageTestCase
{
    private ?string $modules = null;
    private int $tier = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->modules = Config::get(1)->moduls;
        $this->setCorsairs(true);
        $this->tier = (int) Lairs::settings(1)['tier'];
        $GLOBALS['LNG']->includeData(['ADMIN']);
    }

    protected function tearDown(): void
    {
        Config::get(1)->moduls = $this->modules;
        parent::tearDown();
    }

    private function setCorsairs(bool $enabled): void
    {
        $modules = array_pad(explode(';', $this->modules), MODULE_AMOUNT, 1);
        $modules[MODULE_CORSAIRS] = (int) $enabled;
        Config::get(1)->moduls = implode(';', $modules);
    }

    private function lairs(): array
    {
        return array_values(Lairs::lairs(1));
    }

    private function template(): array
    {
        return Lairs::settings(1);
    }

    private function planet(int $id): array
    {
        return self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
    }

    private function refused(string $key, callable $call): void
    {
        try {
            $call();
            $this->fail("Accepted, expected $key.");
        } catch (DomainException $e) {
            $this->assertSame($key, $e->getMessage());
        }
    }

    private function freeSystem(): int
    {
        $config = Config::get(1);
        for ($system = $config->max_system; $system > 0; $system--) {
            if (!self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%PLANETS%% WHERE galaxy = 1 AND `system` = :system;',
                [':system' => $system], 'n')) {
                return $system;
            }
        }
        $this->fail('No free system in galaxy 1.');
    }

    public function testSavingTheTargetStocksLairsOnTheSingleAccount(): void
    {
        global $resource, $reslist;
        $users = 'SELECT COUNT(*) AS n FROM %%USERS%%;';
        $before = self::$db->selectSingle($users, [], 'n');
        $owner = $this->template()['owner_id'];
        $this->assertSame(['created' => 9, 'removed' => 0, 'kept' => 0, 'missing' => 0], Lairs::sync(1, 9));
        $this->assertEquals($before, self::$db->selectSingle($users, [], 'n'));

        $template = $this->template();
        $this->assertEquals([9, $owner], [$template['target'], $template['owner_id']]);
        $account = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $owner]);
        $this->assertSame($template['name'], $account['username']);

        $lairs = $this->lairs();
        $this->assertCount(9, $lairs);
        $this->assertContains($account['id_planet'], array_column($lairs, 'id'));
        $leanings = array_count_values(array_map(fn ($lair) => Lairs::leaning((int) $lair['planet']), $lairs));
        $this->assertSame([3, 3, 3], array_values($leanings));
        $systems = [];
        foreach ($lairs as $lair) {
            $planet = $this->planet((int) $lair['id']);
            $this->assertEquals([$owner, $this->tier, $template['name']], [$planet['id_owner'], $planet['lair_tier'], $planet['name']]);
            $state = Lairs::state($planet, TIMESTAMP);
            $this->assertNotEmpty($state['garrison']);
            foreach ($reslist['fleet'] as $element) {
                $this->assertEquals($state['garrison'][$element] ?? 0, $planet[$resource[$element]]);
            }
            foreach (array_merge($reslist['defense'], $reslist['missile']) as $element) {
                $this->assertEquals(0, $planet[$resource[$element]]);
            }
            $depot = Lairs::depot(['value' => $state['strength']['value']] + $template, (int) $planet['planet']);
            $this->assertEquals([$depot[901], $depot[902], $depot[903]], [$planet['metal'], $planet['crystal'], $planet['deuterium']]);
            $systems[] = $planet['galaxy'] . ':' . $planet['system'];
        }
        $this->assertSame($systems, array_unique($systems));
        $this->assertSame(['created' => 0, 'removed' => 0, 'kept' => 0, 'missing' => 0], Lairs::sync(1, 9));
    }

    public function testLairsAvoidOnchbotSystems(): void
    {
        $config = Config::get(1);
        $onchbot = $this->players(2)[1];
        self::$db->update('UPDATE %%USERS%% SET class_corsair = 1 WHERE id = :id;', [':id' => $onchbot['id']]);
        $held = self::$db->select('SELECT DISTINCT galaxy, `system` FROM %%PLANETS%% WHERE id_owner = :id;', [':id' => $onchbot['id']]);
        $this->assertNotEmpty($held);
        Lairs::sync(1, min(30, $config->max_galaxy * $config->max_system / 4));
        $lairs = array_map(fn ($lair) => $lair['galaxy'] . ':' . $lair['system'], $this->lairs());
        foreach ($held as $system) {
            $this->assertNotContains($system['galaxy'] . ':' . $system['system'], $lairs);
        }
    }

    public function testLoweringTheTargetKeepsLairsWithForeignFleets(): void
    {
        Lairs::sync(1, 4);
        $busy = $this->lairs()[0];
        $attacker = $this->players(1)[0];
        $home = $this->planet((int) $attacker['id_planet']);
        FleetFunctions::sendFleet([202 => 1], 1, $attacker['id'], $home['id'], $home['galaxy'], $home['system'], $home['planet'], 1,
            $busy['id_owner'], $busy['id'], $busy['galaxy'], $busy['system'], $busy['planet'], 1,
            [901 => 0, 902 => 0, 903 => 0], TIMESTAMP + 600, TIMESTAMP + 600, TIMESTAMP + 1200);

        $this->assertSame(['created' => 0, 'removed' => 3, 'kept' => 1, 'missing' => 0], Lairs::sync(1, 0));
        $this->assertSame([$busy['id']], array_column($this->lairs(), 'id'));
        $owner = $this->template()['owner_id'];
        $this->assertEquals($busy['id_owner'], $owner);
        $this->assertEquals($busy['id'], self::$db->selectSingle('SELECT id_planet FROM %%USERS%% WHERE id = :id;', [':id' => $owner], 'id_planet'));

        $this->refused('lairs_busy', fn () => Lairs::drop(1, (int) $busy['id']));
        self::$db->delete('DELETE FROM %%FLEETS%% WHERE fleet_end_id = :id;', [':id' => $busy['id']]);
        Lairs::drop(1, (int) $busy['id']);
        $this->assertSame([], $this->lairs());
        $this->assertEquals($owner, $this->template()['owner_id']);
        $account = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $owner]);
        $this->assertEquals([0, 0, 0, 0], [$account['id_planet'], $account['galaxy'], $account['system'], $account['planet']]);

        Lairs::sync(1, 1);
        $lair = $this->lairs()[0];
        $this->assertEquals($owner, $lair['id_owner']);
        $this->assertEquals($lair['id'], self::$db->selectSingle('SELECT id_planet FROM %%USERS%% WHERE id = :id;', [':id' => $owner], 'id_planet'));
    }

    public function testDebrisKeepsALairBusy(): void
    {
        Lairs::sync(1, 2);
        $kept = $this->lairs()[1];
        self::$db->update('UPDATE %%PLANETS%% SET der_crystal = 1 WHERE id = :id;', [':id' => $kept['id']]);

        $this->assertSame(['created' => 0, 'removed' => 1, 'kept' => 1, 'missing' => 0], Lairs::sync(1, 0));
        $this->assertSame([$kept['id']], array_column($this->lairs(), 'id'));
        $this->refused('lairs_busy', fn () => Lairs::drop(1, (int) $kept['id']));
    }

    public function testTheTargetStopsAtTheNumberOfSystems(): void
    {
        $config = Config::get(1);
        $saved = [$config->max_galaxy, $config->max_system];
        [$config->max_galaxy, $config->max_system] = [1, 4];
        try {
            $result = Lairs::sync(1, 60000);
            $this->assertEquals(4, $this->template()['target']);
            $this->assertSame(4, $result['created'] + $result['missing']);
        } finally {
            [$config->max_galaxy, $config->max_system] = $saved;
        }
    }

    public function testStaffAddAndRemoveSingleLairs(): void
    {
        $free = $this->freeSystem();
        $target = (int) $this->template()['target'];
        $id = Lairs::add(1, 1, $free, 13);
        $planet = $this->planet($id);
        $this->assertEquals([$this->tier, $this->template()['name']], [$planet['lair_tier'], $planet['name']]);
        $this->assertEquals($target + 1, $this->template()['target']);
        $state = Lairs::state($planet, TIMESTAMP);
        $depot = Lairs::depot(['value' => $state['strength']['value']] + $this->template(), 13);
        $this->assertGreaterThan($depot[901] + 2 * $depot[902], 4 * $depot[903]);
        $this->assertEquals($depot[903], $planet['deuterium']);
        // A Dépôt de Faction at level 1, kept by resets, lets friends of the lair account hold there.
        Lairs::reset($planet, TIMESTAMP + 86400);
        $this->assertEquals([1, 1], [$planet['ally_deposit'], $this->planet($id)['ally_deposit']]);

        foreach ([[1, $free, 2, 'lairs_position_taken'], [1, $free, 13, 'lairs_position_taken'], [1, 1, 16, 'lairs_bad_position']]
            as [$galaxy, $system, $position, $error]) {
            $this->refused($error, fn () => Lairs::add(1, $galaxy, $system, $position));
        }

        Lairs::drop(1, (int) $id);
        $this->assertFalse(self::$db->selectSingle('SELECT id FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]));
        $this->assertEquals($target, $this->template()['target']);
        $this->refused('lairs_unknown_lair', fn () => Lairs::drop(1, (int) $id));
    }

    // The season form of the admin page: name, day 1 and renewal hour, posted together.
    private function postSeason(string $name, string $start, string $hour = ''): array
    {
        $GLOBALS['USER']['authlevel'] = AUTH_ADM;
        require_once self::rootPath() . 'includes/pages/adm/ShowLairsPage.php';
        $_REQUEST = $_POST = ['action' => 'season', 'name' => $name, 'start' => $start, 'renewal_hour' => $hour];
        return lairsHandlePost(1);
    }

    private function seasonSaved(string $name, string $start, string $hour = ''): void
    {
        $this->assertSame([$GLOBALS['LNG']['lairs_season_saved'], false], $this->postSeason($name, $start, $hour));
    }

    private function seasonRefused(string $key, string $name, string $start, string $hour = ''): void
    {
        $this->assertSame([$GLOBALS['LNG'][$key], true], $this->postSeason($name, $start, $hour), $key);
    }

    public function testRenamingTheLairRenamesItsAccountAndPlanets(): void
    {
        $config = Config::get(1);
        $saved = $config->lair_start;
        try {
            Lairs::sync(1, 3);
            $owner = $this->template()['owner_id'];
            $this->seasonSaved('  Flotte Noire ', '');
            $this->assertSame('Flotte Noire', $this->template()['name']);
            $this->assertSame('Flotte Noire', self::$db->selectSingle('SELECT username FROM %%USERS%% WHERE id = :id;', [':id' => $owner], 'username'));
            foreach ($this->lairs() as $lair) {
                $this->assertSame('Flotte Noire', $this->planet((int) $lair['id'])['name']);
            }
            // New lairs take the new name, and the account keeps its id.
            $id = Lairs::add(1, 1, $this->freeSystem(), 4);
            $this->assertSame('Flotte Noire', $this->planet($id)['name']);
            $this->assertEquals($owner, $this->template()['owner_id']);
            // Changing only the case is fine: the account does not clash with itself.
            $this->seasonSaved('FLOTTE NOIRE', '');
            $this->assertSame('FLOTTE NOIRE', $this->template()['name']);

            $player = $this->players(1)[0];
            $before = $this->template();
            foreach ([[$player['username'], 'lairs_name_taken'], [strtoupper($player['username']), 'lairs_name_taken'], ['', 'lairs_bad_name'],
                ['   ', 'lairs_bad_name'], [str_repeat('x', Lairs::NAME_LENGTH + 1), 'lairs_bad_name'], ['<b>Pirates</b>', 'lairs_bad_name'],
                ["Pirate's", 'lairs_bad_name']] as [$name, $error]) {
                $this->seasonRefused($error, $name, '');
            }
            $this->assertSame($before, $this->template());
            $this->assertSame('FLOTTE NOIRE', self::$db->selectSingle('SELECT username FROM %%USERS%% WHERE id = :id;', [':id' => $owner], 'username'));
            $this->seasonSaved(str_repeat('é', Lairs::NAME_LENGTH), '');
            $this->assertSame(str_repeat('é', Lairs::NAME_LENGTH), $this->template()['name']);
        } finally {
            $config->lair_start = $saved;
        }
    }

    public function testSavingTheSeasonIsAllOrNothing(): void
    {
        $config = Config::get(1);
        $saved = $config->lair_start;
        try {
            Lairs::saveSeason(1, 'Corsaires', '2027-01-10');
            $this->assertSame('Corsaires', $this->template()['name']);
            $this->assertEquals(mktime(0, 0, 0, 1, 10, 2027), $config->lair_start);

            $this->refused('lairs_bad_date', fn () => Lairs::saveSeason(1, 'Autre nom', '2027-02-30'));
            $this->refused('lairs_name_taken', fn () => Lairs::saveSeason(1, $this->players(1)[0]['username'], '2027-03-01'));
            $this->assertSame('Corsaires', $this->template()['name']);
            $this->assertEquals(mktime(0, 0, 0, 1, 10, 2027), $config->lair_start);

            // The renewal hour goes with the rest, or not at all.
            $this->assertNotEquals(21, $this->template()['renewal_hour']);
            Lairs::saveSeason(1, 'Corsaires', '2027-01-10', '21');
            $this->assertEquals(21, $this->template()['renewal_hour']);
            Lairs::saveSeason(1, 'Corsaires', '2027-01-10');
            $this->assertEquals(21, $this->template()['renewal_hour']);
            foreach (['24', '-3', '7.5', 'x'] as $hour) {
                $this->refused('lairs_bad_hour', fn () => Lairs::saveSeason(1, 'Pirates', '2027-01-11', $hour));
            }
            $this->refused('lairs_bad_date', fn () => Lairs::saveSeason(1, 'Pirates', '2027-02-30', '5'));
            $this->assertEquals([21, 'Corsaires'], [$this->template()['renewal_hour'], $this->template()['name']]);
            $this->assertEquals(mktime(0, 0, 0, 1, 10, 2027), self::$db->selectSingle('SELECT lair_start FROM %%CONFIG%% WHERE uni = 1;', [], 'lair_start'));
        } finally {
            $config->lair_start = $saved;
        }
    }

    public function testStaffSetTheSeasonCalendar(): void
    {
        $config = Config::get(1);
        $saved = $config->lair_start;
        $name = $this->template()['name'];
        try {
            $this->seasonSaved($name, '2027-01-10');
            $day1 = mktime(0, 0, 0, 1, 10, 2027);
            $this->assertEquals($day1, $config->lair_start);
            $this->assertEquals($day1, self::$db->selectSingle('SELECT lair_start FROM %%CONFIG%% WHERE uni = 1;', [], 'lair_start'));
            $this->assertSame($day1, Lairs::start(1));
            $this->assertSame(1, Lairs::seasonDay($day1, Lairs::start(1)));
            $this->assertSame(7, Lairs::seasonDay(mktime(23, 59, 59, 1, 16, 2027), Lairs::start(1)));

            // Without a date, day 1 is the day the first player registered.
            $this->seasonSaved($name, '');
            $this->assertEquals(0, $config->lair_start);
            $registered = self::$db->selectSingle('SELECT MIN(register_time) AS t FROM %%USERS%% WHERE universe = 1
                AND authlevel = 0 AND is_corsair = 0 AND class_corsair = 0;', [], 't');
            $this->assertGreaterThan(0, $registered);
            $this->assertSame((int) strtotime('today', (int) $registered), Lairs::start(1));

            foreach (['2027-02-30', '10/01/2027', 'demain'] as $date) {
                $this->seasonRefused('lairs_bad_date', $name, $date);
            }
            $this->assertEquals(0, $config->lair_start);
        } finally {
            $config->lair_start = $saved;
        }
    }

    public function testSavingTheScalingUpdatesItsLairs(): void
    {
        global $resource;
        Lairs::sync(1, 2);
        // A blank bonus is 0.
        $milestones = [['day' => '30', 'value' => '900000', 'force' => '2,5', 'bonus' => '12,5'], ['day' => '', 'value' => '', 'force' => ''],
            ['day' => '1', 'value' => '50000', 'force' => '2', 'bonus' => '']];
        Lairs::saveScaling(1, 1, 12345, $milestones, 0.25);
        $template = $this->template();
        $this->assertEquals([1, 12345, '1:50000:2.0:0;30:900000:2.5:12.5', '0.25'],
            [$template['scaling'], $template['value'], $template['curve'], $template['leaning']]);

        // Fixed mode: the fixed value and the doctrine as entered.
        Lairs::saveScaling(1, 0, 60000, $milestones, 0.5);
        foreach ($this->lairs() as $lair) {
            $planet = $this->planet((int) $lair['id']);
            $state = Lairs::state($planet, TIMESTAMP);
            $this->assertEquals(['value' => 60000, 'force' => null, 'bonus' => 0], $state['strength']);
            $this->assertEquals(Lairs::withCargo(Lairs::garrison($state['doctrine']), $state['depot']), $state['garrison']);
            $this->assertArrayHasKey(Lairs::CARGO_SHIP, $state['garrison']);
            foreach ($state['garrison'] as $element => $count) {
                $this->assertEquals($count, $planet[$resource[$element]]);
            }
            $this->assertEquals(72000, $planet['metal'] + 2 * $planet['crystal'] + 4 * $planet['deuterium']);
        }

        foreach ([
            [1, 1000, [], 0.5, 'lairs_bad_curve'],
            [1, 1000, [['day' => '0', 'value' => '1000', 'force' => '1']], 0.5, 'lairs_bad_curve'],
            [1, 1000, [['day' => '1.5', 'value' => '1000', 'force' => '1']], 0.5, 'lairs_bad_curve'],
            [1, 1000, [['day' => '2', 'value' => '0', 'force' => '1']], 0.5, 'lairs_bad_curve'],
            [1, 1000, [['day' => '2', 'value' => '1000', 'force' => '0']], 0.5, 'lairs_bad_curve'],
            [1, 1000, [['day' => '2', 'value' => 'x', 'force' => '1']], 0.5, 'lairs_bad_curve'],
            [1, 1000, [['day' => '2', 'value' => '1000', 'force' => '1', 'bonus' => '-1']], 0.5, 'lairs_bad_curve'],
            [1, 1000, [['day' => '2', 'value' => '1000', 'force' => '1', 'bonus' => '1001']], 0.5, 'lairs_bad_curve'],
            [1, 1000, [['day' => '2', 'value' => '1000', 'force' => '1', 'bonus' => 'x']], 0.5, 'lairs_bad_curve'],
            [1, 1000, [['day' => '2', 'value' => '10', 'force' => '1'], ['day' => '2', 'value' => '20', 'force' => '1']], 0.5, 'lairs_bad_curve'],
            [1, 1000, array_map(fn ($day) => ['day' => (string) $day, 'value' => '10', 'force' => '1'], range(1, Lairs::MAX_MILESTONES + 1)), 0.5, 'lairs_bad_curve'],
            [0, -1, [], 0.5, 'lairs_bad_scaling'],
            [0, 1000, [], 1.5, 'lairs_bad_scaling'],
        ] as $n => [$scaling, $value, $points, $leaning, $error]) {
            $this->refused($error, fn () => Lairs::saveScaling(1, $scaling, $value, $points, $leaning));
        }
        // Fixed mode needs no curve.
        Lairs::saveScaling(1, 0, 1000, [], 0.5);
        $this->assertSame('', $this->template()['curve']);
    }

    public function testSavingDoctrinesUpdatesItsLairs(): void
    {
        global $resource;
        Lairs::sync(1, 2);
        Lairs::saveScaling(1, 0, 50000, [], 0.5);
        Lairs::saveDoctrines(1, [
            ['name' => 'Garde', 'min_day' => '1', 'garrison' => [204 => 7, 999 => 5, 205 => 0]],
            ['name' => '', 'min_day' => '1', 'garrison' => [204 => 0]],
            ['name' => 'Lourde', 'min_day' => '9999', 'force' => '1,5', 'garrison' => [207 => 3]],
        ]);
        $this->assertSame([['Garde', 1, '204,7', '1.00'], ['Lourde', 9999, '207,3', '1.50']], array_map(fn ($doctrine) =>
            [$doctrine['name'], (int) $doctrine['min_day'], $doctrine['garrison'], $doctrine['force_factor']], Lairs::doctrines($this->tier)));
        // Day 9999 is far away: every lair holds the Garde, as entered.
        foreach ($this->lairs() as $lair) {
            $planet = $this->planet((int) $lair['id']);
            $this->assertSame('Garde', Lairs::doctrine($planet, TIMESTAMP)['name']);
            $this->assertEquals([7, 0, 0], [$planet[$resource[204]], $planet[$resource[205]], $planet[$resource[207]]]);
        }

        $garde = ['name' => 'Garde', 'min_day' => 1, 'garrison' => [204 => 1]];
        foreach ([
            [],
            [['name' => 'Vide', 'min_day' => 1, 'garrison' => []]],
            [['name' => '', 'min_day' => 1, 'garrison' => [204 => 1]]],
            [['name' => 'Garde', 'min_day' => 1, 'garrison' => [204 => -1]]],
            [['name' => 'Garde', 'min_day' => 1, 'garrison' => [204 => 1, 280 => 2]]],
            [['name' => 'Garde', 'min_day' => 0, 'garrison' => [204 => 1]]],
            [['name' => 'Tard', 'min_day' => 3, 'garrison' => [204 => 1]]],
            [['name' => 'Garde', 'min_day' => 1, 'force' => '0', 'garrison' => [204 => 1]]],
            [['name' => 'Garde', 'min_day' => 1, 'force' => '-1', 'garrison' => [204 => 1]]],
            [['name' => 'Garde', 'min_day' => 1, 'force' => '101', 'garrison' => [204 => 1]]],
            [['name' => 'Garde', 'min_day' => 1, 'force' => 'x', 'garrison' => [204 => 1]]],
            array_fill(0, Lairs::MAX_DOCTRINES + 1, $garde),
        ] as $doctrines) {
            $this->refused('lairs_bad_doctrines', fn () => Lairs::saveDoctrines(1, $doctrines));
        }
        $this->assertCount(2, Lairs::doctrines($this->tier));
        Lairs::saveDoctrines(1, array_fill(0, Lairs::MAX_DOCTRINES, $garde));
        $this->assertCount(Lairs::MAX_DOCTRINES, Lairs::doctrines($this->tier));
    }

    public function testAStoredCorvetteDoctrineFieldsTraqueurs(): void
    {
        global $resource;
        Lairs::sync(1, 1);
        Lairs::saveScaling(1, 0, 50000, [], 0.5);
        Lairs::saveDoctrines(1, [['name' => 'Garde', 'min_day' => '1', 'garrison' => [204 => 7]]]);
        // A doctrine written before corvettes were refused.
        self::$db->update('UPDATE %%LAIR_DOCTRINES%% SET garrison = :garrison WHERE tier = :tier;',
            [':garrison' => '204,7;280,10', ':tier' => $this->tier]);
        $lair = $this->lairs()[0];
        Lairs::reset($lair);
        $planet = $this->planet((int) $lair['id']);
        $traqueurs = round(Lairs::shipCost([280 => 10]) / Lairs::shipCost([215 => 1]));
        $this->assertEquals([7, $traqueurs, 0], [$planet[$resource[204]], $planet[$resource[215]], $planet[$resource[280]]]);
        $this->assertEquals([204 => 7, 215 => $traqueurs], Lairs::garrison(Lairs::doctrines($this->tier)[0]));
    }

    public function testNothingChangesWhileTheModuleIsOff(): void
    {
        $before = [$this->template(), Lairs::lairs(1), Config::get(1)->lair_start];
        $this->setCorsairs(false);
        foreach ([
            fn () => Lairs::sync(1, 3),
            fn () => Lairs::add(1, 1, 1, 1),
            fn () => Lairs::drop(1, 1),
            fn () => Lairs::saveScaling(1, 0, 1000, [], 0),
            fn () => Lairs::saveDoctrines(1, [['name' => 'Garde', 'min_day' => 1, 'garrison' => [204 => 1]]]),
            fn () => Lairs::saveSeason(1, 'Autre', '2027-01-10'),
            fn () => Lairs::saveSeason(1, 'Autre', '2027-01-10', '5'),
        ] as $call) {
            $this->refused('lairs_module_off', $call);
        }
        $this->assertSame($before, [$this->template(), Lairs::lairs(1), Config::get(1)->lair_start]);
    }

    public function testAdminPageShowsTheSingleLairItsCurveAndTodaysGarrisons(): void
    {
        Lairs::sync(1, 3);
        $config = Config::get(1);
        $saved = $config->lair_start;
        // Today is season day 10, with calendar lair days so it holds at any hour.
        $config->lair_start = strtotime('-9 days', strtotime('today', TIMESTAMP));
        // Auto-scaling on the installed curve.
        self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET renewal_hour = 0, scaling = 1 WHERE tier = :tier;', [':tier' => $this->tier]);
        try {
            $GLOBALS['USER']['authlevel'] = AUTH_ADM;
            require_once self::rootPath() . 'includes/pages/adm/ShowLairsPage.php';
            $view = lairsView(1);
            $settings = $this->template();
            $this->assertSame([10, $settings['name'], $settings['name'], 3, 3], [$view['today'], $view['name'], $view['owner'], $view['count'], $view['target']]);
            $this->assertSame(0, $view['renewalHour']);
            $this->assertTrue($view['scaling']);
            $curve = array_values(Lairs::curve($settings['curve']));
            $this->assertNotEmpty($curve);
            $this->assertCount(count($curve), $view['milestones']);
            $this->assertSame(array_merge([10], Lairs::PROJECTION_DAYS), array_column($view['projection'], 'day'));
            $day10 = Lairs::strength($settings, 10);
            $this->assertEquals($day10['value'], $view['projection'][0]['value']);
            $this->assertEquals(round(Lairs::DEPOT_FACTOR * $day10['value']), $view['projection'][0]['depot']);
            $this->assertEquals(round($day10['value'] * $day10['force']), $view['projection'][0]['target']);
            $this->assertEquals($day10['bonus'], $view['projection'][0]['bonus']);
            $this->assertSame(array_column($curve, 3), array_column($view['milestones'], 'bonus'));

            // The stored doctrines, then blank slots up to the maximum; a doctrine is in the rotation from its first day.
            $stored = Lairs::doctrines($this->tier);
            $this->assertNotEmpty($stored);
            $this->assertCount(Lairs::MAX_DOCTRINES, $view['doctrines']);
            $names = array_column($stored, 'name');
            $this->assertSame(array_pad($names, Lairs::MAX_DOCTRINES, ''), array_column($view['doctrines'], 'name'));
            $active = array_map(fn ($doctrine) => (int) $doctrine['min_day'] <= 10, $stored);
            $this->assertSame(array_pad($active, Lairs::MAX_DOCTRINES, false), array_column($view['doctrines'], 'active'));
            $this->assertEquals(array_map([Lairs::class, 'doctrineForce'], $stored), array_column(array_slice($view['doctrines'], 0, count($stored)), 'force'));
            // A raid takes at most the loot share of the depot plus the usual debris of the garrison and its cargo.
            $depot = Lairs::depot(['value' => $day10['value']] + $settings, 1);
            foreach (array_slice($view['doctrines'], 0, count($stored)) as $doctrine) {
                $maxRaid = Lairs::maxRaid(Lairs::withCargo($doctrine['today'], $depot), (float) $day10['value'],
                    $config->Fleet_Cdr / 100, Lairs::noDebris());
                $this->assertGreaterThan(Lairs::LOOT_SHARE * Lairs::DEPOT_FACTOR, $maxRaid, $doctrine['name']);
                if ($doctrine['active']) {
                    // Within 5 %, or one ship of each type: every type keeps at least one ship.
                    $this->assertEqualsWithDelta($doctrine['force'] * $view['projection'][0]['target'], $doctrine['cost'],
                        max(0.05 * $view['projection'][0]['target'], Lairs::shipCost(array_fill_keys(array_keys($doctrine['today']), 1))),
                        $doctrine['name']);
                }
                $this->assertSame(array_keys($doctrine['garrison']), array_keys($doctrine['today']));
                $this->assertEqualsWithDelta($maxRaid, $doctrine['maxRaid'], 0.001, $doctrine['name']);
            }
            $this->assertCount(3, $view['lairs']);
            $activeNames = array_column(array_filter($view['doctrines'], fn ($doctrine) => $doctrine['active']), 'name');
            foreach ($view['lairs'] as $lair) {
                $this->assertContains($lair['doctrine'], $activeNames);
            }
        } finally {
            $config->lair_start = $saved;
        }
    }
}
