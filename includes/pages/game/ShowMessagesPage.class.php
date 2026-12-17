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

class ShowMessagesPage extends AbstractGamePage
{
    public static $requireModule = MODULE_MESSAGES;

    /** The tabs, in display order, with their colour. Flottes (5) took the place of Système (4) and Transport. */
    private static $tabColors = array(0 => '#FFFF00', 1 => '#FF6699', 2 => '#FF3300', 3 => '#FF9900', MessageKind::FLEET_TYPE => '#009933', 50 => '#666600', 100 => '#ABABAB', 999 => '#CCCCCC');

    function __construct()
    {
        parent::__construct();
    }

    /** The Flottes filter asked for, or 0: all fleet messages, and every other tab. */
    private static function fleetKind(int $category, int $kind): int
    {
        return $category == MessageKind::FLEET_TYPE && in_array($kind, MessageKind::FILTERS, true) ? $kind : 0;
    }

    /** SQL keeping the owner's messages of the open tab (and Flottes filter); empty for "all messages". */
    private static function tabScope(int $category, int $kind): string
    {
        if ($category == 100) {
            return '';
        }
        return ' AND message_type = '.(int) $category.($kind ? ' AND message_kind = '.(int) $kind : '');
    }

    function view()
    {
        global $LNG, $USER;
        $MessCategory  	= HTTP::_GP('messcat', 100);
        $page  			= HTTP::_GP('site', 1);
        $kind			= self::fleetKind($MessCategory, HTTP::_GP('kind', 0));
        $kindSql		= $kind ? ' AND message_kind = '.$kind : '';

        $db = Database::get();

        $this->initTemplate();
        $this->setWindow('ajax');

        $MessageList	= array();
        $MessagesID		= array();

        if($MessCategory == 999)  {

            $sql = "SELECT COUNT(*) as state FROM %%MESSAGES%% WHERE message_sender = :userId AND message_type NOT IN (15, 50) AND message_deleted IS NULL;";
            $MessageCount = $db->selectSingle($sql, array(
                ':userId'   => $USER['id'],
            ), 'state');

            $maxPage	= max(1, ceil($MessageCount / MESSAGES_PER_PAGE));
            $page		= max(1, min($page, $maxPage));

            $sql = "SELECT message_id, message_time, CONCAT(username, ' [',galaxy, ':', `system`, ':', planet,']') as message_from, message_subject, message_sender, message_type, message_unread, message_text
			FROM %%MESSAGES%% INNER JOIN %%USERS%% ON id = message_owner
			WHERE message_sender = :userId AND message_type NOT IN (15, 50) AND message_deleted IS NULL
			ORDER BY message_time DESC
			LIMIT :offset, :limit;";

            $MessageResult = $db->select($sql, array(
                ':userId'   => $USER['id'],
                ':offset'   => (($page - 1) * MESSAGES_PER_PAGE),
                ':limit'    => MESSAGES_PER_PAGE
            ));
        }
		else
		{
            if ($MessCategory == 100)
			{
                $sql = "SELECT COUNT(*) as state FROM %%MESSAGES%% WHERE message_owner = :userId AND message_type <> 15 AND message_deleted IS NULL;";
                $MessageCount = $db->selectSingle($sql, array(
                    ':userId'   => $USER['id'],
                ), 'state');

                $maxPage	= max(1, ceil($MessageCount / MESSAGES_PER_PAGE));
                $page		= max(1, min($page, $maxPage));

                $sql = "SELECT message_id, message_time, message_from, message_subject, message_sender, message_type, message_unread, message_text
                           FROM %%MESSAGES%%
                           WHERE message_owner = :userId AND message_type <> 15 AND message_deleted IS NULL
                           ORDER BY message_time DESC
                           LIMIT :offset, :limit";

                $MessageResult = $db->select($sql, array(
                    ':userId'       => $USER['id'],
                    ':offset'       => (($page - 1) * MESSAGES_PER_PAGE),
                    ':limit'        => MESSAGES_PER_PAGE
                ));
            }
			else
			{
                $sql = "SELECT COUNT(*) as state FROM %%MESSAGES%% WHERE message_owner = :userId AND message_type <> 15 AND message_type = :messCategory".$kindSql." AND message_deleted IS NULL;";

                $MessageCount = $db->selectSingle($sql, array(
                    ':userId'       => $USER['id'],
                    ':messCategory' => $MessCategory
                ), 'state');

                $sql = "SELECT message_id, message_time, message_from, message_subject, message_sender, message_type, message_unread, message_text
                           FROM %%MESSAGES%%
                           WHERE message_owner = :userId AND message_type <> 15 AND message_type = :messCategory".$kindSql." AND message_deleted IS NULL
                           ORDER BY message_time DESC
                           LIMIT :offset, :limit";

                $maxPage	= max(1, ceil($MessageCount / MESSAGES_PER_PAGE));
                $page		= max(1, min($page, $maxPage));

                $MessageResult = $db->select($sql, array(
                    ':userId'       => $USER['id'],
                    ':messCategory' => $MessCategory,
                    ':offset'       => (($page - 1) * MESSAGES_PER_PAGE),
                    ':limit'        => MESSAGES_PER_PAGE
                ));
            }
        }

        foreach ($MessageResult as $MessageRow)
        {
            $MessagesID[]	= $MessageRow['message_id'];

            $MessageList[]	= array(
                'id'		=> $MessageRow['message_id'],
                'time'		=> _date($LNG['php_tdformat'], $MessageRow['message_time'], $USER['timezone']),
                'from'		=> $MessageRow['message_from'],
                'subject'	=> $MessageRow['message_subject'],
                'sender'	=> $MessageRow['message_sender'],
                'type'		=> $MessageRow['message_type'],
                'unread'	=> $MessageRow['message_unread'],
                'text'		=> $MessageRow['message_text'],
            );
        }

        if(!empty($MessagesID) && $MessCategory != 999) {
            $sql = 'UPDATE %%MESSAGES%% SET message_unread = 0 WHERE message_id IN ('.implode(',', $MessagesID).') AND message_owner = :userID AND message_type <> 15;';
            $db->update($sql, array(
                ':userID'       => $USER['id'],
            ));
        }

        // Contre-espionnage: a notice when spy reports wait unread on their own page.
        $spyCounts = $MessCategory == 0 ? SpyReportStore::countByOwner((int) $USER['id']) : array('total' => 0, 'unread' => 0);

        $fleetKinds = array();
        if ($MessCategory == MessageKind::FLEET_TYPE) {
            $fleetKinds = array_fill_keys(MessageKind::FILTERS, 0);
            $sql = "SELECT message_kind, COUNT(*) AS count FROM %%MESSAGES%% WHERE message_owner = :userId AND message_type = :type AND message_deleted IS NULL GROUP BY message_kind;";
            foreach ($db->select($sql, array(':userId' => $USER['id'], ':type' => MessageKind::FLEET_TYPE)) as $row) {
                if (isset($fleetKinds[$row['message_kind']])) {
                    $fleetKinds[$row['message_kind']] = (int) $row['count'];
                }
            }
        }

        // Tab counters and menu badge once this page is marked read, for message.js.
        $counts = self::categoryCounts((int) $USER['id']);

        $this->assign(array(
            'MessID'			=> $MessCategory,
            'kind'				=> $kind,
            'fleetKinds'		=> $fleetKinds,
            'fleetTotal'		=> $counts['total'][MessageKind::FLEET_TYPE],
            'tabCounts'			=> json_encode($counts),
            'spyReportTotal'	=> $spyCounts['total'],
            'spyReportUnread'	=> $spyCounts['unread'],
            'MessageCount'		=> $MessageCount,
            'MessageList'		=> $MessageList,
            'page'				=> $page,
            'maxPage'			=> $maxPage,
        ));

        $this->display('page.messages.view.tpl');
    }


    function action()
    {
        global $USER;

        $db = Database::get();

        $MessCategory  	= HTTP::_GP('messcat', 100);
        $page		 	= HTTP::_GP('side', 1);
        $kind			= self::fleetKind($MessCategory, HTTP::_GP('kind', 0));
        $kindSql		= $kind ? ' AND message_kind = '.$kind : '';
        $messageIDs		= HTTP::_GP('messageID', array());

        $redirectUrl	= 'game.php?page=messages&category='.$MessCategory.'&side='.$page.($kind ? '&kind='.$kind : '');

		$action			= false;

        if(isset($_POST['submitTop']))
        {
            $action	= HTTP::_GP('actionTop', '');
        }
        elseif(isset($_POST['submitBottom']))
        {
            $action	= HTTP::_GP('actionBottom', '');
        }
        else
        {
            $this->redirectTo($redirectUrl);
        }

        if($action == 'deleteunmarked' && empty($messageIDs))
            $action	= 'deletetypeall';

        if($action == 'deletetypeall' && $MessCategory == 100)
            $action	= 'deleteall';

        if($action == 'readtypeall' && $MessCategory == 100)
            $action	= 'readall';

        switch($action)
        {
            case 'readall':
                $sql = "UPDATE %%MESSAGES%% SET message_unread = 0 WHERE message_owner = :userID AND message_type <> 15;";
                $db->update($sql, array(
                    ':userID'   => $USER['id']
                ));
			break;
            case 'readtypeall':
                $sql = "UPDATE %%MESSAGES%% SET message_unread = 0 WHERE message_owner = :userID AND message_type <> 15 AND message_type = :messCategory".$kindSql.";";
                $db->update($sql, array(
                    ':userID'       => $USER['id'],
                    ':messCategory' => $MessCategory
                ));
			break;
            case 'readmarked':
                if(empty($messageIDs))
                {
                    $this->redirectTo($redirectUrl);
                }

                $messageIDs	= array_filter($messageIDs, 'is_numeric');

                if(empty($messageIDs))
                {
                    $this->redirectTo($redirectUrl);
                }

                $sql = 'UPDATE %%MESSAGES%% SET message_unread = 0 WHERE message_id IN ('.implode(',', array_map('intval', array_keys($messageIDs))).') AND message_owner = :userID AND message_type <> 15;';
                $db->update($sql, array(
                    ':userID'       => $USER['id'],
                ));
			break;
            case 'deleteall':
                if(Config::get()->message_delete_behavior == 1) {
                    $sql = "UPDATE %%MESSAGES%% SET message_deleted = :timestamp WHERE message_owner = :userID AND message_type <> 15;";
                    $db->update($sql, array(
                        ':timestamp'    => TIMESTAMP,
                        ':userID'       => $USER['id']
                    ));
                } else {
                    $sql = "DELETE FROM %%MESSAGES%% WHERE message_owner = :userID AND message_type <> 15;";
                    $db->delete($sql, array(
                        ':userID'       => $USER['id']
                    ));
                }
			break;
            case 'deletetypeall':
                if(Config::get()->message_delete_behavior == 1) {
                    $sql = "UPDATE %%MESSAGES%% SET message_deleted = :timestamp WHERE message_owner = :userID AND message_type <> 15 AND message_type = :messCategory".$kindSql.";";
                    $db->update($sql, array(
                        ':timestamp' => TIMESTAMP,
                        ':userID' => $USER['id'],
                        ':messCategory' => $MessCategory
                    ));
                } else {
                    $sql = "DELETE FROM %%MESSAGES%% WHERE message_owner = :userID AND message_type <> 15 AND message_type = :messCategory".$kindSql.";";
                    $db->delete($sql, array(
                        ':userID' => $USER['id'],
                        ':messCategory' => $MessCategory
                    ));
                }
			break;
            case 'deletemarked':
                if(empty($messageIDs))
                {
                    $this->redirectTo($redirectUrl);
                }

                $messageIDs	= array_filter($messageIDs, 'is_numeric');

                if(empty($messageIDs))
                {
                    $this->redirectTo($redirectUrl);
                }

                if(Config::get()->message_delete_behavior == 1) {
                    $sql = 'UPDATE %%MESSAGES%% SET message_deleted = :timestamp WHERE message_id IN (' . implode(',', array_map('intval', array_keys($messageIDs))) . ') AND message_owner = :userId AND message_type <> 15;';
                    $db->update($sql, array(
                        ':timestamp' => TIMESTAMP,
                        ':userId' => $USER['id'],
                    ));
                } else {
                    $sql = 'DELETE FROM %%MESSAGES%% WHERE message_id IN (' . implode(',', array_map('intval', array_keys($messageIDs))) . ') AND message_owner = :userId AND message_type <> 15;';
                    $db->delete($sql, array(
                        ':userId' => $USER['id'],
                    ));
                }
			break;
            case 'deleteunmarked':
                if(empty($messageIDs) || !is_array($messageIDs))
                {
                    $this->redirectTo($redirectUrl);
                }

                $messageIDs	= array_filter($messageIDs, 'is_numeric');

                if(empty($messageIDs))
                {
                    $this->redirectTo($redirectUrl);
                }

                if(Config::get()->message_delete_behavior == 1) {
                    $sql = 'UPDATE %%MESSAGES%% SET message_deleted = :timestamp WHERE message_id NOT IN (' . implode(',', array_map('intval', array_keys($messageIDs))) . ') AND message_owner = :userId AND message_type <> 15'.self::tabScope($MessCategory, $kind).';';
                    $db->update($sql, array(
                        ':timestamp' => TIMESTAMP,
                        ':userId' => $USER['id'],
                    ));
                } else {
                    $sql = 'DELETE FROM %%MESSAGES%% WHERE message_id NOT IN ('.implode(',', array_map('intval', array_keys($messageIDs))).') AND message_owner = :userId AND message_type <> 15'.self::tabScope($MessCategory, $kind).';';
                    $db->delete($sql, array(
                        ':userId'       => $USER['id'],
                    ));
                }
			break;
        }
        $this->redirectTo($redirectUrl);
    }

    function send()
    {
        global $USER, $LNG;
        $receiverID	= HTTP::_GP('id', 0);
        $subject 	= HTTP::_GP('subject', $LNG['mg_no_subject'], true);
		$text		= HTTP::_GP('text', '', true);
		$senderName	= $USER['username'].' ['.$USER['galaxy'].':'.$USER['system'].':'.$USER['planet'].']';

		$text		= makebr($text);

		$session	= Session::load();

        if (empty($receiverID) || empty($text) || !isset($session->messageToken) || $session->messageToken != md5($USER['id'].'|'.$receiverID))
        {
            $this->sendJSON($LNG['mg_error']);
        }

		$session->messageToken = NULL;

		PlayerUtil::sendMessage($receiverID, $USER['id'], $senderName, 1, $subject, $text, TIMESTAMP);
        $this->sendJSON($LNG['mg_message_send']);
    }

    function write()
    {
        global $LNG, $USER;
        $this->setWindow('popup');
        $this->initTemplate();

        $db = Database::get();

        $receiverID       	= HTTP::_GP('id', 0);
        $Subject 			= HTTP::_GP('subject', $LNG['mg_no_subject'], true);

        $sql = "SELECT a.galaxy, a.system, a.planet, b.username, b.id_planet, b.settings_blockPM
        FROM %%PLANETS%% as a, %%USERS%% as b WHERE b.id = :receiverId AND a.id = b.id_planet;";

        $receiverRecord = $db->selectSingle($sql, array(
            ':receiverId'   => $receiverID
        ));

        if (!$receiverRecord)
        {
            $this->printMessage($LNG['mg_error']);
        }

        if ($receiverRecord['settings_blockPM'] == 1)
        {
            $this->printMessage($LNG['mg_receiver_block_pm']);
        }

        Session::load()->messageToken = md5($USER['id'].'|'.$receiverID);

        $this->assign(array(
            'subject'		=> $Subject,
            'id'			=> $receiverID,
            'OwnerRecord'	=> $receiverRecord,
        ));

        $this->display('page.messages.write.tpl');
    }

    /**
     * Unread and total messages of each tab and the unread count of the menu badge. Spy reports are on their own
     * page with their own badge: the Contre-espionnage tab counts only its messages.
     * Messages of a type with no tab of its own (S19 Système or build queue) still count in "all messages".
     *
     * @return array{unread: array<int, int>, total: array<int, int>, menu: int}
     */
    private static function categoryCounts(int $userId): array
    {
        $db = Database::get();

        $UnRead	= array_fill_keys(array_keys(self::$tabColors), 0);
        $Total	= $UnRead;

        $sql = "SELECT message_type, SUM(message_unread) as message_unread, COUNT(*) as count FROM %%MESSAGES%% WHERE message_owner = :userID AND message_type <> 15 AND message_deleted IS NULL GROUP BY message_type;";
        foreach ($db->select($sql, array(':userID' => $userId)) as $CategoryRow)
        {
            $UnRead[$CategoryRow['message_type']]	= (int) $CategoryRow['message_unread'];
            $Total[$CategoryRow['message_type']]	= (int) $CategoryRow['count'];
        }
        $UnRead[100]	= array_sum($UnRead);
        $Total[100]		= array_sum($Total);

        $sql = "SELECT COUNT(*) as state FROM %%MESSAGES%% WHERE message_sender = :userID AND message_type NOT IN (15, 50) AND message_deleted IS NULL;";
        $Total[999]		= (int) $db->selectSingle($sql, array(':userID' => $userId), 'state');

        return array(
            'unread'	=> array_intersect_key($UnRead, self::$tabColors),
            'total'		=> array_intersect_key($Total, self::$tabColors),
            'menu'		=> $UnRead[100],
        );
    }

    function show()
    {
        global $USER;

        $category      	= HTTP::_GP('category', 0);
        $side			= HTTP::_GP('side', 1);
        $kind			= self::fleetKind($category, HTTP::_GP('kind', 0));

        $db = Database::get();

        $OperatorList	= array();

        $sql = "SELECT id, username, authlevel FROM %%USERS%% WHERE universe = :universe AND authlevel != :authlevel ORDER BY username ASC;";
        $OperatorResult = $db->select($sql, array(
            ':universe'     => Universe::current(),
            ':authlevel'    => AUTH_USR
        ));

        foreach($OperatorResult as $OperatorRow)
        {
            // Staff e-mails are never shown to players: name, role and an in-game private message link only.
            $OperatorList[$OperatorRow['username']]	= array('id' => (int) $OperatorRow['id'], 'role' => $GLOBALS['LNG']['user_level_'.StaffRoles::normalize((int) $OperatorRow['authlevel'])]);
        }

        $counts = self::categoryCounts((int) $USER['id']);

        $CategoryList        = array();

        foreach(self::$tabColors as $CategoryID => $CategoryColor) {
            $CategoryList[$CategoryID]	= array(
                'color'		=> $CategoryColor,
                'unread'	=> $counts['unread'][$CategoryID],
                'total'		=> $counts['total'][$CategoryID],
            );
        }

        $this->tplObj->loadscript('message.js');
        $this->assign(array(
            'CategoryList'	=> $CategoryList,
            'OperatorList'	=> $OperatorList,
            'category'		=> $category,
            'side'			=> $side,
            'kind'			=> $kind,
        ));

        $this->display('page.messages.default.tpl');
    }
}