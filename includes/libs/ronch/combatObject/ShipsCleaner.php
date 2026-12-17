<?php

/* RONCH, the Risistar S20 combat engine, is a modified version of OPBE by Jstar (AGPL v3).
 * Risistar adapted combat to use a histogram model for Season 20 (2026-12-17).
 */

/**
 *  OPBE
 *  Copyright (C) 2015  Jstar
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
 * @version 6-3-2015
 * @link https://github.com/jstar88/opbe
 */
class ShipsCleaner
{
    private $exploded = 0;
    private $absorbed = 0;
    /**
     * ShipsCleaner::getExplodeShips()
     * Return the number of exploded ships
     * @return int
     */
    public function getExplodedShips()
    {
        return $this->exploded;
    }
    /**
     * ShipsCleaner::setResult()
     * Store the outcome of a round resolved by the histogram engine.
     * @param int $exploded : ships destroyed this round
     * @param float $absorbed : damage absorbed by the shields of this type this round
     * @return void
     */
    public function setResult($exploded, $absorbed)
    {
        $this->exploded = $exploded;
        $this->absorbed = $absorbed;
    }

    /**
     * ShipsCleaner::getAbsorbedDamage()
     * Return the damage absorbed by the shields of this type this round (histogram engine only, 0 otherwise)
     * @return float
     */
    public function getAbsorbedDamage()
    {
        return $this->absorbed;
    }

}
