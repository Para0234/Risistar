<?php

namespace Risistar\Tests\Unit;

require_once __DIR__ . '/../../includes/classes/cache/builder/BuildCache.interface.php';
require_once __DIR__ . '/../../includes/classes/cache/builder/LanguageBuildCache.class.php';

class LanguageRestrictionTest extends UnitTestCase
{
    public function testOnlyFrenchIsExposedToPlayers(): void
    {
        if (!defined('ROOT_PATH')) {
            define('ROOT_PATH', self::rootPath());
        }
        $cache = new \LanguageBuildCache();
        $langs = $cache->buildCache();
        $this->assertSame(['fr'], array_keys($langs));
        $this->assertNotEmpty($langs['fr']);
    }
}
