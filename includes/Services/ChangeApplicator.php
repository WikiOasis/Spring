<?php

namespace WikiOasis\Spring\Services;

use MediaWiki\Config\ServiceOptions;
use MediaWiki\Context\IContextSource;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\Logging\ManualLogEntry;
use MediaWiki\SpecialPage\SpecialPage;
use Miraheze\ManageWiki\ConfigNames as ManageWikiConfigNames;
use Miraheze\ManageWiki\Helpers\Factories\ModuleFactory;
use Miraheze\ManageWiki\IModule;
use StatusValue;
use WikiOasis\Spring\ChangeSet;
use WikiOasis\Spring\ConfigNames;

/**
 * Commits a ChangeSet through ManageWiki
 */
class ChangeApplicator {

	public const CONSTRUCTOR_OPTIONS = [
		ConfigNames::LogManageWikiChanges,
		ManageWikiConfigNames::Extensions,
	];

	public function __construct(
		private readonly Catalogue $catalogue,
		private readonly ModuleFactory $moduleFactory,
		private readonly ServiceOptions $options
	) {
		$options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
	}

	/**
	 * @param ChangeSet $changes
	 * @param IContextSource $context Whose authority the changes are made under
	 * @param string $dbname
	 * @param string $reason Written to the ManageWiki log entries
	 * @return StatusValue Good if everything that could be applied was
	 */
	public function apply(
		ChangeSet $changes,
		IContextSource $context,
		string $dbname,
		string $reason
	): StatusValue {
		$status = StatusValue::newGood();

		$known = array_keys( (array)$this->options->get( ManageWikiConfigNames::Extensions ) );
		$enable = $this->filterKnown( $changes->getEnabledExtensions(), $known );
		$disable = $this->filterKnown( $changes->getDisabledExtensions(), $known );

		$this->checkExtensionSet( $enable, $disable, $dbname, $status );
		if ( !$status->isGood() ) {
			return $status;
		}

		$this->applyCore( $changes, $context, $dbname, $reason, $status );
		if ( !$status->isGood() ) {
			return $status;
		}

		$this->applyExtensions( $enable, $disable, $context, $dbname, $reason, $status );
		if ( !$status->isGood() ) {
			return $status;
		}

		$this->applySettings( $changes, $context, $dbname, $reason, $status );
		if ( !$status->isGood() ) {
			return $status;
		}

		$this->applyPermissions( $changes, $context, $dbname, $reason, $status );

		return $status;
	}

	private function applyCore(
		ChangeSet $changes,
		IContextSource $context,
		string $dbname,
		string $reason,
		StatusValue $status
	): void {
		$private = $changes->getPrivate();
		$extraFields = $changes->getExtraFields();

		if ( ( $private === null && !$extraFields ) || !$this->moduleFactory->isEnabled( 'core' ) ) {
			return;
		}

		$mwCore = $this->moduleFactory->core( $dbname );

		if ( $private !== null && $mwCore->isPrivate() !== $private ) {
			if ( $private ) {
				$mwCore->markPrivate();
			} else {
				$mwCore->markPublic();
			}
		}

		foreach ( $extraFields as $field => $data ) {
			$mwCore->setExtraFieldData( $field, $data['value'], default: $data['default'] );
		}

		$this->commit( $mwCore, $context, $dbname, $reason, $status );
	}

	/**
	 * @param string[] $enable
	 * @param string[] $disable
	 */
	private function checkExtensionSet(
		array $enable,
		array $disable,
		string $dbname,
		StatusValue $status
	): void {
		if ( !$this->moduleFactory->isEnabled( 'extensions' ) ) {
			return;
		}

		$live = $this->moduleFactory->extensions( $dbname )->list();
		$final = array_values( array_diff( array_unique( array_merge( $live, $enable ) ), $disable ) );

		foreach ( $this->catalogue->validateSelection( $final ) as $error ) {
			foreach ( $error as $key => $params ) {
				$status->fatal( $key, ...(array)$params );
			}
		}
	}

	/**
	 * @param string[] $enable
	 * @param string[] $disable
	 */
	private function applyExtensions(
		array $enable,
		array $disable,
		IContextSource $context,
		string $dbname,
		string $reason,
		StatusValue $status
	): void {
		if ( ( !$enable && !$disable ) || !$this->moduleFactory->isEnabled( 'extensions' ) ) {
			return;
		}

		$mwExtensions = $this->moduleFactory->extensions( $dbname );
		$live = $mwExtensions->list();

		$missing = array_values( array_diff( $enable, $live ) );
		if ( $missing ) {
			$mwExtensions->add( $missing );
		}

		$present = array_values( array_intersect( $disable, $live ) );
		if ( $present ) {
			$mwExtensions->remove( $present );
		}

		$this->commit( $mwExtensions, $context, $dbname, $reason, $status );
	}

	private function applySettings(
		ChangeSet $changes,
		IContextSource $context,
		string $dbname,
		string $reason,
		StatusValue $status
	): void {
		$settings = $changes->getSettings();
		if ( !$settings || !$this->moduleFactory->isEnabled( 'settings' ) ) {
			return;
		}

		$mwSettings = $this->moduleFactory->settings( $dbname );
		$mwSettings->modify( $settings, default: null );

		$this->commit( $mwSettings, $context, $dbname, $reason, $status );
	}

	private function applyPermissions(
		ChangeSet $changes,
		IContextSource $context,
		string $dbname,
		string $reason,
		StatusValue $status
	): void {
		$permissions = $changes->getPermissions();
		if ( !$permissions || !$this->moduleFactory->isEnabled( 'permissions' ) ) {
			return;
		}

		$mwPermissions = $this->moduleFactory->permissions( $dbname );

		foreach ( $permissions as $group => $data ) {
			$payload = [];

			if ( $data['grant'] ) {
				$payload['permissions']['add'] = $data['grant'];
			}

			if ( $data['revoke'] ) {
				$payload['permissions']['remove'] = $data['revoke'];
			}

			if ( $data['addgroups'] ) {
				$payload['addgroups']['add'] = $data['addgroups'];
			}

			if ( $data['removegroups'] ) {
				$payload['removegroups']['add'] = $data['removegroups'];
			}

			if ( $payload ) {
				$mwPermissions->modify( $group, $payload );
			}
		}

		$this->commit( $mwPermissions, $context, $dbname, $reason, $status );
	}

	/**
	 * @param string[] $keys
	 * @param string[] $known
	 * @return string[]
	 */
	private function filterKnown( array $keys, array $known ): array {
		$filtered = [];

		foreach ( $keys as $key ) {
			if ( in_array( $key, $known, true ) ) {
				$filtered[] = $key;
				continue;
			}

			LoggerFactory::getInstance( 'Spring' )->warning(
"ignoring '$key', which is not in " . ManageWikiConfigNames::Extensions . '.'
			);
		}

		return $filtered;
	}

	private function commit(
		IModule $module,
		IContextSource $context,
		string $dbname,
		string $reason,
		StatusValue $status
	): void {
		if ( !$module->hasChanges() ) {
			$this->collectErrors( $module, $status );
			return;
		}

		$module->commit();

		if ( $module->getErrors() ) {
			$this->collectErrors( $module, $status );
			return;
		}

		if ( !$this->options->get( ConfigNames::LogManageWikiChanges ) ) {
			return;
		}

		if ( $module->getLogAction() !== 'rights' ) {
			$module->addLogParam( '4::wiki', $dbname );
		}

		$logEntry = new ManualLogEntry( 'managewiki', $module->getLogAction() );
		$logEntry->setPerformer( $context->getUser() );
		$logEntry->setTarget( SpecialPage::getTitleFor( 'ManageWiki' ) );
		$logEntry->setComment( $reason );
		$logEntry->setParameters( $module->getLogParams() );
		$logEntry->publish( $logEntry->insert() );
	}

	private function collectErrors( IModule $module, StatusValue $status ): void {
		foreach ( $module->getErrors() as $error ) {
			foreach ( (array)$error as $key => $params ) {
				$status->fatal( $key, ...(array)$params );
			}
		}
	}
}
