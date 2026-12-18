<?php

require_once __DIR__.'/Corsairs.class.php';

/**
 * Activation Vaisseaux & Classes: enable or disable ships, defenses, missiles and
 * classes/abilities through the Administrateur officer gate (651).
 *
 * A disabled element carries one `vars_requriements` row (elementID, 651, 1).
 * Players never own 651, so the element can no longer be built or bought and the
 * game pages hide it. Ships and classes players already own are not touched.
 * Enabling removes the 651 row(s) only; every other prerequisite stays as is.
 *
 * "Visible Techtree" (`vars`.`techtreeVisible`, migration 10) decides what a disabled
 * element looks like to players: 1 keeps it shown in the techtree and the battle
 * simulator (still not buildable), 0 hides it everywhere. It has no effect while the
 * element is active.
 *
 * The pure helpers below carry no database access, so they are unit tested;
 * apply() runs the plan inside one transaction.
 */
class ElementActivation
{
	/** Administrateur officer: the gate itself, never toggleable. */
	public const ADMIN_OFFICER_ID = 651;
	/** requireLevel stored for a disabled element. */
	public const GATE_LEVEL = 1;
	/** `target` of the Logs › Paramètres entry (0–5 are the legacy settings pages). */
	public const LOG_TARGET = 6;

	public const CARRIED_SHIP_CLASS = 1000;
	public const CONTAINER_SHIP_CLASS = 1001;
	/** techtreeVisible = 1 set by migration 10 / install.sql (the former hardcoded techtree list). */
	public const TECHTREE_VISIBLE_DEFAULT = array(226, 238, 667);
	/** Pirate class: Onchbot only, players must never get it. */
	public const PIRATE_CLASS_ID = 657;
	/** Tied to the Corsairs module / Corsair class. */
	public const CORSAIR_ELEMENTS = Corsairs::ELEMENTS;
	/** Classes meant for non-player characters (Onchbot). */
	public const NPC_CLASSES = array(657, 667);

	/** Page sections and the $reslist groups each one lists. */
	public const SECTIONS = array(
		'fleet'		=> array('fleet'),
		'defense'	=> array('defense', 'missile'),
		'officier'	=> array('officier'),
	);

	/**
	 * Toggleable IDs of each section, sorted, without duplicates and without 651.
	 *
	 * @return array<string, list<int>>
	 */
	public static function sectionIds(array $reslist): array
	{
		$sections = array();
		foreach (self::SECTIONS as $section => $groups) {
			$ids = array();
			foreach ($groups as $group) {
				foreach ($reslist[$group] ?? array() as $id) {
					$id = (int) $id;
					if ($id > 0 && $id !== self::ADMIN_OFFICER_ID) {
						$ids[$id] = $id;
					}
				}
			}
			sort($ids, SORT_NUMERIC);
			$sections[$section] = array_values($ids);
		}
		return $sections;
	}

	/** @return list<int> every toggleable ID, sorted */
	public static function allowedIds(array $reslist): array
	{
		$ids = array();
		foreach (self::sectionIds($reslist) as $sectionIds) {
			foreach ($sectionIds as $id) {
				$ids[$id] = $id;
			}
		}
		sort($ids, SORT_NUMERIC);
		return array_values($ids);
	}

	/**
	 * Keep only integer IDs from the whitelist; 651 and unknown IDs are dropped.
	 *
	 * @param mixed $raw submitted value (array of IDs, or anything else)
	 * @param list<int> $allowed
	 * @return list<int>
	 */
	public static function sanitizeIds($raw, array $allowed): array
	{
		if (!is_array($raw)) {
			return array();
		}
		$lookup = array_flip(array_map('intval', $allowed));
		unset($lookup[self::ADMIN_OFFICER_ID]);
		$ids = array();
		foreach ($raw as $value) {
			if (!is_scalar($value) || !preg_match('/^\d{1,6}$/', trim((string) $value))) {
				continue;
			}
			$id = (int) $value;
			if (isset($lookup[$id])) {
				$ids[$id] = $id;
			}
		}
		sort($ids, SORT_NUMERIC);
		return array_values($ids);
	}

	/**
	 * Requirement map elementID => [requireID => level] from vars_requriements rows: the requirements that must
	 * all be met. Rows of a group of alternatives (anyGroup > 0) are left to anyRequirementsFromRows().
	 * The table has no unique key; duplicate rows keep the highest level.
	 *
	 * @param iterable<array{elementID:mixed, requireID:mixed, requireLevel:mixed}> $rows
	 * @return array<int, array<int, int>>
	 */
	public static function requirementsFromRows(iterable $rows): array
	{
		$requirements = array();
		foreach ($rows as $row) {
			if (!empty($row['anyGroup'])) {
				continue;
			}
			$element = (int) $row['elementID'];
			$require = (int) $row['requireID'];
			$level = (int) $row['requireLevel'];
			if (!isset($requirements[$element][$require]) || $level > $requirements[$element][$require]) {
				$requirements[$element][$require] = $level;
			}
		}
		return $requirements;
	}

	/**
	 * Groups of alternatives elementID => group => [requireID => level]: one requirement of each group is enough
	 * (the infinite officers need Empereur or Horus).
	 *
	 * @param iterable<array<string, mixed>> $rows
	 * @return array<int, array<int, array<int, int>>>
	 */
	public static function anyRequirementsFromRows(iterable $rows): array
	{
		$groups = array();
		foreach ($rows as $row) {
			$group = (int) ($row['anyGroup'] ?? 0);
			if ($group <= 0) {
				continue;
			}
			$groups[(int) $row['elementID']][$group][(int) $row['requireID']] = (int) $row['requireLevel'];
		}
		return $groups;
	}

	public static function isDisabled(array $requirements, int $id): bool
	{
		return (int) ($requirements[$id][self::ADMIN_OFFICER_ID] ?? 0) > 0;
	}

	/**
	 * @param list<int> $ids
	 * @return list<int> the IDs of $ids currently disabled
	 */
	public static function disabledIds(array $requirements, array $ids): array
	{
		$disabled = array();
		foreach ($ids as $id) {
			if (self::isDisabled($requirements, (int) $id)) {
				$disabled[] = (int) $id;
			}
		}
		sort($disabled, SORT_NUMERIC);
		return $disabled;
	}

	/**
	 * Compare the stored state with the submitted one, for the IDs shown in the form only.
	 *
	 * @param list<int> $shownIds IDs that were on the form (already whitelisted)
	 * @param list<int> $currentDisabled IDs disabled right now
	 * @param list<int> $wantedEnabled IDs ticked as active in the form
	 * @return array{enable: list<int>, disable: list<int>, unchanged: list<int>}
	 */
	public static function diff(array $shownIds, array $currentDisabled, array $wantedEnabled): array
	{
		$disabledLookup = array_flip(array_map('intval', $currentDisabled));
		$enabledLookup = array_flip(array_map('intval', $wantedEnabled));
		$result = array('enable' => array(), 'disable' => array(), 'unchanged' => array());
		$seen = array();
		foreach ($shownIds as $id) {
			$id = (int) $id;
			if ($id === self::ADMIN_OFFICER_ID || isset($seen[$id])) {
				continue;
			}
			$seen[$id] = true;
			$wasDisabled = isset($disabledLookup[$id]);
			$wantEnabled = isset($enabledLookup[$id]);
			if ($wasDisabled && $wantEnabled) {
				$result['enable'][] = $id;
			} elseif (!$wasDisabled && !$wantEnabled) {
				$result['disable'][] = $id;
			} else {
				$result['unchanged'][] = $id;
			}
		}
		foreach ($result as &$ids) {
			sort($ids, SORT_NUMERIC);
		}
		unset($ids);
		return $result;
	}

	/**
	 * Ordered operations: every changed element first loses its 651 row(s);
	 * a disabled element then gets exactly one (id, 651, 1) row.
	 *
	 * @return list<array{0: string, 1: int}> ['delete'|'insert', elementID]
	 */
	public static function plan(array $enable, array $disable): array
	{
		$ops = array();
		foreach (array_unique(array_map('intval', $enable)) as $id) {
			if ($id !== self::ADMIN_OFFICER_ID) {
				$ops[] = array('delete', $id);
			}
		}
		foreach (array_unique(array_map('intval', $disable)) as $id) {
			if ($id !== self::ADMIN_OFFICER_ID) {
				$ops[] = array('delete', $id);
				$ops[] = array('insert', $id);
			}
		}
		return $ops;
	}

	/**
	 * SQL statements for a plan. Only rows with requireID = 651 are ever touched.
	 *
	 * @return list<array{0: string, 1: array<string, int>}>
	 */
	public static function statements(array $ops): array
	{
		$statements = array();
		foreach ($ops as list($op, $id)) {
			if ($op === 'delete') {
				$statements[] = array(
					'DELETE FROM %%VARS_REQUIRE%% WHERE elementID = :elementId AND requireID = :adminId;',
					array(':elementId' => (int) $id, ':adminId' => self::ADMIN_OFFICER_ID),
				);
			} elseif ($op === 'insert') {
				$statements[] = array(
					'INSERT INTO %%VARS_REQUIRE%% (elementID, requireID, requireLevel) VALUES (:elementId, :adminId, :level);',
					array(':elementId' => (int) $id, ':adminId' => self::ADMIN_OFFICER_ID, ':level' => self::GATE_LEVEL),
				);
			}
		}
		return $statements;
	}

	/**
	 * Apply a plan to raw table rows exactly like the SQL would (tests, previews).
	 *
	 * @param list<array{elementID:int, requireID:int, requireLevel:int}> $rows
	 * @return list<array{elementID:int, requireID:int, requireLevel:int}>
	 */
	public static function simulate(array $rows, array $ops): array
	{
		foreach ($ops as list($op, $id)) {
			if ($op === 'delete') {
				$rows = array_values(array_filter($rows, function ($row) use ($id) {
					return !((int) $row['elementID'] === (int) $id && (int) $row['requireID'] === self::ADMIN_OFFICER_ID);
				}));
			} elseif ($op === 'insert') {
				$rows[] = array('elementID' => (int) $id, 'requireID' => self::ADMIN_OFFICER_ID, 'requireLevel' => self::GATE_LEVEL);
			}
		}
		return $rows;
	}

	/**
	 * Disabled prerequisites (direct or deeper) that keep an element out of reach
	 * even though its own switch is on, e.g. a class ability whose class is off.
	 *
	 * @return list<int>
	 */
	public static function blockedBy(array $requirements, int $id, array $requirementsAny = array()): array
	{
		$found = array();
		$visited = array($id => true);
		$queue = array($id);
		while (!empty($queue)) {
			$current = array_shift($queue);
			foreach ($requirements[$current] ?? array() as $reqId => $level) {
				$reqId = (int) $reqId;
				if ($reqId === self::ADMIN_OFFICER_ID || (int) $level <= 0 || isset($visited[$reqId])) {
					continue;
				}
				$visited[$reqId] = true;
				if (self::isDisabled($requirements, $reqId)) {
					$found[$reqId] = $reqId;
				} else {
					$queue[] = $reqId;
				}
			}
			// A group of alternatives blocks only when none of them can be reached.
			foreach ($requirementsAny[$current] ?? array() as $alternatives) {
				$blockers = array();
				foreach ($alternatives as $reqId => $level) {
					$reqId = (int) $reqId;
					if ((int) $level <= 0) {
						$blockers = array();
						break;
					}
					if (self::isDisabled($requirements, $reqId)) {
						$blockers[$reqId] = $reqId;
						continue;
					}
					$deeper = self::blockedBy($requirements, $reqId, $requirementsAny);
					if (empty($deeper)) {
						$blockers = array();
						break;
					}
					$blockers += array_combine($deeper, $deeper);
				}
				$found += $blockers;
			}
		}
		sort($found, SORT_NUMERIC);
		return array_values($found);
	}

	/**
	 * Prerequisites other than 651, for display.
	 *
	 * @return array<int, int> requireID => level
	 */
	public static function otherRequirements(array $requirements, int $id): array
	{
		$list = $requirements[$id] ?? array();
		unset($list[self::ADMIN_OFFICER_ID]);
		ksort($list, SORT_NUMERIC);
		return $list;
	}

	/**
	 * Informational tag keys for an element.
	 *
	 * @param array<int, int> $shipClasses elementID => shipclass (1000/1001 only)
	 * @return list<string>
	 */
	public static function tags(int $id, array $shipClasses): array
	{
		$tags = array();
		$shipClass = (int) ($shipClasses[$id] ?? 0);
		if ($shipClass === self::CARRIED_SHIP_CLASS) {
			$tags[] = 'carried';
		} elseif ($shipClass === self::CONTAINER_SHIP_CLASS) {
			$tags[] = 'container';
		}
		if (in_array($id, self::CORSAIR_ELEMENTS, true)) {
			$tags[] = 'corsair';
		}
		if (in_array($id, self::NPC_CLASSES, true)) {
			$tags[] = 'npc';
		}
		return $tags;
	}

	/**
	 * IDs flagged "Visible Techtree" from `vars` rows (elementID, techtreeVisible); 651 never counts.
	 *
	 * @param iterable<array{elementID:mixed, techtreeVisible:mixed}> $rows
	 * @return list<int>
	 */
	public static function visibleIdsFromRows(iterable $rows): array
	{
		$ids = array();
		foreach ($rows as $row) {
			$id = (int) $row['elementID'];
			if ($id > 0 && $id !== self::ADMIN_OFFICER_ID && !empty($row['techtreeVisible'])) {
				$ids[$id] = $id;
			}
		}
		sort($ids, SORT_NUMERIC);
		return array_values($ids);
	}

	/**
	 * "Visible Techtree" changes for the IDs shown in the form only.
	 *
	 * @param list<int> $shownIds IDs that were on the form (already whitelisted)
	 * @param list<int> $currentVisible IDs flagged right now
	 * @param list<int> $wantedVisible IDs ticked in the form
	 * @return array{show: list<int>, hide: list<int>}
	 */
	public static function visibilityDiff(array $shownIds, array $currentVisible, array $wantedVisible): array
	{
		$current = array_flip(array_map('intval', $currentVisible));
		$wanted = array_flip(array_map('intval', $wantedVisible));
		$result = array('show' => array(), 'hide' => array());
		foreach ($shownIds as $id) {
			$id = (int) $id;
			if ($id === self::ADMIN_OFFICER_ID) {
				continue;
			}
			$was = isset($current[$id]);
			$want = isset($wanted[$id]);
			if (!$was && $want) {
				$result['show'][$id] = $id;
			} elseif ($was && !$want) {
				$result['hide'][$id] = $id;
			}
		}
		foreach ($result as &$ids) {
			sort($ids, SORT_NUMERIC);
		}
		unset($ids);
		return $result;
	}

	/**
	 * SQL statements for "Visible Techtree" changes. Only the techtreeVisible column moves.
	 *
	 * @return list<array{0: string, 1: array<string, int>}>
	 */
	public static function visibilityStatements(array $show, array $hide): array
	{
		$statements = array();
		foreach (array(1 => $show, 0 => $hide) as $visible => $ids) {
			foreach (array_unique(array_map('intval', $ids)) as $id) {
				if ($id > 0 && $id !== self::ADMIN_OFFICER_ID) {
					$statements[] = array(
						'UPDATE %%VARS%% SET techtreeVisible = :visible WHERE elementID = :elementId;',
						array(':visible' => $visible, ':elementId' => $id),
					);
				}
			}
		}
		return $statements;
	}

	/**
	 * Old and new values for the Logs › Paramètres entry, keyed by element ID.
	 * Only what changed is written; both changes of one element share one line.
	 *
	 * @param array{on: string, off: string, visible: string, hidden: string} $labels
	 * @return array{0: array<int, string>, 1: array<int, string>} [old, new]
	 */
	public static function logValues(array $enable, array $disable, array $show, array $hide, array $labels): array
	{
		$old = array();
		$new = array();
		$add = function (array $ids, string $before, string $after) use (&$old, &$new) {
			foreach ($ids as $id) {
				$id = (int) $id;
				if ($id === self::ADMIN_OFFICER_ID) {
					continue;
				}
				$old[$id] = isset($old[$id]) ? $old[$id].' · '.$before : $before;
				$new[$id] = isset($new[$id]) ? $new[$id].' · '.$after : $after;
			}
		};
		$add($enable, $labels['off'], $labels['on']);
		$add($disable, $labels['on'], $labels['off']);
		$add($show, $labels['hidden'], $labels['visible']);
		$add($hide, $labels['visible'], $labels['hidden']);
		ksort($old, SORT_NUMERIC);
		ksort($new, SORT_NUMERIC);
		return array($old, $new);
	}

	/** Thumbnail URL relative to the site root, or '' when none exists. */
	public static function imagePath(int $id, string $rootPath): string
	{
		foreach (array('gif', 'jpg') as $extension) {
			$relative = 'styles/theme/gow/gebaeude/'.$id.'.'.$extension;
			if (is_file($rootPath.$relative)) {
				return './'.$relative;
			}
		}
		return '';
	}

	/** Current requirement map, read straight from the table (not the cache). */
	public static function loadRequirements(Database $db): array
	{
		return self::requirementsFromRows($db->select('SELECT * FROM %%VARS_REQUIRE%%;'));
	}

	/** Current groups of alternatives, read straight from the table (not the cache). */
	public static function loadAnyRequirements(Database $db): array
	{
		return self::anyRequirementsFromRows($db->select('SELECT * FROM %%VARS_REQUIRE%%;'));
	}

	/** elementID => shipclass for carried drones and shipment containers. */
	public static function loadShipClasses(Database $db): array
	{
		$classes = array();
		$rows = $db->select('SELECT elementID, shipclass FROM %%VARS%% WHERE shipclass IN (:carried, :container);', array(
			':carried'		=> self::CARRIED_SHIP_CLASS,
			':container'	=> self::CONTAINER_SHIP_CLASS,
		));
		foreach ($rows as $row) {
			$classes[(int) $row['elementID']] = (int) $row['shipclass'];
		}
		return $classes;
	}

	/** IDs flagged "Visible Techtree", read straight from the table (not the cache). */
	public static function loadTechtreeVisible(Database $db): array
	{
		return self::visibleIdsFromRows($db->select('SELECT elementID, techtreeVisible FROM %%VARS%% WHERE techtreeVisible = 1;'));
	}

	/**
	 * Write the activation plan and the "Visible Techtree" changes in one transaction,
	 * then rebuild the `vars` cache. Nothing is written when every list is empty.
	 */
	public static function apply(Database $db, array $enable, array $disable, array $show = array(), array $hide = array()): void
	{
		$statements = array_merge(
			self::statements(self::plan($enable, $disable)),
			self::visibilityStatements($show, $hide)
		);
		if (empty($statements)) {
			return;
		}

		$db->beginTransaction();
		try {
			foreach ($statements as list($sql, $params)) {
				if (strpos($sql, 'DELETE') === 0) {
					$db->delete($sql, $params);
				} elseif (strpos($sql, 'UPDATE') === 0) {
					$db->update($sql, $params);
				} else {
					$db->insert($sql, $params);
				}
			}
			$db->commit();
		} catch (Throwable $e) {
			$db->rollBack();
			throw $e;
		}

		$db->afterCommit(function () {
			Cache::get()->flush('vars');
		});
	}
}
