<?php

namespace Risistar\Tests\Integration;

use Config;
use ReflectionProperty;
use ShowOfficierPage;

/** The 24 h Dark Matter bonuses (701 to 707) follow module 8: off, a player can neither see nor buy them; on again, both. */
class DarkMatterExtrasModuleTest extends GamePageTestCase
{
    private string $modules;
    private ?string $method;
    private array $resourceBefore;
    private array $reslistBefore;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/pages/game/ShowOfficierPage.class.php';
    }

    protected function setUp(): void
    {
        global $USER, $resource, $reslist;
        parent::setUp();
        $this->modules = Config::get(1)->moduls;
        $this->method = $_SERVER['REQUEST_METHOD'] ?? null;
        $this->resourceBefore = $resource;
        $this->reslistBefore = $reslist;
        $resource += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $reslist['ressources'] = [901, 902, 903, 911, 921];
        $USER['authlevel'] = AUTH_USR;
        $USER['urlaubs_modus'] = 0;
        $USER['darkmatter'] = 1000000;
        $USER['dm_attack'] = 0;
        self::$db->update('UPDATE %%USERS%% SET dm_attack = 0 WHERE id = :id;', [':id' => $USER['id']]);
    }

    protected function tearDown(): void
    {
        global $resource, $reslist;
        Config::get(1)->moduls = $this->modules;
        $resource = $this->resourceBefore;
        $reslist = $this->reslistBefore;
        $_REQUEST = $_POST = [];
        if ($this->method === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->method;
        }
        parent::tearDown();
    }

    private function module(bool $on): void
    {
        $modules = array_pad(explode(';', Config::get(1)->moduls), MODULE_AMOUNT, 1);
        $modules[MODULE_DMEXTRAS] = $on ? 1 : 0;
        Config::get(1)->moduls = implode(';', $modules);
    }

    /** Opens the officers page, posting a purchase of $id when given. */
    private function officers(?int $id = null): void
    {
        $_SERVER['REQUEST_METHOD'] = $id === null ? 'GET' : 'POST';
        $_REQUEST = $_POST = $id === null ? [] : ['id' => $id];
        $this->assigned = [];
        $page = $this->page(ShowOfficierPage::class, ['save']);
        (new ReflectionProperty($page, 'ecoObj'))->setValue($page, new \stdClass());
        // An active bonus starts its countdown script on the page.
        (new ReflectionProperty($page, 'tplObj'))->setValue($page, new class {
            public function execscript($script): void
            {
            }
        });
        $this->callPage($page, 'show');
    }

    private function boughtUntil(): int
    {
        global $USER;
        return (int) self::$db->selectSingle('SELECT dm_attack FROM %%USERS%% WHERE id = :id;', [':id' => $USER['id']], 'dm_attack');
    }

    public function testModuleOffAForgedPurchaseBuysNothingAndNothingShows(): void
    {
        global $USER;
        $this->module(false);
        $this->officers(701);

        $this->assertSame(0, $this->boughtUntil());
        $this->assertSame([], $this->assigned['darkmatterList']);

        // Staff cannot buy one either.
        $USER['authlevel'] = AUTH_ADM;
        $this->officers(701);
        $this->assertSame(0, $this->boughtUntil());
    }

    public function testModuleOnTheBonusesShowAndCanBeBought(): void
    {
        $this->module(true);
        $this->officers();
        $this->assertSame([701, 702, 703, 704, 705, 706, 707], array_keys($this->assigned['darkmatterList']));

        $this->officers(701);
        $this->assertGreaterThan(TIMESTAMP, $this->boughtUntil());
    }
}
