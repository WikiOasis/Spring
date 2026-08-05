<?php

namespace WikiOasis\Spring\Tests\Unit\Services;

use MediaWiki\Config\ServiceOptions;
use MediaWiki\MainConfigNames;
use MediaWiki\Skin\SkinFactory;
use MediaWikiUnitTestCase;
use Miraheze\ManageWiki\Helpers\Factories\ModuleFactory;
use Miraheze\ManageWiki\Helpers\Factories\RequirementsFactory;
use WikiOasis\Spring\Services\Catalogue;

/**
 * @covers \WikiOasis\Spring\Services\Catalogue
 * @group Spring
 */
class CatalogueTest extends MediaWikiUnitTestCase {

	/**
	 * A farm's worth of entries in miniature, covering the shapes
	 * $wgManageWikiExtensions actually uses: a conflict declared by one side, one
	 * declared by both, a plain dependency, a dependency on a skin, and a nested
	 * "any one of these" group whose alternatives conflict with each other.
	 */
	private const EXTENSIONS = [
		'plain' => [
			'name' => 'Plain',
			'conflicts' => false,
			'requires' => [],
			'section' => 'other',
		],
		'needsplain' => [
			'name' => 'NeedsPlain',
			'conflicts' => false,
			'requires' => [ 'extensions' => [ 'plain' ] ],
			'section' => 'other',
		],
		'needsskin' => [
			'name' => 'NeedsSkin',
			'conflicts' => false,
			'requires' => [ 'extensions' => [ 'someskin' ] ],
			'section' => 'other',
		],
		'needseither' => [
			'name' => 'NeedsEither',
			'conflicts' => false,
			'requires' => [ 'extensions' => [ [ 'listone', 'listtwo' ] ] ],
			'section' => 'other',
		],
		'listone' => [
			'name' => 'ListOne',
			'conflicts' => 'listtwo',
			'requires' => [],
			'section' => 'other',
		],
		'listtwo' => [
			'name' => 'ListTwo',
			'conflicts' => 'listone',
			'requires' => [],
			'section' => 'other',
		],
		'onesided' => [
			'name' => 'OneSided',
			'conflicts' => 'plain',
			'requires' => [],
			'section' => 'other',
		],
		'someskin' => [
			'name' => 'SomeSkin',
			'conflicts' => false,
			'requires' => [],
			'section' => 'skins',
		],
	];

	private function newCatalogue(): Catalogue {
		return new Catalogue(
			$this->createMock( ModuleFactory::class ),
			$this->createMock( RequirementsFactory::class ),
			$this->createMock( SkinFactory::class ),
			new ServiceOptions(
				Catalogue::CONSTRUCTOR_OPTIONS,
				[
					'ManageWikiExtensions' => self::EXTENSIONS,
					'SpringExtensionSections' => [],
					'SpringHideUnavailable' => false,
					'SpringHighlightedExtensions' => [],
					'SpringHighlightedSkins' => [],
					'SpringSkinKeyOverrides' => [],
					'SpringSkinSections' => [ 'skins' ],
					MainConfigNames::DBname => 'testwiki',
				]
			)
		);
	}

	/**
	 * Reduces the errors to their message keys, so a case can say what went wrong
	 * without restating every parameter.
	 *
	 * @param array $errors
	 * @return string[]
	 */
	private function keysOf( array $errors ): array {
		$keys = [];
		foreach ( $errors as $error ) {
			foreach ( array_keys( $error ) as $key ) {
				$keys[] = $key;
			}
		}

		sort( $keys );
		return $keys;
	}

	/**
	 * @dataProvider provideSelections
	 * @param string[] $keys
	 * @param string[] $expected
	 */
	public function testValidateSelection( array $keys, array $expected ): void {
		$this->assertSame(
			$expected,
			$this->keysOf( $this->newCatalogue()->validateSelection( $keys ) )
		);
	}

	public static function provideSelections(): iterable {
		yield 'nothing selected' => [ [], [] ];

		yield 'no requirements' => [ [ 'plain' ], [] ];

		yield 'unknown keys are not this method\'s business' => [
			[ 'notregistered' ],
			[],
		];

		yield 'dependency missing' => [
			[ 'needsplain' ],
			[ 'spring-error-dependency' ],
		];

		yield 'dependency satisfied' => [
			[ 'needsplain', 'plain' ],
			[],
		];

		// The case that matters most: ManageWiki keeps skins in the same array, and
		// they are chosen in a different step from extensions, so a dependency
		// across the two can only be judged over the finished set.
		yield 'extension depending on a skin, skin missing' => [
			[ 'needsskin' ],
			[ 'spring-error-dependency' ],
		];

		yield 'extension depending on a skin, skin present' => [
			[ 'needsskin', 'someskin' ],
			[],
		];

		yield 'either-or dependency, neither present' => [
			[ 'needseither' ],
			[ 'spring-error-dependency-any' ],
		];

		yield 'either-or dependency, one present' => [
			[ 'needseither', 'listone' ],
			[],
		];

		// Both sides declare it, but it is one problem.
		yield 'mutual conflict is reported once' => [
			[ 'listone', 'listtwo' ],
			[ 'spring-error-conflict' ],
		];

		// ManageWiki only notices a conflict declared by an already-enabled
		// extension against one being turned on, so this direction is Spring's to
		// catch.
		yield 'conflict declared by only one side' => [
			[ 'onesided', 'plain' ],
			[ 'spring-error-conflict' ],
		];

		yield 'conflict and dependency together' => [
			[ 'onesided', 'plain', 'needsskin' ],
			[ 'spring-error-conflict', 'spring-error-dependency' ],
		];
	}

	public function testValidateSelectionNamesTheEntries(): void {
		$errors = $this->newCatalogue()->validateSelection( [ 'needsskin' ] );

		$this->assertSame(
			[ [ 'spring-error-dependency' => [ 'NeedsSkin', 'SomeSkin' ] ] ],
			$errors,
			'Errors should name entries as extension.json does, not by ManageWiki key'
		);
	}

	public function testGetNamesSkipsUnregisteredKeys(): void {
		$this->assertSame(
			[ 'plain' => 'Plain' ],
			$this->newCatalogue()->getNames( [ 'plain', 'notregistered' ] )
		);
	}
}
