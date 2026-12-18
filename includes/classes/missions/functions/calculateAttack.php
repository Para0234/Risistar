<?php
require_once ROOT_PATH . 'includes/classes/CombatEngine.class.php';
require_once ROOT_PATH . 'includes/libs/' . CombatEngine::LEVELS[CombatEngine::defineLevel()] . '/utils/includer.php';
require_once ROOT_PATH . 'includes/libs/ronch/implementations/2Moons/1_7_2_injectionMode/calculateAttack.php';

// a battle that takes longer than this many milliseconds gets one line in the PHP error log
if (!defined('OPBE_SLOW_BATTLE_MS')) {
	define('OPBE_SLOW_BATTLE_MS', 250);
}

if (!function_exists('combatBattleTelemetry')) {
	function combatBattleTelemetry(array $stats)
	{
		CombatEngine::record($stats, $stats['source'] ?? 'game');
		if ($stats['ms'] < OPBE_SLOW_BATTLE_MS) {
			return;
		}

		error_log(sprintf(
			'%s: slow battle, %d ms, %s MB, %s engine, %d attacking and %d defending stacks, %d and %d players, %s rounds, seed %s',
			($stats['engine'] === 'ronch' ? 'RONCH' : 'OPBE'), $stats['ms'], $stats['peakMb'], $stats['engine'],
			$stats['attackerStacks'], $stats['defenderStacks'], $stats['attackerPlayers'], $stats['defenderPlayers'],
			$stats['rounds'] === null ? '?' : $stats['rounds'], $stats['seed'] === null ? 'none' : $stats['seed']
		));
	}
}
