<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\ConfirmEdit\Services;

use MediaWiki\Context\DerivativeContext;
use MediaWiki\Context\IContextSource;
use MediaWiki\Extension\ConfirmEdit\SimpleCaptcha\SimpleCaptcha;
use MediaWiki\Page\ProperPageIdentity;
use MediaWiki\Page\WikiPageFactory;
use MediaWiki\Request\DerivativeRequest;

/**
 * Determines which CAPTCHA, if any, a user would need to complete to perform an action.
 *
 * The content of the action is ignored, so a CAPTCHA may still be required when the action
 * is performed (for example, when an edit adds URLs).
 *
 * @since 1.48
 */
class CaptchaForActionLookup {

	public function __construct(
		private readonly CaptchaFactory $captchaFactory,
		private readonly WikiPageFactory $wikiPageFactory,
	) {
	}

	/**
	 * Returns the CAPTCHA that the user in the given context would need to complete to make
	 * any edit to the given page, or null if no CAPTCHA is needed.
	 */
	public function getCaptchaForGenericEdit(
		ProperPageIdentity $page,
		IContextSource $context
	): ?SimpleCaptcha {
		$wikiPage = $this->wikiPageFactory->newFromTitle( $page );

		$derivativeContext = new DerivativeContext( $context );
		// A non-posted request skips the checks that need the content of the edit
		$derivativeContext->setRequest( new DerivativeRequest( $context->getRequest(), [] ) );
		$derivativeContext->setWikiPage( $wikiPage );

		$captcha = $this->captchaFactory->getGlobalInstanceFromContext( $derivativeContext );
		if ( !$captcha->shouldCheck( $wikiPage, '', '', $derivativeContext ) ) {
			return null;
		}

		return $captcha;
	}
}
