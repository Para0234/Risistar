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

require_once __DIR__ . '/AssetRevision.class.php';

#[\AllowDynamicProperties]
class template extends Smarty
{
	protected $window	= 'full';
	public $jsscript	= array();
	public $script		= array();
	
	function __construct()
	{	
		parent::__construct();
		$this->smartySettings();
	}

	private function smartySettings()
	{
		$this->setForceCompile(false);
		$this->setMergeCompiledIncludes(true);
		$this->setCompileCheck(true);#Set false for production!
		// Templates are only compiled. A second, cached copy of a page broke it ("Unable to find template function")
		// as soon as its compiled file was removed on its own.
		$this->setCaching(Smarty::CACHING_OFF);
		$this->setCompileDir(is_writable(CACHE_PATH) ? CACHE_PATH : $this->getTempPath());
		$this->setCacheDir($this->getCompileDir().'templates');
		$this->setTemplateDir('styles/templates/');
		$this->addPluginsDir(ROOT_PATH . 'includes/smarty/plugins/');
		$this->muteUndefinedOrNullWarnings();
	}

	private function getTempPath()
	{
		$this->setForceCompile(true);
		$this->setCaching(Smarty::CACHING_OFF);

		require_once 'includes/libs/wcf/BasicFileUtil.class.php';
		return BasicFileUtil::getTempFolder();
	}
		
	public function assign_vars($var, $nocache = true) 
	{		
		parent::assign($var, NULL, $nocache);
	}

	public function loadscript($script)
	{
		$this->jsscript[]			= substr($script, 0, -3);
	}

	public function execscript($script)
	{
		$this->script[]				= $script;
	}
	
	private function adm_main()
	{
		global $LNG, $USER;
		
		$dateTimeServer		= new DateTime("now");
		if(isset($USER['timezone'])) {
			try {
				$dateTimeUser	= new DateTime("now", new DateTimeZone($USER['timezone']));
			} catch (Exception $e) {
				$dateTimeUser	= $dateTimeServer;
			}
		} else {
			$dateTimeUser	= $dateTimeServer;
		}

		$config	= Config::get();
		$existingBodyClass = (string) $this->getTemplateVars('bodyclass');
		$bodyClass = $existingBodyClass !== '' ? $existingBodyClass : 'full';

		$admSession = Session::load();
		$admShowShell = ($admSession->adminAccess == 1) && ($bodyClass !== 'standalone');
		$admPage = defined('ADMIN_ROUTE') ? ADMIN_ROUTE : HTTP::_GP('page', '');
		if ($admPage === '') {
			$admPage = 'overview';
		}

		$admSupportTicks = 0;
		$admAvailableUnis = array();
		$admCurrentUni = 1;
		if ($admShowShell) {
			$admCurrentUni = (int) Universe::getEmulated();
			if (isset($GLOBALS['DATABASE']) && defined('TICKETS')) {
				$admSupportTicks = (int) $GLOBALS['DATABASE']->getFirstCell(
					"SELECT COUNT(*) FROM ".TICKETS." WHERE universe = ".$admCurrentUni." AND status = 0;"
				);
			}
			foreach (Universe::availableUniverses() as $uniId) {
				$uniCfg = Config::get($uniId);
				$admAvailableUnis[$uniId] = sprintf('%s (ID: %d)', $uniCfg->uni_name, $uniId);
			}
			ksort($admAvailableUnis);
		}

		$admNav = array('groups' => array(), 'tabs' => array(), 'actions' => array(), 'title' => '');
		if ($admShowShell) {
			require_once __DIR__.'/AdminNav.class.php';
			$admNav = AdminNav::build($admPage, (int) ($USER['authlevel'] ?? 0), (int) ($USER['id'] ?? 0),
				session_id(), $admSupportTicks);
		}

		$this->assign_vars(array(
			'scripts'			=> $this->script,
			'title'				=> $config->game_name.' - '.$LNG['adm_cp_title'],
			'fcm_info'			=> $LNG['fcm_info'],
			'lang'				=> $LNG->getLanguage(),
			'REV'				=> AssetRevision::current($config->VERSION),
			'date'				=> explode("|", date('Y\|n\|j\|G\|i\|s\|Z', TIMESTAMP)),
			'Offset'			=> $dateTimeUser->getOffset() - $dateTimeServer->getOffset(),
			'VERSION'			=> $config->VERSION,
			'dpath'				=> 'styles/theme/gow/',
			'bodyclass'			=> $bodyClass,
			'adm_show_shell'	=> $admShowShell,
			'adm_page'			=> $admPage,
			'adm_search'		=> HTTP::_GP('search', ''),
			'adm_mode'			=> HTTP::_GP('mode', ''),
			'adm_token'         => adminToken(),
			'adm_sid'			=> session_id(),
			'adm_user_id'		=> (int) ($USER['id'] ?? 0),
			'adm_username'		=> (string) ($USER['username'] ?? ''),
			'adm_authlevel'		=> (int) ($USER['authlevel'] ?? 0),
			'adm_support_ticks'	=> $admSupportTicks,
			'adm_available_unis'=> $admAvailableUnis,
			'adm_current_uni'	=> $admCurrentUni,
			'adm_multi_uni'		=> count($admAvailableUnis) > 1,
			'adm_game_name'		=> $config->game_name,
			'adm_nav'			=> $admNav,
		));
	}
	
	public function show($file)
	{		
		global $LNG, $THEME;

		if($THEME->isCustomTPL($file))
		{
			$this->setTemplateDir($THEME->getTemplatePath());
		}

		$tplDir	= $this->getTemplateDir();
			
		if(MODE === 'INSTALL') {
			$this->setTemplateDir($tplDir[0].'install/');
		} elseif(MODE === 'ADMIN') {
			$this->setTemplateDir($tplDir[0].'adm/');
			$this->adm_main();
		}

		$this->assign_vars(array(
			'scripts'		=> $this->jsscript,
			'execscript'	=> implode("\n", $this->script),
		));

		$this->assign_vars(array(
			'LNG'			=> $LNG,
		), false);
		
		$this->compile_id	= $LNG->getLanguage();
		
		parent::display($file);
	}
	
	public function display($file = NULL, $cache_id = NULL, $compile_id = NULL, $parent = NULL)
	{
		global $LNG;
		$this->compile_id	= $LNG->getLanguage();
		parent::display($file);
	}
	
	public function gotoside($dest, $time = 3)
	{
		$this->assign_vars(array(
			'gotoinsec'	=> $time,
			'goto'		=> $dest,
		));
	}
	
	public function message($mes, $dest = false, $time = 3, $Fatal = false)
	{
		global $LNG, $THEME;
	
		$this->assign_vars(array(
			'mes'		=> $mes,
			'fcm_info'	=> $LNG['fcm_info'],
			'Fatal'		=> $Fatal,
            'dpath'		=> $THEME->getTheme(),
		));
		
		$this->gotoside($dest, $time);
		$this->show('error_message_body.tpl');
	}
	
	public static function printMessage($Message, $fullSide = true, $redirect = NULL) {
		$template	= new self;
		if(!isset($redirect)) {
			$redirect	= array(false, 0);
		}
		
		$template->message($Message, $redirect[0], $redirect[1], !$fullSide);
		exit;
	}
	
    /**
    * Workaround  for new Smarty Method to add custom props...
    */

    public function __get($name)
    {
        $allowed = array(
			'template_dir' => 'getTemplateDir',
			'config_dir' => 'getConfigDir',
			'plugins_dir' => 'getPluginsDir',
			'compile_dir' => 'getCompileDir',
			'cache_dir' => 'getCacheDir',
        );

        if (isset($allowed[$name])) {
            return $this->{$allowed[$name]}();
        } else {
            return $this->{$name};
        }
    }
	
    public function __set($name, $value)
    {
        $allowed = array(
			'template_dir' => 'setTemplateDir',
			'config_dir' => 'setConfigDir',
			'plugins_dir' => 'setPluginsDir',
			'compile_dir' => 'setCompileDir',
			'cache_dir' => 'setCacheDir',
        );

        if (isset($allowed[$name])) {
            $this->{$allowed[$name]}($value);
        } else {
            $this->{$name} = $value;
        }
    }
}
