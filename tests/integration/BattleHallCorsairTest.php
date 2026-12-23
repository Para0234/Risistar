<?php

namespace Risistar\Tests\Integration;

use BattleHall;
use Universe;

/**
 * Fights with a Corsaire-class player or an admin stay out of the lairs and expeditions list, not out of the players' one.
 */
class BattleHallCorsairTest extends GamePageTestCase
{
    protected const PLAYERS = 3;

    protected function setUp(): void
    {
        parent::setUp();
        require_once self::rootPath() . 'includes/classes/BattleHall.class.php';
    }

    public function testCorsaireClassFightsAreOnlyInThePlayersList(): void
    {
        [$corsair, $player] = $this->players(2);
        $corsair['class_corsair'] = 1; // No longer a Corsaire when the ranking is read.
        $old = TIMESTAMP - BattleHall::LIST_DELAY - 60;
        $corsairLair = md5('hall-corsair-lair');
        $playerLair = md5('hall-player-lair');
        $corsairPvp = md5('hall-corsair-pvp');
        $this->addFight($corsairLair, BattleHall::KIND_LAIR, $old, 9e15, $corsair);
        $this->addFight($playerLair, BattleHall::KIND_EXPEDITION, $old, 8e15, $player);
        $this->addFight($corsairPvp, BattleHall::KIND_PLAYERS, $old, 9e15, $corsair);

        $pve = array_column(BattleHall::fights(Universe::current(), TIMESTAMP, 0, 'pve'), 'rid');
        $players = array_column(BattleHall::fights(Universe::current(), TIMESTAMP, 0, 'players'), 'rid');

        $this->assertNotContains($corsairLair, $pve);
        $this->assertContains($playerLair, $pve);
        $this->assertContains($corsairPvp, $players);
    }

    public function testAdminFightsAreOnlyInThePlayersList(): void
    {
        $admin = $this->players(3)[2];
        self::$db->update('UPDATE %%USERS%% SET authlevel = :admin WHERE id = :id;', [':admin' => AUTH_ADM, ':id' => $admin['id']]);
        $old = TIMESTAMP - BattleHall::LIST_DELAY - 60;
        $adminExpedition = md5('hall-admin-expedition');
        $adminPvp = md5('hall-admin-pvp');
        $this->addFight($adminExpedition, BattleHall::KIND_EXPEDITION, $old, 9e15, $admin);
        $this->addFight($adminPvp, BattleHall::KIND_PLAYERS, $old, 9e15, $admin);

        $this->assertNotContains($adminExpedition, array_column(BattleHall::fights(Universe::current(), TIMESTAMP, 0, 'pve'), 'rid'));
        $this->assertContains($adminPvp, array_column(BattleHall::fights(Universe::current(), TIMESTAMP, 0, 'players'), 'rid'));
    }

    private function addFight(string $reportId, int $kind, int $time, float $units, array $attacker): void
    {
        self::$db->insert('INSERT INTO %%TOPKB%% (rid, units, result, time, universe, kind, category)
            VALUES (:id, :units, :result, :time, :universe, :kind, :category);', [
            ':id' => $reportId, ':units' => $units, ':result' => 'a', ':time' => $time,
            ':universe' => Universe::current(), ':kind' => $kind,
            ':category' => match ($kind) {
                BattleHall::KIND_LAIR => BattleHall::lairCategory([[['player' => []], ['player' => $attacker]]]),
                BattleHall::KIND_EXPEDITION => BattleHall::pveCategory(!empty($attacker['class_corsair'])),
                default => BattleHall::LISTS['players'],
            },
        ]);
        self::$db->insert('INSERT INTO %%TOPKB_USERS%% (rid, uid, username, role) VALUES (:id, :uid, :name, :role);', [
            ':id' => $reportId, ':uid' => $attacker['id'], ':name' => $attacker['username'], ':role' => BattleHall::ROLE_ATTACKER,
        ]);
    }
}
