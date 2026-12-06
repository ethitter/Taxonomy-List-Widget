<?php
/**
 * Class TaxonomyListWidgetTest
 *
 * @package Taxonomy_List_Widget
 */

/**
 * Exercises the plugin's public functions, widget class and hooks.
 *
 * PHP notices, warnings and deprecations are converted to exceptions by the
 * PHPUnit configuration, so any raised while these run will fail the test.
 */
class TaxonomyListWidgetTest extends WP_UnitTestCase {
	/**
	 * IDs of the tags created for each test, keyed by name.
	 *
	 * @var array
	 */
	protected $tags = array();

	/**
	 * Create tags with one, two and three posts, plus an unused tag.
	 */
	public function set_up() {
		parent::set_up();

		foreach ( array( 'alpha', 'beta-long-name', 'gamma' ) as $i => $name ) {
			$this->tags[ $name ] = self::factory()->tag->create( array( 'name' => $name ) );
			self::factory()->post->create_many( $i + 1, array( 'tags_input' => array( $name ) ) );
		}
		$this->tags['empty'] = self::factory()->tag->create( array( 'name' => 'empty' ) );
	}

	public function test_plugin_bootstrapped() {
		global $taxonomy_list_widget_plugin, $wp_widget_factory;
		$this->assertInstanceOf( 'taxonomy_list_widget_plugin', $taxonomy_list_widget_plugin );
		$this->assertArrayHasKey( 'taxonomy_list_widget', $wp_widget_factory->widgets );
		$this->assertNotFalse( has_action( 'split_shared_term', array( $taxonomy_list_widget_plugin, 'action_split_shared_term' ) ) );
		$taxonomy_list_widget_plugin->load_textdomain();
		$taxonomy_list_widget_plugin->activation_hook();
	}

	public function test_default_render() {
		$out = taxonomy_list_widget();
		$this->assertStringStartsWith( '<ul class="tlw-list">', $out );
		$this->assertSame( 3, substr_count( $out, '<li>' ) );
		$this->assertStringContainsString( 'rel="nofollow"', $out );
		$this->assertStringNotContainsString( 'empty', $out );
		$this->assertLessThan( strpos( $out, 'gamma' ), strpos( $out, 'alpha' ) );
	}

	public function test_render_options() {
		$out = taxonomy_list_widget(
			array(
				'delimiter'       => 'ol',
				'hide_empty'      => false,
				'post_counts'     => true,
				'orderby'         => 'count',
				'order'           => 'DESC',
				'max_name_length' => 4,
				'cutoff'          => '~',
				'rel'             => 'dofollow',
			),
			7
		);
		$this->assertStringStartsWith( '<ol class="tlw-list" id="taxonomy_list_widget_list_7">', $out );
		$this->assertSame( 4, substr_count( $out, '<li>' ) );
		$this->assertStringContainsString( 'beta~ (2)', $out );
		$this->assertStringContainsString( 'gamm~ (3)', $out );
		$this->assertStringContainsString( 'rel="dofollow"', $out );
		$this->assertLessThan( strpos( $out, 'alph' ), strpos( $out, 'gamm' ) );

		$out = taxonomy_list_widget( array( 'delimiter' => 'nl', 'limit' => 2 ), 'My ID' );
		$this->assertStringContainsString( '<div class="tlw-list" id="my-id">', $out );
		$this->assertSame( 2, substr_count( $out, '<br />' ) );

		$out = taxonomy_list_widget( array( 'threshold' => 2 ) );
		$this->assertStringNotContainsString( 'alpha', $out );
		$this->assertSame( 2, substr_count( $out, '<li>' ) );

		$out = taxonomy_list_widget(
			array(
				'delimiter'        => 'custom',
				'delimiter_custom' => array(
					'before_list' => '<p>',
					'after_list'  => '</p>',
					'before_item' => '<span>',
					'after_item'  => '</span>',
				),
			)
		);
		$this->assertStringStartsWith( '<p><span><a ', $out );
		$this->assertStringEndsWith( '</span></p>', $out );
	}

	public function test_include_exclude() {
		$out = taxonomy_list_widget( array( 'incexc' => 'include', 'incexc_ids' => $this->tags['alpha'] . ', ' . $this->tags['gamma'] ) );
		$this->assertSame( 2, substr_count( $out, '<li>' ) );
		$this->assertStringNotContainsString( 'beta', $out );

		$out = taxonomy_list_widget( array( 'incexc' => 'exclude', 'incexc_ids' => array( $this->tags['alpha'] ) ) );
		$this->assertSame( 2, substr_count( $out, '<li>' ) );
		$this->assertStringNotContainsString( 'alpha', $out );
	}

	public function test_no_terms_and_bad_taxonomy() {
		$this->assertFalse( taxonomy_list_widget( array( 'incexc' => 'include', 'incexc_ids' => '999999' ) ) );
		// Invalid taxonomy is discarded by sanitization, falling back to post_tag.
		$this->assertStringContainsString( 'alpha', taxonomy_list_widget( array( 'taxonomy' => 'nope' ) ) );
		// Unsanitized path with a bad taxonomy yields a WP_Error from get_terms().
		$this->assertFalse( $GLOBALS['taxonomy_list_widget_plugin']->render_list( array( 'taxonomy' => 'nope' ) ) );
	}

	public function test_custom_taxonomy() {
		register_taxonomy( 'tlw_tax', 'post', array( 'public' => true, 'hierarchical' => false ) );
		$term = self::factory()->term->create( array( 'taxonomy' => 'tlw_tax', 'name' => 'custom-term' ) );
		wp_set_object_terms( self::factory()->post->create(), array( $term ), 'tlw_tax' );
		$out = taxonomy_list_widget( array( 'taxonomy' => 'tlw_tax' ) );
		$this->assertStringContainsString( 'custom-term', $out );
		$this->assertStringContainsString( 'href="', $out );
	}

	public function test_sanitize_options() {
		$p = $GLOBALS['taxonomy_list_widget_plugin'];
		$s = $p->sanitize_options(
			array(
				'title'       => ' <b>T</b> ',
				'limit'       => '-5',
				'threshold'   => 'x',
				'order'       => 'bogus',
				'orderby'     => 'bogus',
				'incexc'      => 'bogus',
				'incexc_ids'  => '3, 1,0,abc, 2',
				'hide_empty'  => '0',
				'post_counts' => '1',
				'delimiter'   => 'bogus',
				'rel'         => 'bogus',
				'cutoff'      => '',
			)
		);
		$this->assertSame( 'T', $s['title'] );
		$this->assertSame( 5, $s['limit'] );
		$this->assertSame( 0, $s['threshold'] );
		$this->assertSame( 'ASC', $s['order'] );
		$this->assertSame( 'name', $s['orderby'] );
		$this->assertSame( 'exclude', $s['incexc'] );
		$this->assertSame( array( 1, 2, 3 ), $s['incexc_ids'] );
		$this->assertFalse( $s['hide_empty'] );
		$this->assertTrue( $s['post_counts'] );
		$this->assertSame( 'ul', $s['delimiter'] );
		$this->assertSame( 'nofollow', $s['rel'] );
		$this->assertSame( '&hellip;', $s['cutoff'] );
		$this->assertSame( $p->option_defaults, array_intersect_key( $p->sanitize_options( null ), $p->option_defaults ) );
	}

	public function test_widget_class() {
		global $wp_widget_factory;
		$w = $wp_widget_factory->widgets['taxonomy_list_widget'];
		$w->_set( 3 );
		$args = array(
			'before_widget' => '<section>',
			'after_widget'  => '</section>',
			'before_title'  => '<h2>',
			'after_title'   => '</h2>',
		);

		ob_start();
		$w->widget( $args, array() );
		$out = ob_get_clean();
		$this->assertStringStartsWith( '<section><h2>Tags</h2><ul class="tlw-list" id="taxonomy_list_widget_list_3">', $out );

		$instance = $w->update(
			array(
				'title'            => 'Mine',
				'taxonomy'         => 'post_tag',
				'delimiter'        => 'custom',
				'delimiter_custom' => array( 'before_list' => '<p>', 'after_list' => '</p>', 'before_item' => '', 'after_item' => ', ' ),
				'incexc_ids'       => '1,2',
			),
			array()
		);
		$this->assertTrue( $instance['hide_empty'] );
		$this->assertIsArray( $instance['delimiter'] );

		foreach ( array( array(), $instance ) as $i ) {
			ob_start();
			$w->form( $i );
			$form = ob_get_clean();
			$this->assertStringContainsString( 'widget-taxonomy_list_widget[3][taxonomy]', $form );
			$this->assertStringContainsString( '<option value="post_tag" selected=\'selected\'>', $form );
		}
		$this->assertStringContainsString( 'value="1, 2"', $form );

		ob_start();
		the_widget( 'taxonomy_list_widget', array( 'title' => 'Via the_widget' ), $args );
		$this->assertStringContainsString( 'Via the_widget', ob_get_clean() );
	}

	public function test_split_shared_term() {
		$p = $GLOBALS['taxonomy_list_widget_plugin'];
		update_option(
			'widget_taxonomy_list_widget',
			array(
				2              => array( 'taxonomy' => 'post_tag', 'incexc_ids' => array( 10, 20 ) ),
				3              => array( 'taxonomy' => 'category', 'incexc_ids' => array( 10 ) ),
				4              => array( 'taxonomy' => 'post_tag', 'incexc_ids' => array() ),
				'_multiwidget' => 1,
			)
		);
		do_action( 'split_shared_term', 10, 99, 123, 'post_tag' );
		$opt = get_option( 'widget_taxonomy_list_widget' );
		$this->assertSame( array( 99, 20 ), $opt[2]['incexc_ids'] );
		$this->assertSame( array( 10 ), $opt[3]['incexc_ids'] );

		delete_option( 'widget_taxonomy_list_widget' );
		$p->action_split_shared_term( 1, 2, 3, 'post_tag' );
	}

	public function test_legacy_function_and_deactivation() {
		ob_start();
		TLW_direct( 3, true, '[', ']', (string) $this->tags['alpha'] );
		$out = ob_get_clean();
		$this->assertStringContainsString( '<!-- NOTICE:', $out );
		$this->assertStringContainsString( '[<a ', $out );
		$this->assertStringNotContainsString( 'alp', $out );
		ob_start();
		TLW_direct();
		ob_get_clean();

		$GLOBALS['taxonomy_list_widget_plugin']->deactivation_hook();
		$this->assertArrayNotHasKey( 'taxonomy_list_widget', $GLOBALS['wp_widget_factory']->widgets );
		register_widget( 'taxonomy_list_widget' );
	}
}
