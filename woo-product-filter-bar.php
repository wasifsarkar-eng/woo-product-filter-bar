<?php
/**
 * Plugin Name: Woo Product Filter Bar
 * Description: A responsive AJAX WooCommerce product filter bar with keyword, category, attribute, and price-range controls.
 * Version: 1.0.7
 * Author: Muhammad Wasif
 * Text Domain: woo-product-filter-bar
 * Requires Plugins: woocommerce
 */

defined( 'ABSPATH' ) || exit;

final class WPF_Bar {
	const VERSION = '1.0.7';
	const OPTION  = 'wpf_bar_settings';

	public function __construct() {
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_results_page_assets' ), 20 );
		add_action( 'wp_ajax_wpf_filter_products', array( $this, 'ajax_filter' ) );
		add_action( 'wp_ajax_nopriv_wpf_filter_products', array( $this, 'ajax_filter' ) );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'the_content', array( $this, 'append_new_page_results' ) );
	}

	public function register_shortcode() {
		add_shortcode( 'woocommerce_product_filter', array( $this, 'render_shortcode' ) );
	}

	public function register_assets() {
		wp_register_style( 'wpf-bar', plugins_url( 'assets/filter-bar.css', __FILE__ ), array(), self::VERSION );
		wp_register_script( 'wpf-bar', plugins_url( 'assets/filter-bar.js', __FILE__ ), array(), self::VERSION, true );
	}

	public function enqueue_results_page_assets() {
		$settings = $this->settings();
		if ( 'page' !== $settings['results_location'] || empty( $_GET['wpf_search'] ) || ! is_page( absint( $settings['results_page_id'] ) ) ) { return; }
		wp_enqueue_style( 'wpf-bar' ); wp_enqueue_script( 'wpf-bar' );
		wp_localize_script( 'wpf-bar', 'WPFBar', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'wpf_filter_products' ), 'currency' => get_woocommerce_currency_symbol() ) );
	}

	private function defaults() {
		return array(
			'button_label' => __( 'Search', 'woo-product-filter-bar' ),
			'keyword_placeholder' => __( 'Search keywords, e.g. Zam, Aura, Scale...', 'woo-product-filter-bar' ),
			'attribute_taxonomy' => '',
			'button_color' => '#91e414',
			'live_update' => 0,
			'products_per_page' => 12,
			'results_location' => 'inline',
			'results_page_id' => 0,
		);
	}

	private function settings() {
		return wp_parse_args( get_option( self::OPTION, array() ), $this->defaults() );
	}

	private function attribute_taxonomy( $settings ) {
		$taxonomy = sanitize_key( $settings['attribute_taxonomy'] );
		if ( $taxonomy && taxonomy_exists( $taxonomy ) ) {
			return $taxonomy;
		}
		$attributes = wc_get_attribute_taxonomies();
		if ( ! empty( $attributes ) ) {
			return wc_attribute_taxonomy_name( $attributes[0]->attribute_name );
		}
		return '';
	}

	private function price_bounds() {
		global $wpdb;
		$table = $wpdb->wc_product_meta_lookup;
		if ( ! $table ) {
			return array( 0, 1000 );
		}
		$row = $wpdb->get_row( "SELECT MIN(min_price) AS minimum, MAX(max_price) AS maximum FROM {$table} WHERE product_id > 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$min = isset( $row->minimum ) ? (float) $row->minimum : 0;
		$max = isset( $row->maximum ) ? (float) $row->maximum : 1000;
		return array( floor( $min ), max( ceil( $max ), floor( $min ) + 1 ) );
	}

	public function render_shortcode() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return '<p>' . esc_html__( 'WooCommerce must be active to use this product filter.', 'woo-product-filter-bar' ) . '</p>';
		}
		$settings  = $this->settings();
		$attribute = $this->attribute_taxonomy( $settings );
		$terms     = $attribute ? get_terms( array( 'taxonomy' => $attribute, 'hide_empty' => true ) ) : array();
		$categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) );
		$tags       = get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => true ) );
		list( $min, $max ) = $this->price_bounds();
		wp_enqueue_style( 'wpf-bar' );
		wp_enqueue_script( 'wpf-bar' );
		wp_localize_script( 'wpf-bar', 'WPFBar', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'wpf_filter_products' ), 'currency' => get_woocommerce_currency_symbol() ) );
		ob_start();
		?>
		<?php $new_page = 'page' === $settings['results_location'] && $settings['results_page_id']; ?>
		<div class="wpf-bar" style="--wpf-button: <?php echo esc_attr( $settings['button_color'] ); ?>" data-live="<?php echo esc_attr( $settings['live_update'] ); ?>" data-results-location="<?php echo $new_page ? 'page' : 'inline'; ?>">
			<form class="wpf-form" action="<?php echo esc_url( $new_page ? get_permalink( $settings['results_page_id'] ) : wc_get_page_permalink( 'shop' ) ); ?>" method="get">
				<?php if ( $new_page ) : ?><input type="hidden" name="wpf_search" value="1"><?php endif; ?>
				<div class="wpf-main-row">
					<label class="wpf-keyword"><span class="screen-reader-text"><?php esc_html_e( 'Search products', 'woo-product-filter-bar' ); ?></span><span aria-hidden="true">⌕</span><input type="search" name="keyword" placeholder="<?php echo esc_attr( $settings['keyword_placeholder'] ); ?>"></label>
					<?php if ( $attribute ) : ?><select name="attribute"><option value=""><?php echo esc_html( sprintf( __( 'All %s', 'woo-product-filter-bar' ), wc_attribute_label( $attribute ) ) ); ?></option><?php foreach ( $terms as $term ) : ?><option value="<?php echo esc_attr( $term->slug ); ?>"><?php echo esc_html( $term->name ); ?></option><?php endforeach; ?></select><?php endif; ?>
					<select name="category"><option value=""><?php esc_html_e( 'All Industries', 'woo-product-filter-bar' ); ?></option><?php foreach ( $categories as $category ) : ?><option value="<?php echo esc_attr( $category->slug ); ?>"><?php echo esc_html( $category->name ); ?></option><?php endforeach; ?></select>
					<select name="tag"><option value=""><?php esc_html_e( 'All Tags', 'woo-product-filter-bar' ); ?></option><?php foreach ( $tags as $tag ) : ?><option value="<?php echo esc_attr( $tag->slug ); ?>"><?php echo esc_html( $tag->name ); ?></option><?php endforeach; ?></select>
					<button type="submit"><?php echo esc_html( $settings['button_label'] ); ?> <span aria-hidden="true">→</span></button>
				</div>
				<div class="wpf-price-row" data-min="<?php echo esc_attr( $min ); ?>" data-max="<?php echo esc_attr( $max ); ?>">
					<strong><?php esc_html_e( 'Price range:', 'woo-product-filter-bar' ); ?></strong><output><?php echo wp_kses_post( wc_price( $min ) . ' – ' . wc_price( $max ) ); ?></output>
					<div class="wpf-range-wrap"><div class="wpf-range-track"></div><input aria-label="<?php esc_attr_e( 'Minimum price', 'woo-product-filter-bar' ); ?>" type="range" name="min_price" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" value="<?php echo esc_attr( $min ); ?>"><input aria-label="<?php esc_attr_e( 'Maximum price', 'woo-product-filter-bar' ); ?>" type="range" name="max_price" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" value="<?php echo esc_attr( $max ); ?>"></div>
				</div>
			</form><?php if ( ! $new_page ) : ?><div class="wpf-results" aria-live="polite"></div><?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	public function ajax_filter() {
		check_ajax_referer( 'wpf_filter_products', 'nonce' );
		$args = array( 'status' => 'publish', 'limit' => absint( $this->settings()['products_per_page'] ) );
		$keyword = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';
		if ( $keyword ) {
			$args['include'] = $this->search_product_ids( $keyword );
		}
		$tax_query = array();
		$settings = $this->settings(); $attribute = $this->attribute_taxonomy( $settings );
		foreach ( array( 'category' => 'product_cat', 'tag' => 'product_tag', 'attribute' => $attribute ) as $field => $taxonomy ) {
			if ( $taxonomy && ! empty( $_POST[ $field ] ) ) { $tax_query[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => sanitize_title( wp_unslash( $_POST[ $field ] ) ) ); }
		}
		if ( $tax_query ) { $args['tax_query'] = $tax_query; }
		$min = isset( $_POST['min_price'] ) ? (float) wp_unslash( $_POST['min_price'] ) : 0;
		$max = isset( $_POST['max_price'] ) ? (float) wp_unslash( $_POST['max_price'] ) : PHP_FLOAT_MAX;
		$args['min_price'] = min( $min, $max ); $args['max_price'] = max( $min, $max );
		$products = ( new WC_Product_Query( $args ) )->get_products();
		$view = isset( $_POST['view'] ) && 'list' === sanitize_key( wp_unslash( $_POST['view'] ) ) ? 'list' : 'grid';
		wp_send_json_success( array( 'html' => $this->results_markup( $products, $view ) ) );
	}

	private function results_markup( $products, $view ) {
		ob_start();
		if ( ! $products ) { echo '<p class="wpf-empty">' . esc_html__( 'No products match your filters.', 'woo-product-filter-bar' ) . '</p>'; return ob_get_clean(); }
		?>
		<div class="wpf-results-toolbar"><strong><?php echo esc_html( sprintf( _n( '%d product found', '%d products found', count( $products ), 'woo-product-filter-bar' ), count( $products ) ) ); ?></strong><div class="wpf-view-switch" role="group" aria-label="<?php esc_attr_e( 'Results display', 'woo-product-filter-bar' ); ?>"><button type="button" data-view="grid" class="<?php echo 'grid' === $view ? 'is-active' : ''; ?>">&#9638; <span>Grid</span></button><button type="button" data-view="list" class="<?php echo 'list' === $view ? 'is-active' : ''; ?>">&#9776; <span>List</span></button></div></div>
		<div class="wpf-products wpf-view-<?php echo esc_attr( $view ); ?>">
		<?php foreach ( $products as $product ) : $GLOBALS['product'] = $product; ?>
			<article class="wpf-product-card"><a class="wpf-product-image" href="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>"><?php echo $product->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a><div class="wpf-product-details"><h3><a href="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></h3><div class="wpf-product-price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div><p><?php echo esc_html( wp_trim_words( $product->get_short_description(), 18 ) ); ?></p><?php woocommerce_template_loop_add_to_cart(); ?></div></article>
		<?php endforeach; ?></div><?php return ob_get_clean();
	}

	public function append_new_page_results( $content ) {
		$settings = $this->settings();
		if ( ! is_main_query() || ! in_the_loop() || ! is_page( absint( $settings['results_page_id'] ) ) || empty( $_GET['wpf_search'] ) || 'page' !== $settings['results_location'] ) { return $content; }
		$params = array_intersect_key( wp_unslash( $_GET ), array_flip( array( 'keyword', 'category', 'tag', 'attribute', 'min_price', 'max_price' ) ) );
		return $content . '<div class="wpf-results wpf-new-page-results" data-wpf-query="' . esc_attr( wp_json_encode( $params ) ) . '" aria-live="polite"></div>';
	}

	/** Search product titles plus matching product-category and product-tag names. */
	private function search_product_ids( $keyword ) {
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 's' => $keyword, 'fields' => 'ids', 'posts_per_page' => 100 ) );
		$term_ids = array();
		foreach ( array( 'product_cat', 'product_tag' ) as $taxonomy ) {
			$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'name__like' => $keyword, 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) ) { $term_ids[ $taxonomy ] = $terms; }
		}
		foreach ( $term_ids as $taxonomy => $terms ) {
			if ( $terms ) {
				$ids = array_merge( $ids, get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => 100, 'tax_query' => array( array( 'taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => $terms ) ) ) ) );
			}
		}
		$ids = array_unique( array_map( 'absint', $ids ) );
		return $ids ? $ids : array( 0 );
	}

	public function add_settings_page() { add_submenu_page( 'woocommerce', __( 'Product Filter Bar', 'woo-product-filter-bar' ), __( 'Product Filter Bar', 'woo-product-filter-bar' ), 'manage_woocommerce', 'wpf-bar-settings', array( $this, 'settings_page' ) ); }
	public function register_settings() { register_setting( 'wpf_bar', self::OPTION, array( 'sanitize_callback' => array( $this, 'sanitize_settings' ) ) ); }
	public function sanitize_settings( $input ) { $defaults = $this->defaults(); return array( 'button_label' => sanitize_text_field( $input['button_label'] ?? $defaults['button_label'] ), 'keyword_placeholder' => sanitize_text_field( $input['keyword_placeholder'] ?? $defaults['keyword_placeholder'] ), 'attribute_taxonomy' => sanitize_key( $input['attribute_taxonomy'] ?? '' ), 'button_color' => sanitize_hex_color( $input['button_color'] ?? '' ) ?: $defaults['button_color'], 'live_update' => empty( $input['live_update'] ) ? 0 : 1, 'products_per_page' => max( 1, absint( $input['products_per_page'] ?? $defaults['products_per_page'] ) ), 'results_location' => in_array( $input['results_location'] ?? '', array( 'inline', 'page' ), true ) ? $input['results_location'] : 'inline', 'results_page_id' => absint( $input['results_page_id'] ?? 0 ) ); }
	public function settings_page() { $s = $this->settings(); $attributes = wc_get_attribute_taxonomies(); $pages = get_pages(); ?><div class="wrap"><h1><?php esc_html_e( 'Product Filter Bar', 'woo-product-filter-bar' ); ?></h1><form method="post" action="options.php"><?php settings_fields( 'wpf_bar' ); ?><table class="form-table"><tr><th><label for="button_label">Button label</label></th><td><input id="button_label" name="<?php echo esc_attr( self::OPTION ); ?>[button_label]" value="<?php echo esc_attr( $s['button_label'] ); ?>"></td></tr><tr><th><label for="keyword_placeholder">Search placeholder</label></th><td><input class="regular-text" id="keyword_placeholder" name="<?php echo esc_attr( self::OPTION ); ?>[keyword_placeholder]" value="<?php echo esc_attr( $s['keyword_placeholder'] ); ?>"></td></tr><tr><th><label for="attribute_taxonomy">Attribute filter</label></th><td><select id="attribute_taxonomy" name="<?php echo esc_attr( self::OPTION ); ?>[attribute_taxonomy]"><option value="">Auto-select first attribute</option><?php foreach ( $attributes as $a ) { $tax = wc_attribute_taxonomy_name( $a->attribute_name ); printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $tax ), selected( $s['attribute_taxonomy'], $tax, false ), esc_html( $a->attribute_label ) ); } ?></select></td></tr><tr><th><label for="button_color">Button colour</label></th><td><input type="color" id="button_color" name="<?php echo esc_attr( self::OPTION ); ?>[button_color]" value="<?php echo esc_attr( $s['button_color'] ); ?>"></td></tr><tr><th>Results location</th><td><label><input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[results_location]" value="inline" <?php checked( $s['results_location'], 'inline' ); ?>> Inline AJAX results</label><br><label><input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[results_location]" value="page" <?php checked( $s['results_location'], 'page' ); ?>> Show results on a new page</label><p><select name="<?php echo esc_attr( self::OPTION ); ?>[results_page_id]"><option value="0">Select a results page</option><?php foreach ( $pages as $page ) { printf( '<option value="%1$d" %2$s>%3$s</option>', absint( $page->ID ), selected( $s['results_page_id'], $page->ID, false ), esc_html( $page->post_title ) ); } ?></select></p><p class="description">Choose a page, then select “Show results on a new page”. The plugin appends matching results there automatically.</p></td></tr><tr><th>Live update</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[live_update]" value="1" <?php checked( $s['live_update'] ); ?>> Update while filters change</label></td></tr><tr><th><label for="products_per_page">Products per request</label></th><td><input type="number" min="1" id="products_per_page" name="<?php echo esc_attr( self::OPTION ); ?>[products_per_page]" value="<?php echo esc_attr( $s['products_per_page'] ); ?>"></td></tr></table><?php submit_button(); ?></form></div><?php }
}

new WPF_Bar();
