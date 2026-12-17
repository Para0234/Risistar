# Parité des combats S20

Depuis la racine, lancer `tests/parity/run.sh [cas.jsonl [graines]] > resultat.jsonl` avec Bash, Docker (php:8.4-cli) et Node 22. Sans argument, 288 cas. Graines consécutives depuis `seed` (sinon `seed0` ou 1), 64 jusqu'à 100 000 unités, 16 au-delà, 8 pour `family: "MEGA"`. Un nombre explicite (minimum 2) remplace ces valeurs.

Chaque ligne contient `tag`, `A` et `D`, deux listes de flottes `[id,[armes,bouclier,coque],{"204":20}]`. Options par joueur dans `players[id]` ou en 4e position de la flotte (`factor` avec Attack/Shield/Defensive, `simulated` vrai par défaut, `npc_class_pirate`). Voir les dernières lignes pour `nodebris`, `target`, `debris` en pourcentage et `moon`.

Le cache golden filtré dans `vars.json` alimente calculateAttack et simulatorData(). Une sonde lit le dernier tour avant réparation dans une copie temporaire de l'adaptateur montée en lecture seule. La chance de lune reprend la formule de MissionCaseAttack. Aucune base requise.

Par cas, `php` et `js` sont les moyennes natives. Pertes brutes et nettes en % de M + 2 C + 4 D, effectifs et réparations par flotte/type, débris par camp et ressource, lune et issues vues de A en %. Les écarts d'effectifs sont rapportés au stock initial et les débris au maximum théorique avant plafond.

`gap` vaut max(0, écart absolu en points - 2 SE), avec SE = racine((variance PHP + variance JS) / N), variances corrigées sans covariance. Le verdict classe le maximum par cas (rang supérieur), donne les dix pires et le taux de sorties identiques à graine égale (effectifs avant/après, issue, débris, manches, lune et pertes). Une baisse nette par rapport à environ 90 % sur golden est à examiner. Sortie 1 si un cas dépasse 2 points.
