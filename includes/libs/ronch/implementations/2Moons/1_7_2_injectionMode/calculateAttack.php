<?php

/**
 *  OPBE
 *  Copyright (C) 2013  Jstar
 *
 * This file is part of OPBE.
 * 
 * OPBE is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * OPBE is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with OPBE.  If not, see <http://www.gnu.org/licenses/>.
 *
 * @package OPBE
 * @author Jstar <frascafresca@gmail.com>
 * @copyright 2013 Jstar <frascafresca@gmail.com>
 * @license http://www.gnu.org/licenses/ GNU AGPLv3 License
 * @version beta(26-10-2013)
 * @link https://github.com/jstar88/opbe
 */
require __DIR__ . '/LangImplementation.php';

define('ID_MIN_SHIPS', 100);
define('ID_MAX_SHIPS', 300);
define('HOME_FLEET', 0);
define('DEFENDERS_WON', 'r');
define('ATTACKERS_WON', 'a');
define('DRAW', 'w');
define('METAL_ID', 901);
define('CRYSTAL_ID', 902);
define('DEUTERIUM_ID', 903);


/**
 * Publish survivors only after a complete, validated run. On failure the caller can undo
 * mission preparation before the diagnostics are stored outside that savepoint.
 * @return array|null null when no battle took place
 */
function calculateAttack(&$attackers, &$defenders, $FleetTF, $DefTF, $seed = null, $source = 'attack', ?callable $onAbort = null)
{
    $GLOBALS['COMBAT_LAST_BATTLE_STATS'] = null;
    $t0 = microtime(true);
    $m0 = memory_get_usage();
    if (function_exists('memory_reset_peak_usage'))
        memory_reset_peak_usage();

    $s20 = CombatEngine::defineLevel() === CombatEngine::LEVEL_S20;
    // S19 consumes the ambient generator exactly as before.
    $seed = $s20 ? ($seed === null ? mt_rand() : (int)$seed) : null;
    $after = $s20 ? mt_rand() : null;
    $failures = array();
    $result = null;
    $limit = $s20 ? 3 : 1;
    for ($attempt = 1; $attempt <= $limit; $attempt++)
    {
        $a = $attackers;
        $d = $defenders;
        $buffer = ob_get_level();
        set_error_handler(static function ($number, $message, $file, $line) {
            if (!($number & error_reporting()))
                return true;
            throw new ErrorException($message, 0, $number, $file, $line);
        });
        try
        {
            if ($s20)
                mt_srand($seed);
            $result = combatCalculate($a, $d, $FleetTF, $DefTF);
            if ($s20)
            {
                $invalid = ronchInvalidResult($result, $attackers, $defenders);
                if ($invalid !== null)
                    throw new UnexpectedValueException('invalid result: ' . $invalid);
                $result['seed'] = $seed;
            }
            break;
        }
        catch (Throwable $e)
        {
            $result = null;
            $failures[] = array(
                ':time' => time(), ':attempt' => $attempt, ':seed' => $seed,
                ':error' => get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(),
            );
            if ($attempt < $limit)
            {
                do {
                    $seed = mt_rand();
                } while (in_array($seed, array_column($failures, ':seed'), true));
            }
        }
        finally
        {
            restore_error_handler();
            while (ob_get_level() > $buffer)
                ob_end_clean();
        }
    }
    if ($s20)
        mt_srand($after);
    if ($result === null && $onAbort !== null)
        $onAbort();
    if ($failures)
        CombatEngine::recordFailures($failures, $source, $attackers, $defenders, $FleetTF, $DefTF);
    if ($result !== null)
    {
        combatBattleStats($attackers, $defenders, $result, $source, microtime(true) - $t0, $m0);
        $attackers = $a;
        $defenders = $d;
    }
    return $result;
}

function combatCalculate(&$attackers, &$defenders, $FleetTF, $DefTF)
{
    /********** BUILDINGS MODELS **********/
    /** Note: we are transform array of data like
     *  fleetID => infos
     *  into object tree structure like
     *  playerGroup -> player -> fleet -> shipType
     */

    //attackers
    $attackerGroupObj = new PlayerGroup();
    foreach ($attackers as $fleetID => $attacker)
    {
        $player = $attacker['player'];
        //techs + bonus. Note that the bonus is divided by the factor because the result sum will be multiplied by the same inside the engine
        list($attTech,$defenceTech,$shieldTech) = getTechsFromArray($player);
        //--
        // 'simulated' (battle simulator): no database identity, the id is only a key (Player::setSimulated())
        $attackerPlayerObj = $attackerGroupObj->createPlayerIfNotExist($player['id'], array(), $attTech, $shieldTech, $defenceTech, !empty($player['simulated']));
        $attackerFleetObj = new Fleet($fleetID);
        foreach ($attacker['unit'] as $element => $amount)
        {
            if (empty($amount))
                continue;
            $shipType = getShipType($element, $amount);
            $attackerFleetObj->addShipType($shipType);
        }
        $attackerPlayerObj->addFleet($attackerFleetObj);
    }
    //defenders
    $defenderGroupObj = new PlayerGroup();
    foreach ($defenders as $fleetID => $defender)
    {
        $player = $defender['player'];
        //techs + bonus. Note that the bonus is divided by the factor because the result sum will be multiplied by the same inside the engine
        list($attTech,$defenceTech,$shieldTech) = getTechsFromArray($player);
        //--
        // 'simulated' (battle simulator): no database identity, the id is only a key (Player::setSimulated())
        $defenderPlayerObj = $defenderGroupObj->createPlayerIfNotExist($player['id'], array(), $attTech, $shieldTech, $defenceTech, !empty($player['simulated']));
        $defenderFleetObj = getFleet($fleetID);
        foreach ($defender['unit'] as $element => $amount)
        {
            if (empty($amount))
                continue;
            $shipType = getShipType($element, $amount);
            $defenderFleetObj->addShipType($shipType);
        }
        $defenderPlayerObj->addFleet($defenderFleetObj);
    }

    /********** BATTLE ELABORATION **********/
    $battle = new Battle($attackerGroupObj, $defenderGroupObj, array(
        'Ship' => $FleetTF / 100,
        'Defense' => $DefTF / 100,
    ));
    $battle->startBattle();
    $report = $battle->getReport();

    /********** WHO WON **********/
    if ($report->defenderHasWin())
    {
        $won = DEFENDERS_WON;
    }
    elseif ($report->attackerHasWin())
    {
        $won = ATTACKERS_WON;
    }
    elseif ($report->isAdraw())
    {
        $won = DRAW;
    }
    else
    {
        throw new Exception('problem');
    }

    /********** ROUNDS INFOS **********/

    $ROUND = array();
    $lastRound = $report->getLastRoundNumber();
    for ($i = 0; $i <= $lastRound; $i++)
    {
        // in case of last round, ask for rebuilt defenses. to change rebuils prob see constants/battle_constants.php
        $attackerGroupObj = ($lastRound == $i) ? $report->getAfterBattleAttackers() :		 $report->getResultAttackersFleetOnRound($i);
        $defenderGroupObj = ($lastRound == $i) ? $report->getAfterBattleDefenders() : $report->getResultDefendersFleetOnRound($i);
        $attInfo = updatePlayers($attackerGroupObj, $attackers);
        $defInfo = updatePlayers($defenderGroupObj, $defenders);
        $ROUND[$i] = roundInfo($report, $attackers, $defenders, $i + 1, $attInfo, $defInfo);
    }

    $debAtt = $report->getAttackerDebris();
    $debDef = $report->getDefenderDebris();
    $debris = array(
        'attacker' => array(METAL_ID => $debAtt[0], CRYSTAL_ID => $debAtt[1]),
        'defender' => array(METAL_ID => $debDef[0], CRYSTAL_ID => $debDef[1]),
    );

    /********** LOST UNITS **********/
    $totalLost = array('attacker' => $report->getTotalAttackersLostUnits(), 'defender' => $report->getTotalDefendersLostUnits());

    /********** RETURNS **********/
    return array(
        'won' => $won,
        'debris' => $debris,
        'rw' => $ROUND,
        'unitLost' => $totalLost);
}


/**
 * ronchInvalidResult()
 * Why a result cannot be trusted (null if it can): unknown winner, non-integer, negative or non-finite counts,
 * survivors above the starting count or rising between rounds, non-finite or negative fire, shield, debris or losses.
 * @param array $result : combatCalculate()
 * @param array $attackers : input of calculateAttack()
 * @param array $defenders : input of calculateAttack()
 * @return string|null
 */
function ronchInvalidResult($result, $attackers, $defenders)
{
    if (!is_array($result) || !in_array($result['won'] ?? null, array(ATTACKERS_WON, DEFENDERS_WON, DRAW), true))
        return 'winner';
    $bad = function ($x)
    {
        return !is_numeric($x) || !is_finite((float)$x) || $x < 0;
    };
    $last = count($result['rw']) - 1;
    foreach (array('attackers' => $attackers, 'defenders' => $defenders) as $side => $start)
    {
        $prev = array();
        foreach ($result['rw'] as $i => $round)
        {
            foreach ($start as $idFleet => $fleet)
            {
                foreach ($fleet['unit'] as $id => $n0)
                {
                    $n = $round[$side][$idFleet]['unit'][$id] ?? 0;
                    if ($bad($n) || floor($n) != $n)
                        return "$side count $idFleet/$id round $i";
                    if ($n > $n0)
                        return "$side above start $idFleet/$id round $i";
                    // the last entry is after the defence rebuild, which may add units back
                    if ($i < $last && isset($prev["$idFleet/$id"]) && $n > $prev["$idFleet/$id"])
                        return "$side count rose $idFleet/$id round $i";
                    $prev["$idFleet/$id"] = $n;
                }
            }
        }
    }
    foreach ($result['rw'] as $i => $round)
        foreach (array('attack', 'defense', 'defShield', 'attackShield', 'attackAmount', 'defendAmount') as $k)
            if ($bad($round[$k]))
                return "$k round $i";
    foreach ($result['debris'] as $side => $res)
        foreach ($res as $x)
            if ($bad($x))
                return "debris $side";
    foreach ($result['unitLost'] as $side => $x)
        if ($bad($x))
            return "unitLost $side";
    return null;
}


/**
 * combatBattleStats()
 * Measures of the last battle for the game's logs: kept for calculateAttackStats() and passed to the function
 * combatBattleTelemetry(array $stats) when the game defines it.
 * @return void
 */
function combatBattleStats($attackers, $defenders, $result, $source, $seconds, $m0)
{
    $players = array(array(), array());
    $stacks = array(0, 0);
    $units = array(0, 0);
    foreach (array($attackers, $defenders) as $s => $side)
    {
        foreach ($side as $fleet)
        {
            $players[$s][$fleet['player']['id']] = true;
            foreach ($fleet['unit'] as $n)
                if (!empty($n))
                {
                    $stacks[$s]++;
                    $units[$s] += $n;
                }
        }
    }
    $stats = array(
        'engine' => isset($result['seed']) ? 'ronch' : 'original',
        // Retained for consumers of the original stats format.
        'fallback' => false,
        'fallbackReason' => null,
        'ms' => round($seconds * 1000, 2),
        'peakMb' => round((memory_get_peak_usage() - (function_exists('memory_reset_peak_usage') ? $m0 : 0)) / 1048576, 2),
        'attackerPlayers' => count($players[0]),
        'defenderPlayers' => count($players[1]),
        'attackerStacks' => $stacks[0],
        'defenderStacks' => $stacks[1],
        'attackerUnits' => $units[0],
        'defenderUnits' => $units[1],
        'rounds' => is_array($result) ? count($result['rw']) - 1 : null,
        'seed' => is_array($result) ? ($result['seed'] ?? null) : null,
    );
    $GLOBALS['COMBAT_LAST_BATTLE_STATS'] = $stats;
    if (function_exists('combatBattleTelemetry'))
        combatBattleTelemetry($stats + array('source' => $source === 'bench' ? 'bench' : 'game'));
}


/**
 * calculateAttackStats()
 * Measures of the last calculateAttack(): engine, fallback, ms, peak MB, players and stacks per side, rounds, seed.
 * @return array|null
 */
function calculateAttackStats()
{
    return $GLOBALS['COMBAT_LAST_BATTLE_STATS'] ?? null;
}


/**
 * roundInfo()
 * Return the info required to fill $ROUND.
 * @param BattleReport $report
 * @param array $attackers
 * @param array $defenders
 * @param int $i
 * @return array
 */
function roundInfo(BattleReport $report, $attackers, $defenders, $i, $attInfo, $defInfo)
{
    $round = $i <= $report->getLastRoundNumber() ? $report->getRound($i) : null;
    return array(
        'attack' => $round === null ? 0 : $round->getAttackersFirePower(),
        'defense' => $round === null ? 0 : $round->getDefendersFirePower(),
        'defShield' => $round === null ? 0 : $round->getDefendersAssorbedDamage(),
        'attackShield' => $round === null ? 0 : $round->getAttachersAssorbedDamage(),
        'attackAmount' => $round === null ? 0 : $round->getAttackersFireCount(),
        'defendAmount' => $round === null ? 0 : $round->getDefendersFireCount(),
        'attackers' => $attackers,
        'defenders' => $defenders,
        'attackA' => $attInfo[1],
        'defenseA' => $defInfo[1],
        'infoA' => $attInfo[0],
        'infoD' => $defInfo[0]);
}


/**
 * updatePlayers()
 * Update players array as default 2moons require.
 * Both engines keep the internal array data full to decrease memory size, so a PlayerGroup object don't have data about 
 * empty users(an user is empty when fleets are empty and fleet is empty when the ships count is zero)
 * Instead, the old system require to have also array of zero: to update the array of users, after a round, we must iterate them
 * and check the corresponding engine value if empty.  
 * 
 * @param PlayerGroup $playerGroup
 * @param array &$players
 * @return null
 */
function updatePlayers(PlayerGroup $playerGroup, &$players)
{
    $plyArray = array();
    $amountArray = array();
    foreach ($players as $idFleet => $info)
    {
        $players[$idFleet]['techs'] = getTechsFromArrayForReport($info['player']);
        foreach ($info['unit'] as $idShipType => $amount)
        {
            if ($playerGroup->existPlayer($info['player']['id']))
            {
                $player = $playerGroup->getPlayer($info['player']['id']);
                if ($player->existFleet($idFleet)) //if after battle still there are some ship types in this fleet
                {
                    $fleet = $player->getFleet($idFleet);
                    if ($fleet->existShipType($idShipType)) //if there are some ships of this type
                    {
                        $shipType = $fleet->getShipType($idShipType);
                        //used to show life,power and shield of each ships in the report
                        $plyArray[$idFleet][$idShipType] = array('def' => $shipType->getHull(),'shield' => $shipType->getShield(),'att' => $shipType->getPower());
                        $players[$idFleet]['unit'][$idShipType] = $shipType->getCount();
                    }
                    else //all ships of this type were destroyed
                    {
                        $players[$idFleet]['unit'][$idShipType] = 0;
                    }
                }
                else //the fleet is empty, so all ships of this type were destroyed
                {
                    $players[$idFleet]['unit'][$idShipType] = 0;
                }
            }
            else // is empty
            {
                $players[$idFleet]['unit'][$idShipType] = 0;
            }

            //initialization
            if (!isset($amountArray[$idFleet]))
            {
                $amountArray[$idFleet] = 0;
            }
            if (!isset($amountArray['total']))
            {
                $amountArray['total'] = 0;
            }
            //increment
            $currentAmount = $players[$idFleet]['unit'][$idShipType];
            $amountArray[$idFleet] = $amountArray[$idFleet] + $currentAmount;
            $amountArray['total'] = $amountArray['total'] + $currentAmount;
        }
    }
    return array($plyArray, $amountArray);
}


/**
 * getShipType()
 * Choose the correct class type by ID
 * 
 * @param int $id
 * @param int $count
 * @return a Ship or Defense instance
 */
function getShipType($id, $count)
{
    $CombatCaps = $GLOBALS['CombatCaps'];
    $pricelist = $GLOBALS['pricelist'];
    $rf = isset($CombatCaps[$id]['sd']) ? $CombatCaps[$id]['sd'] : 0;
    $shield = $CombatCaps[$id]['shield'];
    // metal, crystal, deuterium: the losses count all three (as the points do), the hull and the debris only the first two
    $cost = array($pricelist[$id]['cost'][METAL_ID], $pricelist[$id]['cost'][CRYSTAL_ID],
        isset($pricelist[$id]['cost'][DEUTERIUM_ID]) ? $pricelist[$id]['cost'][DEUTERIUM_ID] : 0);
    $power = $CombatCaps[$id]['attack'];
    if ($id > ID_MIN_SHIPS && $id < ID_MAX_SHIPS)
    {
        return new Ship($id, $count, $rf, $shield, $cost, $power);
    }
    return new Defense($id, $count, $rf, $shield, $cost, $power);
}


/**
 * getFleet()
 * Choose the correct class type by ID
 * 
 * @param int $id
 * @return a Fleet or HomeFleet instance
 */
function getFleet($id)
{
    if ($id == HOME_FLEET)
    {
        return new HomeFleet(HOME_FLEET);
    }
    return new Fleet($id);
}

function getTechsFromArray($player)
{
    $attTech = $player['military_tech'] + $player['factor']['Attack'] / WEAPONS_TECH_INCREMENT_FACTOR;
    $shieldTech = $player['shield_tech'] + $player['factor']['Shield'] / SHIELDS_TECH_INCREMENT_FACTOR;
    $defenceTech = $player['defence_tech'] + $player['factor']['Defensive'] / ARMOUR_TECH_INCREMENT_FACTOR;
    return array($attTech,$defenceTech,$shieldTech);
}

function getTechsFromArrayForReport($player)
{
    list($attTech, $defenceTech, $shieldTech) = getTechsFromArray($player);
    $attTech = 1 + $attTech * WEAPONS_TECH_INCREMENT_FACTOR;
    $defenceTech = 1 + $defenceTech * ARMOUR_TECH_INCREMENT_FACTOR;
    $shieldTech = 1 + $shieldTech * SHIELDS_TECH_INCREMENT_FACTOR;
    
    return array(
        $attTech,
        $defenceTech,
        $shieldTech);
}

?>
