<?php

declare( strict_types = 1 );

namespace MediaWiki\Extension\ConfirmEdit\Tests\Integration\Hooks\Handlers;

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
}
