<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Staff roles: Joueur (0) / Modérateur (1) / Administrateur (3), legacy Opérateur (2) = Modérateur.
 */
final class StaffRolesTest extends TestCase
{
    private const MODERATOR_PAGES = [
        'ShowOverviewPage', 'ShowSearchPage', 'ShowAccountDataPage', 'ShowAccountEditorPage',
        'ShowBanPage', 'ShowMultiIPPage', 'ShowFlyingFleetPage',
        'ShowMessageListPage', 'ShowSupportPage', 'ShowTelemetryPage', 'ShowLogPage',
        'ShowLairsPage', 'ShowCorsairPage', 'ShowExpeditionsPage', 'ShowExpeditionStatsPage', 'ShowNewsPage', 'ShowSendMessagesPage',
        'ShowChatConfigPage', 'ShowClearCachePage', 'ShowStatUpdatePage', 'ShowCombatEnginePage', 'ShowActivationPage', 'ShowActivityPage',
    ];

    private const ADMIN_ONLY_PAGES = [
        'ShowInformationPage', 'ShowConfigBasicPage', 'ShowConfigUniPage', 'ShowModulePage',
        'ShowStatsPage', 'ShowCronjobPage', 'ShowUniversePage',
        'ShowCreatorPage', 'ShowRightsPage', 'ShowDumpPage', 'ShowResetPage',
        'ShowQuickEditorPage', 'ShowPostMailPage', 'ShowActivePage',
    ];

    /** @var mixed */
    private $savedUser;

    public static function setUpBeforeClass(): void
    {
        if (!defined('ROOT_PATH')) {
            define('ROOT_PATH', dirname(__DIR__, 2) . '/');
        }
        require_once ROOT_PATH . 'includes/constants.php';
        require_once ROOT_PATH . 'includes/GeneralFunctions.php';
    }

    protected function setUp(): void
    {
        $this->savedUser = $GLOBALS['USER'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['USER'] = $this->savedUser;
    }

    public function testNormalizeMapsLegacyOperatorToModerator(): void
    {
        $this->assertSame(AUTH_USR, StaffRoles::normalize(AUTH_USR));
        $this->assertSame(AUTH_MOD, StaffRoles::normalize(AUTH_MOD));
        $this->assertSame(AUTH_MOD, StaffRoles::normalize(AUTH_OPS));
        $this->assertSame(AUTH_ADM, StaffRoles::normalize(AUTH_ADM));
        $this->assertSame(AUTH_USR, StaffRoles::normalize(-4));
        $this->assertSame(AUTH_ADM, StaffRoles::normalize(7));
    }

    public function testRolePredicates(): void
    {
        $this->assertFalse(StaffRoles::isStaff(AUTH_USR));
        $this->assertFalse(StaffRoles::isModerator(AUTH_USR));
        $this->assertFalse(StaffRoles::isAdmin(AUTH_USR));

        foreach ([AUTH_MOD, AUTH_OPS] as $level) {
            $this->assertTrue(StaffRoles::isStaff($level));
            $this->assertTrue(StaffRoles::isModerator($level));
            $this->assertFalse(StaffRoles::isAdmin($level));
        }

        $this->assertTrue(StaffRoles::isStaff(AUTH_ADM));
        $this->assertFalse(StaffRoles::isModerator(AUTH_ADM));
        $this->assertTrue(StaffRoles::isAdmin(AUTH_ADM));
    }

    public function testOnlyThreeRolesCanBeAssigned(): void
    {
        $this->assertSame([AUTH_USR, AUTH_MOD, AUTH_ADM], StaffRoles::ASSIGNABLE);
        $this->assertTrue(StaffRoles::isAssignable(0));
        $this->assertTrue(StaffRoles::isAssignable(1));
        $this->assertTrue(StaffRoles::isAssignable(3));
        $this->assertFalse(StaffRoles::isAssignable(2));
        $this->assertFalse(StaffRoles::isAssignable(7));
        $this->assertFalse(StaffRoles::isAssignable(-1));
    }

    /** Every page routed in admin.php must have a role decision, so a new page is never open by accident. */
    public function testEveryRoutedAdminPageIsClassified(): void
    {
        $router = (string) file_get_contents(ROOT_PATH . 'admin.php');
        preg_match_all("#includes/pages/adm/(Show\\w+)\\.php#", $router, $m);
        $routed = array_unique($m[1]);
        $this->assertNotEmpty($routed);

        $known = array_merge(StaffRoles::STAFF_PAGES, StaffRoles::MODERATOR_PAGES, StaffRoles::ADMIN_PAGES);
        foreach ($routed as $page) {
            $this->assertContains($page, $known, "$page is routed but has no role decision");
        }
    }

    public function testModeratorPageListMatchesTheAgreedMatrix(): void
    {
        $this->assertEqualsCanonicalizing(self::MODERATOR_PAGES, StaffRoles::MODERATOR_PAGES);
        $this->assertEmpty(array_intersect(StaffRoles::MODERATOR_PAGES, StaffRoles::ADMIN_PAGES));
    }

    public function testPlayerHasNoAdminPage(): void
    {
        $this->assertSame([], StaffRoles::allowedPages(AUTH_USR));
        foreach (array_merge(self::MODERATOR_PAGES, self::ADMIN_ONLY_PAGES, ['ShowLogoutPage']) as $page) {
            $this->assertFalse(StaffRoles::canAccessPage(AUTH_USR, $page), $page);
        }
    }

    public function testModeratorAndLegacyOperatorGetModeratorPagesOnly(): void
    {
        foreach ([AUTH_MOD, AUTH_OPS] as $level) {
            foreach (self::MODERATOR_PAGES as $page) {
                $this->assertTrue(StaffRoles::canAccessPage($level, $page), "level $level should open $page");
            }
            foreach (self::ADMIN_ONLY_PAGES as $page) {
                $this->assertFalse(StaffRoles::canAccessPage($level, $page), "level $level must not open $page");
            }
            $this->assertFalse(StaffRoles::canAccessPage($level, 'ShowSomethingNew'));
            $this->assertTrue(StaffRoles::canAccessPage($level, 'ShowLogoutPage'));
            $this->assertTrue(StaffRoles::canAccessPage($level, 'ShowAutoCompletePage'));
        }
        $this->assertSame(StaffRoles::allowedPages(AUTH_MOD), StaffRoles::allowedPages(AUTH_OPS));
    }

    public function testAdministratorGetsEverything(): void
    {
        foreach (array_merge(self::MODERATOR_PAGES, self::ADMIN_ONLY_PAGES) as $page) {
            $this->assertTrue(StaffRoles::canAccessPage(AUTH_ADM, $page), $page);
            $this->assertContains($page, StaffRoles::allowedPages(AUTH_ADM));
        }
    }

    public function testAllowedToDelegatesToTheRoleAndIgnoresLegacyRights(): void
    {
        $allRights = array_fill_keys(self::ADMIN_ONLY_PAGES, 1);

        $GLOBALS['USER'] = ['authlevel' => AUTH_USR, 'rights' => $allRights];
        $this->assertFalse(allowedTo('ShowRightsPage'), 'legacy rights must not open pages for a player');
        $this->assertFalse(allowedTo('ShowSearchPage'));

        $GLOBALS['USER'] = ['authlevel' => AUTH_MOD, 'rights' => $allRights];
        $this->assertTrue(allowedTo('ShowAccountEditorPage'));
        $this->assertFalse(allowedTo('ShowGiveawayPage'), 'gifts change accounts');
        $this->assertFalse(allowedTo('ShowActivePage'), 'activating a sign-up creates an account');
        $this->assertTrue(allowedTo('ShowBanPage'));
        $this->assertTrue(allowedTo('ShowLairsPage'), 'lair settings are not critical');
        foreach (['ShowRightsPage', 'ShowConfigBasicPage', 'ShowConfigUniPage', 'ShowDumpPage', 'ShowResetPage', 'ShowCreatorPage'] as $page) {
            $this->assertFalse(allowedTo($page), "moderator must not open $page even with legacy rights");
        }

        $GLOBALS['USER'] = ['authlevel' => AUTH_OPS, 'rights' => false];
        $this->assertTrue(allowedTo('ShowSearchPage'), 'legacy operator behaves as a moderator');
        $this->assertFalse(allowedTo('ShowRightsPage'));

        $GLOBALS['USER'] = ['authlevel' => AUTH_MOD];
        $this->assertTrue(allowedTo('ShowSupportPage'), 'no rights column needed any more');

        $GLOBALS['USER'] = ['authlevel' => (string) AUTH_ADM, 'rights' => null];
        $this->assertTrue(allowedTo('ShowRightsPage'), 'DB values are strings');
        $this->assertTrue(allowedTo('ShowDumpPage'));
    }

    public function testBanTargets(): void
    {
        $this->assertTrue(StaffRoles::canBanTarget(AUTH_MOD, AUTH_USR));
        $this->assertFalse(StaffRoles::canBanTarget(AUTH_MOD, AUTH_MOD));
        $this->assertFalse(StaffRoles::canBanTarget(AUTH_MOD, AUTH_OPS));
        $this->assertFalse(StaffRoles::canBanTarget(AUTH_MOD, AUTH_ADM));
        $this->assertFalse(StaffRoles::canBanTarget(AUTH_OPS, AUTH_ADM));
        $this->assertTrue(StaffRoles::canBanTarget(AUTH_ADM, AUTH_MOD));
        $this->assertTrue(StaffRoles::canBanTarget(AUTH_ADM, AUTH_ADM));
        $this->assertFalse(StaffRoles::canBanTarget(AUTH_USR, AUTH_USR));
    }
}
