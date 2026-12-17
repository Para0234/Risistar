<?php

/**
 *  2Moons 
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.0
 * @link https://github.com/jkroepke/2Moons
 */

// Fields of a new colony by position, also shown by the colonisation preview of fleet step 2.
$planetFields	= array(
	1	=> array(115, 130),
	2	=> array(125, 140),
	3	=> array(140, 160),
	4	=> array(155, 180),
	5	=> array(175, 200),
	6	=> array(190, 215),
	7	=> array(205, 230),
	8	=> array(215, 245),
	9	=> array(205, 230),
	10	=> array(190, 215),
	11	=> array(175, 200),
	12	=> array(155, 180),
	13	=> array(140, 160),
	14	=> array(125, 140),
	15	=> array(115, 130),
);

// Highest temperature of a new colony by position, also shown by the production simulator.
$planetTemperatures	= array(
	1	=> array(220, 260),
	2	=> array(170, 210),
	3	=> array(120, 160),
	4	=> array(70, 110),
	5	=> array(60, 100),
	6	=> array(50, 90),
	7	=> array(40, 80),
	8	=> array(30, 70),
	9	=> array(20, 60),
	10	=> array(10, 50),
	11	=> array(0, 40),
	12	=> array(-10, 30),
	13	=> array(-50, -10),
	14	=> array(-90, -50),
	15	=> array(-130, -90),
);

$planetData	= array(
	1	=> array('temp' => mt_rand(...$planetTemperatures[1]),	'fields' => mt_rand(...$planetFields[1]),	'image' => array('trocken' => mt_rand(1, 10), 'wuesten' => mt_rand(1, 4))),
	2	=> array('temp' => mt_rand(...$planetTemperatures[2]),	'fields' => mt_rand(...$planetFields[2]),	'image' => array('trocken' => mt_rand(1, 10), 'wuesten' => mt_rand(1, 4))),
	3	=> array('temp' => mt_rand(...$planetTemperatures[3]),	'fields' => mt_rand(...$planetFields[3]),	'image' => array('trocken' => mt_rand(1, 10), 'wuesten' => mt_rand(1, 4))),
	4	=> array('temp' => mt_rand(...$planetTemperatures[4]),	'fields' => mt_rand(...$planetFields[4]),	'image' => array('dschjungel' => mt_rand(1, 10))),
	5	=> array('temp' => mt_rand(...$planetTemperatures[5]),	'fields' => mt_rand(...$planetFields[5]),	'image' => array('dschjungel' => mt_rand(1, 10))),
	6	=> array('temp' => mt_rand(...$planetTemperatures[6]),		'fields' => mt_rand(...$planetFields[6]),	'image' => array('dschjungel' => mt_rand(1, 10))),
	7	=> array('temp' => mt_rand(...$planetTemperatures[7]),		'fields' => mt_rand(...$planetFields[7]),	'image' => array('normaltemp' => mt_rand(1, 7))),
	8	=> array('temp' => mt_rand(...$planetTemperatures[8]),		'fields' => mt_rand(...$planetFields[8]),	'image' => array('normaltemp' => mt_rand(1, 7))),
	9	=> array('temp' => mt_rand(...$planetTemperatures[9]),		'fields' => mt_rand(...$planetFields[9]),	'image' => array('normaltemp' => mt_rand(1, 7), 'wasser' => mt_rand(1, 9))),
	10	=> array('temp' => mt_rand(...$planetTemperatures[10]),		'fields' => mt_rand(...$planetFields[10]),	'image' => array('normaltemp' => mt_rand(1, 7), 'wasser' => mt_rand(1, 9))),
	11	=> array('temp' => mt_rand(...$planetTemperatures[11]),		'fields' => mt_rand(...$planetFields[11]),	'image' => array('normaltemp' => mt_rand(1, 7), 'wasser' => mt_rand(1, 9))),
	12	=> array('temp' => mt_rand(...$planetTemperatures[12]),	'fields' => mt_rand(...$planetFields[12]),	'image' => array('normaltemp' => mt_rand(1, 7), 'wasser' => mt_rand(1, 9))),
	13	=> array('temp' => mt_rand(...$planetTemperatures[13]),	'fields' => mt_rand(...$planetFields[13]),	'image' => array('eis' => mt_rand(1, 10))),
	14	=> array('temp' => mt_rand(...$planetTemperatures[14]),	'fields' => mt_rand(...$planetFields[14]),	'image' => array('eis' => mt_rand(1, 10))),
	15	=> array('temp' => mt_rand(...$planetTemperatures[15]),	'fields' => mt_rand(...$planetFields[15]),	'image' => array('eis' => mt_rand(1, 10)))
);