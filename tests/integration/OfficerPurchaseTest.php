<?php

namespace Risistar\Tests\Integration;

use ReflectionProperty;
use ShowOfficierPage;

/**
 * Buying an officer or a class ability decides on the player row locked at the time of the purchase, not on the
 * one the request loaded: a parallel purchase can neither give two abilities of one group, nor the Empereur and
 * Horus, nor an infinite officer at an outdated price.
 */
class OfficerPurchaseTest extends GamePageTestCase
{
    private ?string $method;
    private array $resourceBefore;
    private array $reslistBefore;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/pages/game/ShowOfficierPage.class.php';
    }

    protected function setUp(): void
    {
        global $USER, $resource, $reslist;
        parent::setUp();
        $this->method = $_SERVER['REQUEST_METHOD'] ?? null;
        $this->resourceBefore = $resource;
        $this->reslistBefore = $reslist;
        $resource += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $reslist['ressources'] = [901, 902, 903, 911, 921];
        $USER['authlevel'] = AUTH_USR;
        $USER['urlaubs_modus'] = 0;
        $USER['darkmatter'] = 10000000;
        $this->store(array_fill_keys(array_merge(range(601, 618), range(658, 666)), 0));
    }

    protected function tearDown(): void
    {
        global $resource, $reslist;
        $resource = $this->resourceBefore;
        $reslist = $this->reslistBefore;
        $_REQUEST = $_POST = [];
        if ($this->method === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->method;
        }
        parent::tearDown();
    }

    /** Writes officer levels to the database and to the loaded player row. */
    private function store(array $levels, bool $alsoLoaded = true): void
    {
        global $USER, $resource;
        foreach ($levels as $id => $level) {
            self::$db->update('UPDATE %%USERS%% SET `' . $resource[$id] . '` = :level WHERE id = :id;',
                [':level' => $level, ':id' => $USER['id']]);
            if ($alsoLoaded) {
                $USER[$resource[$id]] = $level;
            }
        }
    }

    private function level(int $id): int
    {
        global $USER, $resource;
        return (int) self::$db->selectSingle('SELECT `' . $resource[$id] . '` AS level FROM %%USERS%% WHERE id = :id;',
            [':id' => $USER['id']], 'level');
    }

    private function buy(int $id): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_REQUEST = $_POST = ['id' => $id];
        $page = $this->page(ShowOfficierPage::class, ['save']);
        (new ReflectionProperty($page, 'ecoObj'))->setValue($page, new \stdClass());
        $this->callPage($page, 'show');
    }

    /** Every officer of the branch that leads to $top, at its highest level. */
    private function branch(int $top): array
    {
        $levels = [];
        $queue = [$top];
        while (!empty($queue)) {
            foreach ($GLOBALS['requeriments'][array_shift($queue)] ?? [] as $reqId => $level) {
                if ($reqId >= 601 && $reqId <= 618 && !isset($levels[$reqId])) {
                    $levels[$reqId] = (int) $GLOBALS['pricelist'][$reqId]['max'];
                    $queue[] = $reqId;
                }
            }
        }
        return $levels;
    }

    public function testInfiniteOfficerIsChargedAtThePriceOfTheLockedLevels(): void
    {
        global $USER;
        $this->store([615 => 1]);
        $base = \BuildFunctions::getElementPrice($USER, $GLOBALS['PLANET'], 617)[921];

        // Bought in another request since this one loaded the player: two levels of the Stratège.
        $this->store([618 => 2], false);
        $before = $USER['darkmatter'];
        $this->buy(617);

        $this->assertSame(1, $this->level(617));
        $this->assertSame(2, $this->level(618));
        $this->assertEquals($before - 4 * $base, $USER['darkmatter']);

        // The next level of either one costs twice as much again.
        $this->assertEquals(8 * $base, \BuildFunctions::getElementPrice($USER, $GLOBALS['PLANET'], 618)[921]);
    }

    public function testSecondAbilityOfAGroupIsRefusedEvenFromAnOutdatedRequest(): void
    {
        global $USER;
        // Fracasseur bought elsewhere; this request still sees no ability in the Flotte group.
        $this->store([658 => 1], false);
        $before = $USER['darkmatter'];
        $this->buy(659);

        $this->assertSame(0, $this->level(659));
        $this->assertSame(1, $this->level(658));
        $this->assertEquals($before, $USER['darkmatter']);

        // An ability of another group is still open.
        $this->buy(661);
        $this->assertSame(1, $this->level(661));
    }

    public function testEmpereurIsRefusedOnceHorusIsBought(): void
    {
        global $USER;
        $this->store($this->branch(615));
        $this->store([616 => 1], false);
        $before = $USER['darkmatter'];
        $this->buy(615);

        $this->assertSame(0, $this->level(615));
        $this->assertEquals($before, $USER['darkmatter']);

        $this->store([616 => 0]);
        $this->buy(615);
        $this->assertSame(1, $this->level(615));
    }

    public function testAbilityLevelsUpToTheirHighestLevel(): void
    {
        global $USER;
        $max = (int) $GLOBALS['pricelist'][664]['max'];
        for ($level = 1; $level <= $max + 1; $level++) {
            $this->buy(664);
        }
        $this->assertSame($max, $this->level(664));
        $this->assertSame($max, (int) $USER['class_ability_potato_crown']);
    }
}
