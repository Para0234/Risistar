<?php

/**
 * Which fleet event a message of the Flottes tab (message type 5) reports, stored in message_kind when the
 * message is sent. Messages written before the column existed keep 0 and show only under "all".
 */
class MessageKind
{
	const FLEET_TYPE	= 5;

	const OTHER			= 0;
	const BACK			= 1;	// one of my fleets is back home
	const RECEIVED		= 2;	// another player delivered to me
	const RECYCLING		= 3;	// my recyclers emptied a debris field
	const STAY			= 4;	// my fleet was stationed on one of my planets
	const INTERNAL		= 5;	// my transport between my own planets
	const SENT			= 6;	// my transport delivered to another player

	/** The Flottes tab filters, in the order they are shown. */
	const FILTERS		= array(self::BACK, self::RECYCLING, self::STAY, self::INTERNAL, self::RECEIVED, self::SENT);

	/** A transport arrival, as the message to $recipient reports it. */
	public static function transport(array $fleet, int $recipient): int
	{
		if ($recipient != $fleet['fleet_owner']) {
			return self::RECEIVED;
		}
		return $fleet['fleet_target_owner'] == $fleet['fleet_owner'] ? self::INTERNAL : self::SENT;
	}
}
