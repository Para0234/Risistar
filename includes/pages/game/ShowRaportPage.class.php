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

class ShowRaportPage extends AbstractGamePage
{
	public static $requireModule = 0;
	
	protected $disableEcoSystem = true;

	function __construct() 
	{
		parent::__construct();
	}
	
	private function BCWrapperPreRev2321($combatReport)
	{
		if(isset($combatReport['moon']['desfail']))
		{
			$combatReport['moon']	= array(
				'moonName'				=> $combatReport['moon']['name'],
				'moonChance'			=> $combatReport['moon']['chance'],
				'moonDestroySuccess'	=> !$combatReport['moon']['desfail'],
				'fleetDestroyChance'	=> $combatReport['moon']['chance2'],
				'fleetDestroySuccess'	=> !$combatReport['moon']['fleetfail']
			);			
		}
		elseif(isset($combatReport['moon'][0]))
		{
			$combatReport['moon']	= array(
				'moonName'				=> $combatReport['moon'][1],
				'moonChance'			=> $combatReport['moon'][0],
				'moonDestroySuccess'	=> !$combatReport['moon'][2],
				'fleetDestroyChance'	=> $combatReport['moon'][3],
				'fleetDestroySuccess'	=> !$combatReport['moon'][4]
			);			
		}
		
		if(isset($combatReport['simu']))
		{
			$combatReport['additionalInfo'] = $combatReport['simu'];
		}
		
		if(isset($combatReport['debris'][0]))
		{
            $combatReport['debris'] = array(
                901	=> $combatReport['debris'][0],
                902	=> $combatReport['debris'][1]
            );
		}
		
		if (!empty($combatReport['steal']['metal']))
		{
			$combatReport['steal'] = array(
				901	=> $combatReport['steal']['metal'],
				902	=> $combatReport['steal']['crystal'],
				903	=> $combatReport['steal']['deuterium']
			);
		}
		
		return $combatReport;
	}

	private function decorateCombatReport(array $combatReport): array
	{
		global $pricelist;
		require_once 'includes/pages/game/ShowTechtreePage.class.php';
		require_once 'includes/classes/SpyReportStore.class.php';
		require_once 'includes/classes/SpyReportSummary.class.php';

		if (empty($combatReport['rounds']) || !is_array($combatReport['rounds'])) {
			$combatReport['rounds'] = array();
			return $combatReport;
		}

		$combatReport['rounds'] = self::expandCombatReportRounds($combatReport['rounds']);

		foreach ($combatReport['rounds'] as &$round) {
			$shipIds = array();
			foreach (array('attacker', 'defender') as $side) {
				if (empty($round[$side]) || !is_array($round[$side])) {
					$round[$side] = array();
					continue;
				}
				foreach ($round[$side] as $player) {
					if (empty($player['ships']) || !is_array($player['ships'])) {
						continue;
					}
					foreach ($player['ships'] as $shipId => $shipData) {
						$shipIds[(int) $shipId] = true;
					}
				}
			}
			ksort($shipIds, SORT_NUMERIC);
			$round['shipIds'] = ShowTechtreePage::orderFleet(array_keys($shipIds), $pricelist ?? array());
			$round['attackLabels'] = array();
			$round['shipIcons'] = array();
			foreach ($round['shipIds'] as $shipId) {
				$round['shipIcons'][$shipId] = SpyReportSummary::classIcon((int) $shipId, $pricelist ?? array());
				if (self::isAttackerCombatLabel((int) $shipId)) {
					$round['attackLabels'][$shipId] = true;
				}
			}
		}
		unset($round);

		return $combatReport;
	}

	/**
	 * GenerateReport() writes attack, hull and shield per ship only when they differ from the ones last written for
	 * the same fleet and ship type (reportShipEntry()): a later round holds array(amount). Put them back, so every
	 * entry is array(amount, attack, hull, shield) as in older reports. Fleets keep their place in every round.
	 */
	public static function expandCombatReportRounds(array $rounds): array
	{
		$lastStats = array();
		foreach ($rounds as $roundKey => $round) {
			foreach (array('attacker', 'defender') as $side) {
				if (empty($round[$side]) || !is_array($round[$side])) {
					continue;
				}
				foreach ($round[$side] as $playerKey => $player) {
					if (empty($player['ships']) || !is_array($player['ships'])) {
						continue;
					}
					$userID = isset($player['userID']) ? $player['userID'] : null;
					foreach ($player['ships'] as $shipId => $shipData) {
						if (!is_array($shipData)) {
							continue;
						}
						if (count($shipData) >= 4) {
							$lastStats[$side][$playerKey][$shipId] = array($userID, $shipData[1], $shipData[2], $shipData[3]);
							continue;
						}
						if (count($shipData) !== 1 || !isset($lastStats[$side][$playerKey][$shipId])
							|| $lastStats[$side][$playerKey][$shipId][0] !== $userID) {
							continue;
						}
						$stats = $lastStats[$side][$playerKey][$shipId];
						$rounds[$roundKey][$side][$playerKey]['ships'][$shipId] = array($shipData[0], $stats[1], $stats[2], $stats[3]);
					}
				}
			}
		}

		return $rounds;
	}

	/**
	 * Attack fleets cannot carry planetary defenses or orbital stations.
	 * shipclass 3 in uni1_vars: solar satellite and orbital stations.
	 */
	public static function isAttackerCombatLabel(int $shipId): bool
	{
		global $reslist;

		$defense = isset($reslist['defense']) ? $reslist['defense'] : array();
		$missile = isset($reslist['missile']) ? $reslist['missile'] : array();
		if (in_array($shipId, $defense, false) || in_array($shipId, $missile, false)) {
			return false;
		}

		static $orbitalIds = array(212, 227, 228, 229, 230, 231);
		if (in_array($shipId, $orbitalIds, true)) {
			return false;
		}

		return true;
	}
	
	/**
	 * Players who ticked the classic combat report setting get the pre-S20 table layout.
	 */
	private function getReportTemplate(): string
	{
		global $USER;

		return self::reportTemplateFor(is_array($USER) ? $USER : array());
	}

	/**
	 * The attacker lost every ship in the first round: the attacker only learns that contact was lost.
	 */
	public static function attackerLostContact(array $combatReport): bool
	{
		return ($combatReport['result'] ?? '') == 'r' && count($combatReport['rounds'] ?? array()) <= 2;
	}

	public static function reportTemplateFor(array $user): string
	{
		return !empty($user['combatReportClassic']) ? 'shared.mission.raport.classic.tpl' : 'shared.mission.raport.tpl';
	}
	
	function battlehall() 
	{
		global $LNG, $USER;
		
		$LNG->includeData(array('FLEET'));
		$this->setWindow('popup');

		$db = Database::get();

		$RID		= HTTP::_GP('raport', '');

		$sql = "SELECT 
			raport, time,
			(
				SELECT GROUP_CONCAT(COALESCE(NULLIF(t.username, ''), u.username) SEPARATOR ' & ')
				FROM %%TOPKB_USERS%% t LEFT JOIN %%USERS%% u ON u.id = t.uid
				WHERE t.rid = %%RW%%.rid AND t.role = 1
			) as attacker,
			(
				SELECT GROUP_CONCAT(COALESCE(NULLIF(t.username, ''), u.username) SEPARATOR ' & ')
				FROM %%TOPKB_USERS%% t LEFT JOIN %%USERS%% u ON u.id = t.uid
				WHERE t.rid = %%RW%%.rid AND t.role = 2
			) as defender
			FROM %%RW%%
			WHERE rid = :reportID
			AND EXISTS (
				SELECT 1 FROM %%TOPKB%%
				WHERE %%TOPKB%%.rid = %%RW%%.rid
				AND %%TOPKB%%.universe = :universe
			);";
		$reportData = $db->selectSingle($sql, array(
			':reportID'	=> $RID,
			':universe'	=> Universe::current(),
		));

		if(empty($reportData)) {
			$this->printMessage($LNG['sys_raport_not_found']);
		}

		$Info		= array($reportData["attacker"], $reportData["defender"]);
		
		require_once 'includes/classes/CombatReportCodec.class.php';
		$combatReport			= CombatReportCodec::decode((string) $reportData['raport']);
		if($combatReport === false) {
			$this->printMessage($LNG['sys_raport_not_found']);
		}
		// Until the fight is listed, its public link shows no more than the attacker may see:
		// after a first-round loss, only that contact was lost. Admins see it all.
		require_once 'includes/classes/BattleHall.class.php';
		if($USER['authlevel'] != AUTH_ADM && !BattleHall::isListed((int) $reportData['time'], TIMESTAMP)
			&& self::attackerLostContact($combatReport)) {
			$this->printMessage($LNG['sys_raport_lost_contact']);
		}
		$combatReport['time']	= _date($LNG['php_tdformat'], $combatReport['time'], $USER['timezone']);
		$combatReport			= $this->decorateCombatReport($this->BCWrapperPreRev2321($combatReport));
		
		$this->assign(array(
			'Raport'	=> $combatReport,
			'Info'		=> $Info,
			'pageTitle'	=> $LNG['lm_topkb']
		));
		
		$this->display($this->getReportTemplate());
	}
	
	/** The names of one side of the fight, as the first round lists them ("Para & Vega"). */
	public static function sideNames(array $combatReport, string $side): string
	{
		$names = array();
		foreach ($combatReport['rounds'][0][$side] ?? array() as $player) {
			$name = $combatReport['players'][$player['userID'] ?? 0]['name'] ?? '';
			if ($name !== '') {
				$names[$name] = true;
			}
		}
		return implode(' & ', array_keys($names));
	}

	/** Both report URLs may grant access, including the public Hall after its embargo. */
	public static function visibleReport(string $rid, array $user): ?array
	{
		require_once 'includes/classes/CombatReportCodec.class.php';
		require_once 'includes/classes/BattleHall.class.php';
		$row = Database::get()->selectSingle('SELECT raport, attacker, defender, time,
			EXISTS (SELECT 1 FROM %%TOPKB%% WHERE rid = :hall AND universe = :uni) AS publicReport
			FROM %%RW%% WHERE rid = :rid', [':rid'=>$rid, ':hall'=>$rid, ':uni'=>Universe::current()]);
		if (!$row) return null;
		[$attacker, $defender, $admin] = self::participants($row, $user);
		if (!$attacker && !$defender && !$admin && !$row['publicReport']) return null;
		$report = CombatReportCodec::decode((string)$row['raport']);
		if (!$report) return null;
		if (!$defender && self::attackerLostContact($report)) {
			$private = $admin && !$attacker;
			$public = $row['publicReport'] && ($user['authlevel'] == AUTH_ADM || BattleHall::isListed((int)$row['time'], TIMESTAMP));
			if (!$private && !$public) return null;
		}
		return $report;
	}

	private static function participants(array $row, array $user): array
	{
		// Empty lists are public for pre-r2484 reports.
		return [
			empty($row['attacker']) || in_array($user['id'], explode(',', $row['attacker'])),
			empty($row['defender']) || in_array($user['id'], explode(',', $row['defender'])),
			StaffRoles::isStaff((int) $user['authlevel']),
		];
	}

	function show() 
	{
		global $LNG, $USER;
		
		$LNG->includeData(array('FLEET'));		
		$this->setWindow('popup');

		$db = Database::get();

		$RID		= HTTP::_GP('raport', '');

		$sql = "SELECT raport,attacker,defender,time FROM %%RW%% WHERE rid = :reportID;";
		$reportData = $db->selectSingle($sql, array(
			':reportID'	=> $RID
		));

		if(empty($reportData)) {
			$this->printMessage($LNG['sys_raport_not_found']);
		}
		[$isAttacker, $isDefender, $isAdmin] = self::participants($reportData, $USER);

		if(empty($reportData) || (!$isAttacker && !$isDefender && !$isAdmin)) {
			// A fight in the Battle Hall is public: anyone can read it through the Battle Hall view.
			$sql = "SELECT rid FROM %%TOPKB%% WHERE rid = :reportID AND universe = :universe;";
			$hallReport = $db->selectSingle($sql, array(
				':reportID'	=> $RID,
				':universe'	=> Universe::current(),
			), 'rid');

			if(!empty($hallReport)) {
				$this->redirectTo('game.php?page=raport&mode=battlehall&raport='.$hallReport);
			}
			$this->printMessage($LNG['sys_raport_not_found']);
		}

		require_once 'includes/classes/CombatReportCodec.class.php';
		$combatReport			= CombatReportCodec::decode((string) $reportData['raport']);
		if($combatReport === false) {
			$this->printMessage($LNG['sys_raport_not_found']);
		}
		if($isAttacker && !$isDefender && self::attackerLostContact($combatReport)) {
			$this->printMessage($LNG['sys_raport_lost_contact']);
		}
		
		// A fight in the Battle Hall is shared through its public link, which shows only the lost contact
		// of a first-round loss until the fight is listed.
		require_once 'includes/classes/BattleHall.class.php';
		$inHall = $db->selectSingle('SELECT rid FROM %%TOPKB%% WHERE rid = :reportID AND universe = :universe;', array(
			':reportID'	=> $RID,
			':universe'	=> Universe::current(),
		), 'rid');
		$shareLater = $inHall && !BattleHall::isListed((int) $reportData['time'], TIMESTAMP) && self::attackerLostContact($combatReport);

		$combatReport['time']	= _date($LNG['php_tdformat'], $combatReport['time'], $USER['timezone']);
		$combatReport			= $this->decorateCombatReport($this->BCWrapperPreRev2321($combatReport));
		
		$this->assign(array(
			'Raport'	=> $combatReport,
			'shareLink'	=> $inHall ? 'game.php?page=raport&mode=battlehall&raport='.$inHall : '',
			'shareLater'	=> $shareLater,
			'pageTitle'	=> $LNG['sys_mess_attack_report'],
			'barNames'	=> array(self::sideNames($combatReport, 'attacker'), self::sideNames($combatReport, 'defender')),
		));
		
		$this->display($this->getReportTemplate());
	}
}