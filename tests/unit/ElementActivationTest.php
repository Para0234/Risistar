<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Configuration › Vaisseaux & Classes: 651 gate toggling, whitelist and diff.
 */
final class ElementActivationTest extends TestCase
{
    private const RESLIST = [
        'fleet'     => [204, 202, 226, 256, 275, 280],
        'defense'   => [402, 401],
        'missile'   => [503, 502],
        'officier'  => [601, 651, 653, 658, 657, 667],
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
        require_once ROOT_PATH . 'includes/classes/StaffRoles.class.php';
        require_once ROOT_PATH . 'includes/classes/ElementActivation.class.php';
    }

    protected function setUp(): void
    {
        $this->savedUser = $GLOBALS['USER'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['USER'] = $this->savedUser;
    }

    private static function row(int $element, int $require, int $level): array
    {
        return ['elementID' => $element, 'requireID' => $require, 'requireLevel' => $level];
    }

    /** Rows of one element, as [requireID, level] pairs in table order. */
    private static function rowsOf(array $rows, int $element): array
    {
        $out = [];
        foreach ($rows as $row) {
            if ((int) $row['elementID'] === $element) {
                $out[] = [(int) $row['requireID'], (int) $row['requireLevel']];
            }
        }
        return $out;
    }

    // ---- Whitelist: 651 is never toggleable ----

    public function testSubmittedAdministratorAndUnknownIdsAreRejected(): void
    {
        $allowed = ElementActivation::allowedIds(self::RESLIST);

        $this->assertSame(
            [202, 401, 653],
            ElementActivation::sanitizeIds(['651', '653', 651, '202', '202', '999', '1', '401', 'abc', '4O1', ['204'], '-204', '1e3'], $allowed)
        );
        $this->assertSame([], ElementActivation::sanitizeIds('202', $allowed));
        $this->assertSame([], ElementActivation::sanitizeIds(null, $allowed));
        // Even a whitelist that wrongly carries 651 never lets it through.
        $this->assertSame([], ElementActivation::sanitizeIds(['651'], [651]));

        // The page lists every group sorted, without the administrator officer.
        $sections = ElementActivation::sectionIds(self::RESLIST);
        $this->assertSame(['fleet', 'defense', 'officier'], array_keys($sections));
        $this->assertSame([202, 204, 226, 256, 275, 280], $sections['fleet']);
        $this->assertSame([401, 402, 502, 503], $sections['defense']);
        $this->assertSame([601, 653, 657, 658, 667], $sections['officier']);
        $this->assertNotContains(651, $allowed);
        $this->assertSame(651, ElementActivation::ADMIN_OFFICER_ID);
    }

    // ---- Toggle plan: only requireID = 651 rows move ----

    public function testEnablingRemovesEveryAdministratorRowAndKeepsOtherPrerequisites(): void
    {
        $rows = [
            self::row(658, 653, 1),
            self::row(658, 651, 1),
            self::row(658, 651, 1), // duplicate: the table has no unique key
            self::row(658, 106, 4),
            self::row(204, 651, 1),
            self::row(204, 21, 1),
        ];

        $after = ElementActivation::simulate($rows, ElementActivation::plan([658], []));

        $this->assertSame([[653, 1], [106, 4]], self::rowsOf($after, 658));
        $this->assertSame([[651, 1], [21, 1]], self::rowsOf($after, 204), 'Other elements stay untouched.');
    }

    public function testDisablingAddsOneAdministratorRowIdempotently(): void
    {
        $rows = [
            self::row(204, 21, 1),
            self::row(204, 115, 1),
            self::row(226, 651, 1),
            self::row(226, 651, 1),
        ];

        $once = ElementActivation::simulate($rows, ElementActivation::plan([], [204, 226]));
        $twice = ElementActivation::simulate($once, ElementActivation::plan([], [204, 226]));

        $this->assertSame([[21, 1], [115, 1], [651, 1]], self::rowsOf($once, 204));
        $this->assertSame([[651, 1]], self::rowsOf($once, 226), 'Duplicates collapse to one row.');
        $this->assertSame(self::rowsOf($once, 204), self::rowsOf($twice, 204));
        $this->assertSame(self::rowsOf($once, 226), self::rowsOf($twice, 226));
        $this->assertCount(count($once), $twice);

        $requirements = ElementActivation::requirementsFromRows($twice);
        $this->assertTrue(ElementActivation::isDisabled($requirements, 204));
        $this->assertSame(1, $requirements[204][651]);
    }

    // ---- State and diff ----

    public function testStatusComesFromAdministratorRequirement(): void
    {
        $requirements = ElementActivation::requirementsFromRows([
            self::row(204, 651, 1),
            self::row(204, 651, 0),
            self::row(202, 651, 0),
            self::row(202, 21, 2),
            self::row(401, 21, 1),
        ]);

        $this->assertSame(1, $requirements[204][651], 'Duplicates keep the highest level.');
        $this->assertTrue(ElementActivation::isDisabled($requirements, 204));
        $this->assertFalse(ElementActivation::isDisabled($requirements, 202), 'Level 0 does not gate.');
        $this->assertFalse(ElementActivation::isDisabled($requirements, 401));
        $this->assertFalse(ElementActivation::isDisabled($requirements, 999));
        $this->assertSame([204], ElementActivation::disabledIds($requirements, [401, 204, 202]));
    }

    public function testDiffSplitsEnabledDisabledAndUnchanged(): void
    {
        $shown = [202, 204, 226, 401, 653, 658];
        $currentlyDisabled = [204, 226, 658];
        $ticked = [202, 204, 658];

        $diff = ElementActivation::diff($shown, $currentlyDisabled, $ticked);

        $this->assertSame([204, 658], $diff['enable']);
        $this->assertSame([401, 653], $diff['disable']);
        $this->assertSame([202, 226], $diff['unchanged']);
    }

    public function testDiffIgnoresIdsThatWereNotOnTheFormAndAdministrator(): void
    {
        // 280 is disabled and not ticked, but was not shown: it must not move.
        $diff = ElementActivation::diff([202, 651], [280, 651], [651]);

        $this->assertSame([], $diff['enable']);
        $this->assertSame([202], $diff['disable']);
        $this->assertSame([], $diff['unchanged']);
        $this->assertSame(['enable' => [], 'disable' => [], 'unchanged' => []], ElementActivation::diff([], [204], [204]));
    }

    public function testBlockedByFindsDisabledPrerequisitesAtAnyDepth(): void
    {
        $requirements = ElementActivation::requirementsFromRows([
            self::row(653, 651, 1),   // class off
            self::row(658, 653, 1),   // ability needs the class
            self::row(700, 658, 1),   // deeper element needs the ability
            self::row(204, 21, 1),
            self::row(21, 31, 1),
            self::row(31, 21, 1),     // loop must not hang
        ]);

        $this->assertSame([653], ElementActivation::blockedBy($requirements, 658));
        $this->assertSame([653], ElementActivation::blockedBy($requirements, 700));
        $this->assertSame([], ElementActivation::blockedBy($requirements, 204));
        $this->assertSame([], ElementActivation::blockedBy($requirements, 653), 'The gate itself is not a blocker.');
        $this->assertSame([653 => 1], ElementActivation::otherRequirements($requirements, 658));
        $this->assertSame([], ElementActivation::otherRequirements($requirements, 653));
    }

    public function testAlternativesBlockOnlyWhenNoneCanBeReached(): void
    {
        $rows = [
            self::row(615, 651, 1),                                   // Empereur off
            self::row(616, 614, 1),                                   // Horus needs the Conquérant
            ['elementID' => 617, 'requireID' => 615, 'requireLevel' => 1, 'anyGroup' => 1],
            ['elementID' => 617, 'requireID' => 616, 'requireLevel' => 1, 'anyGroup' => 1],
        ];
        $requirements = ElementActivation::requirementsFromRows($rows);
        $alternatives = ElementActivation::anyRequirementsFromRows($rows);

        // The alternatives are not requirements that must all be met.
        $this->assertArrayNotHasKey(617, $requirements);
        $this->assertSame([617 => [1 => [615 => 1, 616 => 1]]], $alternatives);

        // Horus still opens it.
        $this->assertSame([], ElementActivation::blockedBy($requirements, 617, $alternatives));

        // Horus out of reach too (its Conquérant off): both block.
        $requirements[614][651] = 1;
        $this->assertSame([614, 615], ElementActivation::blockedBy($requirements, 617, $alternatives));
    }

    // ---- Visible Techtree (vars.techtreeVisible) ----

    public function testVisibleIdsComeFromTheFlagAndNeverIncludeAdministrator(): void
    {
        $rows = [
            ['elementID' => '226', 'techtreeVisible' => '1'],
            ['elementID' => 238, 'techtreeVisible' => 1],
            ['elementID' => 204, 'techtreeVisible' => 0],
            ['elementID' => 651, 'techtreeVisible' => 1],
            ['elementID' => 226, 'techtreeVisible' => 1],
            ['elementID' => 0, 'techtreeVisible' => 1],
        ];

        $this->assertSame([226, 238], ElementActivation::visibleIdsFromRows($rows));
        $this->assertSame([], ElementActivation::visibleIdsFromRows([]));
        $this->assertSame([226, 238, 667], ElementActivation::TECHTREE_VISIBLE_DEFAULT);
    }

    public function testVisibilityDiffOnlyMovesShownIdsAndSkipsAdministrator(): void
    {
        // On the form: 202, 226, 238, 280, 651 (forged). Flagged now: 226, 238, 667 (667 not shown).
        $diff = ElementActivation::visibilityDiff([202, 226, 238, 280, 651], [226, 238, 667, 651], [202, 238, 651, 280, 280]);

        $this->assertSame([202, 280], $diff['show']);
        $this->assertSame([226], $diff['hide'], '667 was not on the form, it keeps its flag; 651 never moves.');
        $this->assertSame(['show' => [], 'hide' => []], ElementActivation::visibilityDiff([226, 238], [226, 238], [226, 238]));
        $this->assertSame(['show' => [], 'hide' => []], ElementActivation::visibilityDiff([], [226], []));
    }

    public function testApplyRollsBackEverythingWhenOneWriteFails(): void
    {
        require_once ROOT_PATH . 'includes/classes/Database.class.php';

        $calls = [];
        $db = $this->createMock(Database::class);
        $db->method('beginTransaction')->willReturnCallback(function () use (&$calls) { $calls[] = 'begin'; return true; });
        $db->method('commit')->willReturnCallback(function () use (&$calls) { $calls[] = 'commit'; return true; });
        $db->method('rollBack')->willReturnCallback(function () use (&$calls) { $calls[] = 'rollback'; return true; });
        $db->method('delete')->willReturnCallback(function () use (&$calls) { $calls[] = 'delete'; return true; });
        $db->method('update')->willThrowException(new Exception('boom'));
        $db->expects($this->never())->method('afterCommit');

        try {
            ElementActivation::apply($db, [204], [], [280], []);
            $this->fail('The failing write must surface.');
        } catch (Exception $e) {
            $this->assertSame('boom', $e->getMessage());
        }
        $this->assertSame(['begin', 'delete', 'rollback'], $calls);
    }

    // ---- Schema: migration 10, vars cache (install.sql and migration 10 agree: MigrationInstallSyncTest) ----

    public function testMigrationSetsTheDefaultsOnlyWhenItAddsTheColumn(): void
    {
        // install/index.php runs each ";\n"-separated chunk on the same connection.
        $sql = (string) file_get_contents(ROOT_PATH . 'install/migrations/migration_10.sql');
        $queries = array_values(array_filter(array_map(function ($q) {
            return trim((string) preg_replace('/^--[^\n]*\n?/m', '', $q));
        }, explode(";\n", $sql))));
        $find = function (string $pattern) use ($queries): array {
            return array_keys(array_filter($queries, function ($q) use ($pattern) {
                return preg_match($pattern, $q) === 1;
            }));
        };

        $updates = $find('/^UPDATE `%PREFIX%vars` SET `techtreeVisible` /');
        $this->assertCount(1, $updates);
        $this->assertSame(1, preg_match('/ AND (@\w+) = 1$/', $queries[$updates[0]], $flag), 'A second run never overwrites the admin choices.');
        $guards = $find('/^SET ' . preg_quote($flag[1], '/') . ' := \(SELECT COUNT\(\*\) = 0\s+FROM information_schema\.COLUMNS/');
        $executes = $find('/^EXECUTE techtree_visible_stmt$/');
        $this->assertCount(1, $guards);
        $this->assertCount(1, $executes);
        // The flag is read before the ALTER runs, and the defaults are written after it.
        $this->assertLessThan($executes[0], $guards[0]);
        $this->assertLessThan($updates[0], $executes[0]);
    }
}
