<?php

namespace Risistar\Tests\Integration;

use Database;
use PHPUnit\Framework\TestCase;

/**
 * Base class for PHPUnit tests that use the isolated database (2moons_test).
 */
abstract class IntegrationTestCase extends TestCase
{
    protected static ?Database $db = null;
    protected static ?string $bootstrapError = null;

    protected static function rootPath(): string
    {
        if (!defined('ROOT_PATH')) {
            define('ROOT_PATH', dirname(__DIR__, 2) . '/');
        }

        return ROOT_PATH;
    }

    public static function setUpBeforeClass(): void
    {
        if (!defined('MODE')) {
            define('MODE', 'TEST');
        }
        if (!defined('DATABASE_VERSION')) {
            define('DATABASE_VERSION', 'OLD');
        }

        $probeError = self::probeDatabase();
        if ($probeError !== null) {
            self::$bootstrapError = $probeError;
            self::$db = null;
            return;
        }

        self::guardAgainstSilentExit(true);
        try {
            require_once self::rootPath() . 'includes/common.php';
            require_once self::rootPath() . 'includes/vars.php';
            self::ensureGameGlobals();

            self::$db = Database::get();
            self::guardAgainstSilentExit(false);
        } catch (\Throwable $e) {
            self::guardAgainstSilentExit(false);
            self::$bootstrapError = $e->getMessage();
            self::$db = null;
        }
    }

    /**
     * Check the test database before includes/common.php.
     *
     * common.php answers an unreachable database or a schema that is behind
     * DB_VERSION_REQUIRED with HTTP::redirectTo(), which exit()s. Under PHPUnit
     * that ended the process with status 0. Fail here so the suite can skip
     * or fail with the reason instead.
     *
     * @return string|null Error message, or null when the database looks usable.
     */
    private static function probeDatabase(): ?string
    {
        $root = self::rootPath();

        if (!is_file($root . 'includes/config.php') || filesize($root . 'includes/config.php') === 0) {
            return 'includes/config.php is missing or empty (includes/common.php would redirect to the installer)';
        }

        $configFile = defined('DATABASE_CONFIG_FILE') ? DATABASE_CONFIG_FILE : $root . 'includes/config.php';
        $database = [];
        require $configFile;

        try {
            $pdo = new \PDO(
                "mysql:host={$database['host']};port={$database['port']};dbname={$database['databasename']}",
                $database['user'],
                $database['userpw'],
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_TIMEOUT => 5,
                ]
            );
            $prefix = str_replace('`', '', (string) ($database['tableprefix'] ?? ''));
            $version = $pdo->query('SELECT dbVersion FROM `' . $prefix . 'system` LIMIT 1')->fetchColumn();
        } catch (\Throwable $e) {
            return sprintf(
                '%s (database "%s" on %s:%s; run tests/bin/reset_test_database.php to create it)',
                $e->getMessage(),
                $database['databasename'] ?? '?',
                $database['host'] ?? '?',
                $database['port'] ?? '?'
            );
        }

        $required = self::requiredSchemaVersion();
        $version = (int) $version;
        if ($required > 0 && $version < $required) {
            return sprintf(
                'schema version %d is older than required %d (run tests/bin/reset_test_database.php)',
                $version,
                $required
            );
        }

        return null;
    }

    private static function requiredSchemaVersion(): int
    {
        $source = file_get_contents(self::rootPath() . 'includes/dbtables.php');
        if ($source !== false && preg_match("/define\\('DB_VERSION_REQUIRED',\\s*(\\d+)\\)/", $source, $match) === 1) {
            return (int) $match[1];
        }

        return 0;
    }

    /**
     * If bootstrapping still calls exit() (for example a redirect added later),
     * fail the run with a non-zero status instead of exiting 0.
     *
     * Disable this only after common.php returns. A finally block runs before
     * shutdown when exit() is called, and would turn the guard off too early.
     */
    private static function guardAgainstSilentExit(bool $active): void
    {
        static $registered = false;
        static $isActive = false;

        $isActive = $active;
        if ($registered) {
            return;
        }
        $registered = true;

        register_shutdown_function(static function () use (&$isActive): void {
            if (!$isActive) {
                return;
            }
            fwrite(STDERR, PHP_EOL . 'Integration bootstrap aborted: includes/common.php called exit() '
                . '(database unreachable, missing tables, or schema upgrade required).' . PHP_EOL);
            exit(1);
        });
    }

    protected static function ensureGameGlobals(): void
    {
        global $resource;

        if (!isset($resource[204])) {
            $vars = \Cache::get()->getData('vars');
            foreach ($vars as $key => $value) {
                $GLOBALS[$key] = $value;
            }
        }
    }

    protected function requireDatabase(): void
    {
        if (self::$db === null) {
            $this->fail('Database not available: ' . (self::$bootstrapError ?? 'unknown'));
        }
    }

    /** @var int[] players created by createPlayer(), deleted after the test */
    private array $createdPlayers = [];

    /**
     * A new player of universe 1 with $planets planets (the home planet first), committed and deleted after the
     * test, even when the test fails.
     *
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>} the user row and its planet rows
     */
    protected function createPlayer(int $planets = 1, int $authlevel = 0): array
    {
        $this->requireDatabase();
        try {
            $user = self::newPlayer($authlevel);
            $this->createdPlayers[] = (int) $user['id'];
            $rows = [self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $user['id_planet']])];
            for ($i = 1; $i < $planets; $i++) {
                $rows[] = self::newColony($user);
            }
        } catch (\Throwable $e) {
            $this->fail('Could not create a test player: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
        }

        return [$user, $rows];
    }

    /** A new colony of $user in its home system, or the test fails. */
    protected function createColony(array $user): array
    {
        try {
            return self::newColony($user);
        } catch (\Throwable $e) {
            $this->fail('Could not create a test colony: ' . $e->getMessage());
        }
    }

    /**
     * A new player of universe 1 at the home position of a free system, the last system left out (tests aim
     * colony ships there). The caller deletes it with deletePlayers().
     */
    protected static function newPlayer(int $authlevel = 0): array
    {
        require_once self::rootPath() . 'includes/classes/PlayerPlacement.class.php';
        $config = \Config::get(1);
        $position = min((int) $config->max_planets, \PlayerPlacement::HOME_POSITION);
        for ($galaxy = (int) $config->max_galaxy; $galaxy >= 1; $galaxy--) {
            for ($system = (int) $config->max_system - 1; $system >= 1; $system--) {
                if (\PlayerUtil::isPositionFree(1, $galaxy, $system, $position)) {
                    $name = 'Test' . bin2hex(random_bytes(6));
                    [$id] = self::withGameLanguage(fn () => \PlayerUtil::createPlayer(1, $name, 'hash', $name . '@example.test', 'fr',
                        $galaxy, $system, $position, null, $authlevel));
                    return self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $id]);
                }
            }
        }
        throw new \RuntimeException('No free home position for a test player.');
    }

    protected static function newColony(array $user): array
    {
        for ($position = 1; $position <= 15; $position++) {
            if (\PlayerUtil::isPositionFree(1, $user['galaxy'], $user['system'], $position)) {
                $id = self::withGameLanguage(fn () => \PlayerUtil::createPlanet($user['galaxy'], $user['system'], $position, 1, $user['id']));
                return self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
            }
        }
        throw new \RuntimeException('No free position for a test colony in ' . $user['galaxy'] . ':' . $user['system'] . '.');
    }

    /** Deletes test players with everything PlayerUtil::deletePlayer() removes, outside any transaction. */
    protected static function deletePlayers(array $ids): void
    {
        if (self::$db === null || self::$db->getTransactionDepth() > 0) {
            return;
        }
        foreach ($ids as $id) {
            $player = self::$db->selectSingle('SELECT authlevel FROM %%USERS%% WHERE id = :id;', [':id' => $id]);
            if ($player) {
                \PlayerUtil::deletePlayer((int) $id);
                // Only reverse increments that registration made for ranked accounts.
                self::$db->update('UPDATE %%CONFIG%% SET users_amount = users_amount - 1
                    WHERE uni = 1 AND (stat NOT IN (1, 2) OR :level < stat_level)', [':level' => $player['authlevel']]);
            }
            // A request of the player (tests/fixtures/game-start.php) leaves its activity behind.
            foreach (['TELEMETRY_DAILY', 'TELEMETRY_NETWORK', 'TELEMETRY_EVENTS'] as $table) {
                self::$db->delete("DELETE FROM %%$table%% WHERE actor = :id;", [':id' => $id]);
            }
        }
    }

    /** Planet names come from the game texts: give them to the call when the test has none loaded yet. */
    private static function withGameLanguage(callable $create)
    {
        $previous = $GLOBALS['LNG'] ?? null;
        if (isset($previous['fcm_mainplanet'])) {
            return $create();
        }
        $GLOBALS['LNG'] = new \Language('fr');
        $GLOBALS['LNG']->includeData(['INGAME']);
        try {
            return $create();
        } finally {
            $GLOBALS['LNG'] = $previous;
        }
    }

    /** @after */
    public function deleteCreatedPlayers(): void
    {
        $players = $this->createdPlayers;
        $this->createdPlayers = [];
        self::deletePlayers($players);
    }
}
