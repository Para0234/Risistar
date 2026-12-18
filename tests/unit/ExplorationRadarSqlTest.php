<?php

namespace Risistar\Tests\Unit;

use ExpeditionRules;

/**
 * Season 20 exploration radar (140) and the expedition ship ladder: the element data of install/install.sql
 * agrees with ExpeditionRules. Each ladder ship needs the radar level from which an expedition can find it.
 */
class ExplorationRadarSqlTest extends UnitTestCase
{
    private const RADAR = 140;
    private const QUANTUM_RADAR = 142;

    /** @var array<string, array<string, array<string, ?string>>> */
    private static array $data = array();

    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/ExpeditionRules.class.php';
        self::$data = SqlDataReplay::installState((string) file_get_contents(self::rootPath() . 'install/install.sql'));
    }

    public function testEachLadderShipNeedsTheRadarLevelThatOpensItsTier(): void
    {
        foreach (ExpeditionRules::SHIP_LADDER as $tier => $shipId) {
            $this->assertArrayHasKey((string) $shipId, self::$data['vars'], "ladder ship $shipId");
            $radar = self::requirement($shipId, self::RADAR);
            $quantum = self::requirement($shipId, self::QUANTUM_RADAR);

            $this->assertGreaterThanOrEqual($tier, ExpeditionRules::maxTier($radar, $quantum), "ship $shipId can be found with what it needs");
            if ($radar > 0) {
                $this->assertLessThan($tier, ExpeditionRules::maxTier($radar - 1, $quantum), "ship $shipId needs no radar level above its tier");
            }
            if ($quantum > 0) {
                $this->assertLessThan($tier, ExpeditionRules::maxTier($radar, 0), "ship $shipId needs the quantum radar");
            }
        }
    }

    private static function requirement(int $elementId, int $requireId): int
    {
        return (int) (self::$data['vars_requriements']["$elementId,$requireId"]['requireLevel'] ?? 0);
    }
}
