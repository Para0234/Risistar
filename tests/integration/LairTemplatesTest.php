<?php

namespace Risistar\Tests\Integration;

use Config;
use Lairs;
use RuntimeException;
use ShowRegisterPage;

class LairTemplatesTest extends IntegrationTestCase
{
    public function testInstallSeedsOneLairWithUsableDoctrines(): void
    {
        global $reslist;
        $this->requireDatabase();
        $templates = Lairs::templates(1);
        $this->assertCount(1, $templates);
        $template = Lairs::settings(1);
        $this->assertSame(reset($templates), $template);
        $this->assertSame($template, Lairs::template($template['tier']));
        // The stored curve is the one the admin page saves back.
        $this->assertNotEmpty(Lairs::curve($template['curve']));
        $this->assertSame($template['curve'], Lairs::serializeCurve(Lairs::curve($template['curve'])));

        // Doctrines the admin page would accept: a doctrine from day 1, and only ships a lair may hold.
        $doctrines = Lairs::doctrines($template['tier']);
        $this->assertNotEmpty($doctrines);
        $this->assertLessThanOrEqual(Lairs::MAX_DOCTRINES, count($doctrines));
        $this->assertContains(1, array_map('intval', array_column($doctrines, 'min_day')));
        foreach ($doctrines as $doctrine) {
            $garrison = Lairs::garrison($doctrine);
            $this->assertNotEmpty($garrison, $doctrine['name']);
            $this->assertSame([], array_diff(array_keys($garrison), $reslist['fleet']), $doctrine['name']);
            $this->assertSame([], array_intersect(array_keys($garrison), array_keys(Lairs::NPC_ONLY_SHIPS)), $doctrine['name']);
        }
        $this->assertSame([], Lairs::templates(99));
        $this->assertNull(Lairs::settings(99));
        $this->assertEquals(0, Config::get(1)->lair_start);
    }

    /**
     * With the ship stats of the game data, every default doctrine is worth its share of the curve, and its cargo
     * ships hold the whole depot.
     */
    public function testEveryDefaultDoctrineMatchesTheCurveAndCarriesItsDepot(): void
    {
        $this->requireDatabase();
        $template = Lairs::settings(1);
        // The curve milestones, the first day of each doctrine, and a few days around them.
        $days = array_merge([1, 2, 3, 30, 100], array_column(Lairs::curve($template['curve']), 0),
            array_map('intval', array_column(Lairs::doctrines($template['tier']), 'min_day')));
        foreach (array_unique($days) as $day) {
            $strength = Lairs::strength($template, $day);
            foreach (Lairs::doctrines($template['tier']) as $doctrine) {
                if ($day < (int) $doctrine['min_day']) {
                    continue;
                }
                $ships = Lairs::scaledGarrison($doctrine, $strength);
                $this->assertEqualsWithDelta(Lairs::doctrineForce($doctrine) * $strength['value'] * $strength['force'], Lairs::shipCost($ships),
                    max(0.05 * $strength['value'] * $strength['force'], Lairs::shipCost(array_fill_keys(array_keys($ships), 1))),
                    "day $day {$doctrine['name']}");
                foreach ([1, 8, 15] as $position) {
                    $depot = Lairs::depot(['value' => $strength['value']] + $template, $position);
                    // The Grands Transporteurs hold the whole depot.
                    $cargo = Lairs::cargo($depot)[Lairs::CARGO_SHIP];
                    $this->assertGreaterThanOrEqual(array_sum($depot), $cargo * $GLOBALS['pricelist'][Lairs::CARGO_SHIP]['capacity']);
                }
            }
        }
    }

    public function testTheLairHasOnePassiveAccountWithoutPlanets(): void
    {
        $this->requireDatabase();
        $template = Lairs::settings(1);
        $owner = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $template['owner_id']]);
        $this->assertSame($template['name'], $owner['username']);
        $this->assertEquals([1, 1, 1, 0, AUTH_USR, 0, 0], [$owner['universe'], $owner['is_corsair'], $owner['inactive_mail'],
            $owner['class_corsair'], $owner['authlevel'], $owner['ally_id'], $owner['id_planet']]);
        $this->assertSame('lair' . $template['tier'] . '@corsairs.invalid', $owner['email']);
        $this->assertFalse(password_verify('', $owner['password']));
        $this->assertFalse(password_verify('!', $owner['password']));
        $this->assertFalse(self::$db->selectSingle('SELECT id FROM %%PLANETS%% WHERE id_owner = :id;', [':id' => $owner['id']]));
        $this->assertEquals(1, self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%USERS%% WHERE universe = 1 AND email LIKE :mail;',
            [':mail' => 'lair%@corsairs.invalid'], 'n'));

        $users = 'SELECT COUNT(*) AS n FROM %%USERS%%;';
        $before = self::$db->selectSingle($users, [], 'n');
        self::$db->beginTransaction();
        try {
            Lairs::createAccounts(1);
            $this->assertEquals($before, self::$db->selectSingle($users, [], 'n'));
        } finally {
            self::$db->rollBack();
        }
    }

    public function testAUniverseHoldsASingleLairTemplate(): void
    {
        $this->requireDatabase();
        self::$db->beginTransaction();
        try {
            self::$db->insert('INSERT INTO %%LAIR_TEMPLATES%% SET universe = 1, name = :name;', [':name' => 'Second']);
            $this->fail('A second lair template went in.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('Duplicate', $e->getMessage());
        } finally {
            self::$db->rollBack();
        }
    }

    public function testNewUniversesCopyTheLairWithItsOwnAccount(): void
    {
        $this->requireDatabase();
        self::$db->beginTransaction();
        try {
            self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET target = 4, scaling = 0, value = 5000, curve = :curve WHERE universe = 1;',
                [':curve' => '2:9000:2.5']);
            self::$db->update('UPDATE %%LAIR_DOCTRINES%% SET min_day = 3, force_factor = 2.5 WHERE slot = 2;');
            self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET renewal_hour = 4 WHERE universe = 1;');
            // A whole copy of universe 1, as strict SQL modes refuse a row without the columns that have no default.
            self::$db->nativeQuery('CREATE TEMPORARY TABLE lair_test_config SELECT * FROM ' . CONFIG . ' WHERE uni = 1;');
            self::$db->update('UPDATE lair_test_config SET uni = 7;');
            self::$db->insert('INSERT INTO ' . CONFIG . ' SELECT * FROM lair_test_config;');
            Config::reload();
            Lairs::copyTemplates(1, 7);
            $source = Lairs::settings(1);
            $copy = Lairs::settings(7);
            $this->assertCount(1, Lairs::templates(7));
            $this->assertEquals([$source['name'], 0, 5000, '2:9000:2.5', $source['leaning'], 0, 4],
                [$copy['name'], $copy['scaling'], $copy['value'], $copy['curve'], $copy['leaning'], $copy['target'], $copy['renewal_hour']]);
            $fields = fn ($tier) => array_map(fn ($d) => [$d['slot'], $d['name'], $d['min_day'], $d['force_factor'], $d['garrison']],
                Lairs::doctrines($tier));
            $this->assertSame('2.50', Lairs::doctrines($copy['tier'])[1]['force_factor']);
            $this->assertSame($fields($source['tier']), $fields($copy['tier']));
            $this->assertNotEquals($source['owner_id'], $copy['owner_id']);
            $this->assertEquals([7, $copy['name']], array_values(self::$db->selectSingle('SELECT universe, username FROM %%USERS%% WHERE id = :id;',
                [':id' => $copy['owner_id']])));
        } finally {
            self::$db->rollBack();
            self::$db->nativeQuery('DROP TEMPORARY TABLE IF EXISTS lair_test_config;');
            Config::reload();
        }
    }

    public function testRegistrationRefusesTheLairNameInAnyCase(): void
    {
        $this->requireDatabase();
        require_once self::rootPath() . 'includes/pages/login/AbstractLoginPage.class.php';
        require_once self::rootPath() . 'includes/pages/login/ShowRegisterPage.class.php';
        $language = $GLOBALS['LNG'] ?? null;
        $GLOBALS['LNG'] = new \Language('fr');
        $GLOBALS['LNG']->includeData(['L18N', 'INGAME', 'PUBLIC']);
        $config = Config::get();
        $saved = [$config->game_disable, $config->reg_closed, $config->capaktiv];
        [$config->game_disable, $config->reg_closed, $config->capaktiv] = [1, 0, 0];
        try {
            foreach (['rEPAIRE pIRATE' => true, 'repaire pirate' => true, 'Repaire Pirates' => false] as $name => $refused) {
                $_REQUEST = ['username' => $name, 'password' => 'secret12', 'passwordReplay' => 'secret12',
                    'email' => 'tier@example.test', 'emailReplay' => 'tier@example.test', 'rules' => 0];
                $message = '';
                $page = $this->getMockBuilder(ShowRegisterPage::class)->disableOriginalConstructor()
                    ->onlyMethods(['printMessage'])->getMock();
                $page->method('printMessage')->willReturnCallback(function ($text) use (&$message) {
                    $message = $text;
                    throw new RuntimeException('page-stopped');
                });
                try {
                    $page->send();
                } catch (RuntimeException $e) {
                    $this->assertSame('page-stopped', $e->getMessage());
                }
                $this->assertStringContainsString($GLOBALS['LNG']['registerErrorRules'], $message);
                $this->assertSame($refused, str_contains($message, $GLOBALS['LNG']['registerErrorUsernameExist']), $name);
            }
        } finally {
            [$config->game_disable, $config->reg_closed, $config->capaktiv] = $saved;
            $_REQUEST = [];
            $GLOBALS['LNG'] = $language;
        }
    }
}
