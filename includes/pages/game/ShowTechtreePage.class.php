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


class ShowTechtreePage extends AbstractGamePage
{
    public static $requireModule = MODULE_TECHTREE;

    private const ADMIN_OFFICER_ID = 651;
    /** Staff-granted elements: their gate is not shown, the page shows their effect line instead. */
    private const STAFF_GRANTED_ELEMENTS = array(667);
    private const AIRBORNE_COMBAT_ID = 141;
    private const CARRIED_SHIP_CLASS = 1000;
    private const CONTAINER_SHIP_CLASS = 1001;
    /**
     * Fallback when the vars cache carries no "Visible Techtree" flag (database before
     * migration 10, or an old cache): the elements the admin page flags by default.
     */
    private const ALWAYS_VISIBLE_ELEMENTS = array(226, 238, 280, 667);

    function __construct()
    {
        parent::__construct();
    }

    /**
     * Elements shown even while disabled, from the admin "Visible Techtree" flags
     * ($pricelist[id]['techtreeVisible'], migration 10). Falls back to
     * ALWAYS_VISIBLE_ELEMENTS when no entry carries the flag.
     *
     * @param array<int, array<string, mixed>> $pricelist
     * @return list<int>
     */
    public static function resolveAlwaysVisibleElements(array $pricelist): array
    {
        $hasFlags = false;
        $visible = array();
        foreach ($pricelist as $elementId => $entry) {
            if (!is_array($entry) || !array_key_exists('techtreeVisible', $entry)) {
                continue;
            }
            $hasFlags = true;
            if (!empty($entry['techtreeVisible']) && (int) $elementId !== self::ADMIN_OFFICER_ID) {
                $visible[(int) $elementId] = (int) $elementId;
            }
        }
        if (!$hasFlags) {
            return self::ALWAYS_VISIBLE_ELEMENTS;
        }
        sort($visible, SORT_NUMERIC);
        return array_values($visible);
    }

    /**
     * Hide shipment containers, carried drones when Airborne Combat is inactive, and any
     * inactive admin-gated classes along with their exclusive technologies and ships.
     * Elements flagged "Visible Techtree" (by default DéDéBé 226, QuatSansDisse 238,
     * Corvette 280, Corsaire 667) stay visible even while disabled.
     *
     * @param array<int, int> $elementIDs
     * @param array<int, array<int, int>> $requirements
     * @param array<string, mixed> $user
     * @param array<int, string> $resource
     * @param array<int, int> $containerShips
     * @param array<int, int> $carriedShips
     * @param list<int>|null $alwaysVisibleElements null = ALWAYS_VISIBLE_ELEMENTS
     * @param array<int, array<int, array<int, int>>> $requirementsAny groups of alternatives: hidden when
     *        every alternative of a group is admin-gated
     * @return array<int, int>
     */
    public static function filterElements(
        array $elementIDs,
        array $requirements,
        array $user,
        array $resource,
        array $containerShips = array(),
        array $carriedShips = array(),
        ?array $alwaysVisibleElements = null,
        array $requirementsAny = array()
    ): array {
        $containerLookup = array_flip(array_map('intval', $containerShips));
        $carriedLookup = array_flip(array_map('intval', $carriedShips));
        $alwaysVisible = array_flip(array_map('intval', $alwaysVisibleElements ?? self::ALWAYS_VISIBLE_ELEMENTS));
        // 651 is the gate itself and must stay hidden whatever the list says.
        unset($alwaysVisible[self::ADMIN_OFFICER_ID]);
        $cache = array();

        $isAdminGated = function (int $elementId, array $visiting = array()) use (&$isAdminGated, &$cache, $requirements, $requirementsAny, $user, $resource, $alwaysVisible): bool {
            if (isset($cache[$elementId])) {
                return $cache[$elementId];
            }
            if (isset($alwaysVisible[$elementId]) || isset($visiting[$elementId])) {
                return false;
            }
            if (isset($resource[$elementId]) && !empty($user[$resource[$elementId]])) {
                return $cache[$elementId] = false;
            }
            if ($elementId === self::ADMIN_OFFICER_ID) {
                return $cache[$elementId] = true;
            }
            $visiting[$elementId] = true;
            foreach ($requirements[$elementId] ?? array() as $reqId => $reqLevel) {
                if ($reqLevel > 0 && $isAdminGated((int) $reqId, $visiting)) {
                    return $cache[$elementId] = true;
                }
            }
            foreach ($requirementsAny[$elementId] ?? array() as $alternatives) {
                $open = false;
                foreach ($alternatives as $reqId => $reqLevel) {
                    if ($reqLevel <= 0 || !$isAdminGated((int) $reqId, $visiting)) {
                        $open = true;
                        break;
                    }
                }
                if (!$open && !empty($alternatives)) {
                    return $cache[$elementId] = true;
                }
            }
            return $cache[$elementId] = false;
        };

        $hideCarriedDrones = $isAdminGated(self::AIRBORNE_COMBAT_ID);
        $filtered = array();
        foreach ($elementIDs as $elementId) {
            $id = (int) $elementId;
            if (!isset($resource[$id]) || isset($alwaysVisible[$id])) {
                $filtered[] = $elementId;
                continue;
            }
            if (isset($containerLookup[$id])) {
                continue;
            }
            if ($hideCarriedDrones && isset($carriedLookup[$id])) {
                continue;
            }
            if ($isAdminGated($id)) {
                continue;
            }
            $filtered[] = $elementId;
        }
        return $filtered;
    }

    /**
     * Resolve carried-drone and shipment-container ship IDs from the cached $pricelist.
     * Returns null when $pricelist carries no 'shipclass' entries (old cache), so
     * loadHiddenShipClasses() can fall back to the database query.
     *
     * @param array<int, array<string, mixed>> $pricelist
     * @return array{containers: list<int>, carried: list<int>}|null
     */
    public static function resolveHiddenShipClasses(array $pricelist): ?array
    {
        $hasShipclass = false;
        $containerShips = array();
        $carriedShips = array();
        foreach ($pricelist as $elementId => $entry) {
            if (!is_array($entry) || !array_key_exists('shipclass', $entry)) {
                continue;
            }
            $hasShipclass = true;
            $shipClass = (int) $entry['shipclass'];
            if ($shipClass === self::CONTAINER_SHIP_CLASS) {
                $containerShips[] = (int) $elementId;
            } elseif ($shipClass === self::CARRIED_SHIP_CLASS) {
                $carriedShips[] = (int) $elementId;
            }
        }
        if (!$hasShipclass) {
            return null;
        }
        return array(
            'containers' => $containerShips,
            'carried' => $carriedShips,
        );
    }

    /**
     * Load carried-drone and shipment-container ship IDs from the cached $pricelist
     * (0 SQL queries), falling back to %%VARS%% only when the cache lacks 'shipclass'.
     *
     * @param array<int, array<string, mixed>>|null $pricelist
     * @return array{containers: list<int>, carried: list<int>}
     */
    public static function loadHiddenShipClasses(?array $pricelist = null): array
    {
        $source = $pricelist ?? (isset($GLOBALS['pricelist']) && is_array($GLOBALS['pricelist']) ? $GLOBALS['pricelist'] : null);
        if (is_array($source)) {
            $cached = self::resolveHiddenShipClasses($source);
            if ($cached !== null) {
                return $cached;
            }
        }
        $hiddenRows = Database::get()->select(
            'SELECT elementID, shipclass FROM %%VARS%% WHERE shipclass IN (:carried, :container);',
            array(
                ':carried' => self::CARRIED_SHIP_CLASS,
                ':container' => self::CONTAINER_SHIP_CLASS,
            )
        );
        $containerShips = array();
        $carriedShips = array();
        foreach ($hiddenRows as $row) {
            if ((int) $row['shipclass'] === self::CONTAINER_SHIP_CLASS) {
                $containerShips[] = (int) $row['elementID'];
            } else {
                $carriedShips[] = (int) $row['elementID'];
            }
        }
        return array(
            'containers' => $containerShips,
            'carried' => $carriedShips,
        );
    }

    /**
     * Ship classes in display order: auxiliary, frigate, escort, line, capital, stations, special,
     * then carried ships and containers.
     */
    private const SHIP_CLASS_ORDER = array(1, 2, 4, 5, 6, 3, 7, 1000, 1001);

    /** Ships listed with another class than their own: the Corsair Corvette closes the escorts. */
    private const LISTED_CLASS = array(280 => 4);

    /**
     * Order inside a class: civil ships, light, escort, line, giants, stations, dark-matter ships,
     * staff ships, expedition ships, then the Corsair Corvette.
     */
    private const FLEET_ORDER = array(
        210, 208, 202, 203, 217, 209, 219, 220,      // civil
        240, 204, 205, 223,                                     // light, the Essaim first (smallest)
        206, 224,                                               // escort
        207, 221, 211, 213, 215, 222,                           // line
        214, 216, 232, 233, 218,                                // giants
        212, 227, 228, 229, 230, 231,                           // satellite and stations
        234, 235, 236, 237, 249,                                // dark matter
        238, 226,                                               // staff
        242, 251, 252, 245, 246, 255,                           // expedition, in radar unlock order
        243, 244, 247, 248, 250, 253, 254,                      // expedition ships out of the find ladder
        266, 267, 268, 269, 270, 271, 272, 273, 274,            // drone carriers, FS-R91
        280,                                                    // Corsair Corvette
    );

    /**
     * The first ship of each class in a list, with the class name: a thin line opens each class.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public static function classHeads(array $ids): array
    {
        global $LNG;
        $names = $LNG['bs_page']['class'] ?? array();
        $heads = array();
        $last = null;
        foreach ($ids as $id) {
            $class = self::listedShipClass((int) $id);
            if ($class === null || $class === $last) {
                continue;
            }
            $last = $class;
            if (isset($names[$class])) {
                $heads[(int) $id] = $names[$class];
            }
        }
        return $heads;
    }

    /** The class a ship is listed in (as orderFleet sorts it), or null for an element without one. */
    public static function listedShipClass(int $id, ?array $prices = null): ?int
    {
        $prices = $prices ?? ($GLOBALS['pricelist'] ?? array());
        return isset($prices[$id]['shipclass']) ? (int) (self::LISTED_CLASS[$id] ?? $prices[$id]['shipclass']) : null;
    }

    /**
     * The ship order of every list in the game (Technology, Shipyard, Fleet, Empire, Records, spy and
     * combat reports, simulator, rapidfire lists): by ship class, then FLEET_ORDER inside a class.
     * Ships FLEET_ORDER does not know follow in their class; ids without a class (defenses) come last,
     * in the order given.
     *
     * @param array<int, int> $fleet
     * @param array<int, array<string, mixed>>|null $prices the pricelist, the game's one by default
     * @return list<int>
     */
    public static function orderFleet(array $fleet, ?array $prices = null): array
    {
        $prices = $prices ?? ($GLOBALS['pricelist'] ?? array());
        $classRank = array_flip(self::SHIP_CLASS_ORDER);
        $fleetRank = array_flip(self::FLEET_ORDER);
        $keyed = array();
        foreach (array_values(array_unique(array_map('intval', $fleet))) as $position => $id) {
            $class = isset($prices[$id]['shipclass']) ? (int) (self::LISTED_CLASS[$id] ?? $prices[$id]['shipclass']) : null;
            $keyed[] = array(
                $class === null ? count($classRank) + 1 : ($classRank[$class] ?? count($classRank)),
                $fleetRank[$id] ?? count($fleetRank),
                $position,
                $id,
            );
        }
        sort($keyed);
        return array_column($keyed, 3);
    }

    /**
     * An element behind the Administrateur gate (651) lists only that gate: its other
     * requirements do not matter to a player who cannot get the gate.
     *
     * @param array<int, mixed> $requirementsList
     * @return array<int, mixed>
     */
    public static function displayedRequirements(array $requirementsList): array
    {
        if (isset($requirementsList[self::ADMIN_OFFICER_ID])) {
            return array(self::ADMIN_OFFICER_ID => $requirementsList[self::ADMIN_OFFICER_ID]);
        }

        return $requirementsList;
    }

    function show()
    {
        global $resource, $requeriments, $requirementsAny, $reslist, $pricelist, $USER, $PLANET;

        $hiddenClasses = self::loadHiddenShipClasses();
        $containerShips = $hiddenClasses['containers'];
        $carriedShips = $hiddenClasses['carried'];

        $elementIDs = array_merge(
            array(0),
            $reslist['build'],
            array(100),
            $reslist['tech'],
            array(200),
            self::orderFleet($reslist['fleet']),
            array(400),
            $reslist['defense'],
            $reslist['missile'],
            array(600),
            array_values(array_diff($reslist['officier'], self::classElements($reslist['officier']))),
            array(self::CLASS_TAB),
            self::classElements($reslist['officier'])
        );
        // What the account owns does not matter: a switched-off element stays hidden, even for staff.
        $elementIDs = self::filterElements(
            $elementIDs,
            $requeriments,
            array(),
            $resource,
            $containerShips,
            $carriedShips,
            self::resolveAlwaysVisibleElements((array) $pricelist),
            (array) ($requirementsAny ?? array())
        );

        $elementIDs = array_diff($elementIDs, Corsairs::hiddenElements());
        if (!array_intersect($elementIDs, self::classElements($reslist['officier']))) {
            $elementIDs = array_diff($elementIDs, array(self::CLASS_TAB));
        }

        $techTreeList = array();
        $techTreeBonus = array();
        $techTreeAny = array();

        foreach($elementIDs as $elementId)
        {
            if(!isset($resource[$elementId]))
            {
                $techTreeList[$elementId]	= $elementId;
            }
            else
            {
                $requirementsList	= array();
                if(isset($requeriments[$elementId]) && !in_array((int) $elementId, self::STAFF_GRANTED_ELEMENTS, true))
                {
                    foreach($requeriments[$elementId] as $requireID => $RedCount)
                    {
                        $requirementsList[$requireID]	= array(
                            'count' => $RedCount,
                            'own'   => isset($PLANET[$resource[$requireID]]) ? $PLANET[$resource[$requireID]] : $USER[$resource[$requireID]]
                        );
                    }
                }

                $techTreeList[$elementId]	= self::displayedRequirements($requirementsList);

                // Groups of alternatives, one of which is enough (Empereur or Horus).
                foreach (($requirementsAny ?? array())[$elementId] ?? array() as $alternatives) {
                    $group = array();
                    foreach ($alternatives as $requireID => $level) {
                        $group[$requireID] = array(
                            'count' => $level,
                            'own'   => (int) ($PLANET[$resource[$requireID]] ?? $USER[$resource[$requireID]] ?? 0),
                        );
                    }
                    $techTreeAny[$elementId][] = $group;
                }

                // Class tab only: what one level gives (the other tabs list prerequisites, nothing else).
                if (in_array((int) $elementId, self::classElements($reslist['officier']), true)
                    && empty($requirementsList) && empty($techTreeAny[$elementId])) {
                    $bonus	= BuildFunctions::getAvalibleBonus($elementId);
                    if (!empty($bonus)) {
                        $techTreeBonus[$elementId]	= $bonus;
                    }
                }
            }
        }

        $this->assign(array(
            'TechTreeList'		=> $techTreeList,
            'TechTreeBonus'		=> $techTreeBonus,
            'TechTreeAny'		=> $techTreeAny,
            'TechTreeClass'		=> self::classHeads(array_values(array_intersect(array_keys($techTreeList), $reslist['fleet']))),
        ));

        $this->display('page.techTree.default.tpl');
    }

    /** Tab of the Technology page for the class: the Corsaire (667), then the class abilities. */
    private const CLASS_TAB = 699;

    /** @return list<int> */
    private static function classElements(array $officers): array
    {
        $abilities = array_values(array_filter(array_map('intval', $officers), static fn (int $id) => ClassAbilities::isAbility($id)));
        return array_merge(in_array(667, array_map('intval', $officers), true) ? array(667) : array(), $abilities);
    }
}
