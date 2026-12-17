<?php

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
 * @version 21-3-2015
 * @link https://github.com/jstar88/opbe
 */

/*** System constants, do not edit! ***/
define('BATTLE_WIN', 1);
define('BATTLE_LOSE', -1);
define('BATTLE_DRAW', 0);
if (!defined('SHIELD_CELLS')) define('SHIELD_CELLS', 1000000); //how many cells a ship's shield should contain. Carefull to edit: more cells = better accuracy but less bounces in some cases.

/*** Battle constants, default as Ogame ***/
define('ROUNDS', 6); //how many rounds a battle have, no limits.
define('SHIELDS_TECH_INCREMENT_FACTOR', 0.1); //how much a level increase the shield, in percentage from 0 to 1.
define('ARMOUR_TECH_INCREMENT_FACTOR', 0.1); //how much a level increase the armour, in percentage from 0 to 1.
define('WEAPONS_TECH_INCREMENT_FACTOR', 0.1); //how much a level increase the weapon, in percentage from 0 to 1.
define('COST_TO_ARMOUR', 0.1); //how much cost equal the armour, from 0 to 1. 1 means the ships/defenses armour equal its cost.
define('MIN_PROB_TO_EXPLODE', 0.3); //minimum probability at one the ships/defenses can explode, from 0 to 1. 1 means that the ship/def can explode only when they lost all hp.
define('DEFENSE_REPAIR_PROB', 0.7); //probability to repair defenses. From 0 to 1, 1 means that defenses are always rebuilt.
define('SHIP_REPAIR_PROB', 0); //same as below but for ships.
define('USE_RF', true); // enable rapid fire

/*** Hull-state histogram engine ***/
// Every ship type keeps the share of its ships at each hull level, so ships take their own shield and hull damage
// and roll the explosion test after each hit, as in OGame, without per-ship state.
// hull levels per type. Each level keeps the mean and spread of its hulls, so ships just above 70 % hull are not
// pushed under it; 100 levels are measured more accurate than 40 (fine and threshold fights) for about +35 % CPU
if (!defined('HIST_BINS')) define('HIST_BINS', 100);
if (!defined('HIST_HEAVY')) define('HIST_HEAVY', 0.3); // a shot whose hull damage reaches this share of the hull is resolved in its own class
if (!defined('HIST_LAMBDA_EXACT')) define('HIST_LAMBDA_EXACT', 30); // up to this many hits per ship, every hit count is walked one by one
// small shots fired with big ones: each hit is an explosion test, also when the averaged damage would count fewer hits
if (!defined('HIST_EXTRA_ROLLS')) define('HIST_EXTRA_ROLLS', true);
if (!defined('HIST_RANDOM')) define('HIST_RANDOM', true); // false = exploded ships are the rounded expected number (tests only)
if (!defined('HIST_SMALL_STACK')) define('HIST_SMALL_STACK', 500); // stacks up to this size draw each ship (explosions, rapid fire) one by one
// shot sizes on one ship type: drizzle (each shot under this share of the hull), light bolts (up to a hull damage of
// HIST_HEAVY through a full shield) and heavy bolts. Types hit by bolts and drizzle resolve them in one pass (histJoint)
if (!defined('HIST_DRIZZLE')) define('HIST_DRIZZLE', 0.05);
// the two bolt classes are cut at the target's shield instead, when the shots are closer to their class average that
// way by this factor or more (1 = as soon as they are closer); 0 = always the HIST_HEAVY cut
if (!defined('HIST_BOLT_SPLIT')) define('HIST_BOLT_SPLIT', 1);
// when the usual cut and the shield cut leave all the bolts of a round in one class (two sizes of shots on the same side
// of the shield and of the HIST_HEAVY line), cut between the two sizes that are furthest apart from their class average
if (!defined('HIST_BOLT_GAPS')) define('HIST_BOLT_GAPS', true);
// small battles are played shot by shot when both sides have at most HIST_EXACT_UNITS units and each side fires at most
// HIST_EXACT_HITS shots in the round; 0 switches it off
if (!defined('HIST_EXACT_UNITS')) define('HIST_EXACT_UNITS', 500);
if (!defined('HIST_EXACT_HITS')) define('HIST_EXACT_HITS', 5000);
// in bigger battles, a stack of at most HIST_SMALL_STACK ships expecting at most this many hits takes them one by one
if (!defined('HIST_STACK_HITS')) define('HIST_STACK_HITS', 5000);
// above HIST_LAMBDA_EXACT hits per ship, the hit count is replayed at this many equal-weight points of its law (3 or 12)
if (!defined('HIST_QUAD')) define('HIST_QUAD', 12);
// one-pass walk: hull points replayed per type (one per level above this) and bolt counts kept (probability >= HIST_JTRIM)
if (!defined('HIST_PMAX')) define('HIST_PMAX', 40);
if (!defined('HIST_JTRIM')) define('HIST_JTRIM', 1e-3);
// one-pass walk cost cap per type and round (hull points x drizzle cases x bolt cases): above it, neighbouring walks
// that each carry less than HIST_WALK_MIN of the type's ships are walked once at their mean hull. HIST_WALKS 0 = no cap
if (!defined('HIST_WALKS')) define('HIST_WALKS', 1000);
if (!defined('HIST_WALK_MIN')) define('HIST_WALK_MIN', 1e-3);
// live rule (SHIELD_CELLS 1e6): no shot bounces. A test harness setting SHIELD_CELLS to 100 keeps the OGame bounce
if (!defined('HIST_NO_BOUNCE')) define('HIST_NO_BOUNCE', SHIELD_CELLS >= 1000000);

/*** Views and optimization options ***/
define('ONLY_FIRST_AND_LAST_ROUND', false); //This option is usefull to decrease RAM usage, but the battle report will not contain all rounds.

/*** After-battle constants, default as Ogame ***/
define('REPAIRED_DO_DEBRIS',false);
  
//Percentage of debris generated from destroyed ships. 
if (!defined('SHIP_DEBRIS_FACTOR')) {
    define('SHIP_DEBRIS_FACTOR', 0.5);
}

//Percentage of debris generated from destroyed defenses.  
if (!defined('DEFENSE_DEBRIS_FACTOR')) {
    define('DEFENSE_DEBRIS_FACTOR', 1.0);
}

define('POINT_UNIT', 1000); //Ogame point = 1000 resources.
define('MOON_MAX_HIGHT_TEMP_DIFFERENCE_FROM_PLANET', 30);
define('MOON_MAX_LOW_TEMP_DIFFERENCE_FROM_PLANET', 10);
define('DEFAULT_MOON_NAME', 'moon');

define('TIMEZONE','Europe/Vatican');