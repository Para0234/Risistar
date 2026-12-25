<?php

namespace Risistar\Tests\Integration;

use BattleHall;
use Universe;

/**
 * Fights with a Corsaire-class player or an admin stay out of the lairs and expeditions list.
 * In the players' list, fights with a non-admin still appear, while admin-only fights stay out.
 */
class BattleHallCorsairTest extends GamePageTestCase
{
    protected const PLAYERS = 5;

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
        $this->addFight($corsairLair, BattleHall::KIND_LAIR, $old, 9e15, [$corsair]);
        $this->addFight($playerLair, BattleHall::KIND_EXPEDITION, $old, 8e15, [$player]);
        $this->addFight($corsairPvp, BattleHall::KIND_PLAYERS, $old, 9e15, [$corsair], [$player]);

        $pve = array_column(BattleHall::fights(Universe::current(), TIMESTAMP, 0, 'pve'), 'rid');
        $players = array_column(BattleHall::fights(Universe::current(), TIMESTAMP, 0, 'players'), 'rid');

        $this->assertNotContains($corsairLair, $pve);
        $this->assertContains($playerLair, $pve);
        $this->assertContains($corsairPvp, $players);
    }

    public function testAdminFightsAreOnlyInThePlayersList(): void
    {
        [$player, , $admin] = $this->players(3);
        self::$db->update('UPDATE %%USERS%% SET authlevel = :admin WHERE id = :id;', [':admin' => AUTH_ADM, ':id' => $admin['id']]);
        $old = TIMESTAMP - BattleHall::LIST_DELAY - 60;
        $adminExpedition = md5('hall-admin-expedition');
        $adminPvp = md5('hall-admin-pvp');
        $this->addFight($adminExpedition, BattleHall::KIND_EXPEDITION, $old, 9e15, [$admin]);
        $this->addFight($adminPvp, BattleHall::KIND_PLAYERS, $old, 9e15, [$admin], [$player]);

        $this->assertNotContains($adminExpedition, array_column(BattleHall::fights(Universe::current(), TIMESTAMP, 0, 'pve'), 'rid'));
        $this->assertContains($adminPvp, array_column(BattleHall::fights(Universe::current(), TIMESTAMP, 0, 'players'), 'rid'));
    }

    public function testAdminOnlyFightsStayOutOfThePlayersList(): void
    {
        [$player, $moderator, $admin1, $admin2, $admin3] = $this->players(5);
        self::$db->update('UPDATE %%USERS%% SET authlevel = :mod WHERE id = :id;', [':mod' => AUTH_MOD, ':id' => $moderator['id']]);
        foreach ([$admin1, $admin2, $admin3] as $admin) {
            self::$db->update('UPDATE %%USERS%% SET authlevel = :admin WHERE id = :id;', [':admin' => AUTH_ADM, ':id' => $admin['id']]);
        }

        $old = TIMESTAMP - BattleHall::LIST_DELAY - 60;
        $adminVsAdmin = md5('hall-admin-vs-admin');
        $adminAcsVsAdmin = md5('hall-admin-acs-vs-admin');
        $adminAndPlayerVsAdmin = md5('hall-admin-player-vs-admin');
        $adminVsAdminAndPlayer = md5('hall-admin-vs-admin-player');
        $playerVsAdmin = md5('hall-player-vs-admin');
        $adminVsMod = md5('hall-admin-vs-mod');
        $adminVsDeleted = md5('hall-admin-vs-deleted');

        $this->addFight($adminVsAdmin, BattleHall::KIND_PLAYERS, $old, 9e15, [$admin1], [$admin2]);
        $this->addFight($adminAcsVsAdmin, BattleHall::KIND_PLAYERS, $old, 9e15, [$admin1, $admin2], [$admin3]);
        $this->addFight($adminAndPlayerVsAdmin, BattleHall::KIND_PLAYERS, $old, 9e15, [$admin1, $player], [$admin2]);
        $this->addFight($adminVsAdminAndPlayer, BattleHall::KIND_PLAYERS, $old, 9e15, [$admin1], [$admin2, $player]);
        $this->addFight($playerVsAdmin, BattleHall::KIND_PLAYERS, $old, 9e15, [$player], [$admin1]);
        $this->addFight($adminVsMod, BattleHall::KIND_PLAYERS, $old, 9e15, [$admin1], [$moderator]);
        $this->addFight($adminVsDeleted, BattleHall::KIND_PLAYERS, $old, 9e15, [$admin1], [['id' => 999999999, 'username' => 'Deleted']]);

        foreach (['units', 'date'] as $order) {
            $listed = array_column(BattleHall::fights(Universe::current(), TIMESTAMP, 0, 'players', $order), 'rid');
            $this->assertNotContains($adminVsAdmin, $listed, "Admin vs admin hidden ($order)");
            $this->assertNotContains($adminAcsVsAdmin, $listed, "Admin-only ACS hidden ($order)");
            $this->assertContains($adminAndPlayerVsAdmin, $listed, "Admin+player ACS vs admin shown ($order)");
            $this->assertContains($adminVsAdminAndPlayer, $listed, "Admin vs admin+player ACS shown ($order)");
            $this->assertContains($playerVsAdmin, $listed, "Player vs admin shown ($order)");
            $this->assertContains($adminVsMod, $listed, "Admin vs moderator shown ($order)");
            $this->assertContains($adminVsDeleted, $listed, "Admin vs deleted user shown ($order)");
        }
    }

    /**
     * @param list<array<string, mixed>> $attackers
     * @param list<array<string, mixed>> $defenders
     */
    private function addFight(string $reportId, int $kind, int $time, float $units, array $attackers, array $defenders = []): void
    {
        $hasCorsair = false;
        foreach (array_merge($attackers, $defenders) as $participant) {
            if (!empty($participant['class_corsair'])) {
                $hasCorsair = true;
            }
        }
        $sides = [
            array_map(static fn (array $p): array => ['player' => $p], $attackers),
            array_map(static fn (array $p): array => ['player' => $p], $defenders),
        ];
        self::$db->insert('INSERT INTO %%TOPKB%% (rid, units, result, time, universe, kind, category)
            VALUES (:id, :units, :result, :time, :universe, :kind, :category);', [
            ':id' => $reportId, ':units' => $units, ':result' => 'a', ':time' => $time,
            ':universe' => Universe::current(), ':kind' => $kind,
            ':category' => match ($kind) {
                BattleHall::KIND_LAIR => BattleHall::lairCategory($sides),
                BattleHall::KIND_EXPEDITION => BattleHall::pveCategory($hasCorsair),
                default => BattleHall::LISTS['players'],
            },
        ]);
        foreach ([BattleHall::ROLE_ATTACKER => $attackers, BattleHall::ROLE_DEFENDER => $defenders] as $role => $side) {
            foreach ($side as $participant) {
                self::$db->insert('INSERT INTO %%TOPKB_USERS%% (rid, uid, username, role) VALUES (:id, :uid, :name, :role);', [
                    ':id' => $reportId, ':uid' => $participant['id'], ':name' => $participant['username'], ':role' => $role,
                ]);
            }
        }
    }
}
