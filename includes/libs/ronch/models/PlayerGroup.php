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
class PlayerGroup extends IterableUtil
{

    protected $array = array();
    public $battleResult;
    private static $id_count = 0;
    private $id;
    private $lastAbsorbed = 0; // shield damage absorbed by this group in the last cleaned round (histogram engine)

    public function __construct($players = array())
    {
        $this->id = ++self::$id_count;
        foreach ($players as $player)
        {
            $this->addPlayer($player);
        }
    }
    public function getId()
    {
        return $this->id;
    }
    public function decrement($idPlayer, $idFleet, $idShipType, $count)
    {
        if (!$this->existPlayer($idPlayer))
        {
            throw new Exception('Player with id : ' . $idPlayer . ' not exist');
        }
        $this->array[$idPlayer]->decrement($idFleet, $idShipType, $count);
        if ($this->array[$idPlayer]->isEmpty())
        {
            unset($this->array[$idPlayer]);
        }
    }
    public function getPlayer($id)
    {
        return isset($this->array[$id]) ? $this->array[$id] : false;
    }
    public function existPlayer($id)
    {
        return isset($this->array[$id]);
    }
    public function addPlayer(Player $player)
    {
        $this->array[$player->getId()] = $player->cloneMe();//avoid collateral effects: when the object or array is an argument && it's saved in a structure
    }
    public function createPlayerIfNotExist($id, $fleets, $militaryTech, $shieldTech, $defenceTech, $simulated = false)
    {
        if (!$this->existPlayer($id))
        {
            // $simulated: a player of the battle simulator, without database identity (Player::setSimulated())
            $player = new Player($id, $fleets, $militaryTech, $shieldTech, $defenceTech);
            $player->setSimulated($simulated);
            $this->addPlayer($player);
        }
        return $this->getPlayer($id);
    }
    public function isEmpty()
    {
        foreach ($this->array as $id => $player)
        {
            if (!$player->isEmpty())
            {
                return false;
            }
        }
        return true;
    }
    public function __toString()
    {
        ob_start();
        $_playerGroup = $this;
        $_st = "";
        require(RONCHPATH."views/playerGroup.html");
        return ob_get_clean();
    }
    public function inflictDamage(FireManager $fire)
    {
        foreach ($this->array as $idPlayer => $player)
        {
            $player->inflictDamage($fire);
        }
    }
    public function cleanShips()
    {
        $shipsCleaners = array();
        $this->lastAbsorbed = 0;
        foreach ($this->array as $idPlayer => $player)
        {
            $sc = $player->cleanShips();
            $this->lastAbsorbed += $player->getLastAbsorbedDamage();
            $shipsCleaners[] = $sc;
            if ($player->isEmpty())
            {
                unset($this->array[$idPlayer]);
            }
        }
        return $shipsCleaners;
    }
    /**
     * PlayerGroup::getLastAbsorbedDamage()
     * Shield damage absorbed by this group in the round cleaned last, including players wiped out in it.
     * @return float
     */
    public function getLastAbsorbedDamage()
    {
        return $this->lastAbsorbed;
    }
    public function repairShields()
    {
        foreach ($this->array as $idPlayer => $player)
        {
            $player->repairShields();
        }
    }
    public function getEquivalentFleetContent()
    {
        $merged = new Fleet(-1);
        foreach ($this->array as $idPlayer => $player) // cloning don't have any sense because we don't touch the array,maybe php bug :(
        {
            $merged->mergeFleet($player->getEquivalentFleetContent());
        }
        return $merged;
    }
    public function getTotalCount()
    {
        $amount = 0;
        foreach ($this->array as $idPlayer => $player)
        {
            $amount += $player->getTotalCount();
        }
        return $amount;

    }
    /*
    public function getFleet($idFleet)
    {
        foreach ($this->array as $idPlayer => $player)
        {
            $fleet = $player->getFleet($idFleet);
            if ($fleet !== false)
            {
                return $fleet;
            }
        }
        return false;
    }
    */
    public function cloneMe()
    {
        $players = array_values($this->array);
        $tmp = new PlayerGroup($players);
        $tmp->battleResult = $this->battleResult;
        $tmp->id = $this->id;
        self::$id_count--;
        return $tmp;
    }


}
