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

define('MODE', 'INSTALL');
/** Same minimum as composer.json. */
define('INSTALL_PHP_VERSION', '8.1');
define('ROOT_PATH', str_replace('\\', '/', dirname(dirname(__FILE__))) . '/');
set_include_path(ROOT_PATH);
chdir(ROOT_PATH);

/** The steps open at each stage of an installation; none once the game has an administrator: only the upgrade is left. */
const INSTALL_STEPS = array(
	'empty'		=> array(2, 3, 4),
	'connected'	=> array(5, 6),
	'tables'	=> array(7, 8),
	'installed'	=> array(),
	'broken'	=> array(),
);

/** How far the installation is, read from config.php and the database. */
function installStage(): string
{
	if (!is_file('includes/config.php') || filesize('includes/config.php') === 0) {
		return 'empty';
	}
	try {
		$db = Database::get();
	} catch (Exception $e) {
		return 'broken';
	}
	try {
		$version = $db->selectSingle('SELECT dbVersion FROM %%SYSTEM%%;', array(), 'dbVersion');
	} catch (Exception $e) {
		return 'connected';
	}
	// Older tables come from a previous season, never from this installation.
	return $version < DB_VERSION_REQUIRED || $db->selectSingle('SELECT COUNT(*) AS n FROM %%USERS%% WHERE authlevel = :admin;', array(':admin' => AUTH_ADM), 'n') ? 'installed' : 'tables';
}

require 'includes/common.php';
$THEME->setUserTheme('gow');
$LNG = new Language('fr');
$LNG->includeData(array('L18N', 'INGAME', 'INSTALL', 'CUSTOM'));

$mode = HTTP::_GP('mode', '');

$template = new template();
$template->setCaching(false);
$template->assign(array(
	'lang'       => $LNG->getLanguage(),
	'title'      => $LNG['title_install'] . ' · Risistar',
	'header'     => $LNG['menu_install'],
	'error'      => ''
));

$enableInstallToolFile = 'includes/ENABLE_INSTALL_TOOL';
$quickStartFile        = 'includes/FIRST_INSTALL';
// If include/FIRST_INSTALL is present and can be deleted, automatically create include/ENABLE_INSTALL_TOOL
if (is_file($quickStartFile) && is_writeable($quickStartFile) && unlink($quickStartFile)) {
	@touch($enableInstallToolFile);
}
// Only allow Install Tool access if the file "include/ENABLE_INSTALL_TOOL" is found
if (is_file($enableInstallToolFile) && (time() - filemtime($enableInstallToolFile) > 3600)) {
	$content      = file_get_contents($enableInstallToolFile);
	$verifyString = 'KEEP_FILE';
	if (trim($content) !== $verifyString) {
		// Delete the file if it is older than 3600s (1 hour)
		unlink($enableInstallToolFile);
	}
}
if (!is_file($enableInstallToolFile)) {

    switch ($mode) {
        case 'upgrade':
            $message = $LNG->getTemplate('locked_upgrade');
        break;
        default:
            $message = $LNG->getTemplate('locked_install');
        break;
    }
    $template->message($message, false, 0, true);
	exit;
}
switch ($mode) {
	case 'upgrade':
		// Willkommen zum Update page. Anzeige, von und zu geupdatet wird. Informationen, dass ein backup erstellt wird.

        try {
            $sql    = "SELECT dbVersion FROM %%SYSTEM%%;";

            $dbVersion  = Database::get()->selectSingle($sql, array(), 'dbVersion');
        } catch (Exception $e) {
            $dbVersion  = 0;
        }

        $updates = array();


		$directoryIterator = new DirectoryIterator(ROOT_PATH . 'install/migrations/');
		/** @var $fileInfo DirectoryIterator */
		foreach ($directoryIterator as $fileInfo) {
			if (!$fileInfo->isFile() || !preg_match('/^migration_\d+/', $fileInfo->getFilename())) {
				continue;
			}

			$fileRevision = substr($fileInfo->getFilename(), 10, -4);

            if ($fileRevision <= $dbVersion || $fileRevision > DB_VERSION_REQUIRED) {
                continue;
            }

            $updates[$fileInfo->getFilename()] = str_replace('%PREFIX%', DB_PREFIX, file_get_contents($fileInfo->getPathname()));
		}

		$template->assign_vars(array(
			'file_revision' => DB_VERSION_REQUIRED,
			'sql_revision'  => $dbVersion,
            'updates'       => $updates,
			'header'        => $LNG['menu_upgrade']
		));

		$template->show('ins_update.tpl');
		break;
	case 'doupgrade':
		// TODO:Need a rewrite!
		require 'includes/config.php';

		// Create a Backup
        $sqlTableRaw  = Database::get()->nativeQuery("SHOW TABLE STATUS FROM `" . DB_NAME . "`;");
		$prefixCounts = strlen(DB_PREFIX);
		$dbTables     = array();
		foreach($sqlTableRaw as $table)
		{
			if (DB_PREFIX == substr($table['Name'], 0, $prefixCounts)) {
				$dbTables[] = $table['Name'];
			}
		}

		if (empty($dbTables))
		{
			throw new Exception('No tables found for dump.');
		}

        @set_time_limit(600);

		$fileName = '2MoonsBackup_' . date('Y_m_d_H_i_s', TIMESTAMP) . '.sql';
		$filePath = 'includes/backups/' . $fileName;
		require 'includes/classes/SQLDumper.class.php';
		$dump = new SQLDumper;
		$dump->dumpTablesToFile($dbTables, $filePath);

        try {
            $sql	= "SELECT dbVersion FROM %%SYSTEM%%;";

            $dbVersion	= Database::get()->selectSingle($sql, array(), 'dbVersion');
        } catch (Exception $e) {
            $dbVersion  = 0;
        }

		require_once ROOT_PATH.'install/upgrade.php';
		$revision = (int) $dbVersion;
		$fileList = array();
		while ($revision < DB_VERSION_REQUIRED) {
			$fileList[++$revision] = ROOT_PATH.'install/migrations/migration_'.$revision.'.sql';
		}
		if ($fileList) {
			runSqlUpgrade($fileList, DB_PREFIX, $dbTables, $dump, $filePath);
		}

        ClearCache();
        require_once 'includes/classes/Cronjob.class.php';
        Cronjob::reCalculateCronjobs();

		$template->assign_vars(array(
			'revision' => $revision,
			'header'   => $LNG['menu_upgrade'],
        ));
		$template->show('ins_doupdate.tpl');
        unlink($enableInstallToolFile);
		break;
	case 'install':
		$step = HTTP::_GP('step', 0);
		if (!in_array($step, INSTALL_STEPS[installStage()], true)) {
			HTTP::redirectTo('index.php');
		}
		switch ($step) {
			case 2:
				// [label, works, required, state when it does not]
				$checks = array(
					array(sprintf($LNG['req_php'], INSTALL_PHP_VERSION), version_compare(PHP_VERSION, INSTALL_PHP_VERSION, '>='), true, PHP_VERSION),
					array($LNG['req_pdo'], class_exists('PDO') && in_array('mysql', PDO::getAvailableDrivers()), true, $LNG['req_missing']),
					array($LNG['req_gd'], extension_loaded('gd'), false, $LNG['req_missing']),
				);
				clearstatcache();
				foreach (array('cache/', 'cache/templates/', 'cache/sessions/', 'includes/') as $dir) {
					$found = file_exists(ROOT_PATH . $dir) || @mkdir(ROOT_PATH . $dir);
					$checks[] = array(sprintf($LNG['req_writable'], $dir), $found && is_writable(ROOT_PATH . $dir), true, $LNG[$found ? 'req_not_writable' : 'req_missing']);
				}
				$found = file_exists(ROOT_PATH . 'includes/config.php') || @touch(ROOT_PATH . 'includes/config.php');
				$checks[] = array(sprintf($LNG['req_writable'], 'includes/config.php'), $found && is_writable(ROOT_PATH . 'includes/config.php'), true, $LNG[$found ? 'req_not_writable' : 'req_missing']);

				$ready = true;
				foreach ($checks as &$check) {
					list($label, $ok, $required, $problem) = $check;
					$ready = $ready && ($ok || !$required);
					$check = array('label' => $label, 'ok' => $ok, 'required' => $required, 'state' => $ok ? $LNG['req_ok'] : $problem);
				}
				unset($check);
				$template->assign(array('checks' => $checks, 'ready' => $ready));
				$template->show('ins_req.tpl');
				break;
			case 3:
                $template->assign(array(
                    'host'     => getenv('DB_HOST'),
                    'user'     => getenv('DB_USER'),
                    'dbname'   => getenv('DB_NAME'),
                ));
				$template->show('ins_form.tpl');
				break;
			case 4:
				$host   = HTTP::_GP('host', '');
				$port   = HTTP::_GP('port', 3306);
				// As typed: HTTP::_GP would turn the & or the quotes of a password into HTML entities.
				$user   = trim((string) ($_POST['user'] ?? ''));
				$userpw = (string) ($_POST['passwort'] ?? '');
				$dbname = trim((string) ($_POST['dbname'] ?? ''));
				$prefix = HTTP::_GP('prefix', 'uni1_');
				$template->assign(array(
					'host'   => $host,
					'port'   => $port,
					'user'   => $user,
					'dbname' => $dbname,
					'prefix' => $prefix,));
				$error = '';
				$detail = '';
				if (empty($dbname)) {
					$error = $LNG['step2_db_no_dbname'];
				} elseif (strlen($prefix) > 36) {
					$error = $LNG['step2_db_too_long'];
				} elseif (!preg_match('/^(?:[a-z_][a-z0-9_]*)?$/iD', $prefix)) {
					$error = $LNG['step2_prefix_invalid'];
				} elseif (!(@touch(ROOT_PATH . 'includes/config.php') && is_writable(ROOT_PATH . 'includes/config.php'))) {
					$error = $LNG['step2_conf_op_fail'];
				} else {
					$blowfish = substr(str_shuffle('./0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 22);
					// The values go between single quotes: a password may hold a quote or a backslash.
					$values = array_map(static function ($value) {
						return addcslashes((string) $value, "'\\");
					}, array($host, $port, $user, $userpw, $dbname, $prefix, $blowfish));
					file_put_contents(ROOT_PATH . 'includes/config.php', vsprintf(file_get_contents('includes/config.sample.php'), $values));
					try {
						if (Database::get()->nativeQuery("SHOW TABLES LIKE '" . addcslashes($prefix, '_') . "%';")) {
							$error = $LNG['step2_db_not_empty'];
						}
					} catch (Exception $e) {
						$error = $LNG['step2_db_con_fail'];
						$detail = $e->getMessage();
					}
					if ($error !== '') {
						unlink(ROOT_PATH . 'includes/config.php');
					}
				}
				if ($error !== '') {
					$template->assign(array('error' => $error, 'detail' => $detail));
					$template->show('ins_form.tpl');
					exit;
				}
				@touch(ROOT_PATH . "includes/error.log");
				HTTP::redirectTo('index.php?mode=install&step=5');
				break;
			case 5:
				$template->show('ins_step5.tpl');
				break;
			case 6:
				$db = Database::get();
				$installSQL      = file_get_contents('install/install.sql');
				$installVersion  = file_get_contents('install/VERSION');
				$installRevision = 0;
				preg_match('!\$' . 'Id: install.sql ([0-9]+)!', $installSQL, $match);
				$installVersion = explode('.', $installVersion);

				if (isset($match[1]))
				{
					$installRevision   = (int)$match[1];
					$installVersion[2] = $installRevision;
				}
				else
				{
					$installRevision = (int)$installVersion[2];
				}

				$installVersion = implode('.', $installVersion);
				try {
					// One statement at a time: in a single query, only an error in the first one would be seen.
					require_once ROOT_PATH.'scripts/split_sql_statements.php';
					foreach (splitSqlStatements(str_replace(array(
						'%PREFIX%',
						'%VERSION%',
						'%REVISION%',
                        '%DB_VERSION%'
					), array(
						DB_PREFIX,
						$installVersion,
						$installRevision,
                        DB_VERSION_REQUIRED
					), $installSQL)) as $statement) {
						$db->nativeQuery($statement);
					}

					$config = Config::get(Universe::current());
					$config->timezone			= @date_default_timezone_get();
					$config->lang	 			= $LNG->getLanguage();
					$config->OverviewNewsText	= $LNG['sql_welcome'] . $installVersion;
					$config->uni_name			= $LNG['fcm_universe'] . ' ' . Universe::current();
					$config->close_reason		= $LNG['sql_close_reason'];

					unset($installSQL, $installRevision, $installVersion);

					$config->save();

					HTTP::redirectTo('index.php?mode=install&step=7');
				}
				catch (Exception $e) {
					require 'includes/config.php';
					@unlink('includes/config.php');
					$template->assign(array(
						'host'    => $database['host'],
						'port'    => $database['port'],
						'user'    => $database['user'],
						'dbname'  => $database['databasename'],
						'prefix'  => $database['tableprefix'],
						'error'   => $LNG['step3_db_error'],
						'detail'  => $e->getMessage(),
					));
					$template->show('ins_form.tpl');
					exit;
				}
				break;
			case 7:
                $template->assign(array(
                    'name'     => getenv('ADMIN_NAME'),
                    'mail'     => getenv('ADMIN_MAIL'),
                ));
				$template->show('ins_acc.tpl');
				break;
			case 8:
				$username	= HTTP::_GP('username', '', UTF8_SUPPORT);
				$password	= HTTP::_GP('password', '', true);
				$mail		= HTTP::_GP('email', '');
				// Get Salt.
				require 'includes/config.php';
				require 'includes/vars.php';

				$hashPassword = PlayerUtil::cryptPassword($password);

				if (empty($username) || empty($password) || empty($mail)) {
					$template->assign(array(
						'error'		=> $LNG['step8_need_fields'],
						'name'		=> $username,
						'mail'		=> $mail,
					));
					$template->show('ins_acc.tpl');
					exit;
				}

				list($userId, $planetId) = PlayerUtil::createPlayer(Universe::current(), $username, $hashPassword, $mail, $LNG->getLanguage(), 1, 1, 2, 'Bob', AUTH_ADM);
				Lairs::createAccounts(Universe::current());
				// The lairs of the default target are in place from the start.
				$lairTemplate = Lairs::settings(Universe::current());
				if ($lairTemplate && $lairTemplate['target'] > 0) {
					try {
						Lairs::sync(Universe::current(), (int) $lairTemplate['target']);
					} catch (DomainException $e) {
						// Corsairs module off: the lairs come with the first save of the target in admin.
					}
				}

				$session	= Session::create();
				$session->userId		= $userId;
				$session->adminAccess	= 1;

				@unlink($enableInstallToolFile);
				$template->assign('unlocked', is_file($enableInstallToolFile));
				$template->show('ins_step8.tpl');
				break;
		}
		break;
	default:
		$template->assign('stage', installStage());
		$template->show('ins_intro.tpl');
		break;
}
