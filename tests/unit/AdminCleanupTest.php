<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Admin pages are procedural files that need a session and the database, so their guards are
 * checked in the source. Each check below guards a trap already met.
 */
final class AdminCleanupTest extends TestCase
{
    private static function src(string $relative): string
    {
        $content = file_get_contents(__DIR__ . '/../../' . $relative);
        self::assertIsString($content, $relative);
        return (string) $content;
    }

    /**
     * Every page admin.php routes, except the staff-wide ones, checks the role in its own file:
     * admin.php only turns players away. Trap met: the dump page was open to every staff member.
     */
    public function testEveryRoutedAdminPageChecksTheRole(): void
    {
        require_once __DIR__ . '/../../includes/classes/StaffRoles.class.php';
        preg_match_all('#includes/pages/adm/(Show\w+)\.php#', self::src('admin.php'), $m);
        $routed = array_diff(array_unique($m[1]), StaffRoles::STAFF_PAGES);
        $this->assertNotEmpty($routed);

        foreach ($routed as $page) {
            $this->assertMatchesRegularExpression(
                "/allowedTo\\(|authlevel'\\]\\s*!=\\s*AUTH_ADM|!=\\s*ROOT_USER|StaffRoles::isAdmin\\(/",
                self::src('includes/pages/adm/' . $page . '.php'),
                "$page has no role check"
            );
        }
    }
}
