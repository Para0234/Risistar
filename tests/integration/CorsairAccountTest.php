<?php

namespace Risistar\Tests\Integration;

use Config;
use Corsairs;
use DomainException;
use PlayerPlacement;

/**
 * Integration tests for the Corsair account the staff creates in one click (Onchbot).
 */
class CorsairAccountTest extends IntegrationTestCase
{
    public function testTheCorsairAccountIsAPlayerHomeAtTheCentreOfTheReservedSystems(): void
    {
        require_once self::rootPath() . 'includes/classes/PlayerPlacement.class.php';
        $GLOBALS['LNG'] = new \Language('fr');
        $GLOBALS['LNG']->includeData(['L18N', 'INGAME']);
        $config = Config::get(1);
        $rules = PlayerPlacement::rules($config);
        $center = PlayerPlacement::center($rules);
        $this->assertNotSame([], PlayerPlacement::reservedSystems($rules), 'the test universe reserves systems');
        // The centre and its neighbours free: the first account takes the centre, the next one the nearest free system.
        self::$db->delete('DELETE FROM %%PLANETS%% WHERE galaxy = 1 AND `system` IN (:a, :b, :c) AND planet = :p;',
            [':a' => $center, ':b' => $center + 1, ':c' => $center - 1, ':p' => PlayerPlacement::HOME_POSITION]);
        $taken = $this->createAccount('CorsairCentre');
        $this->assertSame([1, $center, PlayerPlacement::HOME_POSITION], $taken);

        $this->assertSame([1, $center + 1, PlayerPlacement::HOME_POSITION], $this->createAccount('CorsairNext'));

        $user = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE username = :name;', [':name' => 'CorsairCentre']);
        $this->assertEquals(1, $user['is_corsair']);
        $this->assertEquals(1, $user['class_corsair']);
        // No password works until the staff sets one.
        $this->assertFalse(password_verify('', $user['password']));
        $home = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $user['id_planet']]);
        $this->assertSame([1, $center, PlayerPlacement::HOME_POSITION], [(int) $home['galaxy'], (int) $home['system'], (int) $home['planet']]);

        // A regular home planet: the same fields as a player's.
        $player = self::$db->selectSingle('SELECT p.field_max FROM %%PLANETS%% p INNER JOIN %%USERS%% u ON u.id_planet = p.id
            WHERE u.is_corsair = 0 AND u.class_corsair = 0 ORDER BY u.id LIMIT 1;');
        $this->assertEquals($player['field_max'], $home['field_max']);

        try {
            $this->createAccount('CorsairCentre');
            $this->fail('A name is taken once');
        } catch (DomainException $e) {
            $this->assertSame('cs_name_taken', $e->getMessage());
        }
    }

    private function createAccount(string $name): array
    {
        $config = Config::get(1);
        $previous = $config->moduls;
        $modules = array_pad(explode(';', $previous), MODULE_AMOUNT, 1);
        $modules[MODULE_CORSAIRS] = 1;
        $config->moduls = implode(';', $modules);
        try {
            return Corsairs::createAccount(1, $name);
        } finally {
            $config->moduls = $previous;
        }
    }
}
