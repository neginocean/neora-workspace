<?php
/**
 * Neora Studio — Phase 2 WooCommerce Catalog, Archetype Resolution & Archive Hooks.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'neora_child_is_catalog_archive_request' ) ) {
	/**
	 * Determine whether the current frontend request is a WooCommerce shop or taxonomy archive.
	 */
	function neora_child_is_catalog_archive_request(): bool {
		if ( ! function_exists( 'neora_child_is_woocommerce_active' ) || ! neora_child_is_woocommerce_active() ) {
			return false;
		}
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return false;
		}
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return true;
		}
		if ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
			return true;
		}
		if ( function_exists( 'is_post_type_archive' ) && is_post_type_archive( 'product' ) ) {
			return true;
		}
		if ( function_exists( 'is_search' ) && is_search() && function_exists( 'get_query_var' ) && 'product' === get_query_var( 'post_type' ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'neora_child_get_supported_archetypes' ) ) {
	/**
	 * Return supported Neora presentation archetypes and their localized labels.
	 *
	 * @return array<string, string>
	 */
	function neora_child_get_supported_archetypes(): array {
		return [
			'service'      => __( 'Service', 'neora-studio' ),
			'digital'      => __( 'Digital Kit', 'neora-studio' ),
			'subscription' => __( 'Subscription', 'neora-studio' ),
			'package'      => __( 'Package', 'neora-studio' ),
		];
	}
}

if ( ! function_exists( 'neora_child_resolve_product_archetype' ) ) {
	/**
	 * Resolve a product's visual presentation archetype using native WooCommerce properties
	 * and portable filter hooks before falling back to optional post meta.
	 *
	 * @param mixed $product WooCommerce product object or null.
	 */
	function neora_child_resolve_product_archetype( mixed $product ): string {
		$supported = array_keys( neora_child_get_supported_archetypes() );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_commerce_product_archetype', null, $product );
			if ( is_string( $filtered ) ) {
				$filtered_key = sanitize_key( $filtered );
				if ( in_array( $filtered_key, $supported, true ) ) {
					return $filtered_key;
				}
			}
		}

		if ( is_object( $product ) ) {
			$product_id = method_exists( $product, 'get_id' ) ? (int) $product->get_id() : 0;

			if ( $product_id > 0 && function_exists( 'get_post_meta' ) ) {
				$meta_archetype = sanitize_key( (string) get_post_meta( $product_id, '_neora_archetype', true ) );
				if ( in_array( $meta_archetype, $supported, true ) ) {
					return $meta_archetype;
				}
			}

			$product_type = method_exists( $product, 'get_type' ) ? sanitize_key( (string) $product->get_type() ) : 'simple';
			if ( in_array( $product_type, [ 'subscription', 'variable-subscription' ], true ) ) {
				return 'subscription';
			}

			if ( method_exists( $product, 'is_downloadable' ) && $product->is_downloadable() ) {
				return 'digital';
			}

			if ( 'grouped' === $product_type ) {
				return 'package';
			}

			if ( method_exists( $product, 'is_virtual' ) && $product->is_virtual() ) {
				return 'service';
			}

			if ( 'variable' === $product_type ) {
				return 'package';
			}
		}

		return 'digital';
	}
}

if ( ! function_exists( 'neora_child_get_archetype_label' ) ) {
	/**
	 * Map archetype key to a localized human-readable label.
	 */
	function neora_child_get_archetype_label( string $archetype ): string {
		$labels = neora_child_get_supported_archetypes();
		$key    = sanitize_key( $archetype );
		return $labels[ $key ] ?? __( 'Studio Offering', 'neora-studio' );
	}
}

if ( ! function_exists( 'neora_child_get_product_card_data' ) ) {
	/**
	 * Extract presentation arguments for child/product-card from a WooCommerce product.
	 *
	 * @param mixed $product WooCommerce product object.
	 * @return array<string, mixed>
	 */
	function neora_child_get_product_card_data( mixed $product ): array {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return [];
		}

		$product_id   = (int) $product->get_id();
		$title        = method_exists( $product, 'get_name' ) ? (string) $product->get_name() : '';
		$permalink    = method_exists( $product, 'get_permalink' ) ? (string) $product->get_permalink() : '';
		$price_html   = method_exists( $product, 'get_price_html' ) ? (string) $product->get_price_html() : '';
		$short_desc   = method_exists( $product, 'get_short_description' ) ? (string) $product->get_short_description() : '';
		$image_id     = method_exists( $product, 'get_image_id' ) ? (int) $product->get_image_id() : 0;
		$product_type = method_exists( $product, 'get_type' ) ? (string) $product->get_type() : 'simple';
		$archetype    = neora_child_resolve_product_archetype( $product );

		$excerpt = '';
		if ( '' !== trim( $short_desc ) ) {
			$stripped = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $short_desc ) : strip_tags( $short_desc );
			$excerpt  = function_exists( 'wp_trim_words' ) ? (string) wp_trim_words( $stripped, 18, '…' ) : trim( $stripped );
		}

		$category_name = __( 'Catalog', 'neora-studio' );
		if ( function_exists( 'get_the_terms' ) ) {
			$terms = get_the_terms( $product_id, 'product_cat' );
			if ( is_array( $terms ) && ! empty( $terms ) ) {
				foreach ( $terms as $term ) {
					if ( isset( $term->slug ) && 'uncategorized' !== $term->slug && ! empty( $term->name ) ) {
						$category_name = (string) $term->name;
						break;
					}
				}
				if ( __( 'Catalog', 'neora-studio' ) === $category_name && ! empty( $terms[0]->name ) ) {
					$category_name = (string) $terms[0]->name;
				}
			}
		}

		$is_purchasable = method_exists( $product, 'is_purchasable' ) && $product->is_purchasable();
		$is_in_stock    = method_exists( $product, 'is_in_stock' ) && $product->is_in_stock();
		$is_on_sale     = method_exists( $product, 'is_on_sale' ) && $product->is_on_sale();
		$supports_ajax  = method_exists( $product, 'supports' ) && $product->supports( 'ajax_add_to_cart' );
		$quick_add      = ( 'simple' === $product_type && $is_purchasable && $is_in_stock && $supports_ajax );

		$add_to_cart_url  = method_exists( $product, 'add_to_cart_url' ) ? (string) $product->add_to_cart_url() : $permalink;
		$add_to_cart_text = $quick_add
			? ( method_exists( $product, 'add_to_cart_text' ) ? (string) $product->add_to_cart_text() : __( 'Add to Bag', 'neora-studio' ) )
			: ( $is_in_stock ? __( 'View Options', 'neora-studio' ) : __( 'View Details', 'neora-studio' ) );

		return [
			'id'                => $product_id,
			'title'             => $title,
			'href'              => $permalink,
			'price_html'        => $price_html,
			'excerpt'           => $excerpt,
			'image_id'          => $image_id,
			'category'          => $category_name,
			'archetype'         => $archetype,
			'archetype_label'   => neora_child_get_archetype_label( $archetype ),
			'is_purchasable'    => $is_purchasable,
			'is_in_stock'       => $is_in_stock,
			'is_on_sale'        => $is_on_sale,
			'supports_quick_add'=> $quick_add,
			'add_to_cart_url'   => $add_to_cart_url,
			'add_to_cart_text'  => $add_to_cart_text,
		];
	}
}

if ( ! function_exists( 'neora_child_get_catalog_filter_state' ) ) {
	/**
	 * Build category, archetype, and ordering state for child/commerce-filter-bar.
	 *
	 * @return array<string, mixed>
	 */
	function neora_child_get_catalog_filter_state(): array {
		$shop_id  = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		$shop_url = ( $shop_id > 0 && function_exists( 'get_permalink' ) )
			? (string) get_permalink( $shop_id )
			: ( function_exists( 'home_url' ) ? (string) home_url( '/shop/' ) : '/shop/' );
		if ( '' === $shop_url ) {
			$shop_url = '/shop/';
		}

		$active_cat = '';
		if ( function_exists( 'is_product_category' ) && is_product_category() && function_exists( 'get_queried_object' ) ) {
			$queried = get_queried_object();
			if ( is_object( $queried ) && isset( $queried->slug ) ) {
				$active_cat = sanitize_title( (string) $queried->slug );
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public GET catalog filter parameter.
		$raw_type    = isset( $_GET['neora_type'] ) ? sanitize_key( wp_unslash( (string) $_GET['neora_type'] ) ) : '';
		$supported   = array_keys( neora_child_get_supported_archetypes() );
		$active_type = in_array( $raw_type, $supported, true ) ? $raw_type : 'all';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public GET catalog ordering parameter.
		$raw_orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( (string) $_GET['orderby'] ) ) : 'menu_order';
		$orderby_map = [
			'menu_order' => __( 'Default sorting', 'neora-studio' ),
			'popularity' => __( 'Sort by popularity', 'neora-studio' ),
			'date'       => __( 'Sort by latest', 'neora-studio' ),
			'price'      => __( 'Price: low to high', 'neora-studio' ),
			'price-desc' => __( 'Price: high to low', 'neora-studio' ),
		];
		$active_orderby = array_key_exists( $raw_orderby, $orderby_map ) ? $raw_orderby : 'menu_order';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public GET product search parameter.
		$search_query = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';

		$categories = [];
		if ( function_exists( 'get_terms' ) ) {
			$terms = get_terms(
				[
					'taxonomy'   => 'product_cat',
					'hide_empty' => true,
					'parent'     => 0,
				]
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					if ( ! is_object( $term ) || empty( $term->slug ) || empty( $term->name ) ) {
						continue;
					}
					if ( 'uncategorized' === $term->slug || false !== stripos( (string) $term->name, 'uncategorized' ) ) {
						continue;
					}
					$link = function_exists( 'get_term_link' ) ? get_term_link( $term ) : '';
					if ( ! is_string( $link ) ) {
						continue;
					}
					$categories[] = [
						'slug'    => (string) $term->slug,
						'name'    => (string) $term->name,
						'count'   => (int) ( $term->count ?? 0 ),
						'url'     => $link,
						'current' => ( $active_cat === (string) $term->slug ),
					];
				}
			}
		}

		$base_current_url = $shop_url;
		if ( '' !== $active_cat && function_exists( 'get_term_link' ) ) {
			$cat_link = get_term_link( $active_cat, 'product_cat' );
			if ( is_string( $cat_link ) ) {
				$base_current_url = $cat_link;
			}
		}

		$build_url = static function ( string $base_url, string $type_key ) use ( $active_orderby, $search_query ): string {
			$args = [];
			if ( 'all' !== $type_key ) {
				$args['neora_type'] = $type_key;
			}
			if ( 'menu_order' !== $active_orderby ) {
				$args['orderby'] = $active_orderby;
			}
			if ( '' !== $search_query ) {
				$args['s']         = $search_query;
				$args['post_type'] = 'product';
			}
			if ( empty( $args ) || ! function_exists( 'add_query_arg' ) ) {
				return $base_url;
			}
			return (string) add_query_arg( $args, $base_url );
		};

		$archetype_links = [
			[
				'key'     => 'all',
				'label'   => __( 'All Formats', 'neora-studio' ),
				'url'     => $build_url( $base_current_url, 'all' ),
				'current' => ( 'all' === $active_type ),
			],
		];
		foreach ( neora_child_get_supported_archetypes() as $type_key => $type_label ) {
			$archetype_links[] = [
				'key'     => $type_key,
				'label'   => $type_label,
				'url'     => $build_url( $base_current_url, $type_key ),
				'current' => ( $active_type === $type_key ),
			];
		}

		$total_found = 0;
		if ( function_exists( 'wc_get_loop_prop' ) ) {
			$total_found = (int) wc_get_loop_prop( 'total', 0 );
		}

		return [
			'shop_url'        => $shop_url,
			'all_cats_url'    => $build_url( $shop_url, $active_type ),
			'current_url'     => $base_current_url,
			'active_category' => $active_cat,
			'active_type'     => $active_type,
			'active_orderby'  => $active_orderby,
			'search_query'    => $search_query,
			'categories'      => $categories,
			'archetypes'      => $archetype_links,
			'orderby_options' => $orderby_map,
			'total_found'     => $total_found,
		];
	}
}

if ( ! function_exists( 'neora_child_apply_catalog_filters' ) ) {
	/**
	 * Apply portable `?neora_type=` GET filtering on main WooCommerce catalog queries.
	 *
	 * @param object $query WP_Query instance.
	 */
	function neora_child_apply_catalog_filters( object $query ): void {
		if ( ! function_exists( 'neora_child_is_woocommerce_active' ) || ! neora_child_is_woocommerce_active() ) {
			return;
		}
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}
		if ( ! method_exists( $query, 'is_main_query' ) || ! $query->is_main_query() ) {
			return;
		}

		$is_product_archive = (
			( function_exists( 'is_shop' ) && is_shop() )
			|| ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
			|| ( method_exists( $query, 'is_post_type_archive' ) && $query->is_post_type_archive( 'product' ) )
		);
		if ( ! $is_product_archive ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public GET catalog filter parameter.
		$raw_type  = isset( $_GET['neora_type'] ) ? sanitize_key( wp_unslash( (string) $_GET['neora_type'] ) ) : '';
		$supported = array_keys( neora_child_get_supported_archetypes() );
		if ( ! in_array( $raw_type, $supported, true ) ) {
			return;
		}

		if ( function_exists( 'apply_filters' ) && true === apply_filters( 'neora_commerce_apply_type_query', false, $query, $raw_type ) ) {
			return;
		}

		$meta_query = (array) $query->get( 'meta_query' );
		$tax_query  = (array) $query->get( 'tax_query' );

		if ( 'digital' === $raw_type ) {
			$meta_query[] = [
				'relation' => 'OR',
				[
					'key'   => '_downloadable',
					'value' => 'yes',
				],
				[
					'key'   => '_neora_archetype',
					'value' => 'digital',
				],
			];
		} elseif ( 'service' === $raw_type ) {
			$meta_query[] = [
				'relation' => 'OR',
				[
					'relation' => 'AND',
					[
						'key'   => '_virtual',
						'value' => 'yes',
					],
					[
						'relation' => 'OR',
						[
							'key'     => '_downloadable',
							'value'   => 'yes',
							'compare' => '!=',
						],
						[
							'key'     => '_downloadable',
							'compare' => 'NOT EXISTS',
						],
					],
				],
				[
					'key'   => '_neora_archetype',
					'value' => 'service',
				],
			];
		} elseif ( 'subscription' === $raw_type ) {
			$has_wc_sub_term = function_exists( 'get_term_by' ) && (
				false !== get_term_by( 'slug', 'subscription', 'product_type' )
				|| false !== get_term_by( 'slug', 'variable-subscription', 'product_type' )
			);
			if ( $has_wc_sub_term ) {
				$tax_query[] = [
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => [ 'subscription', 'variable-subscription' ],
				];
			} else {
				$meta_query[] = [
					'key'   => '_neora_archetype',
					'value' => 'subscription',
				];
			}
		} elseif ( 'package' === $raw_type ) {
			$tax_query[] = [
				'taxonomy' => 'product_type',
				'field'    => 'slug',
				'terms'    => [ 'grouped', 'variable' ],
			];
		}

		if ( ! empty( $meta_query ) ) {
			$query->set( 'meta_query', $meta_query );
		}
		if ( ! empty( $tax_query ) ) {
			$query->set( 'tax_query', $tax_query );
		}
	}
}

if ( ! function_exists( 'neora_child_get_archive_hero_args' ) ) {
	/**
	 * Build editorial page-hero arguments for the active shop or taxonomy archive.
	 *
	 * @return array<string, string>
	 */
	function neora_child_get_archive_hero_args(): array {
		$eyebrow = __( 'NEORA STUDIO STORE', 'neora-studio' );
		$title   = function_exists( 'woocommerce_page_title' ) ? (string) woocommerce_page_title( false ) : __( 'Store', 'neora-studio' );
		$copy    = __( 'Design systems, creative service packages, and digital resources crafted for modern brands.', 'neora-studio' );

		if ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() && function_exists( 'get_queried_object' ) ) {
			$term = get_queried_object();
			if ( is_object( $term ) ) {
				$eyebrow = __( 'COLLECTION', 'neora-studio' );
				if ( ! empty( $term->description ) ) {
					$copy = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( (string) $term->description ) : strip_tags( (string) $term->description );
				}
			}
		}

		$total      = function_exists( 'wc_get_loop_prop' ) ? (int) wc_get_loop_prop( 'total', 0 ) : 0;
		$meta_label = sprintf(
			/* translators: %d: number of catalog products. */
			_n( '%d Offering', '%d Offerings', $total, 'neora-studio' ),
			$total
		);

		$shop_id  = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		$shop_url = ( $shop_id > 0 && function_exists( 'get_permalink' ) ) ? (string) get_permalink( $shop_id ) : '';

		return [
			'eyebrow'    => $eyebrow,
			'title'      => $title,
			'copy'       => $copy,
			'meta_label' => $meta_label,
			'back_label' => ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() && '' !== $shop_url ) ? __( 'All Offerings', 'neora-studio' ) : '',
			'back_href'  => ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) ? $shop_url : '',
		];
	}
}

if ( ! function_exists( 'neora_child_filter_catalog_wc_styles' ) ) {
	/**
	 * Dequeue default WooCommerce stylesheets on catalog archive pages styled by catalog.css.
	 */
	function neora_child_filter_catalog_wc_styles( bool $dequeue ): bool {
		if ( neora_child_is_catalog_archive_request() ) {
			return true;
		}
		return $dequeue;
	}
}

if ( ! function_exists( 'neora_child_configure_catalog_wrappers' ) ) {
	/**
	 * Prevent WooCommerce default #container/#content wrappers on custom shop archives.
	 */
	function neora_child_configure_catalog_wrappers( bool $use_wrappers ): bool {
		if ( neora_child_is_catalog_archive_request() ) {
			if ( function_exists( 'remove_action' ) ) {
				remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
				remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
				remove_action( 'woocommerce_no_products_found', 'wc_no_products_found', 10 );
			}
			return false;
		}
		return $use_wrappers;
	}
}

if ( ! function_exists( 'neora_child_filter_catalog_frontend_config' ) ) {
	/**
	 * Append catalog Store API endpoints & i18n strings onto NeoraThemeConfig['commerce'].
	 *
	 * @param array<string, mixed> $config Parent theme frontend configuration.
	 * @return array<string, mixed>
	 */
	function neora_child_filter_catalog_frontend_config( array $config ): array {
		if ( ! function_exists( 'neora_child_is_woocommerce_active' ) || ! neora_child_is_woocommerce_active() ) {
			return $config;
		}
		if ( ! isset( $config['commerce'] ) || ! is_array( $config['commerce'] ) ) {
			return $config;
		}

		$store_cart_url = (string) ( $config['commerce']['storeCartUrl'] ?? '/wp-json/wc/store/v1/cart' );
		$config['commerce']['storeAddItemUrl'] = rtrim( $store_cart_url, '/' ) . '/add-item';
		$config['commerce']['catalogI18n']     = [
			'adding'   => __( 'Adding…', 'neora-studio' ),
			'added'    => __( 'Added to Bag', 'neora-studio' ),
			'addError' => __( 'Could not add item. Redirecting to product…', 'neora-studio' ),
		];

		return $config;
	}
}

if ( ! function_exists( 'neora_child_request_catalog_assets' ) ) {
	/**
	 * Enqueue catalog CSS & JS strictly on WooCommerce shop/category/tag/search archives.
	 */
	function neora_child_request_catalog_assets( object $assets ): void {
		if ( ! neora_child_is_catalog_archive_request() ) {
			return;
		}

		if ( method_exists( $assets, 'request_style' ) ) {
			$assets->request_style(
				'neora-child-catalog',
				'src/components/catalog.css',
				[ 'neora-child-styles' ],
				NEORA_CHILD_DIR,
				NEORA_CHILD_URI
			);
		}

		if ( method_exists( $assets, 'request_script' ) ) {
			$assets->request_script(
				'neora-child-catalog',
				'src/components/catalog.js',
				[ 'neora-theme-main', 'neora-child-mini-cart' ],
				true,
				'defer',
				NEORA_CHILD_DIR,
				NEORA_CHILD_URI
			);
		}
	}
}

add_action( 'pre_get_posts', 'neora_child_apply_catalog_filters', 20 );
add_filter( 'neora_theme_dequeue_woocommerce_styles', 'neora_child_filter_catalog_wc_styles', 10 );
add_filter( 'neora_theme_use_woocommerce_wrappers', 'neora_child_configure_catalog_wrappers', 10 );
add_filter( 'neora_theme_frontend_config', 'neora_child_filter_catalog_frontend_config', 20 );
add_action( 'neora_theme_enqueue_assets', 'neora_child_request_catalog_assets', 15 );
