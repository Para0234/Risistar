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

class ShowBuddyListPage extends AbstractGamePage
{
	public static $requireModule = MODULE_BUDDYLIST;

	function __construct() 
	{
		parent::__construct();
	}
	
	function request()
	{
		global $USER, $LNG;
		
		$this->initTemplate();
		$this->setWindow('popup');
		
		$id	= HTTP::_GP('id', 0);
		
		if($id == $USER['id'])
		{
			$this->printMessage($LNG['bu_cannot_request_yourself']);
		}
		
		$db = Database::get();

        $sql = "SELECT COUNT(*) as count FROM %%BUDDY%% WHERE (sender = :userID AND owner = :friendID) OR (owner = :userID AND sender = :friendID);";
        $exists = $db->selectSingle($sql, array(
            ':userID'	=> $USER['id'],
            ':friendID'  => $id
        ), 'count');

		if($exists != 0)
		{
			$this->printMessage($LNG['bu_request_exists']);
		}
		
		$userData = $this->friend($id);

		$this->assign(array(
			'username'	=> $userData['username'],
			'galaxy'	=> $userData['galaxy'],
			'system'	=> $userData['system'],
			'planet'	=> $userData['planet'],
			'id'		=> $id,
		));
		
		$this->display('page.buddyList.request.tpl');
	}
	
	/** The player asked as a friend, in the current universe; the game's message when there is none. */
	private function friend(int $id): array
	{
		global $LNG;
		$row = Database::get()->selectSingle("SELECT username, galaxy, `system`, planet, lang FROM %%USERS%%
			WHERE id = :friendID AND universe = :universe;", array(
			':friendID'	=> $id,
			':universe'	=> Universe::current(),
		));
		if (empty($row)) {
			$this->printMessage($LNG['pl_not_exists']);
		}
		return $row;
	}

	function send()
	{
		$this->requirePost('game.php?page=buddyList');
		global $USER, $LNG;
		
		$this->initTemplate();
		$this->setWindow('popup');
		$this->tplObj->execscript('window.setTimeout(parent.$.fancybox.close, 2000);');
		
		$id		= HTTP::_GP('id', 0);
		$text	= HTTP::_GP('text', '', UTF8_SUPPORT);

		if($id == $USER['id'])
		{
			$this->printMessage($LNG['bu_cannot_request_yourself']);
		}

        $db = Database::get();
        $row = $this->friend($id);

        $sql = "SELECT COUNT(*) as count FROM %%BUDDY%% WHERE (sender = :userID AND owner = :friendID) OR (owner = :userID AND sender = :friendID);";
        $exists = $db->selectSingle($sql, array(
            ':userID'	=> $USER['id'],
            ':friendID'  => $id
        ), 'count');

        if($exists != 0)
		{
			$this->printMessage($LNG['bu_request_exists']);
		}

        $sql = "INSERT INTO %%BUDDY%% SET sender = :userID,	owner = :friendID, universe = :universe;";
        $db->insert($sql, array(
            ':userID'	=> $USER['id'],
            ':friendID'  => $id,
            ':universe' => Universe::current()
        ));

        $buddyID	= $db->lastInsertId();

		$sql = "INSERT INTO %%BUDDY_REQUEST%% SET id = :buddyID, text = :text;";
        $db->insert($sql, array(
            ':buddyID'  => $buddyID,
            ':text' => $text
        ));

		PlayerTelemetry::action('buddy.request', target: $id, ref: $buddyID);
		
		$Friend_LNG = $LNG;
		
		if($USER['lang'] != $row['lang']){
			$Friend_LNG = new Language($row['lang']);
			$Friend_LNG->includeData(array('INGAME'));
		}
		
        PlayerUtil::sendMessage($id, $USER['id'], $USER['username'], 1, $Friend_LNG['bu_new_request_title'], sprintf($Friend_LNG['bu_new_request_body'], $row['username'], $USER['username']), TIMESTAMP);

		$this->printMessage($LNG['bu_request_send']);
	}
	
	function delete()
	{
		$this->requirePost('game.php?page=buddyList');
		global $USER, $LNG;
		
		$id	= HTTP::_GP('id', 0);
		$db = Database::get();

        $sql = "SELECT IF(sender = :userID, owner, sender) AS friend FROM %%BUDDY%% WHERE id = :id AND (sender = :userID OR owner = :userID);";
        $friend = $db->selectSingle($sql, array(
            ':id'  => $id,
            ':userID' => $USER['id']
        ), 'friend');

        if($friend)
		{
			$sql = "SELECT COUNT(*) as count FROM %%BUDDY_REQUEST%% WHERE id = :id;";
            $isRequest = $db->selectSingle($sql, array(
                ':id'  => $id
            ), 'count');
			
			if($isRequest)
			{
                $sql = "SELECT u.username, u.id, u.lang FROM %%BUDDY%% b INNER JOIN %%USERS%% u ON u.id = IF(b.sender = :userID,b.owner,b.sender) WHERE b.id = :id;";
                $requestData = $db->selectSingle($sql, array(
                    ':id'       => $id,
                    'userID'    => $USER['id']
                ));
				
				$Enemy_LNG = $LNG;
				
				if($USER['lang'] != $requestData['lang']){
					$Enemy_LNG = new Language($requestData['lang']);
					$Enemy_LNG->includeData(array('INGAME'));
				}

				PlayerUtil::sendMessage($requestData['id'], $USER['id'], $USER['username'], 1, $Enemy_LNG['bu_rejected_request_title'], sprintf($Enemy_LNG['bu_rejected_request_body'], $requestData['username'], $USER['username']), TIMESTAMP);
			}

            $sql = "DELETE b.*, r.* FROM %%BUDDY%% b LEFT JOIN %%BUDDY_REQUEST%% r USING (id) WHERE b.id = :id;";
            $db->delete($sql, array(
                ':id'       => $id,
            ));
			if ($db->rowCount()) {
				PlayerTelemetry::action('buddy.delete', target: $friend, ref: $id);
			}
        }
		$this->redirectTo("game.php?page=buddyList");
	}
	
	function accept()
	{
		$this->requirePost('game.php?page=buddyList');
		global $USER, $LNG;
		
		$id	= HTTP::_GP('id', 0);
		$db = Database::get();

        $sql = "DELETE r FROM %%BUDDY_REQUEST%% r INNER JOIN %%BUDDY%% b ON b.id = r.id WHERE r.id = :id AND b.owner = :userID;";
        $db->delete($sql, array(
            ':id'       => $id,
            ':userID'   => $USER['id']
        ));

        if($db->rowCount() == 0)
        {
            $this->redirectTo("game.php?page=buddyList");
        }

        $sql = "SELECT sender, u.username, u.lang FROM %%BUDDY%% b INNER JOIN %%USERS%% u ON sender = u.id WHERE b.id = :id;";
        $sender = $db->selectSingle($sql, array(
            ':id'       => $id
        ));
		PlayerTelemetry::action('buddy.accept', target: $sender['sender'], ref: $id);
		
		$Friend_LNG = $LNG;
		
		if($USER['lang'] != $sender['lang']){
			$Friend_LNG = new Language($sender['lang']);
			$Friend_LNG->includeData(array('INGAME'));
		}

		PlayerUtil::sendMessage($sender['sender'], $USER['id'], $USER['username'], 1, $Friend_LNG['bu_accepted_request_title'], sprintf($Friend_LNG['bu_accepted_request_body'], $sender['username'], $USER['username']), TIMESTAMP);

		$this->redirectTo("game.php?page=buddyList");
	}
	
	function show()
	{
		global $USER;
		
		$db = Database::get();
        $sql = "SELECT a.sender, a.id as buddyid, b.id, b.username, b.onlinetime, b.galaxy, b.system, b.planet, b.ally_id, c.ally_name, d.text
		FROM (%%BUDDY%% as a, %%USERS%% as b) LEFT JOIN %%ALLIANCE%% as c ON c.id = b.ally_id LEFT JOIN %%BUDDY_REQUEST%% as d ON a.id = d.id
		WHERE (a.sender = ".$USER['id']." AND a.owner = b.id) OR (a.owner = :userID AND a.sender = b.id);";
        $BuddyListResult = $db->select($sql, array(
            'userID'    => $USER['id']
        ));

        $myRequestList		= array();
		$otherRequestList	= array();
		$myBuddyList		= array();		
				
		foreach($BuddyListResult as $BuddyList)
		{
			if(isset($BuddyList['text']))
			{
				if($BuddyList['sender'] == $USER['id'])
					$myRequestList[$BuddyList['buddyid']]		= $BuddyList;
				else
					$otherRequestList[$BuddyList['buddyid']]	= $BuddyList;
			}
			else
			{
				$BuddyList['onlinetime']			= floor((TIMESTAMP - $BuddyList['onlinetime']) / 60);
				$myBuddyList[$BuddyList['buddyid']]	= $BuddyList;
			}
		}
		
		$this->assign(array(
			'myBuddyList'		=> $myBuddyList,
			'myRequestList'			=> $myRequestList,
			'otherRequestList'	=> $otherRequestList,
		));
		
		$this->tplObj->loadscript('buddySearch.js');
		$this->display('page.buddyList.default.tpl');
	}
}