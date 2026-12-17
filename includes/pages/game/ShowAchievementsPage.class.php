<?php

require_once __DIR__.'/../../classes/AchievementService.class.php';

class ShowAchievementsPage extends AbstractGamePage
{
    public static $requireModule = 0;

    public function __construct()
    {
        parent::__construct();
    }

    public function show()
    {
        global $USER, $resource, $pricelist, $LNG;

        // Persist completed queues and the current planet's production before reading the empire.
        $this->save();
        $id = (int) $USER['id'];
        $token = hash_hmac('sha256', 'achievements.'.$id, session_id());
        if (isset($_POST['claim'], $_POST['token']) && is_string($_POST['claim'])
            && is_string($_POST['token']) && session_id() !== '' && hash_equals($token, $_POST['token'])) {
            AchievementService::claim($id, $_POST['claim']);
            self::clearAchievementsBadgeCache();
            $this->redirectTo('game.php?page=achievements');
            return;
        }

        // Welcome is earned simply by opening the page.
        if (empty($USER['achievements_community1'])) {
            AchievementService::claim($id, 'achievements_community1');
            self::clearAchievementsBadgeCache();
            $USER = Database::get()->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id', [':id' => $id]) + $USER;
            $USER['factor'] = getFactors($USER);
        }

        $catalog = AchievementCatalog::categories();
        $categories = AchievementService::forPlayer($USER);
        $ids = array_flip($resource);
        $grades = $LNG['achievements_grades'] ?? [];
        $masteredCount = 0;
        $initialCategory = null;

        foreach ($categories as $key => &$category) {
            $category['grade'] = AchievementService::grade($category);
            $category['gradeLabel'] = $grades[$category['grade']] ?? $category['grade'];
            $category['emblem'] = AchievementService::categoryEmblem($key, $category['grade']);
            if ($category['complete']) {
                $masteredCount++;
            }
            if ($initialCategory === null && !empty($category['ready'])) {
                $initialCategory = $key;
            }

            $allTierNumbers = array_keys($catalog[$key]['tiers']);
            $totalTiers = count($allTierNumbers);
            $catTotals = [];

            foreach ($category['items'] as $number => &$item) {
                $pos = array_search($number, $allTierNumbers, true);
                $pos = is_int($pos) ? $pos : 0;
                $item['tierGrade'] = AchievementService::tierGrade($pos, $totalTiers);
                $item['emblem'] = AchievementService::tierEmblem($key, $pos, $totalTiers);
                if (!empty($item['locked'])) {
                    // Locked future tier: dimmed medal + title only, no requirements or rewards.
                } elseif (!isset($item['hint'])) {
                    $bonuses = $pricelist[$ids[$item['flag']]]['bonus'];
                    $item['reqs'] = self::requirements($key, (int) $number, $item);
                    $item['reward'] = self::reward($bonuses);
                    $item['progress'] = AchievementService::progress($item);
                    if ($item['claimed']) {
                        self::accumulateBonuses($catTotals, $bonuses);
                    }
                } else {
                    // A secret keeps its name until it can be claimed.
                    $item['secret'] = true;
                    unset($item['title']);
                }
            }
            unset($item);
            $category['earnedBonus'] = self::formatBonusTotals($catTotals);
        }
        unset($category);

        if ($initialCategory === null) {
            $initialCategory = array_key_first($categories) ?? 'mines';
        }
        $claimable = array_sum(array_column($categories, 'ready'));
        self::setAchievementsBadgeCache($id, (int) ($USER['achievements'] ?? 0), $claimable);

        $this->assign([
            'categories' => $categories,
            'claimToken' => $token,
            'claimable' => $claimable,
            'masteredCount' => $masteredCount,
            'initialCategory' => $initialCategory,
        ]);
        $this->display('page.achievements.body.tpl');
    }

    private static function accumulateBonuses(array &$totals, array $bonuses): void
    {
        global $LNG;
        foreach (array_keys($LNG['achievements_rewards'] ?? []) as $key) {
            $value = (float) ($bonuses[$key][0] ?? 0);
            if ($value != 0.0) {
                $totals[$key] = ($totals[$key] ?? 0.0) + $value;
            }
        }
    }

    private static function formatBonusTotals(array $totals): string
    {
        global $LNG;
        $parts = [];
        foreach (($LNG['achievements_rewards'] ?? []) as $key => $label) {
            $value = (float) ($totals[$key] ?? 0.0);
            if ($value != 0.0) {
                $amount = $key === 'FleetSlots' ? (int) round($value) : round(100 * $value).' %';
                if ($key === 'FleetSlots' && abs($value) > 1) {
                    $label = $LNG['achievements_fleet_slots_plural'] ?? $label;
                }
                $parts[] = ($value > 0 ? '+' : '').$amount.' '.$label;
            }
        }
        return implode(' · ', $parts);
    }

    private static function requirements(string $categoryKey, int $tierNumber, array $item): array
    {
        global $LNG;
        if ($categoryKey === 'time' && $tierNumber === 1) {
            return [['label' => 'Valider les trois succès ci-dessus', 'current' => null, 'target' => null, 'met' => !empty($item['claimed']) || !empty($item['claimable'])]];
        }
        $labels = $LNG['achievements_metrics'];
        $labels['long_build'] = sprintf($labels['long_build'], AchievementCatalog::BUILD_HOURS);
        $labels['long_research'] = sprintf($labels['long_research'], AchievementCatalog::RESEARCH_HOURS);
        $labels['ach_recycling_done'] = sprintf($labels['ach_recycling_done'],
            pretty_number(AchievementCatalog::RECYCLE['metal']), pretty_number(AchievementCatalog::RECYCLE['crystal']));
        $reqs = [];
        foreach ($item['needs'] as $field => $minimum) {
            $curVal = $item['current'][$field] ?? 0;
            $hasCounter = $minimum > 1 || in_array($field, ['moons', 'planets'], true);
            $reqs[] = [
                'label'   => $labels[$field],
                'current' => (!$item['claimed'] && $hasCounter) ? pretty_number($curVal) : null,
                'target'  => $hasCounter ? pretty_number($minimum) : null,
                'met'     => !empty($item['claimed']) || $curVal >= $minimum,
            ];
        }
        if (!$reqs) {
            return [['label' => $LNG['achievements_welcome'], 'current' => null, 'target' => null, 'met' => !empty($item['claimed'])]];
        }
        return $reqs;
    }

    private static function reward(array $bonuses): string
    {
        $totals = [];
        self::accumulateBonuses($totals, $bonuses);
        return self::formatBonusTotals($totals);
    }
}
