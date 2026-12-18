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

class ShowOverviewPage extends AbstractGamePage
{
	public static $requireModule = 0;

	function __construct() 
	{
		parent::__construct();
	}
	
	private function GetTeamspeakData()
	{
		global $USER, $LNG;

		$config = Config::get();

		if ($config->ts_modon == 0)
		{
			return false;
		}
		
		Cache::get()->add('teamspeak', 'TeamspeakBuildCache');
		$tsInfo	= Cache::get()->getData('teamspeak', false);
		
		if(empty($tsInfo))
		{
			return array(
				'error'	=> $LNG['ov_teamspeak_not_online']
			);
		}

		$url = '';

		switch($config->ts_version)
		{
			case 2:
				$url = 'teamspeak://%s:%s?nickname=%s';
			break;
			case 3:
				$url = 'ts3server://%s?port=%d&amp;nickname=%s&amp;password=%s';
			break;
		}
		
		return array(
			'url'		=> sprintf($url, $config->ts_server, $config->ts_tcpport, $USER['username'], $tsInfo['password']),
			'current'	=> $tsInfo['current'],
			'max'		=> $tsInfo['maxuser'],
			'error'		=> false,
		);
	}

	private function GetFleets() {
		global $USER, $PLANET;
		require 'includes/classes/class.FlyingFleetsTable.php';
		$fleetTableObj = new FlyingFleetsTable;
		$fleetTableObj->setUser($USER['id']);
		$fleetTableObj->setPlanet($PLANET['id']);
		$fleets = $fleetTableObj->renderTable();
		foreach (CorsairMoons::events($USER) as $moon) {
			$fleets[$moon['moon_arrival'].$moon['id']] = $this->moonEvent($moon);
		}
		ksort($fleets);
		return $fleets;
	}

	// A mobile moon in the event list: the account's own on its way, another's on its way to or over its planet.
	private function moonEvent(array $moon)
	{
		global $LNG, $USER;
		$own = $moon['id_owner'] == $USER['id'];
		$class = $own ? 'owndeploy' : 'hold';
		$coords = GetTargetAddressLink(array('fleet_end_galaxy' => $moon['galaxy'], 'fleet_end_system' => $moon['system'],
			'fleet_end_planet' => $moon['planet']), $class);
		$name = htmlspecialchars($moon['name'], ENT_QUOTES, 'UTF-8');
		$corsair = htmlspecialchars($moon['username'], ENT_QUOTES, 'UTF-8');
		if ($own) {
			$text = sprintf($LNG['cm_event_own'], $name, $coords);
		} elseif (CorsairMoons::away($moon)) {
			$text = sprintf($LNG['cm_event_coming'], $corsair, $name, $coords);
		} else {
			// A moon that never moved since it was placed has no arrival.
			$text = sprintf($LNG['cm_event_over'], $corsair, $name, $coords, empty($moon['moon_arrival']) ? ''
				: sprintf($LNG['cm_event_since'], _date($LNG['php_tdformat'], $moon['moon_arrival'], $USER['timezone'])));
		}
		return array(
			'text'			=> '<span class="flight '.$class.'">'.$text.'</span>',
			'returntime'	=> $moon['moon_arrival'],
			'resttime'		=> max(0, $moon['moon_arrival'] - TIMESTAMP),
		);
	}
	
	function show()
	{
		global $LNG, $PLANET, $USER;
		
		$chatOnline 	= array();
		$AllPlanets		= array();
		$Moon 			= array();
		$RefLinks		= array();

        $db = Database::get();
		
		foreach($USER['PLANETS'] as $ID => $CPLANET)
		{		
			if ($ID == $PLANET['id'] || $CPLANET['planet_type'] == 3)
				continue;

			if (!empty($CPLANET['b_building']) && $CPLANET['b_building'] > TIMESTAMP) {
				$Queue				= unserialize($CPLANET['b_building_id']);
				$queueMode			= isset($Queue[0][4]) ? $Queue[0][4] : 'build';
				$queueLevel			= BuildFunctions::displayedBuildingQueueLevel((int) $Queue[0][1], $queueMode);
				$BuildPlanet		= $LNG['tech'][$Queue[0][0]]." (".$queueLevel.")<br><span style=\"color:#7F7F7F;\">(".pretty_time($Queue[0][3] - TIMESTAMP).")</span>";
			} else {
				$BuildPlanet     = $LNG['ov_free'];
			}
			
			$AllPlanets[] = array(
				'id'	=> $CPLANET['id'],
				'name'	=> $CPLANET['name'],
				'image'	=> $CPLANET['image'],
				'build'	=> $BuildPlanet,
			);
		}
		
		if ($PLANET['id_luna'] != 0) {
			// The mobile moon of a Corsair can stop over a planet of someone else.
			$sql = "SELECT id, name, image FROM %%PLANETS%% WHERE id = :lunaID AND id_owner = :userID;";
            $Moon = $db->selectSingle($sql, array(
                ':lunaID'   => $PLANET['id_luna'],
                ':userID'   => $USER['id']
            ));
        }

		$moonMove = false;
		if ($PLANET['moon_role'] == CorsairMoons::MOBILE && Corsairs::hasClass($USER)) {
			$moonMove = CorsairMoons::away($PLANET)
				? array('arrival' => _date($LNG['php_tdformat'], $PLANET['moon_arrival'], $USER['timezone']))
				// Its owner's planets and the lairs in a list; players' planets, too many for one, by their coordinates.
				: array('arrival' => false, 'typed' => CorsairMoons::playersAllowed($USER['universe']),
					'targets' => array_values(array_filter(CorsairMoons::destinations($USER),
						fn ($stop) => $stop['id_owner'] == $USER['id'] || !empty($stop['lair_tier']))));
		}
			
		if ($PLANET['b_building'] - TIMESTAMP > 0) {
			$Queue			= unserialize($PLANET['b_building_id']);
			$queueMode		= isset($Queue[0][4]) ? $Queue[0][4] : 'build';
			$buildInfo['buildings']	= array(
				'id'		=> $Queue[0][0],
				'level'		=> BuildFunctions::displayedBuildingQueueLevel((int) $Queue[0][1], $queueMode),
				'timeleft'	=> $PLANET['b_building'] - TIMESTAMP,
				'time'		=> $PLANET['b_building'],
				'starttime'	=> pretty_time($PLANET['b_building'] - TIMESTAMP),
			);
		}
		else {
			$buildInfo['buildings']	= false;
		}
		
		if (!empty($PLANET['b_hangar_id'])) {
			$Queue	= unserialize($PLANET['b_hangar_id']);
			$time	= BuildFunctions::getBuildingTime($USER, $PLANET, $Queue[0][0]) * $Queue[0][1];
			$buildInfo['fleet']	= array(
				'id'		=> $Queue[0][0],
				'level'		=> $Queue[0][1],
				'timeleft'	=> $time - $PLANET['b_hangar'],
				'time'		=> $time,
				'starttime'	=> pretty_time($time - $PLANET['b_hangar']),
			);
		}
		else {
			$buildInfo['fleet']	= false;
		}
		
		if ($USER['b_tech'] - TIMESTAMP > 0) {
			$Queue			= unserialize($USER['b_tech_queue']);
			$buildInfo['tech']	= array(
				'id'		=> $Queue[0][0],
				'level'		=> $Queue[0][1],
				'timeleft'	=> $USER['b_tech'] - TIMESTAMP,
				'time'		=> $USER['b_tech'],
				'starttime'	=> pretty_time($USER['b_tech'] - TIMESTAMP),
			);
		}
		else {
			$buildInfo['tech']	= false;
		}
		
		
        $sql = "SELECT userName FROM %%CHAT_ON%% WHERE dateTime > DATE_SUB(NOW(), interval 2 MINUTE) AND channel = 0";
        $chatUsers = $db->select($sql);

        foreach ($chatUsers as $chatRow) {
			$chatOnline[]	= $chatRow['userName'];
		}

		$Messages		= $USER['messages'];
		
		// Fehler: Wenn Spieler gelöscht werden, werden sie nicht mehr in der Tabelle angezeigt.
		$sql = "SELECT u.id, u.username, s.total_points FROM %%USERS%% as u
		LEFT JOIN %%STATPOINTS%% as s ON s.id_owner = u.id AND s.stat_type = '1' WHERE ref_id = :userID;";
        $RefLinksRAW = $db->select($sql, array(
            ':userID'   => $USER['id']
        ));

		$config	= Config::get();

        if($config->ref_active)
		{
			foreach ($RefLinksRAW as $RefRow) {
				$RefLinks[$RefRow['id']]	= array(
					'username'	=> $RefRow['username'],
					'points'	=> min($RefRow['total_points'], $config->ref_minpoints)
				);
			}
		}

		$sql	= 'SELECT total_points, total_rank
		FROM %%STATPOINTS%%
		WHERE id_owner = :userId AND stat_type = :statType';

		$statData	= Database::get()->selectSingle($sql, array(
			':userId'	=> $USER['id'],
			':statType'	=> 1
		));

		require_once 'includes/classes/class.statbuilder.php';
		if(empty($statData) || $statData['total_rank'] == 0) {
			$rankInfo	= "-";
		} elseif (statbuilder::unranked($USER)) {
			// Listed without points, like the ranking: a dash out of the ranked players.
			$rankInfo	= '– ('.$LNG['ov_place'].' – '.$LNG['ov_of'].' '.pretty_number($config->users_amount).')';
		} else {
			$rankInfo	= sprintf($LNG['ov_userrank_info'], pretty_number($statData['total_points']), $LNG['ov_place'],
				$statData['total_rank'], $statData['total_rank'], $LNG['ov_of'], $config->users_amount);
		}
		
		$this->assign(array(
			'rankInfo'					=> $rankInfo,
			'is_news'					=> $config->OverviewNewsFrame,
			'news'						=> makebr($config->OverviewNewsText),
			'planetname'				=> $PLANET['name'],
			'defaultName'				=> PlayerUtil::hasDefaultName($PLANET['name'], $LNG),
			'planetimage'				=> $PLANET['image'],
			'galaxy'					=> $PLANET['galaxy'],
			'system'					=> $PLANET['system'],
			'planet'					=> $PLANET['planet'],
			'planet_type'				=> $PLANET['planet_type'],
			'username'					=> $USER['username'],
			'userid'					=> $USER['id'],
			'buildInfo'					=> $buildInfo,
			'Moon'						=> $Moon,
			'moonMove'					=> $moonMove,
			'fleets'					=> $this->GetFleets(),
			'AllPlanets'				=> $AllPlanets,
			'teamspeakData'				=> $this->GetTeamspeakData(),
			'messages'					=> ($Messages > 0) ? (($Messages == 1) ? $LNG['ov_have_new_message'] : sprintf($LNG['ov_have_new_messages'], pretty_number($Messages))): false,
			'planet_diameter'			=> pretty_number($PLANET['diameter']),
			'planet_field_current' 		=> $PLANET['field_current'],
			'planet_field_max' 			=> CalculateMaxPlanetFields($PLANET),
			'planet_temp_min' 			=> $PLANET['temp_min'],
			'planet_temp_max' 			=> $PLANET['temp_max'],
			'ref_active'				=> $config->ref_active,
			'ref_minpoints'				=> $config->ref_minpoints,
			'RefLinks'					=> $RefLinks,
			'chatOnline'				=> $chatOnline,
			'servertime'				=> _date("M D d H:i:s", TIMESTAMP, $USER['timezone']),
			'path'						=> HTTP_PATH,
		));
		
		$this->display('page.overview.default.tpl');
	}
	
	function actions() 
	{
		global $LNG, $PLANET;

		$this->initTemplate();
		$this->setWindow('popup');

		$this->assign(array(
			'ov_security_confirm'		=> sprintf($LNG['ov_security_confirm'], $PLANET['name'].' ['.$PLANET['galaxy'].':'.$PLANET['system'].':'.$PLANET['planet'].']'),
		));
		$this->display('page.overview.actions.tpl');
	}
	
	function rename() 
	{
		global $LNG, $PLANET;

		$newname        = HTTP::_GP('name', '', UTF8_SUPPORT);
		if (!empty($newname))
		{
			if (!PlayerUtil::isNameValid($newname)) {
				$this->sendJSON(array('message' => $LNG['ov_newname_specialchar'], 'error' => true));
			} else {
				$db = Database::get();
                $sql = "UPDATE %%PLANETS%% SET name = :newName WHERE id = :planetID;";
                $db->update($sql, array(
                    ':newName'  => $newname,
                    ':planetID' => $PLANET['id']
                ));
				if ($db->rowCount()) {
					PlayerTelemetry::action('planet.rename', $PLANET['id']);
				}

                $this->sendJSON(array('message' => $LNG['ov_newname_done'], 'error' => false));
			}
		}
	}
	
	function randomName()
	{
		require_once 'includes/classes/PlanetNames.class.php';
		$this->sendJSON(array('name' => PlanetNames::random()));
	}

	function moveMoon()
	{
		global $LNG, $PLANET, $USER;

		try {
			$target = HTTP::_GP('galaxy', 0) > 0
				? CorsairMoons::planetAt($USER, HTTP::_GP('galaxy', 0), HTTP::_GP('system', 0), HTTP::_GP('planet', 0))
				: HTTP::_GP('target', 0);
			CorsairMoons::move($USER, (int) $PLANET['id'], $target);
			PlayerTelemetry::action('fleet.moon', $PLANET['id'], ref: $target);
		} catch (DomainException $e) {
			$this->sendJSON(array('ok' => false, 'message' => $LNG[$e->getMessage()]));
		}
		$this->sendJSON(array('ok' => true, 'message' => $LNG['cm_moved']));
	}

	function delete() 
	{
		global $LNG, $PLANET, $USER;
		$password	= HTTP::_GP('password', '', true);
		
		if (!empty($password))
		{
            $db = Database::get();
            $sql = "SELECT COUNT(*) as state FROM %%FLEETS%% WHERE
                      (fleet_owner = :userID AND (fleet_start_id = :planetID OR fleet_start_id = :lunaID)) OR
                      (fleet_target_owner = :userID AND (fleet_end_id = :planetID OR fleet_end_id = :lunaID));";
            $IfFleets = $db->selectSingle($sql, array(
                ':userID'   => $USER['id'],
                ':planetID' => $PLANET['id'],
                ':lunaID'   => $PLANET['id_luna']
            ), 'state');

			if ($IfFleets > 0) {
				$this->sendJSON(array('message' => $LNG['ov_abandon_planet_not_possible']));
			} elseif ($USER['id_planet'] == $PLANET['id']) {
				$this->sendJSON(array('message' => $LNG['ov_principal_planet_cant_abanone']));
			} elseif (PlayerUtil::cryptPassword($password) != $USER['password']) {
				$this->sendJSON(array('message' => $LNG['ov_wrong_pass']));
			} else {
                // Flush the economy while the current planet row still exists.
                // SavePlanetToDB() locks the planet row and writes it before the user
                // row (darkmatter, b_tech*), in one transaction. Once the row is gone the
                // planet UPDATE matches nothing, so a later save would lose this
                // request's planet changes. Only the else branch below deletes the
                // current row (abandoning a moon); the planet branch flags it destruyed
                // for the cleaner cronjob and deletes the moon instead. sendJSON() saves
                // again below, but save() is guarded by $saved and no-ops there.
                $this->save();

                if($PLANET['planet_type'] == 1) {
                    $sql = "UPDATE %%PLANETS%% SET destruyed = :time WHERE id = :planetID;";
                    $db->update($sql, array(
                        ':time'   => TIMESTAMP+ 86400,
                        ':planetID' => $PLANET['id'],
                    ));
                    // A mobile moon over it leaves for another stop; only a moon of the player goes with the planet.
                    CorsairMoons::release(array($PLANET['id']));
                    $sql = "DELETE FROM %%PLANETS%% WHERE id = :lunaID AND id_owner = :userID AND moon_role != :mobile;";
                    $db->delete($sql, array(
                        ':lunaID' => $PLANET['id_luna'],
                        ':userID' => $USER['id'],
                        ':mobile' => CorsairMoons::MOBILE,
                    ));
                } else {
                    $sql = "UPDATE %%PLANETS%% SET id_luna = 0 WHERE id_luna = :planetID;";
                    $db->update($sql, array(
                        ':planetID' => $PLANET['id'],
                    ));
                    $sql = "DELETE FROM %%PLANETS%% WHERE id = :planetID;";
                    $db->delete($sql, array(
                        ':planetID' => $PLANET['id'],
                    ));
                }

				PlayerTelemetry::action('planet.abandon', $PLANET['id']);
                Session::load()->planetId     = $USER['id_planet'];
				$this->sendJSON(array('ok' => true, 'message' => $LNG['ov_planet_abandoned']));
			}
		}
	}
}
