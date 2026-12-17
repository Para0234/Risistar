<?php

namespace Risistar\Tests\Integration;

use CleanerCronjob;
use Config;

/**
 * Which accounts the nightly cleanup deletes, and the permanent e-mail it settles.
 */
class CleanerAccountsTest extends GamePageTestCase
{
    protected const PLAYERS = 6;

    private const DAY = 86400;

    private array $ids = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . "includes/classes/cronjob/CleanerCronjob.class.php";
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Every player active, nobody asked for deletion: each test then sets only what it checks.
        self::$db->update("UPDATE %%USERS%% SET db_deaktjava = 0, onlinetime = :now, urlaubs_modus = 0, setmail = 0;", [":now" => TIMESTAMP]);
        $this->ids = array_map("intval", array_column($this->players(6), "id"));
    }

    public function testAskedDeletionGoesAfterTheSetDaysAndNeverForStaffOrNpc(): void
    {
        [$asked15, $asked13, $staff, $corsair] = $this->ids;
        $this->set($asked15, ["db_deaktjava" => TIMESTAMP - 15 * self::DAY]);
        $this->set($asked13, ["db_deaktjava" => TIMESTAMP - 13 * self::DAY]);
        $this->set($staff, ["db_deaktjava" => TIMESTAMP - 30 * self::DAY, "authlevel" => 3]);
        $this->set($corsair, ["db_deaktjava" => TIMESTAMP - 30 * self::DAY, "is_corsair" => 1]);

        $this->assertSame([$asked15], CleanerCronjob::accountsToDelete(self::$db, TIMESTAMP, 14, 0));
        $this->assertSame([], CleanerCronjob::accountsToDelete(self::$db, TIMESTAMP, 0, 0));
    }

    public function testInactiveAccountsOnlyGoWhenTurnedOnAndNotInVacation(): void
    {
        [$away, $vacation, $lair] = $this->ids;
        $this->set($away, ["onlinetime" => TIMESTAMP - 300 * self::DAY]);
        $this->set($vacation, ["onlinetime" => TIMESTAMP - 300 * self::DAY, "urlaubs_modus" => 1]);
        $this->set($lair, ["onlinetime" => TIMESTAMP - 300 * self::DAY, "is_corsair" => 1]);

        $this->assertSame([], CleanerCronjob::accountsToDelete(self::$db, TIMESTAMP, 14, 0));
        $this->assertSame([$away], CleanerCronjob::accountsToDelete(self::$db, TIMESTAMP, 14, 200));
    }

    public function testNightlyRunDeletesTheAccountSettlesTheEmailAndKeepsTheCounts(): void
    {
        [$asked, $changedMail, $recentMail] = $this->ids;
        $config = Config::get(ROOT_UNI);
        $before = [(int) $config->del_user_manually, (int) $config->del_user_automatic, (int) $config->del_oldstuff];
        $config->del_user_manually = 14;
        $config->del_user_automatic = 0;
        $config->del_oldstuff = 0;
        $this->set($asked, ["db_deaktjava" => TIMESTAMP - 20 * self::DAY]);
        $this->set($changedMail, ["email" => "new-mail@example.invalid", "setmail" => TIMESTAMP - 60]);
        $this->set($recentMail, ["email" => "recent-mail@example.invalid", "setmail" => TIMESTAMP + 3 * self::DAY]);

        // ClearCache() empties cache/templates/, which the templates create on a server.
        if (!is_dir(self::rootPath() . "cache/templates")) {
            mkdir(self::rootPath() . "cache/templates", 0777, true);
        }
        $log = tempnam(sys_get_temp_dir(), "cleaner");
        $savedLog = ini_set("error_log", $log);
        try {
            (new CleanerCronjob())->run();

            $this->assertEmpty(self::$db->selectSingle("SELECT id FROM %%USERS%% WHERE id = :id;", [":id" => $asked]));
            $this->assertSame([], self::$db->select("SELECT id FROM %%PLANETS%% WHERE id_owner = :id;", [":id" => $asked]));
            $this->assertSame("new-mail@example.invalid", $this->field($changedMail, "email_2"));
            $this->assertNotSame("recent-mail@example.invalid", $this->field($recentMail, "email_2"));
            $this->assertSame(1, json_decode((string) $config->cleaner_last_run, true)["accounts"] ?? null);
        } finally {
            ini_set("error_log", $savedLog);
            unlink($log);
            [$config->del_user_manually, $config->del_user_automatic, $config->del_oldstuff] = $before;
            $config->cleaner_last_run = "";
        }
    }

    private function set(int $id, array $values): void
    {
        $sets = [];
        $params = [":id" => $id];
        foreach ($values as $column => $value) {
            $sets[] = "`$column` = :$column";
            $params[":$column"] = $value;
        }
        self::$db->update("UPDATE %%USERS%% SET " . implode(", ", $sets) . " WHERE id = :id;", $params);
    }

    private function field(int $id, string $column): string
    {
        return (string) self::$db->selectSingle("SELECT `$column` FROM %%USERS%% WHERE id = :id;", [":id" => $id], $column);
    }
}
