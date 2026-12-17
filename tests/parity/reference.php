<?php
declare(strict_types=1);
define('ROOT_PATH','/game/');
define('ROOT_UNI',1);
class Config {
    static function get($id) {
        global $job;
        return (object)[
            'Fleet_Cdr'=>$job['debris']['Ship'] ?? 30, 'Defs_Cdr'=>$job['debris']['Defense'] ?? 10,
            'moon_factor'=>$job['moon']['factor'] ?? 1, 'moon_chance'=>$job['moon']['cap'] ?? 20
        ];
    }
}
class Database {
    static function get() { return new self; }
    function select($sql) {
        return array_map(fn($id)=>['elementID'=>$id], $GLOBALS['job']['nodebris'] ?? []);
    }
    function selectSingle($sql,$p=[]) {
        return ['nodebris'=>in_array($p[':idShipType'] ?? null,$GLOBALS['job']['nodebris'] ?? []),
            'npc_class_pirate'=>$GLOBALS['pirates'][$p[':userId'] ?? 0] ?? 0, 'class_ability_lucky'=>0];
    }
}
extract(json_decode(file_get_contents(__DIR__.'/vars.json'),true,512,JSON_THROW_ON_ERROR));
$LNG=['tech'=>[]];
require_once ROOT_PATH.'includes/classes/CombatEngine.class.php';
CombatEngine::defineLevel(2);
require_once ROOT_PATH.'includes/classes/missions/functions/calculateAttack.php';

function counts($a,$d) {
    $out=[];
    foreach ([$a,$d] as $side) foreach ($side as $fleet) foreach ($fleet['unit'] as $n) $out[]=$n;
    return $out;
}

// Called by the read-only probe in the container's copy of the adapter.
function observeRound($report,$i,$a,$d) {
    updatePlayers($report->getResultAttackersFleetOnRound($i),$a);
    updatePlayers($report->getResultDefendersFleetOnRound($i),$d);
    $GLOBALS['before']=counts($a,$d);
}
function fleets(array $side, int $first): array {
    $out=[];
    foreach ($side as $idx=>[$id,[$w,$s,$a],$units]) {
        foreach ($units as $u=>$n) {
            if (!isset($GLOBALS['CombatCaps'][$u],$GLOBALS['pricelist'][$u]) ||
                !is_int($n) || $n<1) throw new Exception("Invalid stack $u x $n");
        }
        $options=$side[$idx][3] ?? $GLOBALS["job"]["players"][$id] ?? [];
        $GLOBALS["pirates"][$id]=$options["npc_class_pirate"] ?? 0;
        $out[$first++]=[
            'fleetDetail'=>[
                'fleet_start_galaxy'=>1,'fleet_start_system'=>1,'fleet_start_planet'=>1,'fleet_start_type'=>1,
                'fleet_end_galaxy'=>1,'fleet_end_system'=>1,'fleet_end_planet'=>2,'fleet_end_type'=>1,
                'fleet_resource_metal'=>0,'fleet_resource_crystal'=>0,'fleet_resource_deuterium'=>0],
            'player'=>['id'=>$id,'simulated'=>($options["simulated"] ?? true),'username'=>"bench $id",
                'military_tech'=>$w,'shield_tech'=>$s,'defence_tech'=>$a,'dm_attack'=>0,'dm_defensive'=>0,
                'factor'=>($options["factor"] ?? []) + ['Attack'=>0,'Defensive'=>0,'Shield'=>0]],
            'unit'=>$units];
    }
    return $out;
}

while (($line=fgets(STDIN))!==false) {
    if (!trim($line)) continue;
    $job=json_decode($line,true,512,JSON_THROW_ON_ERROR);
    $pirates=[];
    $aa=fleets($job['A'],1);
    $dd=fleets($job['D'],0);
    $target=$job['target'] ?? [];
    $config=Config::get(1);
    $key=serialize([$config,$job['nodebris'] ?? []]);
    if (($previous ?? null)!==$key) {
        echo json_encode(CombatEngine::simulatorData(),JSON_THROW_ON_ERROR),"\n";
        $previous=$key;
    }
    $n=(int)($argv[1] ?? 0) ?: (($job['family'] ?? '')==='MEGA' ? 8 : (array_sum(counts($aa,$dd))>100000 ? 16 : 64));
    $rows=[];
    for ($i=0;$i<$n;$i++) {
        $seed=($job['seed'] ?? $job['seed0'] ?? 1)+$i;
        $a=$aa;
        $d=$dd;
        $before=null;
        $r=calculateAttack($a,$d,$config->Fleet_Cdr,$config->Defs_Cdr,$seed);
        if (!$before || $r['seed']!==$seed) throw new Exception($job['tag']);
        $da=$r['debris']['attacker'];
        $ddf=$r['debris']['defender'];
        $eligible=empty($target['lair_tier']) && empty($target['id_luna']) && ($target['planet_type'] ?? 1)==1;
        $moon=$eligible ? min($config->moon_chance,round((array_sum($da)+array_sum($ddf))/100000*$config->moon_factor)) : 0;
        $rows[]=[$before,counts($a,$d),$r['won'],array_values($da),array_values($ddf),count($r['rw'])-1,$moon,array_values($r['unitLost'])];
    }
    // Preserve insertion order of numeric object keys across JSON.parse.
    foreach (['A','D'] as $side) foreach ($job[$side] as &$fleet) {
        $fleet[2]=array_map(null,array_keys($fleet[2]),array_values($fleet[2]));
    }
    unset($fleet);
    echo json_encode([$job,$rows],JSON_THROW_ON_ERROR),"\n";
}
