<?php

namespace Risistar\Tests\Unit;

use ShowOfficierPage;

require_once __DIR__ . '/../../includes/pages/game/AbstractGamePage.class.php';
require_once __DIR__ . '/../../includes/pages/game/ShowOfficierPage.class.php';

class OfficierPagesTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/ClassAbilities.class.php';
        require_once self::rootPath() . 'includes/GeneralFunctions.php';
    }

    public function testBranchTiersStopOnARequirementLoop(): void
    {
        $tiers = ShowOfficierPage::branchTiers(array(1, 2, 3), array(1 => array(2 => 1), 2 => array(1 => 1), 3 => array(2 => 4)));
        $this->assertEqualsCanonicalizing(array(1, 2, 3), array_merge(...array_values($tiers)));
    }
}
