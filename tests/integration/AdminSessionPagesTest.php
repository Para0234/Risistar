<?php

namespace Risistar\Tests\Integration;

use Exception;
use PlayerUtil;
use ReflectionClass;
use Session;

/**
 * Who may open the procedural admin pages: players are turned away from login and logout, moderators from database
 * backups and staff roles, all with the same permission error. Staff open the admin session with their own password.
 */
class AdminSessionPagesTest extends GamePageTestCase
{
    /** Each page is loaded once per process: its function is declared when the file is read. */
    private function refuse(int $authlevel, string $page): void
    {
        $this->assertFalse(function_exists($page), "$page was already loaded by another test of this process.");
        // The page reads $USER in the scope that includes it.
        global $USER;
        $USER['authlevel'] = $authlevel;
        try {
            include self::rootPath() . "includes/pages/adm/$page.php";
            $this->fail("$page let authlevel $authlevel in.");
        } catch (Exception $e) {
            $this->assertSame(Exception::class, get_class($e));
            $this->assertSame('Permission error!', $e->getMessage());
        }
    }

    public function testLogoutPageRefusesAPlayer(): void
    {
        $this->refuse(AUTH_USR, 'ShowLogoutPage');
    }

    public function testLoginPageRefusesAPlayer(): void
    {
        $this->refuse(AUTH_USR, 'ShowLoginPage');
    }

    public function testDumpPageRefusesAModerator(): void
    {
        $this->refuse(AUTH_MOD, 'ShowDumpPage');
    }

    public function testRolesPageRefusesAModerator(): void
    {
        $this->refuse(AUTH_MOD, 'ShowRightsPage');
    }

    public function testAWrongAdminPasswordShowsAnErrorAndOpensNothing(): void
    {
        global $USER;
        $USER['authlevel'] = AUTH_ADM;
        if (!function_exists('adminLoginAttempt')) {
            require_once self::rootPath() . 'includes/pages/adm/ShowLoginPage.php';
        }
        $GLOBALS['LNG']->includeData(['ADMIN']);
        $user = ['password' => PlayerUtil::cryptPassword('mot-de-passe')] + $USER;
        $session = (new ReflectionClass(Session::class))->newInstanceWithoutConstructor();
        $session->adminAccess = 0;

        foreach (['', 'mot-de-pass', 'MOT-DE-PASSE'] as $wrong) {
            $this->assertSame($GLOBALS['LNG']['adm_bad_password'], adminLoginAttempt($session, $user, $wrong), $wrong);
            $this->assertSame(0, $session->adminAccess);
        }
        $this->assertSame('', adminLoginAttempt($session, $user, 'mot-de-passe'));
        $this->assertSame(1, $session->adminAccess);
    }
}
