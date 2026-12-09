<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\ConfirmEdit\Hooks\Handlers;

use MediaWiki\Config\Config;
use MediaWiki\Permissions\Hook\UserGetRightsRemoveHook;

class UserGetRightsRemoveHookHandler implements UserGetRightsRemoveHook {

	public function __construct(
		private readonly Config $config,
	) {
	}

	/**
	 * If a minimum edit count is set, only respect the skipcaptcha right if the user meets it and the user
	 * does not have the bot right
	 *
	 * @inheritDoc
	 */
	public function onUserGetRightsRemove( $user, &$rights ): void {
		$minEditCount = $this->config->get( 'SkipCaptchaMinimumEditCount' );
		if ( $minEditCount && !in_array( 'bot', $rights, true ) && $user->getEditCount() < $minEditCount ) {
			$rights = array_diff( $rights, [ 'skipcaptcha' ] );
		}
	}
}
