<?php

class LanguageBuildCache implements BuildCache
{
	/** Languages actively maintained and exposed to players. */
	public const ENABLED_LANGUAGES = array('fr');

	public function buildCache()
	{
		$languagePath	= ROOT_PATH.'language/';
		$languages		= array();

		foreach (self::ENABLED_LANGUAGES as $Lang)
		{
			$path = $languagePath.$Lang.'/LANG.cfg';
			if (!is_file($path)) {
				continue;
			}
			ob_start();
			$Language = array();
			require $path;
			ob_end_clean();
			if (isset($Language['name'])) {
				$languages[$Lang] = $Language['name'];
			}
		}
		return $languages;
	}
}
