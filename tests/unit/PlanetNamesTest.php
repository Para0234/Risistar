<?php

namespace Risistar\Tests\Unit;

use PlanetNames;
use PlayerUtil;

/** Every suggestion must pass the rename check and fit the planets.name column. */
class PlanetNamesTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!defined('UTF8_SUPPORT')) {
            define('UTF8_SUPPORT', true);
        }

        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/PlayerUtil.class.php';
        require_once self::rootPath() . 'includes/classes/PlanetNames.class.php';
    }

    public function testEveryWrittenNameIsAcceptedOnItsOwn(): void
    {
        // random() falls back to a written name when ten draws in a row are too long.
        foreach (array_merge(PlanetNames::NAMES, PlanetNames::JOKES, PlanetNames::EXOPLANETS) as $name) {
            $this->assertTrue((bool) PlayerUtil::isNameValid($name), $name);
            $this->assertLessThanOrEqual(PlanetNames::MAX_LENGTH, mb_strlen($name), $name);
        }
    }

    public function testNoNameIsListedTwice(): void
    {
        $names = array_map('mb_strtolower', array_merge(PlanetNames::NAMES, PlanetNames::JOKES, PlanetNames::EXOPLANETS));
        $this->assertSame(array(), array_keys(array_filter(array_count_values($names), function ($n) { return $n > 1; })));
        foreach (array(PlanetNames::STARTS, PlanetNames::ENDS, PlanetNames::MIDDLES, PlanetNames::FRENCH_ENDS, PlanetNames::PREFIXES, PlanetNames::ROOTS, PlanetNames::TAILS) as $bricks) {
            $bricks = array_map('mb_strtolower', $bricks);
            $this->assertSame(array_values(array_unique($bricks)), $bricks);
        }
    }

    public function testApplyEntAdaptsExistingEntAndSkipsAllCaps(): void
    {
        $this->assertSame('Rocher ArdENT', PlanetNames::applyEnt('Rocher Ardent'));
        $this->assertSame('Brasier LENT', PlanetNames::applyEnt('Brasier Lent'));
        $this->assertSame('KelvaraENT', PlanetNames::applyEnt('Kelvara'));
        $this->assertSame('AYAAAA', PlanetNames::applyEnt('AYAAAA'));
        $this->assertSame('Planète DDB', PlanetNames::applyEnt('Planète DDB'));
        $this->assertSame('Arven-3', PlanetNames::applyEnt('Arven-3'));
        $this->assertContains('Chef Dumas', PlanetNames::JOKES);
    }
}
