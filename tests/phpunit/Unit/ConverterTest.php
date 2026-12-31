<?php
/**
 * Unit tests for NExT_Blogspot2WP_Converter.
 *
 * @package NExT_Blogspot2WP
 */

namespace NExT\Blogspot2WP\Tests\Unit;

use Brain\Monkey\Functions;
use NExT_Blogspot2WP_Converter;
use NExT_Blogspot2WP_Image;
use Yoast\WPTestUtils\BrainMonkey\TestCase;

/**
 * @coversDefaultClass \NExT_Blogspot2WP_Converter
 */
final class ConverterTest extends TestCase {

	/**
	 * Set up WordPress function stubs used by the converter.
	 */
	protected function set_up(): void {
		parent::set_up();

		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		// WordPress コアの serialize_block_attributes() と同じエスケープを行うスタブ。
		Functions\when( 'serialize_block_attributes' )->alias(
			static function ( $attrs ) {
				$json = json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
				$json = preg_replace( '/--/', '\\u002d\\u002d', $json );
				$json = preg_replace( '/</', '\\u003c', $json );
				$json = preg_replace( '/>/', '\\u003e', $json );
				$json = preg_replace( '/&/', '\\u0026', $json );
				return preg_replace( '/\\\\"/', '\\u0022', $json );
			}
		);
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'esc_html' )->returnArg();
		Functions\when( 'esc_attr' )->returnArg();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
	}

	/**
	 * Create a converter with a mocked image handler.
	 */
	private function make_converter(): NExT_Blogspot2WP_Converter {
		$image = $this->createMock( NExT_Blogspot2WP_Image::class );
		return new NExT_Blogspot2WP_Converter( $image );
	}

	/**
	 * @covers ::convert
	 */
	public function test_returns_empty_string_for_empty_html(): void {
		$this->assertSame( '', $this->make_converter()->convert( '' ) );
	}

	/**
	 * @covers ::convert
	 */
	public function test_converts_heading_to_core_heading_block(): void {
		$result = $this->make_converter()->convert( '<h2>Hello World</h2>' );

		$this->assertStringContainsString( '<!-- wp:core/heading', $result );
		$this->assertStringContainsString( 'wp-block-heading', $result );
		$this->assertStringContainsString( 'Hello World', $result );
	}

	/**
	 * @covers ::convert
	 */
	public function test_converts_paragraph_to_core_paragraph_block(): void {
		$result = $this->make_converter()->convert( '<p>Some text</p>' );

		$this->assertStringContainsString( '<!-- wp:core/paragraph', $result );
		$this->assertStringContainsString( 'Some text', $result );
	}

	/**
	 * @covers ::convert
	 */
	public function test_converts_unordered_list_to_core_list_block(): void {
		$result = $this->make_converter()->convert( '<ul><li>one</li><li>two</li></ul>' );

		$this->assertStringContainsString( '<!-- wp:core/list', $result );
		$this->assertStringContainsString( '<li>one</li>', $result );
		$this->assertStringContainsString( '<li>two</li>', $result );
	}

	/**
	 * フィード由来の値でブロックコメントが途中で閉じられないこと。
	 *
	 * @covers ::convert
	 */
	public function test_block_attributes_cannot_close_block_comment(): void {
		$result = $this->make_converter()->convert(
			'<iframe src="https://example.com/x--><script>alert(1)</script>"></iframe>'
		);

		$first_line = strtok( $result, "\n" );
		$this->assertStringStartsWith( '<!-- wp:core/embed {', $first_line );
		$this->assertStringEndsWith( '} -->', $first_line );
		$this->assertSame( 1, substr_count( $first_line, '-->' ) );
		$this->assertStringNotContainsString( '<script', $first_line );
	}
}
