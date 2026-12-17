<?php

namespace Risistar\Tests\Integration;

use GameRequest;
use ResourceUpdate;

/**
 * SavePlanetToDB writes the planets row, then the users row. Both must be saved
 * together or not at all, also inside the request transaction, and an uncaught
 * error must not let the end of the request commit what was written before it.
 */
class SavePlanetAtomicTest extends IntegrationTestCase
{
    private array $user = [];
    private array $planet = [];
    private string $sqlMode = '';
    private array $gameRequestState = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/class.PlanetRessUpdate.php';
    }

    protected function setUp(): void
    {
        $this->requireDatabase();

        [$user] = $this->createPlayer();
        $this->user = $user;
        $this->planet = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $user['id_planet']]);

        $this->sqlMode = (string) self::$db->selectSingle('SELECT @@SESSION.sql_mode AS mode;', [], 'mode');
        // Strict mode turns a bad value into an error, like a lock wait timeout would.
        self::$db->getHandle()->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");

        foreach (['registered', 'economy', 'session'] as $name) {
            $this->gameRequestState[$name] = $this->state($name);
        }
        // The test calls finish() itself; PHPUnit must not run it again at exit.
        $this->setState('registered', true);
        $this->setState('economy', null);
        $this->setState('session', null);
    }

    protected function tearDown(): void
    {
        if (self::$db === null) {
            return;
        }
        if (self::$db->getTransactionDepth() > 0) {
            self::$db->rollBackAll();
        }
        (new \ReflectionProperty(self::$db, 'requestRolledBack'))->setValue(self::$db, false);
        self::$db->getHandle()->exec('SET SESSION sql_mode = ' . self::$db->getHandle()->quote($this->sqlMode));
        foreach ($this->gameRequestState as $name => $value) {
            $this->setState($name, $value);
        }
        self::$db->update('UPDATE %%PLANETS%% SET metal = :metal WHERE id = :id;',
            [':metal' => $this->planet['metal'], ':id' => $this->planet['id']]);
        self::$db->update('UPDATE %%USERS%% SET b_tech = :bTech WHERE id = :id;',
            [':bTech' => $this->user['b_tech'], ':id' => $this->user['id']]);
    }

    public function testFailedUserUpdateUndoesThePlanetUpdateInsideTheRequest(): void
    {
        self::$db->beginTransaction(); // request transaction, as in common.php

        $error = $this->saveWithFailingUserUpdate();

        $this->assertUsersUpdateFailed($error);
        $this->assertSame(1, self::$db->getTransactionDepth(), 'Only the savepoint is rolled back.');
        $this->assertEqualsWithDelta((float) $this->planet['metal'], $this->planetMetal(), 0.1,
            'The planets UPDATE is undone with the failed users UPDATE.');

        self::$db->commit();
        $this->assertEqualsWithDelta((float) $this->planet['metal'], $this->planetMetal(), 0.1);
    }

    public function testFailedUserUpdateUndoesThePlanetUpdateWithoutRequestTransaction(): void
    {
        $error = $this->saveWithFailingUserUpdate();

        $this->assertUsersUpdateFailed($error);
        $this->assertSame(0, self::$db->getTransactionDepth());
        $this->assertEqualsWithDelta((float) $this->planet['metal'], $this->planetMetal(), 0.1);
    }

    public function testUncaughtSaveErrorCommitsNothingAtTheEndOfTheRequest(): void
    {
        $calls = [];
        self::$db->beginTransaction(); // request transaction
        GameRequest::economy(function () use (&$calls) { $calls[] = 'economy'; });
        GameRequest::session(function () use (&$calls) { $calls[] = 'session'; });
        // Work done earlier in the same request.
        self::$db->update('UPDATE %%PLANETS%% SET metal = metal + 1 WHERE id = :id;', [':id' => $this->planet['id']]);

        $error = $this->saveWithFailingUserUpdate();
        $this->assertUsersUpdateFailed($error);

        $this->runExceptionHandler($error);
        GameRequest::finish();

        $this->assertSame([], $calls, 'Nothing is saved after an uncaught error.');
        $this->assertSame(0, self::$db->getTransactionDepth());
        $this->assertEqualsWithDelta((float) $this->planet['metal'], $this->planetMetal(), 0.1,
            'The earlier write of the failed request is rolled back, not committed.');
    }

    public function testSaveInsideTheRequestKeepsTheRequestTransactionOpen(): void
    {
        self::$db->beginTransaction();
        $planet = $this->planet;
        $planet['metal'] = (float) $planet['metal'] + 7;

        (new ResourceUpdate())->SavePlanetToDB($this->user, $planet);

        $this->assertSame(1, self::$db->getTransactionDepth());
        $this->assertEqualsWithDelta((float) $this->planet['metal'] + 7, $this->planetMetal(), 0.1);
        self::$db->commit();
        $this->assertEqualsWithDelta((float) $this->planet['metal'] + 7, $this->planetMetal(), 0.1);
    }

    private function saveWithFailingUserUpdate(): ?\Throwable
    {
        $planet = $this->planet;
        $planet['metal'] = (float) $planet['metal'] + 12345;
        $user = $this->user;
        $user['b_tech'] = 'not a number'; // rejected by strict mode in the users UPDATE

        try {
            (new ResourceUpdate())->SavePlanetToDB($user, $planet);
        } catch (\Throwable $error) {
            return $error;
        }
        return null;
    }

    private function assertUsersUpdateFailed(?\Throwable $error): void
    {
        $this->assertNotNull($error, 'The users UPDATE must fail.');
        $this->assertStringContainsString('b_tech', $error->getMessage(), 'The error comes from the users UPDATE.');
    }

    /** Runs the real global exception handler without keeping its page or its log line. */
    private function runExceptionHandler(\Throwable $error): void
    {
        $log = self::rootPath() . 'includes/error.log';
        $logBefore = is_file($log) ? file_get_contents($log) : null;
        $cwd = getcwd();
        chdir(self::rootPath());
        ob_start();
        try {
            \exceptionHandler($error);
        } finally {
            ob_end_clean();
            chdir($cwd);
            if ($logBefore !== null) {
                file_put_contents($log, $logBefore);
            }
        }
    }

    private function planetMetal(): float
    {
        return (float) self::$db->selectSingle('SELECT metal FROM %%PLANETS%% WHERE id = :id;', [':id' => $this->planet['id']], 'metal');
    }

    private function state(string $name)
    {
        return (new \ReflectionProperty(GameRequest::class, $name))->getValue();
    }

    private function setState(string $name, $value): void
    {
        (new \ReflectionProperty(GameRequest::class, $name))->setValue(null, $value);
    }
}
