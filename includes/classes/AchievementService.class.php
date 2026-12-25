<?php

require_once __DIR__.'/AchievementCatalog.class.php';

final class AchievementService
{
    /** One aggregate for the whole empire, also usable by the navigation bar. */
    private static function empire(array $user, bool $lock = false, ?int $now = null): array
    {
        $userId = (int) $user['id'];
        $sql = "SELECT
            MAX(IF(planet_type = '1', metal_mine, 0)) AS metal_mine,
            MAX(IF(planet_type = '1', crystal_mine, 0)) AS crystal_mine,
            MAX(IF(planet_type = '1', deuterium_sintetizer, 0)) AS deuterium_sintetizer,
            MAX(IF(planet_type = '1', metal_store, 0)) AS metal_store,
            MAX(IF(planet_type = '1', crystal_store, 0)) AS crystal_store,
            MAX(IF(planet_type = '1', deuterium_store, 0)) AS deuterium_store,
            MAX(IF(planet_type = '1', b_building, 0)) AS b_building,
            MAX(IF(planet_type = '1', post_mail, 0)) AS post_mail,
            SUM(planet_type = '1') AS planets, SUM(planet_type = '3') AS moons,
            SUM(planet_type = '1' AND b_building > :now) AS active_build_planets,
            SUM(metal_perhour) AS metal_perhour, SUM(crystal_perhour) AS crystal_perhour,
            SUM(deuterium_perhour) AS deuterium_perhour
            FROM %%PLANETS%% WHERE id_owner = :owner AND destruyed = 0";

        $db = Database::get();
        $ts = $now ?? (defined('TIMESTAMP') ? (int) TIMESTAMP : time());
        $row = $db->selectSingle($sql.($lock ? ' FOR UPDATE' : ''), [':owner' => $userId, ':now' => $ts]);
        $maxBuildDuration = 0;
        if (empty($user['achievements_time2']) && $row['b_building'] > $ts
            && $row['b_building'] - $ts <= AchievementCatalog::BUILD_HOURS * 3600) {
            $queues = $db->select(
                "SELECT b_building_id FROM %%PLANETS%% WHERE id_owner = :owner AND destruyed = 0 AND planet_type = '1' AND b_building > :now",
                [':owner' => $userId, ':now' => $ts]
            );
            foreach ($queues as $q) {
                $dur = self::activeQueueDuration($q['b_building_id'] ?? null);
                if ($dur > $maxBuildDuration) {
                    $maxBuildDuration = $dur;
                }
            }
        }
        $row['max_build_duration'] = $maxBuildDuration;
        return $row;
    }

    /** Total duration (seconds) of the active head element in a serialized 2Moons build/research queue. */
    public static function activeQueueDuration($serialized): int
    {
        if (!is_string($serialized) || $serialized === '') {
            return 0;
        }
        $queue = @unserialize($serialized, ['allowed_classes' => false]);
        if (!is_array($queue) || empty($queue[0]) || !is_array($queue[0])) {
            return 0;
        }
        return max(0, (int) ($queue[0][2] ?? 0));
    }

    /** Combined user + empire facts used to check achievement requirements. */
    private static function facts(array $user, array $empire, int $now): array
    {
        $facts = $empire + $user;
        $buildLimit = AchievementCatalog::BUILD_HOURS * 3600;
        $researchLimit = AchievementCatalog::RESEARCH_HOURS * 3600;
        // Active queue total duration keeps long builds/researches claimable until they finish (not only during hour 1).
        $facts['long_build'] = (int) (!empty($user['achievements_time2'])
            || ($empire['b_building'] ?? 0) - $now > $buildLimit
            || (($empire['b_building'] ?? 0) > $now && ($empire['max_build_duration'] ?? 0) > $buildLimit));
        $facts['long_research'] = (int) (!empty($user['achievements_time3'])
            || ($user['b_tech'] ?? 0) - $now > $researchLimit
            || (($user['b_tech'] ?? 0) > $now && self::activeQueueDuration($user['b_tech_queue'] ?? null) > $researchLimit));
        $facts['parallel_builds'] = (int) (!empty($user['achievements_time4'])
            || ($empire['active_build_planets'] ?? 0) >= AchievementCatalog::PARALLEL_BUILD_PLANETS);
        return $facts;
    }

    /** Only the first outstanding tier of a series is visible or claimable. */
    public static function evaluate(array $user, array $empire, int $now): array
    {
        $facts = self::facts($user, $empire, $now);

        $result = [];
        foreach (AchievementCatalog::categories() as $key => $category) {
            $items = [];
            $claimed = $ready = 0;
            $blocked = false;
            foreach ($category['tiers'] as $number => $tier) {
                $flag = 'achievements_'.$key.$number;
                $done = !empty($user[$flag]);
                $lockedTier = false;
                if ($blocked && !$done) {
                    $lockedTier = true;
                }
                if (!$done && !$lockedTier && !empty($tier['revealAfterAny'])) {
                    $revealed = false;
                    foreach ($tier['revealAfterAny'] as $reqNum) {
                        if (!empty($user['achievements_'.$key.$reqNum])) {
                            $revealed = true;
                            break;
                        }
                    }
                    if (!$revealed) {
                        $lockedTier = true;
                    }
                }
                if (!$done && !$lockedTier && !empty($tier['revealAfterAll'])) {
                    $allRevealed = true;
                    foreach ($tier['revealAfterAll'] as $reqNum) {
                        if (empty($user['achievements_'.$key.$reqNum])) {
                            $allRevealed = false;
                            break;
                        }
                    }
                    if (!$allRevealed) {
                        $lockedTier = true;
                    }
                }
                if ($lockedTier) {
                    $items[$number] = ['title' => $tier['title'], 'claimed' => false, 'claimable' => false, 'locked' => true];
                    continue;
                }

                $available = !$done && AchievementCatalog::meets($facts, $tier['needs'], $tier['any'] ?? false);
                $claimed += (int) $done;
                $ready += (int) $available;
                $blocked = $blocked || (!$done && $category['progressive']);
                $item = ['title' => $tier['title'], 'claimed' => $done, 'claimable' => $available];
                if (isset($tier['hint']) && !$done && !$available) {
                    $item['hint'] = $tier['hint'];
                } else {
                    $item['flag'] = $flag;
                    $item['needs'] = $tier['needs'];
                    $item['any'] = $tier['any'] ?? false;
                    $item['current'] = array_intersect_key($facts, $tier['needs']);
                }
                $items[$number] = $item;
            }
            $result[$key] = [
                'title' => $category['title'], 'items' => $items, 'claimed' => $claimed,
                'ready' => $ready, 'complete' => $claimed === count($category['tiers']),
            ];
        }
        return $result;
    }

    /** Badge grades: one per tier claimed, Diamant once the whole category is claimed. */
    public const GRADES = ['locked', 'bronze', 'silver', 'gold'];
    public const TOP_GRADE = 'diamond';

    /**
     * Grade of an evaluated category from what it shows: tiers claimed and whether it is complete. It never
     * needs the number of tiers, so the badge of a series does not tell how many tiers remain.
     */
    public static function grade(array $category): string
    {
        if (!empty($category['complete'])) {
            return self::TOP_GRADE;
        }
        return self::GRADES[min(max(0, (int) ($category['claimed'] ?? 0)), count(self::GRADES) - 1)];
    }

    /** Evolving medal artwork path relative to styles/achievements/ for a category grade. */
    public static function categoryEmblem(string $key, string $grade): string
    {
        $tier = $grade === 'locked' ? 'bronze' : $grade;
        return 's20/'.$key.'_'.$tier.'.webp';
    }

    /** Evolving medal grade for a tier at 0-based display position within a category of $total tiers. */
    public static function tierGrade(int $position, int $total): string
    {
        if ($total > 0 && $position >= $total - 1) {
            return self::TOP_GRADE;
        }
        return self::GRADES[min(max(1, $position + 1), count(self::GRADES) - 1)];
    }

    /** Evolving medal artwork path relative to styles/achievements/ for a specific tier card. */
    public static function tierEmblem(string $key, int $position, int $total): string
    {
        return 's20/'.$key.'_'.self::tierGrade($position, $total).'.webp';
    }

    /** Share of an objective already reached, 0 to 100: the furthest requirement (any) or the least advanced (all). */
    public static function progress(array $item): int
    {
        if (!empty($item['claimed'])) {
            return 100;
        }
        $shares = [];
        foreach ($item['needs'] ?? [] as $field => $minimum) {
            $shares[] = $minimum > 0 ? min(1, max(0, ($item['current'][$field] ?? 0) / $minimum)) : 1;
        }
        if (!$shares) {
            return empty($item['claimable']) ? 0 : 100;
        }
        return (int) floor(100 * (!empty($item['any']) ? max($shares) : min($shares)));
    }

    public static function forPlayer(array $user): array
    {
        return self::evaluate($user, self::empire($user, false, TIMESTAMP), TIMESTAMP);
    }

    /**
     * Staff view of one player's achievements: every tier is shown with its real title, status
     * (claimed, claimable now, waiting behind an unclaimed prerequisite, or in progress) and progress %.
     */
    public static function adminEvaluate(array $user, array $empire, int $now): array
    {
        $facts = self::facts($user, $empire, $now);
        $categories = [];
        $totalClaimed = $totalReady = $totalWaiting = $totalItems = $completeCategories = 0;

        foreach (AchievementCatalog::categories() as $key => $category) {
            $items = [];
            $claimed = $ready = $waiting = 0;
            $blocked = false;
            foreach ($category['tiers'] as $number => $tier) {
                $flag = 'achievements_'.$key.$number;
                $done = !empty($user[$flag]);
                $lockedTier = $blocked && !$done;
                if (!$done && !$lockedTier && !empty($tier['revealAfterAny'])) {
                    $revealed = false;
                    foreach ($tier['revealAfterAny'] as $reqNum) {
                        if (!empty($user['achievements_'.$key.$reqNum])) {
                            $revealed = true;
                            break;
                        }
                    }
                    if (!$revealed) {
                        $lockedTier = true;
                    }
                }
                if (!$done && !$lockedTier && !empty($tier['revealAfterAll'])) {
                    foreach ($tier['revealAfterAll'] as $reqNum) {
                        if (empty($user['achievements_'.$key.$reqNum])) {
                            $lockedTier = true;
                            break;
                        }
                    }
                }

                $met = $done || AchievementCatalog::meets($facts, $tier['needs'], $tier['any'] ?? false);
                $claimable = !$done && !$lockedTier && $met;
                $waitingBehind = !$done && $lockedTier && $met;
                $status = $done ? 'claimed' : ($claimable ? 'claimable' : ($waitingBehind ? 'waiting' : 'progress'));
                $progress = self::progress([
                    'claimed' => $done,
                    'claimable' => $met,
                    'needs' => $tier['needs'],
                    'any' => $tier['any'] ?? false,
                    'current' => array_intersect_key($facts, $tier['needs']),
                ]);

                $claimed += (int) $done;
                $ready += (int) $claimable;
                $waiting += (int) $waitingBehind;
                $blocked = $blocked || (!$done && $category['progressive']);

                $items[] = [
                    'number' => $number,
                    'flag' => $flag,
                    'title' => $tier['title'],
                    'secret' => isset($tier['hint']),
                    'claimed' => $done,
                    'claimable' => $claimable,
                    'waiting' => $waitingBehind,
                    'status' => $status,
                    'progress' => $progress,
                ];
            }

            $catTotal = count($category['tiers']);
            $complete = $claimed === $catTotal;
            $totalClaimed += $claimed;
            $totalReady += $ready;
            $totalWaiting += $waiting;
            $totalItems += $catTotal;
            $completeCategories += (int) $complete;

            $categories[] = [
                'key' => $key,
                'title' => $category['title'],
                'claimed' => $claimed,
                'ready' => $ready,
                'waiting' => $waiting,
                'total' => $catTotal,
                'complete' => $complete,
                'items' => $items,
            ];
        }

        return [
            'claimed' => $totalClaimed,
            'ready' => $totalReady,
            'waiting' => $totalWaiting,
            'unclaimed' => $totalReady + $totalWaiting,
            'obtained' => $totalClaimed + $totalReady + $totalWaiting,
            'total' => $totalItems,
            'complete' => $completeCategories,
            'categoriesTotal' => count($categories),
            'categories' => $categories,
        ];
    }

    public static function forAdmin(array $user, ?int $now = null): array
    {
        $ts = $now ?? (defined('TIMESTAMP') ? (int) TIMESTAMP : time());
        return self::adminEvaluate($user, self::empire($user, false, $ts), $ts);
    }

    public static function countClaimable(array $user): int
    {
        return array_sum(array_column(self::forPlayer($user), 'ready'));
    }

    /** The caller supplies only the player's ID. Never trust a previous page's state. */
    public static function claim(int $userId, string $flag): bool
    {
        $db = Database::get();
        $db->beginTransaction();
        try {
            $user = $db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id FOR UPDATE', [':id' => $userId]);
            $won = false;
            if ($user && isset($user[$flag]) && !$user[$flag]) {
                $now = time();
                $categories = self::evaluate($user, self::empire($user, true, $now), $now);
                foreach ($categories as $key => $category) {
                    foreach ($category['items'] as $item) {
                        if (!$item['claimable'] || $item['flag'] !== $flag) {
                            continue;
                        }
                        // Both identifiers are from the catalog. Set the flag and counters together.
                        $column = $item['flag'];
                        $counter = 'achievements_'.$key;
                        $db->update("UPDATE %%USERS%% SET $column = 1, $counter = $counter + 1,
                            achievements = achievements + 1 WHERE id = :id AND $column = 0", [':id' => $userId]);
                        $won = $db->rowCount() === 1;
                        break 2;
                    }
                }
            }
            $db->commit();
            return $won;
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
