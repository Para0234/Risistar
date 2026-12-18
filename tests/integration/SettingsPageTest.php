<?php

namespace Risistar\Tests\Integration;

use PlayerUtil;
use ShowSettingsPage;

/**
 * Integration tests for the settings page.
 */
class SettingsPageTest extends GamePageTestCase
{
    private const PASSWORD = 'mot-de-passe-é';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowSettingsPage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['USER']['password'] = PlayerUtil::cryptPassword(self::PASSWORD);
    }

    public function testNewShipyardOrderBlocksVacationBeforeProductionStarts(): void
    {
        $GLOBALS['PLANET']['b_hangar'] = 0;
        $GLOBALS['PLANET']['b_hangar_id'] = serialize([[202, 1]]);

        $this->sendSettings(['vacation' => 1]);

        $this->assertSame(0, (int) $this->savedUser()['urlaubs_modus']);
    }

    public function testInvalidSortOptionsAreSavedAsZero(): void
    {
        foreach ([-1, 3, 999] as $value) {
            $this->sendSettings(['planetSort' => $value, 'planetOrder' => $value]);

            $saved = $this->savedUser();
            $this->assertSame(0, (int) $saved['planet_sort'], "planetSort $value");
            $this->assertSame(0, (int) $saved['planet_sort_order'], "planetOrder $value");
        }

        // Every supported sort option is kept.
        foreach ([0, 1, 2] as $sort) {
            foreach ([0, 1] as $order) {
                $this->sendSettings(['planetSort' => $sort, 'planetOrder' => $order]);
                $saved = $this->savedUser();
                $this->assertSame($sort, (int) $saved['planet_sort']);
                $this->assertSame($order, (int) $saved['planet_sort_order']);
            }
        }
    }

    public function testInvalidSavedSortStillLoadsPlanets(): void
    {
        $user = $this->savedUser();
        $user['planet_sort'] = 0;
        $user['planet_sort_order'] = 0;
        $expected = getPlanets($user);

        $user['planet_sort'] = 3;
        $user['planet_sort_order'] = 3;

        $this->assertSame($expected, getPlanets($user));
    }

    public function testDeletionNeedsTheCurrentPassword(): void
    {
        foreach ([0, 1] as $vacation) {
            foreach (['', 'wrong-password'] as $password) {
                $this->setDeletion($vacation, 0);

                $this->sendSettings(['delete' => 1, 'password' => $password]);

                $this->assertSame(0, $this->savedDeletion(), "vacation $vacation, password '$password'");
            }
        }
    }

    public function testCorrectPasswordSchedulesTheDeletion(): void
    {
        foreach ([0, 1] as $vacation) {
            $this->setDeletion($vacation, 0);

            $this->sendSettings(['delete' => 1, 'password' => self::PASSWORD]);

            $this->assertSame(TIMESTAMP, $this->savedDeletion(), "vacation $vacation");
        }
    }

    public function testCancellingTheDeletionDoesNotNeedThePassword(): void
    {
        foreach ([0, 1] as $vacation) {
            $this->setDeletion($vacation, TIMESTAMP);

            $this->sendSettings(['delete' => 0]);

            $this->assertSame(0, $this->savedDeletion(), "vacation $vacation");
        }
    }

    public function testNewPasswordWithAccentsCanBeUsedToLogIn(): void
    {
        $GLOBALS['USER']['password'] = PlayerUtil::cryptPassword('ancien-mot-de-passe');

        $this->sendSettings([
            'password' => 'ancien-mot-de-passe',
            'newpassword' => 'étoile-à-noël',
            'newpassword2' => 'étoile-à-noël',
        ]);

        $this->assertTrue(password_verify('étoile-à-noël', $this->savedUser()['password']));

        // The current password may hold accents too.
        $GLOBALS['USER']['password'] = PlayerUtil::cryptPassword(self::PASSWORD);
        $this->sendSettings(['password' => self::PASSWORD, 'newpassword' => 'nouveau', 'newpassword2' => 'nouveau']);
        $this->assertTrue(password_verify('nouveau', $this->savedUser()['password']));
    }

    private function setDeletion(int $vacation, int $scheduled): void
    {
        $GLOBALS['USER']['urlaubs_modus'] = $vacation;
        $GLOBALS['USER']['db_deaktjava'] = $scheduled;
        self::$db->update('UPDATE %%USERS%% SET db_deaktjava = :scheduled WHERE id = :id;',
            [':scheduled' => $scheduled, ':id' => $GLOBALS['USER']['id']]);
    }

    public function testClassicCombatReportChoiceIsSavedAndShown(): void
    {
        $this->sendSettings(['combatReportClassic' => 1]);
        $this->assertSame(1, (int) $this->savedUser()['combatReportClassic']);
        $this->sendSettings([]);
        $this->assertSame(0, (int) $this->savedUser()['combatReportClassic'], 'an unticked box turns it off');

        foreach ([1, 0] as $classic) {
            $GLOBALS['USER']['combatReportClassic'] = $classic;
            $this->assigned = [];
            $this->callPage($this->page(ShowSettingsPage::class), 'show');
            $this->assertSame($classic, (int) $this->assigned['combatReportClassic']);
        }
    }

    private function sendSettings(array $request): void
    {
        $GLOBALS['_REQUEST'] = $request + ['timezone' => $GLOBALS['USER']['timezone']];
        $this->callPage($this->page(ShowSettingsPage::class), 'send');
    }

    private function savedDeletion(): int
    {
        return (int) $this->savedUser()['db_deaktjava'];
    }

    private function savedUser(): array
    {
        return self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $GLOBALS['USER']['id']]);
    }
}
