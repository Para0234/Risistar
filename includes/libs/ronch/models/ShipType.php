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
 * @version 6-3-1015
 * @link https://github.com/jstar88/opbe
 */

class ShipType extends Type
{

    private $originalPower;
    private $originalShield;

    private $singleShield;
    private $singleLife;
    private $singlePower;

    private $fullShield;
    private $fullLife;
    private $fullPower;

    protected $currentShield;
    protected $currentLife;

    private $weapons_tech = 0;
    private $shields_tech = 0;
    private $armour_tech = 0;

    private $rf;
    private $cost;

    // hull-state histogram engine, see histRound()
    private $hist = null;              // [level => share of ships], level b = hulls around b / HIST_BINS of full; null = all intact
    private $histMean = null;          // [level => mean hull of the ships in that level, as a share of full hull]
    private $histVar = null;           // [level => variance of those hulls]
    private $histId = 0;               // token of the histogram state: stacks with the same token have the same state; 0 = all intact
    private $accN = array(0, 0, 0);    // shots received this round, [drizzle, light bolts, heavy bolts]
    private $accP = array(0.0, 0.0, 0.0); // sum of shots x damage
    private $accQ = array(0.0, 0.0, 0.0); // sum of shots x damage^2
    private $accPool = 0;              // number of units the shots of this round were spread over
    private $accMemo = null;           // the shot table's memo of resolved rounds (FireManager::getShotTable())
    private $accHits = null;           // exact play: the hits of this round, list of array(damage, count), or of
    private $accIndexed = false;       //   array(ship, damage) when exactSides() already chose the ship ($accIndexed)
    private $exactHull = null;         // exact play: hull of each ship left, as a share of full hull (null = from the histogram)
    private static $histIds = 0;       // last histogram token given

    // users rows of this battle, by player id: the repair chance is asked per type and per report call
    private static $userRows = array();
    public static $userQueries = 0;

    /**
     * ShipType::__construct()
     * 
     * @param int $id
     * @param int $count
     * @param array $rf
     * @param int $shield
     * @param array $cost : metal, crystal and optionally deuterium of one unit (the deuterium only counts in the losses)
     * @param int $power
     * @param int $weapons_tech
     * @param int $shields_tech
     * @param int $armour_tech
     * @return
     */
    public function __construct($id, $count, $rf, $shield, array $cost, $power, $weapons_tech = null, $shields_tech = null, $armour_tech = null)
    {
        parent::__construct($id, 0);

        $this->rf = $rf;
        $this->cost = $cost;

        $this->originalShield = $shield;
        $this->originalPower = $power;

        $this->singleShield = $shield;
        $this->singleLife = COST_TO_ARMOUR * array_sum(array_slice($cost, 0, 2));
        $this->singlePower = $power;

        $this->increment($count);
        $this->setWeaponsTech($weapons_tech);
        $this->setArmourTech($armour_tech);
        $this->setShieldsTech($shields_tech);
    }


    /**
     * ShipType::setWeaponsTech()
     * Set new weapon techs level.
     * @param int $level
     * @return void
     */
    public function setWeaponsTech($level)
    {
        if (!is_numeric($level))
            return;
        $level = floatval($level);
        $diff = $level - $this->weapons_tech;
        if ($diff < -1e-9)
            throw new Exception('Trying to decrease tech');
        if ($diff <= 1e-9)
            return;
        $oldFactor = 1 + WEAPONS_TECH_INCREMENT_FACTOR * $this->weapons_tech;
        $newFactor = 1 + WEAPONS_TECH_INCREMENT_FACTOR * $level;
        $this->weapons_tech = $level;
        $ratio = $newFactor / $oldFactor;
        $this->singlePower *= $ratio;
        $this->fullPower *= $ratio;
    }


    /**
     * ShipType::setShieldsTech()
     * Set new shield techs level.
     * @param int $level
     * @return void
     */
    public function setShieldsTech($level)
    {
        if (!is_numeric($level))
            return;
        $level = floatval($level);
        $diff = $level - $this->shields_tech;
        if ($diff < -1e-9)
            throw new Exception('Trying to decrease tech');
        if ($diff <= 1e-9)
            return;
        $oldFactor = 1 + SHIELDS_TECH_INCREMENT_FACTOR * $this->shields_tech;
        $newFactor = 1 + SHIELDS_TECH_INCREMENT_FACTOR * $level;
        $this->shields_tech = $level;
        $ratio = $newFactor / $oldFactor;
        $this->singleShield *= $ratio;
        $this->fullShield *= $ratio;
        $this->currentShield *= $ratio;
    }


    /**
     * ShipType::setArmourTech()
     * Set new armour techs level
     * @param int $level
     * @return void
     */
    public function setArmourTech($level)
    {
        if (!is_numeric($level))
            return;
        $level = floatval($level);
        $diff = $level - $this->armour_tech;
        if ($diff < -1e-9)
            throw new Exception('Trying to decrease tech');
        if ($diff <= 1e-9)
            return;
        $oldFactor = 1 + ARMOUR_TECH_INCREMENT_FACTOR * $this->armour_tech;
        $newFactor = 1 + ARMOUR_TECH_INCREMENT_FACTOR * $level;
        $this->armour_tech = $level;
        $ratio = $newFactor / $oldFactor;
        $this->singleLife *= $ratio;
        $this->fullLife *= $ratio;
        $this->currentLife *= $ratio;
    }


    /**
     * ShipType::increment()
     * Increment the amount of ships of this type.
     * @param int $number : the amount of ships to add.
     * @param mixed $newLife : the life of new ships added, default = full health
     * @param mixed $newShield : the shield of new ships added, default = full shield
     * @return void
     */
    public function increment($number, $newLife = null, $newShield = null)
    {
        parent::increment($number);
        if ($newLife == null)
        {
            $newLife = $this->singleLife;
        }
        if ($newShield == null)
        {
            $newShield = $this->singleShield;
        }
        $this->fullLife += $this->singleLife * $number;
        $this->fullPower += $this->singlePower * $number;
        $this->fullShield += $this->singleShield * $number;

        $this->currentLife += $newLife * $number;
        $this->currentShield += $newShield * $number;
    }


    /**
     * ShipType::decrement()
     * Decrement the amount of ships of this type.
     * @param int $number : the amount of ships to be removed. 
     * @param mixed $remainLife : the life of removed ships, default = full health
     * @param mixed $remainShield : the shield of removed ships, default = full shield
     * @return void
     */
    public function decrement($number, $remainLife = null, $remainShield = null)
    {
        parent::decrement($number);
        if ($remainLife == null)
        {
            $remainLife = $this->singleLife;
        }
        if ($remainShield == null)
        {
            $remainShield = $this->singleShield;
        }
        $this->fullLife -= $this->singleLife * $number;
        $this->fullPower -= $this->singlePower * $number;
        $this->fullShield -= $this->singleShield * $number;

        $this->currentLife -= $remainLife * $number;
        $this->currentShield -= $remainShield * $number;
    }


    /**
     * ShipType::setCount()
     * Set the amount of ships of this type.
     * @param int $number : the amount of ships.
     * @param mixed $life : the life of ships, default = full health
     * @param mixed $shield : the life of ships, default = full health
     * @return void
     */
    public function setCount($number, $life = null, $shield = null)
    {
        parent::setCount($number);
        $diff = $number - $this->getCount();
        if ($diff > 0)
        {
            $this->increment($diff, $life, $shield);
        }
        elseif ($diff < 0)
        {
            $this->decrement($diff, $life, $shield);
        }
    }


    /**
     * ShipType::getCost()
     * Get the array of cost to build this type of ship.
     * @return array
     */
    public function getCost()
    {
        return $this->cost;
    }


    /**
     * ShipType::getWeaponsTech()
     * Get the level of current weapon tech.
     * @return int
     */
    public function getWeaponsTech()
    {
        return $this->weapons_tech;
    }


    /**
     * ShipType::getShieldsTech()
     * Get the level of current shield tech.
     * @return int
     */
    public function getShieldsTech()
    {
        return $this->shields_tech;
    }


    /**
     * ShipType::getArmourTech()
     * Get the level of current armour tech.
     * @return int
     */
    public function getArmourTech()
    {
        return $this->armour_tech;
    }


    /**
     * ShipType::getRfTo()
     * Get the propability of this shipType to shot again given shipType
     * @param ShipType $other
     * @return int
     */
    public function getRfTo(ShipType $other)
    {
        return (isset($this->rf[$other->getId()])) ? $this->rf[$other->getId()] : 0;
    }


    /**
     * ShipType::getRF()
     * Get an array of rapid fire
     * @return array
     */
    public function getRF()
    {
        return $this->rf;
    }


    /**
     * ShipType::getShield()
     * Get the shield value of a single ship of this type. 
     * @return int
     */
    public function getShield()
    {
        return $this->singleShield;
    }


    /**
     * ShipType::getShieldCellValue()
     * Get the shield cell value of a single ship of this type.
     * @return int
     */
    public function getShieldCellValue()
    {
        if ($this->isShieldDisabled())
        {
            return 0;
        }
        return $this->singleShield / SHIELD_CELLS;
    }


    /**
     * ShipType::getHull()
     * Get the hull value of a single ship of this type. 
     * @return int
     */
    public function getHull()
    {
        return $this->singleLife;
    }


    /**
     * ShipType::getPower()
     * Get the power value of a single ship of this type.
     * @return int
     */
    public function getPower()
    {
        return $this->singlePower;
    }


    /**
     * ShipType::getCurrentShield()
     * Get the current shield value of a all ships of this type.
     * @return int
     */
    public function getCurrentShield()
    {
        return $this->currentShield;
    }


    /**
     * ShipType::getCurrentLife()
     * Get the current hull value of a all ships of this type.
     * @return int
     */
    public function getCurrentLife()
    {
        return $this->currentLife;
    }


    /**
     * ShipType::getCurrentPower()
     * Get the current attack power value of a all ships of this type.
     * @return int
     */
    public function getCurrentPower()
    {
        return $this->fullPower;
    }


    /**
     * ShipType::cleanShips()
     * Start the task of explosion system.
     * @return ShipsCleaner
     */
    public function cleanShips()
    {
        return $this->histRound();
    }

    /**
     * ShipType::receiveShots()
     * Histogram engine: add this type's share of every fire of the round. Each shot picks one unit of the target side
     * at random, so this type receives count / pool of every fire, as a real number. Shots are sorted into three
     * classes by their damage on an intact ship: drizzle (under HIST_DRIZZLE of the hull), light bolts (hull damage
     * through a full shield under HIST_HEAVY of the hull) and heavy bolts.
     * A stack of at most HIST_SMALL_STACK ships that expects at most HIST_STACK_HITS hits instead draws the shots of
     * every fire that land on it and removes them from the fire, so one shot never lands twice (exactRound()).
     * @param array $table : FireManager::getShotTable()
     * @return void
     */
    public function receiveShots(array $table)
    {
        $pw = $table['pw'];
        $n = count($pw);
        $pool = $table['pool'];
        $N = $this->getCount();
        if ($n == 0 || $pool <= 0 || $N <= 0)
            return;
        $share = $N / $pool;
        $c0 = $table['c0'];
        $c1 = $table['c1'];
        $c2 = $table['c2'];
        $S = $this->singleShield;
        // a unit without hull takes the damage that passes its shield (same tiny hull as histRound())
        $H = max($this->singleLife, 1e-9);
        $this->accPool = $pool;
        $this->accMemo = isset($table['memo']) ? $table['memo'] : null;
        if (HIST_STACK_HITS > 0 && $N <= HIST_SMALL_STACK && isset($table['draw']) && $share * $c0[$n] <= HIST_STACK_HITS)
        {
            $this->accHits = self::drawHits($table['draw'], $pw, $N);
            $this->accIndexed = false;
            return;
        }
        // powers are sorted: find where shots stop bouncing, stop being drizzle, become heavy, and overkill one ship
        $a = self::firstAbove($pw, max(0.0, self::bounceLimit($S)), false);
        $h = max($a, self::firstAbove($pw, $S + HIST_HEAVY * $H, true));
        $z = min($h, max($a, self::firstAbove($pw, HIST_DRIZZLE * $H, true)));
        $o = max($h, self::firstAbove($pw, $S + $H, false));
        if (HIST_BOLT_SPLIT > 0)
            $h = self::boltSplit($table, $pw, $z, $h, $o, $S, $H);
        if ($z > $a)
        {
            $this->accN[0] += $share * ($c0[$z] - $c0[$a]);
            $this->accP[0] += $share * max(0.0, $c1[$z] - $c1[$a]);
            $this->accQ[0] += $share * max(0.0, $c2[$z] - $c2[$a]);
        }
        if ($h > $z)
        {
            $this->accN[1] += $share * ($c0[$h] - $c0[$z]);
            $this->accP[1] += $share * max(0.0, $c1[$h] - $c1[$z]);
            $this->accQ[1] += $share * max(0.0, $c2[$h] - $c2[$z]);
        }
        if ($n > $h)
        {
            // overkill is wasted: one shot never does more than shield + hull
            $cap = $S + $H;
            $over = $c0[$n] - $c0[$o];
            $this->accN[2] += $share * ($c0[$n] - $c0[$h]);
            $this->accP[2] += $share * (max(0.0, $c1[$o] - $c1[$h]) + $over * $cap);
            $this->accQ[2] += $share * (max(0.0, $c2[$o] - $c2[$h]) + $over * $cap * $cap);
        }
    }

    /**
     * ShipType::boltSplit()
     * Where the bolts of a round (shots from index $z on) are cut into the two classes resolved together. The usual
     * cut ($h: hull damage through a full shield of HIST_HEAVY of the hull) puts in one class a shot a full shield
     * absorbs and a shot that goes through it, and both then count as one average shot, on the wrong side of the
     * shield or of the 70 % line. The cut moves to the shield when the damage of the shots is closer to its class
     * average that way (sum of squared distances, overkill capped at shield + hull, HIST_BOLT_SPLIT of the usual cut's
     * or less).
     * @param array $table : FireManager::getShotTable()
     * @param array $pw : its powers
     * @param int $z : first bolt
     * @param int $h : usual cut
     * @param int $o : first shot that overkills one ship
     * @param float $S : shield of one ship
     * @param float $H : hull of one ship
     * @return int the cut to use
     */
    private static function boltSplit(array $table, array $pw, $z, $h, $o, $S, $H)
    {
        $n = count($pw);
        if ($S <= 0 || $n - $z < 2)
            return $h;
        $cuts = array($h => true);
        $k = self::firstAbove($pw, $S, false);
        if ($k > $z && $k < $n)
            $cuts[$k] = true;
        $cap = $S + $H;
        // the usual cut leaves every bolt in one class (all light, or all heavy): any cut between two sizes may replace it
        if (HIST_BOLT_GAPS && ($h <= $z || $h >= $n))
            for ($i = $z + 1; $i < $n; $i++)
                if ($pw[$i] > $pw[$i - 1] && $pw[$i - 1] < $cap)
                    $cuts[$i] = true;
        if (count($cuts) < 2)
            return $h;
        $c0 = $table['c0'];
        $c1 = $table['c1'];
        $c2 = $table['c2'];
        $spread = array();
        foreach ($cuts as $cut => $x)
        {
            $sse = 0.0;
            foreach (array(array($z, $cut), array($cut, $n)) as $r)
            {
                list($i, $j) = $r;
                $N = $c0[$j] - $c0[$i];
                if ($N <= 0)
                    continue;
                $m = min($j, max($i, $o));
                $over = $c0[$j] - $c0[$m];
                $P = $c1[$m] - $c1[$i] + $over * $cap;
                $Q = $c2[$m] - $c2[$i] + $over * $cap * $cap;
                $sse += max(0.0, $Q - $P * $P / $N);
            }
            $spread[$cut] = $sse;
        }
        $best = $h;
        foreach ($spread as $cut => $sse)
            if ($sse < HIST_BOLT_SPLIT * $spread[$h] && $sse < $spread[$best])
                $best = $cut;
        return $best;
    }

    /**
     * ShipType::bounceLimit()
     * Shots up to this damage bounce off a shield of $S. Live rule (HIST_NO_BOUNCE): none, only shots without damage.
     * @param float $S
     * @return float
     */
    private static function bounceLimit($S)
    {
        return HIST_NO_BOUNCE ? 0.0 : $S / SHIELD_CELLS;
    }

    /**
     * ShipType::firstAbove()
     * First index of the sorted array $pw whose value is above $x (or equal to it, with $orEqual); count($pw) if none.
     * @param array $pw
     * @param float $x
     * @param bool $orEqual
     * @return int
     */
    private static function firstAbove(array $pw, $x, $orEqual)
    {
        $lo = 0;
        $hi = count($pw);
        while ($lo < $hi)
        {
            $mid = ($lo + $hi) >> 1;
            if ($pw[$mid] > $x || ($orEqual && $pw[$mid] == $x))
                $hi = $mid;
            else
                $lo = $mid + 1;
        }
        return $lo;
    }

    /**
     * ShipType::drawHits()
     * Small stack in a big battle: which shots of the round land on its $N ships. Each shot still to be taken picks one
     * of the $draw->pool units left, so it lands here with probability $N / pool. The gap to the next shot that lands is
     * geometric, so the cost grows with the hits, not with the fires. What lands is removed from the fires.
     * @param stdClass $draw : FireManager::getShotTable()['draw']
     * @param array $pw : powers of the fires
     * @param int $N
     * @return array list of array(damage, hits)
     */
    private static function drawHits(stdClass $draw, array $pw, $N)
    {
        $pr = $draw->pool > 0 ? $N / $draw->pool : 1.0;
        $draw->pool -= $N;
        $hits = array();
        if ($pr >= 1)
        {
            // the last units of the side take every shot left
            foreach ($draw->rem as $i => $r)
                if ($r > 0)
                {
                    $hits[] = array($pw[$i], $r);
                    $draw->rem[$i] = 0;
                }
            return $hits;
        }
        $lq = log1p(-$pr);
        $rmax = mt_getrandmax() + 2.0;
        $nf = count($draw->rem);
        $base = 0.0;    // shots of the fires before fire $i
        $i = 0;
        $pos = -1.0;    // index of the last shot that landed, counted over all fires
        $got = array();
        while (true)
        {
            $pos += floor(log((mt_rand() + 1) / $rmax) / $lq) + 1;
            while ($i < $nf && $pos >= $base + $draw->rem[$i])
            {
                $base += $draw->rem[$i];
                $i++;
            }
            if ($i >= $nf)
                break;
            $got[$i] = isset($got[$i]) ? $got[$i] + 1 : 1;
        }
        foreach ($got as $i => $k)
        {
            $draw->rem[$i] -= $k;
            $hits[] = array($pw[$i], $k);
        }
        return $hits;
    }

    /**
     * ShipType::histRound()
     * Histogram engine: resolve the round for this type. Every ship receives its own number of hits, takes them on
     * its own shield first, then on its hull, and rolls the OGame explosion test after each hit (under 70 % hull it
     * explodes with probability 1 - hull %).
     * The share of ships that survive and the hull levels they end on do not depend on the number of ships: a type of
     * given techs and hull state is resolved once per round (the shot table's memo) and every stack of it, e.g. the
     * same unit in the 16 fleets of an ACS, then draws its own explosions. Stacks that play their hits one by one go
     * to exactRound().
     * @return ShipsCleaner
     */
    private function histRound()
    {
        $N = $this->getCount();
        $sc = new ShipsCleaner();
        if ($N <= 0 || ($this->accHits === null && $this->accN[0] <= 0 && $this->accN[1] <= 0 && $this->accN[2] <= 0))
        {
            $this->resetAcc();
            return $sc;
        }
        // a unit without hull dies to any damage that gets through its shield: a tiny hull keeps the maths finite
        $H = max($this->singleLife, 1e-9);
        if ($this->accHits !== null)
            return $this->exactRound($N, $H, $sc);
        $this->exactHull = null;
        $key = $this->getId() . '|' . $this->singleLife . '|' . $this->singleShield . '|' . $this->histId;
        if ($this->accMemo !== null && isset($this->accMemo->r[$key]))
            $res = $this->accMemo->r[$key];
        else
        {
            $res = $this->histResolve($N, $H);
            if ($this->accMemo !== null)
                $this->accMemo->r[$key] = $res;
        }
        list($surv, $life, $absorbed, $newHist, $newMean, $newVar, $newId) = $res;
        $exploded = self::drawBinomial($N, min(1.0, max(0.0, 1.0 - $surv)));
        if ($surv <= 1e-12)
            $exploded = $N;
        $left = $N - $exploded;
        $this->hist = null;
        $this->histMean = null;
        $this->histVar = null;
        $this->histId = 0;
        if ($left > 0 && $newHist !== null)
        {
            $this->hist = $newHist;
            $this->histMean = $newMean;
            $this->histVar = $newVar;
            $this->histId = $newId;
        }
        if ($exploded > 0)
            $this->decrement($exploded, null, null);
        $this->currentLife = $left > 0 ? $left * $this->singleLife * $life / $surv : 0;
        $sc->setResult($exploded, $absorbed * $N);
        $this->resetAcc();
        return $sc;
    }

    /**
     * ShipType::histResolve()
     * The part of histRound() that does not depend on the number of ships. A type hit by bolts and drizzle, or by both
     * bolt classes, takes them in one pass (histJointState()). Otherwise, or when a bolt class brings more than
     * HIST_LAMBDA_EXACT bolts per ship, the classes are resolved one after the other on the shield left: drizzle and
     * light bolts as one class, then heavy bolts.
     * @param int $N : ships in this stack (the shots of the round are per stack)
     * @param float $H : hull of one ship
     * @return array array(share of ships that survive, their mean hull as a share of full hull (x share), damage absorbed
     *               by the shield of one ship, [level => share of the survivors] or null if all intact, [level => mean
     *               hull], [level => hull variance], token of this state)
     */
    private function histResolve($N, $H)
    {
        $p = $this->accPool > 0 ? 1 / $this->accPool : 0;
        if ($this->hist === null)
            $state = array(array(HIST_BINS => 1.0), array(HIST_BINS => 1.0), array(HIST_BINS => 0.0));
        else
            $state = array($this->hist, $this->histMean, $this->histVar);
        $s = $this->singleShield / $H;
        // per class, one effective hit with the same mean and variance of damage per ship as the real mix of shots. A
        // mix of small and big shots has more hits than effective hits: the difference are explosion tests without
        // damage ($extra), which the effective hits would lose
        $cls = array();
        foreach ($this->accN as $c => $nc)
        {
            if ($nc <= 0 || $this->accP[$c] <= 0)
                continue;
            $D = $this->accQ[$c] / $this->accP[$c];
            $lam = $this->accP[$c] / ($N * $D);
            $cls[$c] = array($lam, $D / $H, HIST_EXTRA_ROLLS ? max(0.0, $nc / $N - $lam) : 0.0);
        }
        $abs = 0.0;
        $out = null;
        if (count($cls) >= 2 && (isset($cls[1]) || isset($cls[2])))
            $out = $this->histJointState($state, $cls, $N, $H, $p, $s, $abs);
        if ($out !== null)
            $state = $out;
        else
        {
            $abs = 0.0;
            $sRes = $s;
            $seq = array(
                array($this->accN[0] + $this->accN[1], $this->accP[0] + $this->accP[1], $this->accQ[0] + $this->accQ[1]),
                array($this->accN[2], $this->accP[2], $this->accQ[2]));
            foreach ($seq as $x)
            {
                list($nc, $P, $Q) = $x;
                if ($nc <= 0 || $P <= 0)
                    continue;
                $D = $Q / $P;
                $lam = $P / ($N * $D);
                $extra = HIST_EXTRA_ROLLS ? max(0.0, $nc / $N - $lam) : 0.0;
                $a = 0.0;
                $state = self::histTransit(self::histParticles($state), self::hitWeights($lam, $p), $lam, $p, $D / $H, $sRes, $extra, $a);
                $abs += $a;
                $sRes = max(0.0, $sRes - $a);
            }
        }
        list($mass, $mean, $var) = $state;
        $surv = 0.0;
        $life = 0.0;
        foreach ($mass as $b => $m)
        {
            $surv += $m;
            $life += $m * $mean[$b];
        }
        // never read a broken sum as "no ship was hit": calculateAttack() plays the battle again with another seed
        if (!is_finite($surv) || !is_finite($life))
            throw new UnexpectedValueException('non-finite survival of unit ' . $this->getId() . ' in the histogram round');
        // survivors keep the shape of the histogram; levels with almost nothing in them are dropped
        $newHist = array();
        $newMean = array();
        $newVar = array();
        if ($surv > 1e-12)
        {
            foreach ($mass as $b => $m)
            {
                if ($m / $surv > 1e-9)
                {
                    $newHist[$b] = $m / $surv;
                    $newMean[$b] = $mean[$b];
                    $newVar[$b] = $var[$b];
                }
            }
        }
        if (!$newHist || (count($newHist) == 1 && isset($newHist[HIST_BINS])))
            return array($surv, $life, $abs * $H, null, null, null, 0);
        return array($surv, $life, $abs * $H, $newHist, $newMean, $newVar, ++self::$histIds);
    }

    /**
     * ShipType::exactSides()
     * Small battle: play the round shot by shot. Every ship fires at one random unit of the other side and fires again
     * with probability 1 - 1 / (its rapid fire against the unit it just hit); every target type then takes its hits
     * one by one, in random order (exactRound()). Returns false, with nothing changed, when a side fires more than
     * HIST_EXACT_HITS shots.
     * @param PlayerGroup $a : attackers
     * @param PlayerGroup $b : defenders
     * @return array|false array(attackers' shots, attackers' fire power, defenders' shots, defenders' fire power)
     */
    public static function exactSides(PlayerGroup $a, PlayerGroup $b)
    {
        $sides = array();
        foreach (array($a, $b) as $g)
        {
            $types = array();
            $cum = array();
            $n = 0;
            foreach ($g->getIterator() as $player)
                foreach ($player->getIterator() as $fleet)
                    foreach ($fleet->getIterator() as $st)
                    {
                        if ($st->getCount() <= 0)
                            continue;
                        $types[] = $st;
                        $n += $st->getCount();
                        $cum[] = $n;
                    }
            $sides[] = array($types, $cum, $n);
        }
        if ($sides[0][2] <= 0 || $sides[1][2] <= 0)
            return false;
        $rmax = mt_getrandmax() + 1.0;
        $all = array();
        $fire = array();
        foreach (array(0, 1) as $x)
        {
            list($shooters) = $sides[$x];
            list($targets, $cum, $pool) = $sides[1 - $x];
            $hits = array_fill(0, count($targets), array());
            $shots = 0;
            $power = 0.0;
            foreach ($shooters as $sh)
            {
                $d = $sh->getPower();
                $rf = array();
                foreach ($targets as $k => $tg)
                    $rf[$k] = USE_RF ? $sh->getRfTo($tg) : 0;
                for ($i = $sh->getCount(); $i > 0; $i--)
                {
                    do
                    {
                        if (++$shots > HIST_EXACT_HITS)
                            return false;
                        $u = mt_rand(0, $pool - 1);
                        $k = 0;
                        while ($cum[$k] <= $u)
                            $k++;
                        if ($d > 0)
                        {
                            $hits[$k][] = array($k > 0 ? $u - $cum[$k - 1] : $u, $d);
                            $power += $d;
                        }
                        $r = $rf[$k];
                    } while ($r > 1 && mt_rand() / $rmax >= 1 / $r);
                }
            }
            $all[$x] = $hits;
            $fire[] = $shots;
            $fire[] = $power;
        }
        foreach (array(0, 1) as $x)
            foreach ($sides[1 - $x][0] as $k => $tg)
            {
                $tg->accHits = $all[$x][$k];
                $tg->accIndexed = true;
            }
        return $fire;
    }

    /**
     * ShipType::exactRound()
     * Every hit of the round on this stack is played on one of its ships, in random order, with the rules themselves:
     * the ship's own shield, then its own hull, and the explosion test after each hit. Each ship keeps its hull for the
     * next round ($exactHull); the histogram is kept up to date for the rounds that use it.
     * @param int $N
     * @param float $H : hull of one ship
     * @param ShipsCleaner $sc
     * @return ShipsCleaner
     */
    private function exactRound($N, $H, ShipsCleaner $sc)
    {
        $rmax = mt_getrandmax();
        $hull = $this->exactHull;
        if ($hull === null || count($hull) != $N)
        {
            // first exact round of this stack: draw each ship's hull from the histogram (mean -+ spread of its level)
            if ($this->hist === null)
                $hull = array_fill(0, $N, 1.0);
            else
            {
                // per level, in order: running share, mean, spread (null if none) and the spread levels so far, each of
                // which draws a sign when a ship walks past it
                $cum = array();
                $mu = array();
                $sd = array();
                $nv = array();
                $acc = 0.0;
                $v = 0;
                foreach ($this->hist as $b => $m)
                {
                    $acc += $m;
                    $cum[] = $acc;
                    $mu[] = $this->histMean[$b];
                    if ($this->histVar[$b] > 0)
                    {
                        $v++;
                        $sd[] = sqrt($this->histVar[$b]);
                    }
                    else
                        $sd[] = null;
                    $nv[] = $v;
                }
                $nb = count($cum);
                $hull = array();
                for ($i = 0; $i < $N; $i++)
                {
                    $u = mt_rand() / ($rmax + 1.0);
                    $x = 1.0;
                    if ($nb > 0)
                    {
                        // the first level whose running share passes $u, else the last
                        $lo = 0;
                        $hi = $nb - 1;
                        while ($lo < $hi)
                        {
                            $mid = ($lo + $hi) >> 1;
                            if ($u < $cum[$mid])
                                $hi = $mid;
                            else
                                $lo = $mid + 1;
                        }
                        // the signs drawn on the way
                        for ($k = $nv[$lo] - ($sd[$lo] !== null ? 1 : 0); $k > 0; $k--)
                            mt_rand();
                        $x = $mu[$lo];
                        if ($sd[$lo] !== null)
                            $x += ((mt_rand() & 1) ? 1 : -1) * $sd[$lo];
                    }
                    $hull[] = min(1.0, max(1e-9, $x));
                }
            }
        }
        // the hits of the round on this stack; when the ships are not chosen yet, each hit picks one at random
        $indexed = $this->accIndexed;
        if ($indexed)
            $seq = $this->accHits;
        else
        {
            $parts = array();
            foreach ($this->accHits as $hd)
                $parts[] = array_fill(0, (int)$hd[1], $hd[0]);
            $seq = $parts ? array_merge(...$parts) : array();
        }
        $S = $this->singleShield / $H;
        $sh = array_fill(0, $N, $S);
        $bounce = self::bounceLimit($this->singleShield) / $H;
        $thr = 1 - MIN_PROB_TO_EXPLODE - 1e-9;
        $abs = 0.0;
        $dead = 0;
        $nh = count($seq);
        for ($t = 0; $t < $nh && $dead < $N; $t++)
        {
            // random order: shuffle as we go, the hits after the last ship dies are never looked at
            $r = mt_rand($t, $nh - 1);
            $e = $seq[$r];
            $seq[$r] = $seq[$t];
            if ($indexed)
            {
                $i = $e[0];
                $d = $e[1] / $H;
            }
            else
            {
                $i = $N > 1 ? mt_rand(0, $N - 1) : 0;
                $d = $e / $H;
            }
            if ($hull[$i] <= 0 || $d <= 0 || $d <= $bounce)
                continue;
            if ($d <= $sh[$i])
            {
                $sh[$i] -= $d;
                $abs += $d;
            }
            else
            {
                $abs += $sh[$i];
                $hull[$i] -= $d - $sh[$i];
                $sh[$i] = 0.0;
            }
            $x = $hull[$i];
            if ($x <= 1e-12 || ($x < $thr && mt_rand() / $rmax > $x))
            {
                $hull[$i] = 0.0;
                $dead++;
            }
        }
        $left = $N - $dead;
        $this->hist = null;
        $this->histMean = null;
        $this->histVar = null;
        $this->histId = 0;
        $this->exactHull = null;
        $life = 0.0;
        if ($left > 0)
        {
            $B = HIST_BINS;
            $keep = array();
            $a0 = array();
            $a1 = array();
            $a2 = array();
            foreach ($hull as $x)
            {
                if ($x <= 0)
                    continue;
                $keep[] = $x;
                $life += $x;
                $k = min($B, (int)($x * $B));
                $a0[$k] = ($a0[$k] ?? 0.0) + 1.0 / $left;
                $a1[$k] = ($a1[$k] ?? 0.0) + $x / $left;
                $a2[$k] = ($a2[$k] ?? 0.0) + $x * $x / $left;
            }
            $this->exactHull = $keep;
            if (count($a0) != 1 || !isset($a0[$B]))
            {
                list($this->hist, $this->histMean, $this->histVar) = self::histState($a0, $a1, $a2);
                $this->histId = ++self::$histIds;
            }
        }
        if ($dead > 0)
            $this->decrement($dead, null, null);
        $this->currentLife = $left > 0 ? $this->singleLife * $life : 0;
        $sc->setResult($dead, $abs * $H);
        $this->resetAcc();
        return $sc;
    }

    /**
     * ShipType::drawBinomial()
     * Number of successes among $N independent tries of probability $p: one draw per try for small stacks, exact
     * inversion when few successes (or few failures) are expected, normal law above. A rounded and clamped normal
     * draw would overstate small expected numbers.
     * @param int $N
     * @param float $p
     * @return int
     */
    private static function drawBinomial($N, $p)
    {
        if ($p <= 0 || $N <= 0)
            return 0;
        if ($p >= 1)
            return $N;
        if (!HIST_RANDOM)
            $e = round($N * $p);
        elseif ($N <= HIST_SMALL_STACK)
        {
            $e = 0;
            for ($i = 0; $i < $N; $i++)
                if (mt_rand() / mt_getrandmax() < $p)
                    $e++;
        }
        elseif ($N * min($p, 1 - $p) < 25)
        {
            // walk the probabilities of 0, 1, 2... successes of the rarer outcome until the uniform draw is reached
            $pp = min($p, 1 - $p);
            $u = mt_rand() / (mt_getrandmax() + 1.0);
            $pk = exp($N * log1p(-$pp));
            $k = 0;
            $cum = $pk;
            while ($u > $cum && $k < $N && $pk > 0)
            {
                $pk *= ($N - $k) / ($k + 1) * $pp / (1 - $pp);
                $k++;
                $cum += $pk;
            }
            $e = ($pp == $p) ? $k : $N - $k;
        }
        else
        {
            $g = Gauss::getNext();
            if (!is_finite($g))
                $g = 0.0;
            $e = round($N * $p + $g * sqrt($N * $p * (1 - $p)));
        }
        if (!is_finite($e))
            $e = round($N * $p);
        $e = min($N, max(0, $e));
        // counts above PHP_INT_MAX stay floats
        return is_int($N) ? (int)$e : $e;
    }

    /**
     * ShipType::normalPoints()
     * HIST_QUAD points of the normal law with the same mean and variance, as array(offset in standard deviations,
     * weight): twelve of equal weight, else three.
     * @return array
     */
    private static function normalPoints()
    {
        if (HIST_QUAD != 12)
            return array(array(-1.7320508, 1 / 6), array(0.0, 2 / 3), array(1.7320508, 1 / 6));
        $pts = array();
        foreach (array(0.1103, 0.3360, 0.5785, 0.8565, 1.2131, 1.8262) as $z)
        {
            $pts[] = array(-$z, 1 / 12);
            $pts[] = array($z, 1 / 12);
        }
        return $pts;
    }

    /**
     * ShipType::hitWeights()
     * Distribution of the number of hits one ship receives: [hits => probability], or null when there are more than
     * HIST_LAMBDA_EXACT hits per ship on average (histTransit() then uses HIST_QUAD hit counts).
     * Each shot picks one of the 1/$p target units: binomial law. A large target side makes it Poisson, a lone
     * target receives exactly every shot.
     * @param float $lam : mean hits per ship
     * @param float $p : 1 / number of units the shots are spread over (0 if unknown: Poisson)
     * @return array|null
     */
    public static function hitWeights($lam, $p)
    {
        if ($lam > HIST_LAMBDA_EXACT)
            return null;
        $J = (int)ceil($lam + 6 * sqrt($lam) + 6);
        $w = array_fill(0, $J + 1, 0.0);
        if ($p < 1e-9)
        {
            $x = exp(-$lam);
            for ($j = 0; $j <= $J; $j++)
            {
                $w[$j] = $x;
                $x *= $lam / ($j + 1);
            }
            return self::trimWeights($w);
        }
        // the number of shots n = lam / p is a real number: mix the two integers around it, same mean
        $n = $lam / $p;
        $n0 = floor($n);
        $fr = $n - $n0;
        if ($fr > 1 - 1e-9)
        {
            $n0++;
            $fr = 0.0;
        }
        elseif ($fr < 1e-9)
            $fr = 0.0;
        foreach (array(array($n0, 1 - $fr), array($n0 + 1, $fr)) as $nw)
        {
            list($nn, $wt) = $nw;
            if ($wt <= 0)
                continue;
            if ($p >= 1)
            {
                if ($nn <= $J)
                    $w[(int)$nn] += $wt;
                continue;
            }
            $x = exp($nn * log1p(-$p));
            $r = $p / (1 - $p);
            for ($j = 0; $j <= $J && $j <= $nn; $j++)
            {
                $w[$j] += $wt * $x;
                $x *= ($nn - $j) / ($j + 1) * $r;
            }
        }
        return self::trimWeights($w);
    }

    /**
     * ShipType::trimWeights()
     * Zero the hit counts that carry almost no probability: they cost a deposit each and change nothing.
     * @param array $w
     * @return array
     */
    private static function trimWeights(array $w)
    {
        foreach ($w as $j => $x)
            if ($x < 1e-12)
                $w[$j] = 0.0;
        return $w;
    }

    /**
     * ShipType::histJointState()
     * One pass for a type hit by bolts and drizzle, or by both bolt classes (histJoint()). The bolts of each class
     * keep their own count per ship (hitWeights()); the drizzle is a flow whose total is taken hit by hit under 2 hits
     * per ship, else at its mean and mean -+ 1.73 standard deviations (same mean and variance). The explosion tests
     * that the effective bolts lose join the flow.
     * @param array $state : array([level => share], [level => mean hull], [level => hull variance])
     * @param array $cls : histResolve() classes, [class => array(mean hits per ship, damage of one hit in hulls, extra tests)]
     * @param int $N
     * @param float $H
     * @param float $p : 1 / number of units the shots are spread over (0 if unknown)
     * @param float $s : full shield of one ship, in hulls
     * @param float &$abs : increased by the mean damage absorbed by one ship's shield, in hulls
     * @return array|null the new state, not normalised; null when a bolt class has more than HIST_LAMBDA_EXACT bolts per ship
     */
    private function histJointState(array $state, array $cls, $N, $H, $p, $s, &$abs)
    {
        $bolts = array();
        $extras = 0.0;
        foreach (array(1, 2) as $c)
        {
            if (!isset($cls[$c]))
                continue;
            $wb = self::hitWeights($cls[$c][0], $p);
            if ($wb === null)
                return null;
            $bolts[] = array($cls[$c][1], $wb);
            $extras += $cls[$c][2];
        }
        $Zq = array(); // drizzle cases: array(explosion tests, damage in hulls, probability)
        if (!isset($cls[0]))
            $Zq[] = array($extras, 0.0, 1.0);
        else
        {
            $nz = $this->accN[0] / $N;
            $mu = $this->accP[0] / ($N * $H);
            // the drizzle total is taken hit by hit (same law as histTransit()): a ship goes under 70 % only in the tail
            // of the law when the mean lands just above it, which a few points of the law miss
            if ($nz <= HIST_LAMBDA_EXACT)
            {
                $dz = $mu / $nz;
                foreach (self::hitWeights($nz, $p) as $j => $wj)
                    if ($wj >= HIST_JTRIM)
                        $Zq[] = array($j + $extras, $j * $dz, $wj);
            }
            else
            {
                $sdz = sqrt(max(0.0, $this->accQ[0] / ($N * $H * $H) * (1 - min(1.0, $p))));
                foreach (self::normalPoints() as $zz)
                {
                    $Zt = max(0.0, $mu + $zz[0] * $sdz);
                    $Zq[] = array($nz * $Zt / $mu + $extras, $Zt, $zz[1]);
                }
            }
        }
        list($pm, $px) = self::histParticles($state);
        if (count($pm) > HIST_PMAX)
        {
            // many hull levels in use: one point per level, at its mean hull
            $pm = array();
            $px = array();
            foreach ($state[0] as $b => $m)
            {
                $pm[] = $m;
                $px[] = $state[1][$b];
            }
        }
        list($a0, $a1, $a2) = self::histJoint($pm, $px, $Zq, $bolts, $s, $abs);
        return self::histState($a0, $a1, $a2);
    }

    /**
     * ShipType::flowLog()
     * Log of the chance to survive the tests of a stretch of drizzle that takes the hull from $top down to $bot. Each
     * test follows its own hit, so it sees the hull half a hit lower than the steady flow at that moment; only tests
     * under 70 % hull can explode the ship.
     * @param float $rate : tests per hull lost
     * @param float $top : hull at the start of the stretch, as a share of full hull
     * @param float $bot : hull at its end
     * @param float $dl : half the damage of one test, in hulls
     * @return float
     */
    private static function flowLog($rate, $top, $bot, $dl)
    {
        $T = 1 - MIN_PROB_TO_EXPLODE - 1e-9;
        $a = min($T, $top - $dl);
        $b = max(1e-12, $bot - $dl);
        if ($a <= $b)
            return 0.0;
        return $rate * ($a * log($a) - $a - $b * log($b) + $b);
    }

    /**
     * ShipType::histJoint()
     * Every hull point walks the round once for each number of bolts it can receive: the bolts land at even places in
     * the round (a single bolt early, in the middle or late: 1/6, 1/2, 5/6), the drizzle runs between them as a steady
     * flow of damage and of explosion tests, and the ship's own shield is followed through the whole round, so no mean
     * shield is needed. Under 70 % hull, the tests of the flow use the integral of ln(hull).
     * The damage received along the round does not depend on the hull, so each case (drizzle total, bolt counts) is
     * laid out once, and the hull lost by a ship that survives it is known before any walk. With the hull points
     * sorted, the points destroyed (hull lost >= hull), those that never go under 70 % (no test can explode them) and
     * those to walk are three ranges; a case whose damage all stays on the shield keeps every hull and takes one test
     * per hit. Only the middle range is walked, in log space: no bolt is a closed form, the three places of a single
     * bolt share one pass (they end on the same hull), more bolts take the step by step walk.
     * @param array $pm : shares of the hull points
     * @param array $px : their hulls, as a share of full hull
     * @param array $Zq : drizzle cases, list of array(explosion tests, damage in hulls, probability)
     * @param array $bolts : one or two classes, list of array(damage of one bolt in hulls, [bolts => probability])
     * @param float $s : full shield of one ship, in hulls
     * @param float &$abs : increased by the mean damage absorbed by one ship's shield, in hulls
     * @return array array([level => mass], [level => mass x hull], [level => mass x hull^2])
     */
    private static function histJoint(array $pm, array $px, array $Zq, array $bolts, $s, &$abs)
    {
        $B = HIST_BINS;
        $T = 1 - MIN_PROB_TO_EXPLODE - 1e-9;
        $LMIN = log(1e-12);
        // bolt cases: probability, number of bolts, places in the round (a single bolt: its three places), damages
        $d1 = $bolts[0][0];
        $w1 = $bolts[0][1];
        $d2 = isset($bolts[1]) ? $bolts[1][0] : 0.0;
        $w2 = isset($bolts[1]) ? $bolts[1][1] : array(1.0);
        $cases = array();
        $cw = array();
        foreach ($w1 as $j1 => $x1)
        {
            if ($x1 < HIST_JTRIM)
                continue;
            foreach ($w2 as $j2 => $x2)
            {
                $w = $x1 * $x2;
                if ($x2 < HIST_JTRIM || $w < HIST_JTRIM)
                    continue;
                if ($j1 + $j2 == 1)
                    $cases[] = array($w, 1, array(1 / 6, 0.5, 5 / 6), array($j1 ? $d1 : $d2));
                else
                {
                    list($et, $ed) = self::boltPlaces($j1, $j2, $d1, $d2);
                    $cases[] = array($w, $j1 + $j2, $et, $ed);
                }
                $cw[] = $j1 * $d1 + $j2 * $d2;
            }
        }
        asort($cw);
        $cB = array();      // total bolt damage, sorted
        $PW = array(0.0);   // running sums of probability and probability x total damage
        $PB = array(0.0);
        $ord = array();
        foreach ($cw as $i => $tot)
        {
            $k = count($cB);
            $cB[] = $tot;
            $ord[] = $cases[$i];
            $PW[] = $PW[$k] + $cases[$i][0];
            $PB[] = $PB[$k] + $cases[$i][0] * $tot;
        }
        $nc = count($cB);
        // the trimmed cases are given back to the cases kept (else those ships would count as destroyed)
        $tz = 0.0;
        foreach ($Zq as $zq)
            $tz += $zq[2];
        $tw = $PW[$nc];
        $norm = ($tw > 0 && $tz > 0) ? 1 / ($tw * $tz) : 1.0;
        // the shield absorbs the damage of the round up to the shield, whatever the hull
        $mt = array_sum($pm);
        foreach ($Zq as $zq)
        {
            $kA = self::firstAbove($cB, $s - $zq[1], false);
            $abs += $mt * $norm * $zq[2] * ($PB[$kA] + $zq[1] * $PW[$kA] + $s * ($tw - $PW[$kA]));
        }
        array_multisort($px, SORT_ASC, SORT_NUMERIC, $pm);
        $np = count($px);
        $lpx = array(); // log of each hull, for the walks that start under 70 %
        foreach ($px as $i => $f)
            $lpx[$i] = $f < $T ? log($f) : 0.0;
        // cost cap: above HIST_WALKS (hull points x drizzle cases x bolt cases), neighbouring walks that each carry less
        // than HIST_WALK_MIN of the type's ships are walked once, at their mean hull (within 6 levels, never across
        // 70 %). The heavy points are always walked one by one
        $light = (HIST_WALKS > 0 && $np * count($Zq) * $nc > HIST_WALKS) ? HIST_WALK_MIN * $mt : 0.0;
        $span = 6.0 / $B;
        // shares sorted: w x share grows with share, so the points walked one by one are those from a rank on, and the
        // walk list of a range only depends on the range and that rank (kept in $groups)
        $pms = $pm;
        sort($pms);
        $groups = array();
        // a group of light points starting at $g ends before $gEnd[$g] (more than 6 levels away, or across 70 %); its
        // running sums of share and share x hull, in walk order, sit from $gOff[$g] in $gSm and $gSf (made when needed)
        $gEnd = array();
        $gOff = array();
        $gSm = array();
        $gSf = array();
        $gF1 = array();
        $gL1 = array();
        $a0 = array();
        $a1 = array();
        $a2 = array();
        foreach ($Zq as $zq)
        {
            list($n, $Z, $wz) = $zq;
            $rate = $Z > 0 ? $n / $Z : 0.0; // tests of the flow per hull lost
            $dl = $n > 0 ? 0.5 * $Z / $n : 0.0; // half the damage of one test: each test follows its own hit
            $nwz = $norm * $wz;
            // cases are sorted by damage: the cut points below only move up, so they are found by a forward scan
            $iD = 0;
            $jT = 0;
            foreach ($ord as $k => $cs)
            {
                list($w, $ne, $et, $ed) = $cs;
                $w *= $nwz;
                $L = $Z + $cB[$k] - $s; // hull lost by a ship that survives the round
                if ($L <= 0)
                {
                    // all the damage stays on the shield: every hull is kept, each hit is a test at it
                    $nt = $n + $ne;
                    for ($i = 0; $i < $np; $i++)
                    {
                        $f = $px[$i];
                        $mj = $w * $pm[$i];
                        if ($f < $T)
                            $mj *= pow($f, $nt);
                        $b = (int)($f * $B);
                        if (isset($a0[$b]))
                        {
                            $a0[$b] += $mj;
                            $a1[$b] += $mj * $f;
                            $a2[$b] += $mj * $f * $f;
                        }
                        else
                        {
                            $a0[$b] = $mj;
                            $a1[$b] = $mj * $f;
                            $a2[$b] = $mj * $f * $f;
                        }
                    }
                    continue;
                }
                // points before $iD are destroyed (hull left under a billionth), points from $iT on end at 70 % or more
                $xD = $L + 1e-9;
                while ($iD < $np && !($px[$iD] > $xD))
                    $iD++;
                // every point destroyed: so are they in the next cases, which bring more damage
                if ($iD >= $np)
                    break;
                $xT = $L + $T;
                while ($jT < $np && !($px[$jT] > $xT || $px[$jT] == $xT))
                    $jT++;
                $iT = max($iD, $jT);
                for ($i = $iT; $i < $np; $i++)
                {
                    $x = $px[$i] - $L;
                    $mj = $w * $pm[$i];
                    $b = (int)($x * $B);
                    if (isset($a0[$b]))
                    {
                        $a0[$b] += $mj;
                        $a1[$b] += $mj * $x;
                        $a2[$b] += $mj * $x * $x;
                    }
                    else
                    {
                        $a0[$b] = $mj;
                        $a1[$b] = $mj * $x;
                        $a2[$b] = $mj * $x * $x;
                    }
                }
                if ($iT <= $iD)
                    continue;
                // the round, laid out once: per stretch of drizzle, the damage received at its end, its tests, those
                // that do not wear the hull (all while the flow lands on the shield, or brings no damage), then the
                // damage received after the bolt that ends it. A single bolt has one layout per place.
                $lays = array();
                foreach ($ne == 1 ? $et : array(0.0) as $tau)
                {
                    $sc = array();
                    $sn = array();
                    $so = array();
                    $sb = array();
                    $c = 0.0;
                    $t0 = 0.0;
                    for ($e = 0; $e <= $ne; $e++)
                    {
                        $t1 = $e < $ne ? ($ne == 1 ? $tau : $et[$e]) : 1.0;
                        $dz = $Z * ($t1 - $t0);
                        $dn = $n * ($t1 - $t0);
                        $t0 = $t1;
                        $c1 = $c + $dz;
                        $sn[] = $dn;
                        $so[] = ($c1 <= $s || $dz <= 0) ? $dn : ($c >= $s ? 0.0 : $dn * ($s - $c) / $dz);
                        $sc[] = $c1;
                        $c = $c1;
                        if ($e < $ne)
                        {
                            $c += $ed[$e];
                            $sb[] = $c;
                        }
                    }
                    $lays[] = array($sc, $sn, $so, $sb);
                }
                list($sc, $sn, $so, $sb) = $lays[0];
                $nl = count($lays);
                // the points to walk: share, hull, log of hull; light neighbours as one point
                $lo = 0;
                $hi = $np;
                while ($lo < $hi)
                {
                    $mid = ($lo + $hi) >> 1;
                    if ($w * $pms[$mid] >= $light)
                        $hi = $mid;
                    else
                        $lo = $mid + 1;
                }
                $gk = ($iD * ($np + 1) + $iT) * ($np + 1) + $lo;
                if (isset($groups[$gk]))
                    list($wm, $wf, $wl) = $groups[$gk];
                else
                {
                    $wm = array();
                    $wf = array();
                    $wl = array();
                    $thr = $lo < $np ? $pms[$lo] : INF; // walked one by one from this share on
                    $i = $iD;
                    while ($i < $iT)
                    {
                        if ($pm[$i] >= $thr)
                        {
                            $wm[] = $pm[$i];
                            $wf[] = $px[$i];
                            $wl[] = $lpx[$i];
                            $i++;
                            continue;
                        }
                        // light points from $i: one group, up to its end, a heavy point or $iT
                        if (!isset($gEnd[$i]))
                        {
                            $g0 = $px[$i];
                            $gOff[$i] = count($gSm);
                            $gm = 0.0;
                            $gf = 0.0;
                            for ($j = $i; $j < $np; $j++)
                            {
                                $f = $px[$j];
                                if ($j > $i && ($f - $g0 > $span || ($f < $T) != ($g0 < $T)))
                                    break;
                                $gm += $pm[$j];
                                $gf += $pm[$j] * $f;
                                $gSm[] = $gm;
                                $gSf[] = $gf;
                            }
                            $gEnd[$i] = $j;
                        }
                        $end = min($gEnd[$i], $iT);
                        for ($j = $i + 1; $j < $end && $pm[$j] < $thr; $j++);
                        $gi = $gOff[$i] + $j - $i - 1;
                        if (!isset($gF1[$gi]))
                        {
                            $f1 = $gSf[$gi] / $gSm[$gi];
                            $gF1[$gi] = $f1;
                            $gL1[$gi] = $f1 < $T ? log($f1) : 0.0;
                        }
                        $wm[] = $gSm[$gi];
                        $wf[] = $gF1[$gi];
                        $wl[] = $gL1[$gi];
                        $i = $j;
                    }
                    $groups[$gk] = array($wm, $wf, $wl);
                }
                if ($ne == 1)
                {
                    // one bolt, three places: the layout values read once
                    $Ysd = array(); // damage past the shield at the end of the first stretch (null if none)
                    $Ysn0 = array();
                    $Yso0 = array();
                    $Ysbd = array(); // damage past the shield after the bolt (null if none)
                    $Ysn1 = array();
                    $Yso1 = array();
                    foreach ($lays as $ly)
                    {
                        $Ysd[] = $ly[0][0] > $s ? $ly[0][0] - $s : null;
                        $Ysn0[] = $ly[1][0];
                        $Yso0[] = $ly[2][0];
                        $Ysbd[] = $ly[3][0] > $s ? $ly[3][0] - $s : null;
                        $Ysn1[] = $ly[1][1];
                        $Yso1[] = $ly[2][1];
                    }
                }
                foreach ($wf as $i => $f)
                {
                    $x = $f - $L;   // hull at the end of the round, under 70 % here
                    $q = 0.0;       // chance to survive every test of the round
                    if ($ne == 0)
                    {
                        // no bolt: one stretch of drizzle (n > 0 here, since the case brings damage)
                        $fa = min($T, $f - $dl);
                        $fb = max(1e-12, $x - $dl);
                        $fl = $fa <= $fb ? 0.0 : $rate * ($fa * log($fa) - $fa - $fb * log($fb) + $fb);
                        if ($f < $T)
                        {
                            $lh = $wl[$i];
                            $lq = $so[0] * $lh + $fl;
                        }
                        else
                            $lq = $fl;
                        if ($lq >= $LMIN)
                            $q = exp($lq);
                    }
                    elseif ($ne == 1)
                    {
                        // one bolt at each of its places: drizzle, the bolt, drizzle to the end of the round
                        $lh0 = $f < $T ? $wl[$i] : null;
                        $fa0 = min($T, $f - $dl); // the first stretch starts at $f
                        $ga0 = null;
                        for ($l = 0; $l < $nl; $l++)
                        {
                            $h = $f;
                            $lh = $lh0; // log of $h, when known
                            $lq = 0.0;
                            if ($Ysn0[$l] > 0)
                            {
                                $h1 = $Ysd[$l] !== null ? $f - $Ysd[$l] : $f;
                                if ($h1 < $T)
                                {
                                    if ($h < $T)
                                        $lq = $Yso0[$l] * $lh;
                                    if ($h1 < $h)
                                    {
                                        $fb = max(1e-12, $h1 - $dl);
                                        if ($fa0 <= $fb)
                                            $lq += 0.0;
                                        else
                                        {
                                            if ($ga0 === null)
                                                $ga0 = $fa0 * log($fa0) - $fa0;
                                            $lq += $rate * ($ga0 - $fb * log($fb) + $fb);
                                        }
                                        $lh = log($h1);
                                        $h = $h1;
                                    }
                                }
                                else
                                    $h = $h1;
                            }
                            if ($Ysbd[$l] !== null)
                            {
                                $h = $f - $Ysbd[$l];
                                $lh = null;
                            }
                            if ($h < $T)
                            {
                                if ($lh === null)
                                    $lh = log($h);
                                $lq += $lh;
                            }
                            if ($Ysn1[$l] > 0)
                            {
                                if ($h < $T)
                                {
                                    if ($lh === null)
                                        $lh = log($h);
                                    $lq += $Yso1[$l] * $lh;
                                }
                                if ($x < $h)
                                {
                                    $fa = min($T, $h - $dl);
                                    $fb = max(1e-12, $x - $dl);
                                    $lq += $fa <= $fb ? 0.0 : $rate * ($fa * log($fa) - $fa - $fb * log($fb) + $fb);
                                }
                            }
                            if ($lq >= $LMIN)
                                $q += exp($lq);
                        }
                        $q /= $nl;
                    }
                    else
                    {
                        $h = $f;
                        $lh = $f < $T ? $wl[$i] : null;
                        $lq = 0.0;  // log of the chance to survive every test so far
                        $e = 0;
                        if ($f >= $T)
                        {
                            // no test can explode the ship while the damage received stays under s + f - 70 %: start
                            // at the stretch whose bolt passes it
                            $top = $s + $f - $T;
                            while ($e < $ne && $sb[$e] <= $top)
                                $e++;
                            if ($e > 0 && $sb[$e - 1] > $s)
                                $h = $f - ($sb[$e - 1] - $s);
                        }
                        for (; $e <= $ne; $e++)
                        {
                            if ($sn[$e] > 0)
                            {
                                $h1 = $sc[$e] > $s ? $f - ($sc[$e] - $s) : $f;
                                if ($h1 < $T)
                                {
                                    if ($h < $T)
                                    {
                                        if ($lh === null)
                                            $lh = log($h);
                                        $lq += $so[$e] * $lh;
                                    }
                                    if ($h1 < $h)
                                    {
                                        $fa = min($T, $h - $dl);
                                        $fb = max(1e-12, $h1 - $dl);
                                        $lq += $fa <= $fb ? 0.0 : $rate * ($fa * log($fa) - $fa - $fb * log($fb) + $fb);
                                        $lh = log($h1);
                                        $h = $h1;
                                    }
                                }
                                elseif ($h1 < $h)
                                {
                                    $h = $h1;
                                    $lh = null;
                                }
                            }
                            if ($e < $ne)
                            {
                                if ($sb[$e] > $s)
                                {
                                    $h = $f - ($sb[$e] - $s);
                                    $lh = null;
                                }
                                if ($h < $T)
                                {
                                    if ($lh === null)
                                        $lh = log($h);
                                    $lq += $lh;
                                    if ($lq < $LMIN)
                                        break;
                                }
                            }
                        }
                        if ($lq >= $LMIN)
                            $q = exp($lq);
                    }
                    if ($q <= 0)
                        continue;
                    $mj = $w * $wm[$i] * $q;
                    $b = (int)($x * $B);
                    if (isset($a0[$b]))
                    {
                        $a0[$b] += $mj;
                        $a1[$b] += $mj * $x;
                        $a2[$b] += $mj * $x * $x;
                    }
                    else
                    {
                        $a0[$b] = $mj;
                        $a1[$b] = $mj * $x;
                        $a2[$b] = $mj * $x * $x;
                    }
                }
            }
        }
        return array($a0, $a1, $a2);
    }

    /**
     * ShipType::boltPlaces()
     * Places in the round ([0, 1]) of $j1 light and $j2 heavy bolts, each class spread evenly, light first on a tie,
     * with the damage of each. The places only depend on the counts and are kept.
     * @param int $j1
     * @param int $j2
     * @param float $d1 : damage of a light bolt
     * @param float $d2 : damage of a heavy bolt
     * @return array array(list of places, list of damages)
     */
    private static function boltPlaces($j1, $j2, $d1, $d2)
    {
        static $places = array();
        $key = $j1 . '|' . $j2;
        if (!isset($places[$key]))
        {
            $t = array();
            $heavy = array();
            $i1 = 1;
            $i2 = 1;
            while ($i1 <= $j1 || $i2 <= $j2)
            {
                $x1 = $i1 <= $j1 ? $i1 / ($j1 + 1) : 2.0;
                $x2 = $i2 <= $j2 ? $i2 / ($j2 + 1) + 1e-9 : 2.0;
                if ($x1 < $x2)
                {
                    $t[] = $x1;
                    $heavy[] = false;
                    $i1++;
                }
                else
                {
                    $t[] = $x2;
                    $heavy[] = true;
                    $i2++;
                }
            }
            $places[$key] = array($t, $heavy);
        }
        $d = array();
        foreach ($places[$key][1] as $x)
            $d[] = $x ? $d2 : $d1;
        return array($places[$key][0], $d);
    }

    /**
     * ShipType::histParticles()
     * Hull values that stand for a histogram state: each level is replayed as two points, mean -+ standard
     * deviation with half its mass each, which keeps the mean and spread of its hulls; one point when the spread is
     * negligible (a lone ship, or ships hit the same way).
     * @param array $state : array([level => share], [level => mean hull], [level => hull variance])
     * @return array array(list of shares, list of hulls)
     */
    private static function histParticles(array $state)
    {
        list($mass, $mean, $var) = $state;
        $pm = array();
        $px = array();
        $minVar = 0.01 / (HIST_BINS * HIST_BINS); // spread under a tenth of a level
        foreach ($mass as $b => $m)
        {
            if ($var[$b] <= $minVar)
            {
                $pm[] = $m;
                $px[] = $mean[$b];
                continue;
            }
            $sd = sqrt($var[$b]);
            $pm[] = $m / 2;
            $px[] = max(1e-12, $mean[$b] - $sd);
            $pm[] = $m / 2;
            $px[] = min(1.0, $mean[$b] + $sd);
        }
        return array($pm, $px);
    }

    /**
     * ShipType::histTransit()
     * Apply one class of shots to a set of hull values. Every value walks the hit counts of $w (or HIST_QUAD hit counts
     * when $w is null) and is added, multiplied by its chance to survive every explosion test, to the level of the
     * hull it reaches. Each level keeps the mass, mean and variance of its hulls: no spread is invented, so ships
     * just above 70 % are not pushed under it. What is not added has exploded.
     * @param array $parts : histParticles()
     * @param array|null $w : hitWeights()
     * @param float $lam : mean hits per ship
     * @param float $p : 1 / number of units the shots are spread over (0 if unknown)
     * @param float $d : damage of one hit, in full hulls
     * @param float $s : shield left on each ship, in full hulls
     * @param float $extra : explosion tests without damage per ship, spread evenly between the hits
     * @param float &$abs : increased by the mean damage absorbed by one ship's shield, in full hulls
     * @return array the new state (see histParticles()), not normalised
     */
    private static function histTransit(array $parts, $w, $lam, $p, $d, $s, $extra, &$abs)
    {
        $B = HIST_BINS;
        $T = 1 - MIN_PROB_TO_EXPLODE - 1e-9;
        list($pm, $px) = $parts;
        $a0 = array(); // per level: mass
        $a1 = array(); // mass x hull
        $a2 = array(); // mass x hull^2
        if ($w !== null)
        {
            $J = count($w) - 1;
            for ($j = 0; $j <= $J; $j++)
                $abs += $w[$j] * min($j * $d, $s);
            foreach ($pm as $i => $m)
            {
                $f = $px[$i];
                $q = 1.0;                   // chance to survive every explosion test so far
                $g = ($f < $T) ? $f : 1.0;  // sum over the gaps between hits of the chance to survive one test there
                $x = $f;
                for ($j = 0; $j <= $J; $j++)
                {
                    if ($j > 0)
                    {
                        $dmg = $j * $d - $s;
                        if ($dmg > 0)
                        {
                            $x = $f - $dmg;
                            if ($x <= 1e-12)
                                break;
                        }
                        if ($x < $T)
                        {
                            $q *= $x;
                            if ($q < 1e-12)
                                break;
                            $g += $x;
                        }
                        else
                            $g += 1.0;
                    }
                    if ($w[$j] <= 0)
                        continue;
                    $mj = $m * $w[$j] * $q;
                    if ($extra > 0 && $g < $j + 1)
                        $mj *= exp(-$extra * (1 - $g / ($j + 1)));
                    $k = (int)($x * $B);
                    if ($k > $B)
                        $k = $B;
                    if (isset($a0[$k]))
                    {
                        $a0[$k] += $mj;
                        $a1[$k] += $mj * $x;
                        $a2[$k] += $mj * $x * $x;
                    }
                    else
                    {
                        $a0[$k] = $mj;
                        $a1[$k] = $mj * $x;
                        $a2[$k] = $mj * $x * $x;
                    }
                }
            }
            return self::histState($a0, $a1, $a2);
        }
        // many hits per ship: HIST_QUAD hit counts with the same mean and variance stand for the whole law. Twelve
        // equal-weight points of the normal law: with three, when the mean lands just above 70 % hull, two thirds of
        // the ships never rolled a test
        $sd = sqrt($lam * (1 - min(1.0, $p)));
        $hps = array();
        foreach (self::normalPoints() as $zz)
            $hps[] = array($lam + $zz[0] * $sd, $zz[1]);
        foreach ($hps as $hp)
        {
            list($j, $wj) = $hp;
            $abs += $wj * min($j * $d, $s);
            // hits fully absorbed by the shield, and hits that reach the hull. $j is not a whole number: when all
            // its damage stays under the shield, every hit is absorbed (else the hull would come out above $f)
            $j0 = ($j * $d <= $s) ? $j : floor($s / $d);
            $n = $j - $j0;
            foreach ($pm as $i => $m)
            {
                $f = $px[$i];
                $q = ($f < $T) ? pow($f, $j0) : 1.0;
                $g = ($j0 + 1) * (($f < $T) ? $f : 1.0);
                $x = $f;
                if ($n > 0)
                {
                    $first = $f - (($j0 + 1) * $d - $s); // hull after the first hit that gets through
                    $x = $first - ($n - 1) * $d;
                    if ($x <= 1e-12)
                        continue;
                    if ($n <= 64)
                    {
                        for ($k = 0, $h = $first; $k < $n; $k++, $h -= $d)
                        {
                            if ($h < $T)
                            {
                                $q *= $h;
                                $g += $h;
                            }
                            else
                                $g += 1.0;
                        }
                    }
                    else
                    {
                        // product of the hulls under the threshold, through the integral of ln(h)
                        $top = min($first, $T);
                        $above = ($first >= $T) ? min($n, floor(($first - $T) / $d) + 1) : 0;
                        $g += $above + ($n - $above) * ($top + $x) / 2;
                        if ($top > $x)
                        {
                            $lo = max(1e-12, $x - $d / 2);
                            $hi = $top + $d / 2;
                            $q *= exp((($hi * log($hi) - $hi) - ($lo * log($lo) - $lo)) / $d);
                        }
                        elseif ($x < $T)
                            $q *= $x;
                    }
                }
                if ($extra > 0 && $g < $j + 1)
                    $q *= exp(-$extra * (1 - $g / ($j + 1)));
                if ($q < 1e-12)
                    continue;
                $mj = $m * $wj * $q;
                $k = min($B, (int)($x * $B));
                $a0[$k] = ($a0[$k] ?? 0.0) + $mj;
                $a1[$k] = ($a1[$k] ?? 0.0) + $mj * $x;
                $a2[$k] = ($a2[$k] ?? 0.0) + $mj * $x * $x;
            }
        }
        return self::histState($a0, $a1, $a2);
    }

    /**
     * ShipType::histState()
     * Turn the per-level sums of histTransit() into a state array([level => share], [level => mean hull],
     * [level => hull variance]).
     * @param array $a0 : mass
     * @param array $a1 : mass x hull
     * @param array $a2 : mass x hull^2
     * @return array
     */
    private static function histState(array $a0, array $a1, array $a2)
    {
        $mean = array();
        $var = array();
        foreach ($a0 as $k => $m)
        {
            if ($m > 0)
            {
                $mean[$k] = $a1[$k] / $m;
                $var[$k] = max(0.0, $a2[$k] / $m - $mean[$k] * $mean[$k]);
            }
            else
            {
                $mean[$k] = $k / HIST_BINS;
                $var[$k] = 0.0;
            }
        }
        return array($a0, $mean, $var);
    }

    /**
     * ShipType::getUserRow()
     * The users row of a player, read once per battle (see Battle::__construct()).
     * @param int $idPlayer
     * @return array|null
     */
    public static function getUserRow($idPlayer)
    {
        if (!array_key_exists($idPlayer, self::$userRows))
        {
            self::$userQueries++;
            $sql = 'SELECT npc_class_pirate FROM %%USERS%% WHERE id = :userId;';
            self::$userRows[$idPlayer] = Database::get()->selectSingle($sql, array(':userId' => $idPlayer));
        }
        return self::$userRows[$idPlayer];
    }

    /**
     * ShipType::getPlayerRow()
     * The users row behind a player of the battle, for its class repair, whatever its id. Null for a simulated
     * player (battle simulator, Player::isSimulated(): no database identity), an NPC without account (id 0) or an id
     * without a row; none of these is looked up but the last.
     * @param Player $player
     * @return array|null
     */
    public static function getPlayerRow(Player $player)
    {
        if ($player->isSimulated() || $player->getId() <= 0)
            return null;
        $row = self::getUserRow($player->getId());
        return is_array($row) ? $row : null;
    }

    /**
     * ShipType::clearUserRows()
     * Forget the users rows read for the previous battle.
     * @return void
     */
    public static function clearUserRows()
    {
        self::$userRows = array();
    }

    /**
     * ShipType::resetAcc()
     * Clear the shots received this round.
     * @return void
     */
    private function resetAcc()
    {
        $this->accN = array(0, 0, 0);
        $this->accP = array(0.0, 0.0, 0.0);
        $this->accQ = array(0.0, 0.0, 0.0);
        $this->accPool = 0;
        $this->accMemo = null;
        $this->accHits = null;
        $this->accIndexed = false;
    }

    /**
     * ShipType::getHullHistogram()
     * Histogram engine state, for reports and tests: [level => share of ships], level b = hull at b / HIST_BINS.
     * @return array
     */
    public function getHullHistogram()
    {
        return $this->hist === null ? array(HIST_BINS => 1.0) : $this->hist;
    }

    /**
     * ShipType::getRoundLoad()
     * Shots received so far this round, for tests: array(pool, [drizzle, light, heavy] shots, damage sums, damage^2 sums).
     * @return array
     */
    public function getRoundLoad()
    {
        return array($this->accPool, $this->accN, $this->accP, $this->accQ);
    }


    /**
     * ShipType::repairShields()
     * Repair all shields.
     * @return void
     */
    public function repairShields()
    {
        $this->currentShield = $this->fullShield;
    }


    /**
     * ShipType::__toString()
     * 
     * @return null
     */
    public function __toString()
    {
        $return = parent::__toString();
        //$return .= "hull:" . $this->hull . "<br>Shield:" . $this->shield . "<br>CurrentLife:" . $this->currentLife . "<br>CurrentShield:" . $this->currentShield;
        return $return;
    }


    /**
     * ShipType::isShieldDisabled()
     * Return true if the current shield of each ships are almost zero.
     * @return boolean
     */
    public function isShieldDisabled()
    {
        return $this->currentShield / $this->getCount() < 0.01;
    }


    /**
     * ShipType::cloneMe()
     * 
     * @return ShipType
     */
    public function cloneMe()
    {
        $class = get_class($this);
        $tmp = new $class($this->getId(), $this->getCount(), $this->rf, $this->originalShield, $this->cost, $this->originalPower, $this->weapons_tech, $this->shields_tech, $this->armour_tech);
        $tmp->currentShield = $this->currentShield;
        $tmp->currentLife = $this->currentLife;
        $tmp->hist = $this->hist;
        $tmp->histMean = $this->histMean;
        $tmp->histVar = $this->histVar;
        $tmp->histId = $this->histId;
        $tmp->exactHull = $this->exactHull;
        return $tmp;
    }
}
