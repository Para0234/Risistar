<?php

/**
 * Random planet and moon names for the rename dialog, built like RimWorld's names:
 * a written name, a real exoplanet, two syllables glued together, a place word before a root
 * or a root before a landform; sometimes followed by a designation such as "-X12" or " IV".
 */
class PlanetNames
{
	/** The planets.name column. */
	const MAX_LENGTH = 20;

	const NAMES = array(
		'Kelvara', 'Oryndal', 'Vaelithe', 'Ondrassa', 'Korvane', 'Selmara',
		'Tirenth', 'Aldovar', 'Nyssea', 'Quorinth', 'Ellaris', 'Davrenne',
		'Morvaine', 'Xandris', 'Ilmaren', 'Caldris', 'Veyra', 'Haldun',
		'Brannoch', 'Eskaru', 'Thalassar', 'Lorindel', 'Dravenor', 'Pelagor',
		'Tyrenne', 'Vanthara', 'Merovane', 'Halvorn', 'Ixtalis', 'Zenobar',
		'Auriande', 'Solquar', 'Illumar', 'Kaldrenn', 'Nhalore', 'Ebrion',
		'Corvinal', 'Maelstra', 'Dunmora', 'Sethrin', 'Arkenne', 'Vorlith',
		'Talmeris', 'Uldane', 'Fenmar', 'Orrelis', 'Zaphyra', 'Gwenmar',
		'Hesperon', 'Itharan', 'Cyndralis', 'Valdorn', 'Kestrane', 'Sundrel',
		'Taurane', 'Lunéris', 'Quelmar', 'Bellmora', 'Ashkarn', 'Ombrelis',
		'Valtheon', 'Ruvael', 'Xylora', 'Nerrow', 'Tessarune', 'Calvaris',
		'Orikesh', 'Sylmara', 'Eldrava', 'Mirandre', 'Auxeris', 'Brelith',
		'Lirenth', 'Ostrane', 'Zorvath', 'Hyvaris', 'Narkesh', 'Elmoran',
		'Tavarre', 'Ulmeris', 'Venthar', 'Saphyre', 'Doranne', 'Kaelith',
		'Vesmora', 'Nuvaris', 'Yrelle', 'Thornax', 'Alcyrane', 'Bastelle',
		'Corvath', 'Dolmaris', 'Evanthe', 'Fyrnor', 'Galmoor', 'Hoarfen',
		'Irisen', 'Jorquin', 'Kharnis', 'Lethrin', 'Marrowen', 'Norrith',
		'Obelis', 'Pyrandor', 'Selvaine', 'Torrenth', 'Umbrane', 'Wyndral',
		'Zelmora', 'Aeloria', 'Brisande', 'Cathren', 'Dessara', 'Erivane',
		'Falkorin', 'Gethlen', 'Harrowen', 'Ilvarne', 'Joraleth', 'Brume Haute',
		'Givrelune', 'Cendrelune', 'Mer Étale', 'Val Sombre', 'Nuit Claire', 'Roche Noire',
		'Pierre Vive', 'Terre Ardente', 'Haute Nuée', 'Lueur Pâle', 'Aube Grise', 'Soleil Mort',
		'Écume Bleue', 'Sel Ardent', 'Mont Brisé', 'Falaise Blanche', 'Cap Perdu', 'Port Silence',
		'Dernier Rivage', 'Dernière Aube', 'Seuil Gris', 'Lande Rouge', 'Aube Rouge', 'Brèche Claire',
		'Éclat Nocturne', 'Pluie Fine', 'Nuée Ardente', 'Vieille Étoile', 'Source Froide', 'Orée Sombre',
		'Ciel Lavé', 'Rive Pâle', 'Marais Noir', 'Jardin Gris', 'Désert Bleu', 'Cratère Vert',
		'Plaine Sèche', 'Vallée Mauve', 'Gué Cendré', 'Eau Dormante', 'Lac Dormant', 'Cime Glacée',
		'Pic Solitaire', 'Ravin Clair', 'Étang Noir', 'Brasier Lent', 'Fumée Bleue', 'Argent Vif',
		'Cuivre Ancien', 'Fer Rouillé', 'Sable Fin', 'Neige Immobile', 'Fleuve Blanc', 'Horizon Lent',
		'Ombre Longue', 'Terre Close', 'Havre Gris', 'Rocher Ardent', 'Saint-Orbe', 'Saint-Éclipse',
		'Sainte-Aube', 'Val-Sombre', 'Mont-Givre', 'Fort-Écume', 'Cap-Brume', 'Pic-Noir',
		'Haut-Rivage', 'Bel-Astre', 'Vif-Argent', 'Clair-Obscur', 'Port-Lumière', 'Terre-Haute',
		'Rive-Cendre', 'Ember Hollow', 'Cinder Reach', 'Ashen Verge', 'Pale Harbor', 'Iron Meridian',
		'Silent Shoal', 'Hollow Crown', 'Dusk Meridian', 'Gloam Haven', 'Thorn Landing', 'Raven Cradle',
		'Cold Anchor', 'Last Harbor', 'Far Lantern', 'Saltglass', 'Stormwake', 'Greywater',
		'Longnight', 'Brightwell', 'Ironfell', 'Cairnmoor', 'Hollowmere', 'Ashmere',
		'Duskfall', 'Emberfall', 'Frostmere', 'Glassmoor', 'Greymarch', 'Highwind',
		'Kestrel Down', 'Lowtide', 'Nightreach', 'Pale Orchard', 'Amber Station', 'Silver Threshold',
		'Low Orbit', 'Winter Gate', 'Quiet Meridian', 'Grey Beacon', 'Sunken Crown', 'Black Meridian',
		'Hollow Star', 'Lost Anchorage', 'Distant Shore', 'Fading Light', 'Iron Tide', 'Salt Harbor',
		'Cold Harvest', 'Burning Shelf', 'Stone Lantern', 'Glass Harbor', 'Thunder Mere', 'Storm Landing',
		'Wandering Fen', 'Silent Orchard', 'Dim Horizon', 'Broken Compass', 'Slow Comet', 'Long Shadow',
		'Pale Sentinel', 'Nadir-9', 'Meridian-4', 'Tessera-7', 'Kestrel-2', 'Argent-5',
		'Solene-11', 'Orlo-6', 'Veyra-3', 'Lumen-8', 'Corvin-12', 'Halden-10',
		'Mireth-1', 'Perséphone', 'Brocéliande', 'Lyonesse', 'Hyperborée', 'Atlantide',
		'Hécate', 'Phosphore', 'Hespérie', 'Azimut', 'Albédo', 'Syzygie',
		'Parallaxe', 'Apside', 'Équinoxe', 'Malachite', 'Tourmaline', 'Cinabre',
		'Labradorite', 'Rhodonite', 'Cassitérite', 'Aventurine', 'Hématite', 'Sélénite',
		'Orpiment', 'Galène', 'Cryolithe', 'Péridot', 'Spinelle', 'Euclase',
		'Almandin', 'Tramontane', 'Mousson', 'Bourrasque', 'Frimas', 'Verglas',
		'Embellie', 'Accalmie', 'Crachin', 'Simoun', 'Harmattan', 'Brumaire',
		'Aurorine', 'Ombrage', 'Crépuscule', 'Éclipsée', 'Brisant', 'Étésien',
		'Vespéral', 'Nocturne', 'Cocagne', 'Lune Pâle', 'Nuit Profonde', 'Étoile Basse',
		'Brume Épaisse', 'Roche Vive', 'Pierre Grise', 'Mer Calme', 'Mer Immobile', 'Eau Noire',
		'Ciel Bas', 'Terre Rouge', 'Terre Grise', 'Terre Nue', 'Vallée Close', 'Marais Clair',
		'Forêt Muette', 'Glacier Bleu', 'Glace Vive', 'Cendre Froide', 'Braise Lente', 'Feu Lointain',
		'Éclat Lointain', 'Éclat Bleu', 'Lueur Lente', 'Orage Sourd', 'Pluie Noire', 'Tempête Bleue',
		'Dernier Seuil', 'Dernier Feu', 'Dernière Lune', 'Dernière Rive', 'Première Aube', 'Premier Feu',
		'Long Silence', 'Long Crépuscule', 'Grande Marée', 'Vieux Fer', 'Vieille Rive', 'Soleil Bas',
		'Cœur Froid', 'Pic Blanc', 'Abîme Calme', 'Source Claire', 'Fleuve Lent', 'Étang Clair',
		'Lac Glacé', 'Pale Moon', 'Cold Star', 'Quiet Star', 'Last Light', 'Dim Light',
		'Cold Shore', 'Dark Shore', 'Ash Hollow', 'Ash Meadow', 'Ember Strand', 'Cinder Moor',
		'Frost Reach', 'Frost Field', 'Iron Hollow', 'Iron Field', 'Stone Reach', 'Stone Field',
		'Salt Moor', 'Silent Moor', 'Hollow Moon', 'Fallen Crown', 'Open Horizon', 'Far Horizon',
		'Aldereth', 'Berenvar', 'Calithra', 'Dormeris', 'Eskarune', 'Faelorin',
		'Gravenne', 'Halmeris', 'Ilvanora', 'Jarethen', 'Kelmorin', 'Lunarvé',
		'Mervaine', 'Nelthara', 'Ostremar', 'Pelvarin', 'Qualdris', 'Rhovenne',
		'Soltheris', 'Tyrmaris', 'Uthelane', 'Vorsane', 'Wellmere', 'Xerovane',
		'Yvendra', 'Zolmarin', 'Arvelith', 'Belmorra', 'Cindrava', 'Dalvenne',
		'Elthorne', 'Fiorenth', 'Galdrane', 'Havrenne', 'Ithmoor', 'Kerathon',
		'Lorvanne', 'Mythrane', 'Norimar', 'Orvelle', 'Prysmane', 'Raldoren',
		'Sevrane', 'Teldrith', 'Ulvarene', 'Valmora', 'Wethran', 'Xalmere',
		'Ysmarel', 'Zaldrene', 'Aurevane', 'Brannelle', 'Caldovar', 'Dremorin',
		'Estavane', 'Folmeren', 'Gaelmore', 'Hylmarin', 'Istravane', 'Jelthorn',
		'Kovarune', 'Lysmere', 'Nalverin', 'Orlethe', 'Pharenne', 'Quethra',
		'Rilvane', 'Sandroth', 'Thervane', 'Umbrelle', 'Veltrane', 'Wystrane',
		'Xenmire', 'Yarvelle', 'Zephrane', 'Amorvane', 'Belthane', 'Corsylve',
		'Delmerin', 'Evrenne', 'Fandrel', 'Grisemar', 'Halthorne', 'Isvaren',
		'Jovelle', 'Keldrane', 'Lornveil', 'Nethrane', 'Orisande', 'Pentharne',
		'Quilvane', 'Rovenmar', 'Sylmorin', 'Tholvane', 'Ursenne', 'Saint-Brume',
		'Saint-Cendre', 'Sainte-Lune', 'Saint-Givre', 'Val-Cendre', 'Fort-Brume', 'Fort-Givre',
		'Clair-Matin', 'Haut-Brasier', 'Bas-Rivage', 'Bel-Écho', 'Haut-Phare', 'Arven-3',
		'Cobalt-9', 'Ember-6', 'Halcyon-2', 'Lorne-14', 'Quill-5', 'Sentra-8',
	);

	/** Forum jokes and cultural nods, drawn on their own and never given a designation. */
	const JOKES = array(
		'Issou', 'Bagnadère', 'Chancla', 'Kheyland', 'Paratonnerre', 'Pigeonnier', 'Poulailler', 'Volière',
		'Risitas', 'El Risitas', 'Kheyou', 'Hap', 'Sournois', 'Las Paelleras', 'Onche',
		'Risiland', 'Risibank', 'Risistan', 'Risitania', 'Risilune', 'Risiville', 'Risibot', 'Risitown',
		'Risichiale', 'Kheyopolis', 'Parachute', 'Parafoudre', 'Parapente', 'Paradoxe', 'Parabole', 'Basse-Cour',
		'Perchoir', 'Nichoir', 'Cocorico', 'Onchopolis', 'Saint-Onche', 'Onchidée', 'Aya', 'AYAAAA',
		'Parapharmacie', 'Paracétamol', 'Paranormal', 'Paradis Fiscal', 'Boulangerie', 'Pharmacie', 'VendsTongs', 'VendsCanapé',
		'Tabac-Presse', 'Laverie', 'Supérette', 'Rond-Point', 'Péage', 'Kebab Prime', 'Friterie', 'Pressing',
		'Celestin-x2b', 'Celestin-x3c', 'Saint-Celestin', 'Celestinopolis', 'Ahi', 'Golmon', 'Golem', 'Caliméro',
		'Christ Cosmique', 'Grand Monarque', 'Kheyouland', 'Kikoo', 'Cimer Chef', 'Ptdr', 'Wesh', 'Bescherelle',
		'Chef Dumas', 'Secteur 410', 'Noelshack', 'Noelisme', 'Blabla 18-25', 'Yorarien', 'Yorakekchose', 'Planète DDB',
		'Topic Clos', 'Boucle Infinie', 'Paz Prime', 'Bide Cosmique', 'Grotte Profonde', 'Glissade', 'El Famoso', 'Élite de la Nation',
		'RSA Prime', 'Zinzin', 'Singe Savant', 'Éco Plus', 'Carmélide', 'Orcanie', 'Logres', 'Cul de Chouette',
		'Sloubi', 'Pays de Galles', 'Otis', 'Numérobis', 'Amonbofis', 'Itinéris', 'Tour de Numérobis', 'Pudding Arsenic',
		'Bonne Situation', 'Cité de la Peur', 'Odile Deray', 'Simon Jérémi', 'Karamazov', 'Red is Dead', 'Kerbin', 'Nauvis',
		'RimWorld', 'Amakna', 'Bonta', 'Brâkmar', 'Incarnam', 'Bourg Palette', 'Bordeciel', 'Naheulbeuk',
		'Fangh', 'Groland', 'Moulinsart', 'Montcuq', 'Aurillac', 'Fort Boyard',
	);

	const EXOPLANETS = array(
		'Kepler-442b', 'Kepler-452b', 'Kepler-186f', 'Kepler-62f', 'Proxima b', 'TRAPPIST-1e',
		'Gliese 667 Cc', 'Gliese 581 c', 'Gliese 876 d', 'Gliese 1214 b', 'K2-18b', 'K2-3d',
		'Tau Ceti f', 'Wolf 1069 b', 'Teegarden b', 'LHS 1140 b', 'LHS 3844 b', 'GJ 357 d',
		'Ross 128 b', '55 Cancri e', 'HD 209458 b', 'HD 189733 b', '51 Pegasi b', 'WASP-12b',
		'WASP-121b', 'WASP-76b', 'HR 8799 b', '51 Eridani b', 'Beta Pictoris b', 'TOI-700 d',
		'YZ Ceti b', 'Dimidium', 'Draugr', 'Poltergeist', 'Phobetor', 'Dagon',
		'Thestias', 'Barnard b', 'Kapteyn b', 'Luyten b', 'Lacaille 9352 c', 'Groombridge 34 Ab',
		'Epsilon Eridani b', 'Gamma Cephei Ab', 'Iota Draconis b', 'Mu Arae c', 'Upsilon Andromedae d', 'CoRoT-7 b',
		'Xi Orionis c', 'Zeta Lyrae d', 'NGC 6397 b', 'Messier 4 c', 'Kronos-12 e',
	);

	const STARTS = array(
		'Kal', 'Thes', 'Vor', 'Mar', 'Zen', 'Ast', 'Bel', 'Cor', 'Dar', 'Eld', 'Fen', 'Gal',
		'Hesp', 'Ith', 'Jor', 'Kyr', 'Lur', 'Mer', 'Nev', 'Ol', 'Per', 'Quor', 'Ras', 'Sol',
		'Tar', 'Ul', 'Vel', 'Wen', 'Xan', 'Yth', 'Zar', 'Aur', 'Bor', 'Cal', 'Dor', 'Eth',
		'Fal', 'Gor', 'Hav', 'Ilm', 'Kor', 'Lyr', 'Mor', 'Nor', 'Or', 'Pyr', 'Sar', 'Tel',
		'Urd', 'Var', 'Zeph', 'Arc', 'Bran', 'Cael', 'Dron', 'Eir', 'Fyr', 'Grav', 'Hyl', 'Kest',
		'Lorn', 'Mal', 'Nym', 'Oss', 'Pol', 'Rav', 'Sen', 'Ys', 'Vash', 'Thal',
		'Risi', 'Khey',
	);

	const ENDS = array(
		'oria', 'ael', 'ethor', 'ion', 'ara', 'aris', 'enna', 'ondra', 'andor', 'elis', 'ora', 'ixis',
		'ulan', 'avel', 'erra', 'ithe', 'ona', 'ume', 'ynth', 'ador', 'aun', 'eron', 'iros', 'ovar',
		'uvia', 'esca', 'ilon', 'onis', 'elor', 'aeth', 'asi', 'orn', 'yra', 'een', 'ivar', 'olis',
		'endra', 'aldor', 'ura', 'ax', 'ix', 'ane', 'eldra', 'ine', 'ium', 'arre', 'ethys', 'ovia',
		'ilar', 'ymar', 'eris', 'ola', 'ovel', 'unar', 'omar', 'aron', 'iel', 'avia', 'ondel', 'ostra',
		'isk', 'orth', 'ean', 'alis', 'ulis', 'iren', 'anor', 'oxen', 'yre', 'auri',
	);

	/** Middle syllable and French ending, used together: Cal + imé + ro = "Caliméro". */
	const MIDDLES = array(
		'imé', 'ari', 'oli', 'ébou', 'ati', 'oki', 'uli', 'éva', 'ira', 'olo', 'ami', 'ouki',
		'ora', 'éli', 'ano', 'émi', 'ori', 'ala', 'éni', 'ini', 'aro', 'uma', 'éla', 'ivo',
	);
	const FRENCH_ENDS = array(
		'ro', 'lette', 'rouille', 'chard', 'chou', 'chon', 'gasse', 'zot', 'nou', 'pin',
		'ville', 'court', 'mont', 'val', 'bourg', 'bois', 'lac', 'roc', 'fort', 'clair',
		'neuf', 'vent', 'lune', 'fer',
	);

	const PREFIXES = array(
		'Port', 'Cap', 'Mont', 'Val', 'Fort', 'Station', 'New', 'Old', 'Saint', 'Lac', 'Pic', 'Anse',
		'Havre', 'Camp', 'Fjord', 'Pointe', 'Far', 'Vieux', 'Haut', 'Grand', 'Bas', 'Baie', 'Col',
		'Île', 'Bourg', 'Méga', 'Giga', 'Turbo', 'Ultra',
	);

	const ROOTS = array(
		'Vesper', 'Halcyon', 'Thulé', 'Hespéris', 'Basalte', 'Noctis', 'Aurore', 'Cendre', 'Obsidian', 'Zéphyr',
		'Borée', 'Solstice', 'Aphélie', 'Périgée', 'Zénith', 'Nadir', 'Perséide', 'Eclipse', 'Cobalt', 'Argent',
		'Azur', 'Orage', 'Brume', 'Givre', 'Mistral', 'Sirocco', 'Aquilon', 'Cyrène', 'Calypso', 'Électre',
		'Ténèbres', 'Orphée', 'Icare', 'Morphée', 'Pandore', 'Chimère', 'Sibylle', 'Nérée', 'Eos', 'Ardent',
		'Ember', 'Tempest', 'Solace', 'Sable', 'Raven', 'Thorn', 'Lantern', 'Beacon', 'Meridian', 'Borealis',
		'Onyx', 'Jade', 'Quartz', 'Gypse', 'Mica', 'Cuivre', 'Pyrite', 'Zircon', 'Béryl', 'Opale',
		'Jaspe', 'Agate', 'Granite', 'Schiste', 'Lapis', 'Ambre', 'Corindon', 'Bruine', 'Tempête', 'Rafale',
		'Ultima', 'Élysion', 'Andromède', 'Cassiopée', 'Iris', 'Hélios', 'Lumen', 'Ciel', 'Argos', 'Cirrus',
		'Strato', 'Hiver', 'Aube', 'Crépus', 'Vigile', 'Sentinel', 'Aya', 'Issou', 'Onche', 'Celestin',
		'Risitas', 'Kheyou', 'Khey', 'Risi', 'Golem', 'Caliméro', 'Piéton', 'Bugarach', 'Parapluie', 'Ardoise',
		'Grenat', 'Nacre', 'Corail', 'Embrun', 'Ressac', 'Lichen', 'Fougère', 'Comète', 'Pulsar', 'Quasar',
		'Orion', 'Véga', 'Altaïr', 'Silex', 'Sturm', 'Nebel', 'Eisen', 'Tormenta', 'Niebla', 'Fuego',
	);

	const TAILS = array(
		'Reach', 'Drift', 'Hollow', 'Crest', 'Gate', 'Spire', 'Landing', 'Harbor', 'Moor', 'Vale', 'Deep', 'Wake', 'Station',
	);

	/** Glued to a one-word root: "Écokhey", "Risiorion", "Hapgivre"; each one in 40 prefixes. */
	const GLUED_PREFIXES = array('Éco', 'Risi', 'Hap');

	/** Rare: one prefix in ten. */
	const FOREIGN_PREFIXES = array('Puerto', 'San', 'Neu', 'Sankt');

	/** French endings, written with their own separator: "Orion-les-Bains", "Basalte Nord". */
	const FRENCH_TAILS = array(
		' Nord', ' Sud', '-sur-Mer', '-les-Bains', '-la-Forêt', '-en-Brume', '-le-Haut', '-le-Bas',
		'-les-Eaux', ' Profond', ' Humide',
	);

	/** Forum-style endings glued to the root: "Givreland", "Risiopolis", "Kheymou", "Golemtron". */
	const FORUM_TAILS = array('land', 'opolis', 'ville', 'mou', 'tron', 'core', 'porn', 'istan', 'grad', 'topia', 'zone', 'city');

	/** Rare: glued German ("Givreheim") or Spanish after a space ("Brume del Sur"). */
	const GERMAN_TAILS = array('heim', 'burg', 'wald');
	const SPANISH_TAILS = array('del Sur', 'Alta', 'Perdida');

	const ROMAN = array('II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX');

	public static function random()
	{
		for ($try = 0; $try < 10; $try++) {
			$name = self::draw();
			if (mb_strlen($name) <= self::MAX_LENGTH && PlayerUtil::isNameValid($name)) {
				return $name;
			}
		}

		return self::pick(self::NAMES);
	}

	private static function draw()
	{
		$roll = mt_rand(1, 100);
		if ($roll <= 3) {
			return self::pick(self::EXOPLANETS);
		}

		if ($roll <= 11) {
			return self::ent(self::pick(self::JOKES));
		}

		if ($roll <= 35) {
			$name = self::pick(self::NAMES);
		} elseif ($roll <= 55) {
			$name = self::learned() ?? self::syllables();
		} elseif ($roll <= 70) {
			$name = self::syllables();
		} elseif ($roll <= 85) {
			$name = self::prefixAndRoot(self::root());
		} else {
			$name = self::rootAndTail(self::root());
		}

		if (mt_rand(1, 100) <= 25 && !preg_match('/[\d-]/', $name)) {
			return $name.self::designation();
		}

		return self::ent($name);
	}

	/** Now and then a name gets the forum's "ENT" ending: "KelvaraENT", "Rocher ArdENT", "Brasier LENT". */
	private static function ent($name)
	{
		if (mt_rand(1, 100) <= 2) {
			return self::applyEnt($name);
		}

		return $name;
	}

	/** Applies the "ENT" twist cleanly, uppercasing an existing "-ent" tail and skipping ALL-CAPS words. */
	public static function applyEnt($name)
	{
		if (!preg_match('/\p{Ll}$/u', $name)) {
			return $name;
		}

		if (preg_match('/ent$/u', $name)) {
			return preg_replace('/ent$/u', 'ENT', $name);
		}

		return $name.'ENT';
	}

	/** Letters looked at before picking the next one when inventing a word. */
	const LEARN_ORDER = 3;

	/** @var array|null next letters seen after each group of LEARN_ORDER letters */
	private static $learnTable = null;

	/** @var array|null words the table was learned from, never given back as they are */
	private static $learnKnown = null;

	/**
	 * A new word that sounds like the one-word written names and jokes ("Veltheon",
	 * "Parachiale"), or null when fifty walks in a row give nothing new of 5 to 11 letters.
	 */
	private static function learned()
	{
		if (self::$learnTable === null) {
			self::$learnTable = array();
			self::$learnKnown = array();
			foreach (array_merge(self::NAMES, self::JOKES) as $name) {
				// "Para" words and all-caps exclamations stay out: they skew Markov output.
				if (!preg_match('/^\p{L}+$/u', $name) || !preg_match('/\p{Ll}/u', $name) || stripos($name, 'para') === 0) {
					continue;
				}
				$word = mb_strtolower($name);
				self::$learnKnown[$word] = true;
				$chars = array_merge(array_fill(0, self::LEARN_ORDER, '^'), mb_str_split($word), array('$'));
				for ($i = self::LEARN_ORDER; $i < count($chars); $i++) {
					self::$learnTable[implode('', array_slice($chars, $i - self::LEARN_ORDER, self::LEARN_ORDER))][] = $chars[$i];
				}
			}
		}

		for ($try = 0; $try < 50; $try++) {
			$context = array_fill(0, self::LEARN_ORDER, '^');
			$word = '';
			while (mb_strlen($word) <= 11) {
				$char = self::pick(self::$learnTable[implode('', $context)]);
				if ($char === '$') {
					break;
				}
				$word .= $char;
				array_shift($context);
				$context[] = $char;
			}
			$length = mb_strlen($word);
			if ($length >= 5 && $length <= 11 && !isset(self::$learnKnown[$word])) {
				return mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1);
			}
		}

		return null;
	}

	/** Start and end ("Kaloria"), or one time in three start, middle and French end ("Caliméro"). */
	private static function syllables()
	{
		if (mt_rand(1, 3) === 1) {
			return self::pick(self::STARTS).self::pick(self::MIDDLES).self::pick(self::FRENCH_ENDS);
		}

		return self::pick(self::STARTS).self::pick(self::ENDS);
	}

	/** A listed root, or one time in four a made-up word: "Port Kheyenna", "Port Veltheon". */
	private static function root()
	{
		if (mt_rand(1, 8) === 1) {
			return self::syllables();
		}
		if (mt_rand(1, 7) === 1) {
			return self::learned() ?? self::syllables();
		}

		return self::pick(self::ROOTS);
	}

	/** Spaced prefix, rarely glued ("Écokhey") or foreign ("Puerto Orion", 1 in 10). */
	private static function prefixAndRoot($root)
	{
		$roll = mt_rand(1, 40);
		if ($roll <= count(self::GLUED_PREFIXES) && preg_match('/^\p{L}+$/u', $root)) {
			return self::pick(self::GLUED_PREFIXES).mb_strtolower($root);
		}
		if ($roll > 36) {
			return self::pick(self::FOREIGN_PREFIXES).' '.$root;
		}

		return self::pick(self::PREFIXES).' '.$root;
	}

	/** French tail 45 %, English 35 %, forum 10 %, German 5 %, Spanish 5 %. */
	private static function rootAndTail($root)
	{
		$roll = mt_rand(1, 100);
		$glue = preg_match('/^\p{L}+$/u', $root);
		if ($roll <= 45) {
			return $root.self::pick(self::FRENCH_TAILS);
		}
		if ($roll <= 80) {
			return $root.' '.self::pick(self::TAILS);
		}
		if ($roll <= 90 && $glue) {
			return $root.self::pick(self::FORUM_TAILS);
		}
		if ($roll <= 95 && $glue) {
			return $root.self::pick(self::GERMAN_TAILS);
		}

		return $root.' '.self::pick(self::SPANISH_TAILS);
	}

	/** "-X12", " IV" or "-7". */
	private static function designation()
	{
		switch (mt_rand(1, 3)) {
			case 1:
				return '-'.'ABCDEFGHJKLMNPRSTUVWXYZ'[mt_rand(0, 22)].mt_rand(2, 99);
			case 2:
				return ' '.self::pick(self::ROMAN);
			default:
				return '-'.mt_rand(2, 99);
		}
	}

	private static function pick(array $list)
	{
		return $list[mt_rand(0, count($list) - 1)];
	}
}
