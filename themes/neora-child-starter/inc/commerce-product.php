<?php
/**
 * Neora Studio — Phase 3 Single Product Context, Portable Archetype Data & Hooks.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'neora_child_is_single_product_request' ) ) {
	/**
	 * Determine whether the current frontend request is a WooCommerce single product page.
	 */
	function neora_child_is_single_product_request(): bool {
		if ( ! function_exists( 'neora_child_is_woocommerce_active' ) || ! neora_child_is_woocommerce_active() ) {
			return false;
		}
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return false;
		}
		return function_exists( 'is_product' ) && is_product();
	}
}

if ( ! function_exists( 'neora_child_get_product_fulfillment_label' ) ) {
	/**
	 * Derive a clean fulfillment/delivery summary from native WooCommerce product properties.
	 */
	function neora_child_get_product_fulfillment_label( mixed $product, string $archetype ): string {
		if ( is_object( $product ) ) {
			if ( method_exists( $product, 'is_downloadable' ) && $product->is_downloadable() ) {
				return __( 'Instant Digital Download', 'neora-studio' );
			}
			if ( 'subscription' === $archetype ) {
				return __( 'Recurring Studio Plan', 'neora-studio' );
			}
			if ( method_exists( $product, 'is_virtual' ) && $product->is_virtual() ) {
				return __( 'Remote Studio Delivery', 'neora-studio' );
			}
		}

		if ( 'service' === $archetype ) {
			return __( 'Guided Studio Engagement', 'neora-studio' );
		}
		if ( 'package' === $archetype ) {
			return __( 'Curated Bundle / Multi-Tier', 'neora-studio' );
		}

		return __( 'Standard Fulfillment', 'neora-studio' );
	}
}

if ( ! function_exists( 'neora_child_get_product_hero_data' ) ) {
	/**
	 * Build presentation data for child/product-hero using native WooCommerce product properties.
	 *
	 * @param mixed $product WooCommerce product object.
	 * @return array<string, mixed>
	 */
	function neora_child_get_product_hero_data( mixed $product ): array {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return [];
		}

		$product_id   = (int) $product->get_id();
		$archetype    = function_exists( 'neora_child_resolve_product_archetype' )
			? neora_child_resolve_product_archetype( $product )
			: 'digital';
		$arch_label   = function_exists( 'neora_child_get_archetype_label' )
			? neora_child_get_archetype_label( $archetype )
			: __( 'Offering', 'neora-studio' );
		$title        = method_exists( $product, 'get_name' ) ? (string) $product->get_name() : '';
		$short_desc   = method_exists( $product, 'get_short_description' ) ? (string) $product->get_short_description() : '';
		$price_html   = method_exists( $product, 'get_price_html' ) ? (string) $product->get_price_html() : '';
		$sku          = method_exists( $product, 'get_sku' ) ? (string) $product->get_sku() : '';
		$product_type = method_exists( $product, 'get_type' ) ? (string) $product->get_type() : 'simple';
		$image_id     = method_exists( $product, 'get_image_id' ) ? (int) $product->get_image_id() : 0;
		$gallery_ids  = method_exists( $product, 'get_gallery_image_ids' ) ? (array) $product->get_gallery_image_ids() : [];
		$is_in_stock  = method_exists( $product, 'is_in_stock' ) && $product->is_in_stock();
		$is_on_sale   = method_exists( $product, 'is_on_sale' ) && $product->is_on_sale();

		$shop_id  = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		$shop_url = ( $shop_id > 0 && function_exists( 'get_permalink' ) )
			? (string) get_permalink( $shop_id )
			: ( function_exists( 'home_url' ) ? (string) home_url( '/shop/' ) : '/shop/' );

		$category_name = __( 'Store', 'neora-studio' );
		$category_url  = $shop_url;
		if ( function_exists( 'get_the_terms' ) ) {
			$terms = get_the_terms( $product_id, 'product_cat' );
			if ( is_array( $terms ) && ! empty( $terms ) ) {
				$chosen = $terms[0];
				foreach ( $terms as $term ) {
					if ( isset( $term->slug ) && 'uncategorized' !== $term->slug ) {
						$chosen = $term;
						break;
					}
				}
				if ( ! empty( $chosen->name ) ) {
					$category_name = (string) $chosen->name;
				}
				if ( function_exists( 'get_term_link' ) ) {
					$link = get_term_link( $chosen );
					if ( is_string( $link ) ) {
						$category_url = $link;
					}
				}
			}
		}

		$specs = [
			[
				'label' => __( 'FORMAT', 'neora-studio' ),
				'value' => $arch_label,
			],
			[
				'label' => __( 'CATEGORY', 'neora-studio' ),
				'value' => $category_name,
			],
			[
				'label' => __( 'DELIVERY', 'neora-studio' ),
				'value' => neora_child_get_product_fulfillment_label( $product, $archetype ),
			],
			[
				'label' => '' !== $sku ? __( 'REFERENCE', 'neora-studio' ) : __( 'AVAILABILITY', 'neora-studio' ),
				'value' => '' !== $sku
					? $sku
					: ( $is_in_stock ? __( 'Available', 'neora-studio' ) : __( 'Unavailable', 'neora-studio' ) ),
			],
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_specs = apply_filters( 'neora_commerce_product_specs', $specs, $product, $archetype );
			if ( is_array( $filtered_specs ) ) {
				$specs = $filtered_specs;
			}
		}

		$media_ids = [];
		if ( $image_id > 0 ) {
			$media_ids[] = $image_id;
		}
		foreach ( $gallery_ids as $gid ) {
			$gid_int = (int) $gid;
			if ( $gid_int > 0 && ! in_array( $gid_int, $media_ids, true ) ) {
				$media_ids[] = $gid_int;
			}
		}

		return [
			'id'             => $product_id,
			'title'          => $title,
			'short_desc'     => $short_desc,
			'price_html'     => $price_html,
			'product_type'   => $product_type,
			'archetype'      => $archetype,
			'archetype_label'=> $arch_label,
			'category_name'  => $category_name,
			'category_url'   => $category_url,
			'shop_url'       => $shop_url,
			'image_id'       => $image_id,
			'media_ids'      => $media_ids,
			'is_in_stock'    => $is_in_stock,
			'is_on_sale'     => $is_on_sale,
			'specs'          => $specs,
		];
	}
}

if ( ! function_exists( 'neora_child_get_product_tiers_data' ) ) {
	/**
	 * Build tier comparison cards from WooCommerce variations or grouped products,
	 * filterable via `neora_commerce_product_tiers` for theme-portable service packages.
	 *
	 * @param mixed $product WooCommerce product object.
	 * @return array<int, array<string, mixed>>
	 */
	function neora_child_get_product_tiers_data( mixed $product ): array {
		$tiers = [];

		if ( is_object( $product ) && method_exists( $product, 'is_type' ) ) {
			if ( $product->is_type( 'variable' ) && method_exists( $product, 'get_available_variations' ) ) {
				$variations = (array) $product->get_available_variations();
				foreach ( $variations as $var ) {
					if ( ! is_array( $var ) ) {
						continue;
					}
					$attrs       = is_array( $var['attributes'] ?? null ) ? $var['attributes'] : [];
					$attr_labels = [];
					foreach ( $attrs as $attr_key => $attr_val ) {
						if ( '' !== (string) $attr_val ) {
							$clean_key     = str_replace( 'attribute_', '', (string) $attr_key );
							$attr_labels[] = ucwords( str_replace( [ 'pa_', '-', '_' ], [ '', ' ', ' ' ], $clean_key ) ) . ': ' . (string) $attr_val;
						}
					}

					$title = ! empty( $attrs ) ? implode( ' / ', array_filter( array_map( 'strval', array_values( $attrs ) ) ) ) : __( 'Option', 'neora-studio' );
					$desc  = isset( $var['variation_description'] ) ? wp_strip_all_tags( (string) $var['variation_description'] ) : '';

					$tiers[] = [
						'id'          => (int) ( $var['variation_id'] ?? 0 ),
						'title'       => $title,
						'price_html'  => (string) ( $var['price_html'] ?? '' ),
						'description' => trim( $desc ),
						'meta'        => implode( ' · ', $attr_labels ),
						'attributes'  => $attrs,
						'in_stock'    => ! empty( $var['is_in_stock'] ),
						'action_type' => 'variation',
						'url'         => '',
					];
				}
			} elseif ( $product->is_type( 'grouped' ) && method_exists( $product, 'get_children' ) && function_exists( 'wc_get_product' ) ) {
				foreach ( (array) $product->get_children() as $child_id ) {
					$child = wc_get_product( (int) $child_id );
					if ( ! is_object( $child ) || ( method_exists( $child, 'is_visible' ) && ! $child->is_visible() ) ) {
						continue;
					}
					$tiers[] = [
						'id'          => (int) $child->get_id(),
						'title'       => (string) $child->get_name(),
						'price_html'  => (string) $child->get_price_html(),
						'description' => wp_strip_all_tags( (string) $child->get_short_description() ),
						'meta'        => '',
						'attributes'  => [],
						'in_stock'    => $child->is_in_stock(),
						'action_type' => 'link',
						'url'         => (string) $child->get_permalink(),
					];
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_commerce_product_tiers', $tiers, $product );
			if ( is_array( $filtered ) ) {
				$tiers = $filtered;
			}
		}

		return array_values( $tiers );
	}
}

if ( ! function_exists( 'neora_child_get_product_deliverables_data' ) ) {
	/**
	 * Extract native WooCommerce attributes, download manifest labels, full description,
	 * and filterable portable deliverables for child/product-deliverables.
	 *
	 * @param mixed $product WooCommerce product object.
	 * @return array<string, mixed>
	 */
	function neora_child_get_product_deliverables_data( mixed $product ): array {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return [];
		}

		$product_id  = (int) $product->get_id();
		$attributes  = [];
		$downloads   = [];
		$deliverables = [];

		if ( method_exists( $product, 'get_attributes' ) ) {
			foreach ( (array) $product->get_attributes() as $attr ) {
				if ( ! is_object( $attr ) || ( method_exists( $attr, 'get_visible' ) && ! $attr->get_visible() ) ) {
					continue;
				}
				$name  = method_exists( $attr, 'get_name' ) ? (string) $attr->get_name() : '';
				$label = function_exists( 'wc_attribute_label' ) ? (string) wc_attribute_label( $name, $product ) : $name;
				$vals  = [];

				if ( method_exists( $attr, 'is_taxonomy' ) && $attr->is_taxonomy() && function_exists( 'wc_get_product_terms' ) ) {
					$vals = wc_get_product_terms( $product_id, $name, [ 'fields' => 'names' ] );
				} elseif ( method_exists( $attr, 'get_options' ) ) {
					$vals = (array) $attr->get_options();
				}

				$vals = array_filter( array_map( 'strval', (array) $vals ) );
				if ( '' !== $label && ! empty( $vals ) ) {
					$attributes[] = [
						'label' => $label,
						'value' => implode( ', ', $vals ),
					];
				}
			}
		}

		if ( method_exists( $product, 'get_downloads' ) ) {
			foreach ( (array) $product->get_downloads() as $dl ) {
				if ( is_object( $dl ) && method_exists( $dl, 'get_name' ) ) {
					$file_name = (string) $dl->get_name();
					$file_url  = method_exists( $dl, 'get_file' ) ? (string) $dl->get_file() : '';
					$ext       = '' !== $file_url ? strtoupper( (string) pathinfo( (string) wp_parse_url( $file_url, PHP_URL_PATH ), PATHINFO_EXTENSION ) ) : '';
					if ( '' !== $file_name ) {
						$downloads[] = [
							'name' => $file_name,
							'ext'  => $ext,
						];
					}
				}
			}
		}

		if ( function_exists( 'get_post_meta' ) ) {
			$raw_meta = get_post_meta( $product_id, '_neora_deliverables', true );
			if ( is_array( $raw_meta ) ) {
				foreach ( $raw_meta as $item ) {
					if ( is_string( $item ) && '' !== trim( $item ) ) {
						$deliverables[] = [ 'title' => trim( $item ), 'copy' => '' ];
					} elseif ( is_array( $item ) && ! empty( $item['title'] ) ) {
						$deliverables[] = [
							'title' => (string) $item['title'],
							'copy'  => (string) ( $item['copy'] ?? '' ),
						];
					}
				}
			} elseif ( is_string( $raw_meta ) && '' !== trim( $raw_meta ) ) {
				foreach ( preg_split( '/\r\n|\r|\n/', $raw_meta ) ?: [] as $line ) {
					if ( '' !== trim( $line ) ) {
						$deliverables[] = [ 'title' => trim( $line ), 'copy' => '' ];
					}
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_deliverables = apply_filters( 'neora_commerce_product_deliverables', $deliverables, $product );
			if ( is_array( $filtered_deliverables ) ) {
				$deliverables = $filtered_deliverables;
			}
		}

		$raw_desc = method_exists( $product, 'get_description' ) ? (string) $product->get_description() : '';
		$desc_html = '' !== trim( $raw_desc ) && function_exists( 'apply_filters' )
			? (string) apply_filters( 'the_content', $raw_desc )
			: $raw_desc;

		return [
			'description_html' => $desc_html,
			'attributes'       => $attributes,
			'downloads'        => $downloads,
			'deliverables'     => $deliverables,
		];
	}
}

if ( ! function_exists( 'neora_child_get_related_products_data' ) ) {
	/**
	 * Fetch up to 3 related WooCommerce products formatted for child/product-card.
	 *
	 * @param mixed $product WooCommerce product object.
	 * @return array<int, array<string, mixed>>
	 */
	function neora_child_get_related_products_data( mixed $product, int $limit = 3 ): array {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return [];
		}
		if ( ! function_exists( 'wc_get_related_products' ) || ! function_exists( 'wc_get_product' ) || ! function_exists( 'neora_child_get_product_card_data' ) ) {
			return [];
		}

		$related_ids = (array) wc_get_related_products( (int) $product->get_id(), $limit );
		$cards       = [];
		foreach ( $related_ids as $rid ) {
			$rel_product = wc_get_product( (int) $rid );
			if ( is_object( $rel_product ) && ( ! method_exists( $rel_product, 'is_visible' ) || $rel_product->is_visible() ) ) {
				$cards[] = neora_child_get_product_card_data( $rel_product );
			}
		}
		return $cards;
	}
}

if ( ! function_exists( 'neora_child_filter_single_product_wc_styles' ) ) {
	/**
	 * Dequeue default WooCommerce stylesheets on single product pages styled by single-product.css.
	 */
	function neora_child_filter_single_product_wc_styles( bool $dequeue ): bool {
		if ( neora_child_is_single_product_request() ) {
			return true;
		}
		return $dequeue;
	}
}

if ( ! function_exists( 'neora_child_configure_single_product_wrappers' ) ) {
	/**
	 * Prevent WooCommerce default #container/#content wrappers on custom single product templates.
	 */
	function neora_child_configure_single_product_wrappers( bool $use_wrappers ): bool {
		if ( neora_child_is_single_product_request() ) {
			if ( function_exists( 'remove_action' ) ) {
				remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
				remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
			}
			return false;
		}
		return $use_wrappers;
	}
}

if ( ! function_exists( 'neora_child_filter_single_product_frontend_config' ) ) {
	/**
	 * Append single-product interaction strings onto NeoraThemeConfig['commerce'].
	 *
	 * @param array<string, mixed> $config Parent theme frontend configuration.
	 * @return array<string, mixed>
	 */
	function neora_child_filter_single_product_frontend_config( array $config ): array {
		if ( ! function_exists( 'neora_child_is_woocommerce_active' ) || ! neora_child_is_woocommerce_active() ) {
			return $config;
		}
		if ( ! isset( $config['commerce'] ) || ! is_array( $config['commerce'] ) ) {
			return $config;
		}

		$store_cart_url = (string) ( $config['commerce']['storeCartUrl'] ?? '/wp-json/wc/store/v1/cart' );
		if ( empty( $config['commerce']['storeAddItemUrl'] ) ) {
			$config['commerce']['storeAddItemUrl'] = rtrim( $store_cart_url, '/' ) . '/add-item';
		}

		$config['commerce']['productI18n'] = [
			'adding'        => __( 'Adding to Bag…', 'neora-studio' ),
			'added'         => __( 'Added to Bag', 'neora-studio' ),
			'addError'      => __( 'Submitting standard bag request…', 'neora-studio' ),
			'qtyDecrease'   => __( 'Decrease quantity', 'neora-studio' ),
			'qtyIncrease'   => __( 'Increase quantity', 'neora-studio' ),
			'tierSelected'  => __( 'Selected tier:', 'neora-studio' ),
			'imageSelected' => __( 'Preview image updated.', 'neora-studio' ),
		];

		return $config;
	}
}

if ( ! function_exists( 'neora_child_request_single_product_assets' ) ) {
	/**
	 * Enqueue single-product CSS & JS strictly on WooCommerce single product pages.
	 */
	function neora_child_request_single_product_assets( object $assets ): void {
		if ( ! neora_child_is_single_product_request() ) {
			return;
		}

		if ( method_exists( $assets, 'request_style' ) ) {
			$assets->request_style(
				'neora-child-single-product',
				'src/components/single-product.css',
				[ 'neora-child-styles' ],
				NEORA_CHILD_DIR,
				NEORA_CHILD_URI
			);
		}

		if ( method_exists( $assets, 'request_script' ) ) {
			$assets->request_script(
				'neora-child-product-actions',
				'src/components/product-actions.js',
				[ 'neora-theme-main', 'neora-child-mini-cart' ],
				true,
				'defer',
				NEORA_CHILD_DIR,
				NEORA_CHILD_URI
			);
		}
	}
}

add_filter( 'neora_theme_dequeue_woocommerce_styles', 'neora_child_filter_single_product_wc_styles', 10 );
add_filter( 'neora_theme_use_woocommerce_wrappers', 'neora_child_configure_single_product_wrappers', 10 );
add_filter( 'neora_theme_frontend_config', 'neora_child_filter_single_product_frontend_config', 25 );
add_action( 'neora_theme_enqueue_assets', 'neora_child_request_single_product_assets', 16 );
