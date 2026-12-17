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

class MissionFunctions
{	
	public $kill	= 0;
	public $_fleet	= array();
	public $_upd	= array();
	public $eventTime	= 0;
	
	/** Hold fleets (mission 5) at the planet at $time: arrived, hold not over, not called back. */
	public static function stationedFleets($planetId, $time)
	{
		$sql	= "SELECT * FROM %%FLEETS%%
		WHERE fleet_mission		= :mission
		AND fleet_end_id		= :fleetEndId
		AND fleet_start_time 	<= :timeStamp
		AND fleet_end_stay 		>= :timeStamp;";

		return Database::get()->select($sql, array(
			':mission'		=> 5,
			':fleetEndId'	=> $planetId,
			':timeStamp'	=> $time
		));
	}

	function UpdateFleet($Option, $Value)
	{
		$this->_fleet[$Option] = $Value;
		$this->_upd[$Option] = $Value;
	}

	function setState($Value)
	{
		$this->_fleet['fleet_mess'] = $Value;
		$this->_upd['fleet_mess']	= $Value;
		
		switch($Value)
		{
			case FLEET_OUTWARD:
				$this->eventTime = $this->_fleet['fleet_start_time'];
			break;
			case FLEET_RETURN:
				$this->eventTime = $this->_fleet['fleet_end_time'];
			break;
			case FLEET_HOLD:
				$this->eventTime = $this->_fleet['fleet_end_stay'];
			break;
		}
	}
	
	function SaveFleet()
	{
		if($this->kill == 1)
			return;
			
		$param	= array();

		$updateQuery	= array();

		foreach($this->_upd as $Opt => $Val)
		{
			$updateQuery[]	= "`".$Opt."` = :".$Opt;
			$param[':'.$Opt]	= $Val;
		}
		
		if(!empty($updateQuery))
		{
			$sql	= 'UPDATE %%FLEETS%% SET '.implode(', ', $updateQuery).' WHERE `fleet_id` = :fleetId;';
			$param[':fleetId']	= $this->_fleet['fleet_id'];
			Database::get()->update($sql, $param);

			$sql	= 'UPDATE %%FLEETS_EVENT%% SET time = :time WHERE `fleetID` = :fleetId;';
			Database::get()->update($sql, array(
				':time'		=> $this->eventTime,
				':fleetId'	=> $this->_fleet['fleet_id']
			));
		}
	}
		
	/** The preparation savepoint has been rolled back, including deletion of the ACS group. */
	protected function returnAfterFailedCombat(array $incomingFleets): void
	{
		if ($this->_fleet['fleet_group']) {
			Database::get()->delete('DELETE FROM %%AKS%% WHERE id = :id;', array(':id' => $this->_fleet['fleet_group']));
		}
		$notified = array();
		foreach ($incomingFleets as $fleet) {
			// Use the original fleet row, before carrier expansion. Save only state and return time.
			$mission = $fleet['fleet_id'] == $this->_fleet['fleet_id'] ? $this : new self();
			$mission->_fleet = $fleet;
			$mission->setState(FLEET_RETURN);
			$mission->SaveFleet();
			$owner = $fleet['fleet_owner'];
			if (!isset($notified[$owner])) {
				$lng = $mission->getLanguage(null, $owner);
				PlayerUtil::sendMessage($owner, 0, $lng['sys_mess_tower'], 5, $lng['sys_mess_fleetback'],
					$lng['sys_combat_cancelled'], $fleet['fleet_start_time'], null, 1, $fleet['fleet_universe'], MessageKind::BACK);
				$notified[$owner] = true;
			}
		}
	}

	function RestoreFleet($onStart = true)
	{
		global $resource;

		$fleetData		= FleetFunctions::unserialize($this->_fleet['fleet_array']);
		$planetId		= $onStart == true ? $this->_fleet['fleet_start_id'] : $this->_fleet['fleet_end_id'];

		$updateQuery	= array();

		$param	= array(
			':metal'		=> $this->_fleet['fleet_resource_metal'],
			':crystal'		=> $this->_fleet['fleet_resource_crystal'],
			':deuterium'	=> $this->_fleet['fleet_resource_deuterium'],
			':darkmatter'	=> $this->_fleet['fleet_resource_darkmatter'],
			':planetId'		=> $planetId
		);

		foreach ($fleetData as $shipId => $shipAmount)
		{
			$updateQuery[]	= "p.`".$resource[$shipId]."` = p.`".$resource[$shipId]."` + :".$resource[$shipId];
			$param[':'.$resource[$shipId]]	= $shipAmount;
		}

		$db = Database::get();
		// Hold the destination row until request commit so a concurrent
		// SavePlanetToDB cannot overwrite this relative deposit with stale absolutes.
		$db->lockPlanet($planetId);

		$sql	= 'UPDATE %%PLANETS%% as p, %%USERS%% as u SET
		'.implode(', ', $updateQuery).',
		p.`metal` = p.`metal` + :metal,
		p.`crystal` = p.`crystal` + :crystal,
		p.`deuterium` = p.`deuterium` + :deuterium,
		u.`darkmatter` = u.`darkmatter` + :darkmatter
		WHERE p.`id` = :planetId AND u.id = p.id_owner;';

		$db->update($sql, $param);

		// A merchant can station a fleet on another player's planet: ships and cargo change owner.
		if (!$onStart && $db->rowCount() > 0) {
			$this->recordDelivery($planetId, $fleetData);
		}

		$this->KillFleet();
	}

	/** Resources or ships left on another player's planet, for the telemetry module. */
	private function recordDelivery($planetId, array $ships = array())
	{
		global $pricelist;
		$universe = (int)$this->_fleet['fleet_universe'];
		if (!class_exists('PlayerTelemetry', false) || !PlayerTelemetry::enabled($universe)) {
			return;
		}
		$recipient = (int)Database::get()->selectSingle('SELECT id_owner FROM %%PLANETS%% WHERE id=:id',
			[':id'=>$planetId], 'id_owner');
		if ($recipient === (int)$this->_fleet['fleet_owner']) {
			return;
		}
		$data = [
			'metal' => (float)$this->_fleet['fleet_resource_metal'],
			'crystal' => (float)$this->_fleet['fleet_resource_crystal'],
			'deuterium' => (float)$this->_fleet['fleet_resource_deuterium'],
			'planet' => (int)$planetId,
			'mission' => (int)$this->_fleet['fleet_mission'],
		];
		if ($ships) {
			$data['ships'] = $ships;
			$data['ship_value'] = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0];
			foreach ($ships as $shipId => $amount) {
				$data['ship_value']['metal'] += $pricelist[$shipId]['cost'][901] * $amount;
				$data['ship_value']['crystal'] += $pricelist[$shipId]['cost'][902] * $amount;
				$data['ship_value']['deuterium'] += $pricelist[$shipId]['cost'][903] * $amount;
			}
		}
		PlayerTelemetry::record((int)$this->_fleet['fleet_owner'], $universe, 'delivery', $recipient,
			(int)$this->_fleet['fleet_id'], $data, false, (int)$this->_fleet['fleet_start_time']);
	}
	
	function StoreGoodsToPlanet($onStart = false)
	{
		$planetId = ($onStart == true ? $this->_fleet['fleet_start_id'] : $this->_fleet['fleet_end_id']);
		$db = Database::get();
		$db->lockPlanet($planetId);

		$sql  = 'UPDATE %%PLANETS%% as p, %%USERS%% as u SET
		`metal`			= `metal` + :metal,
		`crystal`		= `crystal` + :crystal,
		`deuterium` 	= `deuterium` + :deuterium,
		`darkmatter`	= `darkmatter` + :darkmatter
		WHERE p.`id` = :planetId AND u.id = p.id_owner;';

		$db->update($sql, array(
			':metal'		=> $this->_fleet['fleet_resource_metal'],
			':crystal'		=> $this->_fleet['fleet_resource_crystal'],
			':deuterium'	=> $this->_fleet['fleet_resource_deuterium'],
			':darkmatter'	=> $this->_fleet['fleet_resource_darkmatter'],
		 	':planetId'		=> $planetId
		));

		if (!$onStart && (int)$this->_fleet['fleet_mission'] === 3 && $db->rowCount() > 0) {
			$this->recordDelivery($planetId);
		}

		$this->UpdateFleet('fleet_resource_metal', '0');
		$this->UpdateFleet('fleet_resource_crystal', '0');
		$this->UpdateFleet('fleet_resource_deuterium', '0');
	}
	
	function KillFleet()
	{
		$this->kill	= 1;
		$sql	= 'DELETE %%FLEETS%%, %%FLEETS_EVENT%%
		FROM %%FLEETS%% LEFT JOIN %%FLEETS_EVENT%% on fleet_id = fleetId
		WHERE `fleet_id` = :fleetId';

		Database::get()->delete($sql, array(
			':fleetId'	=> $this->_fleet['fleet_id']
		));
	}
	
	function getLanguage($language = NULL, $userID = NULL)
	{
		if(is_null($language) && !is_null($userID))
		{
			$sql		= 'SELECT lang FROM %%USERS%% WHERE id = :userId;';
			$language	= Database::get()->selectSingle($sql, array(
				':userId' => $this->_fleet['fleet_owner']
			), 'lang');
		}
		
		$LNG		= new Language($language);
		$LNG->includeData(array('L18N', 'FLEET', 'TECH', 'CUSTOM'));
		return $LNG;
	}
}