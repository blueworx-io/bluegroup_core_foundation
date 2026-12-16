<?php
namespace Blueworx\PageLock\Tests;

use PHPUnit\Framework\TestCase;
use Blueworx\PageLock\v1\Lock;

/**
 * Where the two rules meet: a client may add, remove and reorder the items of a
 * Spectra list, but may not bring in a style the list does not already have.
 */
final class PageLockListStylesTest extends TestCase {

	protected function setUp(): void {
		bwpe_stub_reset();
		$GLOBALS['bwpl_removed']       = [];
		$GLOBALS['bwpl_blocks']        = [];
		$GLOBALS['bwpl_revisions']     = [];
		$GLOBALS['bwpl_wpautop_fails'] = [];
	}

	private static function attrs( array $attrs ): string {
		return $attrs ? ' ' . json_encode( $attrs ) : '';
	}

	/** An item as Spectra's editor saves it: no markup of its own, and its place written into it and its icon. */
	private static function item( string $words, int $place, array $item = [], array $icon = [], array $text = [], array $wrapper = [] ): string {
		return '<!-- wp:spectra/list-child-item' . self::attrs( [ 'index' => $place, 'spectraId' => 'i-' . $words ] + $item ) . ' -->'
			. '<!-- wp:spectra/list-child-icon' . self::attrs( [ 'itemIndex' => $place, 'spectraId' => 'c-' . $words ] + $icon ) . ' /-->'
			. '<!-- wp:spectra/container' . self::attrs( [ 'variationSelected' => true, 'spectraId' => 'w-' . $words ] + $wrapper ) . ' -->'
			. '<!-- wp:spectra/content' . self::attrs( [ 'text' => $words ] + $text ) . ' /-->'
			. '<!-- /wp:spectra/container -->'
			. '<!-- /wp:spectra/list-child-item -->';
	}

	private static function page( string ...$items ): string {
		return '<!-- wp:spectra/container {"backgroundColor":"primary","spectraId":"hero"} -->'
			. '<!-- wp:spectra/list {"textColor":"accent","spectraId":"list"} -->' . implode( '', $items ) . '<!-- /wp:spectra/list -->'
			. '<!-- /wp:spectra/container -->';
	}

	private const RED  = [ 'textColor' => 'red' ];
	private const BLUE = [ 'textColor' => 'blue' ];

	// Opening a page and saving it.

	public function test_the_places_spectras_editor_writes_into_items_are_not_a_style_change(): void {
		$now = self::page( self::item( 'One', 1 ), self::item( 'Two', 2, [], [ 'isNested' => false ] ) );
		$was = preg_replace( '/"(?:index|itemIndex)":\d+,|"isNested":false,/', '', $now );
		$this->assertNotSame( $was, $now );
		$this->assertFalse( Lock::refuses( $was, $now ) );
	}

	// Items come and go.

	public function test_an_item_can_be_removed_from_a_list_whose_items_look_different(): void {
		$was = self::page( self::item( 'One', 1, self::RED ), self::item( 'Two', 2, self::BLUE ), self::item( 'Three', 3 ) );
		$this->assertFalse( Lock::refuses( $was, self::page( self::item( 'Two', 1, self::BLUE ), self::item( 'Three', 2 ) ) ) );
	}

	public function test_items_that_look_different_can_be_reordered(): void {
		$was = self::page( self::item( 'One', 1, self::RED ), self::item( 'Two', 2, self::BLUE ) );
		$this->assertFalse( Lock::refuses( $was, self::page( self::item( 'Two', 1, self::BLUE ), self::item( 'One', 2, self::RED ) ) ) );
	}

	public function test_an_item_like_the_others_or_a_new_plain_one_can_be_added(): void {
		$one = self::item( 'One', 1, self::RED, [ 'iconSize' => '20px' ], [ 'fontSize' => 'large' ] );
		$was = self::page( $one );
		$this->assertFalse( Lock::refuses( $was, self::page( $one, self::item( 'Two', 2, self::RED, [ 'iconSize' => '20px' ], [ 'fontSize' => 'large' ] ) ) ), 'a copy' );
		$this->assertFalse( Lock::refuses( $was, self::page( $one, self::item( 'Two', 2 ) ) ), 'a new one' );
		$this->assertFalse( Lock::refuses( $was, self::page( self::item( 'Two', 1 ) ) ), 'one taken off and a new one put in' );
	}

	public function test_the_first_item_can_be_added_to_an_empty_list(): void {
		$this->assertFalse( Lock::refuses( self::page(), self::page( self::item( 'One', 1 ) ) ) );
	}

	// But bring no new style.

	public function test_an_item_added_with_a_style_of_its_own_is_refused(): void {
		$one = self::item( 'One', 1 );
		$was = self::page( $one );
		$this->assertTrue( Lock::refuses( $was, self::page( $one, self::item( 'Two', 2, self::RED ) ) ), 'on the item' );
		$this->assertTrue( Lock::refuses( $was, self::page( $one, self::item( 'Two', 2, [], [ 'iconSize' => '90px' ] ) ) ), 'on its icon' );
		$this->assertTrue( Lock::refuses( $was, self::page( $one, self::item( 'Two', 2, [], [], [ 'fontSize' => 'huge' ] ) ) ), 'on its words' );
		$this->assertTrue( Lock::refuses( self::page(), self::page( self::item( 'One', 1, self::RED ) ) ), 'in an empty list' );
	}

	public function test_a_style_written_into_the_markup_of_a_new_item_is_refused(): void {
		$one   = self::item( 'One', 1 );
		$two   = self::item( 'Two', 2 );
		$plain = str_replace( '<!-- /wp:spectra/list-child-item -->', '<p>x</p><!-- /wp:spectra/list-child-item -->', $two );
		$this->assertFalse( Lock::refuses( self::page( $one ), self::page( $one, $plain ) ) );
		$this->assertTrue( Lock::refuses( self::page( $one ), self::page( $one, str_replace( '<p>', '<p style="color:red">', $plain ) ) ) );
		$this->assertTrue( Lock::refuses( self::page( $one ), self::page( $one, str_replace( '<p>', '<p class="huge">', $plain ) ) ) );
	}

	public function test_restyling_an_item_already_there_is_refused(): void {
		$was = self::page( self::item( 'One', 1 ), self::item( 'Two', 2 ) );
		$this->assertTrue( Lock::refuses( $was, self::page( self::item( 'One', 1 ), self::item( 'Two', 2, self::RED ) ) ) );
		$this->assertTrue( Lock::refuses( $was, self::page( self::item( 'One', 1, self::RED ) ) ), 'while another is removed' );
	}

	public function test_a_new_item_cannot_take_the_id_of_a_block_outside_the_list(): void {
		$one = self::item( 'One', 1 );
		$this->assertTrue( Lock::refuses( self::page( $one ), self::page( $one, str_replace( 'i-Two', 'hero', self::item( 'Two', 2 ) ) ) ) );
	}

	public function test_the_list_itself_keeps_its_style_while_items_change(): void {
		$one = self::item( 'One', 1 );
		$was = self::page( $one );
		$this->assertTrue( Lock::refuses( $was, str_replace( '"textColor":"accent"', '"textColor":"red"', self::page( $one, self::item( 'Two', 2 ) ) ) ) );
	}

	// The older Spectra list, whose items carry an id of their own in their markup.

	private static function old_item( string $id, string $words, array $attrs = [], string $class = '' ): string {
		return '<!-- wp:uagb/icon-list-child' . self::attrs( [ 'block_id' => $id, 'label' => $words ] + $attrs ) . ' -->'
			. '<div class="wp-block-uagb-icon-list-child uagb-block-' . $id . $class . '"><span class="uagb-icon-list__label">' . $words . '</span></div><!-- /wp:uagb/icon-list-child -->';
	}

	private static function old_page( string ...$items ): string {
		return '<!-- wp:uagb/icon-list {"block_id":"aaaa"} --><div class="wp-block-uagb-icon-list uagb-block-aaaa">' . implode( '', $items ) . '</div><!-- /wp:uagb/icon-list -->';
	}

	public function test_items_of_an_older_spectra_list_can_come_and_go_but_not_be_restyled(): void {
		$one = self::old_item( 'b1', 'One' );
		$two = self::old_item( 'b2', 'Two' );
		$was = self::old_page( $one, $two );
		$this->assertFalse( Lock::refuses( $was, self::old_page( $two ) ), 'removed' );
		$this->assertFalse( Lock::refuses( $was, self::old_page( $two, $one ) ), 'reordered' );
		$this->assertFalse( Lock::refuses( $was, self::old_page( $one, $two, self::old_item( 'b3', 'Three' ) ) ), 'added' );
		$this->assertTrue( Lock::refuses( $was, self::old_page( $one, $two, self::old_item( 'b3', 'Three', [ 'icon_color' => 'red' ] ) ) ), 'added with a colour' );
		$this->assertTrue( Lock::refuses( $was, self::old_page( $one, $two, self::old_item( 'b3', 'Three', [], ' huge' ) ) ), 'added with a class' );
	}

	public function test_a_new_item_cannot_bring_coloured_words(): void {
		$one = self::item( 'One', 1 );
		$two = str_replace( '"text":"Two"', '"text":' . json_encode( '<mark style="color:red">Two</mark>' ), self::item( 'Two', 2 ) );
		$this->assertTrue( Lock::refuses( self::page( $one ), self::page( $one, $two ) ) );
		$this->assertFalse( Lock::refuses( self::page( $one, $two ), self::page( $two ) ), 'one that was there stays' );
	}

	public function test_the_flag_spectra_fills_in_on_the_words_of_an_item_is_let_through(): void {
		$one = self::item( 'One', 1, [], [], [ 'fontSize' => 'large' ] );
		$this->assertFalse( Lock::refuses( self::page( $one ), self::page( self::item( 'One', 1, [], [], [ 'fontSize' => 'large', 'isRootBlock' => false ] ) ) ) );
		$this->assertFalse( Lock::refuses( self::page( $one ), self::page( $one, self::item( 'Two', 2, [], [], [ 'isRootBlock' => false ] ) ) ) );
	}

	public function test_a_new_icon_takes_its_turn_from_the_list_it_is_in(): void {
		$page = static function ( string $inner ): string {
			return '<!-- wp:spectra/list {"spectraId":"outer"} --><!-- wp:spectra/list {"rotation":45,"spectraId":"inner"} -->' . $inner . '<!-- /wp:spectra/list --><!-- /wp:spectra/list -->';
		};
		$this->assertFalse( Lock::refuses( $page( '' ), $page( self::item( 'One', 1, [], [ 'rotation' => 45 ] ) ) ) );
		$this->assertTrue( Lock::refuses( $page( '' ), $page( self::item( 'One', 1, [], [ 'rotation' => 90 ] ) ) ) );
	}

	public function test_an_item_duplicated_in_the_editor_keeps_its_ids(): void {
		$one = self::item( 'One', 1, self::RED );
		$two = self::item( 'Two', 2 );
		$was = self::page( $one, $two );
		$this->assertFalse( Lock::refuses( $was, self::page( $one, $one, $two ) ) );
		$this->assertTrue( Lock::refuses( $was, self::page( $one, $two, str_replace( 'i-Two', 'i-One', $two ) ) ), 'the id of one with the look of another' );
	}
}
