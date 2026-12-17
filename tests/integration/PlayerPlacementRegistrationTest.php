<?php

namespace Risistar\Tests\Integration;

use Config;
use PlayerPlacement;
use PlayerUtil;
use ShowVertifyPage;

class PlayerPlacementRegistrationTest extends IntegrationTestCase
{
    private $language;

    protected function setUp(): void
    {
        $this->requireDatabase();
        require_once self::rootPath() . 'includes/pages/login/AbstractLoginPage.class.php';
        require_once self::rootPath() . 'includes/pages/login/ShowVertifyPage.class.php';
        require_once self::rootPath() . 'includes/classes/PlayerPlacement.class.php';
        $this->language = $GLOBALS['LNG'] ?? null;
        $GLOBALS['LNG'] = new \Language('fr');
        $GLOBALS['LNG']->includeData(['INGAME']);
        self::$db->beginTransaction();
        self::$db->delete('DELETE FROM %%PLANETS%% WHERE universe = 1');
        self::$db->delete('DELETE FROM %%PLACEMENT_ZONES%% WHERE universe = 1');
    }

    protected function tearDown(): void
    {
        if (self::$db && self::$db->inTransaction()) {
            self::$db->rollBack();
            Config::reload();
            $GLOBALS['LNG'] = $this->language;
        }
    }


    public function testSameLinkCanBeRetriedOnceAfterCorsairSystemIsFreed()
    {
        self::$db->update('UPDATE %%CONFIG%% SET max_galaxy = 1, max_system = 1, max_planets = 2 WHERE uni = 1');
        Config::reload();
        self::$db->update('UPDATE %%USERS%% SET is_corsair = 1 WHERE id = 1');
        $corsair = PlayerUtil::createPlanet(1, 1, 2, 1, 1, 'Corsair');
        self::$db->insert("INSERT INTO %%USERS_VALID%% SET userName = 'PlacementTest', validationKey = 'retry',
            password = 'hash', email = 'placement@example.test', date = 1, ip = '127.0.0.1', language = 'fr', universe = 1");
        $id = self::$db->lastInsertId();

        try {
            ShowVertifyPage::activate($id, 'retry', 1);
            $this->fail('The only system contains a Corsair planet.');
        } catch (\RuntimeException $e) {
            $this->assertSame('No assignable home planet remains.', $e->getMessage());
        }

        // Removing the Corsair planet opens the home position of the only system.
        self::$db->delete('DELETE FROM %%PLANETS%% WHERE id = :id', [':id' => $corsair]);
        $user = ShowVertifyPage::activate($id, 'retry', 1);
        $planet = self::$db->selectSingle('SELECT planet FROM %%PLANETS%% WHERE id = :id', [':id' => $user['planetID']]);
        $this->assertSame(2, (int) $planet['planet']);
        $this->assertFalse(ShowVertifyPage::activate($id, 'retry', 1));
        $this->assertEquals(1, self::$db->selectSingle("SELECT COUNT(*) AS n FROM %%USERS%% WHERE username = 'PlacementTest'", [], 'n'));
    }

    public function testCorsairClassAccountsReserveTheirSystems()
    {
        self::$db->update('UPDATE %%CONFIG%% SET max_galaxy = 1, max_system = 300, max_planets = 15 WHERE uni = 1');
        Config::reload();
        for ($system = 100; $system <= 122; $system++) {
            PlayerUtil::createPlanet(1, $system, 1, 1, 1, 'Settled');
        }
        self::$db->update('UPDATE %%USERS%% SET class_corsair = 1, is_corsair = 0 WHERE id = 2');
        PlayerUtil::createPlanet(1, 123, 3, 1, 2, 'Corsair');
        self::$db->update('UPDATE %%USERS%% SET class_corsair = 0, is_corsair = 1 WHERE id = 3');
        PlayerUtil::createPlanet(1, 200, 3, 1, 3, 'Npc');
        // 23 of the 78 open systems are occupied, so the zone keeps its first bounds.
        $this->assertSame([1, 199, 6], PlayerPlacement::assign(1, PlayerPlacement::rules(Config::get(1)), 'max'));
    }

    public function testLairSystemsTakeNoNewHome()
    {
        self::$db->update('UPDATE %%CONFIG%% SET max_galaxy = 1, max_system = 300, max_planets = 15 WHERE uni = 1');
        Config::reload();
        $owner = self::$db->selectSingle('SELECT owner_id FROM %%LAIR_TEMPLATES%% WHERE universe = 1 ORDER BY tier LIMIT 1;', [], 'owner_id');
        $lair = PlayerUtil::createPlanet(1, 100, 3, 1, $owner, 'Lair');
        self::$db->update('UPDATE %%PLANETS%% SET lair_tier = 1 WHERE id = :id', [':id' => $lair]);
        // The lair's system 100 is left out; the highest free system of the first zone is 200.
        $this->assertSame([1, 200, 6], PlayerPlacement::assign(1, PlayerPlacement::rules(Config::get(1)), 'max'));
    }

    public function testRegistrationPlacesOneHomePerSystemAtPositionSix()
    {
        self::$db->update('UPDATE %%CONFIG%% SET max_galaxy = 1, max_system = 3, max_planets = 15 WHERE uni = 1');
        Config::reload();
        // A colony of another player closes system 2.
        PlayerUtil::createPlanet(1, 2, 3, 1, 1, 'Colony');
        $homes = [];
        foreach (['PlacementFirst', 'PlacementSecond'] as $name) {
            [, $planetId] = PlayerUtil::createPlayer(1, $name, 'hash', strtolower($name).'@example.test', 'fr');
            $planet = self::$db->selectSingle('SELECT `system`, planet, field_max FROM %%PLANETS%% WHERE id = :id', [':id' => $planetId]);
            $this->assertSame(6, (int) $planet['planet']);
            $this->assertEquals(Config::get(1)->initial_fields, $planet['field_max']);
            $homes[] = (int) $planet['system'];
        }
        sort($homes);
        $this->assertSame([1, 3], $homes);
    }

    public function testCorsairSystemsCountAsOccupiedWhileTheModuleIsOff()
    {
        self::$db->update('UPDATE %%CONFIG%% SET max_galaxy = 1, max_system = 300, max_planets = 15 WHERE uni = 1');
        for ($system = 100; $system <= 124; $system++) {
            PlayerUtil::createPlanet(1, $system, 1, 1, 1, 'Settled');
        }
        self::$db->update('UPDATE %%USERS%% SET class_corsair = 1, is_corsair = 0 WHERE id = 2');
        PlayerUtil::createPlanet(1, 125, 3, 1, 2, 'Corsair');
        self::$db->update('UPDATE %%USERS%% SET class_corsair = 0, is_corsair = 1 WHERE id = 3');
        PlayerUtil::createPlanet(1, 126, 3, 1, 3, 'Npc');
        $modules = array_pad(explode(';', Config::get(1)->moduls), MODULE_AMOUNT, 1);
        $modules[MODULE_CORSAIRS] = 1;
        self::$db->update('UPDATE %%CONFIG%% SET moduls = :modules WHERE uni = 1', [':modules' => implode(';', $modules)]);
        Config::reload();
        // First zone 100 to 200 without 145 to 155: 25 of the 88 open systems are occupied.
        $this->assertSame([1, 200, 6], PlayerPlacement::assign(1, PlayerPlacement::rules(Config::get(1)), 'max'));

        $modules[MODULE_CORSAIRS] = 0;
        self::$db->update('UPDATE %%CONFIG%% SET moduls = :modules WHERE uni = 1', [':modules' => implode(';', $modules)]);
        Config::reload();
        // 27 of the 90 systems are occupied (30 %), so the zone grows to 90 to 210.
        $this->assertSame([1, 210, 6], PlayerPlacement::assign(1, PlayerPlacement::rules(Config::get(1)), 'max'));
    }

    public function testAbandonedColonyKeepsItsSlotWithoutTriggeringExpansion()
    {
        self::$db->update('UPDATE %%CONFIG%% SET max_galaxy = 1, max_system = 300, max_planets = 2 WHERE uni = 1');
        Config::reload();
        for ($system = 100; $system <= 114; $system++) {
            PlayerUtil::createPlanet(1, $system, 2, 1, 1, 'Settled');
        }
        $colony = PlayerUtil::createPlanet(1, 200, 2, 1, 1, 'Abandoned');
        self::$db->update('UPDATE %%PLANETS%% SET destruyed = :time WHERE id = :id', [':time' => TIMESTAMP, ':id' => $colony]);

        $drawLast = function ($min, $max) {
            // Systems 100-114 are closed and 145-155 reserved; 115 and 116 are near a player,
            // the 72 others are not, and 200 has no free home position.
            $this->assertSame(10 + 100 + 72 * 1000, $max);
            return $max;
        };
        $this->assertSame([1, 199, 2], PlayerPlacement::assign(1, PlayerPlacement::rules(Config::get(1)), $drawLast));
    }

    public function testRegistrationKeepsExpandedBoundsAfterVacancies()
    {
        self::$db->update('UPDATE %%CONFIG%% SET max_galaxy = 1, max_system = 300 WHERE uni = 1');
        Config::reload();
        for ($system = 100; $system <= 126; $system++) {
            PlayerUtil::createPlanet(1, $system, 1, 1, 1, 'Colony');
        }
        PlayerUtil::createPlayer(1, 'PlacementFirst', 'hash', 'first@example.test', 'fr');
        self::$db->delete('DELETE FROM %%PLANETS%% WHERE id_owner = 1 AND universe = 1');
        PlayerUtil::createPlayer(1, 'PlacementSecond', 'hash', 'second@example.test', 'fr');
        $this->assertEquals(1, self::$db->selectSingle(
            'SELECT expansions FROM %%PLACEMENT_ZONES%% WHERE universe = 1 AND galaxy = 1', [], 'expansions'
        ));
        // The two homes leave the highest systems of the expanded zone open.
        $this->assertGreaterThan(200, PlayerPlacement::assign(1, PlayerPlacement::rules(Config::get(1)), 'max')[1]);
    }
}
