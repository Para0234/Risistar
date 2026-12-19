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

require_once 'includes/pages/game/ShowPhalanxPage.class.php';

class GalaxyRows
{
	/** Galaxy spheres: full size from the first diameter, one step smaller under each of the next ones. */
	const SPHERE_SIZE_STEPS = array('moon' => array(8000, 6900, 5800, 4700), 'planet' => array(18000, 16000, 14000, 12000));

	/** 0 (full size) to 4, from SPHERE_SIZE_STEPS. */
	private static function sphereSize(string $kind, $diameter): int
	{
		return count(array_filter(self::SPHERE_SIZE_STEPS[$kind], fn ($km) => $diameter < $km));
	}

	private $Galaxy;
	private $System;
	private $galaxyData;
	private $galaxyRow;
	
	const PLANET_DESTROYED = false;
	
	function __construct() {
		
	}
	
	public function setGalaxy($Galaxy) {
		$this->Galaxy	= $Galaxy;
		return $this;
	}
	
	public function setSystem($System) {
		$this->System	= $System;
		return $this;
	}
	
	public function getGalaxyData()
	{
		global $USER;

        $sql	= 'SELECT SQL_BIG_RESULT DISTINCT
		p.galaxy, p.system, p.planet, p.id, p.id_owner, p.name, p.image, p.last_update, p.diameter, p.temp_min, p.destruyed, p.der_metal, p.der_crystal, p.id_luna, p.lair_tier, p.abandoned_until, 
		u.id as userid, u.ally_id, u.username, u.onlinetime, u.urlaubs_modus, u.banaday, u.is_corsair, u.class_corsair, u.id_planet, u.authlevel,
		m.id as m_id, m.id_owner as m_owner, mu.username as m_owner_name, m.moon_role as m_role, m.moon_arrival as m_arrival, m.image as m_image, m.diameter as m_diameter, m.name as m_name, m.temp_min as m_temp_min, m.last_update as m_last_update,
		s.total_points, s.total_rank, 
		a.id as allyid, a.ally_tag, a.ally_members, a.ally_name, 
		allys.total_rank as ally_rank,
		COUNT(buddy.id) as buddy,
		COUNT(DISTINCT CASE WHEN buddyRequest.id IS NULL THEN buddy.id END) as buddyAccepted,
		d.level as diploLevel
		FROM %%PLANETS%% p
		LEFT JOIN %%USERS%% u ON p.id_owner = u.id
		LEFT JOIN %%PLANETS%% m ON m.id = p.id_luna
		LEFT JOIN %%USERS%% mu ON mu.id = m.id_owner AND m.id_owner != p.id_owner
		LEFT JOIN %%STATPOINTS%% s ON s.id_owner = u.id AND s.stat_type = :statTypeUser
		LEFT JOIN %%ALLIANCE%% a ON a.id = u.ally_id
		LEFT JOIN %%DIPLO%% as d ON (d.owner_1 = :allianceId AND d.owner_2 = a.id) OR (d.owner_1 = a.id AND d.owner_2 = :allianceId) AND d.accept = :accept
		LEFT JOIN %%STATPOINTS%% allys ON allys.stat_type = :statTypeAlliance AND allys.id_owner = a.id
		LEFT JOIN %%BUDDY%% buddy ON (buddy.sender = :userId AND buddy.owner = u.id) OR (buddy.sender = u.id AND buddy.owner = :userId)
		LEFT JOIN %%BUDDY_REQUEST%% buddyRequest ON buddyRequest.id = buddy.id
		WHERE p.universe = :universe AND p.galaxy = :galaxy AND p.system = :system AND p.planet_type = :planetTypePlanet
		GROUP BY p.id;';

		$galaxyResult	= Database::get()->select($sql, array(
			':statTypeUser' 	=> 1,
			':statTypeAlliance' => 2,
			':allianceId'		=> $USER['ally_id'],
			':userId'			=> $USER['id'],
			':universe'			=> Universe::current(),
			':galaxy'			=> $this->Galaxy,
			':system'			=> $this->System,
			':planetTypePlanet'	=> 1,
			':accept'			=> 1,
	  	));

		$session = Session::load();
		$session->telemetryGalaxy = PlayerTelemetry::galaxyView($this->Galaxy, $this->System, $session->telemetryGalaxy);
		foreach ($galaxyResult as $galaxyRow)
		{
        	$this->galaxyRow = $galaxyRow;

			if ($this->galaxyRow['destruyed'] != 0)
			{
                $this->galaxyData[$this->galaxyRow['planet']]	= self::PLANET_DESTROYED;
				continue;
			}
			
			$this->galaxyData[$this->galaxyRow['planet']]	= array();
			
			$this->isOwnPlanet();
			$this->setLastActivity();
			
			$this->getAllowedMissions();
			
			$this->getPlayerData();
			$this->getPlanetData();
			$this->getAllianceData();
			// An abandoned planet only shows its debris: no player, alliance or activity.
			if (!empty($this->galaxyRow['abandoned_until'])) {
				$this->galaxyData[$this->galaxyRow['planet']]['user']			= false;
				$this->galaxyData[$this->galaxyRow['planet']]['alliance']		= false;
				$this->galaxyData[$this->galaxyRow['planet']]['lastActivity']	= '';
				$this->galaxyData[$this->galaxyRow['planet']]['planet']['phalanx']	= false;
			}
			$this->getDebrisData();
			$this->getMoonData();
			$this->getActionButtons();
		}
		
		return $this->galaxyData;
	}
	
	protected function setLastActivity()
	{
		global $LNG;

		if (PlanetActivity::inReports()) {
			$this->galaxyData[$this->galaxyRow['planet']]['lastActivity']	= '';
			return;
		}
		// A visiting moon must not signal activity for the planet's owner.
		$last = $this->galaxyRow['last_update'];
		if ($this->galaxyRow['m_owner'] == $this->galaxyRow['id_owner']) {
			$last = max($last, $this->galaxyRow['m_last_update']);
		}
		$lastActivity = floor((TIMESTAMP - $last) / 60);
		
		if ($lastActivity < 15) {
			$this->galaxyData[$this->galaxyRow['planet']]['lastActivity']	= $LNG['gl_activity'];
		} elseif($lastActivity < 60) {
			$this->galaxyData[$this->galaxyRow['planet']]['lastActivity']	= sprintf($LNG['gl_activity_inactive'], $lastActivity);
		} else {
			$this->galaxyData[$this->galaxyRow['planet']]['lastActivity']	= '';
		}
	}
	
	protected function isOwnPlanet()
	{
		global $USER;
		
		$this->galaxyData[$this->galaxyRow['planet']]['ownPlanet']	= $this->galaxyRow['id_owner'] == $USER['id'];
	}
	
	protected function getAllowedMissions()
	{
		$this->galaxyData[$this->galaxyRow['planet']]['missions']	= $this->missions($this->galaxyData[$this->galaxyRow['planet']]['ownPlanet'],
			$this->mayHold());

		// Debris (8) stays open on lairs and abandoned planets.
		$only = Lairs::targetMissions($this->galaxyRow);
		if ($only !== null) {
			$kept = array_merge($only, array(8));
			foreach ($this->galaxyData[$this->galaxyRow['planet']]['missions'] as $mission => $allowed) {
				$this->galaxyData[$this->galaxyRow['planet']]['missions'][$mission] = $allowed && in_array($mission, $kept);
			}
		}
	}

	// Missions towards a planet or a moon, owned by the player or not, whose owner is a hold partner or not.
	protected function missions($own, $holdPartner)
	{
		global $PLANET, $resource;

		return array(
			1	=> !$own && isModuleAvailable(MODULE_MISSION_ATTACK),
			3	=> isModuleAvailable(MODULE_MISSION_TRANSPORT),
			4	=> $own && isModuleAvailable(MODULE_MISSION_STATION),
			// Hold only makes sense where the player may use it (the fleet page refuses the others).
			5	=> !$own && isModuleAvailable(MODULE_MISSION_HOLD) && $holdPartner,
			6	=> !$own && isModuleAvailable(MODULE_MISSION_SPY),
			8	=> isModuleAvailable(MODULE_MISSION_RECYCLE),
			9	=> !$own && FleetFunctions::canDestroyMoon(array(214 => $PLANET[$resource[214]], 233 => $PLANET[$resource[233]])),
			12	=> !$own && $PLANET[$resource[233]] > 0 && isModuleAvailable(MODULE_MISSION_DESTROY),
			10	=> !$own && $PLANET[$resource[503]] > 0 && isModuleAvailable(MODULE_MISSION_ATTACK) && isModuleAvailable(MODULE_MISSILEATTACK) && $this->inMissileRange(),
		);
	}

	/**
	 * True when the player is a Corsair, or the planet's owner is an accepted friend or a member of the player's alliance.
	 */
	protected function mayHold()
	{
		global $USER;

		return !empty($this->galaxyRow['userid'])
			&& FleetFunctions::mayHoldAt($USER, $this->galaxyRow['ally_id'], (int) $this->galaxyRow['buddyAccepted'] > 0);
	}

	protected function inMissileRange()
	{
		global $USER, $PLANET, $resource;
		
		return FleetFunctions::inMissileRange($PLANET, $this->galaxyRow, $USER[$resource[117]]);
}
	
	protected function getActionButtons()
	{
		global $USER;
        if($this->galaxyData[$this->galaxyRow['planet']]['ownPlanet'] || !empty($this->galaxyRow['abandoned_until'])) {
            $this->galaxyData[$this->galaxyRow['planet']]['action'] = false;
        } else {
            $canContact = empty($this->galaxyRow['lair_tier']);
            $this->galaxyData[$this->galaxyRow['planet']]['action'] = array(
                'esp'		=> $USER['settings_esp'] == 1 && $this->galaxyData[$this->galaxyRow['planet']]['missions'][6],
                'message'	=> $canContact && $USER['settings_wri'] == 1 && isModuleAvailable(MODULE_MESSAGES),
                'buddy'		=> $canContact && $USER['settings_bud'] == 1 && isModuleAvailable(MODULE_BUDDYLIST) && $this->galaxyRow['buddy'] == 0,
                'missle'	=> $USER['settings_mis'] == 1 && $this->galaxyData[$this->galaxyRow['planet']]['missions'][10],
            );
        }
	}

	protected function getPlayerData()
	{
		global $USER, $LNG;
		
		$IsNoobProtec		= CheckNoobProtec($USER, $this->galaxyRow, $this->galaxyRow);
		$Class		 		= array();

		if ($this->galaxyRow['banaday'] > TIMESTAMP && $this->galaxyRow['urlaubs_modus'] == 1)
		{
			$Class		 	= array('vacation', 'banned');
		}
		elseif ($this->galaxyRow['banaday'] > TIMESTAMP)
		{
			$Class		 	= array('banned');
		}
		elseif ($this->galaxyRow['urlaubs_modus'] == 1)
		{
			$Class		 	= array('vacation');
		}
		elseif ($this->galaxyRow['onlinetime'] < TIMESTAMP - INACTIVE_LONG)
		{
			$Class		 	= array('inactive', 'longinactive');
		}
		elseif ($this->galaxyRow['onlinetime'] < TIMESTAMP - INACTIVE)
		{
			$Class		 	= array('inactive');
		}
		elseif ($IsNoobProtec['NoobPlayer'])
		{
			$Class		 	= array('noob');
		}
		elseif ($IsNoobProtec['StrongPlayer'])
		{
			$Class		 	= array('strong');
		}
		
        $this->galaxyData[$this->galaxyRow['planet']]['user']	= array(
			'id'			=> $this->galaxyRow['userid'],
			'username'		=> htmlspecialchars($this->galaxyRow['username'], ENT_QUOTES, "UTF-8"),
			'rank'			=> $this->galaxyRow['total_rank'],
			'points'		=> pretty_number($this->galaxyRow['total_points']),
			'playerrank'	=> isModuleAvailable(25)?sprintf($LNG['gl_in_the_rank'], htmlspecialchars($this->galaxyRow['username'],ENT_QUOTES,"UTF-8"), $this->galaxyRow['total_rank']):htmlspecialchars($this->galaxyRow['username'],ENT_QUOTES,"UTF-8"),
			'class'			=> $Class,
			'isBuddy'		=> $this->galaxyRow['buddy'] == 0,
		);
	}
	
	protected function getAllianceData()
	{
		global $USER, $LNG;
		if(empty($this->galaxyRow['allyid'])) {
			$this->galaxyData[$this->galaxyRow['planet']]['alliance']	= false;
		} else {
			$Class	= array();
			switch($this->galaxyRow['diploLevel'])
			{
				case 1:
				case 2:
					$Class	= array('member');
				break;
				case 4:
					$Class	= array('friend');
				break;
				case 5:
					$Class	= array('enemy');
				break;
			}
			
			if($USER['ally_id'] == $this->galaxyRow['ally_id'])
			{
				$Class	= array('member');
			}
			
			$this->galaxyData[$this->galaxyRow['planet']]['alliance']	= array(
				'id'		=> $this->galaxyRow['allyid'],
				'name'		=> htmlspecialchars($this->galaxyRow['ally_name'], ENT_QUOTES, "UTF-8"),
				'member'	=> sprintf(($this->galaxyRow['ally_members'] == 1) ? $LNG['gl_member_add'] : $LNG['gl_member'], $this->galaxyRow['ally_members']),
				'tag'		=> $this->galaxyRow['ally_tag'],
				'rank'		=> $this->galaxyRow['ally_rank'],
				'class'		=> $Class,
			);
		}
	}

	protected function getDebrisData()
	{
		$total		= $this->galaxyRow['der_metal'] + $this->galaxyRow['der_crystal'];
		if($total == 0) {
			$this->galaxyData[$this->galaxyRow['planet']]['debris']	= false;
		} else {
			$this->galaxyData[$this->galaxyRow['planet']]['debris']	= array(
				'metal'			=> $this->galaxyRow['der_metal'],
				'crystal'		=> $this->galaxyRow['der_crystal'],
			);
		}
	}

	// Hours and minutes left, rounded up to the minute: 11h 42m.
	private static function timeLeft(int $seconds): string
	{
		global $LNG;
		$minutes = (int) ceil($seconds / 60);
		return sprintf('%d%s %02d%s', intdiv($minutes, 60), $LNG['short_hour'], $minutes % 60, $LNG['short_minute']);
	}

	protected function getMoonData()
	{		
		global $USER, $LNG;

		if(!isset($this->galaxyRow['m_id'])) {
			$this->galaxyData[$this->galaxyRow['planet']]['moon']	= false;
		} else {
			$away	= CorsairMoons::away(array('moon_arrival' => $this->galaxyRow['m_arrival']));
			$image	= $this->galaxyRow['m_image'];
			if ($away) {
				$image	= CorsairMoons::SPHERE_AWAY;
			} elseif ($this->galaxyRow['m_role'] == CorsairMoons::MOBILE) {
				$image	= CorsairMoons::SPHERE;
			} elseif ($this->galaxyRow['m_role'] == CorsairMoons::BASTION) {
				$image	= CorsairMoons::SPHERE_BASTION;
			}
			// A moon over a planet of someone else (the mobile moon at a lair) takes the missions of its own owner.
			$missions	= $this->galaxyData[$this->galaxyRow['planet']]['missions'];
			if ($this->galaxyRow['m_owner'] != $this->galaxyRow['id_owner']) {
				$missions	= $this->missions($this->galaxyRow['m_owner'] == $USER['id'], false);
			}
			$this->galaxyData[$this->galaxyRow['planet']]['moon']	= array(
				'id'		=> $this->galaxyRow['m_id'],
				'name'		=> htmlspecialchars($this->galaxyRow['m_name'], ENT_QUOTES, "UTF-8"),
				'owner'		=> isset($this->galaxyRow['m_owner_name']) ? htmlspecialchars($this->galaxyRow['m_owner_name'], ENT_QUOTES, "UTF-8") : false,
				'image'		=> $image,
				// The Corsair spheres keep their look: no random turn
				'turned'	=> $image === $this->galaxyRow['m_image'],
				'arrival'	=> $away ? self::timeLeft($this->galaxyRow['m_arrival'] - TIMESTAMP) : false,
				'missions'	=> $away ? array() : $missions,
				'temp_min'	=> $this->galaxyRow['m_temp_min'], 
				'diameter'	=> $this->galaxyRow['m_diameter'],
				'size'		=> self::sphereSize('moon', $this->galaxyRow['m_diameter']),
			);
		}
	}

	protected function getPlanetData()
	{
		$image	= empty($this->galaxyRow['lair_tier']) ? $this->galaxyRow['image'] : Lairs::sphere($this->galaxyRow['image'], (int) $this->galaxyRow['id']);
		// The home planet of the Corsair has its own sphere, which keeps its look
		$home	= !empty($this->galaxyRow['class_corsair']) && $this->galaxyRow['id'] == $this->galaxyRow['id_planet'];
		$this->galaxyData[$this->galaxyRow['planet']]['planet']	= array(
			'id'			=> $this->galaxyRow['id'],
			'size'			=> self::sphereSize('planet', $this->galaxyRow['diameter']),
			'name'			=> htmlspecialchars($this->galaxyRow['name'], ENT_QUOTES, "UTF-8"),
			'image'			=> $home ? CorsairMoons::SPHERE_HOME : $image,
			'turned'		=> !$home,
			'phalanx'		=> isModuleAvailable(MODULE_PHALANX) && ShowPhalanxPage::allowPhalanx($this->galaxyRow['galaxy'], $this->galaxyRow['system']),
		);
	}
}
