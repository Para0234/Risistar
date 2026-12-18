<?php

/* RONCH, the Risistar S20 combat engine, is a modified version of OPBE by Jstar (AGPL v3).
 * Risistar adapted combat to use a histogram model for Season 20 (2026-12-17).
 */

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
 * @copyright 2015 Jstar <frascafresca@gmail.com>
 * @license http://www.gnu.org/licenses/ GNU AGPLv3 License
 * @version 21-03-2015
 * @link https://github.com/jstar88/opbe
 *
 *
 * Fire
 *  
 * This class rappresent the fire shotted by attackers to defenders or viceversa.
 * Using probabilistic theory, this class will help you in RF(Rapid Fire) calculation with O(1) time and memory functions.
 */
class Fire
{
    private $attackerShipType;
    private $defenderFleet;


    private $shots = 0;
    private $power = 0;

    /**
     * Fire::__construct()
     * 
     * @param ShipType $attackerShipType
     * @param Fleet $defenderFleet
     * @param bool $attacking
     * @return
     */
    public function __construct(ShipType $attackerShipType, Fleet $defenderFleet)
    {
        $this->attackerShipType = $attackerShipType;
        $this->defenderFleet = $defenderFleet;
        $this->calculateTotal();
    }
    public function getPower()
    {
        return $this->attackerShipType->getPower();
    }
    public function getId()
    {
        return $this->attackerShipType->getId();
    }
    //----------- SENDED FIRE -------------

    /**
     * Fire::getAttackerTotalFire()
     * Return the total fire
     * @return int
     */
    public function getAttackerTotalFire()
    {
        return $this->power;
    }

    /**
     * Fire::getAttackerTotalShots()
     * Return the total shots
     * @return int
     */
    public function getAttackerTotalShots()
    {
        return $this->shots;
    }

    /**
     * Fire::getDefenderTotalCount()
     * Return the number of units this fire can hit: each shot picks one of them at random.
     * @return int
     */
    public function getDefenderTotalCount()
    {
        return $this->defenderFleet->getTotalCount();
    }

    /**
     * Fire::calculateTotal()
     * Calculate the total power and shots amount of attacker, including RF and standart fire
     * @return void
     */
    private function calculateTotal()
    {
        $this->shots += $this->attackerShipType->getCount();
        $this->power += $this->getNormalPower();

        if (USE_RF)
        {
            $this->calculateRf();
        }
    }

    /**
     * Fire::calculateRf()
     * This function implement the RF component of above function
     * @return void
     */
    private function calculateRf()
    {
        $tmpshots = $this->getRfShotsPerShip();
        $this->power += $tmpshots * $this->attackerShipType->getPower();
        $this->shots += $tmpshots;
    }

    /**
     * Fire::getRfShotsPerShip()
     * Extra rapid-fire shots of the whole stack when every ship rolls its own chain: the number of extra shots of one
     * ship is geometric (it shoots again with probability p after each shot). A lone ship still has lucky and unlucky
     * rounds, a stack of a million no longer does.
     * @return int
     */
    private function getRfShotsPerShip()
    {
        $p = $this->getProbabilityToShotAgainForAttackerShipOfType($this->attackerShipType);
        $n = $this->attackerShipType->getCount();
        if (!($p > 0 && $p < 1) || $n <= 0)
            return 0;
        $tmpshots = 0;
        if ($n <= HIST_SMALL_STACK)
        {
            // exact draw per ship: P(at least k extra shots) = p^k
            $lp = log($p);
            for ($i = 0; $i < $n; $i++)
                $tmpshots += floor(log((mt_rand() + 1) / (mt_getrandmax() + 2)) / $lp);
            return $tmpshots;
        }
        $mean = $n * $p / (1 - $p);
        if ($mean < 25)
        {
            // few extra shots expected: exact draw of the sum of n geometric draws (negative binomial), since a
            // rounded and clamped normal draw would overstate it
            $u = mt_rand() / (mt_getrandmax() + 1.0);
            $pk = exp($n * log1p(-$p));
            $cum = $pk;
            while ($u > $cum && $pk > 0)
            {
                $pk *= ($tmpshots + $n) / ($tmpshots + 1) * $p;
                $tmpshots++;
                $cum += $pk;
            }
            return $tmpshots;
        }
        // sum of n geometric draws: normal law with the same mean and variance
        $g = Gauss::getNext();
        if (!is_finite($g))
            $g = 0.0;
        $tmpshots = round($n * $p / (1 - $p) + $g * sqrt($n * $p) / (1 - $p));
        return is_finite($tmpshots) ? max(0, $tmpshots) : 0;
    }

    /**
     * Fire::getProbabilityToShotAgainForAttackerShipOfType()
     * This function return the probability of a ShipType to shot thanks RF
     * @param ShipType $shipType_A
     * @return int
     */
    private function getProbabilityToShotAgainForAttackerShipOfType(ShipType $shipType_A)
    {
        $p = 0;
        foreach ($this->defenderFleet->getIterator() as $idFleet => $shipType_D)
        {
            $RF = $shipType_A->getRfTo($shipType_D);
            $probabilityToShotAgain = 1 - GeometricDistribution::getProbabilityFromMean($RF);
            $probabilityToHitThisType = $shipType_D->getCount() / $this->defenderFleet->getTotalCount();
            $p += $probabilityToShotAgain * $probabilityToHitThisType;
        }
        return $p;

    }

    /**
     * Fire::getNormalPower()
     * Return the total fire shotted from attacker ShipType to all defenders without RF
     * @return int
     */
    private function getNormalPower()
    {
        return $this->attackerShipType->getCount() * $this->attackerShipType->getPower();
    }

    /**
     * Fire::__toString()
     * Rappresentation of this object
     * @return
     */
    public function __toString()
    {
        return $this->getAttackerTotalFire() . '';
    }
    public function cloneMe()
    {
        return new Fire($this->attackerShipType, $this->defenderFleet);
    }

}
