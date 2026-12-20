<?php

namespace Risistar\Tests\Unit;

use PlayerUtil;

class PlayerUtilTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!defined('UTF8_SUPPORT')) {
            define('UTF8_SUPPORT', true);
        }
        if (!defined('CRYPT_BLOWFISH')) {
            define('CRYPT_BLOWFISH', true);
        }

        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/PlayerUtil.class.php';
    }

    public function testIsNameValid()
    {
        $this->assertTrue((bool) PlayerUtil::isNameValid('TestPlayer'));
        $this->assertTrue((bool) PlayerUtil::isNameValid('Player_123'));
        $this->assertTrue((bool) PlayerUtil::isNameValid('Lord Vador'));
        $this->assertTrue((bool) PlayerUtil::isNameValid('Onch-bot'));
        $this->assertTrue((bool) PlayerUtil::isNameValid('Jean.Dupont_2'));
        $this->assertFalse((bool) PlayerUtil::isNameValid(''));
        $this->assertFalse((bool) PlayerUtil::isNameValid(' '));
        $this->assertFalse((bool) PlayerUtil::isNameValid('   '));
        $this->assertFalse((bool) PlayerUtil::isNameValid('     '));
        $this->assertFalse((bool) PlayerUtil::isNameValid('...'));
        $this->assertFalse((bool) PlayerUtil::isNameValid('---'));
        $this->assertFalse((bool) PlayerUtil::isNameValid('___'));
        $this->assertFalse((bool) PlayerUtil::isNameValid(' . - _ '));
        $this->assertFalse((bool) PlayerUtil::isNameValid('Player<script>'));
        $this->assertFalse((bool) PlayerUtil::isNameValid('User;DROP TABLE'));
    }

    public function testIsMailValid()
    {
        $this->assertTrue(PlayerUtil::isMailValid('player@test.com'));
        $this->assertTrue(PlayerUtil::isMailValid('admin.risistar@game.local'));
        $this->assertFalse(PlayerUtil::isMailValid('invalid-email-string'));
        $this->assertFalse(PlayerUtil::isMailValid('missing-at-domain.com'));
        $this->assertFalse(PlayerUtil::isMailValid('user@domain'));
    }

    /** The hash stored at registration passes the login check (password_verify) with the right password only. */
    public function testCryptPasswordGivesAHashTheLoginAccepts(): void
    {
        // cryptPassword() reads the salt from includes/config.php: give it a known one instead of the real config.
        $dir = sys_get_temp_dir() . '/risistar-crypt-' . getmypid() . '-' . mt_rand();
        mkdir($dir . '/includes', 0777, true);
        file_put_contents($dir . '/includes/config.php', "<?php\n\$salt = 'abcdefghijklmnopqrstuv';\n");
        $includePath = set_include_path($dir);
        try {
            $hash = PlayerUtil::cryptPassword('SecretPassword123');
        } finally {
            set_include_path($includePath);
            unlink($dir . '/includes/config.php');
            rmdir($dir . '/includes');
            rmdir($dir);
        }

        $this->assertTrue(password_verify('SecretPassword123', $hash));
        $this->assertFalse(password_verify('SecretPassword124', $hash));
    }

    public function testNextStatRankFollowsCurrentMax(): void
    {
        $this->assertSame(2, PlayerUtil::nextStatRank(1));
        $this->assertSame(13, PlayerUtil::nextStatRank('12'));
        // An empty ranking table starts at rank 1.
        $this->assertSame(1, PlayerUtil::nextStatRank(null));
        $this->assertSame(1, PlayerUtil::nextStatRank(false));
        $this->assertSame(1, PlayerUtil::nextStatRank(0));
    }
}
