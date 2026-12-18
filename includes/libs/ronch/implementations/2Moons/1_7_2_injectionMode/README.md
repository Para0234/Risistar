## RONCH integration for 2Moons

Risistar uses a modified version of [Jstar's OPBE adapter](https://github.com/jstar88/opbe/tree/master/implementations/2Moons/1_7_2_injectionMode) under AGPL v3.

Load `includes/classes/missions/functions/calculateAttack.php` from the game.
It loads the selected engine first, then the shared adapter at
`includes/libs/ronch/implementations/2Moons/1_7_2_injectionMode/calculateAttack.php`.
Keep this adapter installed even when selecting the frozen S19 engine.
