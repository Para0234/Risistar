<?php
require_once __DIR__ . '/../../classes/AssetRevision.class.php';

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

abstract class AbstractGamePage
{
	/**
	 * reference of the template object
	 * @var template
	 */
	protected $tplObj;

	/**
	 * reference of the template object
	 * @var ResourceUpdate
	 */
	protected $ecoObj;
	protected $window;
	protected $disableEcoSystem = false;
	private $saved = false;

	protected function __construct() {

		// Security: economy calculation and persistence must NOT depend on the
		// client-controlled AJAX_REQUEST flag. Previously, sending ajax=1 skipped
		// ecoObj construction entirely, so save()/SavePlanetToDB() became a no-op
		// while direct DB writes (fleet dispatch, officer purchase, research
		// refund) still committed - allowing resource duplication. The economy
		// layer is now built for every request (except pages that explicitly opt
		// out via $disableEcoSystem), and its persistence is guaranteed by a
		// shutdown handler so it runs even if the request ends early or fatals.
		if(!$this->disableEcoSystem)
		{
			$this->ecoObj	= new ResourceUpdate();
			$this->ecoObj->CalcResource();
			// Closure, not array($this, ...), so saveOnShutdown() can stay non-public:
			// game.php dispatches any public method named by the client's `mode` param.
			GameRequest::economy(function() { $this->saveOnShutdown(); });
		}

		// tplObj is always built: ajax pages still call assign()/gotoside() and would fatal on NULL.
		$this->initTemplate();

		if(!AJAX_REQUEST)
		{
			$this->setWindow('full');
		} else {
			$this->setWindow('ajax');
		}
	}

	protected function initTemplate() {
		if(isset($this->tplObj))
			return true;

		$this->tplObj	= new template;
		list($tplDir)	= $this->tplObj->getTemplateDir();
		$this->tplObj->setTemplateDir($tplDir.'game/');
		return true;
	}

	protected function setWindow($window) {
		$this->window	= $window;
	}

	protected function getWindow() {
		return $this->window;
	}

	protected function getQueryString() {
		$queryString	= array();
		$page			= HTTP::_GP('page', '');

		if(!empty($page)) {
			$queryString['page']	= $page;
		}

		$mode			= HTTP::_GP('mode', '');
		if(!empty($mode)) {
			$queryString['mode']	= $mode;
		}

		return http_build_query($queryString);
	}

	protected function getCronjobsTodo()
	{
		require_once 'includes/classes/Cronjob.class.php';

		$this->assign(array(
			'cronjobs'		=> Cronjob::getDueJobs()
		));
	}

	protected static function officerPages(): array
	{
		global $reslist, $requeriments;
		require_once __DIR__.'/../../classes/ElementActivation.class.php';
		$pages = ['officers' => [], 'classes' => [], 'extras' => isModuleOn(MODULE_DMEXTRAS) && !empty($reslist['dmfunc'])];
		if (isModuleAvailable(MODULE_OFFICIER)) {
			foreach ($reslist['officier'] ?? [] as $id) {
				$id = (int) $id;
				if ($id === ElementActivation::ADMIN_OFFICER_ID || in_array($id, ElementActivation::NPC_CLASSES, true)
					|| ElementActivation::isDisabled($requeriments ?? [], $id)) {
					continue;
				}
				$pages[ClassAbilities::isAbility($id) ? 'classes' : 'officers'][] = $id;
			}
		}
		return $pages;
	}

	protected function getNavigationData()
	{
		global $PLANET, $LNG, $USER, $THEME, $resource, $reslist;

		$config			= Config::get();

		$this->assign(['officerPages' => self::officerPages()]);
		if (empty($PLANET) || !is_array($PLANET)) {
			$this->assign(array(
				'PlanetSelect'		=> array(),
				'new_message' 		=> isset($USER['messages']) ? $USER['messages'] : 0,
				'vacation'			=> false,
				'delete'			=> false,
				'darkmatter'		=> isset($USER['darkmatter']) ? $USER['darkmatter'] : 0,
				'current_pid'		=> 0,
				'image'				=> '',
				'resourceTable'		=> array(),
				'shortlyNumber'		=> 0,
				'closed'			=> !$config->game_disable,
				'hasBoard'			=> filter_var($config->forum_url, FILTER_VALIDATE_URL),
				'hasAdminAccess'	=> !empty(Session::load()->adminAccess),
				'hasGate'			=> false,
				'expedition_unseen' => 0,
				'spy_unseen'		=> 0,
				'achievements_claimable' => 0,
			));
			return;
		}

		$PlanetSelect	= array();

		if(!isset($USER['PLANETS'])) {
			$USER['PLANETS']	= getPlanets($USER);
		}

		foreach($USER['PLANETS'] as $PlanetQuery)
		{
			$PlanetSelect[$PlanetQuery['id']]	= $PlanetQuery['name'].(($PlanetQuery['planet_type'] == 3) ? " (" . $LNG['fcm_moon'] . ")":"")." [".$PlanetQuery['galaxy'].":".$PlanetQuery['system'].":".$PlanetQuery['planet']."]";
		}

		// Options > planet list: 1 = new list (default), 0 = original native list.
		$planetListStyle	= isset($USER['planet_list_style']) ? (int) $USER['planet_list_style'] : 1;
		$PlanetList			= array();
		if ($planetListStyle === 1) {
			require_once 'includes/classes/PlanetSelectList.class.php';
			$PlanetList		= PlanetSelectList::build($USER['PLANETS'], $LNG['fcm_moon']);
		}

		$resourceTable	= array();
		$resourceSpeed	= $config->resource_multiplier;
		foreach($reslist['resstype'][1] as $resourceID)
		{
			$resourceTable[$resourceID]['name']			= $resource[$resourceID];
			$resourceTable[$resourceID]['current']		= $PLANET[$resource[$resourceID]];
			$resourceTable[$resourceID]['max']			= $PLANET[$resource[$resourceID].'_max'];
			if($USER['urlaubs_modus'] == 1 || $PLANET['planet_type'] != 1)
			{
				$resourceTable[$resourceID]['production']	= $PLANET[$resource[$resourceID].'_perhour'];
			}
			else
			{
				$resourceTable[$resourceID]['production']	= $PLANET[$resource[$resourceID].'_perhour'] + $config->{$resource[$resourceID].'_basic_income'} * $resourceSpeed;
			}
		}

		foreach($reslist['resstype'][2] as $resourceID)
		{
			$resourceTable[$resourceID]['name']			= $resource[$resourceID];
			$resourceTable[$resourceID]['used']			= $PLANET[$resource[$resourceID].'_used'];
			$resourceTable[$resourceID]['max']			= $PLANET[$resource[$resourceID]];
		}

		foreach($reslist['resstype'][3] as $resourceID)
		{
			$resourceTable[$resourceID]['name']			= $resource[$resourceID];
			$resourceTable[$resourceID]['current']		= $USER[$resource[$resourceID]];
		}

		$themeSettings	= $THEME->getStyleSettings();

		$this->assign(array(
			'PlanetSelect'		=> $PlanetSelect,
			'planetListStyle'	=> $planetListStyle,
			'PlanetList'		=> $PlanetList,
			'new_message' 		=> isset($USER['messages']) ? $USER['messages'] : 0,
			'vacation'			=> $USER['urlaubs_modus'] ? _date($LNG['php_tdformat'], $USER['urlaubs_until'], $USER['timezone']) : false,
			'delete'			=> $USER['db_deaktjava'] ? sprintf($LNG['tn_delete_mode'], _date($LNG['php_tdformat'], $USER['db_deaktjava'] + ($config->del_user_manually * 86400)), $USER['timezone']) : false,
			'darkmatter'		=> $USER['darkmatter'],
			'current_pid'		=> $PLANET['id'],
			'image'				=> $USER['PLANETS'][$PLANET['id']]['image'] ?? $PLANET['image'],
			'resourceTable'		=> $resourceTable,
			'shortlyNumber'		=> $themeSettings['TOPNAV_SHORTLY_NUMBER'],
			'closed'			=> !$config->game_disable,
			'hasBoard'			=> filter_var($config->forum_url, FILTER_VALIDATE_URL),
			'hasAdminAccess'	=> !empty(Session::load()->adminAccess),
			'hasGate'			=> $PLANET[$resource[43]] > 0,
			'expedition_unseen' => $USER['expedition_unseen'] ?? 0,
			'spy_unseen'		=> SpyReportStore::countUnviewed((int) $USER['id']),
			'achievements_claimable' => self::claimableAchievements($USER),
		));
	}

	/** Achievements ready to claim, for the menu badge (cached 60s in session). */
	protected static function claimableAchievements($USER): int
	{
		if (!is_array($USER) || empty($USER['id'])) {
			return 0;
		}
		$uid = (int) $USER['id'];
		$doneCount = (int) ($USER['achievements'] ?? -1);
		$useSession = session_status() === PHP_SESSION_ACTIVE;
		if ($useSession && isset($_SESSION['ach_badge_cache']) && is_array($_SESSION['ach_badge_cache'])) {
			$c = $_SESSION['ach_badge_cache'];
			if (($c['uid'] ?? 0) === $uid && ($c['done'] ?? -2) === $doneCount && (time() - (int) ($c['at'] ?? 0)) < 60) {
				return (int) ($c['count'] ?? 0);
			}
		}
		try {
			require_once __DIR__ . '/../../classes/AchievementService.class.php';
			$count = AchievementService::countClaimable($USER);
			if ($useSession) {
				$_SESSION['ach_badge_cache'] = ['uid' => $uid, 'done' => $doneCount, 'count' => $count, 'at' => time()];
			}
			return $count;
		} catch (Throwable $error) {
			error_log('Achievements menu badge: ' . $error->getMessage());
			return 0;
		}
	}

	public static function setAchievementsBadgeCache(int $uid, int $doneCount, int $claimable): void
	{
		if (session_status() === PHP_SESSION_ACTIVE) {
			$_SESSION['ach_badge_cache'] = ['uid' => $uid, 'done' => $doneCount, 'count' => $claimable, 'at' => time()];
		}
	}

	public static function clearAchievementsBadgeCache(): void
	{
		if (session_status() === PHP_SESSION_ACTIVE) {
			unset($_SESSION['ach_badge_cache']);
		}
	}

	protected function getPageData()
	{
		global $USER, $THEME;

		if($this->getWindow() === 'full') {
			$this->getNavigationData();
			$this->getCronjobsTodo();
		}

		$dateTimeServer		= new DateTime("now");
		if(isset($USER['timezone'])) {
			try {
				$dateTimeUser	= new DateTime("now", new DateTimeZone($USER['timezone']));
			} catch (Exception $e) {
				$dateTimeUser	= $dateTimeServer;
			}
		} else {
			$dateTimeUser	= $dateTimeServer;
		}

		$config	= Config::get();

		$this->assign(array(
			'vmode'				=> $USER['urlaubs_modus'],
			'authlevel'			=> $USER['authlevel'],
			'userID'			=> $USER['id'],
			'fleetPresetKey' => 'u' . Universe::current() . '_p' . (int) $USER['id'],
			'bodyclass'			=> $this->getWindow(),
			'game_name'			=> $config->game_name,
			'uni_name'			=> $config->uni_name,
			'ga_active'			=> $config->ga_active,
			'ga_key'			=> $config->ga_key,
			'debug'				=> $config->debug,
			'VERSION'			=> $config->VERSION,
			'date'				=> explode("|", date('Y\|n\|j\|G\|i\|s\|Z', TIMESTAMP)),
			'isPlayerCardActive' => isModuleAvailable(MODULE_PLAYERCARD),
			'combatReportInTab'	=> !empty($USER['combatReportTab']),
			'buildSub'			=> (int) ($USER['build_sub_style'] ?? 0),
			// Staff only: players cannot open this page (its module is off).
			'staffPageModuleOff' => $USER['authlevel'] > AUTH_USR && property_exists(static::class, 'requireModule')
				&& static::$requireModule !== 0 && !isModuleOn(static::$requireModule),
			'REV'				=> AssetRevision::current($config->VERSION),
			'Offset'			=> $dateTimeUser->getOffset() - $dateTimeServer->getOffset(),
			'queryString'		=> $this->getQueryString(),
			'themeSettings'		=> $THEME->getStyleSettings(),
		));
	}
	protected function printMessage($message, $redirectButtons = NULL, $redirect = NULL, $fullSide = true)
	{
		$this->assign(array(
			'message'			=> $message,
			'redirectButtons'	=> $redirectButtons,
		));

		if(isset($redirect)) {
			$this->tplObj->gotoside($redirect[0], $redirect[1]);
		}

		if(!$fullSide) {
			$this->setWindow('popup');
		}

		$this->display('error.default.tpl');
	}

	// Outer request TX opened in common.php. Nested beginTransaction()
	// (fleet/research/officer) uses savepoints. If shutdown still sees
	// depth > 1, the nested section never closed — roll back the whole
	// request and skip SavePlanetToDB (memory would not match DB).
	protected function saveOnShutdown() {
		$db = Database::get();
		if ($db->getTransactionDepth() > 1 || $db->wasRequestRolledBack()) {
			$db->rollBackAll();
			return;
		}
		$this->save(true);
	}

	// Guarded by $saved so SavePlanetToDB runs once per request: Builded
	// increments are relative (col = col + N) and would double-apply; resources
	// are absolute SETs from memory.
	// When already saved (e.g. mid-request flush inside a nested transaction), still
	// commit the outer request transaction once we are back at depth 1.
	protected function save($atShutdown = false) {
		if(!$this->saved) {
			$this->saved	= true;
			if(isset($this->ecoObj)) {
				try {
					$this->ecoObj->SavePlanetToDB();
				} catch (DarkMatterShortfallException $error) {
					// Another session of the same account spent this dark matter first:
					// the purchase fails and nothing of this request is kept.
					Database::get()->rollBackAll();
					if ($atShutdown) {
						error_log($error->getMessage());
						return;
					}
					global $LNG;
					ShowErrorPage::printError($LNG['sys_darkmatter_changed'] ?? $error->getMessage());
					exit;
				}
			}
		}

		$db = Database::get();
		if ($db->getTransactionDepth() === 1) {
			$db->commit();
		}
	}

	// Call after a rollBack(): the in-memory $USER/$PLANET still hold the reverted
	// mutations, so suppress the pending economy save instead of committing them.
	protected function discardEconomy() {
		$this->saved	= true;
	}

	protected function assign($array, $nocache = true) {
		$this->tplObj->assign_vars($array, $nocache);
	}

	protected function display($file) {
		global $THEME, $LNG;

		$this->save();

		if($this->getWindow() !== 'ajax') {
			$this->getPageData();
		}

		$this->assign(array(
			'lang'    		=> $LNG->getLanguage(),
			'dpath'			=> $THEME->getTheme(),
			'scripts'		=> $this->tplObj->jsscript,
			'execscript'	=> implode("\n", $this->tplObj->script),
			'basepath'		=> PROTOCOL.HTTP_HOST.HTTP_BASE,
		));

		$this->assign(array(
			'LNG'			=> $LNG,
		), false);

		$this->tplObj->display('extends:layout.'.$this->getWindow().'.tpl|'.$file);
		exit;
	}

	protected function sendJSON($data) {
		$this->save();
		echo json_encode($data);
		exit;
	}

	/** An action must come from a form: a link sent to a player (GET) goes to $url and changes nothing. */
	protected function requirePost($url) {
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
			$this->redirectTo($url);
		}
	}

	protected function redirectTo($url) {
		$this->save();
		HTTP::redirectTo($url);
		exit;
	}
}