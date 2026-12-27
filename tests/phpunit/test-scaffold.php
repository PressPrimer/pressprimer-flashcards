<?php
/**
 * Scaffold tests: versions agree, classes autoload, activation is safe.
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

use PHPUnit\Framework\TestCase;

class Test_Scaffold extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['pressprimer_flashcards_test_options'] = [];
	}

	private function match_in_file( string $pattern, string $file ): string {
		$contents = file_get_contents( PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . $file );
		$this->assertSame( 1, preg_match( $pattern, $contents, $matches ), "No match in {$file}" );

		return $matches[1];
	}

	public function test_version_numbers_agree() {
		$header = $this->match_in_file( '/^ \* Version:\s+(\S+)$/m', 'pressprimer-flashcards.php' );

		$this->assertSame( $header, $this->match_in_file( "/'PRESSPRIMER_FLASHCARDS_VERSION', '([^']+)'/", 'pressprimer-flashcards.php' ) );
		$this->assertSame( $header, $this->match_in_file( '/^Stable tag: (\S+)$/m', 'readme.txt' ) );
		$this->assertSame( $header, $this->match_in_file( '/^  "version": "([^"]+)"/m', 'package.json' ) );
	}

	public function test_every_include_autoloads() {
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS )
		);
		$count = 0;

		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}

			$name = preg_replace( '/^(class|abstract|interface)-/', '', $file->getBasename( '.php' ) );
			$name = str_replace( '-', '_', $name );

			// Class names are case-insensitive, but the prefix check is not.
			$name = str_replace( 'pressprimer_flashcards_', 'PressPrimer_Flashcards_', $name );

			$this->assertTrue( class_exists( $name ) || interface_exists( $name ), $file->getPathname() );
			++$count;
		}

		$this->assertGreaterThan( 0, $count );
	}

	public function test_activation_stores_version_and_resets_the_uninstall_opt_in() {
		update_option( 'pressprimer_flashcards_remove_data_on_uninstall', 1 );

		PressPrimer_Flashcards_Activator::activate();

		$this->assertSame( 0, get_option( 'pressprimer_flashcards_remove_data_on_uninstall' ) );
		$this->assertSame( PRESSPRIMER_FLASHCARDS_VERSION, get_option( 'pressprimer_flashcards_version' ) );
	}
}
