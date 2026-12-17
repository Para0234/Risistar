<?php

namespace Risistar\Tests\Unit;

use AchievementCatalog;
use BuildFunctions;

class GetFactorsTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath().'includes/classes/ArrayUtil.class.php';
        require_once self::rootPath().'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath().'includes/classes/AchievementCatalog.class.php';
        require_once self::rootPath().'includes/GeneralFunctions.php';
    }

    public function testEachCatalogFlagHasAReward(): void
    {
        $vars = SqlDataReplay::installState(file_get_contents(self::rootPath().'install/install.sql'))['vars'];
        $rewards = [];
        foreach ($vars as $row) {
            if ($row['class'] != 800) {
                continue;
            }
            $this->assertArrayNotHasKey($row['name'], $rewards);
            $effects = [];
            foreach (BuildFunctions::getBonusList() as $key) {
                if ((float) $row['bonus'.$key] != 0) {
                    $effects[] = $key;
                }
            }
            $this->assertNotEmpty($effects, $row['name']);
            $rewards[$row['name']] = $effects;
        }

        $expected = [];
        foreach (AchievementCatalog::categories() as $key => $category) {
            foreach ($category['tiers'] as $number => $tier) {
                $expected[] = 'achievements_'.$key.$number;
            }
        }
        $this->assertEqualsCanonicalizing($expected, array_keys($rewards));
    }
}
