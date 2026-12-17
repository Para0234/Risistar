<?php

namespace Risistar\Tests\Integration;

/** Deleting the founder of an alliance that still has members hands it to the oldest of them. */
class AllianceFounderDeletionTest extends IntegrationTestCase
{
    public function testTheOldestMemberBecomesTheOwner(): void
    {
        [$founder] = $this->createPlayer();
        [$first] = $this->createPlayer();
        [$second] = $this->createPlayer();

        self::$db->insert('INSERT INTO %%ALLIANCE%% SET ally_name = :name, ally_tag = :tag, ally_owner = :owner,
            ally_register_time = :time, ally_members = 3, ally_universe = 1;',
            [':name' => 'Test' . bin2hex(random_bytes(4)), ':tag' => 'T' . bin2hex(random_bytes(3)), ':owner' => $founder['id'], ':time' => TIMESTAMP]);
        $allianceId = (int) self::$db->lastInsertId();
        try {
            foreach ([[$founder, 100], [$first, 300], [$second, 200]] as [$user, $joined]) {
                self::$db->update('UPDATE %%USERS%% SET ally_id = :ally, ally_register_time = :time WHERE id = :id;',
                    [':ally' => $allianceId, ':time' => TIMESTAMP - $joined, ':id' => $user['id']]);
            }

            \PlayerUtil::deletePlayer((int) $founder['id']);

            $alliance = self::$db->selectSingle('SELECT ally_owner, ally_members FROM %%ALLIANCE%% WHERE id = :id;', [':id' => $allianceId]);
            $this->assertEquals($first['id'], $alliance['ally_owner'], 'the member who joined first');
            $this->assertEquals(2, $alliance['ally_members']);
        } finally {
            self::$db->update('UPDATE %%USERS%% SET ally_id = 0 WHERE ally_id = :ally;', [':ally' => $allianceId]);
            self::$db->delete('DELETE FROM %%ALLIANCE%% WHERE id = :id;', [':id' => $allianceId]);
        }
    }
}
