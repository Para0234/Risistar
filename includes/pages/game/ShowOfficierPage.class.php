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


class ShowOfficierPage extends AbstractGamePage
{
	public static $requireModule = 0;

	function __construct() 
	{
		parent::__construct();
	}
	
	public function UpdateExtra($Element)
	{
		global $PLANET, $USER, $resource, $pricelist;
		
		$costResources		= BuildFunctions::getElementPrice($USER, $PLANET, $Element);
			
		if (!BuildFunctions::isElementBuyable($USER, $PLANET, $Element, $costResources)) {
			return;
		}

		// Security: without the economy layer the in-memory cost is never persisted, so the extra would be free.
		if(!isset($this->ecoObj)) {
			error_log('ShowOfficierPage::UpdateExtra: aborted, economy layer inactive');
			return;
		}

		$db	= Database::get();
		$db->beginTransaction();
		try
		{
			$USER[$resource[$Element]]	= max($USER[$resource[$Element]], TIMESTAMP) + $pricelist[$Element]['time'];

			if(isset($costResources[901])) { $PLANET[$resource[901]]	-= $costResources[901]; }
			if(isset($costResources[902])) { $PLANET[$resource[902]]	-= $costResources[902]; }
			if(isset($costResources[903])) { $PLANET[$resource[903]]	-= $costResources[903]; }
			if(isset($costResources[921])) { $USER[$resource[921]]		-= $costResources[921]; }

			$sql	= 'UPDATE %%USERS%% SET
					'.$resource[$Element].' = :newTime
					WHERE
					id = :userId;';

			$db->update($sql, array(
				':newTime'	=> $USER[$resource[$Element]],
				':userId'	=> $USER['id']
			));

			PlayerTelemetry::action('account.officer', element: $Element, amount: $costResources[921] ?? 0);
			$this->save();
			$db->commit();
		}
		catch (Throwable $e)
		{
			$this->discardEconomy();
			$db->rollBack();
			throw $e;
		}
	}

	public function UpdateOfficier($Element)
	{
		global $USER, $PLANET, $resource, $pricelist, $reslist;
		
		if ((int) $Element === 667) {
			return;
		}

		$costResources		= BuildFunctions::getElementPrice($USER, $PLANET, $Element);
			
		if (!BuildFunctions::isTechnologieAccessible($USER, $PLANET, $Element) 
			|| !BuildFunctions::isElementBuyable($USER, $PLANET, $Element, $costResources) 
			|| $pricelist[$Element]['max'] <= $USER[$resource[$Element]]) {
			return;
		}

		// Security: see UpdateExtra(); without the economy layer the level-up cost is silently dropped.
		if(!isset($this->ecoObj)) {
			error_log('ShowOfficierPage::UpdateOfficier: aborted, economy layer inactive');
			return;
		}

		$db	= Database::get();
		$db->beginTransaction();
		try
		{
			// Decide on the row locked now, not on the one this request loaded: a parallel purchase, or a
			// staff grant, may have changed the levels since. This keeps one ability per group, Empereur
			// or Horus, and the shared price of the infinite officers (100 x 2^levels) exact.
			$current = $db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id FOR UPDATE;', array(':id' => $USER['id']));
			if (!$current) {
				$db->commit();
				return;
			}
			$lockedUser = $USER;
			foreach ($reslist['officier'] as $officierId) {
				$column = $resource[$officierId] ?? '';
				if ($column !== '' && array_key_exists($column, $current)) {
					$lockedUser[$column] = $current[$column];
				}
			}
			$costResources = BuildFunctions::getElementPrice($lockedUser, $PLANET, $Element);
			if (!BuildFunctions::isTechnologieAccessible($lockedUser, $PLANET, $Element)
				|| !BuildFunctions::isElementBuyable($lockedUser, $PLANET, $Element, $costResources)
				|| (int) $lockedUser[$resource[$Element]] >= $pricelist[$Element]['max']) {
				$db->commit();
				return;
			}

			// The page shown after the purchase reads the locked levels too.
			foreach ($reslist['officier'] as $officierId) {
				$column = $resource[$officierId] ?? '';
				if ($column !== '' && array_key_exists($column, $current)) {
					$USER[$column] = $current[$column];
				}
			}
			$USER[$resource[$Element]]	= (int) $lockedUser[$resource[$Element]] + 1;

			if(isset($costResources[901])) { $PLANET[$resource[901]]	-= $costResources[901]; }
			if(isset($costResources[902])) { $PLANET[$resource[902]]	-= $costResources[902]; }
			if(isset($costResources[903])) { $PLANET[$resource[903]]	-= $costResources[903]; }
			if(isset($costResources[921])) { $USER[$resource[921]]		-= $costResources[921]; }

			$sql	= 'UPDATE %%USERS%% SET
			'.$resource[$Element].' = :newTime
			WHERE
			id = :userId;';

			$db->update($sql, array(
				':newTime'	=> $USER[$resource[$Element]],
				':userId'	=> $USER['id']
			));

			PlayerTelemetry::action(ClassAbilities::isAbility($Element) ? 'account.ability' : 'account.officer',
				element: $Element, amount: $costResources[921] ?? 0);
			$this->save();
			$db->commit();
		}
		catch (Throwable $e)
		{
			$this->discardEconomy();
			$db->rollBack();
			throw $e;
		}
	}
	

	/**
	 * Partition mutually-exclusive class abilities into ordered choice subgroups using $locks.
	 * Elements gated by the admin officer (651) are skipped unless already owned by the player.
	 */
	public static function groupAbilitySubgroups(
		array $officierIds,
		array $locks,
		array $requirements,
		array $user,
		array $resource
	): array {
		$inOfficiers = array_flip(array_map('intval', $officierIds));
		$visited = array();
		$groups = array();

		foreach ($officierIds as $rawId) {
			$startId = (int) $rawId;
			if (isset($visited[$startId]) || (empty($locks[$startId]) && !ClassAbilities::isAbility($startId))) {
				continue;
			}
			if (($requirements[$startId][651] ?? 0) > 0 && empty($user[$resource[$startId] ?? ''])) {
				continue;
			}

			$component = array();
			$queue = array($startId);
			$visited[$startId] = true;
			while (!empty($queue)) {
				$cur = array_shift($queue);
				$component[] = $cur;
				foreach ($locks[$cur] ?? array() as $otherId => $isLocked) {
					$other = (int) $otherId;
					if (!$isLocked || !isset($inOfficiers[$other]) || isset($visited[$other])) {
						continue;
					}
					if (($requirements[$other][651] ?? 0) > 0 && empty($user[$resource[$other] ?? ''])) {
						continue;
					}
					$visited[$other] = true;
					$queue[] = $other;
				}
			}

			if (count($component) < 2 && !ClassAbilities::isAbility($startId)) {
				continue;
			}

			sort($component, SORT_NUMERIC);
			$chosenId = null;
			foreach ($component as $id) {
				$key = $resource[$id] ?? '';
				if ($key !== '' && !empty($user[$key])) {
					$chosenId = $id;
					break;
				}
			}

			$groups[] = array(
				'index' => count($groups) + 1,
				'ids' => $component,
				'chosenId' => $chosenId,
			);
		}

		return $groups;
	}

	/**
	 * Derive the group heading and the card titles from the element labels.
	 * When every card label reads "<prefix> : <name>" with the same prefix (S19 class groups,
	 * e.g. "Capacité Empire : Architecte"), the prefix becomes the group title and each card
	 * keeps only its short name. Otherwise (mixed classes in one group) there is no group title
	 * and each card keeps its full label.
	 *
	 * @param list<int> $ids
	 * @param array<int|string, mixed> $techLabels
	 * @return array{groupTitle: string, cardTitles: array<int, string>}
	 */
	public static function deriveGroupTitleAndCardNames(array $ids, array $techLabels): array
	{
		$fullTitles = array();
		$prefixes = array();
		$shortTitles = array();
		foreach ($ids as $rawId) {
			$id = (int) $rawId;
			$label = trim((string) ($techLabels[$id] ?? ''));
			$fullTitles[$id] = $label;
			if (preg_match('/^(.+?)\s*:\s*(.+)$/u', $label, $match)) {
				$prefixes[$id] = trim($match[1]);
				$shortTitles[$id] = trim($match[2]);
			}
		}

		$shared = !empty($fullTitles)
			&& count($prefixes) === count($fullTitles)
			&& count(array_unique($prefixes)) === 1;
		if (!$shared) {
			return array('groupTitle' => '', 'cardTitles' => $fullTitles);
		}

		$groupTitle = (string) preg_replace('/\bRaider\b/u', 'Raideur', (string) reset($prefixes));

		return array('groupTitle' => $groupTitle, 'cardTitles' => $shortTitles);
	}

	/**
	 * Prepare card description and bonus lines for mutually-exclusive group cards:
	 * - strips the redundant "Mutuellement exclusif..." / "Incompatible avec les autres..." paragraph (already conveyed by the group frame,
	 *   while TECH.php stays intact for the Techtree and element info dialog);
	 * - moves a trailing plain-text effect paragraph into extraBonuses when no structured elementBonus
	 *   exists, so every card renders its bonuses in the same framed box.
	 *
	 * @param array<string, mixed> $elementBonus
	 * @return array{description: string, extraBonuses: list<string>}
	 */
	public static function formatGroupCardText(string $shortDescription, array $elementBonus): array
	{
		$parts = preg_split('/(?:<br\s*\/?>\s*){2,}/i', trim($shortDescription));
		if (!is_array($parts)) {
			return array('description' => trim($shortDescription), 'extraBonuses' => array());
		}

		$kept = array();
		foreach ($parts as $part) {
			$clean = trim($part);
			if ($clean === '') {
				continue;
			}
			if (preg_match('/^(?:Mutuellement\s+exclusif|Mutually\s+exclusive|Incompatible\s+avec\s+les\s+autres|Cannot\s+be\s+combined\s+with)/iu', $clean)) {
				continue;
			}
			$kept[] = $clean;
		}

		$extraBonuses = array();
		if (empty($elementBonus) && count($kept) >= 2) {
			$extraBonuses[] = array_pop($kept);
		}

		return array(
			'description' => implode('<br><br>', $kept),
			'extraBonuses' => $extraBonuses,
		);
	}

	/**
	 * The two branches of the officer tree, each ending on its exclusive apex (Empereur or Horus). The tiers
	 * inside a branch come from the requirements (BuildFunctions), never from this list.
	 */
	const OFFICER_BRANCHES = array(
		'economy'	=> array('apex' => 615, 'ids' => array(601, 603, 605, 606, 607, 608, 609, 615)),
		'military'	=> array('apex' => 616, 'ids' => array(602, 604, 610, 611, 612, 613, 614, 616)),
	);

	/** Officers page: talent tree, infinite officers and temporary bonuses. */
	public function show()
	{
		$this->render('officers');
	}

	/** Classes page (game.php?page=officier&mode=classes): active class and the three ability groups. */
	public function classes()
	{
		$this->render('classes');
	}

	/**
	 * Tiers of a branch: an officer sits one tier below its deepest prerequisite of the same branch.
	 *
	 * @param list<int> $ids
	 * @param array<int, array<int, int>> $requirements
	 * @return array<int, list<int>> tier (from 1) => officer ids, in branch order
	 */
	public static function branchTiers(array $ids, array $requirements): array
	{
		$inBranch = array_flip(array_map('intval', $ids));
		$depth = array();
		$resolve = function (int $id, array $path) use (&$resolve, &$depth, $inBranch, $requirements): int {
			if (isset($depth[$id])) {
				return $depth[$id];
			}
			$tier = 1;
			foreach ($requirements[$id] ?? array() as $reqId => $level) {
				$reqId = (int) $reqId;
				if (isset($inBranch[$reqId]) && !isset($path[$reqId])) {
					$tier = max($tier, $resolve($reqId, $path + array($id => true)) + 1);
				}
			}
			return $depth[$id] = $tier;
		};

		$tiers = array();
		foreach ($ids as $id) {
			$tiers[$resolve((int) $id, array())][] = (int) $id;
		}
		ksort($tiers);

		return $tiers;
	}

	/**
	 * Boîte aux Lettres of the home planet (DmMailCronjob): at 23:00 the dark matter is brought to 100 x the
	 * level, and the gauge keeps what the player still held at the rounds of the current level.
	 *
	 * @return array{level: int, daily: int, progress: int, cap: int, percent: int}
	 */
	public static function mailBox(int $level, int $progress): array
	{
		require_once 'includes/classes/cronjob/DmMailCronjob.class.php';
		$gauge = DmMailCronjob::gauge($level, $progress);

		return array('level' => max(0, $level), 'daily' => $gauge['cap']) + $gauge;
	}

	/**
	 * Levels of a class ability that unlock something more than its per-level bonus: the step bonuses
	 * (Architecte planets, Explorateur expeditions). The Savant Fou ships are listed in its description.
	 *
	 * @param array<int, string> $stepLabels ability id => label of one step
	 * @return array<int, list<string>> level => labels, by level
	 */
	public static function abilityMilestones(int $id, array $stepLabels): array
	{
		$milestones = array();
		if (isset($stepLabels[$id])) {
			foreach (ClassAbilities::STEP_LEVELS as $level) {
				$milestones[$level][] = $stepLabels[$id];
			}
		}

		return $milestones;
	}

	/**
	 * Confirmation prompt shown before picking level 1 of an exclusive ability or officer.
	 *
	 * @param list<string> $otherTitles
	 * @param array<string, mixed>|\ArrayAccess $lng
	 */
	public static function abilityChooseConfirm(string $chosenTitle, array $otherTitles, $lng = array(), string $groupTitle = ''): string
	{
		$chosenTitle = trim($chosenTitle);
		$groupTitle = trim($groupTitle);
		if ($chosenTitle === '') {
			return '';
		}

		if ($groupTitle !== '') {
			$first = function_exists('mb_strtolower') ? mb_strtolower(mb_substr($groupTitle, 0, 1, 'UTF-8'), 'UTF-8') : strtolower(substr($groupTitle, 0, 1));
			$rest = function_exists('mb_substr') ? mb_substr($groupTitle, 1, null, 'UTF-8') : substr($groupTitle, 1);
			$groupLabel = $first . $rest;
			$groupTemplate = (isset($lng['of_ability_choose_confirm_group']) && is_string($lng['of_ability_choose_confirm_group']) && $lng['of_ability_choose_confirm_group'] !== '')
				? $lng['of_ability_choose_confirm_group']
				: 'Oh ! Tu veux %s, la %s ? Réfléchis bien avant de choisir !';
			return sprintf($groupTemplate, $chosenTitle, $groupLabel);
		}

		$others = array();
		foreach ($otherTitles as $title) {
			$title = trim((string) $title);
			if ($title !== '') {
				$others[] = $title;
			}
		}
		if (empty($others)) {
			return '';
		}

		$and = (isset($lng['of_ability_choose_confirm_and']) && is_string($lng['of_ability_choose_confirm_and']) && $lng['of_ability_choose_confirm_and'] !== '')
			? $lng['of_ability_choose_confirm_and']
			: ' et ';
		if (count($others) === 1) {
			$lockedList = $others[0];
		} else {
			$last = array_pop($others);
			$lockedList = implode(', ', $others) . $and . $last;
		}

		$template = (isset($lng['of_ability_choose_confirm']) && is_string($lng['of_ability_choose_confirm']) && $lng['of_ability_choose_confirm'] !== '')
			? $lng['of_ability_choose_confirm']
			: 'Choisir « %s » ? Ce choix est définitif et verrouillera %s.';

		return sprintf($template, $chosenTitle, $lockedList);
	}

	/**
	 * Coded per-level and unlock effects of a class ability that live in ClassAbilities rather than uni1_vars
	 * (Ravitailleur fuel, Marchand fee/DM, Architecte fields, Savant Fou moon buildings and lunar base fields).
	 *
	 * @param array<string, mixed> $lng
	 * @return list<string>
	 */
	public static function abilityExtraBonuses(int $id, array $lng): array
	{
		$table = is_array($lng['of_ability_extra'] ?? null) ? $lng['of_ability_extra'] : array();
		if (isset($table[$id]) && is_array($table[$id])) {
			return array_values($table[$id]);
		}

		$defaults = array(
			ClassAbilities::SUPPLIER      => array('-' . ClassAbilities::SUPPLIER_FUEL_PERCENT . ' % Consommation de deutérium'),
			ClassAbilities::TRADER        => array('-' . ClassAbilities::TRADER_DISCOUNT_PERCENT . ' % Frais et coût MN au Marchand'),
			ClassAbilities::ARCHITECT     => array('+' . ClassAbilities::ARCHITECT_FIELDS . ' Cases par planète'),
			ClassAbilities::MAD_SCIENTIST => array('+' . ClassAbilities::MOON_BASE_FIELDS . ' cases / niv. de Base lunaire', 'Tout constructible sur les lunes', '+1 vaisseau MN débloqué'),
		);

		return $defaults[$id] ?? array();
	}

	/** Officers locked out by $id (vars_lock among officers): Empereur and Horus lock each other. */
	private static function rivals(int $id, array $locks, array $officiers): array
	{
		$rivals = array();
		foreach ($locks[$id] ?? array() as $otherId => $isLocked) {
			if ($isLocked && in_array((int) $otherId, $officiers)) {
				$rivals[] = (int) $otherId;
			}
		}

		return $rivals;
	}

	/** One card of the officer tree, shown even while its requirements are missing. */
	private static function officerCard(int $Element): array
	{
		global $USER, $PLANET, $resource, $reslist, $pricelist, $locks, $requeriments, $LNG;

		$level = (int) ($USER[$resource[$Element]] ?? 0);
		$maxLevel = (int) $pricelist[$Element]['max'];
		$costResources = BuildFunctions::getElementPrice($USER, $PLANET, $Element);
		$costOverflow = BuildFunctions::getRestPrice($USER, $PLANET, $Element, $costResources);
		$accessible = BuildFunctions::isTechnologieAccessible($USER, $PLANET, $Element);

		$rivals = self::rivals($Element, is_array($locks ?? null) ? $locks : array(), $reslist['officier']);
		$lockedBy = null;
		foreach ($rivals as $rival) {
			if (!empty($USER[$resource[$rival] ?? ''])) {
				$lockedBy = $rival;
				break;
			}
		}

		$requirements = array();
		foreach ($requeriments[$Element] ?? array() as $reqId => $reqLvl) {
			$reqKey = $resource[$reqId] ?? '';
			$own = $reqKey !== '' ? (int) ($PLANET[$reqKey] ?? $USER[$reqKey] ?? 0) : 0;
			$requirements[$reqId] = array('own' => $own, 'need' => (int) $reqLvl, 'met' => $own >= (int) $reqLvl);
		}

		if ($lockedBy !== null) {
			$status = 'locked';
		} elseif ($level >= $maxLevel) {
			$status = 'maxed';
		} elseif (!$accessible) {
			$status = 'blocked';
		} elseif (BuildFunctions::isElementBuyable($USER, $PLANET, $Element, $costResources)) {
			$status = 'available';
		} else {
			$status = 'expensive';
		}

		$confirmMessage = '';
		if ($level === 0 && $lockedBy === null && !empty($rivals)) {
			$rivalTitles = array();
			foreach ($rivals as $rivalId) {
				$rivalTitles[] = (string) ($LNG['tech'][$rivalId] ?? '');
			}
			$confirmMessage = self::abilityChooseConfirm((string) ($LNG['tech'][$Element] ?? ''), $rivalTitles, $LNG ?? array());
		}

		return array(
			'level'			=> $level,
			'maxLevel'		=> $maxLevel,
			'costResources'	=> $costResources,
			'costOverflow'	=> $costOverflow,
			'buyable'		=> $status === 'available',
			'elementBonus'	=> BuildFunctions::getAvalibleBonus($Element),
			'status'		=> $status,
			'lockedBy'		=> $lockedBy,
			'rivals'		=> $rivals,
			'requirements'	=> $requirements,
			'confirmMessage'=> $confirmMessage,
		);
	}

	/** Dark matter of the Boîte aux Lettres of the home planet. */
	private static function homeMailBox(): array
	{
		global $USER, $PLANET;

		if (isset($PLANET['id'], $USER['id_planet']) && (int) $PLANET['id'] === (int) $USER['id_planet']) {
			$level = (int) ($PLANET['post_mail'] ?? 0);
		} else {
			$level = (int) Database::get()->selectSingle('SELECT post_mail FROM %%PLANETS%% WHERE id = :id;',
				array(':id' => (int) ($USER['id_planet'] ?? 0)), 'post_mail');
		}

		return self::mailBox($level, (int) ($USER['post_mail_progress'] ?? 0))
			+ array('gauge' => DmMailCronjob::hasGauge($USER['universe']));
	}

	private function render(string $view)
	{
		global $USER, $PLANET, $resource, $reslist, $LNG, $pricelist, $locks, $requeriments;

		$pages = self::officerPages();
		if (empty($pages[$view]) && !($view === 'officers' && $pages['extras'])) {
			$this->printMessage($LNG['sys_module_inactive']);
			return;
		}

		$updateID	  = HTTP::_GP('id', 0);

		if (!empty($updateID) && $_SERVER['REQUEST_METHOD'] === 'POST' && $USER['urlaubs_modus'] == 0)
		{
			if (in_array($updateID, $pages['officers']) || in_array($updateID, $pages['classes'])) {
				$this->UpdateOfficier($updateID);
			} elseif($view === 'officers' && $pages['extras'] && in_array($updateID, $reslist['dmfunc'])) {
				$this->UpdateExtra($updateID);
			}
		}

		$darkmatterList	= array();
		$officierList	= array();

		if($view === 'officers' && isModuleAvailable(MODULE_DMEXTRAS))
		{
			foreach($reslist['dmfunc'] as $Element)
			{
				if($USER[$resource[$Element]] > TIMESTAMP) {
					$this->tplObj->execscript("GetOfficerTime(".$Element.", ".($USER[$resource[$Element]] - TIMESTAMP).");");
				}

				$costResources		= BuildFunctions::getElementPrice($USER, $PLANET, $Element);
				$buyable			= BuildFunctions::isElementBuyable($USER, $PLANET, $Element, $costResources);
				$costOverflow		= BuildFunctions::getRestPrice($USER, $PLANET, $Element, $costResources);
				$elementBonus		= BuildFunctions::getAvalibleBonus($Element);

				$darkmatterList[$Element]	= array(
					'timeLeft'			=> max($USER[$resource[$Element]] - TIMESTAMP, 0),
					'costResources'		=> $costResources,
					'buyable'			=> $buyable,
					'time'				=> $pricelist[$Element]['time'],
					'costOverflow'		=> $costOverflow,
					'elementBonus'		=> $elementBonus,
				);
			}
		}

		if(isModuleAvailable(MODULE_OFFICIER))
		{
			foreach($reslist['officier'] as $Element)
			{
				if ((int) $Element === 651) {
					continue;
				}
				if ((int) $Element === 667 ? empty($USER[$resource[667]]) : !BuildFunctions::isTechnologieAccessible($USER, $PLANET, $Element))
					continue;

				$costResources		= BuildFunctions::getElementPrice($USER, $PLANET, $Element);
				$buyable			= BuildFunctions::isElementBuyable($USER, $PLANET, $Element, $costResources);
				$costOverflow		= BuildFunctions::getRestPrice($USER, $PLANET, $Element, $costResources);
				$elementBonus		= BuildFunctions::getAvalibleBonus($Element);

				$officierList[$Element]	= array(
					'level'				=> $USER[$resource[$Element]],
					'maxLevel'			=> $pricelist[$Element]['max'],
					'costResources'		=> $costResources,
					'buyable'			=> $buyable,
					'costOverflow'		=> $costOverflow,
					'elementBonus'		=> $elementBonus,
				);
			}
		}

		$abilityGroups = array();
		$groupedIds = array();
		$specialClasses = array();
		$standardOfficiers = array();
		$officierChoiceGroups = array();
		$officerBranches = array();
		$infiniteOfficers = array();
		$infinite = array();
		$abilityIndex = 0;
		$officierGroupIndex = 0;

		// Officers placed in the tree or in the infinite block: never listed a second time.
		$placed = array();
		foreach (self::OFFICER_BRANCHES as $branch) {
			foreach ($branch['ids'] as $id) {
				$placed[$id] = true;
			}
		}
		foreach (BuildFunctions::SHARED_PRICE_OFFICERS as $id) {
			$placed[$id] = true;
		}

		if (isModuleAvailable(MODULE_OFFICIER)) {
			$rawGroups = self::groupAbilitySubgroups(
				$reslist['officier'],
				is_array($locks ?? null) ? $locks : array(),
				is_array($requeriments ?? null) ? $requeriments : array(),
				$USER,
				$resource
			);
			$stepLabels = array(
				ClassAbilities::ARCHITECT	=> $LNG['of_milestone_planet'] ?? '+1 planète',
				ClassAbilities::EXPLORER	=> isset($LNG['of_milestone_expedition_short']) ? $LNG['of_milestone_expedition_short'] : '+1 slot expédition',
			);

			foreach ($rawGroups as $group) {
				$isClassAbilityGroup = min($group['ids']) >= 658 && max($group['ids']) <= 666;
				if (!$isClassAbilityGroup) {
					$inTree = true;
					foreach ($group['ids'] as $Element) {
						$inTree = $inTree && isset($placed[$Element]);
					}
					// Empereur or Horus: the apex of their branch in the officer tree.
					if ($inTree) {
						foreach ($group['ids'] as $Element) {
							$groupedIds[$Element] = true;
						}
						continue;
					}
				}
				if ($isClassAbilityGroup !== ($view === 'classes')) {
					foreach ($group['ids'] as $Element) {
						$groupedIds[$Element] = true;
					}
					continue;
				}
				if (!$isClassAbilityGroup && $group['chosenId'] === null) {
					$anyAccessible = false;
					foreach ($group['ids'] as $Element) {
						if (BuildFunctions::isTechnologieAccessible($USER, $PLANET, $Element)) {
							$anyAccessible = true;
							break;
						}
					}
					if (!$anyAccessible) {
						foreach ($group['ids'] as $Element) {
							$groupedIds[$Element] = true;
						}
						continue;
					}
				}
				$titles = self::deriveGroupTitleAndCardNames($group['ids'], (array) ($LNG['tech'] ?? array()));
				$items = array();
				foreach ($group['ids'] as $Element) {
					$groupedIds[$Element] = true;
					$level = (int) ($USER[$resource[$Element]] ?? 0);
					$maxLevel = (int) $pricelist[$Element]['max'];
					$costResources = BuildFunctions::getElementPrice($USER, $PLANET, $Element);
					$costOverflow = BuildFunctions::getRestPrice($USER, $PLANET, $Element, $costResources);
					$isLocked = $group['chosenId'] !== null && $group['chosenId'] !== $Element;
					$isSelected = $group['chosenId'] === $Element;
					$buyable = !$isLocked
						&& $level < $maxLevel
						&& BuildFunctions::isTechnologieAccessible($USER, $PLANET, $Element)
						&& BuildFunctions::isElementBuyable($USER, $PLANET, $Element, $costResources);

					$missingReqs = array();
					foreach ($requeriments[$Element] ?? array() as $reqId => $reqLvl) {
						$reqKey = $resource[$reqId] ?? '';
						$ownLvl = $reqKey !== '' ? (int) ($PLANET[$reqKey] ?? $USER[$reqKey] ?? 0) : 0;
						if ($ownLvl < (int) $reqLvl) {
							$missingReqs[$reqId] = array('own' => $ownLvl, 'need' => (int) $reqLvl);
						}
					}
					$elementBonus = BuildFunctions::getAvalibleBonus($Element);
					$cardText = self::formatGroupCardText((string) ($LNG['shortDescription'][$Element] ?? ''), $elementBonus);
					$cardTitle = (string) ($titles['cardTitles'][$Element] ?? '');
					$confirmMessage = '';
					if ($group['chosenId'] === null && $level === 0) {
						$otherTitles = array();
						foreach ($group['ids'] as $otherId) {
							if ((int) $otherId !== (int) $Element) {
								$otherTitles[] = (string) (($titles['cardTitles'][$otherId] ?? '') !== '' ? $titles['cardTitles'][$otherId] : ($LNG['tech'][$otherId] ?? ''));
							}
						}
						$chosenLabel = $cardTitle !== '' ? $cardTitle : (string) ($LNG['tech'][$Element] ?? '');
						$confirmMessage = self::abilityChooseConfirm($chosenLabel, $otherTitles, $LNG ?? array(), (string) ($titles['groupTitle'] ?? ''));
					}
					$items[$Element] = array(
						'level' => $level,
						'maxLevel' => $maxLevel,
						'costResources' => $costResources,
						'buyable' => $buyable,
						'costOverflow' => $costOverflow,
						'elementBonus' => $elementBonus,
						'cardTitle' => $cardTitle,
						'extraBonuses' => $isClassAbilityGroup ? self::abilityExtraBonuses((int) $Element, is_array($LNG ?? null) ? $LNG : array()) : $cardText['extraBonuses'],
						'status' => $isSelected ? 'selected' : ($isLocked ? 'locked' : 'available'),
						'lockedBy' => $isLocked ? $group['chosenId'] : null,
						'missingReqs' => $missingReqs,
						'confirmMessage' => $confirmMessage,
						'milestones' => $isClassAbilityGroup
							? self::abilityMilestones((int) $Element, $stepLabels)
							: array(),
					);
				}

				// Price of each level of the group (the same for its three abilities).
				$priceLadder = array();
				if ($isClassAbilityGroup) {
					$first = (int) reset($group['ids']);
					for ($level = 1; $level <= (int) $pricelist[$first]['max']; $level++) {
						$priceLadder[$level] = (int) (BuildFunctions::getElementPrice($USER, $PLANET, $first, false, $level)[921] ?? 0);
					}
				}

				$chosenId = $group['chosenId'];
				$built = array(
					'index' => $isClassAbilityGroup ? ++$abilityIndex : ++$officierGroupIndex,
					'count' => count($items),
					'title' => $titles['groupTitle'],
					'chosenId' => $chosenId,
					'chosenTitle' => $chosenId !== null ? ($titles['cardTitles'][$chosenId] ?? '') : '',
					'chosenLevel' => $chosenId !== null ? (int) ($USER[$resource[$chosenId]] ?? 0) : 0,
					'chosenMaxLevel' => $chosenId !== null ? (int) $pricelist[$chosenId]['max'] : 0,
					'priceLadder' => $priceLadder,
					'items' => $items,
				);
				if ($isClassAbilityGroup) {
					$abilityGroups[] = $built;
				} else {
					$officierChoiceGroups[] = $built;
				}
			}

			foreach ($officierList as $Element => $entry) {
				if (isset($groupedIds[$Element])) {
					continue;
				}
				if ((int) $Element === 667) {
					if ($view === 'classes') {
						$specialClasses[$Element] = $entry;
					}
				} elseif ($view === 'officers' && !isset($placed[$Element])) {
					$standardOfficiers[$Element] = $entry;
				}
			}

			if ($view === 'officers') {
				$officiers = $pages['officers'];
				$invested = array();
				foreach (self::OFFICER_BRANCHES as $key => $branch) {
					$ids = array_values(array_filter($branch['ids'], static function ($id) use ($officiers) {
						return in_array($id, $officiers, true);
					}));
					if (empty($ids)) {
						continue;
					}
					$tiers = array();
					$invested[$key] = 0;
					foreach (self::branchTiers($ids, is_array($requeriments ?? null) ? $requeriments : array()) as $tier => $tierIds) {
						foreach ($tierIds as $id) {
							$tiers[$tier][$id] = self::officerCard($id);
							$invested[$key] += $tiers[$tier][$id]['level'];
						}
					}
					$apex = in_array($branch['apex'], $ids, true) ? $branch['apex'] : null;
					$officerBranches[$key] = array(
						'key'		=> $key,
						'title'		=> $LNG['of_branch_'.$key] ?? ucfirst($key),
						'apex'		=> $apex,
						'apexOwned'	=> $apex !== null && !empty($USER[$resource[$apex]]),
						'tiers'		=> $tiers,
						'invested'	=> $invested[$key],
					);
				}

				foreach (BuildFunctions::SHARED_PRICE_OFFICERS as $id) {
					if (in_array($id, $officiers, true)) {
						$infiniteOfficers[$id] = self::officerCard($id);
					}
				}
				if (!empty($infiniteOfficers)) {
					$gates = array();
					foreach (self::OFFICER_BRANCHES as $branch) {
						$gates[$branch['apex']] = !empty($USER[$resource[$branch['apex']]]);
					}
					$first = (int) array_key_first($infiniteOfficers);
					$infinite = array(
						'levels'	=> BuildFunctions::sharedPriceLevel($USER),
						'base'		=> (int) ($pricelist[$first]['cost'][921] ?? 0),
						'price'		=> (int) ($infiniteOfficers[$first]['costResources'][921] ?? 0),
						'gates'		=> $gates,
						'unlocked'	=> in_array(true, $gates, true),
					);
				}

				// Open the branch the player follows: its apex, or the more levels bought.
				$activeBranch = (string) array_key_first($officerBranches);
				foreach ($officerBranches as $key => $branch) {
					if ($branch['apexOwned']) {
						$activeBranch = $key;
						break;
					}
					if ($branch['invested'] > ($officerBranches[$activeBranch]['invested'] ?? 0)) {
						$activeBranch = $key;
					}
				}
			}
		}

		$this->assign(array(
			'officierView'		=> $view,
			'officierFormAction' => $view === 'classes' ? 'game.php?page=officier&mode=classes' : 'game.php?page=officier',
			'officierList'		=> $officierList,
			'abilityGroups'		=> $abilityGroups,
			'officierChoiceGroups' => $officierChoiceGroups,
			'specialClasses'	=> $specialClasses,
			'standardOfficiers'	=> $standardOfficiers,
			'officerBranches'	=> $officerBranches,
			'activeBranch'		=> $activeBranch ?? '',
			'infiniteOfficers'	=> $infiniteOfficers,
			'infinite'			=> $infinite,
			'darkmatterBalance'	=> (float) ($USER['darkmatter'] ?? 0),
			'mailBox'			=> $view === 'officers' ? self::homeMailBox() : array(),
			'darkmatterList'	=> $darkmatterList,
			// Staff still see the temporary bonuses with the module off, marked so: players see nothing then.
			'darkmatterOn'		=> isModuleOn(MODULE_DMEXTRAS),
			'isStaff'			=> $USER['authlevel'] > AUTH_USR,
			'of_dm_trade'		=> sprintf($LNG['of_dm_trade'], $LNG['tech'][921]),
		));

		$this->display('page.officier.default.tpl');
	}
}
