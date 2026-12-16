<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\ConfirmEdit\Hooks\Handlers;

use MediaWiki\Config\Config;
use MediaWiki\Extension\ConfirmEdit\hCaptcha\HCaptcha;
use MediaWiki\Extension\ConfirmEdit\Services\CaptchaFactory;
use MediaWiki\Extension\ConfirmEdit\Services\CaptchaForActionLookup;
use MediaWiki\Extension\VisualEditor\Services\VisualEditorAvailabilityLookup;
use MediaWiki\Output\Hook\MakeGlobalVariablesScriptHook;
use MediaWiki\Output\OutputPage;
use MediaWiki\Registration\ExtensionRegistry;
use MobileContext;

/**
 * Adds a JavaScript configuration variable that indicates what kind of captcha is required to be completed for
 * editing the page that the user is viewing or editing. This is only the generic sense, as the specific content
 * of the edit may cause a captcha to appear at save time.
 *
 * Used by the VisualEditor and MobileFrontend integrations to determine if they need to display hCaptcha to the
 * user.
 */
class MakeGlobalVariablesScriptHookHandler implements MakeGlobalVariablesScriptHook {

	public function __construct(
		private readonly ExtensionRegistry $extensionRegistry,
		private readonly Config $config,
		private readonly CaptchaFactory $captchaFactory,
		private readonly CaptchaForActionLookup $captchaForActionLookup,
		private readonly ?VisualEditorAvailabilityLookup $visualEditorAvailabilityLookup = null,
		private readonly ?MobileContext $mobileContext = null
	) {
	}

	/** @inheritDoc */
	public function onMakeGlobalVariablesScript( &$vars, $out ): void {
		if ( !$out->canUseWikiPage() ) {
			$vars['wgConfirmEditCaptchaNeededForGenericEdit'] = false;
			return;
		}

		$mobileFrontendAvailable = $this->extensionRegistry->isLoaded( 'MobileFrontend' );
		$visualEditorAvailable = $this->extensionRegistry->isLoaded( 'VisualEditor' );

		if ( $visualEditorAvailable && $this->visualEditorAvailabilityLookup !== null ) {
			$visualEditorAvailable = $this->visualEditorAvailabilityLookup->isAvailable(
				$out->getTitle(), $out->getRequest(), $out->getUser()
			);
		}

		if ( $mobileFrontendAvailable && $this->mobileContext !== null ) {
			$mobileFrontendAvailable = $this->mobileContext->shouldDisplayMobileView();
		}

		$captchaInstance = $this->captchaFactory->getGlobalInstanceFromContext( $out );
		$neededCaptcha = $this->captchaForActionLookup->getCaptchaForGenericEdit(
			$out->getWikiPage(),
			$out->getContext()
		);

		$vars['wgConfirmEditCaptchaNeededForGenericEdit'] = $neededCaptcha ?
			strtolower( $neededCaptcha->getName() ) :
			false;
		$vars['wgConfirmEditForceShowCaptcha'] = $captchaInstance->shouldForceShowCaptcha();

		if ( $neededCaptcha instanceof HCaptcha ) {
			$vars['wgConfirmEditHCaptchaSiteKey'] = $neededCaptcha->getSiteKeyForAction();
		}

		// Load hCaptcha unconditionally if in use as MobileFrontend doesn't reload
		// and it's unknown on page load if something like AbuseFilter will require
		// the module on server response.
		$usingHCaptcha = strtolower( $captchaInstance->getName() ) === 'hcaptcha';

		if (
			$mobileFrontendAvailable &&
			$this->config->get( 'HCaptchaEnabledInMobileFrontend' ) &&
			$usingHCaptcha
		) {
			if ( $this->extensionRegistry->isLoaded( 'Abuse Filter' ) ) {
				$vars['wgConfirmEditMobileHCaptchaAbuseFilterEnabled'] = true;
			}

			$this->addHCaptchaModules( $out, $vars, true );
		} elseif ( $visualEditorAvailable && $usingHCaptcha ) {
			$this->addHCaptchaModules( $out, $vars, $mobileFrontendAvailable );
		}
	}

	/**
	 * Adds the HCaptcha modules to the current page.
	 *
	 * If the $initMobileFrontendModules flag is set, this additionally adds a
	 * variable to the page that makes the MobileFrontend call additional
	 * initialization code.
	 *
	 * @param OutputPage $out Current page
	 * @param array &$vars Page variables
	 * @param bool $initMobileFrontendModules Whether to call MF-specific init code
	 * @return void
	 */
	private function addHCaptchaModules(
		OutputPage $out,
		array &$vars,
		bool $initMobileFrontendModules
	): void {
		$requiredModule = 'ext.confirmEdit.hCaptcha';

		if ( $initMobileFrontendModules ) {
			$mfInitModulesKey = 'wgMobileFrontendSourceEditorInitializeModules';
			$modulesToInit = $vars[$mfInitModulesKey] ?? [];

			if ( !in_array( $requiredModule, $modulesToInit ) ) {
				$modulesToInit[] = $requiredModule;
			}

			$vars[$mfInitModulesKey] = $modulesToInit;
		}

		$out->addModules( $requiredModule );
	}
}
