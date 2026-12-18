<?php

namespace Risistar\Tests\Unit;

use BuildFunctions;
use ClassAbilities;
use Database;
use ReflectionProperty;
use VarsBuildCache;

/** Check that the game applies the requirements and bonuses loaded from SQL. */
class OfficerBranchesTest extends UnitTestCase
{
    private const EMPEREUR = 615;
    private const HORUS = 616;
    /** @var array<string, mixed> */
    private static array $vars = array();
    /** @var array<string, array<string, array<string, ?string>>> */
    private static array $install = array();
    /** @var array<string, mixed> */
    private array $savedGlobals = array();

    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/Database.class.php';
        require_once self::rootPath() . 'includes/classes/cache/builder/BuildCache.interface.php';
        require_once self::rootPath() . 'includes/classes/cache/builder/VarsBuildCache.class.php';
        require_once self::rootPath() . 'includes/classes/ArrayUtil.class.php';
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/GeneralFunctions.php';

        self::$install = SqlDataReplay::installState((string) file_get_contents(self::rootPath() . 'install/install.sql'));
        self::$vars = array();
    }

    protected function setUp(): void
    {
        if (empty(self::$vars)) {
            self::$vars = $this->buildVarsCache(self::$install);
        }
        foreach (array('resource', 'pricelist', 'reslist', 'requeriments', 'requirementsAny', 'locks') as $name) {
            $this->savedGlobals[$name] = $GLOBALS[$name] ?? null;
        }
        $GLOBALS['resource'] = self::$vars['resource'];
        $GLOBALS['pricelist'] = self::$vars['pricelist'];
        $GLOBALS['reslist'] = self::$vars['reslist'] + array('ressources' => array(901, 902, 903, 911, 921));
        $GLOBALS['requeriments'] = self::$vars['requeriments'];
        $GLOBALS['requirementsAny'] = self::$vars['requirementsAny'];
        $GLOBALS['locks'] = self::$vars['locks'];
    }

    protected function tearDown(): void
    {
        foreach ($this->savedGlobals as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }

    /** The vars cache as VarsBuildCache builds it from the tables of a fresh install. */
    private function buildVarsCache(array $data): array
    {
        $tables = array(
            '%%VARS_REQUIRE%%' => array_values($data['vars_requriements']),
            '%%VARS_LOCK%%' => array_values($data['vars_lock']),
            '%%VARS%%' => array_values($data['vars']),
            '%%VARS_RAPIDFIRE%%' => array_values($data['vars_rapidfire']),
        );
        $db = $this->createMock(Database::class);
        $db->method('nativeQuery')->willReturnCallback(function (string $sql) use ($tables) {
            $this->assertSame(1, preg_match('/^SELECT \* FROM (%%\w+%%);$/', $sql, $match), $sql);
            return $tables[$match[1]];
        });
        $instance = new ReflectionProperty(Database::class, 'instance');
        $instance->setAccessible(true);
        $previous = $instance->getValue();
        $instance->setValue(null, $db);
        try {
            return (new VarsBuildCache())->buildCache();
        } finally {
            $instance->setValue(null, $previous);
        }
    }

    /** Officers an element needs, directly or deeper (requirements that must all be met). */
    private static function officerAncestors(int $id): array
    {
        $found = array();
        $queue = array($id);
        while (!empty($queue)) {
            foreach (self::$vars['requeriments'][array_shift($queue)] ?? array() as $reqId => $level) {
                if ($reqId >= 601 && $reqId <= 618 && !isset($found[$reqId])) {
                    $found[$reqId] = $reqId;
                    $queue[] = $reqId;
                }
            }
        }
        sort($found);
        return $found;
    }

    private static function user(array $levels): array
    {
        $user = array('darkmatter' => PHP_INT_MAX);
        foreach (self::$vars['reslist']['officier'] as $id) {
            $user[self::$vars['resource'][$id]] = $levels[$id] ?? 0;
        }
        return $user;
    }

    public function testTheLastOfficerOfABranchIsReachedThroughTheWholeBranch(): void
    {
        foreach (array(self::EMPEREUR, self::HORUS) as $top) {
            $levels = array();
            foreach (self::officerAncestors($top) as $officer) {
                $levels[$officer] = self::$vars['pricelist'][$officer]['max'];
            }
            $this->assertTrue(BuildFunctions::isTechnologieAccessible(self::user($levels), array(), $top), "$top with its branch maxed");

            // One requirement short is not enough.
            foreach (self::$vars['requeriments'][$top] as $reqId => $level) {
                $short = $levels;
                $short[$reqId] = $level - 1;
                $this->assertFalse(BuildFunctions::isTechnologieAccessible(self::user($short), array(), $top), "$top without $reqId $level");
            }
        }
    }

    public function testEveryBonusColumnKeepsItsElementInTheBonusList(): void
    {
        foreach (self::$vars['pricelist'] as $id => $entry) {
            $hasBonus = false;
            foreach ($entry['bonus'] as $bonus) {
                $hasBonus = $hasBonus || (float) $bonus[0] != 0;
            }
            $this->assertSame($hasBonus, in_array($id, self::$vars['reslist']['bonus']), "$id");
        }
        // Even bonuses that add up to zero.
        $row = self::$install['vars']['615'];
        $row['bonusResource'] = '0.10';
        $row['bonusBuildTime'] = '-0.10';
        foreach (array('bonusPlanets', 'bonusResearchTime') as $column) {
            $row[$column] = '0.00';
        }
        $data = self::$install;
        $data['vars']['615'] = $row;
        $this->assertTrue(in_array(615, $this->buildVarsCache($data)['reslist']['bonus']));
    }

    public function testStepBonusesReachTheFactors(): void
    {
        $max = ClassAbilities::MAX_LEVEL;
        $none = getFactors(self::user(array()));

        $electrician = ClassAbilities::ELECTRICIAN;
        $energy = self::$vars['pricelist'][$electrician];
        $active = getFactors(self::user([$electrician => $energy['max']]));
        $this->assertGreaterThan($none['Energy'], $active['Energy']);
        $this->assertEqualsWithDelta($energy['max'] * $energy['bonus']['Energy'][0], $active['Energy'] - $none['Energy'], 1e-9);

        $architect = getFactors(self::user(array(ClassAbilities::ARCHITECT => $max)));
        $this->assertSame(ClassAbilities::steps($max), (int) round($architect['Planets'] - $none['Planets']));

        $explorer = getFactors(self::user(array(ClassAbilities::EXPLORER => $max)));
        $this->assertSame(ClassAbilities::steps($max), (int) round($explorer['Expedition'] - $none['Expedition']));
        $this->assertGreaterThan($none['MoreFound'], $explorer['MoreFound']);

        // Fantôme: whole espionage levels, like the Espion.
        $ghost = getFactors(self::user(array(ClassAbilities::GHOST => $max)));
        $this->assertSame((float) round($ghost['SpyPower']), (float) $ghost['SpyPower']);
        $this->assertGreaterThan(0, $ghost['SpyPower']);
        $this->assertLessThan(0, $ghost['GateCoolTime']);
    }

    public function testNoBonusPlanetIsLostToThePlanetCap(): void
    {
        $max = function (int $id): float {
            return self::$vars['pricelist'][$id]['bonus']['Planets'][0] * self::$vars['pricelist'][$id]['max'];
        };
        // The best mix: Empereur or Horus (never both), every other officer, the Architecte at its top level.
        $others = 0;
        foreach (array_map('intval', self::$vars['reslist']['officier']) as $id) {
            if ($id !== self::EMPEREUR && $id !== self::HORUS && !ClassAbilities::isAbility($id)) {
                $others += $max($id);
            }
        }
        $best = max($max(self::EMPEREUR), $max(self::HORUS)) + $others + ClassAbilities::steps(ClassAbilities::MAX_LEVEL);

        $config = (string) file_get_contents(self::rootPath() . 'install/install.sql');
        preg_match("/INSERT INTO `%PREFIX%config` \\((.*?)\\) VALUES\\n\\((.*?)\\);/s", $config, $match);
        $columns = array_map(fn ($c) => trim($c, ' `'), explode(',', $match[1]));
        preg_match_all("/\\s*('(?:[^'\\\\]|\\\\.)*'|[^,]+)/", $match[2], $values);
        $cap = (int) trim(array_combine($columns, array_map('trim', $values[1]))['planets_officier']);

        $this->assertGreaterThanOrEqual($best, $cap);
    }
}
