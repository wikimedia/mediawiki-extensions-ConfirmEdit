<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\ConfirmEdit\Hooks\Handlers;

use MediaWiki\Config\Config;
use MediaWiki\Extension\CentralAuth\CentralAuthServices;
use MediaWiki\Extension\CentralAuth\User\CentralAuthUser;
use MediaWiki\Permissions\Hook\UserGetRightsRemoveHook;
use MediaWiki\Registration\ExtensionRegistry;
use MediaWiki\User\UserIdentity;

class UserGetRightsRemoveHookHandler implements UserGetRightsRemoveHook {

	public function __construct(
		private readonly Config $config,
		private readonly ExtensionRegistry $extensionRegistry,
	) {
	}

	/**
	 * If a minimum edit count is set, only respect the skipcaptcha right if the user meets it, the user
	 * does not have the bot right, and the user is not in an exempt global group
	 *
	 * @inheritDoc
	 */
	public function onUserGetRightsRemove( $user, &$rights ): void {
		$minEditCount = $this->config->get( 'SkipCaptchaMinimumEditCount' );
		if (
			$minEditCount &&
			in_array( 'skipcaptcha', $rights, true ) &&
			!in_array( 'bot', $rights, true ) &&
			$user->getEditCount() < $minEditCount &&
			!$this->isInExemptGlobalGroup( $user )
		) {
			$rights = array_diff( $rights, [ 'skipcaptcha' ] );
		}
	}

	/**
	 * Whether the user is in a global group listed in $wgSkipCaptchaMinimumEditCountExemptGlobalGroups
	 * which is active on this wiki
	 */
	private function isInExemptGlobalGroup( UserIdentity $user ): bool {
		$exemptGlobalGroups = $this->config->get( 'SkipCaptchaMinimumEditCountExemptGlobalGroups' );
		if ( !$exemptGlobalGroups || !$this->extensionRegistry->isLoaded( 'CentralAuth' ) ) {
			return false;
		}

		// Global groups only apply to attached accounts, so mirror CentralAuth's own check for global rights
		$centralUser = CentralAuthUser::getInstance( $user );
		if ( !$centralUser->exists() || !$centralUser->isAttached() ) {
			return false;
		}

		return (bool)array_intersect(
			$exemptGlobalGroups,
			CentralAuthServices::getGlobalPermissionManager()->getUserEffectiveGroups( $centralUser )
		);
	}
}
