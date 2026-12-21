<?php

/**
 *  2Moons 
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.0
 * @link https://github.com/jkroepke/2Moons
 */


class ShowStatisticsPage extends AbstractGamePage
{
    public static $requireModule = MODULE_STATISTICS;

	function __construct() 
	{
		parent::__construct();
	}

    function show()
    {
        global $USER, $LNG;

        $who = HTTP::_GP('who', 1) === 2 ? 2 : 1;
        $type = HTTP::_GP('type', 1);
        $range = max(1, HTTP::_GP('range', 1));
        $categories = [1 => 'total', 2 => 'fleet', 3 => 'tech', 4 => 'build', 5 => 'defs'];
        if (!isset($categories[$type])) {
            $type = 1;
        }
        $rank = $categories[$type].'_rank';
        $oldRank = $categories[$type].'_old_rank';
        // Preserve the single public total for players, even when sorted by another category.
        $points = $who === 1 ? 'total_points' : $categories[$type].'_points';

        $db = Database::get();
        $config = Config::get();
        $params = [':universe' => Universe::current()];
        require_once 'includes/classes/Cronjob.class.php';
        require_once 'includes/classes/class.statbuilder.php';
        $updated = Cronjob::getLastExecutionTime('statistic');
        if ($who === 1) {
            $fields = 'u.id, u.username AS name, u.ally_id, u.authlevel, u.bana, u.class_corsair, a.ally_tag';
            $from = 'FROM %%STATPOINTS%% s INNER JOIN %%USERS%% u ON u.id = s.id_owner
                LEFT JOIN %%ALLIANCE%% a ON a.id = u.ally_id';
            if ($type === 1) {
                // Live score against the sample from 24 h before the newest one. The newest sample is
                // the hour of the published ranking (the cron log time is not stored in UTC).
                $fields .= ', h.points AS day_points, h.position AS day_position';
                $from .= ' LEFT JOIN %%RANKING_HOURLY%% h
                    ON h.hour_id = (SELECT MAX(hour_id) FROM %%RANKING_HOURLY%%) - 24
                    AND h.universe = s.universe AND h.id_owner = s.id_owner';
            }
            $from .= ' WHERE s.universe = :universe AND s.stat_type = 1';
            // Apply visibility before counting and paginating, including the last partial page.
            if ($config->ranking_corsair == 2) {
                $from .= ' AND u.class_corsair = 0';
            }
            if ($config->stat) {
                if ($config->ranking_staff == 2) {
                    $from .= ' AND (u.class_corsair = 1 OR u.authlevel < :staffLevel OR u.authlevel >= '.AUTH_ADM.')';
                    $params[':staffLevel'] = max(AUTH_MOD, (int) $config->stat_level);
                }
                if ($config->ranking_admin == 2) {
                    $from .= ' AND (u.class_corsair = 1 OR u.authlevel < :adminLevel)';
                    $params[':adminLevel'] = max(AUTH_ADM, (int) $config->stat_level);
                }
            }
            // Every listed row, the unranked ones at the bottom included.
            $total = (int) $db->selectSingle("SELECT COUNT(*) AS n $from", $params, 'n');
        } else {
            $fields = 'a.id, a.ally_name AS name, a.ally_tag, a.ally_members';
            $from = 'FROM %%STATPOINTS%% s INNER JOIN %%ALLIANCE%% a ON a.id = s.id_owner
                WHERE s.universe = :universe AND s.stat_type = 2';
            $total = (int) $db->selectSingle('SELECT COUNT(*) AS n FROM %%ALLIANCE%% WHERE ally_universe = :universe', $params, 'n');
        }

        $start = intdiv(max(0, min($range, $total) - 1), 100) * 100;
        $selector = [
            'who' => [1 => $LNG['st_players_tab'] ?? $LNG['st_player'], 2 => $LNG['st_alliances_tab'] ?? $LNG['st_alliance']],
            'range' => [],
        ];
        for ($i = 1; $i <= max(1, $total); $i += 100) {
            $selector['range'][$i] = $i.'–'.($i + 99);
        }

        $rows = $db->select("SELECT $fields, s.$rank, s.$oldRank, s.$points $from
            ORDER BY s.$rank ASC LIMIT :offset, :limit", $params + [':offset' => $start, ':limit' => 100]);
        $list = [];
        $hasHistory = false;
        foreach ($rows as $row) {
            $entry = [
                'id' => $row['id'],
                'name' => $row['name'],
                'tag' => $row['ally_tag'],
                'rank' => (int) $row[$rank],
                'ranking' => $row[$oldRank] - $row[$rank],
                'points' => pretty_number($row[$points]),
            ];
            if ($who === 1) {
                $entry['allyid'] = $row['ally_id'];
                $entry['banned'] = !empty($row['bana']);
                if (statbuilder::unranked($row)) {
                    $role = statbuilder::unrankedRole($row);
                    $entry['points'] = '–';
                    $entry['rank'] = '–';
                    $entry['ranking'] = 0;
                    if ($role !== 'banned' && $config->{'ranking_'.$role} == 0) {
                        $entry['rank'] = strtoupper($role[0]);
                        $entry['role'] = $LNG['st_role_'.$role];
                    }
                } elseif (isset($row['day_points'])) {
                    $hasHistory = true;
                    $entry['change'] = $this->formatChange(round($row[$points] - $row['day_points']),
                        $row['day_points'] > 0 ? ($row[$points] - $row['day_points']) * 100 / $row['day_points'] : null,
                        (int) $row['day_position'] - (int) $row[$rank]);
                }
            } else {
                $entry['members'] = $row['ally_members'];
                $entry['mppoints'] = $entry['members'] > 0 ? pretty_number(floor($row[$points] / $entry['members'])) : '—';
            }
            $list[] = $entry;
        }

        $draw = null;
        if ($who === 1 && $type === 1 && $config->ranking_draw_points > 0 && $config->ranking_draw_date >= date('Y-m-d', TIMESTAMP)) {
            require_once ROOT_PATH . 'includes/classes/RankingDraw.class.php';
            $minimum = (int) $config->ranking_draw_points;
            // Usually the full ranking is already on this page. Count separately only across pages.
            if ($start === 0 && count($rows) < 100) {
                $eligible = count(array_filter($rows, static fn($row) => $row['total_points'] >= $minimum));
            } else {
                $eligible = (int) $db->selectSingle("SELECT COUNT(*) AS n $from AND s.total_points >= :minimum",
                    $params + [':minimum' => $minimum], 'n');
            }
            $after = RankingDraw::marker($eligible, $start, count($rows));
            if ($after !== null) {
                $draw = [
                    'after' => $after,
                    'date' => sprintf($LNG['st_draw_date'] ?? 'Draw on %s', implode('/', array_reverse(explode('-', $config->ranking_draw_date)))),
                    'minimum' => sprintf($LNG['st_draw_minimum'] ?? '%s pts minimum', pretty_number($minimum)),
                ];
            }
        }

        if ($hasHistory) {
            $this->tplObj->loadscript('ranking.js');
        }
        $this->assign([
            'Selectors' => $selector,
            'who' => $who,
            'type' => $type,
            'range' => $start + 1,
            'RangeList' => $list,
            'draw' => $draw,
            'hasHistory' => $hasHistory,
            'CUser_ally' => $USER['ally_id'],
            'CUser_id' => $USER['id'],
            'stat_date' => _date('d/m/Y H:i', $updated, $USER['timezone']),
        ]);
        $this->display('page.statistics.default.tpl');
    }

    private function formatChange(float $points, ?float $percentChange, int $places): array
    {
        global $LNG;
        $sign = $points > 0 ? '+' : ($points < 0 ? '−' : '');
        $detail = $places === 0 ? ($LNG['st_stable'] ?? 'Unchanged rank')
            : sprintf(abs($places) === 1 ? ($LNG['st_place'] ?? '%s place') : ($LNG['st_places'] ?? '%s places'),
                ($places > 0 ? '+' : '−').abs($places));
        if ($percentChange !== null) {
            $percent = abs($percentChange);
            $rate = $percent > 0 && $percent < 0.01
                ? ($points < 0 ? '> −0,01' : '< +0,01')
                : $sign.pretty_number($percent, 2);
            $detail = $rate.' % · '.$detail;
        }
        return [
            'direction' => $points <=> 0,
            'points' => sprintf($LNG['st_change_points'] ?? '%s points', $sign.pretty_number(abs($points))),
            'detail' => $detail,
        ];
    }
}
