<?php

namespace Risistar\Tests\Integration;

use BuildFunctions;
use ClassAbilities;

class AchievementFactorsTest extends IntegrationTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath().'includes/classes/class.BuildFunctions.php';
    }

    public function testUnlockedRewardsMatchVarsIndividuallyAndStackExactlyOnce(): void
    {
        global $resource, $pricelist;
        $this->requireDatabase();
        $rows = self::$db->select('SELECT * FROM %%VARS%% WHERE class = 800');
        $this->assertNotEmpty($rows);
        $flags = [];
        $sum = array_fill_keys(BuildFunctions::getBonusList(), 0);
        $base = getFactors([]);
        foreach ($rows as $row) {
            $flag = $row['name'];
            $flags[$flag] = 1;
            $single = getFactors([$flag => 1]);
            $locked = getFactors([$flag => 0]);
            $this->assertEquals($base, $locked);
            foreach ($sum as $key => $total) {
                $value = (float) $row['bonus'.$key];
                $this->assertEqualsWithDelta($value, $single[$key] - $base[$key], 1e-8, "$flag $key");
                $sum[$key] += $value;
            }
        }
        $stack = getFactors($flags);
        foreach ($sum as $key => $total) {
            $this->assertEqualsWithDelta($total, $stack[$key] - $base[$key], 1e-8, $key);
        }
        $this->assertEquals(0, $stack['FlyTime']);
        $this->assertEquals(0, $stack['Planets']);
        foreach ([605, 615, ClassAbilities::ARCHITECT] as $id) {
            $flags[$resource[$id]] = $pricelist[$id]['max'];
        }
        // the strongest building time stack a player can hold (every achievement, Constructeur, Empereur and
        // Architecte at their max: -88 %) stays above the floor
        $rawMultiplier = 1 + getFactors($flags)['BuildTime'];
        $this->assertEqualsWithDelta(0.12, $rawMultiplier, 1e-8);
        $this->assertGreaterThan(BuildFunctions::MIN_TIME_MULTIPLIER, $rawMultiplier);
    }
}
