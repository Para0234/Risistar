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

function ShowInformationPage(bool $activity = false): void
{
    if (!allowedTo($activity ? 'ShowActivityPage' : 'ShowInformationPage')) {
        http_response_code(403);
        (new template())->message('Accès refusé.');
        return;
    }

    $template = new template();
    $start = hrtime(true);
    try {
        $data = $activity ? adminActivity((int) Universe::getEmulated()) : adminHealth();
    } catch (Throwable $e) {
        error_log('Administration / suivi : '.get_class($e).' ('.$e->getCode().')');
        http_response_code(503);
        $template->message('Données indisponibles.');
        return;
    }
    header('Server-Timing: monitoring;dur='.round((hrtime(true) - $start) / 1e6, 2));
    $template->assign_vars($data);
    $template->show($activity ? 'ActivityPage.tpl' : 'ShowInformationPage.tpl');
}

function adminActivity(int $universe): array
{
    $db = Database::get();
    $params = [':uni' => $universe];
    $days = $db->select('SELECT day, COUNT(*) AS active FROM %%TELEMETRY_DAILY%%
        WHERE universe = :uni AND day BETWEEN :first AND :today GROUP BY day ORDER BY day DESC',
        $params + [':first' => gmdate('Y-m-d', time() - 13 * 86400), ':today' => gmdate('Y-m-d')]);
    $peak = max([1, ...array_column($days, 'active')]);
    $config = Config::get($universe);
    $labels = ['metal' => 'Métal', 'crystal' => 'Cristal', 'deuterium' => 'Deutérium'];
    $bases = [];
    $totals = [];
    foreach ($labels as $key => $label) {
        $bases[$key] = $config->{$key.'_basic_income'} * $config->resource_multiplier;
        $totals[$key] = 0;
    }
    $production = adminDailyProduction($universe, $bases);
    // A player whose fusion plants burn more deuterium than their planets make adds none to the universe.
    foreach ($production as $day) {
        foreach ($labels as $key => $label) {
            $totals[$key] += $key === 'deuterium' ? max(0, $day[$key]) : $day[$key];
        }
    }
    $rates = [];
    foreach ($labels as $key => $label) {
        $rates[$label] = number_format($totals[$key], 0, ',', ' ');
    }
    [$gains, $gainColumns, $gainSort] = adminGains($universe, $production);

    $hour = intdiv(time(), 3600);
    $losses = HTTP::_GP('sort', '') === 'losses';
    $order = $losses ? 'ASC' : 'DESC';
    $spans = ['1' => '24 h', '7' => '7 jours', '30' => '30 jours'];
    $span = HTTP::_GP('span', '1');
    if (!isset($spans[$span])) {
        $span = '1';
    }
    // Older than 24 h, only the UTC midnight samples are kept. A young season compares with its first one.
    $target = $span === '1' ? $hour - 24 : intdiv(time() - (int) $span * 86400, 86400) * 24;
    $reference = (int) $db->selectSingle('SELECT MIN(hour_id) AS h FROM %%RANKING_HOURLY%%
        WHERE universe = :uni AND hour_id >= :target AND hour_id <= :latest',
        $params + [':target' => $target, ':latest' => $hour - 24], 'h');
    $players = $db->select("SELECT u.username, u.id, s.total_rank, s.total_points,
        s.total_points - h.points AS delta, CAST(h.position AS SIGNED) - CAST(s.total_rank AS SIGNED) AS places
        FROM %%STATPOINTS%% s JOIN %%USERS%% u ON u.id = s.id_owner AND u.universe = s.universe
        JOIN %%RANKING_HOURLY%% h ON h.hour_id = :hour AND h.universe = s.universe AND h.id_owner = s.id_owner
        WHERE s.universe = :uni AND s.stat_type = 1 AND s.total_rank > 0
        ORDER BY delta $order, s.total_rank LIMIT 25", $params + [':hour' => $reference]);
    return compact('days', 'peak', 'rates', 'players', 'losses', 'gains', 'gainColumns', 'gainSort', 'spans', 'span');
}

/** Theoretical production of the next 24 hours per owner (planets only, players in vacation left out). */
function adminDailyProduction(int $universe, array $bases): array
{
    $production = [];
    foreach (Database::get()->select("SELECT p.id_owner AS owner, COUNT(*) AS planets, SUM(p.metal_perhour) AS metal,
        SUM(p.crystal_perhour) AS crystal, SUM(p.deuterium_perhour) AS deuterium
        FROM %%PLANETS%% p JOIN %%USERS%% u ON u.id = p.id_owner AND u.universe = p.universe
        WHERE p.universe = :uni AND p.planet_type = '1' AND p.destruyed = 0 AND u.urlaubs_modus = 0
        GROUP BY p.id_owner", [':uni' => $universe]) as $row) {
        foreach ($bases as $key => $base) {
            $production[$row['owner']][$key] = 24 * ($row[$key] + $row['planets'] * $base);
        }
    }
    return $production;
}

/** Each player's resources in metal equivalent: held now, then gained and lost in the last 24 hours. */
function adminGains(int $universe, array $production): array
{
    $db = Database::get();
    $params = [':uni' => $universe];
    $since = $params + [':since' => time() - 86400];
    $flows = [];
    $held = [];
    foreach ($db->select('SELECT id_owner AS owner, SUM(metal) AS metal, SUM(crystal) AS crystal,
        SUM(deuterium) AS deuterium FROM %%PLANETS%% WHERE universe = :uni AND destruyed = 0
        GROUP BY id_owner', $params) as $row) {
        $held[$row['owner']] = $row;
    }
    foreach ($db->select('SELECT fleet_owner AS owner, SUM(fleet_resource_metal) AS metal,
        SUM(fleet_resource_crystal) AS crystal, SUM(fleet_resource_deuterium) AS deuterium
        FROM %%FLEETS%% WHERE fleet_universe = :uni GROUP BY fleet_owner', $params) as $row) {
        foreach (['metal', 'crystal', 'deuterium'] as $key) {
            $held[$row['owner']][$key] = ($held[$row['owner']][$key] ?? 0) + $row[$key];
        }
    }
    foreach ($held as $owner => $row) {
        $flows[$owner]['stock'] = $row;
    }
    foreach ($production as $owner => $day) {
        $flows[$owner]['production'] = $day;
    }
    require_once ROOT_PATH.'includes/classes/RaidLog.class.php';
    $kinds = [RaidLog::LOOT => 'loot', RaidLog::LAIR_LOOT => 'lairs', RaidLog::RECYCLING => 'recycling',
        RaidLog::LOSSES => 'units', RaidLog::STOLEN => 'stolen'];
    foreach ($db->select('SELECT owner, kind, SUM(metal) AS metal, SUM(crystal) AS crystal, SUM(deuterium) AS deuterium
        FROM %%RAID_LOG%% WHERE universe = :uni AND at >= :since GROUP BY owner, kind', $since) as $row) {
        if (isset($kinds[(int) $row['kind']])) {
            $flows[$row['owner']][$kinds[(int) $row['kind']]] = $row;
        }
    }
    foreach ($db->select('SELECT owner, SUM(net_metal) AS metal, SUM(net_crystal) AS crystal,
        SUM(net_deuterium) AS deuterium FROM %%EXPEDITION_LOG%%
        WHERE universe = :uni AND ended_at >= :since GROUP BY owner', $since) as $row) {
        $flows[$row['owner']]['expeditions'] = $row;
    }

    $columns = ['stock' => 'Solde', 'darkmatter' => 'MN', 'production' => 'Production', 'loot' => 'Pillage',
        'lairs' => 'Repaires', 'recycling' => 'Recyclage', 'expeditions' => 'Expéditions', 'losses' => 'Pertes',
        'total' => 'Total'];
    $sort = HTTP::_GP('gains', 'total');
    if (!isset($columns[$sort])) {
        $sort = 'total';
    }
    $accounts = array_column($db->select('SELECT id, username, darkmatter FROM %%USERS%% WHERE universe = :uni', $params), null, 'id');
    // The lairs' account is not a player.
    foreach ($db->select('SELECT DISTINCT id_owner FROM %%PLANETS%% WHERE universe = :uni AND lair_tier > 0', $params) as $row) {
        unset($accounts[$row['id_owner']]);
    }
    $zero = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0];
    $value = static fn(array $r) => $r['metal'] + 2 * $r['crystal'] + 4 * $r['deuterium'];
    $format = static fn($v) => number_format((float) $v, 0, ',', ' ');
    $tip = static fn(array $r) => sprintf('Métal %s · Cristal %s · Deutérium %s',
        ...array_map($format, [$r['metal'], $r['crystal'], $r['deuterium']]));
    $gains = [];
    foreach ($flows as $owner => $flow) {
        if (!isset($accounts[$owner])) {
            continue;
        }
        $row = ['id' => $owner, 'username' => $accounts[$owner]['username'],
            'darkmatter' => (int) $accounts[$owner]['darkmatter'], 'tips' => ['darkmatter' => '']];
        $total = $zero;
        foreach (['stock', 'production', 'loot', 'lairs', 'recycling', 'expeditions'] as $key) {
            $r = ($flow[$key] ?? []) + $zero;
            $row[$key] = (int) round($value($r));
            $row['tips'][$key] = isset($flow[$key]) ? $tip($r) : '';
            foreach ($zero as $resource => $unused) {
                $total[$resource] += $key === 'stock' ? 0 : (float) $r[$resource];
            }
        }
        $units = ($flow['units'] ?? []) + $zero;
        $stolen = ($flow['stolen'] ?? []) + $zero;
        $row['losses'] = -(int) round($value($units) + $value($stolen));
        $row['tips']['losses'] = isset($flow['units']) || isset($flow['stolen'])
            ? 'Flotte et défenses '.$format($value($units)).' · Ressources pillées '.$format($value($stolen)) : '';
        foreach ($zero as $resource => $unused) {
            $total[$resource] -= (float) $units[$resource] + (float) $stolen[$resource];
        }
        $row['total'] = (int) round($value($total));
        $row['tips']['total'] = $tip($total);
        $gains[] = $row;
    }
    // Losses are negative: the largest come first.
    $direction = $sort === 'losses' ? -1 : 1;
    usort($gains, static fn($a, $b) => $direction * ($b[$sort] <=> $a[$sort]) ?: strcmp($a['username'], $b['username']));
    return [array_slice($gains, 0, 50), $columns, $sort];
}

function adminHealth(): array
{
    $db = Database::get();
    $jobs = $db->select('SELECT name, isActive, nextTime, lockedAt FROM %%CRONJOBS%% ORDER BY isActive DESC, nextTime');
    $late = 0;
    foreach ($jobs as &$job) {
        $job['late'] = $job['isActive'] && ($job['lockedAt']
            ? $job['lockedAt'] < time() - 900
            : $job['nextTime'] < time() - 300);
        $late += (int) $job['late'];
        $job['status'] = !$job['isActive'] ? 'Inactif' : ($job['late'] ? 'En retard' : ($job['lockedAt'] ? 'En cours' : 'Planifié'));
        $job['next'] = $job['isActive'] && $job['nextTime'] ? gmdate('d/m H:i', $job['nextTime']) : '—';
    }
    unset($job);
    $size = $db->selectSingle('SELECT SUM(data_length + index_length) AS bytes
        FROM information_schema.tables WHERE table_schema = DATABASE()', [], 'bytes');
    $path = ROOT_PATH.'includes/error.log';
    $errors = $notices = 'Indisponible';
    $modified = '—';
    if (is_file($path) && is_readable($path)) {
        $length = filesize($path);
        $tail = file_get_contents($path, false, null, max(0, $length - 65536), 65536);
        if ($tail !== false) {
            preg_match_all('/^\[\d{2}-[A-Za-z]{3}-\d{4} .*$/m', $tail, $entries);
            // Routine lines: slow fights, daily purges, backups that ended well. Anything else is an error.
            $routine = count(preg_grep('/: slow battle, |\[CleanerCronjob\] \S+: \d+ rows deleted|\] Database backup.*( is complete; |, dumping again )/', $entries[0]));
            $prefix = $length > 65536 ? '≥ ' : '';
            $errors = $prefix.(count($entries[0]) - $routine);
            $notices = $prefix.$routine;
            $modified = $length ? gmdate('d/m H:i', filemtime($path)) : '—';
        }
    }
    $metrics = [
        'Tâches en retard' => $late,
        'Base et index' => $size === null ? '—' : number_format($size / 1048576, 1, ',', ' ').' Mio',
        'Erreurs PHP' => $errors,
        'Messages normaux du journal' => $notices,
        'Dernière écriture UTC' => $modified,
    ];
    $versions = ['PHP' => PHP_VERSION, 'Mémoire' => ini_get('memory_limit'),
        'SQL' => $GLOBALS['DATABASE']->getServerVersion(), 'Jeu' => Config::get()->VERSION];
    return compact('jobs', 'metrics', 'versions');
}
