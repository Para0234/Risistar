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
 
class Log
{
	private $data	= array();

	function __construct($mode) {
		$this->data['mode']		= $mode;
		$this->data['admin']	= Session::load()->userId;
		$this->data['uni']		= Universe::getEmulated();
	}
	public function __set($key, $value){
		$this->data[$key] = $value;
	}
	public function __get($key){
        return $this->__isset($key) ? $this->data[$key] : null;
    }
	public function __isset($key){
        return isset($this->data[$key]);
    }
	/** A change of settings (mode 3) with only the values that changed; nothing when none did. */
	public static function settings(array $before, array $after): void
	{
		$old = $new = array();
		foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
			if ((string) ($before[$key] ?? '') !== (string) ($after[$key] ?? '')) {
				$old[$key] = $before[$key] ?? '';
				$new[$key] = $after[$key] ?? '';
			}
		}
		if (empty($old)) {
			return;
		}
		$log = new self(3);
		$log->target = 1;
		$log->old = $old;
		$log->new = $new;
		$log->save();
	}

	public static function redact(array $values): array
	{
		foreach (['smtp_pass', 'smtp_user', 'capprivate', 'cappublic', 'ts_password', 'password'] as $key) {
			if (array_key_exists($key, $values)) {
				$values[$key] = '••••';
			}
		}
		return $values;
	}

	function save() {
		$data = serialize([self::redact((array) $this->old), self::redact((array) $this->new)]);
		$uni = (empty($this->data['universe']) ? $this->data['uni'] : $this->data['universe']);
		$GLOBALS['DATABASE']->query("INSERT INTO ".LOG." (`id`,`mode`,`admin`,`target`,`time`,`data`,`universe`) VALUES 
		(NULL , ".$GLOBALS['DATABASE']->sql_escape($this->data['mode']).", ".$GLOBALS['DATABASE']->sql_escape($this->data['admin']).", '".$GLOBALS['DATABASE']->sql_escape($this->data['target'])."', ".TIMESTAMP." , '".$GLOBALS['DATABASE']->sql_escape($data)."', '".$uni."');");
	}
}