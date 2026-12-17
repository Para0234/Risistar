<?php

/** Hourly samples of the published player ranking, kept 24 h; the UTC midnight sample stays all season. */
final class RankingHistory
{
    public static function capture(int $now): void
    {
        $db = Database::get();
        // UTC hours avoid DST jumps.
        $hour = intdiv($now, 3600);
        // The statistics job runs several times an hour. Only the first run writes.
        if ($db->selectSingle('SELECT 1 FROM %%RANKING_HOURLY%% WHERE hour_id = :hour LIMIT 1', [':hour' => $hour])) {
            return;
        }

        $db->insert('INSERT IGNORE INTO %%RANKING_HOURLY%% (hour_id, universe, id_owner, points, position)
            SELECT :hour, universe, id_owner, total_points, total_rank
            FROM %%STATPOINTS%% WHERE stat_type = 1 AND total_rank > 0', [':hour' => $hour]);
        // The page compares with the sample from the same hour yesterday, the admin page with older midnights.
        $db->delete('DELETE FROM %%RANKING_HOURLY%% WHERE hour_id < :first AND hour_id % 24 <> 0', [':first' => $hour - 24]);
    }
}
