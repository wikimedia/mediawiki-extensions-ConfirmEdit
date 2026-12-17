<?php

declare( strict_types = 1 );

namespace MediaWiki\Extension\ConfirmEdit\Tests\Integration\Hooks\Handlers;

use CentralAuthTestUser;
use MediaWikiIntegrationTestCase;

/**
 * @covers \MediaWiki\Extension\ConfirmEdit\Hooks\Handlers\UserGetRightsRemoveHookHandler
 * @group Database
 */
class UserGetRightsRemoveHookHandlerTest extends MediaWikiIntegrationTestCase {
	/** @dataProvider provideTestOnUserGetRightsRemove */
	public function testOnUserGetRightsRemove(
		int $minEditCount,
		bool $userIsBot,
		bool $expectedUserHasSkipCaptchaRight,
	): void {
		$this->overrideConfigValue( 'SkipCaptchaMinimumEditCount', $minEditCount );
		$this->setGroupPermissions( 'bot', 'skipcaptcha', true );
		$this->setGroupPermissions( 'sysop', 'skipcaptcha', true );

		if ( $userIsBot ) {
			$testUser = $this->getTestUser( [ 'bot' ] )->getUser();
		} else {
			$testUser = $this->getTestSysop()->getUser();
		}

		// make an edit with the user to test min edit counts around it
		$this->editPage(
			'Test page',
			'Test Content',
			'test',
			$this->getDefaultWikitextNS(),
			$testUser
		);

		$testUser->clearInstanceCache();
		$this->assertSame( $expectedUserHasSkipCaptchaRight, $testUser->isAllowed( 'skipcaptcha' ) );
		$this->assertTrue( $testUser->isAllowed( 'read' ) );
	}

	public static function provideTestOnUserGetRightsRemove(): array {
		return [
			'Sysop user meets min edit count' => [
				'minEditCount' => 1,
				'userIsBot' => false,
				'expectedUserHasSkipCaptchaRight' => true,
			],
			'Sysop user does not meet min edit count' => [
				'minEditCount' => 2,
				'userIsBot' => false,
				'expectedUserHasSkipCaptchaRight' => false,
			],
			'Bot user meets min edit count' => [
				'minEditCount' => 1,
				'userIsBot' => true,
				'expectedUserHasSkipCaptchaRight' => true,
			],
			'Bot user does not meet min edit count' => [
				'minEditCount' => 2,
				'userIsBot' => true,
				'expectedUserHasSkipCaptchaRight' => true,
			],
		];
	}

	/** @dataProvider provideTestOnUserGetRightsRemoveForGlobalGroups */
	public function testOnUserGetRightsRemoveForGlobalGroups(
		array $globalGroups,
		bool $expectedUserHasSkipCaptchaRight,
	): void {
		$this->markTestSkippedIfExtensionNotLoaded( 'CentralAuth' );
		$this->overrideConfigValues( [
			'SkipCaptchaMinimumEditCount' => 10,
			'SkipCaptchaMinimumEditCountExemptGlobalGroups' => [ 'captcha-exempt' ],
		] );
		$this->getDb()->newInsertQueryBuilder()
			->insertInto( 'global_group_permissions' )
			->rows( [
				[ 'ggp_group' => 'captcha-exempt', 'ggp_permission' => 'skipcaptcha' ],
				[ 'ggp_group' => 'global-ipblock-exempt', 'ggp_permission' => 'skipcaptcha' ],
			] )
			->caller( __METHOD__ )
			->execute();

		$testUser = $this->getMutableTestUser();
		$centralUser = CentralAuthTestUser::newFromTestUser( $testUser )
			->save( $this->getDb() )
			->getCentralUser();
		foreach ( $globalGroups as $globalGroup ) {
			$centralUser->addToGlobalGroup( $globalGroup );
		}

		$user = $testUser->getUser();
		$user->clearInstanceCache();
		$this->assertSame( $expectedUserHasSkipCaptchaRight, $user->isAllowed( 'skipcaptcha' ) );
	}

	public static function provideTestOnUserGetRightsRemoveForGlobalGroups(): array {
		return [
			'User in exempt global group' => [
				'globalGroups' => [ 'captcha-exempt' ],
				'expectedUserHasSkipCaptchaRight' => true,
			],
			'User in exempt and non-exempt global groups' => [
				'globalGroups' => [ 'captcha-exempt', 'global-ipblock-exempt' ],
				'expectedUserHasSkipCaptchaRight' => true,
			],
			'User only in non-exempt global group' => [
				'globalGroups' => [ 'global-ipblock-exempt' ],
				'expectedUserHasSkipCaptchaRight' => false,
			],
		];
	}

	public function testOnUserGetRightsRemoveForUserWithoutGlobalAccount(): void {
		$this->markTestSkippedIfExtensionNotLoaded( 'CentralAuth' );
		$this->overrideConfigValues( [
			'SkipCaptchaMinimumEditCount' => 10,
			'SkipCaptchaMinimumEditCountExemptGlobalGroups' => [ 'captcha-exempt' ],
		] );
		$this->setGroupPermissions( 'sysop', 'skipcaptcha', true );

		$user = $this->getMutableTestUser( [ 'sysop' ] )->getUser();
		$this->assertFalse( $user->isAllowed( 'skipcaptcha' ) );
	}
}
