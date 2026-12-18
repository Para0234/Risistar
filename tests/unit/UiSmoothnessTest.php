<?php

namespace Risistar\Tests\Unit;

/**
 * Static asset caching: .htaccess, AssetRevision and ?v={$REV}.
 */
class UiSmoothnessTest extends UnitTestCase
{
    private static function read(string $path): string
    {
        $content = file_get_contents(self::rootPath() . $path);
        self::assertIsString($content, $path . ' should be readable');

        return $content;
    }

    /** The body of the CSS and JS cache rule of .htaccess. */
    private static function cssJsCacheBlock(): string
    {
        $found = preg_match(
            '~<IfModule mod_headers\.c>.*?<FilesMatch "[^"]*\\\\\.\(\?:css\|js\)\$[^"]*">(.*?)</FilesMatch>.*?</IfModule>~s',
            self::read('.htaccess'),
            $match
        );
        self::assertSame(1, $found, 'The CSS and JS rule should sit inside <IfModule mod_headers.c>');

        return $match[1];
    }

    public function testHtaccessCachesCssAndJsOnlyWhenVersioned()
    {
        // Trap met (dc0f8e1b): CSS/JS cached for days without ?v= stayed stale after a deploy.
        $body = self::cssJsCacheBlock();

        $found = preg_match(
            '#<If "%\{QUERY_STRING\} =~ /(.+?)/">\s*Header set Cache-Control "public, max-age=\d+"\s*</If>\s*<Else>\s*Header set Cache-Control "no-cache"\s*</Else>#',
            $body,
            $match
        );
        $this->assertSame(1, $found, 'the long cache sits behind the query-string test, no-cache otherwise');

        // The query-string test Apache runs: only a real v= parameter counts.
        $versioned = '~' . $match[1] . '~';
        foreach (['v=s20.1a2b3c4d' => 1, 'x=1&v=abc' => 1, 'version=2' => 0, 'nv=3' => 0, '' => 0] as $query => $expected) {
            $this->assertSame($expected, preg_match($versioned, $query), 'query "' . $query . '"');
        }
    }

    private static function assetFixture(): string
    {
        $root = sys_get_temp_dir() . '/risistar-asset-rev-' . getmypid() . '-' . mt_rand() . '/';
        foreach ([
            'styles/resource/css/ingame/main.css' => 'body{}',
            'styles/resource/css/admin/main.css' => 'adm{}',
            'scripts/game/galaxy.js' => 'var a;',
            'scripts/admin/messageList.js' => 'var b;',
            'scripts/l18n/validationEngine/jquery.validationEngine-fr.js' => 'var c;',
        ] as $file => $content) {
            if (!is_dir(dirname($root . $file))) {
                mkdir(dirname($root . $file), 0777, true);
            }
            file_put_contents($root . $file, $content);
            touch($root . $file, 1700000000);
        }
        mkdir($root . 'cache', 0777, true);

        return $root;
    }

    private static function removeTree(string $dir): void
    {
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            if ($item->isDir()) {
                @chmod($item->getPathname(), 0777);
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        @chmod($dir, 0777);
        rmdir($dir);
    }

    public function testAssetRevisionDigestsPathsMtimesAndSizesOfAllAssets()
    {
        require_once self::rootPath() . 'includes/classes/AssetRevision.class.php';
        $root = self::assetFixture();
        try {
            $digest = \AssetRevision::digest($root);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}$/', $digest);
            $this->assertSame($digest, \AssetRevision::digest($root), 'stable for unchanged files');

            // An FTP deploy that keeps the mtime but changes the size still changes the digest.
            file_put_contents($root . 'scripts/game/galaxy.js', 'var a = 1;');
            touch($root . 'scripts/game/galaxy.js', 1700000000);
            $resized = \AssetRevision::digest($root);
            $this->assertNotSame($digest, $resized);

            // A rollback to an older mtime changes it too (a "newest mtime" token would not).
            touch($root . 'styles/resource/css/admin/main.css', 1600000000);
            $this->assertNotSame($resized, \AssetRevision::digest($root));

            // A redrawn planet picture changes it too, so browsers fetch the new picture.
            $before = \AssetRevision::digest($root);
            mkdir($root . "styles/theme/gow/planeten/small", 0777, true);
            file_put_contents($root . "styles/theme/gow/planeten/small/s_mond12.png", "png");
            $this->assertNotSame($before, \AssetRevision::digest($root));

            // So does a redrawn building picture.
            $before = \AssetRevision::digest($root);
            mkdir($root . "styles/theme/gow/gebaeude", 0777, true);
            file_put_contents($root . "styles/theme/gow/gebaeude/135.gif", "gif");
            $this->assertNotSame($before, \AssetRevision::digest($root));
        } finally {
            self::removeTree($root);
        }
    }

    public function testAssetRevisionCachesTheDigestForSixtySeconds()
    {
        require_once self::rootPath() . 'includes/classes/AssetRevision.class.php';

        $root = self::assetFixture();
        try {
            \AssetRevision::reset();
            $rev = \AssetRevision::current('1.8.s20b', $root);
            $digest = \AssetRevision::digest($root);
            $this->assertSame('s20b.' . $digest, $rev);
            $this->assertSame($digest, file_get_contents($root . 'cache/asset_rev.txt'));
            $this->assertSame([], glob($root . 'cache/*.tmp'), 'no temp file left behind');

            // A fresh cache file is trusted without rescanning the assets.
            file_put_contents($root . 'cache/asset_rev.txt', 'deadbeef');
            \AssetRevision::reset();
            $this->assertSame('s20b.deadbeef', \AssetRevision::current('1.8.s20b', $root));
            $this->assertSame('s20c.deadbeef', \AssetRevision::current('1.8.s20c', $root), 'the version suffix is applied live');

            // After 60 seconds the digest is recomputed and rewritten.
            touch($root . 'cache/asset_rev.txt', time() - 61);
            \AssetRevision::reset();
            $this->assertSame('s20b.' . $digest, \AssetRevision::current('1.8.s20b', $root));
            $this->assertSame($digest, file_get_contents($root . 'cache/asset_rev.txt'));

            // A corrupt cache file is ignored.
            file_put_contents($root . 'cache/asset_rev.txt', 'not-a-digest');
            \AssetRevision::reset();
            $this->assertSame('s20b.' . $digest, \AssetRevision::current('1.8.s20b', $root));
        } finally {
            \AssetRevision::reset();
            self::removeTree($root);
        }
    }

    public function testAssetRevisionWorksWithAReadOnlyOrMissingCacheDir()
    {
        require_once self::rootPath() . 'includes/classes/AssetRevision.class.php';
        $root = self::assetFixture();
        try {
            $digest = \AssetRevision::digest($root);

            chmod($root . 'cache', 0555);
            \AssetRevision::reset();
            $this->assertSame('s20b.' . $digest, \AssetRevision::current('1.8.s20b', $root));
            if (!is_writable($root . 'cache')) {
                // (Running as root ignores the read-only mode, so this is only checked otherwise.)
                $this->assertFileDoesNotExist($root . 'cache/asset_rev.txt');
            }
            chmod($root . 'cache', 0777);

            @unlink($root . 'cache/asset_rev.txt');
            rmdir($root . 'cache');
            \AssetRevision::reset();
            $this->assertSame('s20b.' . $digest, \AssetRevision::current('1.8.s20b', $root));
            $this->assertDirectoryDoesNotExist($root . 'cache');

            $empty = sys_get_temp_dir() . '/risistar-asset-rev-empty-' . getmypid() . '/';
            @mkdir($empty, 0777, true);
            \AssetRevision::reset();
            $this->assertSame('s20b', \AssetRevision::current('1.8.s20b', $empty), 'no asset: version suffix only');
            $this->assertSame('1', \AssetRevision::current('', $empty));
            rmdir($empty);
        } finally {
            \AssetRevision::reset();
            self::removeTree($root);
        }
    }
}
