<?php

namespace WikiOasis\Spring;

use MediaWiki\Config\Config;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\ResourceLoader\CodexModule;
use MediaWiki\ResourceLoader\Context;
use Throwable;

/**
 * The icons.json the wizard module ships.
 *
 * Steps, flows, templates and presets all name their own icon in configuration, so
 * the list cannot be static: it is built at request time from the icons Spring uses
 * itself plus every icon named in configuration.
 */
class SpringIcons {

	/**
	 * The wizard's own chrome, plus the icons the shipped configuration names.
	 * Listing the second group keeps the default wizard whole even if a farm's own
	 * configuration turns out to be malformed.
	 */
	private const DEFAULT_ICONS = [
		'cdxIconCheck',
		'cdxIconCopy',
		'cdxIconLanguage',
		'cdxIconLinkExternal',
		'cdxIconNext',
		'cdxIconShare',
		'cdxIconSuccess',
		'cdxIconArticles',
		'cdxIconEdit',
		'cdxIconHistory',
		'cdxIconImage',
		'cdxIconLightbulb',
		'cdxIconLock',
		'cdxIconLogoMediaWiki',
		'cdxIconPalette',
		'cdxIconPuzzle',
		'cdxIconSettings',
		'cdxIconTemplateAdd',
		'cdxIconUnLock',
		'cdxIconUpload',
		'cdxIconUserAnonymous',
		'cdxIconUserGroup',
		'cdxIconUserRights',
	];

	/** The configuration arrays an 'icon' key can appear in. */
	private const ICON_SOURCES = [
		ConfigNames::Flows,
		ConfigNames::SharePlatforms,
		ConfigNames::Steps,
		ConfigNames::Templates,
	];

	/**
	 * How far down to look. A preset's icon already sits four levels in, and a farm
	 * may nest its own steps deeper still; the limit is only here to stop a
	 * configuration mistake recursing forever.
	 */
	private const MAX_DEPTH = 8;

	/**
	 * @param Context $context
	 * @param Config $config
	 * @return array Icon name => icon, as CodexModule wants it
	 */
	public static function getIcons( Context $context, Config $config ): array {
		$names = array_values( array_unique( array_merge(
			self::DEFAULT_ICONS,
			self::collectConfiguredIcons( $config )
		) ) );

		try {
			$icons = CodexModule::getIcons( $context, $config, $names );

			// Codex drops an unknown name silently, leaving the step to render no
			// icon with nothing anywhere to say why.
			$missing = array_diff( $names, array_keys( $icons ) );
			if ( $missing ) {
				LoggerFactory::getInstance( 'Spring' )->warning(
					'these icon names are not Codex icons and will not render: '
					. implode( ', ', $missing )
				);
			}

			return $icons;
		} catch ( Throwable $e ) {
			// Some Codex versions throw instead. Falling back beats a wizard that
			// cannot load at all.
			LoggerFactory::getInstance( 'Spring' )->warning(
				'dropping configured icons: ' . $e->getMessage()
			);
			return CodexModule::getIcons( $context, $config, self::DEFAULT_ICONS );
		}
	}

	/**
	 * Every icon named anywhere in Spring's configuration.
	 *
	 * @return string[]
	 */
	private static function collectConfiguredIcons( Config $config ): array {
		$icons = [];

		foreach ( self::ICON_SOURCES as $name ) {
			if ( !$config->has( $name ) ) {
				continue;
			}

			self::walk( (array)$config->get( $name ), self::MAX_DEPTH, $icons );
		}

		return $icons;
	}

	/**
	 * @param array $data
	 * @param int $depth How many levels below $data an icon may still be found
	 * @param string[] &$icons
	 */
	private static function walk( array $data, int $depth, array &$icons ): void {
		foreach ( $data as $key => $value ) {
			if ( $key === 'icon' && is_string( $value ) && self::isIconName( $value ) ) {
				$icons[] = $value;
				continue;
			}

			if ( $depth > 0 && is_array( $value ) ) {
				self::walk( $value, $depth - 1, $icons );
			}
		}
	}

	/**
	 * Codex throws for an icon it does not know, so one typo in LocalSettings.php
	 * would otherwise take the whole module down.
	 */
	private static function isIconName( string $value ): bool {
		return (bool)preg_match( '/^cdxIcon[A-Za-z0-9]+$/', $value );
	}
}
