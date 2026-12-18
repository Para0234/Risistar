<?php

/**
 * Staff roles: Joueur (0) / Modérateur (1) / Administrateur (3).
 *
 * The levels are the AUTH_* constants of users.authlevel. The legacy
 * Opérateur rank (AUTH_OPS = 2) is treated as Modérateur everywhere access is
 * decided, so an unmigrated row never gets more than a moderator.
 *
 * Admin page access follows the role only; the per-user `users.rights` column
 * is no longer read.
 */
class StaffRoles
{
	/** Pages every staff member can open (no allowedTo check of their own). */
	public const STAFF_PAGES = array(
		'ShowOverviewPage',
		'ShowLoginPage',
		'ShowLogoutPage',
		'ShowAutoCompletePage',
	);

	/** Admin pages open to moderators: everything that is not critical. Sensitive actions inside them are admin-only server side. */
	public const MODERATOR_PAGES = array(
		'ShowOverviewPage',
		'ShowSearchPage',
		'ShowAccountDataPage',
		'ShowAccountEditorPage',
		'ShowBanPage',
		'ShowMultiIPPage',
		'ShowFlyingFleetPage',
		'ShowMessageListPage',
		'ShowSupportPage',
		'ShowTelemetryPage',
		'ShowLogPage',
		'ShowLairsPage',
		'ShowCorsairPage',
		'ShowExpeditionsPage',
		'ShowExpeditionStatsPage',
		'ShowNewsPage',
		'ShowSendMessagesPage',
		'ShowChatConfigPage',
		'ShowClearCachePage',
		'ShowStatUpdatePage',
		'ShowCombatEnginePage',
		'ShowActivationPage',
		'ShowActivityPage',
	);

	/** Pages reserved to administrators. */
	public const ADMIN_PAGES = array(
		'ShowInformationPage',
		'ShowGiveawayPage',
		// Pending sign-ups show their activation keys: activating one creates an account
		'ShowActivePage',
		'ShowConfigBasicPage',
		'ShowConfigUniPage',
		'ShowModulePage',
		'ShowStatsPage',
		'ShowCronjobPage',
		'ShowUniversePage',
		'ShowCreatorPage',
		'ShowRightsPage',
		'ShowDumpPage',
		'ShowResetPage',
		'ShowQuickEditorPage',
		'ShowPostMailPage',
	);

	/** Ranks that can be given from the admin panel (Rôles, account creator). */
	public const ASSIGNABLE = array(AUTH_USR, AUTH_MOD, AUTH_ADM);
	// DéDéBé, Daedalus, QuatSansDisse and Gilbert: out of the season, given only to staff accounts.
	public const STAFF_ONLY_SHIPS = array(226, 232, 238, 239);

	public static function normalize(int $authlevel): int
	{
		if ($authlevel >= AUTH_ADM) {
			return AUTH_ADM;
		}
		if ($authlevel >= AUTH_MOD) {
			return AUTH_MOD;
		}
		return AUTH_USR;
	}

	public static function isAdmin(int $authlevel): bool
	{
		return self::normalize($authlevel) === AUTH_ADM;
	}

	/** Exactly the Modérateur role (legacy Opérateur included), not an administrator. */
	public static function isModerator(int $authlevel): bool
	{
		return self::normalize($authlevel) === AUTH_MOD;
	}

	/** Any staff role: Modérateur or Administrateur. */
	public static function isStaff(int $authlevel): bool
	{
		return self::normalize($authlevel) > AUTH_USR;
	}

	public static function isAssignable(int $authlevel): bool
	{
		return in_array($authlevel, self::ASSIGNABLE, true);
	}

	/** @return string[] */
	public static function allowedPages(int $authlevel): array
	{
		switch (self::normalize($authlevel)) {
			case AUTH_ADM:
				return array_values(array_unique(array_merge(self::STAFF_PAGES, self::MODERATOR_PAGES, self::ADMIN_PAGES)));
			case AUTH_MOD:
				return array_values(array_unique(array_merge(self::STAFF_PAGES, self::MODERATOR_PAGES)));
			default:
				return array();
		}
	}

	public static function canAccessPage(int $authlevel, string $page): bool
	{
		$role = self::normalize($authlevel);
		if ($role === AUTH_ADM) {
			return true;
		}
		if ($role === AUTH_MOD) {
			return in_array($page, self::STAFF_PAGES, true) || in_array($page, self::MODERATOR_PAGES, true);
		}
		return false;
	}

	/**
	 * Can $actorLevel ban or unban an account of rank $targetLevel?
	 * Administrators can act on anyone (the root account is protected elsewhere);
	 * moderators only on players.
	 */
	public static function canBanTarget(int $actorLevel, int $targetLevel): bool
	{
		if (self::isAdmin($actorLevel)) {
			return true;
		}
		return self::isModerator($actorLevel) && self::normalize($targetLevel) === AUTH_USR;
	}
}
