<?php

namespace Risistar\Tests\Unit;

use ReflectionClass;
use Theme;

class ClassicCombatReportTest extends UnitTestCase
{
	public static function setUpBeforeClass(): void
	{
		self::bootConstants();
		require_once self::rootPath() . 'includes/GeneralFunctions.php';
		require_once self::rootPath() . 'includes/classes/class.theme.php';
	}

	public function testRemovedThemeFallsBackToTheDefault(): void
	{
		$theme = (new ReflectionClass(Theme::class))->newInstanceWithoutConstructor();

		$this->assertFalse($theme->setUserTheme('gaw'));
		$this->assertSame(DEFAULT_THEME, $theme->getThemeName());
		$this->assertSame('./styles/theme/gow/', $theme->getTheme());
		$this->assertNotEmpty($theme->skininfo);

		$this->assertFalse($theme->setUserTheme('../gow'));
		$this->assertSame(DEFAULT_THEME, $theme->getThemeName());

		$this->assertTrue($theme->setUserTheme('gow'));
		$this->assertSame('gow', $theme->getThemeName());

		$hadSession = isset($_SESSION);
		$previous = $_SESSION['dpath'] ?? null;
		$_SESSION['dpath'] = 'gaw';
		try {
			$fromSession = new Theme();
			$this->assertSame(DEFAULT_THEME, $fromSession->getThemeName());
		} finally {
			if ($previous === null) {
				unset($_SESSION['dpath']);
				if (!$hadSession) {
					unset($_SESSION);
				}
			} else {
				$_SESSION['dpath'] = $previous;
			}
		}
	}
}
