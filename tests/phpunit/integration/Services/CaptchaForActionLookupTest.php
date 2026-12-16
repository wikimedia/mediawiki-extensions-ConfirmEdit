<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\ConfirmEdit\Tests\Integration\Services;

use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\ConfirmEdit\CaptchaTriggers;
use MediaWiki\Extension\ConfirmEdit\QuestyCaptcha\QuestyCaptcha;
use MediaWiki\Extension\ConfirmEdit\Services\CaptchaFactory;
use MediaWiki\Extension\ConfirmEdit\Services\CaptchaForActionLookup;
use MediaWiki\Extension\ConfirmEdit\SimpleCaptcha\SimpleCaptcha;
use MediaWiki\Extension\ConfirmEdit\Tests\Integration\CaptchaTestHelperTrait;
use MediaWiki\Page\ProperPageIdentity;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;

/**
 * @covers \MediaWiki\Extension\ConfirmEdit\Services\CaptchaForActionLookup
 * @group Database
 */
class CaptchaForActionLookupTest extends MediaWikiIntegrationTestCase {
	use CaptchaTestHelperTrait;

	protected function setUp(): void {
		parent::setUp();
		self::clearCaptchaFactoryGlobalInstances();

		// Other extensions may change whether a CAPTCHA is needed, which would make these tests unreliable
		$this->clearHooks( [
			'ConfirmEditCaptchaClass',
			'ConfirmEditCanUserSkipCaptcha',
			'ConfirmEditGetGlobalInstanceFromContext',
			'ConfirmEditTriggersCaptcha',
		] );
		$this->overrideConfigValue( 'CaptchaClass', 'SimpleCaptcha' );
	}

	private function getObjectUnderTest(): CaptchaForActionLookup {
		return $this->getServiceContainer()->get( 'ConfirmEditCaptchaForActionLookup' );
	}

	/**
	 * Gets a existing or non-existing page in the default wikitext namespace
	 */
	private function getPage( bool $exists ): ProperPageIdentity {
		$title = Title::makeTitle( $this->getDefaultWikitextNS(), 'CaptchaForActionLookupTest' );
		return $exists ?
			$this->getExistingTestPage( $title ) :
			$this->getNonexistingTestPage( $title );
	}

	/** @dataProvider provideGetCaptchaForGenericEdit */
	public function testGetCaptchaForGenericEdit(
		array $captchaTriggers,
		bool $pageExists,
		?string $expectedCaptchaClass
	): void {
		$this->overrideConfigValue( 'CaptchaTriggers', $captchaTriggers );

		$actual = $this->getObjectUnderTest()->getCaptchaForGenericEdit(
			$this->getPage( $pageExists ),
			RequestContext::getMain()
		);

		if ( $expectedCaptchaClass === null ) {
			$this->assertNull( $actual );
		} else {
			$this->assertInstanceOf( $expectedCaptchaClass, $actual );
		}
	}

	public static function provideGetCaptchaForGenericEdit(): array {
		return [
			'No triggers enabled' => [
				'captchaTriggers' => [
					CaptchaTriggers::EDIT => false,
					CaptchaTriggers::CREATE => false,
				],
				'pageExists' => true,
				'expectedCaptchaClass' => null,
			],
			'Edit trigger enabled for an existing page' => [
				'captchaTriggers' => [
					CaptchaTriggers::EDIT => [ 'trigger' => true, 'class' => 'QuestyCaptcha' ],
					CaptchaTriggers::CREATE => false,
				],
				'pageExists' => true,
				'expectedCaptchaClass' => QuestyCaptcha::class,
			],
			'Edit trigger enabled for a missing page uses the class for the create trigger' => [
				'captchaTriggers' => [
					CaptchaTriggers::EDIT => [ 'trigger' => true, 'class' => 'QuestyCaptcha' ],
					CaptchaTriggers::CREATE => [ 'trigger' => false, 'class' => 'SimpleCaptcha' ],
				],
				'pageExists' => false,
				'expectedCaptchaClass' => SimpleCaptcha::class,
			],
			'Create trigger enabled for an existing page' => [
				'captchaTriggers' => [
					CaptchaTriggers::EDIT => false,
					CaptchaTriggers::CREATE => [ 'trigger' => true, 'class' => 'QuestyCaptcha' ],
				],
				'pageExists' => true,
				'expectedCaptchaClass' => null,
			],
			'Create trigger enabled for a non-existing page' => [
				'captchaTriggers' => [
					CaptchaTriggers::EDIT => false,
					CaptchaTriggers::CREATE => [ 'trigger' => true, 'class' => 'QuestyCaptcha' ],
				],
				'pageExists' => false,
				'expectedCaptchaClass' => QuestyCaptcha::class,
			],
		];
	}

	public function testGetCaptchaForGenericEditWhenUserCanSkipCaptcha(): void {
		$this->overrideConfigValue( 'CaptchaTriggers', [ CaptchaTriggers::EDIT => true ] );

		$context = RequestContext::getMain();
		$context->setUser( $this->getTestSysop()->getUser() );

		$this->assertNull(
			$this->getObjectUnderTest()->getCaptchaForGenericEdit( $this->getPage( true ), $context ),
			'No CAPTCHA should be needed if the user has the skipcaptcha right'
		);
	}

	public function testGetCaptchaForGenericEditWhenForceShowCaptchaIsSet(): void {
		$this->overrideConfigValue( 'CaptchaTriggers', [ CaptchaTriggers::EDIT => false ] );

		/** @var CaptchaFactory $captchaFactory */
		$captchaFactory = $this->getServiceContainer()->get( 'ConfirmEditCaptchaFactory' );
		$captchaFactory->getGlobalInstance( CaptchaTriggers::EDIT )->setForceShowCaptcha( true );

		$this->assertInstanceOf(
			SimpleCaptcha::class,
			$this->getObjectUnderTest()->getCaptchaForGenericEdit( $this->getPage( true ), RequestContext::getMain() ),
			'A CAPTCHA should be needed if showing the CAPTCHA is forced'
		);
	}

	public function testGetCaptchaForGenericEditIgnoresContentChecksForPostedRequests(): void {
		// This regex matches the empty content used for the check, so it would require a CAPTCHA if
		// the content checks were performed
		$this->overrideConfigValues( [
			'CaptchaTriggers' => [ CaptchaTriggers::EDIT => false ],
			'CaptchaRegexes' => [ '/^$/' ],
		] );

		$context = RequestContext::getMain();
		$context->setRequest( new FauxRequest( [], true ) );

		$this->assertNull(
			$this->getObjectUnderTest()->getCaptchaForGenericEdit( $this->getPage( true ), $context ),
			'Content based checks should not be performed for the generic edit method'
		);
	}
}
