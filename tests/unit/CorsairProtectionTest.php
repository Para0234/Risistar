<?php

namespace Risistar\Tests\Unit;

use Config;
use ReflectionProperty;

class CorsairProtectionTest extends UnitTestCase
{
    private array $instances = [];
    private $universe;

    protected function setUp(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/GeneralFunctions.php';
        require_once self::rootPath() . 'includes/classes/Universe.class.php';
        require_once self::rootPath() . 'includes/classes/Config.class.php';
        require_once self::rootPath() . 'includes/classes/Corsairs.class.php';
        $instances = new ReflectionProperty(Config::class, 'instances');
        $this->instances = $instances->getValue();
        $universe = new ReflectionProperty(\Universe::class, 'currentUniverse');
        $this->universe = $universe->getValue();
        $universe->setValue(null, 1);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Config::class, 'instances'))->setValue(null, $this->instances);
        (new ReflectionProperty(\Universe::class, 'currentUniverse'))->setValue(null, $this->universe);
    }

    private function corsairs(int $enabled): void
    {
        $modules = array_fill(0, MODULE_AMOUNT, 1);
        $modules[MODULE_CORSAIRS] = $enabled;
        (new ReflectionProperty(Config::class, 'instances'))->setValue(null, [1 => new Config([
            'moduls' => implode(';', $modules),
            'noobprotection' => 1,
            'noobprotectiontime' => 5000,
            'noobprotectionmulti' => 5,
        ])]);
    }

    public function testActiveCorsairsBypassProtectionInBothDirections(): void
    {
        $this->corsairs(1);
        $player = ['total_points' => 1000, 'authlevel' => 0, 'onlinetime' => TIMESTAMP, 'banaday' => 0];
        $corsair = array_merge($player, ['total_points' => 0, 'is_corsair' => 1]);
        $allowed = ['NoobPlayer' => false, 'StrongPlayer' => false];
        $this->assertSame($allowed, CheckNoobProtec($player, $corsair, $corsair));
        $this->assertSame($allowed, CheckNoobProtec($corsair, $player, $player));
    }

    public function testCorsairsKeepTheUsualProtectionWhileTheModuleIsOff(): void
    {
        $this->corsairs(0);
        $player = ['total_points' => 1000, 'authlevel' => 0, 'onlinetime' => TIMESTAMP, 'banaday' => 0];
        $plain = array_merge($player, ['total_points' => 0]);
        $corsair = $plain + ['is_corsair' => 1];
        $expected = CheckNoobProtec($player, $plain, $plain);
        $this->assertTrue($expected['NoobPlayer']);
        $this->assertSame($expected, CheckNoobProtec($player, $corsair, $corsair));
        $this->assertSame(CheckNoobProtec($plain, $player, $player), CheckNoobProtec($corsair, $player, $player));
    }
}
