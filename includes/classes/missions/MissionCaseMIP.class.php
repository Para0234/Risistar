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

class MissionCaseMIP extends MissionFunctions implements Mission
{
	/** Missiles each dome stops at full charge. */
	const DOME_MISSILES = array(407 => 5, 408 => 10, 412 => 50, 409 => 250);

	function __construct($Fleet)
	{
		$this->_fleet	= $Fleet;
	}
	
	function TargetEvent()
	{
		global $resource, $reslist;

		$db	= Database::get();

		$sqlFields	= array();
		$elementIDs	= array_merge($reslist['defense'], $reslist['missile']);

		foreach($elementIDs as $elementID)
		{
			$sqlFields[]	= '%%PLANETS%%.`'.$resource[$elementID].'`';
		}
			
		$sql = 'SELECT lang, shield_tech,
		%%PLANETS%%.id, name, id_owner, percentShield, lastMIP, '.implode(', ', $sqlFields).'
		FROM %%PLANETS%%
		INNER JOIN %%USERS%% ON id_owner = %%USERS%%.id
		WHERE %%PLANETS%%.id = :planetId;';

		$targetData	= $db->selectSingle($sql, array(
			':planetId'	=> $this->_fleet['fleet_end_id']
		));

		if($this->_fleet['fleet_end_type'] == 3)
		{
			// The planet under the moon shields it only if it has the same owner (a Corsair moon may sit over another's).
			$sql	= 'SELECT '.$resource[502].' FROM %%PLANETS%% WHERE id_luna = :moonId AND id_owner = :owner;';
			$targetData[$resource[502]]	= (int) $db->selectSingle($sql, array(
				':moonId'	=> $this->_fleet['fleet_end_id'],
				':owner'	=> $this->_fleet['fleet_target_owner']
			), $resource[502]);
		}

		$sql		= 'SELECT lang, military_tech FROM %%USERS%% WHERE id = :userId;';
		$senderData	= $db->selectSingle($sql, array(
			':userId'	=> $this->_fleet['fleet_owner']
		));

		if(!in_array($this->_fleet['fleet_target_obj'], array_merge($reslist['defense'], $reslist['missile']))
			|| $this->_fleet['fleet_target_obj'] == 502
			|| $this->_fleet['fleet_target_obj'] == 0)
		{
			$primaryTarget	= 401;
		}
		else
		{
			$primaryTarget	= $this->_fleet['fleet_target_obj'];
		}

        $targetDefensive    = array();

		foreach($elementIDs as $elementID)	
		{
			$targetDefensive[$elementID]	= $targetData[$resource[$elementID]];
		}
		
		unset($targetDefensive[502]);

		$LNG	= $this->getLanguage(Config::get($this->_fleet['fleet_universe'])->lang, array('L18N', 'FLEET', 'TECH'));
		
		

/*		$percentShield	= Database::get()->selectSingle($sql, array(
			':planetId'	=> $this->_fleet['fleet_end_id']
		));*/
		$percentShield = $targetData['percentShield'];
		
		
		
		if ($targetData['lastMIP'] <= (TIMESTAMP - 600))
		{
			$percentShield = 100;
		}
		$FirstCount = $this->_fleet['fleet_amount'];
		$LastMIP = TIMESTAMP;
		$shieldCounter = 0;
		$baseshieldCounter = 0;
		$smallshield = 0;
		$bigshield = 0;
		$hoash = 0;
		$dome = 0;
		
		$sql	= 'SELECT COUNT(*) as state
				FROM %%PLANETS%%
				WHERE `id`	= :userId
				AND `small_protection_shield`	= 1;';

		$smallshield	= Database::get()->selectSingle($sql, array(
			':userId'		=> $this->_fleet['fleet_end_id'],
			), 'state');
		
		
		
		
		
		$sql	= 'SELECT COUNT(*) as state
				FROM %%PLANETS%%
				WHERE `id`	= :userId
				AND `big_protection_shield`	= 1;';

		$bigshield	= Database::get()->selectSingle($sql, array(
			':userId'		=> $this->_fleet['fleet_end_id'],
			), 'state');
		
		
		
		
		$sql	= 'SELECT COUNT(*) as state
				FROM %%PLANETS%%
				WHERE `id`	= :userId
				AND `hoash_shield`	= 1;';

		$hoash	= Database::get()->selectSingle($sql, array(
			':userId'		=> $this->_fleet['fleet_end_id'],
			), 'state');
		
		
		
		
		$sql	= 'SELECT COUNT(*) as state
				FROM %%PLANETS%%
				WHERE `id`	= :userId
				AND `planet_protector`	= 1;';

		$dome	= Database::get()->selectSingle($sql, array(
			':userId'		=> $this->_fleet['fleet_end_id'],
			), 'state');
		
		
		if ($smallshield != 0)
		{
			$baseshieldCounter = $baseshieldCounter + self::DOME_MISSILES[407];
		}
		if ($bigshield != 0)
		{
			$baseshieldCounter = $baseshieldCounter + self::DOME_MISSILES[408];
		}
		if ($hoash != 0)
		{
			$baseshieldCounter = $baseshieldCounter + self::DOME_MISSILES[412];
		}
		if ($dome != 0)
		{
			$baseshieldCounter = $baseshieldCounter + self::DOME_MISSILES[409];
		}
		$shieldCounter = $baseshieldCounter;
		
		if ($shieldCounter != 0)
		{
			$shieldCounter = floor(($shieldCounter * $percentShield) / 100);
		}
		$intercept = $shieldCounter;
		if ($shieldCounter >= $this->_fleet['fleet_amount'])
		{
			$shieldCounter = $shieldCounter - $this->_fleet['fleet_amount'];
			$this->_fleet['fleet_amount'] = 0;
		}
		else
		{
			$this->_fleet['fleet_amount'] = $this->_fleet['fleet_amount'] - $shieldCounter;
			$shieldCounter = 0;
		}
		if ($shieldCounter != 0)
		{
			$percentShield = floor(($shieldCounter / $baseshieldCounter)*100);
		}
		else{
			$percentShield = 0;
		}
		
		
		
		$sql	= 'UPDATE %%PLANETS%% SET `percentShield` = :shield WHERE `id` = :planetId;';

		$db->update($sql, array(
			':shield'	=> $percentShield,
			':planetId'	=> $targetData['id']
		));
		
		
		$sql	= 'UPDATE %%PLANETS%% SET `LastMIP` = :TS WHERE `id` = :planetId;';

		$db->update($sql, array(
			':TS'	=> TIMESTAMP,
			':planetId'	=> $targetData['id']
		));
		
		
		
		$message = '';
		if ($targetData[$resource[502]] >= $this->_fleet['fleet_amount'])
		{
			$attackReport = $LNG['sys_irak_no_att'];
			$defenseReport = $LNG['sys_irak_all_stopped'];
			$where 		= $this->_fleet['fleet_end_type'] == 3 ? 'id_luna' : 'id';
			
			$sql		= 'UPDATE %%PLANETS%% SET '.$resource[502].' = '.$resource[502].' - :amount WHERE '.$where.' = :planetId;';

			$db->update($sql, array(
				':amount'	=> $this->_fleet['fleet_amount'],
				':planetId'	=> $targetData['id']
			));
		}
		else
		{
			if ($targetData[$resource[502]] > 0)
			{
				$where 	= $this->_fleet['fleet_end_type'] == 3 ? 'id_luna' : 'id';
				$sql	= 'UPDATE %%PLANETS%% SET '.$resource[502].' = :amount WHERE '.$where.' = :planetId;';

				$db->update($sql, array(
					':amount'	=> 0,
					':planetId'	=> $targetData['id']
				));
			}
			
			$targetDefensive = array_filter($targetDefensive);
			
			if(!empty($targetDefensive))
			{
				require_once 'includes/classes/missions/functions/calculateMIPAttack.php';
				$result   	= calculateMIPAttack($targetData["shield_tech"], $senderData["military_tech"],
					$this->_fleet['fleet_amount'], $targetDefensive, $primaryTarget, $targetData[$resource[502]]);

				$result		= array_filter($result);
				$intercept = $intercept + $targetData[$resource[502]];
				$attackReport = sprintf($LNG['sys_irak_def'], $intercept).'<br><br>';
				$defenseReport = sprintf($LNG['sys_irak_stopped'], $intercept).'<br><br>';
				
				ksort($result, SORT_NUMERIC);
				
				foreach ($result as $Element => $destroy)
				{
					$message .= sprintf('%s (- %d)<br>', $LNG['tech'][$Element], $destroy);

					$sql	= 'UPDATE %%PLANETS%% SET '.$resource[$Element].' = '.$resource[$Element].' - :amount WHERE id = :planetId;';
					$db->update($sql, array(
						':planetId' => $targetData['id'],
						':amount'	=> $destroy
					));
				}
			}
			else
			{
				$attackReport = $defenseReport = $LNG['sys_irak_no_def'];
			}
		}

		$sql		= 'SELECT name FROM %%PLANETS%% WHERE id = :planetId;';
		$planetName	= Database::get()->selectSingle($sql, array(
			':planetId'	=> $this->_fleet['fleet_start_id'],
		), 'name');

		$ownerLink			= $planetName." ".GetStartAddressLink($this->_fleet);
		$targetLink 		= $targetData['name']." ".GetTargetAddressLink($this->_fleet);
		$header = sprintf($LNG['sys_irak_mess'], $FirstCount, $ownerLink, $targetLink);

		PlayerUtil::sendMessage($this->_fleet['fleet_owner'], 0, $LNG['sys_mess_tower'], 3,
			$LNG['sys_irak_subject'], $header.$attackReport.$message, $this->_fleet['fleet_start_time'], NULL, 1, $this->_fleet['fleet_universe']);

		PlayerUtil::sendMessage($this->_fleet['fleet_target_owner'], 0, $LNG['sys_mess_tower'], 3,
			$LNG['sys_irak_subject'], $header.$defenseReport.$message, $this->_fleet['fleet_start_time'], NULL, 1, $this->_fleet['fleet_universe']);

		$this->KillFleet();
	}
	
	function EndStayEvent()
	{
		return;
	}
	
	function ReturnEvent()
	{
		return;
	}
}
