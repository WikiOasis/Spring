<?php

namespace WikiOasis\Spring\Tests\Integration\Steps;

use DOMDocument;
use DOMElement;
use MediaWiki\Context\RequestContext;
use MediaWiki\MainConfigNames;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;
use WikiOasis\Spring\Steps\WelcomeStep;

/**
 * The welcome step's body is the one string the wizard hands to v-html, and the
 * message it comes from can be rewritten by anyone with 'editinterface'. These tests
 * hold that boundary: the message parser has to be what stands between an interface
 * editor and the wizard's DOM, and it has to keep standing there under a farm's own
 * configuration — including a farm that has turned $wgRawHtml on for page content.
 *
 * They are written against the HTML rather than against the string, because escaped
 * markup is a pass and not a failure: a message saying &lt;script&gt; in so many
 * words is text, and asserting on substrings cannot tell the two apart.
 *
 * @covers \WikiOasis\Spring\Steps\WelcomeStep
 * @group Spring
 * @group Database
 */
class WelcomeStepTest extends MediaWikiIntegrationTestCase {

	private const MESSAGE = 'spring-test-welcome-body';

	protected function setUp(): void {
		parent::setUp();

		$this->overrideConfigValues( [
			// What an interface editor writes has to be what the step reads.
			MainConfigNames::UseDatabaseMessages => true,
			// The awkward case, not the comfortable one: <html> available to page
			// content must still not be available through a message.
			MainConfigNames::RawHtml => true,
		] );
	}

	/**
	 * The step as ObjectFactory would build it for a farm, pointed at a message this
	 * test owns.
	 */
	private function newStep( array $config = [ 'body-message' => self::MESSAGE ] ): WelcomeStep {
		return new WelcomeStep(
			'welcome', $config, $this->getServiceContainer()->getMainConfig()
		);
	}

	/** Writes the message an interface editor would have written. */
	private function setMessage( string $wikitext ): void {
		$this->editPage(
			Title::makeTitle( NS_MEDIAWIKI, ucfirst( self::MESSAGE ) ), $wikitext
		);
	}

	private function getBody( array $config = [ 'body-message' => self::MESSAGE ] ): ?string {
		$context = RequestContext::newExtraneousContext(
			Title::makeTitle( NS_MAIN, 'Main Page' )
		);

		return $this->newStep( $config )->getDefinition( $context )['body'];
	}

	/**
	 * @dataProvider provideHostileMessages
	 */
	public function testHostileMessageCannotScript( string $wikitext ): void {
		$this->setMessage( $wikitext );

		$this->assertHtmlIsInert( (string)$this->getBody() );
	}

	public static function provideHostileMessages(): array {
		return [
			'script tag' => [ '<script>alert(1)</script>' ],
			'raw html tag' => [ '<html><script>alert(1)</script></html>' ],
			'raw html handler' => [ '<html><img src="x" onerror="alert(1)"></html>' ],
			'event handler' => [ '<div onmouseover="alert(1)">hover</div>' ],
			'javascript href' => [ '<a href="javascript:alert(1)">click</a>' ],
			'javascript link' => [ '[javascript:alert(1) click]' ],
			'image error handler' => [ '<img src="x" onerror="alert(1)">' ],
			'iframe' => [ '<iframe src="https://example.org"></iframe>' ],
			'style import' => [ '<style>@import url("//example.org/x.css");</style>' ],
		];
	}

	/**
	 * The other half of the boundary. A welcome message is meant to have paragraphs
	 * and links in it, so whatever guards the body must not be something that escapes
	 * the parser's own markup — which is what sanitising the parser's output, rather
	 * than trusting it, would do.
	 */
	public function testOrdinaryMessageKeepsItsMarkup(): void {
		$this->setMessage(
			"Welcome to your wiki.\n\n" .
			"* [[Project:About|About]]\n" .
			"* [https://example.org Elsewhere]\n\n" .
			"'''Bold''' and ''italic''."
		);

		$body = (string)$this->getBody();

		$this->assertStringContainsString( '<p>', $body );
		$this->assertStringContainsString( '<ul>', $body );
		$this->assertStringContainsString( '<b>Bold</b>', $body );
		$this->assertStringContainsString( '<i>italic</i>', $body );
		// Attribute order is the parser's business, so look for the links themselves.
		$this->assertStringContainsString( 'href="https://example.org"', $body );
		$this->assertStringContainsString( '>About</a>', $body );
		$this->assertHtmlIsInert( $body );
	}

	/** A step with no message named sends no body, rather than an empty one. */
	public function testNoBodyMessageConfigured(): void {
		$this->assertNull( $this->getBody( [] ) );
		$this->assertNull( $this->getBody( [ 'body-message' => '' ] ) );
	}

	/**
	 * Asserts that nothing in $html can run: no element that executes what it
	 * contains or fetches, no event handler, and no URL whose protocol is a way to
	 * run script.
	 */
	private function assertHtmlIsInert( string $html ): void {
		$document = new DOMDocument();
		// Wrapped, and errors suppressed, because this is a fragment rather than a
		// document; what matters is the tree it parses to, which is the tree a
		// browser handed the same fragment would build.
		$document->loadHTML(
			'<meta charset="utf-8"><div>' . $html . '</div>',
			LIBXML_NOERROR | LIBXML_NOWARNING
		);

		foreach ( $document->getElementsByTagName( '*' ) as $element ) {
			$this->assertInstanceOf( DOMElement::class, $element );
			$name = strtolower( $element->nodeName );

			$this->assertNotContains( $name, [ 'script', 'style', 'iframe', 'object', 'embed' ],
				"A <$name> reached the welcome body: $html"
			);

			foreach ( $element->attributes as $attribute ) {
				$attributeName = strtolower( $attribute->nodeName );

				$this->assertStringStartsNotWith( 'on', $attributeName,
					"An event handler reached the welcome body: $html"
				);

				if ( in_array( $attributeName, [ 'href', 'src', 'poster' ], true ) ) {
					$this->assertDoesNotMatchRegularExpression(
						'/^\s*(javascript|vbscript|data)\s*:/i',
						$attribute->nodeValue ?? '',
						"A script URL reached the welcome body: $html"
					);
				}
			}
		}
	}
}
