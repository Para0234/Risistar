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
 */
class FireManager extends IterableUtil
{
    protected $array = array();
    private $shotTable = null;
    public function add(Fire $fire)
    {
        $this->array[] = $fire;
        $this->shotTable = null;
    }

    /**
     * FireManager::getShotTable()
     * All fires of a round sorted by shot power, with running sums of shots, shots x power and shots x power^2.
     * Every fire spreads its shots evenly over the same target units, so a target type only needs these sums over a
     * range of powers: three binary searches per target type instead of one call per shooter type x target type.
     * Two shared objects ride along, for this round only: 'draw' holds the shots of each fire not yet taken by a small
     * stack (ShipType::receiveShots() draws them one by one), 'memo' the rounds already resolved for a ship type of
     * given techs and hull state (ShipType::histRound(): the same unit of the same techs in several ACS fleets).
     * @return array ('pool' => units the shots are spread over, 'pw' => powers, 'c0', 'c1', 'c2' => running sums from
     *                index 0, 'draw' => object(rem: shots left per fire, pool: units left), 'memo' => object(r: results))
     */
    public function getShotTable()
    {
        if ($this->shotTable !== null)
            return $this->shotTable;
        $pool = 0;
        $pw = array();
        $sh = array();
        foreach ($this->array as $fire)
        {
            $pool = $fire->getDefenderTotalCount();
            if ($fire->getAttackerTotalShots() <= 0)
                continue;
            $pw[] = (float)$fire->getPower();
            $sh[] = (float)$fire->getAttackerTotalShots();
        }
        if ($pw)
            array_multisort($pw, SORT_ASC, SORT_NUMERIC, $sh);
        $c0 = array(0.0);
        $c1 = array(0.0);
        $c2 = array(0.0);
        foreach ($pw as $i => $p)
        {
            $c0[] = $c0[$i] + $sh[$i];
            $c1[] = $c1[$i] + $sh[$i] * $p;
            $c2[] = $c2[$i] + $sh[$i] * $p * $p;
        }
        $draw = new stdClass();
        $draw->rem = $sh;
        $draw->pool = $pool;
        $memo = new stdClass();
        $memo->r = array();
        $this->shotTable = array('pool' => $pool, 'pw' => $pw, 'c0' => $c0, 'c1' => $c1, 'c2' => $c2, 'draw' => $draw, 'memo' => $memo);
        return $this->shotTable;
    }
    public function getAttackerTotalShots()
    {
        $tmp = 0;
        foreach ($this->array as $id => $fire)
        {
            $tmp += $fire->getAttackerTotalShots();
        }
        return $tmp;
    }
    public function getAttackerTotalFire()
    {
        $tmp = 0;
        foreach ($this->array as $id => $fire)
        {
            $tmp += $fire->getAttackerTotalFire();
        }
        return $tmp;
    }

}
