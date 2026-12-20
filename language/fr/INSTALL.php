<?php

$LNG['title_install']			= 'Installation';
$LNG['menu_install']			= 'Installation';
$LNG['menu_upgrade']			= 'Mise à jour';
$LNG['install_steps']			= array(1 => 'Serveur', 2 => 'Base de données', 3 => 'Tables', 4 => 'Administrateur', 5 => 'Terminé');
$LNG['install_credit']			= 'Basé sur 2Moons de Jan-Otto Kröpke, sous licence MIT.';
$LNG['continue']				= 'Continuer';

$LNG['intro_welcome']			= 'Installer Risistar';
$LNG['intro_text']				= 'Il vous faut une base de données vide (MySQL ou MariaDB) et ses identifiants. L’installation prend quelques minutes.';
$LNG['intro_install']			= 'Commencer';
$LNG['intro_upgrade_head']		= 'Risistar est déjà configuré';
$LNG['intro_upgrade_text']		= 'Vous pouvez mettre la base de données à jour vers la version des fichiers. Une sauvegarde est faite avant.';
$LNG['continueUpgrade']			= 'Mettre à jour';
$LNG['intro_reinstall']			= 'Pour repartir de zéro, videz la base, supprimez <code>includes/config.php</code> puis rechargez cette page.';
$LNG['intro_broken_head']		= 'Connexion à la base impossible';
$LNG['intro_broken_text']		= 'Corrigez les identifiants dans <code>includes/config.php</code>, ou supprimez ce fichier pour les saisir à nouveau.';
$LNG['intro_resume_head']		= 'Reprendre l’installation';

$LNG['req_head']				= 'Vérification du serveur';
$LNG['req_failed']				= 'Corrigez les points en rouge avant de continuer.';
$LNG['req_retry']				= 'Vérifier à nouveau';
$LNG['req_php']					= 'PHP %s ou plus récent';
$LNG['req_pdo']					= 'Extension PDO MySQL';
$LNG['req_gd']					= 'Extension GD (images dynamiques, facultatif)';
$LNG['req_writable']			= '%s inscriptible';
$LNG['req_ok']					= 'OK';
$LNG['req_missing']				= 'Absent';
$LNG['req_not_writable']		= 'Non inscriptible';

$LNG['step1_head']				= 'Base de données';
$LNG['step1_desc']				= 'Ces informations sont fournies par votre hébergeur.';
$LNG['step1_mysql_server']		= 'Serveur';
$LNG['step1_mysql_port']		= 'Port';
$LNG['step1_mysql_dbname']		= 'Nom de la base';
$LNG['step1_mysql_dbuser']		= 'Utilisateur';
$LNG['step1_mysql_dbpass']		= 'Mot de passe';
$LNG['step1_mysql_prefix']		= 'Préfixe des tables';
$LNG['step1_connect']			= 'Tester la connexion';

$LNG['step2_db_done']			= 'Connexion réussie.';
$LNG['step2_db_con_fail']		= 'Connexion impossible. Vérifiez le serveur, le nom de la base et les identifiants.';
$LNG['step2_db_no_dbname']		= 'Indiquez le nom de la base.';
$LNG['step2_db_too_long']		= 'Le préfixe est limité à 36 caractères.';
$LNG['step2_prefix_invalid']	= 'Le préfixe ne peut contenir que des lettres, des chiffres et des tirets bas, et ne commence pas par un chiffre.';
$LNG['step2_db_not_empty']		= 'La base contient déjà des tables avec ce préfixe. Videz-la ou choisissez un autre préfixe.';
$LNG['step2_conf_op_fail']		= 'Impossible d’écrire includes/config.php. Rendez le dossier includes/ inscriptible.';

$LNG['step3_head']				= 'Création des tables';
$LNG['step3_desc']				= 'Les tables du jeu vont être créées. Cela peut prendre une minute, ne fermez pas la page.';
$LNG['step3_create']			= 'Créer les tables';
$LNG['step3_db_error']			= 'La création des tables a échoué. Videz la base avant de réessayer.';

$LNG['step4_head']				= 'Compte administrateur';
$LNG['step4_admin_name']		= 'Pseudo';
$LNG['step4_admin_pass']		= 'Mot de passe (6 caractères minimum)';
$LNG['step4_admin_mail']		= 'Adresse e-mail';
$LNG['step4_create']			= 'Créer le compte';
$LNG['step8_need_fields']		= 'Remplissez tous les champs.';

$LNG['step6_head']				= 'Risistar est installé';
$LNG['step6_desc']				= 'Le compte administrateur est prêt et l’installation est de nouveau verrouillée.';
$LNG['step6_unlocked']			= 'Le fichier includes/ENABLE_INSTALL_TOOL n’a pas pu être supprimé : supprimez-le à la main.';
$LNG['login']					= 'Ouvrir l’administration';

$LNG['upgrade_intro_welcome']	= 'Mise à jour de la base de données';
$LNG['upgrade_available']		= 'La base est en version %s et passera en version %s. Une sauvegarde est faite avant.';
$LNG['upgrade_start']			= 'Mettre à jour';
$LNG['upgrade_uptodate']		= 'La base de données est à jour';
$LNG['upgrade_notavailable']	= 'Elle est en version %s.';
$LNG['upgrade_back']			= 'Aller au jeu';

$LNG['sql_close_reason']		= 'Le jeu est actuellement fermé';
$LNG['sql_welcome']				= 'Bienvenue sur ';
