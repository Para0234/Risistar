<?php

namespace Risistar\Tests\Integration;

use ShowMessagesPage;

/**
 * The Messages page lists the staff to players without their e-mail addresses
 * (the S19 page showed them as mailto: links).
 */
class MessagesStaffListTest extends GamePageTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowMessagesPage.class.php';
    }

    public function testStaffListHasNoEmailAddress(): void
    {
        [$player, $staff] = $this->players(2);
        $email = 'staff-probe-' . getmypid() . '@example.test';
        self::$db->update('UPDATE %%USERS%% SET authlevel = :level, email = :email WHERE id = :id;', [
            ':level' => AUTH_MOD,
            ':email' => $email,
            ':id' => $staff['id'],
        ]);
        $this->setUser($player);

        $page = $this->page(ShowMessagesPage::class);
        $template = new class {
            public function loadscript($script): void
            {
            }

            public function execscript($script): void
            {
            }
        };
        (new \ReflectionProperty($page, 'tplObj'))->setValue($page, $template);
        $this->callPage($page, 'show');

        $this->assertArrayHasKey($staff['username'], $this->assigned['OperatorList']);
        $this->assertSame(['id', 'role'], array_keys($this->assigned['OperatorList'][$staff['username']]));
        $this->assertStringNotContainsString($email, serialize($this->assigned));
    }
}
