<?php

namespace Risistar\Tests\Integration;

use Language;
use ReflectionProperty;
use RuntimeException;
use Theme;

/**
 * Base class for tests that call game page actions directly, inside a transaction that is rolled back.
 */
abstract class GamePageTestCase extends IntegrationTestCase
{
    protected array $assigned = [];
    protected ?string $displayed = null;
    protected ?string $redirected = null;
    protected ?string $message = null;
    private array $globals = [];

    /** Players the class creates once, committed, and deletes in tearDownAfterClass(). */
    protected const PLAYERS = 3;

    /** @var array<string, int[]> the players of each test class */
    protected static array $classPlayers = [];
    /** @var array<string, string> why the players of a class could not be created */
    private static array $fixtureErrors = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/AbstractGamePage.class.php';
        if (self::$db === null) {
            return;
        }
        self::$classPlayers[static::class] = [];
        try {
            for ($i = 0; $i < static::PLAYERS; $i++) {
                self::$classPlayers[static::class][] = (int) self::newPlayer()['id'];
            }
        } catch (\Throwable $e) {
            self::$fixtureErrors[static::class] = 'Could not create the test players: ' . $e->getMessage();
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::deletePlayers(self::$classPlayers[static::class] ?? []);
        unset(self::$classPlayers[static::class]);
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        $this->requireDatabase();
        $this->assertArrayNotHasKey(static::class, self::$fixtureErrors, self::$fixtureErrors[static::class] ?? '');
        foreach (['USER', 'LNG', 'THEME', 'PLANET', '_REQUEST', '_POST', '_GET', '_SERVER'] as $name) {
            $this->globals[$name] = $GLOBALS[$name] ?? null;
        }
        self::$db->beginTransaction();
        $this->setUser($this->players(1)[0]);
        $GLOBALS['THEME'] = new Theme();
        $GLOBALS['_REQUEST'] = $GLOBALS['_POST'] = $GLOBALS['_GET'] = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }

    /** A plain read sees the old state, a locking read sees the other connection's committed change. */
    protected function withStaleSnapshot(string $sql, array $params, callable $action): void
    {
        $database = [];
        require DATABASE_CONFIG_FILE;
        $other = new \PDO(\Database::buildDsn($database), $database['user'], $database['userpw']);
        $pdo = self::$db->getHandle();
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        try {
            $other->prepare($sql)->execute($params);
            $action();
        } finally {
            $pdo->rollBack();
        }
    }

    protected function tearDown(): void
    {
        if (self::$db !== null && self::$db->getTransactionDepth() > 0) {
            self::$db->rollBackAll();
            (new ReflectionProperty(self::$db, 'requestRolledBack'))->setValue(self::$db, false);
        }
        foreach ($this->globals as $name => $value) {
            if ($value === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $value;
            }
        }
    }

    /**
     * The first $count players of the class, as the database holds them now; the first one is the player of setUp().
     */
    protected function players(int $count): array
    {
        $ids = array_slice(self::$classPlayers[static::class] ?? [], 0, $count);
        $this->assertCount($count, $ids, static::class . ' creates ' . static::PLAYERS . ' players: raise PLAYERS.');
        return array_map(fn (int $id) => self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $id]), $ids);
    }

    protected function setUser(array $user): void
    {
        $GLOBALS['USER'] = $user;
        $GLOBALS['LNG'] = new Language($user['lang']);
        $GLOBALS['LNG']->includeData(['L18N', 'INGAME', 'TECH', 'CUSTOM']);
        $GLOBALS['PLANET'] = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;',
            [':id' => $user['id_planet']]);
    }

    /**
     * Returns the page without running its constructor. display(), redirectTo() and printMessage()
     * throw to stop the action, as the real ones exit. The redirect URL and the message are kept.
     * $methods are extra methods to stub.
     */
    protected function page(string $class, array $methods = [])
    {
        $page = $this->getMockBuilder($class)->disableOriginalConstructor()
            ->onlyMethods(array_merge(['assign', 'display', 'redirectTo', 'printMessage'], $methods))->getMock();
        $page->method('assign')->willReturnCallback(function ($data) {
            $this->assigned = array_merge($this->assigned, $data);
        });
        $page->method('display')->willReturnCallback(function ($file) {
            $this->displayed = $file;
            throw new RuntimeException('page-stopped');
        });
        $page->method('redirectTo')->willReturnCallback(function ($url) {
            $this->redirected = $url;
            throw new RuntimeException('page-stopped');
        });
        $page->method('printMessage')->willReturnCallback(function ($message) {
            $this->message = $message;
            throw new RuntimeException('page-stopped');
        });
        return $page;
    }

    protected function callPage($page, string $method): void
    {
        try {
            $page->{$method}();
        } catch (RuntimeException $error) {
            $this->assertSame('page-stopped', $error->getMessage());
        }
    }
}
