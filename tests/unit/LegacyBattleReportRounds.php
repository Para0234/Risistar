<?php

namespace Risistar\Tests\Unit;

/**
 * The report rounds as GenerateReport() wrote them before the per-round stats were trimmed: every ship entry is
 * array(amount, attack, hull, shield). Same loop as the original code (with the round cut fixed: a fleet counts as
 * wiped out only in the round where it has no ship left), used as the reference of the old format.
 */
trait LegacyBattleReportRounds
{
    private static function legacyRounds(array $combatResult): array
    {
        $rounds = array();
        foreach ($combatResult['rw'] as $Round => $RoundInfo) {
            $Destroy = array('att' => 0, 'def' => 0);
            foreach ($RoundInfo['attackers'] as $FleetID => $player) {
                $playerData = array('userID' => $player['player']['id'], 'ships' => array());
                if (array_sum($player['unit']) == 0) {
                    $rounds[$Round]['attacker'][] = $playerData;
                    $Destroy['att']++;
                    continue;
                }
                foreach ($player['unit'] as $ShipID => $Amount) {
                    if ($Amount <= 0) {
                        continue;
                    }
                    $ShipInfo = $RoundInfo['infoA'][$FleetID][$ShipID];
                    $playerData['ships'][$ShipID] = array($Amount, $ShipInfo['att'], $ShipInfo['def'], $ShipInfo['shield']);
                }
                $rounds[$Round]['attacker'][] = $playerData;
            }

            foreach ($RoundInfo['defenders'] as $FleetID => $player) {
                $playerData = array('userID' => $player['player']['id'], 'ships' => array());
                if (array_sum($player['unit']) == 0) {
                    $rounds[$Round]['defender'][] = $playerData;
                    $Destroy['def']++;
                    continue;
                }
                foreach ($player['unit'] as $ShipID => $Amount) {
                    if ($Amount <= 0) {
                        continue;
                    }
                    $ShipInfo = $RoundInfo['infoD'][$FleetID][$ShipID];
                    $playerData['ships'][$ShipID] = array($Amount, $ShipInfo['att'], $ShipInfo['def'], $ShipInfo['shield']);
                }
                $rounds[$Round]['defender'][] = $playerData;
            }

            if ($Round >= MAX_ATTACK_ROUNDS || $Destroy['att'] == count($RoundInfo['attackers']) || $Destroy['def'] == count($RoundInfo['defenders'])) {
                break;
            }

            if (isset($RoundInfo['attack'], $RoundInfo['attackShield'], $RoundInfo['defense'], $RoundInfo['defShield'])) {
                $rounds[$Round]['info'] = array($RoundInfo['attack'], $RoundInfo['attackShield'], $RoundInfo['defense'], $RoundInfo['defShield']);
            } else {
                $rounds[$Round]['info'] = array(null, null, null, null);
            }
        }

        return $rounds;
    }

    /**
     * Input of GenerateReport() other than the combat result.
     */
    private static function reportInfo(): array
    {
        return array(
            'moonDestroy' => 0,
            'thisFleet' => array(
                'fleet_start_time' => 1700000000,
                'fleet_start_galaxy' => 1, 'fleet_start_system' => 2, 'fleet_start_planet' => 3, 'fleet_start_type' => 1,
                'fleet_end_galaxy' => 1, 'fleet_end_system' => 2, 'fleet_end_planet' => 4, 'fleet_end_type' => 1,
            ),
            'debris' => array(901 => 1000, 902 => 500),
            'stealResource' => array(901 => 100, 902 => 50, 903 => 25),
            'moonName' => '',
            'moonChance' => 3,
            'moonDestroyChance' => 0,
            'moonDestroySuccess' => 0,
            'fleetDestroyChance' => 0,
            'fleetDestroySuccess' => 0,
        );
    }
}
