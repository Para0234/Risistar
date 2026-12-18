<?php

namespace Risistar\Tests\Integration;

use DarkMatterShortfallException;
use ResourceUpdate;

/**
 * Two game requests of the same account (two logins) read the user row, then save
 * it. Dark matter must be written as each request's change, so neither request
 * overwrites what the other spent or received, and a balance never goes negative.
 */
class DarkMatterParallelSaveTest extends IntegrationTestCase
{
    private array $user = [];
    private array $planet = [];
    private array $globals = [];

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
        foreach (['USER', 'PLANET'] as $name) {
            $this->globals[$name] = $GLOBALS[$name] ?? null;
        }
        $this->setDarkmatter(1000);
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
        $this->setDarkmatter($this->user['darkmatter']);
        self::$db->update('UPDATE %%PLANETS%% SET metal = :metal WHERE id = :id;',
            [':metal' => $this->planet['metal'], ':id' => $this->planet['id']]);
        foreach ($this->globals as $name => $value) {
            if ($value === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $value;
            }
        }
    }

    public function testSpendInOneRequestIsNotUndoneByTheOtherRequest(): void
    {
        $a = $this->loadRequest();
        $b = $this->loadRequest(); // read 1000 before A saved

        $a['user']['darkmatter'] -= 500; // A buys something for 500
        $this->save($a);
        $this->save($b); // B changed no dark matter

        $this->assertSame(500.0, $this->darkmatter(), 'B must not write back the 1000 it read (duplication).');
    }

    public function testSpendAndGainOfTwoRequestsAreBothKept(): void
    {
        $a = $this->loadRequest();
        $b = $this->loadRequest();

        $a['user']['darkmatter'] -= 300;
        $b['user']['darkmatter'] += 200;
        $this->save($b);
        $this->save($a);

        $this->assertSame(900.0, $this->darkmatter());
    }

    public function testParallelSpendsBeyondTheBalanceRefuseTheSecondOne(): void
    {
        $a = $this->loadRequest();
        $b = $this->loadRequest();

        // Both requests checked 700 <= 1000 on the value they read.
        $a['user']['darkmatter'] -= 700;
        $b['user']['darkmatter'] -= 700;
        $b['planet']['metal'] = (float) $b['planet']['metal'] + 4242;
        $this->save($a);

        self::$db->beginTransaction(); // B runs inside its request transaction
        try {
            $this->save($b);
            $this->fail('The second spend must be refused.');
        } catch (DarkMatterShortfallException $error) {
            $this->assertSame(1, self::$db->getTransactionDepth(), 'Only the save is undone; the page rolls back the request.');
            self::$db->rollBackAll();
        }

        $this->assertSame(300.0, $this->darkmatter(), 'Dark matter never goes negative.');
        $this->assertEqualsWithDelta((float) $this->planet['metal'], $this->planetMetal(), 0.1,
            'The planet row of the refused save is not written either.');
    }

    public function testSavingTheSameRowTwiceAppliesTheSpendOnce(): void
    {
        $a = $this->loadRequest();
        $a['user']['darkmatter'] -= 100;

        // Research queue on another planet: one save from a second ResourceUpdate, then the page save.
        list($a['user']) = (new ResourceUpdate())->SavePlanetToDB($a['user'], $a['planet']);
        $this->save($a);

        $this->assertSame(900.0, $this->darkmatter());
    }

    public function testGlobalSaveKeepsTheRequestUserInStep(): void
    {
        $a = $this->loadRequest();
        $GLOBALS['USER'] = $a['user'];
        $GLOBALS['PLANET'] = $a['planet'];
        $GLOBALS['USER']['darkmatter'] -= 100;

        $eco = new ResourceUpdate();
        $eco->SavePlanetToDB();
        $eco->SavePlanetToDB();

        $this->assertSame(900.0, $this->darkmatter());
        $this->assertSame(900.0, (float) $GLOBALS['USER']['darkmatter_loaded']);
    }

    public function testRowWithoutLoadedValueKeepsItsDarkmatter(): void
    {
        $user = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $this->user['id']]);
        $user['darkmatter'] = 5; // stale value, never remembered as loaded

        (new ResourceUpdate())->SavePlanetToDB($user, $this->planet);

        $this->assertSame(1000.0, $this->darkmatter());
    }

    /** What a game request reads at its start (common.php). */
    private function loadRequest(): array
    {
        $user = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $this->user['id']]);
        ResourceUpdate::rememberLoadedDarkmatter($user);
        $planet = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $this->planet['id']]);
        return ['user' => $user, 'planet' => $planet];
    }

    private function save(array $request): void
    {
        (new ResourceUpdate())->SavePlanetToDB($request['user'], $request['planet']);
    }

    private function setDarkmatter($value): void
    {
        self::$db->update('UPDATE %%USERS%% SET darkmatter = :dm WHERE id = :id;', [':dm' => $value, ':id' => $this->user['id']]);
    }

    private function darkmatter(): float
    {
        return (float) self::$db->selectSingle('SELECT darkmatter FROM %%USERS%% WHERE id = :id;', [':id' => $this->user['id']], 'darkmatter');
    }

    private function planetMetal(): float
    {
        return (float) self::$db->selectSingle('SELECT metal FROM %%PLANETS%% WHERE id = :id;', [':id' => $this->planet['id']], 'metal');
    }
}
