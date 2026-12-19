{include file="overall_header.tpl"}
<center>
{if !empty($recallWarning)}<p role="alert" style="color:#ffad82">{$recallWarning|escape}</p>{/if}
<form action="" method="post">
<input type="hidden" name="token" value="{$adm_token}">
<input type="hidden" name="opt_save" value="1">
<table width="100%" cellpadding="2" cellspacing="2">
<tr>
	<th colspan="2">{$se_server_parameters}</th>
	<th colspan="1" width="34" aria-label="Informations"></th>
</tr><tr>
	<td>{$se_uni_name}</td>
	<td><input name="uni_name" value="{$uni_name}" type="text" maxlength="60"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_lang}</td>
	<td>{html_options name=lang options=$Selector.langs selected=$lang}</td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_general_speed}</td>
	<td><input name="game_speed" value="{$game_speed}" type="text" maxlength="5"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_normal_speed}"></td>
</tr><tr>
	<td>{$se_fleet_speed}</td>
	<td><input name="fleet_speed" value="{$fleet_speed}" type="text" maxlength="5"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_normal_speed_fleet}"></td>
</tr><tr>
	<td>{$se_resources_producion_speed}</td>
	<td><input name="resource_multiplier" value="{$resource_multiplier}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_normal_speed_resoruces}"></td>
</tr><tr>
	<td>Capacité de stockage</td>
	<td><input name="storage_multiplier" value="{$storage_multiplier}" type="text"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_halt_speed}</td>
	<td><input name="halt_speed" value="{$halt_speed}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_normal_speed_halt}"></td>
</tr><tr>
	<td>{$se_energy_speed}</td>
	<td><input name="energySpeed" value="{$energySpeed}" type="text"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_forum_link}</td>
	<td><input name="forum_url" size="60" maxlength="254" value="{$forum_url}" type="text"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_server_op_close}<br></td>
	<td><input name="closed"{if $game_disable == '1'} checked="checked"{/if} type="checkbox"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_server_status_message}<br></td>
	<td><textarea name="close_reason" cols="80" rows="5">{$close_reason}</textarea></td>
	<td>&nbsp;</td>
</tr><tr>
	<th colspan="2">{$se_buildlist}</th><th>&nbsp;</th>
</tr><tr>
	<td>{$se_max_elements_build}</td>
	<td><input name="max_elements_build" maxlength="3" size="3" value="{$max_elements_build}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_max_elements_build_info}"></td>
</tr><tr>
	<td>{$se_max_elements_tech}</td>
	<td><input name="max_elements_tech" maxlength="3" size="3" value="{$max_elements_tech}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_max_elements_tech_info}"></td>
</tr><tr>
	<td>{$se_build_cancel_refund}</td>
	<td><input name="build_cancel_refund" min="0" max="100" step="1" size="3" value="{$build_cancel_refund}" type="number"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_build_cancel_refund_info}"></td>
</tr><tr>
	<td>{$se_research_cancel_refund}</td>
	<td><input name="research_cancel_refund" min="0" max="100" step="1" size="3" value="{$research_cancel_refund}" type="number"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_research_cancel_refund_info}"></td>
</tr><tr>
	<td>{$se_max_elements_ships}</td>
	<td><input name="max_elements_ships" maxlength="3" size="3" value="{$max_elements_ships}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_max_elements_ships_info}"></td>
</tr><tr>
	<td>{$se_max_fleet_per_build}</td>
	<td><input name="max_fleet_per_build" maxlength="20" size="15" value="{$max_fleet_per_build}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_max_fleet_per_build_info}"></td>
</tr><tr>
	<th colspan="2">{$LNG.se_server_colonisation_config}</th><th>&nbsp;</th>
</tr><tr>
	<td>{$LNG.se_planets_min}</td>
	<td><input name="min_player_planets" maxlength="11" size="11" value="{$min_player_planets}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_planets_min_info}"></td>
</tr><tr>
	<td>{$LNG.se_planets_tech}</td>
	<td><input name="planets_tech" maxlength="11" size="11" value="{$planets_tech}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_planets_tech_info}"></td>
</tr><tr>
	<td>{$LNG.se_planets_officier}</td>
	<td><input name="planets_officier" maxlength="11" size="11" value="{$planets_officier}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_planets_officier_info}"></td>
</tr><tr>
	<td>{$LNG.se_planets_per_tech}</td>
	<td><input name="planets_per_tech" maxlength="11" size="11" value="{$planets_per_tech}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_planets_per_tech_info}"></td>
</tr><tr>
	<th colspan="2">{$LNG.se_spawn_config}</th><th>&nbsp;</th>
</tr><tr>
	<td>{$LNG.se_spawn_center}</td>
	<td><input name="spawn_center" type="number" min="1" value="{$spawn_center}"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_spawn_center_info}"></td>
</tr><tr>
	<td>{$LNG.se_spawn_width}</td>
	<td><input name="spawn_width" type="number" min="0" value="{$spawn_width}"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_spawn_width_info}"></td>
</tr><tr>
	<td>{$LNG.se_spawn_grow}</td>
	<td><input name="spawn_grow" type="number" min="0" value="{$spawn_grow}"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_spawn_grow_info}"></td>
</tr><tr>
	<td>{$LNG.se_spawn_fill}</td>
	<td><input name="spawn_fill" type="number" min="1" max="100" value="{$spawn_fill}"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_spawn_fill_info}"></td>
</tr><tr>
	<td>{$LNG.se_spawn_reserved}</td>
	<td><input name="spawn_reserved" type="number" min="0" value="{$spawn_reserved}"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_spawn_reserved_info}"></td>
</tr><tr>
	<td>{$LNG.se_spawn_neighbours}</td>
	<td><input name="spawn_neighbours"{if $spawn_neighbours} checked="checked"{/if} type="checkbox"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_spawn_neighbours_info}"></td>
</tr><tr>
	<td>{$LNG.se_spawn_one_per_system}</td>
	<td><input name="spawn_one_per_system"{if $spawn_one_per_system} checked="checked"{/if} type="checkbox"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$LNG.se_spawn_one_per_system_info}"></td>
</tr><tr>
	<th colspan="2">{$LNG.se_server_planet_parameters}</th><th>&nbsp;</th>
</tr><tr>
	<td>{$se_metal_start}</td>
	<td><input name="metal_start" maxlength="11" size="11" value="{$metal_start}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_metal_start_info}"></td>
</tr><tr>
	<td>{$se_crystal_start}</td>
	<td><input name="crystal_start" maxlength="11" size="11" value="{$crystal_start}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_crystal_start_info}"></td>
</tr><tr>
	<td>{$se_deuterium_start}</td>
	<td><input name="deuterium_start" maxlength="11" size="11" value="{$deuterium_start}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_deuterium_start_info}"></td>
</tr><tr>
	<td>{$se_darkmatter_start}</td>
	<td><input name="darkmatter_start" maxlength="11" size="11" value="{$darkmatter_start}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_darkmatter_start_info}"></td>
</tr><tr>
	<td>{$se_initial_fields}</td>
	<td><input name="initial_fields" maxlength="10" size="10" value="{$initial_fields}" type="text"> {$se_fields} </td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_metal_production}</td>
	<td><input name="metal_basic_income" maxlength="10" size="10" value="{$metal_basic_income}" type="text"> {$se_per_hour}</td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_crystal_production}</td>
	<td><input name="crystal_basic_income" maxlength="10" size="10" value="{$crystal_basic_income}" type="text"> {$se_per_hour}</td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_deuterium_production}</td>
	<td><input name="deuterium_basic_income" maxlength="10" size="10" value="{$deuterium_basic_income}" type="text"> {$se_per_hour}</td>
	<td>&nbsp;</td>
</tr><tr>
	<th colspan="2">{$se_several_parameters}</th><th>&nbsp;</th>
</tr><tr>
	<td>{$se_min_build_time}</td>
	<td><input name="min_build_time" maxlength="2" size="5" value="{$min_build_time}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_min_build_time_info}"/></td>
</tr><tr>
	<td>{$se_reg_closed}<br></td>
	<td><input name="reg_closed"{if $reg_closed} checked="checked"{/if} type="checkbox"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_verfiy_mail}<br></td>
	<td><input name="user_valid"{if $user_valid} checked="checked"{/if} type="checkbox"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_verfiy_mail_info}"/></td>
</tr><tr>
	<td>{$se_admin_protection}</td>
    <td><input name="adm_attack"{if $adm_attack} checked="checked"{/if} type="checkbox"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_title_admins_protection}"/></td>
</tr><tr>
	<td>{$se_debug_mode}</td>
	<td><input name="debug"{if $debug} checked="checked"{/if} type="checkbox"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_debug_message}"></td>
</tr><tr>
	<td>{$se_ships_cdr}</td>
	<td><input name="Fleet_Cdr" maxlength="3" size="3" value="{$shiips}" type="text"> %</td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_ships_cdr_message}"></td>
</tr><tr>
	<td>{$se_def_cdr}</td>
	<td><input name="Defs_Cdr" maxlength="3" size="3" value="{$defenses}" type="text"> %</td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_def_cdr_message}"></td>
</tr><tr>
	<td>{$se_max_galaxy}</td>
	<td><input name="max_galaxy" maxlength="3" size="3" value="{$max_galaxy}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_max_galaxy_info}"></td>
</tr><tr>
	<td>{$se_max_system}</td>
	<td><input name="max_system" maxlength="5" size="5" value="{$max_system}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_max_system_info}"></td>
</tr><tr>
	<td>{$se_max_planets}</td>
	<td><input name="max_planets" maxlength="3" size="3" value="{$max_planets}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_max_planets_info}"></td>
</tr><!--<tr>
	<td>{$se_min_player_planets}</td>
	<td><input name="min_player_planets" maxlength="3" size="3" value="{$min_player_planets}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_max_player_planets_info}"></td>
</tr><tr>
	<td>{$se_max_player_planets}</td>
	<td><input name="max_player_planets" maxlength="3" size="3" value="{$max_player_planets}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_min_player_planets_info}"></td>
</tr>--><tr>
	<td>{$se_planet_factor}</td>
	<td><input name="planet_factor" maxlength="3" size="3" value="{$planet_factor}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_planet_factor_info}"></td>
</tr><tr>
	<td>{$se_max_overflow}</td>
	<td><input name="max_overflow" maxlength="3" size="3" value="{$max_overflow}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_max_overflow_info}"></td>
</tr><tr>
	<td>{$se_moon_factor}</td>
	<td><input name="moon_factor" maxlength="3" size="3" value="{$moon_factor}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_moon_factor_info}"></td>
</tr><tr>
	<td>{$se_moon_chance}</td>
	<td><input name="moon_chance" maxlength="3" size="3" value="{$moon_chance}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_moon_chance_info}"></td>
</tr><tr>
	<td>{$se_deuterium_cost_galaxy}</td>
	<td><input name="deuterium_cost_galaxy" maxlength="11" size="11" value="{$deuterium_cost_galaxy}" type="text"> {$Deuterium}</td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_deuterium_cost_galaxy_info}"></td>
</tr><tr>
	<td>{$se_darkmatter_cost_trader}</td>
	<td><input name="darkmatter_cost_trader" maxlength="11" size="11" value="{$darkmatter_cost_trader}" type="text"> {$Darkmatter}</td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_darkmatter_cost_trader_info}"></td>
</tr><tr>
	<td>{$se_trader_fee}</td>
	<td><input name="trader_fee" maxlength="2" size="3" value="{$trader_fee}" type="text"> %</td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_trader_fee_info}"></td>
</tr><tr>
	<td>{$se_factor_university}</td>
	<td><input name="factor_university" maxlength="3" size="3" value="{$factor_university}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_factor_university_info}"></td>
</tr><tr>
	<td>{$se_max_fleets_per_acs}</td>
	<td><input name="max_fleets_per_acs" maxlength="3" size="3" value="{$max_fleets_per_acs}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_max_fleets_per_acs_info}"></td>
</tr><tr>
	<td>{$se_silo_factor}</td>
	<td><input name="silo_factor" maxlength="2" size="2" value="{$silo_factor}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_silo_factor_info}"></td>
</tr><tr>
	<td>{$se_vmode_min_time}</td>
	<td><input name="vmode_min_time" maxlength="11" size="11" value="{$vmode_min_time}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_vmode_min_time_info}"></td>
</tr><tr>
	<td>{$se_gate_wait_time}</td>
	<td><input name="gate_wait_time" maxlength="11" size="11" value="{$gate_wait_time}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_gate_wait_time_info}"></td>
</tr><tr>
	<td>{$se_debris_moon}</td>
	<td><input name="debris_moon" value="{$debris_moon}" type="number" min="0" max="100" step="1" style="width:5em"> %</td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_debris_moon_info}"></td>
</tr><tr>
	<td>{$se_noob_protect}</td>
	<td><input name="noobprotection"{if $noobprot} checked="checked"{/if} type="checkbox"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_noob_protect2}</td>
	<td><input name="noobprotectiontime" value="{$noobprot2}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_noob_protect_e2}"></td>
</tr><tr>
	<td>{$se_noob_protect3}</td>
	<td><input name="noobprotectionmulti" value="{$noobprot3}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_noob_protect_e3}"></td>
</tr><tr>
	<td>{$se_max_dm_missions}</td>
	<td><input name="max_dm_missions" maxlength="3" size="3" value="{$max_dm_missions}" type="text"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_alliance_create_min_points}</td>
	<td><input name="alliance_create_min_points" maxlength="20" size="25" value="{$alliance_create_min_points}" type="text"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_alliance_max_members}</td>
	<td><input name="alliance_max_members" min="0" max="65535" value="{$alliance_max_members}" type="number"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_alliance_hostile_fleets}</td>
	<td>{html_options name=alliance_hostile_fleets options=$alliance_hostile_options selected=$alliance_hostile_fleets}</td>
	<td>&nbsp;</td>
</tr><tr>
	<th colspan="2">{$se_activity_head}</th><th>&nbsp;</th>
</tr><tr>
	<td>{$se_activity_mode}</td>
	<td>{html_options name=activity_mode options=$activity_modes selected=$activity_mode}</td>
	<td>&nbsp;</td>
</tr><tr>
	<td>{$se_galaxy_star_minutes}</td>
	<td><input name="galaxy_star_minutes" min="1" max="1440" value="{$galaxy_star_minutes}" type="number"></td>
	<td></td>
</tr><tr>
	<td>{$se_galaxy_activity_minutes}</td>
	<td><input name="galaxy_activity_minutes" min="1" max="1440" value="{$galaxy_activity_minutes}" type="number"></td>
	<td></td>
</tr><tr>
	<td>{$se_galaxy_activity_steps}</td>
	<td><input name="galaxy_activity_steps" maxlength="60" placeholder="30,45" value="{$galaxy_activity_steps}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_galaxy_activity_steps_info}"></td>
</tr><tr>
	<td>{$se_activity_galaxy_minutes}</td>
	<td><input name="activity_galaxy_minutes" min="1" max="1440" value="{$activity_galaxy_minutes}" type="number"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_activity_galaxy_minutes_info}"></td>
</tr><tr>
	<td>{$se_activity_steps}</td>
	<td><input name="activity_steps" maxlength="60" size="25" value="{$activity_steps}" type="text"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_activity_steps_info}"></td>
</tr><tr>
	<th colspan="2">{$se_attack_pause_head}</th><th>&nbsp;</th>
</tr><tr>
	<td><label for="attack_pause_from">{$se_attack_pause_from}</label></td>
	<td><input id="attack_pause_from" name="attack_pause_from" value="{$attack_pause_from}" type="datetime-local"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_attack_pause_info}"></td>
</tr><tr>
	<td><label for="attack_pause_to">{$se_attack_pause_to}</label></td>
	<td><input id="attack_pause_to" name="attack_pause_to" value="{$attack_pause_to}" type="datetime-local"></td>
	<td>&nbsp;</td>
</tr><tr>
	<td><label for="attack_pause_recall">{$se_attack_pause_recall}</label></td>
	<td><input id="attack_pause_recall" name="attack_pause_recall" min="0" max="9999" value="{$attack_pause_recall}" type="number"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_attack_pause_recall_info}"></td>
</tr><tr>
	<th colspan="2">{$se_trader_head}</th><th>&nbsp;</th>
</tr><tr>
    <td>{$se_trader_ships}</td>
    <td><input name="trade_allowed_ships" maxlength="255" size="60" value="{$trade_allowed_ships}" type="text"></td>
	<td>&nbsp;</td>
</tr><tr>
    <td>{$se_trader_charge}</td>
    <td><input name="trade_charge" maxlength="5" size="10" value="{$trade_charge}" type="text"></td>
	<td></td>
</tr><tr>
	<th colspan="2">{$se_news_head}</th><th>&nbsp;</th>
</tr><tr>
    <td>{$se_news_active}</td>
    <td><input name="newsframe"{if $newsframe} checked="checked"{/if} type="checkbox"></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_news_info}"></td>
</tr><tr>
    <td>{$se_news}</td>
    <td><textarea name="NewsText" cols="80" rows="5">{$NewsTextVal}</textarea></td>
	<td><img src="./styles/resource/images/admin/i.gif" width="16" height="16" alt="" class="tooltip" data-tooltip-content="{$se_news_limit}"></td>
</tr>
<tr>
	<td colspan="3"><input value="{$se_save_parameters}" type="submit"></td>
</tr>
</table>
</form>
</center>
{include file="overall_footer.tpl"}