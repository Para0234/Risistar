<?php

/**
 * Season 20: what each player took from raids and debris fields, and lost in fights, for the admin activity page.
 */
class RaidLog
{
	const LOOT		= 0;
	const RECYCLING	= 1;
	/** Ships and defences destroyed, at their cost. */
	const LOSSES	= 2;
	/** Resources taken from the player's planet. */
	const STOLEN	= 3;
	const LAIR_LOOT	= 4;

	/**
	 * Records what each player lost in a fight, from the sides before and after it.
	 * Defences rebuilt after the fight are back in $after, so they are not lost.
	 */
	public static function losses(array $before, array $after, $universe, $at)
	{
		global $pricelist;
		$lost	= array();
		foreach ($before as $fleetId => $fleet)
		{
			$owner	= (int) ($fleet['player']['id'] ?? 0);
			foreach ($fleet['unit'] as $elementId => $amount)
			{
				$gone	= (float) $amount - (float) ($after[$fleetId]['unit'][$elementId] ?? 0);
				if ($gone <= 0)
				{
					continue;
				}
				foreach (array(901, 902, 903) as $resourceId)
				{
					$lost[$owner][$resourceId]	= ($lost[$owner][$resourceId] ?? 0)
						+ $gone * (float) ($pricelist[$elementId]['cost'][$resourceId] ?? 0);
				}
			}
		}
		foreach ($lost as $owner => $amounts)
		{
			self::record($owner, $universe, $at, self::LOSSES, $amounts);
		}
	}

	/**
	 * @param array<int, int|float> $amounts 901/902/903 => amount
	 */
	public static function record($owner, $universe, $at, $kind, array $amounts)
	{
		$metal		= (int) round($amounts[901] ?? 0);
		$crystal	= (int) round($amounts[902] ?? 0);
		$deuterium	= (int) round($amounts[903] ?? 0);
		if ($owner <= 0 || $metal + $crystal + $deuterium <= 0)
		{
			return;
		}
		try
		{
			Database::get()->insert('INSERT INTO %%RAID_LOG%% SET owner = :owner, universe = :universe, at = :at,
				kind = :kind, metal = :metal, crystal = :crystal, deuterium = :deuterium;', array(
				':owner'		=> (int) $owner,
				':universe'		=> (int) $universe,
				':at'			=> (int) $at,
				':kind'			=> (int) $kind,
				':metal'		=> max(0, $metal),
				':crystal'		=> max(0, $crystal),
				':deuterium'	=> max(0, $deuterium),
			));
		}
		catch (\Throwable $e)
		{
			// The admin statistics never stop a fleet.
			error_log('[RaidLog] '.$e->getMessage());
		}
	}
}
