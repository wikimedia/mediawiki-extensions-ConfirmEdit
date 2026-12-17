<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\ConfirmEdit\Tests\Unit\Hooks\Handlers;

use MediaWiki\Config\HashConfig;
use MediaWiki\Extension\ConfirmEdit\Hooks\Handlers\UserGetRightsRemoveHookHandler;
use MediaWiki\Registration\ExtensionRegistry;
use MediaWiki\User\User;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\ConfirmEdit\Hooks\Handlers\UserGetRightsRemoveHookHandler
 */
class UserGetRightsRemoveHookHandlerTest extends MediaWikiUnitTestCase {

	/** @dataProvider provideExemptGlobalGroupsIgnoredWhenCentralAuthNotLoaded */
	public function testExemptGlobalGroupsIgnoredWhenCentralAuthNotLoaded(
		int $userEditCount,
		bool $expectedSkipCaptchaRight
	): void {
		$extensionRegistry = $this->createMock( ExtensionRegistry::class );
		$extensionRegistry->method( 'isLoaded' )
			->with( 'CentralAuth' )
			->willReturn( false );

		$user = $this->createMock( User::class );
		$user->method( 'getEditCount' )
			->willReturn( $userEditCount );

		$handler = new UserGetRightsRemoveHookHandler(
			new HashConfig( [
				'SkipCaptchaMinimumEditCount' => 10,
				'SkipCaptchaMinimumEditCountExemptGlobalGroups' => [ 'captcha-exempt' ],
			] ),
			$extensionRegistry
		);

		$rights = [ 'read', 'skipcaptcha' ];
		$handler->onUserGetRightsRemove( $user, $rights );
		if ( $expectedSkipCaptchaRight ) {
			$this->assertContains( 'skipcaptcha', $rights );
		} else {
			$this->assertNotContains( 'skipcaptcha', $rights );
		}
		$this->assertContains( 'read', $rights );
	}

	public static function provideExemptGlobalGroupsIgnoredWhenCentralAuthNotLoaded(): array {
		return [
			'User edit count below threshold' => [ 'userEditCount' => 0, 'expectedSkipCaptchaRight' => false ],
			'User edit count above threshold' => [ 'userEditCount' => 20, 'expectedSkipCaptchaRight' => true ],
		];
	}
}
