<?php

require_once ROOT_PATH . 'includes/classes/cronjob/CronjobTask.interface.php';
require_once ROOT_PATH . 'includes/classes/class.FleetFunctions.php';

// Plays the lair moves that are due (Lairs::moveTick) and removes the abandoned planets whose day is over
// (Lairs::expire), in every universe with the Corsairs.
class LairMoveCronjob implements CronjobTask
{
	public function run()
	{
		foreach (Universe::availableUniverses() as $universe) {
			if (Corsairs::enabled($universe)) {
				Lairs::expire($universe, TIMESTAMP);
				Lairs::moveTick($universe, TIMESTAMP);
			}
		}
	}
}
