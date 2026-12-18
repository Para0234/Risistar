<?php

namespace Risistar\Tests\Unit;

use Config;
use ReflectionProperty;
use ShowInformationPage;
use Universe;

/**
 * Each moon's jump gate recharges according to its own gate level (element 43, sprungtor).
 */
class JumpGateCooldownTest extends UnitTestCase
{
    private array $savedInstances = [];
    private $savedUniverse = null;

    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/Universe.class.php';
        require_once self::rootPath() . 'includes/classes/Config.class.php';
        require_once self::rootPath() . 'includes/pages/game/AbstractGamePage.class.php';
        require_once self::rootPath() . 'includes/pages/game/ShowInformationPage.class.php';
    }

    protected function setUp(): void
    {
        $this->savedInstances = $this->instances()->getValue();
        $this->savedUniverse = $this->currentUniverse()->getValue();
        $this->useGateWaitTime(3600);
    }

    protected function tearDown(): void
    {
        $this->instances()->setValue(null, $this->savedInstances);
        $this->currentUniverse()->setValue(null, $this->savedUniverse);
    }

    public function testCooldownBonusAppliesAfterTheLevel(): void
    {
        $base = ShowInformationPage::getJumpGateCooldown(3);
        $wait = ShowInformationPage::getJumpGateCooldown(3, null, -0.5);
        $this->assertEqualsWithDelta($base / 2, $wait, 1);
        $this->assertSame(0, ShowInformationPage::getJumpGateCooldown(1, null, -2.0));
        $this->assertSame(1000000 + $wait, ShowInformationPage::getNextJumpWaitTime(1000000, 3, -0.5));
    }

    public function testCustomGateWaitTimeFromTheAdminSettings(): void
    {
        $this->useGateWaitTime(7200);
        $this->assertSame(7200, ShowInformationPage::getJumpGateCooldown(1));
        $this->assertSame(600, ShowInformationPage::getJumpGateCooldown(1, 600));
        $this->assertSame(0, ShowInformationPage::getJumpGateCooldown(3, 0));
    }

    public function testCooldownIsNotScaledByGameSpeed(): void
    {
        $before = ShowInformationPage::getJumpGateCooldown(3);
        $this->useGateWaitTime(3600, 10);
        $this->assertSame($before, ShowInformationPage::getJumpGateCooldown(3));
    }

    public function testNextJumpTimeUsesTheMoonGateLevel(): void
    {
        foreach ([1, 2, 3, 4] as $level) {
            $wait = ShowInformationPage::getJumpGateCooldown($level);
            $this->assertSame(1000000 + $wait, ShowInformationPage::getNextJumpWaitTime('1000000', $level));
        }
    }

    private function useGateWaitTime(int $seconds, int $gameSpeed = 2500): void
    {
        $this->instances()->setValue(null, [1 => new Config(['uni' => 1, 'gate_wait_time' => $seconds, 'game_speed' => $gameSpeed])]);
        $this->currentUniverse()->setValue(null, 1);
    }

    private function instances(): ReflectionProperty
    {
        return new ReflectionProperty(Config::class, 'instances');
    }

    private function currentUniverse(): ReflectionProperty
    {
        return new ReflectionProperty(Universe::class, 'currentUniverse');
    }
}
