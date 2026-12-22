<?php

namespace Risistar\Tests\Integration;

use ReflectionMethod;
use ReflectionProperty;
use ShowAlliancePage;
use Universe;

/**
 * Integration tests for the alliance admin actions and applications.
 * Players 0 and 1 are in the alliance, player 0 is the founder. Player 2 is in no alliance.
 */
class AllianceAdminTest extends GamePageTestCase
{
    private array $users = [];
    private int $allianceId = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowAlliancePage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->users = $this->players(3);
        $this->allianceId = $this->createAlliance($this->users[0]['id']);
        $this->setAlliance(0, $this->allianceId);
        $this->setAlliance(1, $this->allianceId);
        $this->setAlliance(2, 0);
        $this->setUser($this->users[0]);
    }

    public function testSearchMatchesPartialNamesAndTagsWithLiteralWildcards(): void
    {
        $this->setUser($this->users[2]);
        self::$db->update('UPDATE %%ALLIANCE%% SET ally_name = :name, ally_tag = :tag WHERE id = :id;',
            [':name' => 'Sonnet QA Flotte', ':tag' => 'SQA', ':id' => $this->allianceId]);
        foreach (['net QA' => true, 'SQA' => true, 'S%nnet' => false, 'S_A' => false] as $term => $expected) {
            $GLOBALS['_REQUEST'] = ['searchtext' => $term];
            $this->callPage($this->page(ShowAlliancePage::class), 'search');
            $this->assertSame($expected, in_array($this->allianceId, array_column($this->assigned['searchList'], 'id')));
        }
    }

    public function testAnUnknownAllianceShowsTheGameMessage(): void
    {
        $this->setUser($this->users[2]);
        foreach ([['info', 999999999], ['info', 0], ['apply', 999999999]] as [$mode, $id]) {
            $this->message = null;
            $GLOBALS['_REQUEST'] = ['id' => $id];
            $this->callPage($this->page(ShowAlliancePage::class), $mode);
            $this->assertSame($GLOBALS['LNG']['al_not_exists'], $this->message, $mode . ' ' . $id);
        }
    }

    public function testPlayerWithoutAllianceCannotOpenTheAdminPages(): void
    {
        $this->setUser($this->users[2]);
        $GLOBALS['_REQUEST'] = ['action' => 'overview'];

        $this->callPage($this->page(ShowAlliancePage::class), 'admin');

        $this->assertNull($this->displayed);
    }

    public function testMemberCannotEditTheOverview(): void
    {
        $before = $this->alliance();
        $this->setUser($this->users[1]);

        $this->editOverview();

        $this->assertSame($before, $this->alliance());
    }

    public function testFounderCanEditTheOverview(): void
    {
        $this->editOverview();

        $this->assertSame('New description', $this->alliance()['ally_description']);
    }

    public function testALinkCannotEditTheOverview(): void
    {
        $before = $this->alliance();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->editOverview();

        $this->assertSame($before, $this->alliance());
    }

    public function testMemberWithTheAdminRightCanEditTheOverview(): void
    {
        $this->setRank(1, $this->createRank($this->allianceId, 'ADMIN'));
        $this->setUser($this->users[1]);

        $this->editOverview();

        $this->assertSame('New description', $this->alliance()['ally_description']);
    }

    public function testARefusedLogoKeepsThePreviousOne(): void
    {
        self::$db->update('UPDATE %%ALLIANCE%% SET ally_image = :image WHERE id = :id;',
            [':image' => 'https://i.imgur.com/old.png', ':id' => $this->allianceId]);
        $GLOBALS['_REQUEST'] = ['action' => 'overview', 'send' => 1, 'text' => 'x', 'ally_max_members' => 10,
            'image' => 'https://evil.example.com/track.png'];

        $this->runAdminAction();

        $this->assertSame('https://i.imgur.com/old.png', $this->alliance()['ally_image']);
        $this->assertTrue($this->assigned['imageRefused']);
    }

    public function testAnAllowedLogoIsSaved(): void
    {
        $GLOBALS['_REQUEST'] = ['action' => 'overview', 'send' => 1, 'text' => 'x', 'ally_max_members' => 10,
            'image' => 'https://i.imgur.com/logo.png'];

        $this->runAdminAction();

        $this->assertSame('https://i.imgur.com/logo.png', $this->alliance()['ally_image']);
        $this->assertFalse($this->assigned['imageRefused']);
    }

    public function testOverviewRejectsTagAndNameOutsideLengthLimits(): void
    {
        $before = $this->alliance();

        foreach (['AB', 'ABCDEFGH'] as $badTag) {
            $GLOBALS['_REQUEST'] = ['action' => 'overview', 'send' => 1, 'ally_tag' => $badTag, 'ally_max_members' => 10];
            $this->runAdminAction();
            $this->assertSame($before['ally_tag'], $this->alliance()['ally_tag'], "tag '$badTag' should be rejected");
        }

        foreach (['AB', str_repeat('A', 26)] as $badName) {
            $GLOBALS['_REQUEST'] = ['action' => 'overview', 'send' => 1, 'ally_name' => $badName, 'ally_max_members' => 10];
            $this->runAdminAction();
            $this->assertSame($before['ally_name'], $this->alliance()['ally_name'], "name '$badName' should be rejected");
        }

        $GLOBALS['_REQUEST'] = ['action' => 'overview', 'send' => 1, 'ally_tag' => 'TAG1234', 'ally_name' => str_repeat('B', 25), 'ally_max_members' => 10];
        $this->runAdminAction();
        $this->assertSame('TAG1234', $this->alliance()['ally_tag']);
        $this->assertSame(str_repeat('B', 25), $this->alliance()['ally_name']);
    }

    public function testFounderCannotTransferToAPlayerOutsideTheAlliance(): void
    {
        $this->assertTransferRefused($this->users[2]['id']);
    }

    public function testFounderCannotTransferToAMemberWithoutTheTransferRank(): void
    {
        $this->assertTransferRefused($this->users[1]['id']);
    }

    public function testRankOfAnotherAllianceDoesNotAllowTheTransfer(): void
    {
        $this->setRank(1, $this->createRank($this->createAlliance($this->users[2]['id']), 'TRANSFER'));

        $this->assertTransferRefused($this->users[1]['id']);
    }

    public function testFounderCanTransferToAMemberWithTheTransferRank(): void
    {
        $member = ShowAlliancePage::createDefaultRanks($this->allianceId, 'Membre', 'Leader');
        $this->setRank(1, $this->createRank($this->allianceId, 'TRANSFER'));
        $GLOBALS['_REQUEST'] = ['action' => 'transfer', 'newleader' => $this->users[1]['id']];

        $this->runAdminAction();

        $this->assertSame((int) $this->users[1]['id'], (int) $this->alliance()['ally_owner']);
        $this->assertSame(0, $this->rankOf(1));
        $this->assertSame($member, $this->rankOf(0));
    }

    public function testTransferListOnlyShowsMembersWithTheTransferRank(): void
    {
        $this->setRank(1, $this->createRank($this->createAlliance($this->users[2]['id']), 'TRANSFER'));
        $GLOBALS['_REQUEST'] = ['action' => 'transfer'];

        $this->runAdminAction();

        $this->assertSame([], $this->assigned['transferUserList']);
    }

    public function testFounderCannotBeKicked(): void
    {
        $this->setRank(1, $this->createRank($this->allianceId, 'KICK'));
        $this->setUser($this->users[1]);
        $GLOBALS['_REQUEST'] = ['action' => 'membersKick', 'id' => $this->users[0]['id']];

        $this->runAdminAction();

        $this->assertSame($this->allianceId, $this->allianceOf(0));
    }

    public function testOtherAllianceApplicationCannotBeOpened(): void
    {
        $id = $this->createApplication($this->createAlliance($this->users[1]['id']));
        $GLOBALS['_REQUEST'] = ['action' => 'detailApply', 'id' => $id];

        $this->runAdminAction();

        $this->assertArrayNotHasKey('applyDetail', $this->assigned);

        // The alliance's own application opens.
        $this->assigned = [];
        $GLOBALS['_REQUEST'] = ['action' => 'detailApply', 'id' => $this->createApplication($this->allianceId)];
        $this->runAdminAction();
        $this->assertSame($this->users[2]['username'], $this->assigned['applyDetail']['username']);
    }

    public function testOtherAllianceApplicationCannotBeAccepted(): void
    {
        $this->assertOtherAllianceApplicationUnchanged('yes');
        $this->assertOtherAllianceApplicationUnchanged('no');
    }

    public function testAcceptanceCannotReplaceAnotherAlliance(): void
    {
        $id = $this->createApplication($this->allianceId);
        $other = $this->createAlliance($this->users[2]['id']);
        $this->setAlliance(2, $other);

        $this->answer($id, 'yes');

        $this->assertSame($other, $this->allianceOf(2));
        $this->assertSame(2, (int) $this->alliance()['ally_members']);
        $this->assertSame([], $this->application($id));
    }

    public function testOwnApplicationCanBeAccepted(): void
    {
        $id = $this->createApplication($this->allianceId);

        $this->answer($id, 'yes');

        $this->assertSame($this->allianceId, $this->allianceOf(2));
        $this->assertSame([], $this->application($id));
        $this->assertSame(3, (int) $this->alliance()['ally_members']);
    }

    public function testNewAllianceStartsWithMembreAndLeaderRanks(): void
    {
        $this->setUser($this->users[2]);
        $GLOBALS['_REQUEST'] = ['action' => 'send', 'atag' => 'NEWT', 'aname' => 'New alliance'];

        $this->callPage($this->page(ShowAlliancePage::class), 'create');

        $alliance = self::$db->selectSingle('SELECT * FROM %%ALLIANCE%% WHERE ally_tag = :tag;', [':tag' => 'NEWT']);
        $ranks = self::$db->select('SELECT * FROM %%ALLIANCE_RANK%% WHERE allianceID = :id ORDER BY rankID;', [':id' => $alliance['id']]);
        $this->assertCount(2, $ranks);
        foreach (['MEMBERLIST', 'ONLINESTATE', 'TRANSFER', 'SEEAPPLY', 'MANAGEAPPLY', 'ROUNDMAIL', 'ADMIN', 'KICK', 'DIPLOMATIC', 'RANKS', 'MANAGEUSERS', 'EVENTS'] as $right) {
            $this->assertSame(1, (int) $ranks[0][$right], 'Leader: ' . $right);
            $this->assertSame(in_array($right, ['MEMBERLIST', 'ONLINESTATE', 'EVENTS'], true) ? 1 : 0, (int) $ranks[1][$right], 'Membre: ' . $right);
        }
        $this->assertSame((int) $ranks[1]['rankID'], (int) $alliance['ally_member_rank']);
        // The founder keeps the founder's place, above every rank.
        $this->assertSame((int) $alliance['id'], $this->allianceOf(2));
        $this->assertSame(0, $this->rankOf(2));
    }

    public function testAcceptedApplicantGetsTheMembreRank(): void
    {
        $member = \ShowAlliancePage::createDefaultRanks($this->allianceId, 'Membre', 'Leader');
        $id = $this->createApplication($this->allianceId);

        $this->answer($id, 'yes');

        $this->assertSame($member, $this->rankOf(2));
    }

    public function testDeletingTheMembreRankLetsNewMembersJoinWithoutRank(): void
    {
        $member = \ShowAlliancePage::createDefaultRanks($this->allianceId, 'Membre', 'Leader');
        $GLOBALS['_REQUEST'] = ['action' => 'permissionsSend', 'deleteRank' => $member];
        $this->runAdminAction();

        $this->assertSame(0, (int) $this->alliance()['ally_member_rank']);
        $id = $this->createApplication($this->allianceId);
        $this->answer($id, 'yes');
        $this->assertSame(0, $this->rankOf(2));
    }

    public function testOwnApplicationCanBeRejected(): void
    {
        $id = $this->createApplication($this->allianceId);

        $this->answer($id, 'no');

        $this->assertSame(0, $this->allianceOf(2));
        $this->assertSame([], $this->application($id));
    }

    public function testFullAllianceCannotAcceptAndKeepsTheApplication(): void
    {
        $id = $this->createApplication($this->allianceId);

        $this->withUniverseMemberLimit(2, fn () => $this->answer($id, 'yes'));

        $this->assertSame(0, $this->allianceOf(2));
        $this->assertNotSame([], $this->application($id));
        $this->assertSame(2, (int) $this->alliance()['ally_members']);
    }

    public function testAcceptanceMadeMeanwhileFromAnotherSessionCountsTowardTheLimit(): void
    {
        $this->assertAcceptanceBlockedAfterChange('ally_members', 3);
    }

    public function testLeaderLoweringTheLimitWhileAnApplicationIsOpenBlocksAcceptance(): void
    {
        $this->assertAcceptanceBlockedAfterChange('ally_max_members', 2);
    }

    private function assertAcceptanceBlockedAfterChange(string $column, int $value): void
    {
        $id = $this->createApplication($this->allianceId);

        $this->withUniverseMemberLimit(3, function () use ($id, $column, $value) {
            $GLOBALS['_REQUEST'] = ['action' => 'sendAnswerToApply', 'id' => $id, 'answer' => 'yes', 'text' => 'Response'];
            $page = $this->page(ShowAlliancePage::class);
            (new ReflectionProperty(ShowAlliancePage::class, 'hasAlliance'))->setValue($page, true);
            (new ReflectionMethod(ShowAlliancePage::class, 'setAllianceData'))->invoke($page, $this->allianceId);
            self::$db->update("UPDATE %%ALLIANCE%% SET $column = :value WHERE id = :id;",
                [':value' => $value, ':id' => $this->allianceId]);
            $this->callPage($page, 'admin');
        });

        $this->assertSame(0, $this->allianceOf(2));
        $this->assertNotSame([], $this->application($id));
    }

    public function testFullAllianceRefusesNewApplications(): void
    {
        $this->setUser($this->users[2]);
        $GLOBALS['_REQUEST'] = ['id' => $this->allianceId, 'text' => 'Let me in'];

        $this->withUniverseMemberLimit(2, fn () => $this->callPage($this->page(ShowAlliancePage::class), 'apply'));

        $this->assertSame([], self::$db->select('SELECT * FROM %%ALLIANCE_REQUEST%% WHERE userId = :id;', [':id' => $this->users[2]['id']]));
    }

    public function testLeaderLimitStaysUnderTheUniverseLimit(): void
    {
        $GLOBALS['_REQUEST'] = ['action' => 'overview', 'send' => 1, 'text' => 'New description', 'ally_max_members' => 50];

        $this->withUniverseMemberLimit(10, fn () => $this->runAdminAction());

        $this->assertSame(10, (int) $this->alliance()['ally_max_members']);
    }

    public function testPlayerInAnAllianceCannotApply(): void
    {
        $otherAlliance = $this->createAlliance($this->users[2]['id']);
        $this->setUser($this->users[1]);
        $GLOBALS['_REQUEST'] = ['id' => $otherAlliance, 'text' => 'Let me in'];
        $page = $this->page(ShowAlliancePage::class);
        (new ReflectionProperty(ShowAlliancePage::class, 'hasAlliance'))->setValue($page, true);

        $this->callPage($page, 'apply');

        $this->assertSame([], self::$db->select('SELECT * FROM %%ALLIANCE_REQUEST%% WHERE userId = :id;', [':id' => $this->users[1]['id']]));
    }

    private function editOverview(): void
    {
        $GLOBALS['_REQUEST'] = ['action' => 'overview', 'send' => 1, 'text' => 'New description', 'ally_max_members' => 10];
        $this->runAdminAction();
    }

    private function assertTransferRefused(int $target): void
    {
        $before = $this->alliance();
        $ranks = self::$db->select('SELECT id, ally_rank_id FROM %%USERS%% ORDER BY id;');
        $GLOBALS['_REQUEST'] = ['action' => 'transfer', 'newleader' => $target];

        $this->runAdminAction();

        $this->assertSame($before, $this->alliance());
        $this->assertSame($ranks, self::$db->select('SELECT id, ally_rank_id FROM %%USERS%% ORDER BY id;'));
    }

    private function assertOtherAllianceApplicationUnchanged(string $answer): void
    {
        $id = $this->createApplication($this->createAlliance($this->users[1]['id']));
        $application = $this->application($id);
        $player = $this->player(2);
        $alliance = $this->alliance();
        $messages = self::$db->select('SELECT message_id FROM %%MESSAGES%% ORDER BY message_id;');

        $this->answer($id, $answer);

        $this->assertSame($application, $this->application($id));
        $this->assertSame($player, $this->player(2));
        $this->assertSame($alliance, $this->alliance());
        $this->assertSame($messages, self::$db->select('SELECT message_id FROM %%MESSAGES%% ORDER BY message_id;'));
    }

    private function withUniverseMemberLimit(int $limit, callable $action): void
    {
        $config = \Config::get();
        $before = (int) $config->alliance_max_members;
        $config->alliance_max_members = $limit;
        try {
            $action();
        } finally {
            $config->alliance_max_members = $before;
        }
    }

    private function runAdminAction(): void
    {
        $page = $this->page(ShowAlliancePage::class);
        (new ReflectionProperty(ShowAlliancePage::class, 'hasAlliance'))->setValue($page, true);
        (new ReflectionMethod(ShowAlliancePage::class, 'setAllianceData'))->invoke($page, $this->allianceId);
        $this->callPage($page, 'admin');
    }

    private function answer(int $id, string $answer): void
    {
        $GLOBALS['_REQUEST'] = ['action' => 'sendAnswerToApply', 'id' => $id, 'answer' => $answer, 'text' => 'Response'];
        $this->runAdminAction();
    }

    private function createAlliance(int $owner): int
    {
        self::$db->insert('INSERT INTO %%ALLIANCE%% (ally_name, ally_tag, ally_owner, ally_members, ally_register_time, ally_universe) VALUES (:name, :tag, :owner, 2, :time, :universe);',
            [':name' => 'Test alliance ' . $owner, ':tag' => 'T' . $owner, ':owner' => $owner, ':time' => TIMESTAMP, ':universe' => Universe::current()]);
        return (int) self::$db->lastInsertId();
    }

    private function createRank(int $alliance, string $right): int
    {
        self::$db->insert('INSERT INTO %%ALLIANCE_RANK%% (allianceID, rankName, ' . $right . ') VALUES (:alliance, :name, 1);',
            [':alliance' => $alliance, ':name' => 'Test rank']);
        return (int) self::$db->lastInsertId();
    }

    private function createApplication(int $alliance): int
    {
        self::$db->insert('INSERT INTO %%ALLIANCE_REQUEST%% (userId, allianceId, text, time) VALUES (:user, :alliance, :text, :time);',
            [':user' => $this->users[2]['id'], ':alliance' => $alliance, ':text' => 'Private application', ':time' => TIMESTAMP]);
        return (int) self::$db->lastInsertId();
    }

    private function setAlliance(int $index, int $alliance): void
    {
        self::$db->update('UPDATE %%USERS%% SET ally_id = :alliance, ally_rank_id = 0 WHERE id = :id;',
            [':alliance' => $alliance, ':id' => $this->users[$index]['id']]);
        $this->users[$index]['ally_id'] = $alliance;
        $this->users[$index]['ally_rank_id'] = 0;
    }

    private function setRank(int $index, int $rank): void
    {
        self::$db->update('UPDATE %%USERS%% SET ally_rank_id = :rank WHERE id = :id;', [':rank' => $rank, ':id' => $this->users[$index]['id']]);
        $this->users[$index]['ally_rank_id'] = $rank;
    }

    private function alliance(): array
    {
        return self::$db->selectSingle('SELECT * FROM %%ALLIANCE%% WHERE id = :id;', [':id' => $this->allianceId]);
    }

    private function application(int $id): array
    {
        return self::$db->selectSingle('SELECT * FROM %%ALLIANCE_REQUEST%% WHERE applyID = :id;', [':id' => $id]) ?: [];
    }

    private function player(int $index): array
    {
        return self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $this->users[$index]['id']]);
    }

    private function allianceOf(int $index): int
    {
        return (int) $this->player($index)['ally_id'];
    }

    private function rankOf(int $index): int
    {
        return (int) $this->player($index)['ally_rank_id'];
    }
}
