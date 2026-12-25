<?php

namespace Risistar\Tests\Integration;

use AchievementCatalog;
use AchievementService;
use ShowAchievementsPage;

class AchievementClaimTest extends GamePageTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath().'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath().'includes/pages/game/ShowAchievementsPage.class.php';
    }

    private function player(): array
    {
        return self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id', [':id' => $GLOBALS['USER']['id']]);
    }

    public function testOnlyAnUnresolvedLongBuildReadsTheQueues(): void
    {
        $user = $this->player();
        self::$db->update('UPDATE %%PLANETS%% SET b_building = :end, b_building_id = :queue WHERE id = :id',
            [':end' => TIMESTAMP + 60, ':queue' => serialize([[1, 2, 50000]]), ':id' => $user['id_planet']]);
        $before = self::$db->getQueryCounter();
        $this->assertTrue(AchievementService::forPlayer($user)['time']['items'][2]['claimable']);
        $this->assertSame(2, self::$db->getQueryCounter() - $before);
        $user['achievements_time2'] = 1;
        $before = self::$db->getQueryCounter();
        AchievementService::countClaimable($user);
        $this->assertSame(1, self::$db->getQueryCounter() - $before);
    }

    public function testClaimsRecheckConditionsAndCannotSkipOrDuplicateATier(): void
    {
        $before = $this->player();
        $id = (int) $before['id'];
        $levels = AchievementCatalog::categories()['war']['tiers'];
        self::$db->update('UPDATE %%USERS%% SET wons = :wins WHERE id = :id',
            [':wins' => end($levels)['needs']['wons'], ':id' => $id]);
        $this->assertFalse(AchievementService::claim($id, 'achievements_war2'));
        $this->assertFalse(AchievementService::claim($id, 'achievements_war1, admin = 1'));
        $this->assertTrue(AchievementService::claim($id, 'achievements_war1'));
        $this->assertFalse(AchievementService::claim($id, 'achievements_war1'));
        $after = $this->player();
        $this->assertEquals($before['achievements'] + 1, $after['achievements']);
        $this->assertEquals($before['achievements_war'] + 1, $after['achievements_war']);
        $this->assertTrue(AchievementService::forPlayer($after)['war']['items'][2]['claimable']);
        self::$db->update('UPDATE %%USERS%% SET wons = 0 WHERE id = :id', [':id' => $id]);
        $this->assertFalse(AchievementService::claim($id, 'achievements_war2'));
        $this->assertEquals($after['achievements'], $this->player()['achievements']);
    }

    public function testClaimWaitsForAnotherSessionAndRollsBackItsSavepoint(): void
    {
        $database = [];
        require self::rootPath().'includes/config.test.php';
        $id = (int) $GLOBALS['USER']['id'];
        $other = new \PDO(\Database::buildDsn($database), $database['user'], $database['userpw']);
        $other->beginTransaction();
        $other->query("SELECT id FROM {$database['tableprefix']}users WHERE id = $id FOR UPDATE")->fetch();
        self::$db->getHandle()->exec('SET innodb_lock_wait_timeout = 1');
        try {
            AchievementService::claim($id, 'achievements_community1');
            $this->fail('The claim did not wait for the other transaction.');
        } catch (\Exception $error) {
            $this->assertStringContainsString('Lock wait timeout', $error->getMessage());
        } finally {
            $other->rollBack();
            self::$db->getHandle()->exec('SET innodb_lock_wait_timeout = DEFAULT');
        }
        $this->assertSame(1, self::$db->getTransactionDepth());
        $this->assertEquals(0, $this->player()['achievements_community1']);
        $this->assertTrue(AchievementService::claim($id, 'achievements_community1'));
    }

    public function testBestPlanetAndEmpireIncludeOnlyEligibleBodies(): void
    {
        $user = $this->player();
        $id = $user['id'];
        // A colony and a moon besides the home planet.
        $other = (int) $this->createColony($user)['id'];
        $moon = (int) \PlayerUtil::createMoon(1, $user['galaxy'], $user['system'], $user['planet'], $id, 20);
        $this->assertGreaterThan(0, $moon);
        $catalog = AchievementCatalog::categories();
        $mines = $catalog['mines']['tiers'][1]['needs'];
        $store = $catalog['storage']['tiers'][1]['needs'];
        $production = $catalog['planet']['tiers'][4]['needs'];
        $mail = $catalog['darkmatter']['tiers'][1]['needs']['post_mail'];
        $fields = $mines + $store + $production + ['b_building' => TIMESTAMP + AchievementCatalog::BUILD_HOURS * 3600 + 100, 'post_mail' => $mail];
        $clear = implode(', ', array_map(fn ($name) => "$name = 0", array_keys($fields)));
        self::$db->update("UPDATE %%PLANETS%% SET $clear WHERE id_owner = :id", [':id' => $id]);
        $set = implode(', ', array_map(fn ($name) => "$name = :$name", array_keys($fields)));
        foreach ([$other, $moon] as $body) {
            $data = $fields;
            foreach ($production as $field => $amount) {
                $data[$field] = $amount / 2;
            }
            self::$db->update("UPDATE %%PLANETS%% SET $set WHERE id = :id", ['id' => $body] + $data);
        }
        $view = AchievementService::forPlayer($user);
        foreach (['mines', 'storage', 'darkmatter', 'time'] as $key) {
            $this->assertTrue($view[$key]['items'][$key === 'time' ? 2 : 1]['claimable'], $key);
        }
        // Tier 4 of 'planet' is revealed after claiming tiers 1..3 (revealAfterAll).
        $this->assertSame(3, $view['planet']['ready']);
        foreach ([1, 2, 3] as $tier) {
            $this->assertTrue(AchievementService::claim($id, 'achievements_planet' . $tier));
        }
        $this->assertTrue(AchievementService::forPlayer($this->player())['planet']['items'][4]['claimable']);
        $this->assertTrue(AchievementService::claim($id, 'achievements_planet4'));
        self::$db->update('UPDATE %%PLANETS%% SET destruyed = 1 WHERE id = :id', [':id' => $other]);
        $view = AchievementService::forPlayer($this->player());
        foreach (['mines', 'storage', 'darkmatter', 'time', 'planet'] as $key) {
            $this->assertSame(0, $view[$key]['ready'], $key);
        }
        $this->assertFalse(AchievementService::claim($id, 'achievements_mines1'));
    }

    public function testPageMatchesCounterAndNeverLeaksSecretRewards(): void
    {
        global $USER;
        $mail = $GLOBALS['PLANET']['post_mail'];
        $page = $this->page(ShowAchievementsPage::class, ['save']);
        $this->callPage($page, 'show');
        $this->assertEquals(1, $this->player()['achievements_community1']);
        $this->assertEquals($mail, self::$db->selectSingle('SELECT post_mail FROM %%PLANETS%% WHERE id = :id',
            [':id' => $USER['id_planet']], 'post_mail'));
        // The page offers exactly the rewards the counter announces.
        $claimable = 0;
        foreach ($this->assigned['categories'] as $category) {
            foreach ($category['items'] as $item) {
                $claimable += empty($item['claimable']) ? 0 : 1;
            }
        }
        $this->assertSame(AchievementService::countClaimable($this->player()), $claimable);
        foreach ([3, 4] as $number) {
            $secret = $this->assigned['categories']['community']['items'][$number];
            $this->assertArrayNotHasKey('reward', $secret);
            $this->assertArrayNotHasKey('description', $secret);
        }
        self::$db->update('UPDATE %%USERS%% SET ach_stay_ally_done = 1, ach_moon_destroyed = 1 WHERE id = :id',
            [':id' => $USER['id']]);
        $USER = $this->player();
        $this->callPage($page, 'show');
        foreach ([3, 4] as $number) {
            $this->assertArrayHasKey('reward', $this->assigned['categories']['community']['items'][$number]);
        }
    }

    public function testForAdminTracksClaimedAndUnclaimedAchievements(): void
    {
        $user = $this->player();
        self::$db->update('UPDATE %%PLANETS%% SET metal_mine = 22, crystal_mine = 20, deuterium_sintetizer = 20 WHERE id = :id;',
            [':id' => $user['id_planet']]);

        $before = AchievementService::forAdmin($this->player());
        $minesBefore = array_column(array_column($before['categories'], null, 'key')['mines']['items'], null, 'number');
        $this->assertSame('claimable', $minesBefore[1]['status']);
        $this->assertSame('waiting', $minesBefore[2]['status']);

        $this->assertTrue(AchievementService::claim((int) $user['id'], 'achievements_mines1'));
        $after = AchievementService::forAdmin($this->player());
        $minesAfter = array_column(array_column($after['categories'], null, 'key')['mines']['items'], null, 'number');
        $this->assertSame('claimed', $minesAfter[1]['status']);
        $this->assertSame('claimable', $minesAfter[2]['status']);
        $this->assertSame($before['claimed'] + 1, $after['claimed']);
        $this->assertSame($before['unclaimed'] - 1, $after['unclaimed']);
    }
}
