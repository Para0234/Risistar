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

/**
 * Player banner (userpic.php): a dark panel in the colours of the game with the home planet, the name, the
 * alliance tag, the rank, the points, the battles and the share of battles won.
 */
class StatBanner {

	const WIDTH		= 600;
	const HEIGHT	= 110;

	private $fontRegular	= 'styles/resource/fonts/DejaVuSans.ttf';
	private $fontBold		= 'styles/resource/fonts/DejaVuSans-Bold.ttf';
	private $planetPath		= 'styles/theme/gow/planeten/small/s_%s.png';

	public function GetData($id)
	{
		$sql = 'SELECT user.username, user.wons, user.loos, user.draws,
		stat.total_points, stat.total_rank, planet.image, config.game_name, ally.ally_tag
		FROM %%USERS%% AS user
		INNER JOIN %%STATPOINTS%% AS stat ON stat.id_owner = user.id AND stat.stat_type = :statType
		INNER JOIN %%PLANETS%% AS planet ON planet.id = user.id_planet
		INNER JOIN %%CONFIG%% AS config ON config.uni = user.universe
		LEFT JOIN %%ALLIANCE%% AS ally ON ally.id = user.ally_id
		WHERE user.id = :userId;';

		return Database::get()->selectSingle($sql, array(
			':userId'	=> $id,
			':statType'	=> 1
		));
	}

	public function CreateUTF8Banner($data) {
		global $LNG;

		foreach (array($this->fontRegular, $this->fontBold) as $font) {
			if (!file_exists($font)) {
				$this->BannerError('TTF Font missing!');
			}
		}

		$w = self::WIDTH;
		$h = self::HEIGHT;
		$image = imagecreatetruecolor($w, $h);
		imagealphablending($image, true);

		// Background: the dark slate of the game panels, a little lighter at the top, with a few stars.
		for ($y = 0; $y < $h; $y++) {
			$t = $y / ($h - 1);
			$line = imagecolorallocate($image, (int) (14 - 6 * $t), (int) (24 - 10 * $t), (int) (33 - 13 * $t));
			imageline($image, 0, $y, $w, $y, $line);
		}
		mt_srand(crc32($data['username']));
		for ($i = 0; $i < 70; $i++) {
			$a = mt_rand(40, 105);
			$star = imagecolorallocatealpha($image, 200, 230, 245, $a);
			imagesetpixel($image, mt_rand(110, $w - 1), mt_rand(0, $h - 1), $star);
		}
		mt_srand();

		// Home planet on the left, lit from the upper left like everywhere in the game.
		$planetFile = sprintf($this->planetPath, preg_replace('/[^a-z0-9_]/i', '', (string) $data['image']));
		if (is_file($planetFile) && ($planet = @imagecreatefrompng($planetFile))) {
			$size = 96;
			imagecopyresampled($image, $planet, 9, (int) (($h - $size) / 2), 0, 0, $size, $size, imagesx($planet), imagesy($planet));
			imagedestroy($planet);
		}

		// Frame and the cyan accent of the active tabs.
		$border	= imagecolorallocate($image, 32, 56, 68);
		$accent	= imagecolorallocate($image, 76, 203, 236);
		imagerectangle($image, 0, 0, $w - 1, $h - 1, $border);
		imagefilledrectangle($image, 0, $h - 3, $w - 1, $h - 1, $accent);

		$white	= imagecolorallocate($image, 232, 244, 250);
		$soft	= imagecolorallocate($image, 159, 182, 195);
		$cyan	= imagecolorallocate($image, 141, 230, 255);
		$gold	= imagecolorallocate($image, 255, 218, 132);
		$shadow	= imagecolorallocatealpha($image, 0, 0, 0, 40);

		$x = 122;
		$name = $data['username'];
		$this->text($image, 20, $x, 42, $white, $shadow, $this->fontBold, $name);
		if (!empty($data['ally_tag'])) {
			$box = imagettfbbox(20, 0, $this->fontBold, $name);
			$this->text($image, 13, $x + $box[2] - $box[0] + 10, 41, $soft, $shadow, $this->fontRegular, '['.$data['ally_tag'].']');
		}

		$game = mb_strtoupper($data['game_name']);
		$box = imagettfbbox(9, 0, $this->fontBold, $game);
		$this->text($image, 9, $w - 14 - ($box[2] - $box[0]), 22, $cyan, $shadow, $this->fontBold, $game);

		$total	= $data['wons'] + $data['loos'] + $data['draws'];
		$quote	= $total != 0 ? $data['wons'] / $total * 100 : 0;
		$stats	= array(
			array($LNG['ub_rank'], '#'.number_format((float) $data['total_rank'], 0, ',', ' '), $gold),
			array($LNG['ub_points'], html_entity_decode(shortly_number($data['total_points'])), $white),
			array($LNG['ub_fights'], html_entity_decode(shortly_number($total, 0)), $white),
			array($LNG['ub_quote'], round($quote).' %', $white),
		);
		$column = (int) (($w - $x - 14) / count($stats));
		foreach ($stats as $i => $stat) {
			$cx = $x + $i * $column;
			$this->text($image, 8, $cx, 70, $soft, $shadow, $this->fontRegular, mb_strtoupper($stat[0]));
			$this->text($image, 14, $cx, 92, $stat[2], $shadow, $this->fontBold, $stat[1]);
		}

		if(!isset($_GET['debug']))
		{
			HTTP::sendHeader('Content-type', 'image/png');
		}

		imagepng($image, null, 6);
		imagedestroy($image);
	}

	private function text($image, $size, $x, $y, $color, $shadow, $font, $text)
	{
		imagettftext($image, $size, 0, $x, $y + 1, $shadow, $font, $text);
		imagettftext($image, $size, 0, $x, $y, $color, $font, $text);
	}

	function BannerError($Message) {
		HTTP::sendHeader('Content-type', 'image/jpg');
		$im	 = imagecreate(450, 80);
		$text_color = imagecolorallocate($im, 233, 14, 91);
		imagestring($im, 3, 5, 5, $Message, $text_color);
		imagejpeg($im);
		imagedestroy($im);
		exit;
	}
}
