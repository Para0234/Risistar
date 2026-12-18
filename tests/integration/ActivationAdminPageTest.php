<?php

namespace Risistar\Tests\Integration;

use Cache;
use Database_BC;
use ElementActivation;
use Exception;
use Language;
use ReflectionClass;
use ReflectionProperty;
use Session;
use Universe;

/**
 * The Activation admin page (Configuration › Vaisseaux & Classes) against the real schema: who may open it,
 * what a save writes to the vars tables, the vars cache and the admin log, and what it never touches.
 *
 * A save commits, as on the server, so that the vars cache is rebuilt; every test puts the elements back.
 */
class ActivationAdminPageTest extends IntegrationTestCase
{
    private array $globals = [];
    private $previousSession = null;
    private $previousUniverse = null;
    private int $lastLogId = 0;
    /** [elementId, was disabled, was visible] to put back after the test */
    private array $restore = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (self::$db === null) {
            return;
        }
        require_once self::rootPath() . 'includes/classes/class.Log.php';
        require_once self::rootPath() . 'includes/pages/adm/ShowActivationPage.php';
    }

    protected function setUp(): void
    {
        $this->requireDatabase();
        foreach (['USER', 'LNG', 'DATABASE', '_REQUEST', '_POST', '_GET'] as $name) {
            $this->globals[$name] = $GLOBALS[$name] ?? null;
        }
        $this->globals['method'] = $_SERVER['REQUEST_METHOD'] ?? null;
        $GLOBALS['LNG'] = new Language('fr');
        $GLOBALS['LNG']->includeData(['L18N', 'INGAME', 'TECH', 'ADMIN', 'CUSTOM']);
        $GLOBALS['USER'] = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = 1;');
        $GLOBALS['USER']['authlevel'] = AUTH_ADM;
        $GLOBALS['DATABASE'] = new Database_BC();
        $GLOBALS['_REQUEST'] = $GLOBALS['_POST'] = $GLOBALS['_GET'] = [];

        // The admin log names the staff member of the session.
        $session = new ReflectionProperty(Session::class, 'obj');
        $this->previousSession = $session->getValue();
        $admin = (new ReflectionClass(Session::class))->newInstanceWithoutConstructor();
        $admin->userId = 1;
        $session->setValue(null, $admin);
        $universe = new ReflectionProperty(Universe::class, 'emulatedUniverse');
        $this->previousUniverse = $universe->getValue();
        $universe->setValue(null, 1);

        $this->lastLogId = (int) self::$db->selectSingle('SELECT COALESCE(MAX(id), 0) AS id FROM %%LOG%%;', [], 'id');
    }

    protected function tearDown(): void
    {
        if (self::$db !== null) {
            foreach ($this->restore as [$id, $disabled, $visible]) {
                ElementActivation::apply(self::$db, $disabled ? [] : [$id], $disabled ? [$id] : [], $visible ? [$id] : [], $visible ? [] : [$id]);
            }
            self::$db->delete('DELETE FROM %%LOG%% WHERE id > :id;', [':id' => $this->lastLogId]);
        }
        $this->restore = [];
        (new ReflectionProperty(Session::class, 'obj'))->setValue(null, $this->previousSession);
        (new ReflectionProperty(Universe::class, 'emulatedUniverse'))->setValue(null, $this->previousUniverse);
        foreach (['USER', 'LNG', 'DATABASE', '_REQUEST', '_POST', '_GET'] as $name) {
            if ($this->globals[$name] === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $this->globals[$name];
            }
        }
        if ($this->globals['method'] === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->globals['method'];
        }
    }

    private function disabled(int $id): bool
    {
        return ElementActivation::isDisabled(ElementActivation::loadRequirements(self::$db), $id);
    }

    private function visible(int $id): bool
    {
        return in_array($id, ElementActivation::loadTechtreeVisible(self::$db), true);
    }

    /** A ship of the page, enabled and hidden from the techtree, put back after the test. */
    private function ship(): int
    {
        global $reslist;
        foreach (ElementActivation::sectionIds($reslist)['fleet'] as $id) {
            if (!$this->disabled($id) && !$this->visible($id)) {
                $this->restore[] = [$id, false, false];
                return $id;
            }
        }
        $this->fail('No enabled ship hidden from the techtree in the test database.');
    }

    /** The form as the page posts it: every listed element, the ticked boxes. */
    private function post(array $shown, array $enabled, array $visible): array
    {
        global $reslist;
        $_REQUEST = $_POST = ['shown' => $shown, 'enabled' => $enabled, 'visible' => $visible];
        return activationHandlePost(self::$db, ElementActivation::allowedIds($reslist));
    }

    private function vars(): array
    {
        return Cache::get()->getData('vars');
    }

    public function testSettingsLogRedactsBothSnapshotsAndLegacyValues(): void
    {
        $before = ['smtp_pass' => 'dummy-A', 'capprivate' => 'dummy-B', 'stat' => 1];
        $after = ['smtp_pass' => 'dummy-C', 'capprivate' => 'dummy-D', 'stat' => 2];
        \Log::settings($before, $after);
        $entries = $this->logEntries();
        $this->assertCount(1, $entries);
        $this->assertStringNotContainsString('dummy-', $entries[0]['data']);
        $snapshots = unserialize($entries[0]['data'], ['allowed_classes' => false]);
        foreach ([$before, $after] as $i => $legacy) {
            $this->assertSame($legacy['stat'], $snapshots[$i]['stat']);
            $this->assertSame(\Log::redact($legacy), $snapshots[$i]);
        }
    }

    private function logEntries(): array
    {
        return self::$db->select('SELECT mode, admin, target, data FROM %%LOG%% WHERE id > :id ORDER BY id;', [':id' => $this->lastLogId]);
    }

    public function testPlayersCannotOpenThePageAndTheStaffGradeChangesNothing(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $GLOBALS['USER']['authlevel'] = AUTH_USR;
        try {
            ShowActivationPage();
            $this->fail('A player opened the page.');
        } catch (Exception $e) {
            $this->assertSame('Permission error!', $e->getMessage());
        }

        $id = $this->ship();
        $GLOBALS['USER']['authlevel'] = AUTH_MOD;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_REQUEST = $_POST = ['sid' => session_id(), 'shown' => [$id], 'enabled' => [], 'visible' => [$id]];
        try {
            ShowActivationPage();
            $this->fail('The Staff grade saved the page.');
        } catch (Exception $e) {
            $this->assertSame('Permission error!', $e->getMessage());
        }
        $this->assertFalse($this->disabled($id));
        $this->assertFalse($this->visible($id));
        $this->assertSame([], $this->logEntries());
    }

    public function testAPostWithAForgedSessionIdIsRefused(): void
    {
        $id = $this->ship();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_REQUEST = $_POST = ['sid' => 'forged-' . session_id(), 'shown' => [$id], 'enabled' => [], 'visible' => [$id]];
        try {
            ShowActivationPage();
            $this->fail('A forged session id was accepted.');
        } catch (Exception $e) {
            $this->assertSame('Permission error!', $e->getMessage());
        }
        $this->assertFalse($this->disabled($id));
        $this->assertFalse($this->visible($id));
        $this->assertSame([], $this->logEntries());
    }

    public function testDisablingAndEnablingAShipChangesTheTablesTheCacheAndTheLog(): void
    {
        $id = $this->ship();
        $LNG = $GLOBALS['LNG'];

        [$message, $error, $changes] = $this->post([$id], [], []);
        $this->assertSame(['', sprintf($LNG['ea_saved'], 0, 1, 0, 0)], [$error, $message]);
        $this->assertSame([$id], $changes['disable']);
        $this->assertTrue($this->disabled($id));
        $this->assertArrayHasKey(ElementActivation::ADMIN_OFFICER_ID, $this->vars()['requeriments'][$id] ?? []);
        $log = $this->logEntries();
        $this->assertCount(1, $log);
        $this->assertEquals([3, 1, ElementActivation::LOG_TARGET], [$log[0]['mode'], $log[0]['admin'], $log[0]['target']]);
        [$old, $new] = unserialize($log[0]['data']);
        $this->assertSame([$LNG['ea_status_on'], $LNG['ea_status_off']], [$old[$id], $new[$id]]);

        [$message, $error] = $this->post([$id], [$id], []);
        $this->assertSame(['', sprintf($LNG['ea_saved'], 1, 0, 0, 0)], [$error, $message]);
        $this->assertFalse($this->disabled($id));
        $this->assertArrayNotHasKey(ElementActivation::ADMIN_OFFICER_ID, $this->vars()['requeriments'][$id] ?? []);
        $this->assertCount(2, $this->logEntries());
    }

    public function testVisibleTechtreeChangesTheFlagAndTheCache(): void
    {
        $id = $this->ship();
        $LNG = $GLOBALS['LNG'];

        [$message, $error] = $this->post([$id], [$id], [$id]);
        $this->assertSame(['', sprintf($LNG['ea_saved'], 0, 0, 1, 0)], [$error, $message]);
        $this->assertTrue($this->visible($id));
        $this->assertFalse($this->disabled($id));
        $this->assertTrue($this->vars()['pricelist'][$id]['techtreeVisible']);
        [$old, $new] = unserialize($this->logEntries()[0]['data']);
        $this->assertSame([$LNG['ea_log_hidden'], $LNG['ea_log_visible']], [$old[$id], $new[$id]]);

        $this->post([$id], [$id], []);
        $this->assertFalse($this->visible($id));
        $this->assertFalse($this->vars()['pricelist'][$id]['techtreeVisible']);
    }

    public function testTheAdministratorOfficerIsNeverChanged(): void
    {
        $admin = ElementActivation::ADMIN_OFFICER_ID;
        $sql = 'SELECT * FROM %%VARS_REQUIRE%% WHERE elementID = :element OR requireID = :required ORDER BY elementID, requireID;';
        $requirements = self::$db->select($sql, [':element' => $admin, ':required' => $admin]);
        $flag = self::$db->selectSingle('SELECT techtreeVisible FROM %%VARS%% WHERE elementID = :id;', [':id' => $admin], 'techtreeVisible');

        foreach ([[[$admin], [], [$admin]], [[$admin], [$admin], []]] as [$shown, $enabled, $visible]) {
            [$message, $error, $changes] = $this->post($shown, $enabled, $visible);
            $this->assertSame([$GLOBALS['LNG']['ea_no_change'], ''], [$message, $error]);
            $this->assertSame([[], [], [], []], array_values($changes));
        }
        $this->assertSame($requirements, self::$db->select($sql, [':element' => $admin, ':required' => $admin]));
        $this->assertSame($flag, self::$db->selectSingle('SELECT techtreeVisible FROM %%VARS%% WHERE elementID = :id;', [':id' => $admin], 'techtreeVisible'));
        $this->assertSame([], $this->logEntries());
    }
}
