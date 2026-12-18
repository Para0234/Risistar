<?php

namespace Risistar\Tests\Integration;

use BattleHall;
use ShowBattleHallPage;
use ShowRaportPage;
use Universe;

/**
 * Integration tests for opening combat reports and for the in-game battle hall list.
 */
class BattleReportAccessTest extends GamePageTestCase
{
    private array $users = [];
    private string $reportId = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowRaportPage.class.php';
        require_once self::rootPath() . 'includes/pages/game/ShowBattleHallPage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->users = $this->players(3);
        $this->reportId = md5('battle-report-access-test');
        self::$db->insert('INSERT INTO %%RW%% (rid, raport, time, attacker, defender) VALUES (:id, :report, :time, :attacker, :defender);', [
            ':id' => $this->reportId,
            ':report' => serialize(['time' => TIMESTAMP, 'result' => 'a', 'rounds' => [],
                'debris' => [901 => 0, 902 => 0], 'steal' => [901 => 0, 902 => 0, 903 => 0]]),
            ':time' => TIMESTAMP,
            ':attacker' => $this->users[0]['id'],
            ':defender' => $this->users[1]['id'],
        ]);
        $GLOBALS['_REQUEST'] = ['raport' => $this->reportId];
        $this->setUser($this->users[2]);
    }

    public function testReportNotInTheBattleHallIsNotShown(): void
    {
        $this->openFromBattleHall();

        $this->assertArrayNotHasKey('Raport', $this->assigned);

        // Nor one that does not exist.
        $GLOBALS['_REQUEST']['raport'] = md5('missing-report');
        $this->openFromBattleHall();
        $this->assertArrayNotHasKey('Raport', $this->assigned);
    }

    public function testReportInTheBattleHallIsShown(): void
    {
        // The battle hall view has no delay: a fight added just now can be opened.
        $this->addToBattleHall($this->reportId, TIMESTAMP, 100);

        $this->openFromBattleHall();

        $this->assertSame('a', $this->assigned['Raport']['result']);
    }

    public function testReportFromAnotherUniverseIsNotShown(): void
    {
        $this->addToBattleHall($this->reportId, TIMESTAMP, 100, $this->otherUniverse());

        $this->openFromBattleHall();

        $this->assertArrayNotHasKey('Raport', $this->assigned);
    }

    public function testOutsiderIsSentToTheBattleHallView(): void
    {
        // Inside the list delay too: the fight is not listed yet, but the report link works.
        $this->addToBattleHall($this->reportId, TIMESTAMP, 100);

        $this->openReport();

        $this->assertSame('game.php?page=raport&mode=battlehall&raport=' . $this->reportId, $this->redirected);
        $this->assertArrayNotHasKey('Raport', $this->assigned);
    }

    public function testOutsiderGetsNotFoundForReportNotInTheBattleHall(): void
    {
        $this->openReport();

        $this->assertNotFound();

        // Listed in the battle hall, but the report itself is gone.
        $this->message = null;
        $this->addToBattleHall(md5('missing-report'), TIMESTAMP, 100);
        $GLOBALS['_REQUEST']['raport'] = md5('missing-report');
        $this->openReport();
        $this->assertNotFound();
    }

    public function testOutsiderGetsNotFoundForReportInAnotherUniverseBattleHall(): void
    {
        $this->addToBattleHall($this->reportId, TIMESTAMP, 100, $this->otherUniverse());

        $this->openReport();

        $this->assertNotFound();
    }

    public function testParticipantsStillSeeTheReport(): void
    {
        $this->addToBattleHall($this->reportId, TIMESTAMP, 100);

        foreach ([$this->users[0], $this->users[1]] as $participant) {
            $this->setUser($participant);
            $this->assigned = [];
            $this->displayed = null;

            $this->openReport();

            $this->assertNull($this->redirected);
            $this->assertSame('a', $this->assigned['Raport']['result']);
        }
    }

    public function testAdminStillSeesTheReport(): void
    {
        $this->addToBattleHall($this->reportId, TIMESTAMP, 100);
        $this->setUser(['authlevel' => 3] + $this->users[2]);

        $this->openReport();

        $this->assertNull($this->redirected);
        $this->assertSame('a', $this->assigned['Raport']['result']);
    }

    public function testAttackerStillLosesContactWhenDestroyedInTheFirstRound(): void
    {
        self::$db->update('UPDATE %%RW%% SET raport = :report WHERE rid = :id;', [
            ':id' => $this->reportId,
            ':report' => serialize(['time' => TIMESTAMP, 'result' => 'r', 'rounds' => [[], []],
                'debris' => [901 => 0, 902 => 0], 'steal' => [901 => 0, 902 => 0, 903 => 0]]),
        ]);
        $this->addToBattleHall($this->reportId, TIMESTAMP, 100);
        $this->setUser($this->users[0]);

        $this->openReport();

        $this->assertNull($this->redirected);
        $this->assertSame($GLOBALS['LNG']['sys_raport_lost_contact'], $this->message);
        $this->assertArrayNotHasKey('Raport', $this->assigned);
    }

    public function testFirstRoundLossShowsOnlyLostContactInTheBattleHallViewDuringTheDelay(): void
    {
        // The attacker could otherwise read the defense through the public link right away.
        $this->loseInTheFirstRound(TIMESTAMP - 60);

        foreach ([$this->users[0], $this->users[2]] as $viewer) {
            $this->setUser($viewer);
            $this->assigned = [];
            $this->message = null;

            $this->openFromBattleHall();

            $this->assertSame($GLOBALS['LNG']['sys_raport_lost_contact'], $this->message);
            $this->assertArrayNotHasKey('Raport', $this->assigned);
        }
    }

    public function testFirstRoundLossIsShownInTheBattleHallViewOnceListed(): void
    {
        $this->loseInTheFirstRound(TIMESTAMP - BattleHall::LIST_DELAY - 60);

        $this->openFromBattleHall();

        $this->assertSame('r', $this->assigned['Raport']['result']);
    }

    public function testAdminSeesAFirstRoundLossInTheBattleHallViewDuringTheDelay(): void
    {
        $this->loseInTheFirstRound(TIMESTAMP - 60);
        $this->setUser(['authlevel' => 3] + $this->users[2]);

        $this->openFromBattleHall();

        $this->assertSame('r', $this->assigned['Raport']['result']);
    }

    public function testTheFleetMapFollowsTheReportRules(): void
    {
        require_once self::rootPath() . 'includes/classes/FleetMap.class.php';
        $this->loseInTheFirstRound(TIMESTAMP);
        self::$db->delete('DELETE FROM %%TOPKB%% WHERE rid = :id;', [':id' => $this->reportId]);

        $this->assertArrayHasKey('refused', \FleetMap::fight($this->reportId, ['authlevel' => AUTH_ADM] + $this->users[0]));
        $this->assertArrayNotHasKey('refused', \FleetMap::fight($this->reportId, ['authlevel' => AUTH_ADM] + $this->users[1]));
        $this->assertArrayNotHasKey('refused', \FleetMap::fight($this->reportId, ['authlevel' => AUTH_ADM] + $this->users[2]));
    }

    private function loseInTheFirstRound(int $time): void
    {
        self::$db->update('UPDATE %%RW%% SET raport = :report, time = :time WHERE rid = :id;', [
            ':id' => $this->reportId,
            ':time' => $time,
            ':report' => serialize(['time' => $time, 'result' => 'r', 'units' => [0, 0], 'rounds' => [[], []],
                'debris' => [901 => 0, 902 => 0], 'steal' => [901 => 0, 902 => 0, 903 => 0]]),
        ]);
        $this->addToBattleHall($this->reportId, $time, 100);
    }

    public function testListShowsOnlyFightsOlderThanTheDelay(): void
    {
        $recent = md5('battle-hall-recent');
        $old = md5('battle-hall-old');
        $older = md5('battle-hall-older');
        $this->addToBattleHall($recent, TIMESTAMP - BattleHall::LIST_DELAY + 60, 3e15);
        $this->addToBattleHall($old, TIMESTAMP - BattleHall::LIST_DELAY - 60, 1e15);
        $this->addToBattleHall($older, TIMESTAMP - BattleHall::LIST_DELAY - 120, 2e15);

        $this->assertSame([$older, $old], $this->listed([$recent, $old, $older], 'units'));
        $this->assertSame([$old, $older], $this->listed([$recent, $old, $older], 'date'));
    }

    public function testLairAndExpeditionFightsHaveTheirOwnList(): void
    {
        $players = md5('battle-hall-players');
        $lair = md5('battle-hall-lair');
        $expedition = md5('battle-hall-expedition');
        $listed = TIMESTAMP - BattleHall::LIST_DELAY - 60;
        $this->addToBattleHall($players, $listed, 1e15);
        $this->addToBattleHall($lair, $listed, 3e15, null, BattleHall::KIND_LAIR);
        $this->addToBattleHall($expedition, $listed, 2e15, null, BattleHall::KIND_EXPEDITION);
        $all = [$players, $lair, $expedition];

        $this->assertSame([$players], $this->listed($all, 'units'));
        $this->assertSame([$lair, $expedition], $this->listed($all, 'units', 'pve'));
        $this->assertSame([$players], $this->listed($all, 'units', 'anything else'));
    }

    private function addToBattleHall(string $reportId, int $time, float $units, ?int $universe = null, int $kind = BattleHall::KIND_PLAYERS): void
    {
        self::$db->insert('INSERT INTO %%TOPKB%% (rid, units, result, time, universe, kind, category) VALUES (:id, :units, :result, :time, :universe, :kind, :category);', [
            ':id' => $reportId,
            ':units' => $units,
            ':result' => 'a',
            ':time' => $time,
            ':universe' => $universe ?? Universe::current(),
            ':kind' => $kind, ':category' => $kind === BattleHall::KIND_PLAYERS ? 0 : 1,
        ]);
    }

    private function otherUniverse(): int
    {
        return Universe::current() === 1 ? 2 : 1;
    }

    private function assertNotFound(): void
    {
        $this->assertNull($this->redirected);
        $this->assertSame($GLOBALS['LNG']['sys_raport_not_found'], $this->message);
        $this->assertArrayNotHasKey('Raport', $this->assigned);
    }

    /**
     * The given reports in the order the in-game battle hall lists them.
     */
    private function listed(array $reportIds, string $order, string $list = 'players'): array
    {
        $GLOBALS['_REQUEST'] = ['order' => $order, 'list' => $list];
        $this->callPage($this->page(ShowBattleHallPage::class), 'show');

        return array_values(array_intersect(array_column($this->assigned['rows'], 'rid'), $reportIds));
    }

    private function openFromBattleHall(): void
    {
        $this->callPage($this->page(ShowRaportPage::class, ['setWindow']), 'battlehall');
    }

    private function openReport(): void
    {
        $this->callPage($this->page(ShowRaportPage::class, ['setWindow']), 'show');
    }
}
