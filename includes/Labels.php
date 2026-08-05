<?php

namespace WikiOasis\Spring;

use MediaWiki\Context\IContextSource;

/**
 * Every label the wizard shows comes out of configuration, so a sysadmin has to be
 * able to write either a message key or the text itself: 'label-message' is looked
 * up as a message, 'label' is taken literally.
 *
 * Resolving happens on the server so a custom key does not also have to be added to
 * the ResourceLoader module's message list.
 */
class Labels {

	/**
	 * @param IContextSource $context
	 * @param array $spec The configuration array the label lives in
	 * @param string $key The base name, e.g. 'label' for 'label' / 'label-message'
	 * @param string $default Returned when neither form is set
	 * @return string
	 */
	public static function resolve(
		IContextSource $context,
		array $spec,
		string $key,
		string $default = ''
	): string {
		$message = $spec["$key-message"] ?? null;
		if ( $message !== null && $message !== '' ) {
			return $context->msg( $message )->text();
		}

		$literal = $spec[$key] ?? null;
		if ( $literal !== null && $literal !== '' ) {
			return (string)$literal;
		}

		return $default;
	}

	/**
	 * As resolve(), but returns null rather than an empty string when a label was
	 * not configured, so that the client can leave the element out entirely.
	 */
	public static function optional(
		IContextSource $context,
		array $spec,
		string $key
	): ?string {
		$resolved = self::resolve( $context, $spec, $key );
		return $resolved === '' ? null : $resolved;
	}
}
