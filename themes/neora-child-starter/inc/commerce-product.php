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

if ( ! function_exists( 'neora_child_get_product_discount_percent' ) ) {
	/**
	 * Compute real percentage discount from WooCommerce regular vs sale price.
	 */
	function neora_child_get_product_discount_percent( mixed $product ): int {
		if ( ! is_object( $product ) || ! method_exists( $product, 'is_on_sale' ) || ! $product->is_on_sale() ) {
			return 0;
		}
		$regular = 0.0;
		$sale    = 0.0;
		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) && method_exists( $product, 'get_variation_regular_price' ) && method_exists( $product, 'get_variation_sale_price' ) ) {
			$regular = (float) $product->get_variation_regular_price( 'min', true );
			$sale    = (float) $product->get_variation_sale_price( 'min', true );
		} else {
			$regular = method_exists( $product, 'get_regular_price' ) ? (float) $product->get_regular_price() : 0.0;
			$sale    = method_exists( $product, 'get_sale_price' ) ? (float) $product->get_sale_price() : 0.0;
		}
		if ( $regular <= 0.0 || $sale <= 0.0 || $sale >= $regular ) {
			return 0;
		}
		return (int) round( ( ( $regular - $sale ) / $regular ) * 100 );
	}
}

if ( ! function_exists( 'neora_child_get_product_hero_highlights' ) ) {
	/**
	 * Derive factual hero highlights strictly from live WooCommerce product state.
	 *
	 * @return array<int, array{icon: string, label: string}>
	 */
	function neora_child_get_product_hero_highlights( mixed $product, string $archetype, string $category_name, bool $is_in_stock ): array {
		if ( ! is_object( $product ) ) {
			return [];
		}
		$sku          = method_exists( $product, 'get_sku' ) ? (string) $product->get_sku() : '';
		$is_download  = method_exists( $product, 'is_downloadable' ) && $product->is_downloadable();
		$downloads    = method_exists( $product, 'get_downloads' ) ? (array) $product->get_downloads() : [];
		$stock_qty    = method_exists( $product, 'managing_stock' ) && $product->managing_stock() && method_exists( $product, 'get_stock_quantity' )
			? $product->get_stock_quantity()
			: null;
		$fulfillment  = neora_child_get_product_fulfillment_label( $product, $archetype );

		if ( $is_download && ! empty( $downloads ) ) {
			$dl_count   = count( $downloads );
			$access_lbl = sprintf(
				/* translators: %d: downloadable file count. */
				_n( '%d downloadable file included', '%d downloadable files included', $dl_count, 'neora-studio' ),
				$dl_count
			);
		} elseif ( '' !== $sku ) {
			/* translators: %s: product SKU reference. */
			$access_lbl = sprintf( __( 'Reference: %s', 'neora-studio' ), $sku );
		} else {
			/* translators: %s: product category name. */
			$access_lbl = sprintf( __( 'Category: %s', 'neora-studio' ), $category_name );
		}

		if ( ! $is_in_stock ) {
			$stock_lbl = __( 'Currently unavailable', 'neora-studio' );
		} elseif ( is_numeric( $stock_qty ) && (int) $stock_qty > 0 ) {
			$stock_lbl = sprintf(
				/* translators: %d: available stock quantity. */
				_n( '%d unit ready in stock', '%d units ready in stock', (int) $stock_qty, 'neora-studio' ),
				(int) $stock_qty
			);
		} else {
			$stock_lbl = __( 'Available for immediate order', 'neora-studio' );
		}

		$highlights = [
			[
				'icon'  => $is_download ? 'download' : 'package',
				'label' => $fulfillment,
			],
			[
				'icon'  => 'shield',
				'label' => $stock_lbl,
			],
			[
				'icon'  => 'lock',
				'label' => $access_lbl,
			],
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_commerce_product_highlights', $highlights, $product, $archetype );
			if ( is_array( $filtered ) ) {
				$highlights = $filtered;
			}
		}

		return array_values(
			array_filter(
				$highlights,
				static fn( $item ): bool => is_array( $item ) && '' !== trim( (string) ( $item['label'] ?? '' ) )
			)
		);
	}
}

if ( ! function_exists( 'neora_child_get_wishlist_button_html' ) ) {
	/**
	 * Integration hook for a real wishlist provider. Returns empty string when none is active.
	 */
	function neora_child_get_wishlist_button_html( mixed $product, string $context = 'hero' ): string {
		if ( ! function_exists( 'apply_filters' ) ) {
			return '';
		}
		$html = apply_filters( 'neora_commerce_wishlist_button_html', '', $product, $context );
		return is_string( $html ) ? $html : '';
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

		$discount_percent = neora_child_get_product_discount_percent( $product );
		$highlights       = neora_child_get_product_hero_highlights( $product, $archetype, $category_name, $is_in_stock );
		$wishlist_html    = neora_child_get_wishlist_button_html( $product, 'hero' );
		$rating_avg       = method_exists( $product, 'get_average_rating' ) ? (float) $product->get_average_rating() : 0.0;
		$review_count     = method_exists( $product, 'get_review_count' ) ? (int) $product->get_review_count() : 0;
		$ratings_enabled  = function_exists( 'wc_review_ratings_enabled' ) && wc_review_ratings_enabled();

		return [
			'id'               => $product_id,
			'title'            => $title,
			'short_desc'       => $short_desc,
			'price_html'       => $price_html,
			'product_type'     => $product_type,
			'archetype'        => $archetype,
			'archetype_label'  => $arch_label,
			'category_name'    => $category_name,
			'category_url'     => $category_url,
			'shop_url'         => $shop_url,
			'image_id'         => $image_id,
			'media_ids'        => $media_ids,
			'is_in_stock'      => $is_in_stock,
			'is_on_sale'       => $is_on_sale,
			'discount_percent' => $discount_percent,
			'highlights'       => $highlights,
			'wishlist_html'    => $wishlist_html,
			'rating_avg'       => $rating_avg,
			'review_count'     => $review_count,
			'ratings_enabled'  => $ratings_enabled,
			'specs'            => $specs,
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


if ( ! function_exists( 'neora_child_get_product_intro_data' ) ) {
	/**
	 * Build editorial product introduction data strictly from live WooCommerce
	 * fields, _neora_deliverables meta, and client filters (zero mock data).
	 *
	 * @param mixed $product WooCommerce product object.
	 * @return array<string, mixed>
	 */
	function neora_child_get_product_intro_data( mixed $product ): array {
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
		$short_desc   = method_exists( $product, 'get_short_description' ) ? wp_strip_all_tags( (string) $product->get_short_description() ) : '';
		$full_desc    = method_exists( $product, 'get_description' ) ? wp_strip_all_tags( (string) $product->get_description() ) : '';
		$image_id     = method_exists( $product, 'get_image_id' ) ? (int) $product->get_image_id() : 0;
		$gallery_ids  = method_exists( $product, 'get_gallery_image_ids' ) ? array_values( array_filter( array_map( 'intval', (array) $product->get_gallery_image_ids() ) ) ) : [];
		$visual_id    = ! empty( $gallery_ids ) ? (int) $gallery_ids[0] : $image_id;

		$copy = trim( $short_desc );
		if ( '' === $copy && '' !== trim( $full_desc ) ) {
			$copy = function_exists( 'wp_trim_words' ) ? (string) wp_trim_words( trim( $full_desc ), 28, '…' ) : trim( $full_desc );
		}

		$deliverables_data = neora_child_get_product_deliverables_data( $product );
		$deliverables      = is_array( $deliverables_data['deliverables'] ?? null ) ? $deliverables_data['deliverables'] : [];
		$icons             = [ 'cloud', 'monitor', 'layers' ];
		$benefits          = [];
		foreach ( array_slice( $deliverables, 0, 3 ) as $idx => $item ) {
			$item_title = trim( (string) ( $item['title'] ?? '' ) );
			if ( '' === $item_title ) {
				continue;
			}
			$benefits[] = [
				'icon'  => $icons[ $idx % count( $icons ) ],
				'title' => $item_title,
				'copy'  => trim( (string) ( $item['copy'] ?? '' ) ),
			];
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_benefits = apply_filters( 'neora_commerce_product_benefits', $benefits, $product, $archetype );
			if ( is_array( $filtered_benefits ) ) {
				$benefits = array_values(
					array_filter(
						$filtered_benefits,
						static fn( $b ): bool => is_array( $b ) && '' !== trim( (string) ( $b['title'] ?? '' ) )
					)
				);
			}
		}

		$intro = [
			'eyebrow'    => $arch_label,
			'title'      => $title,
			'copy'       => $copy,
			'visual_id'  => $visual_id,
			'demo_url'   => '',
			'demo_label' => '',
			'benefits'   => array_slice( $benefits, 0, 3 ),
			'archetype'  => $archetype,
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_intro = apply_filters( 'neora_commerce_product_intro', $intro, $product );
			if ( is_array( $filtered_intro ) ) {
				$intro = array_merge( $intro, $filtered_intro );
			}
		}

		if ( '' === trim( (string) $intro['copy'] ) && empty( $intro['benefits'] ) && empty( $intro['demo_url'] ) ) {
			return [];
		}

		return $intro;
	}
}

if ( ! function_exists( 'neora_child_get_product_info_bento_data' ) ) {
	/**
	 * Assemble the 3-panel Product Information Bento (Specs + Support, Secondary Visual,
	 * and dynamic Custom ARIA Tabs) strictly from real WooCommerce product data.
	 *
	 * @param mixed $product WooCommerce product object.
	 * @return array<string, mixed>
	 */
	function neora_child_get_product_info_bento_data( mixed $product ): array {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return [];
		}
		$hero_data         = neora_child_get_product_hero_data( $product );
		$deliverables_data = neora_child_get_product_deliverables_data( $product );
		$tiers             = neora_child_get_product_tiers_data( $product );

		$attributes       = is_array( $deliverables_data['attributes'] ?? null ) ? $deliverables_data['attributes'] : [];
		$downloads        = is_array( $deliverables_data['downloads'] ?? null ) ? $deliverables_data['downloads'] : [];
		$deliverables     = is_array( $deliverables_data['deliverables'] ?? null ) ? $deliverables_data['deliverables'] : [];
		$description_html = (string) ( $deliverables_data['description_html'] ?? '' );

		// Specifications key-value list from native WooCommerce attributes + physical/meta specs.
		$spec_rows = [];
		$seen      = [];
		$push_spec = static function ( string $label, string $value ) use ( &$spec_rows, &$seen ): void {
			$clean_label = trim( $label );
			$clean_value = trim( $value );
			$key         = function_exists( 'mb_strtolower' ) ? mb_strtolower( $clean_label ) : strtolower( $clean_label );
			if ( '' === $clean_label || '' === $clean_value || isset( $seen[ $key ] ) ) {
				return;
			}
			$seen[ $key ] = true;
			$spec_rows[]  = [
				'label' => $clean_label,
				'value' => $clean_value,
			];
		};

		foreach ( $attributes as $attr ) {
			$push_spec( (string) ( $attr['label'] ?? '' ), (string) ( $attr['value'] ?? '' ) );
		}
		if ( method_exists( $product, 'has_weight' ) && $product->has_weight() && function_exists( 'wc_format_weight' ) && method_exists( $product, 'get_weight' ) ) {
			$push_spec( __( 'Weight', 'neora-studio' ), (string) wc_format_weight( $product->get_weight() ) );
		}
		if ( method_exists( $product, 'has_dimensions' ) && $product->has_dimensions() && function_exists( 'wc_format_dimensions' ) && method_exists( $product, 'get_dimensions' ) ) {
			$push_spec( __( 'Dimensions', 'neora-studio' ), (string) wc_format_dimensions( $product->get_dimensions( false ) ) );
		}
		foreach ( (array) ( $hero_data['specs'] ?? [] ) as $base_spec ) {
			if ( is_array( $base_spec ) ) {
				$push_spec( (string) ( $base_spec['label'] ?? '' ), (string) ( $base_spec['value'] ?? '' ) );
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_specs = apply_filters( 'neora_commerce_product_bento_specs', $spec_rows, $product );
			if ( is_array( $filtered_specs ) ) {
				$spec_rows = $filtered_specs;
			}
		}

		// Optional Support card linked to existing site contact page if present (filterable).
		$support = [];
		if ( function_exists( 'get_page_by_path' ) && function_exists( 'get_permalink' ) ) {
			$contact_page = get_page_by_path( 'contact' );
			if ( is_object( $contact_page ) && isset( $contact_page->ID ) ) {
				$support = [
					'title' => __( 'Technical & Pre-Order Support', 'neora-studio' ),
					'copy'  => __( 'Have questions on licensing, compatibility, or scope?', 'neora-studio' ),
					'url'   => (string) get_permalink( (int) $contact_page->ID ),
					'cta'   => __( 'Contact Studio', 'neora-studio' ),
				];
			}
		}
		if ( function_exists( 'apply_filters' ) ) {
			$filtered_support = apply_filters( 'neora_commerce_product_support', $support, $product );
			$support          = is_array( $filtered_support ) ? $filtered_support : [];
		}

		// Center visual image (prefer second gallery image, fall back to primary image).
		$media_ids = is_array( $hero_data['media_ids'] ?? null ) ? $hero_data['media_ids'] : [];
		$visual_id = isset( $media_ids[1] ) ? (int) $media_ids[1] : (int) ( $media_ids[0] ?? 0 );

		// Dynamic Custom Tabs (only populated tabs are included).
		$tabs = [];
		if ( '' !== trim( $description_html ) || ! empty( $deliverables ) ) {
			$tabs[] = [
				'id'               => 'description',
				'label'            => __( 'Description', 'neora-studio' ),
				'heading'          => (string) ( $hero_data['title'] ?? '' ),
				'description_html' => $description_html,
				'checklist'        => $deliverables,
				'downloads'        => [],
				'tiers'            => [],
				'attributes'       => [],
			];
		}
		if ( ! empty( $deliverables ) || ! empty( $downloads ) ) {
			$tabs[] = [
				'id'               => 'features',
				'label'            => __( 'Features & Files', 'neora-studio' ),
				'heading'          => __( 'Included Deliverables & Downloads', 'neora-studio' ),
				'description_html' => '',
				'checklist'        => $deliverables,
				'downloads'        => $downloads,
				'tiers'            => [],
				'attributes'       => [],
			];
		}
		if ( ! empty( $attributes ) || ! empty( $tiers ) || ! empty( $spec_rows ) ) {
			$tabs[] = [
				'id'               => 'technical',
				'label'            => __( 'Technical Details', 'neora-studio' ),
				'heading'          => __( 'Specifications & Available Options', 'neora-studio' ),
				'description_html' => '',
				'checklist'        => [],
				'downloads'        => [],
				'tiers'            => $tiers,
				'attributes'       => ! empty( $attributes ) ? $attributes : $spec_rows,
			];
		}

		if ( empty( $spec_rows ) && empty( $tabs ) && empty( $support ) ) {
			return [];
		}

		return [
			'title'         => (string) ( $hero_data['title'] ?? '' ),
			'category_name' => (string) ( $hero_data['category_name'] ?? '' ),
			'archetype'     => (string) ( $hero_data['archetype'] ?? 'digital' ),
			'specs'         => $spec_rows,
			'support'       => $support,
			'visual_id'     => $visual_id,
			'tabs'          => $tabs,
		];
	}
}


if ( ! function_exists( 'neora_child_get_product_reviews_data' ) ) {
	/**
	 * Gather real WooCommerce review stats, approved customer reviews, avatars,
	 * and review submission status for child/product-reviews.
	 *
	 * @param mixed $product WooCommerce product object.
	 * @return array<string, mixed>
	 */
	function neora_child_get_product_reviews_data( mixed $product ): array {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return [];
		}
		$ratings_enabled = function_exists( 'wc_review_ratings_enabled' ) ? wc_review_ratings_enabled() : true;
		$product_id      = (int) $product->get_id();
		$reviews_allowed = function_exists( 'comments_open' ) ? comments_open( $product_id ) : true;
		$average_rating  = method_exists( $product, 'get_average_rating' ) ? (float) $product->get_average_rating() : 0.0;
		$review_count    = method_exists( $product, 'get_review_count' ) ? (int) $product->get_review_count() : 0;

		if ( ! $ratings_enabled && ! $reviews_allowed && 0 === $review_count ) {
			return [];
		}

		$reviews = [];
		if ( function_exists( 'get_comments' ) ) {
			$comments = get_comments(
				[
					'post_id' => $product_id,
					'status'  => 'approve',
					'type'    => 'review',
					'number'  => 12,
					'orderby' => 'comment_date_gmt',
					'order'   => 'DESC',
				]
			);
			foreach ( (array) $comments as $comment ) {
				if ( ! is_object( $comment ) || empty( $comment->comment_ID ) ) {
					continue;
				}
				$cid        = (int) $comment->comment_ID;
				$author     = (string) ( $comment->comment_author ?? '' );
				$content    = trim( wp_strip_all_tags( (string) ( $comment->comment_content ?? '' ) ) );
				$rating_raw = function_exists( 'get_comment_meta' ) ? get_comment_meta( $cid, 'rating', true ) : 0;
				$rating     = max( 0, min( 5, (int) $rating_raw ) );
				$avatar_url = function_exists( 'get_avatar_url' ) ? (string) get_avatar_url( $comment, [ 'size' => 88 ] ) : '';
				$date_str   = function_exists( 'mysql2date' ) && ! empty( $comment->comment_date )
					? (string) mysql2date( get_option( 'date_format', 'Y-m-d' ), (string) $comment->comment_date )
					: '';
				$verified   = function_exists( 'wc_review_is_from_verified_owner' ) && wc_review_is_from_verified_owner( $cid );

				$reviews[] = [
					'id'         => $cid,
					'author'     => '' !== $author ? $author : __( 'Verified Customer', 'neora-studio' ),
					'content'    => $content,
					'rating'     => $rating,
					'avatar_url' => $avatar_url,
					'date'       => $date_str,
					'verified'   => $verified,
				];
			}
		}

		return [
			'product_id'      => $product_id,
			'product_title'   => method_exists( $product, 'get_name' ) ? (string) $product->get_name() : '',
			'ratings_enabled' => $ratings_enabled,
			'reviews_allowed' => $reviews_allowed,
			'average_rating'  => $average_rating,
			'review_count'    => $review_count,
			'reviews'         => $reviews,
		];
	}
}

if ( ! function_exists( 'neora_child_get_product_sticky_bar_data' ) ) {
	/**
	 * Build mobile sticky purchase bar view model from live WooCommerce product state.
	 *
	 * @param mixed $product WooCommerce product object.
	 * @return array<string, mixed>
	 */
	function neora_child_get_product_sticky_bar_data( mixed $product ): array {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return [];
		}
		$product_type  = method_exists( $product, 'get_type' ) ? (string) $product->get_type() : 'simple';
		$is_in_stock   = method_exists( $product, 'is_in_stock' ) && $product->is_in_stock();
		$cta_label     = method_exists( $product, 'single_add_to_cart_text' )
			? (string) $product->single_add_to_cart_text()
			: __( 'Add to Bag', 'neora-studio' );

		if ( ! $is_in_stock ) {
			$cta_label = __( 'Unavailable', 'neora-studio' );
		} elseif ( 'variable' === $product_type ) {
			$cta_label = __( 'Select Options', 'neora-studio' );
		}

		return [
			'id'            => (int) $product->get_id(),
			'title'         => method_exists( $product, 'get_name' ) ? (string) $product->get_name() : '',
			'price_html'    => method_exists( $product, 'get_price_html' ) ? (string) $product->get_price_html() : '',
			'product_type'  => $product_type,
			'is_in_stock'   => $is_in_stock,
			'cta_label'     => $cta_label,
			'wishlist_html' => neora_child_get_wishlist_button_html( $product, 'sticky' ),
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
				$card = neora_child_get_product_card_data( $rel_product );
				$card['wishlist_html'] = neora_child_get_wishlist_button_html( $rel_product, 'related' );
				$cards[]               = $card;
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
			'prevThumb'     => __( 'Previous gallery thumbnails', 'neora-studio' ),
			'nextThumb'     => __( 'Next gallery thumbnails', 'neora-studio' ),
			'openLightbox'  => __( 'Expand product preview', 'neora-studio' ),
			'closeLightbox' => __( 'Close product preview', 'neora-studio' ),
			'prevImage'     => __( 'Previous image', 'neora-studio' ),
			'nextImage'     => __( 'Next image', 'neora-studio' ),
			'tabSelected'   => __( 'Section selected:', 'neora-studio' ),
			'prevReview'    => __( 'Previous review', 'neora-studio' ),
			'nextReview'    => __( 'Next review', 'neora-studio' ),
			'prevRelated'   => __( 'Previous related products', 'neora-studio' ),
			'nextRelated'   => __( 'Next related products', 'neora-studio' ),
			'selectOptions' => __( 'Select Options', 'neora-studio' ),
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
