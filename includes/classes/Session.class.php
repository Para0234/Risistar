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

class Session
{
	static private $obj = NULL;
	static private $iniSet	= false;
	private $data = NULL;
	/** Not serialized (see __sleep): only lives for the current request. */
	private $closed = false;

	/** Seconds between two writes of the session row and users.onlinetime for one session. */
	const DB_WRITE_INTERVAL = 60;

	/**
	 * Set PHP session settings
	 *
	 * @return bool
	 */

	static public function init()
	{
		if(self::$iniSet === true)
		{
			return false;
		}
		self::$iniSet = true;

		@ini_set('session.use_cookies', '1');
		@ini_set('session.use_only_cookies', '1');
		@ini_set('session.use_trans_sid', 0);
		@ini_set('session.auto_start', '0');
		@ini_set('session.serialize_handler', 'php');  
		@ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
		@ini_set('session.gc_probability', '1');
		@ini_set('session.gc_divisor', '1000');
		@ini_set('session.bug_compat_warn', '0');
		@ini_set('session.bug_compat_42', '0');
		@ini_set('session.cookie_httponly', true);
		@ini_set('session.cookie_samesite', 'Lax');
		@ini_set('session.save_path', CACHE_PATH.'sessions');
		@ini_set('upload_tmp_dir', CACHE_PATH.'sessions');
		
		$HTTP_ROOT = MODE === 'INSTALL' ? dirname(HTTP_ROOT) : HTTP_ROOT;
		
		@session_set_cookie_params(SESSION_LIFETIME, $HTTP_ROOT, NULL, HTTPS, true);
		@session_cache_limiter('nocache');
		@session_name('2Moons');

		return true;
	}

	static private function getTempPath()
	{
		require_once 'includes/libs/wcf/BasicFileUtil.class.php';
		return BasicFileUtil::getTempFolder();
	}


	/**
	 * Create an empty session
	 *
	 * @return String
	 */

	static public function getClientIp()
    {
		if(!empty($_SERVER['HTTP_CLIENT_IP']))
        {
            $ipAddress = $_SERVER['HTTP_CLIENT_IP'];
        }
		elseif(!empty($_SERVER['HTTP_X_FORWARDED_FOR']))
        {
			$ipAddress = $_SERVER['HTTP_X_FORWARDED_FOR'];
        }
        elseif(!empty($_SERVER['HTTP_X_FORWARDED']))
        {
			$ipAddress = $_SERVER['HTTP_X_FORWARDED'];
        }
        elseif(!empty($_SERVER['HTTP_FORWARDED_FOR']))
        {
			$ipAddress = $_SERVER['HTTP_FORWARDED_FOR'];
        }
        elseif(!empty($_SERVER['HTTP_FORWARDED']))
        {
			$ipAddress = $_SERVER['HTTP_FORWARDED'];
        }
        elseif(!empty($_SERVER['REMOTE_ADDR']))
        {
			$ipAddress = $_SERVER['REMOTE_ADDR'];
        }
        else
        {
			$ipAddress = 'UNKNOWN';
        }
        return $ipAddress;
	}

	/**
	 * Create an empty session
	 *
	 * @return Session
	 */

	static public function create()
	{
		if(!self::existsActiveSession())
		{
			self::$obj	= new self;
			GameRequest::session(array(self::$obj, 'save'));

			@session_start();
		}

		return self::$obj;
	}

	/**
	 * Wake an active session
	 *
	 * @return Session
	 */

	static public function load()
	{
		if(!self::existsActiveSession())
		{
			self::init();
			@session_start();
			if(isset($_SESSION['obj']))
			{
				self::$obj	= unserialize($_SESSION['obj']);
				GameRequest::session(array(self::$obj, 'save'));
			}
			else
			{
				self::create();
			}
		}

		return self::$obj;
	}

	/**
	 * Check if an active session exists
	 *
	 * @return bool
	 */

	static public function existsActiveSession()
	{
		return isset(self::$obj);
	}

	public function __construct()
	{
		self::init();
	}

	public function __sleep()
	{
		return array('data');
	}

	public function __wakeup()
	{

	}

	public function __set($name, $value)
	{
		$this->data[$name]	= $value;
	}

	public function __get($name)
	{
		if(isset($this->data[$name]))
		{
			return $this->data[$name];
		}
		else
		{
			return NULL;
		}
	}

	public function __isset($name)
	{
		return isset($this->data[$name]);
	}

	/** Id of the PHP session (unit tests pin it: PHP refuses a new id once output has started). */
	protected function sessionId()
	{
		return session_id();
	}

	/**
	 * Release the PHP session lock for the rest of the request without writing anything back
	 * (cronjob.php: a long job must not block the player's pages).
	 */
	public function close()
	{
		$this->closed = true;
		if (session_status() === PHP_SESSION_ACTIVE) {
			@session_write_close();
		}
	}

	/**
	 * True when the session row and users.onlinetime were written less than DB_WRITE_INTERVAL
	 * seconds ago for the same account, address and browser.
	 */
	public function isDbWriteFresh($userIpAddress, $userClient, $now = TIMESTAMP)
	{
		if (empty($this->data['dbWrite']) || !is_array($this->data['dbWrite'])) {
			return false;
		}

		$last = $this->data['dbWrite'];

		return isset($last['time'], $last['userId'], $last['userIp'], $last['userClient'])
			&& $last['userId'] == $this->data['userId']
			&& $last['userIp'] === $userIpAddress
			&& $last['userClient'] === $userClient
			&& $now >= $last['time']
			&& $now - $last['time'] < self::DB_WRITE_INTERVAL;
	}

	public function save()
	{
	    // cronjob.php released the session: the page that asked for the job already saved it.
	    if($this->closed) {
	        return;
	    }

	    // do not save an empty session
	    $sessionId = $this->sessionId();
	    if(empty($sessionId)) {
	        return;
	    }

	    // sessions require an valid user.
	    if(empty($this->data['userId'])) {
	        $this->delete();
		  return;
	    }
        $userIpAddress = self::getClientIp();
		$userClient    = isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : 'CLI';

		$db		= Database::get();

		// Kept in the PHP session: read from the table only once, for sessions saved before it was kept.
		$created = isset($this->data['created']) ? $this->data['created'] : NULL;
		if(empty($created)) {
			$sql_created = 'SELECT created FROM %%SESSION%% WHERE sessionID = :sessionId AND userID = :userId;';

			$created = $db->selectSingle($sql_created, array(
				':sessionId'	=> $sessionId,
				':userId'		=> $this->data['userId'],
			), 'created');
		}

		if(empty($created)) { $created = time(); }
		$this->data['created'] = $created;

		// The session row and users.onlinetime are written at most once a minute per session
		// (a new session, another account, address or browser is written at once). Planet
		// activity in the galaxy comes from planets.last_update and is not affected.
		if(!$this->isDbWriteFresh($userIpAddress, $userClient)) {
			$ownTransaction = $db->getTransactionDepth() === 0;
			if($ownTransaction) {
				$db->beginTransaction();
			}

			try {
				$sql	= 'REPLACE INTO %%SESSION%% SET
				sessionID	= :sessionId,
				userID		= :userId,
				lastonline	= :lastActivity,
				created		= :created,
				userIP		= :userAddress;';

				$db->replace($sql, array(
					':sessionId'	=> $sessionId,
					':userId'		=> $this->data['userId'],
					':lastActivity'	=> TIMESTAMP,
					':created'	=> $created,
					':userAddress'	=> $userIpAddress,
				));


				$sql = 'UPDATE %%USERS%% SET
				onlinetime	= :lastActivity,
				user_lastip = :userAddress,
				user_lastclient = :userClient
				WHERE
				id = :userId;';

				$db->update($sql, array(
				   ':userAddress'	=> $userIpAddress,
				   ':lastActivity'	=> TIMESTAMP,
				   ':userClient'	=> $userClient,
				   ':userId'		=> $this->data['userId'],
				));
				// Remove multisessions
				if(PREVENT_MULTISESSIONS == true) {
					$sql	= 'DELETE FROM %%SESSION%% WHERE (userID = :userId AND sessionID != :sessionId);';
					$db->delete($sql, array(
						':userId'	=> $this->data['userId'],
						':sessionId'	=> $sessionId,
					)); }

				if($ownTransaction) {
					$db->commit();
				}
			} catch (\Throwable $error) {
				if($ownTransaction) {
					$db->rollBack();
				}
				throw $error;
			}

			$this->data['dbWrite'] = array(
				'time'			=> TIMESTAMP,
				'userId'		=> $this->data['userId'],
				'userIp'		=> $userIpAddress,
				'userClient'	=> $userClient,
			);
		}


		// Remove old sessions
		if($created + SESSION_LIFETIME < time()) {
			$sql	= 'DELETE FROM %%SESSION%% WHERE (userID = :userId AND sessionID = :sessionId);';

		$db->delete($sql, array(
			':userId'		=> $this->data['userId'],
			':sessionId'	=> $sessionId,
		));}


		$this->data['lastActivity']  = TIMESTAMP;
		$this->data['sessionId']	 = $sessionId;
		$this->data['userIpAddress'] = $userIpAddress;
		$this->data['requestPath']	 = $this->getRequestPath();

		$_SESSION['obj']	= serialize($this);

		@session_write_close();
	}

	public function delete()
	{
		$sql	= 'DELETE FROM %%SESSION%% WHERE sessionID = :sessionId;';
		$db		= Database::get();

		$db->delete($sql, array(
			':sessionId'	=> session_id(),
		));

		@session_destroy();
	}

	public function isValidSession()
	{
		// if($this->compareIpAddress($this->data['userIpAddress'], self::getClientIp(), COMPARE_IP_BLOCKS) === false)
		// {
			// return false;
		// }
      	//This right here was an attempt to fix the game after going to PHP 7.4 ; It breaks the Cronjobs, so DO NOT UNCOMMENT IF YOU DON'T KNOW WHAT YOU ARE DOING
		//ClearCache();

		if(isset($_GET['page']) && $_GET['page']=="raport" && isset($_GET['raport']) && count($_GET)==2 && MODE === 'INGAME') {
		$this->data['lastActivity']=time(); } else { if(!isset($_SESSION["obj"])) { return false; } }

		
		if($this->data['lastActivity'] < TIMESTAMP - SESSION_LIFETIME)
		{
			return false;
		}

		$sql = 'SELECT COUNT(*) as record FROM %%SESSION%% WHERE sessionID = :sessionId;';
		$db		= Database::get();

		$sessionCount = $db->selectSingle($sql, array(
			':sessionId'	=> session_id(),
		), 'record');

		if($sessionCount == 0)
		{
			return false;
		}

		return true;
	}
	public function selectActivePlanet()
	{
		$httpData	= HTTP::_GP('cp', 0);

		if(!empty($httpData))
		{
			$sql	= 'SELECT id FROM %%PLANETS%% WHERE id = :planetId AND id_owner = :userId;';

			$db	= Database::get();
			$planetId	= $db->selectSingle($sql, array(
				':userId'	=> $this->data['userId'],
				':planetId'	=> $httpData,
			), 'id');

			if(!empty($planetId))
			{
				$this->data['planetId']	= $planetId;
			}
		}
	}

	private function getRequestPath()
	{
		return HTTP_ROOT.(!empty($_SERVER['QUERY_STRING']) ? '?'.$_SERVER['QUERY_STRING'] : '');
	}
	
	private function compareIpAddress($ip1, $ip2, $blockCount)
	{
		if (strpos($ip2, ':') !== false && strpos($ip1, ':') !== false)
		{
			$s_ip = $this->short_ipv6($ip1, $blockCount);
			$u_ip = $this->short_ipv6($ip2, $blockCount);
		}
		else
		{
			$s_ip = implode('.', array_slice(explode('.', $ip1), 0, $blockCount));
			$u_ip = implode('.', array_slice(explode('.', $ip2), 0, $blockCount));
		}
		
		return ($s_ip == $u_ip);
	}

	private function short_ipv6($ip, $length)
	{
		if ($length < 1)
		{
			return '';
		}

		$blocks = substr_count($ip, ':') + 1;
		if ($blocks < 9)
		{
			$ip = str_replace('::', ':' . str_repeat('0000:', 9 - $blocks), $ip);
		}
		if ($ip[0] == ':')
		{
			$ip = '0000' . $ip;
		}
		if ($length < 4)
		{
			$ip = implode(':', array_slice(explode(':', $ip), 0, 1 + $length));
		}

		return $ip;
	}
}
