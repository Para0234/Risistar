<?php

namespace Risistar\Tests\Integration;

use Database_BC;
use ReflectionClass;
use ReflectionProperty;
use Session;
use ShowOfficierPage;
use Universe;

class CorsairClassTest extends GamePageTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/pages/game/ShowOfficierPage.class.php';
    }

    /** @dataProvider adminElementLevels */
    public function testPlayerCannotRecruitCorsair(int $admin): void
    {
        global $USER, $resource, $reslist;
        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $previousResources = $resource;
        $previousLists = $reslist;
        try {
            $resource += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
            $reslist['ressources'] = [901, 902, 903, 911, 921];
            $USER['admin'] = $admin;
            // No requirement: only the account editor grants it, and the officer page refuses to sell it.
            $this->assertTrue(\BuildFunctions::isTechnologieAccessible($USER, $GLOBALS['PLANET'], 667));
            $USER['urlaubs_modus'] = 0;
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_REQUEST = $_POST = ['id' => 667];
            $page = $this->page(ShowOfficierPage::class, ['save']);
            (new ReflectionProperty($page, 'ecoObj'))->setValue($page, new \stdClass());
            $this->callPage($page, 'show');

            $this->assertArrayHasKey(601, $this->assigned['officierList']);
            $this->assertArrayNotHasKey(667, $this->assigned['officierList']);
            $this->assertSame(0, (int) $USER['class_corsair']);
            $this->assertSame(0, (int) self::$db->selectSingle('SELECT class_corsair FROM %%USERS%% WHERE id = :id;',
                [':id' => $USER['id']], 'class_corsair'));

            $USER['class_corsair'] = 1;
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_REQUEST = $_POST = [];
            // The active class is shown on the Classes page (game.php?page=officier&mode=classes).
            $this->callPage($page, 'classes');
            $card = $this->assigned['officierList'][667];
            $this->assertEquals(1, $card['level']);
            $this->assertEquals(1, $card['maxLevel']);
        } finally {
            $resource = $previousResources;
            $reslist = $previousLists;
            if ($previousMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $previousMethod;
            }
        }
    }

    public static function adminElementLevels(): array
    {
        return [[0], [1]];
    }

    public function testStaffGrantAndRevokeRespectMainClasses(): void
    {
        global $USER, $LNG;
        $USER['authlevel'] = AUTH_ADM;
        require_once self::rootPath() . 'includes/pages/adm/ShowAccountEditorPage.php';
        require_once self::rootPath() . 'includes/classes/class.Log.php';
        $LNG->includeData(['ADMIN']);
        $id = (int) $USER['id'];
        $database = $GLOBALS['DATABASE'] ?? null;
        $db = $GLOBALS['DATABASE'] = new Database_BC();
        $session = new ReflectionProperty(Session::class, 'obj');
        $previousSession = $session->getValue();
        $universe = new ReflectionProperty(Universe::class, 'emulatedUniverse');
        $previousUniverse = $universe->getValue();
        $officer = (new ReflectionClass(Session::class))->newInstanceWithoutConstructor();
        $officer->userId = 1;
        $session->setValue(null, $officer);
        $universe->setValue(null, $USER['universe']);
        $db->begin_transaction();
        try {
            $db->query("UPDATE ".USERS." SET class_explorer = 0, class_raider = 0, class_miner = 0, class_lone = 1, class_merchant = 0 WHERE id = ".$id);
            $_REQUEST = ['class_corsair' => 2];
            $this->assertSame(sprintf($LNG['ad_offi_class_conflict'], $LNG['tech'][655]), editAccountOfficers($id, true));

            $_REQUEST = ['class_lone' => 1];
            editAccountOfficers($id, false);
            $classLevels = "SELECT class_explorer, class_raider, class_miner FROM ".USERS." WHERE id = ".$id;
            $auditCount = "SELECT COUNT(*) FROM ".LOG." WHERE target = ".$id." AND mode = 1";

            // Staff may combine the other main classes.
            $_REQUEST = ['class_explorer' => 1, 'class_raider' => 1];
            $this->assertSame($LNG['ad_add_offi_success'], editAccountOfficers($id, true));
            $_REQUEST = ['class_miner' => 1];
            $this->assertSame($LNG['ad_add_offi_success'], editAccountOfficers($id, true));
            $this->assertEquals([1, 1, 1], array_values($db->getFirstRow($classLevels)));

            $before = $db->getFirstCell($auditCount);
            $_REQUEST = ['class_corsair' => 1];
            $this->assertSame(sprintf($LNG['ad_offi_class_conflict'], $LNG['tech'][652]), editAccountOfficers($id, true));
            $this->assertEquals(0, $db->getFirstCell("SELECT class_corsair FROM ".USERS." WHERE id = ".$id));
            $this->assertSame($before, $db->getFirstCell($auditCount));

            $_REQUEST = ['class_explorer' => 1, 'class_raider' => 1, 'class_miner' => 1];
            editAccountOfficers($id, false);
            $_REQUEST = ['class_corsair' => 1, 'class_raider' => 1];
            $this->assertSame($LNG['ad_offi_select_one_class'], editAccountOfficers($id, true));
            $this->assertEquals([0, 0], array_values($db->getFirstRow(
                "SELECT class_corsair, class_raider FROM ".USERS." WHERE id = ".$id)));

            $_REQUEST = ['class_corsair' => 5, 'class_ability_lunar' => 1];
            $this->assertSame($LNG['ad_add_offi_success'], editAccountOfficers($id, true));
            $_REQUEST = ['class_raider' => 1];
            $this->assertSame(sprintf($LNG['ad_offi_class_conflict'], $LNG['tech'][667]), editAccountOfficers($id, true));
            $this->assertEquals([1, 0, 1], array_values($db->getFirstRow(
                "SELECT class_corsair, class_raider, class_ability_lunar FROM ".USERS." WHERE id = ".$id)));

            $_REQUEST = ['class_corsair' => 3, 'class_ability_lunar' => 2];
            $this->assertSame($LNG['ad_delete_offi_success'], editAccountOfficers($id, false));
            $this->assertEquals(0, $db->getFirstCell("SELECT class_corsair FROM ".USERS." WHERE id = ".$id));
            $log = $db->getFirstCell("SELECT data FROM ".LOG." WHERE target = ".$id." AND mode = 1 ORDER BY id DESC LIMIT 1");
            [$before, $after] = unserialize($log);
            $this->assertEquals([1, 0], [$before[667], $after[667]]);
            $this->assertEquals(-1, $db->getFirstCell("SELECT class_ability_lunar FROM ".USERS." WHERE id = ".$id));
            $this->assertEquals([1, -1], [$before[666], $after[666]]);
        } finally {
            $db->rollback();
            $session->setValue(null, $previousSession);
            $universe->setValue(null, $previousUniverse);
            $GLOBALS['DATABASE'] = $database;
        }
    }

    public function testQuickEditorOnlyRefusesANewMainClassForACorsair(): void
    {
        global $USER, $resource;
        $USER['authlevel'] = AUTH_ADM;
        require_once self::rootPath() . 'includes/pages/adm/ShowQuickEditorPage.php';
        $corsair = ['class_corsair' => 1, $resource[652] => 0, $resource[653] => 1];
        $this->assertFalse(quickEditorRaisesCorsairClass($corsair, 652, 0));
        $this->assertFalse(quickEditorRaisesCorsairClass($corsair, 653, 1));
        $this->assertFalse(quickEditorRaisesCorsairClass($corsair, 653, 0));
        $this->assertFalse(quickEditorRaisesCorsairClass($corsair, 658, 3));
        $this->assertTrue(quickEditorRaisesCorsairClass($corsair, 652, 1));
        $this->assertTrue(quickEditorRaisesCorsairClass($corsair, 653, 2));
        $this->assertFalse(quickEditorRaisesCorsairClass(['class_corsair' => 0] + $corsair, 652, 1));
    }

    public function testGiveawayLogsClassGrantsOnlyWhereApplied(): void
    {
        global $USER, $resource, $reslist;
        $USER['authlevel'] = AUTH_ADM;
        require_once self::rootPath() . 'includes/pages/adm/ShowGiveawayPage.php';
        $previousResources = $resource;
        $previousLists = $reslist;
        $resource += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $reslist['resstype'] = [1 => [901, 902, 903], 2 => [911], 3 => [921]];
        require_once self::rootPath() . 'includes/classes/class.Log.php';
        [$corsair, $player] = $this->players(2);
        $database = $GLOBALS['DATABASE'] ?? null;
        $db = $GLOBALS['DATABASE'] = new Database_BC();
        $session = new ReflectionProperty(Session::class, 'obj');
        $previousSession = $session->getValue();
        $universe = new ReflectionProperty(Universe::class, 'emulatedUniverse');
        $previousUniverse = $universe->getValue();
        $officer = (new ReflectionClass(Session::class))->newInstanceWithoutConstructor();
        $officer->userId = 1;
        $session->setValue(null, $officer);
        $universe->setValue(null, $USER['universe']);
        $previousRequest = $_REQUEST;
        $db->begin_transaction();
        try {
            $db->query("UPDATE ".USERS." SET class_corsair = 0, class_explorer = 0 WHERE universe = ".$USER['universe']);
            $db->query("UPDATE ".USERS." SET class_corsair = 1 WHERE id = ".$corsair['id']);
            $lastLog = (int) $db->getFirstCell("SELECT MAX(id) FROM ".LOG);
            $mainPlanet = "SELECT COUNT(DISTINCT u.id) FROM ".PLANETS." p INNER JOIN ".USERS." u ON p.id_owner = u.id AND p.id = u.id_planet WHERE p.universe = ".$USER['universe']." AND p.planet_type IN ('1')";
            $targets = (int) $db->getFirstCell($mainPlanet);

            $_REQUEST = ['element_652' => 1, 'element_901' => 5];
            sendGiveaway(["'1'"], 1, 0);

            $this->assertEquals([0, 1], array_values($db->getFirstRow("SELECT class_explorer, class_corsair FROM ".USERS." WHERE id = ".$corsair['id'])));
            $this->assertEquals(1, $db->getFirstCell("SELECT class_explorer FROM ".USERS." WHERE id = ".$player['id']));
            $logs = $db->fetchquery("SELECT mode, target, data FROM ".LOG." WHERE id > ".$lastLog." ORDER BY id");
            $universeLogs = array_values(array_filter($logs, fn ($log) => $log['mode'] == 4));
            $playerLogs = array_column(array_filter($logs, fn ($log) => $log['mode'] == 1), 'data', 'target');
            $this->assertCount(1, $universeLogs);
            [$old, $new] = unserialize($universeLogs[0]['data']);
            $this->assertEquals([0, 0, 5], [$old[652], $new[652], $new[901]]);
            $this->assertCount($targets - 1, $playerLogs);
            $this->assertArrayNotHasKey($corsair['id'], $playerLogs);
            [$old, $new] = unserialize($playerLogs[$player['id']]);
            $this->assertEquals([[652 => 0], [652 => 1]], [$old, $new]);

            // Without a targeted Corsair-class account, the universe entry holds the whole grant.
            $db->query("UPDATE ".USERS." SET class_corsair = 0 WHERE id = ".$corsair['id']);
            $lastLog = (int) $db->getFirstCell("SELECT MAX(id) FROM ".LOG);
            sendGiveaway(["'1'"], 1, 0);
            $logs = $db->fetchquery("SELECT mode, data FROM ".LOG." WHERE id > ".$lastLog);
            $this->assertCount(1, $logs);
            [$old, $new] = unserialize($logs[0]['data']);
            $this->assertEquals([4, 1, 5], [$logs[0]['mode'], $new[652], $new[901]]);
        } finally {
            $db->rollback();
            $resource = $previousResources;
            $reslist = $previousLists;
            $_REQUEST = $previousRequest;
            $session->setValue(null, $previousSession);
            $universe->setValue(null, $previousUniverse);
            $GLOBALS['DATABASE'] = $database;
        }
    }

    public function testCorsairUsesTheOrdinarySpecialisations(): void
    {
        global $USER, $PLANET;
        $USER['class_corsair'] = 1;
        foreach (range(658, 666) as $specialisation) {
            $this->assertTrue(\BuildFunctions::isTechnologieAccessible($USER, $PLANET, $specialisation));
        }
    }

    public function testCorvetteHasNoMinimumBuildTime(): void
    {
        global $resource;
        $user = ['universe' => 1, 'factor' => ['ShipTime' => 0], 'class_ability_engineer' => 0];
        $price = fn (int $ship) => array_intersect_key($GLOBALS['pricelist'][$ship]['cost'], [901 => 0, 902 => 0, 903 => 0]);
        $corvette = $price(280);
        $cruiser = $price(206);
        // A shipyard and nanite factory high enough that the raw time of both ships rounds down to 0 s.
        $planet = [$resource[21] => 20, $resource[15] => 10];
        $minimum = \Config::get(1)->min_build_time;
        $this->assertGreaterThan(0, $minimum);
        // The Corvette is in the Gilbert's ship class (7): its own build time, without any minimum.
        $this->assertEquals(0, \BuildFunctions::getBuildingTime($user, $planet, 280, $corvette));
        // The cruiser (ship class 4) keeps its minimum of twice the universe minimum.
        $this->assertEquals(2 * $minimum, \BuildFunctions::getBuildingTime($user, $planet, 206, $cruiser));
        // Without shipyard levels the Corvette's raw time counts as usual: metal and crystal / game speed, in seconds.
        $raw = floor(($corvette[901] + $corvette[902]) / \Config::get(1)->game_speed * 3600);
        $this->assertGreaterThan(0, $raw);
        $this->assertEquals($raw, \BuildFunctions::getBuildingTime($user, [$resource[21] => 0, $resource[15] => 0], 280, $corvette));
    }
}
