<?php

namespace WikiOasis\Spring\Services;

use MediaWiki\Config\Config;
use MediaWiki\Context\IContextSource;
use WikiOasis\Spring\ConfigNames;
use WikiOasis\Spring\Labels;

class ImportSources {

	public function __construct(
		private readonly Config $mainConfig
	) {
	}

	/**
	 * @return array Source key => definition
	 */
	public function getAll(): array {
		return array_filter(
			(array)$this->mainConfig->get( ConfigNames::ImportSources ),
			static fn ( $source ): bool => is_array( $source )
		);
	}

	public function has( string $key ): bool {
		return $key !== '' && isset( $this->getAll()[$key] );
	}

	/**
	 * @param array $keys
	 * @return string[]
	 */
	public function filterKeys( array $keys ): array {
		$sources = $this->getAll();

		return array_values( array_unique( array_filter(
			$keys,
			static fn ( $key ): bool => is_string( $key ) && isset( $sources[$key] )
		) ) );
	}

	/**
	 * @return ?array The definition, or null when the farm does not offer this key
	 */
	public function get( string $key ): ?array {
		return $this->getAll()[$key] ?? null;
	}

	public function getLabel( IContextSource $context, string $key ): string {
		return Labels::resolve( $context, $this->get( $key ) ?? [], 'label', $key );
	}

	public function resolveFile( string $key ): ?string {
		$source = $this->get( $key );
		if ( $source === null ) {
			return null;
		}

		$file = $source['file'] ?? null;
		if ( !is_string( $file ) || $file === '' ) {
			return null;
		}

		$directory = (string)$this->mainConfig->get( ConfigNames::ImportDirectory );

		if ( $directory === '' ) {
			$path = realpath( $file );
			return $path !== false && is_file( $path ) && is_readable( $path ) ? $path : null;
		}

		$base = realpath( $directory );
		if ( $base === false ) {
			return null;
		}

		$path = realpath( str_starts_with( $file, '/' ) ? $file : "$base/$file" );
		if ( $path === false || !is_file( $path ) || !is_readable( $path ) ) {
			return null;
		}

		return str_starts_with( $path, rtrim( $base, '/' ) . '/' ) ? $path : null;
	}
}
