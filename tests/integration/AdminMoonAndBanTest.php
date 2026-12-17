<?php

namespace Risistar\Tests\Integration;

use FleetFunctions;
use PlayerUtil;

class AdminMoonAndBanTest extends GamePageTestCase
{
    public function testCustomMoonAndHoldAvailability(): void
    {
        $planet = $GLOBALS['PLANET'];
        $id = PlayerUtil::createMoon($planet['universe'], $planet['galaxy'], $planet['system'],
            $planet['planet'], $planet['id_owner'], 20, 8100, 'QA', 7);
        $moon = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
        $this->assertEquals([8100, 7], [$moon['diameter'], $moon['field_max']]);

        $sender = $this->players(2)[1];
        $info = ['planet' => $planet['planet'], 'Ship' => [202 => 1]];
        $this->assertNotContains(5, FleetFunctions::GetAvailableMissions($sender, $info + ['planettype' => 3], $moon));
        $planet['ally_deposit'] = 1;
        $this->assertContains(5, FleetFunctions::GetAvailableMissions($sender, $info + ['planettype' => 1], $planet));
    }

    public function testExtensionChangesOnlyTheCurrentBan(): void
    {
        $user = $this->players(2)[1];
        $actor = ['authlevel' => AUTH_ADM, 'username' => 'Admin', 'email' => 'admin@example.invalid'];
        $name = $user['username'];
        $uni = $user['universe'];
        foreach ([[$uni, -1], [$uni + 1, 60]] as [$universe, $offset]) {
            self::$db->insert("INSERT INTO %%BANNED%% (who, universe, theme, longer) VALUES (:name, :uni, 'old', :end)",
                [':name' => $name, ':uni' => $universe, ':end' => TIMESTAMP + $offset]);
        }
        $this->assertTrue(PlayerUtil::changeBan($actor, $uni, $name, 60, 'first', false, false));
        $current = PlayerUtil::banTarget($uni, $name);
        $this->assertSame('first', $current['theme']);
        $this->assertTrue(PlayerUtil::changeBan($actor, $uni, $name, 90, "l'essai", false, true));
        $extended = PlayerUtil::banTarget($uni, $name);
        $this->assertEquals($current['ban_id'], $extended['ban_id']);
        $this->assertEquals(TIMESTAMP + 150, $extended['banaday']);
        $this->assertSame("l'essai", $extended['theme']);
        $this->assertEquals(2, self::$db->selectSingle("SELECT COUNT(*) AS n FROM %%BANNED%% WHERE who = :name AND theme = 'old'",
            [':name' => $name], 'n'));
    }

    public function testUnbanKeepsExpiredHistory(): void
    {
        $user = $GLOBALS['USER'];
        $params = [':name' => $user['username'], ':universe' => $user['universe']];
        foreach ([TIMESTAMP - 1, TIMESTAMP + 60] as $end) {
            self::$db->insert("INSERT INTO %%BANNED%% (who, universe, theme, longer) VALUES (:name, :universe, 'QA', :end);",
                $params + [':end' => $end]);
        }
        self::$db->update('UPDATE %%USERS%% SET bana = 1, banaday = :end WHERE id = :id;',
            [':end' => TIMESTAMP + 60, ':id' => $user['id']]);
        PlayerUtil::unban($user['universe'], $user['username']);
        $this->assertEquals([TIMESTAMP - 1], array_column(self::$db->select(
            'SELECT longer FROM %%BANNED%% WHERE who = :name AND universe = :universe;', $params), 'longer'));
        $this->assertEquals(0, self::$db->selectSingle('SELECT banaday FROM %%USERS%% WHERE id = :id;', [':id' => $user['id']], 'banaday'));
    }
}
