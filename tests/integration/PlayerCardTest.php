<?php

namespace Risistar\Tests\Integration;

use ShowPlayerCardPage;

class PlayerCardTest extends GamePageTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowPlayerCardPage.class.php';
    }

    public function testCardOfALairAccountRendersWithoutHomePlanet(): void
    {
        $owner = self::$db->selectSingle('SELECT u.id, u.username, u.id_planet FROM %%LAIR_TEMPLATES%% t
            INNER JOIN %%USERS%% u ON u.id = t.owner_id WHERE t.universe = 1 ORDER BY t.tier LIMIT 1;');
        $this->assertNotEmpty($owner);
        $this->assertEquals(0, $owner['id_planet']);
        $_REQUEST = ['id' => $owner['id']];

        $this->callPage($this->page(ShowPlayerCardPage::class, ['setWindow', 'initTemplate']), 'show');

        $this->assertSame($owner['username'], $this->assigned['name']);
        $this->assertNull($this->assigned['homeplanet']);
        $template = new \template();
        $template->setCaching(false);
        $template->assign($this->assigned + ['LNG' => $GLOBALS['LNG'], 'dpath' => 'styles/theme/gow/']);
        $template->fetch('game/' . $this->displayed);

        // A player's card shows the home planet.
        $player = $this->players(1)[0];
        $_REQUEST = ['id' => $player['id']];
        $this->assigned = [];
        $this->callPage($this->page(ShowPlayerCardPage::class, ['setWindow', 'initTemplate']), 'show');
        $planet = self::$db->selectSingle('SELECT name FROM %%PLANETS%% WHERE id = :id;', [':id' => $player['id_planet']]);
        $this->assertSame($planet['name'], $this->assigned['homeplanet']);
        $this->assertEquals([$player['galaxy'], $player['system'], $player['planet']],
            [$this->assigned['galaxy'], $this->assigned['system'], $this->assigned['planet']]);
    }

    public function testAnUnknownPlayerShowsTheGameMessage(): void
    {
        $_REQUEST = ['id' => 999999999];

        $this->callPage($this->page(ShowPlayerCardPage::class, ['setWindow', 'initTemplate']), 'show');

        $this->assertSame($GLOBALS['LNG']['pl_not_exists'], $this->message);
    }
}
