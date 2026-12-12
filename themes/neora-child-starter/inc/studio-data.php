<?php
/**
 * Neora Studio — WordPress-editable content helpers, CPT queries, contact handler, and metadata.
 *
 * Bridges Neora Core CPTs (`service`, `neora_portfolio`), CoverImageHelper metadata,
 * CurrencyService formatting, WordPress pages, Customizer settings, and clean defaults.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'neora_child_get_page_url_by_template' ) ) {
	/**
	 * Resolve the permalink of the first published Page using a given template slug.
	 */
	function neora_child_get_page_url_by_template( string $template_rel, string $fallback_path = '/' ): string {
		if ( function_exists( 'get_pages' ) && function_exists( 'get_permalink' ) ) {
			$pages = get_pages(
				[
					'meta_key'    => '_wp_page_template',
					'meta_value'  => $template_rel,
					'number'      => 1,
					'post_type'   => 'page',
					'sort_column' => 'menu_order,post_date',
				]
			);
			if ( is_array( $pages ) && ! empty( $pages[0] ) ) {
				$url = get_permalink( $pages[0] );
				if ( is_string( $url ) && '' !== $url ) {
					return $url;
				}
			}
		}

		return function_exists( 'home_url' ) ? (string) home_url( $fallback_path ) : $fallback_path;
	}
}

if ( ! function_exists( 'neora_child_get_services_archive_url' ) ) {
	/**
	 * Resolve the primary Services archive URL (CPT archive when active, else Services page).
	 */
	function neora_child_get_services_archive_url(): string {
		if ( function_exists( 'post_type_exists' ) && post_type_exists( 'service' ) && function_exists( 'get_post_type_archive_link' ) ) {
			$url = get_post_type_archive_link( 'service' );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		return neora_child_get_page_url_by_template( 'page-templates/template-neora-services.php', '/services/' );
	}
}

if ( ! function_exists( 'neora_child_get_portfolio_archive_url' ) ) {
	/**
	 * Resolve the primary Portfolio archive URL (CPT archive when active, else Portfolio page).
	 */
	function neora_child_get_portfolio_archive_url(): string {
		if ( function_exists( 'post_type_exists' ) && post_type_exists( 'neora_portfolio' ) && function_exists( 'get_post_type_archive_link' ) ) {
			$url = get_post_type_archive_link( 'neora_portfolio' );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		return neora_child_get_page_url_by_template( 'page-templates/template-neora-portfolio.php', '/portfolio/' );
	}
}

if ( ! function_exists( 'neora_child_parse_lines' ) ) {
	/**
	 * Parse newline-separated textarea metadata into clean trimmed items.
	 *
	 * @return array<int, string>
	 */
	function neora_child_parse_lines( string $raw ): array {
		if ( '' === trim( $raw ) ) {
			return [];
		}

		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		if ( ! is_array( $lines ) ) {
			return [];
		}

		return array_values(
			array_filter(
				array_map( 'trim', $lines ),
				static fn( string $line ): bool => '' !== $line
			)
		);
	}
}

if ( ! function_exists( 'neora_child_parse_id_list' ) ) {
	/**
	 * Parse comma- or whitespace-separated positive integer IDs.
	 *
	 * @return array<int, int>
	 */
	function neora_child_parse_id_list( string $raw ): array {
		if ( '' === trim( $raw ) ) {
			return [];
		}

		$parts = preg_split( '/[\s,]+/', trim( $raw ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) ) {
			return [];
		}

		$ids = [];
		foreach ( $parts as $part ) {
			$id = (int) $part;
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}
}

if ( ! function_exists( 'neora_child_get_post_cover_data' ) ) {
	/**
	 * Resolve cover attachment ID, image URL, and object-fit mode via Neora Core helpers.
	 *
	 * @return array{cover_id: int, image_url: string, cover_fit: string}
	 */
	function neora_child_get_post_cover_data( int $post_id, string $post_type, string $size = 'large' ): array {
		if ( $post_id <= 0 ) {
			return [
				'cover_id'  => 0,
				'image_url' => '',
				'cover_fit' => 'auto',
			];
		}

		$cover_id  = 0;
		$image_url = '';
		$cover_fit = 'auto';

		if ( 'service' === $post_type ) {
			if ( function_exists( 'neora_get_service_cover_id' ) ) {
				$cover_id = (int) neora_get_service_cover_id( $post_id, true );
			}
			if ( function_exists( 'neora_get_service_cover_url' ) ) {
				$image_url = (string) neora_get_service_cover_url( $post_id, $size, true );
			}
			if ( function_exists( 'neora_get_service_cover_fit' ) ) {
				$cover_fit = (string) neora_get_service_cover_fit( $post_id );
			}
		} elseif ( 'neora_portfolio' === $post_type ) {
			if ( function_exists( 'neora_get_portfolio_cover_id' ) ) {
				$cover_id = (int) neora_get_portfolio_cover_id( $post_id, true );
			}
			if ( function_exists( 'neora_get_portfolio_cover_url' ) ) {
				$image_url = (string) neora_get_portfolio_cover_url( $post_id, $size, true );
			}
			if ( function_exists( 'neora_get_portfolio_cover_fit' ) ) {
				$cover_fit = (string) neora_get_portfolio_cover_fit( $post_id );
			}
		}

		if ( $cover_id <= 0 && function_exists( 'get_post_meta' ) ) {
			$meta_key = 'service' === $post_type ? '_neora_service_cover_id' : '_neora_portfolio_cover_id';
			$fit_key  = 'service' === $post_type ? '_neora_service_cover_fit' : '_neora_portfolio_cover_fit';
			$meta_id  = (int) get_post_meta( $post_id, $meta_key, true );
			if ( $meta_id > 0 ) {
				$cover_id = $meta_id;
			}
			$raw_fit = (string) get_post_meta( $post_id, $fit_key, true );
			if ( in_array( $raw_fit, [ 'auto', 'cover', 'contain' ], true ) ) {
				$cover_fit = $raw_fit;
			}
		}

		if ( $cover_id <= 0 && function_exists( 'get_post_thumbnail_id' ) ) {
			$cover_id = (int) get_post_thumbnail_id( $post_id );
		}

		if ( '' === $image_url && $cover_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
			$url = wp_get_attachment_image_url( $cover_id, $size );
			if ( is_string( $url ) ) {
				$image_url = $url;
			}
		}

		if ( '' === $image_url && function_exists( 'get_the_post_thumbnail_url' ) ) {
			$thumb_url = get_the_post_thumbnail_url( $post_id, $size );
			if ( is_string( $thumb_url ) ) {
				$image_url = $thumb_url;
			}
		}

		if ( ! in_array( $cover_fit, [ 'auto', 'cover', 'contain' ], true ) ) {
			$cover_fit = 'auto';
		}

		return [
			'cover_id'  => $cover_id,
			'image_url' => $image_url,
			'cover_fit' => $cover_fit,
		];
	}
}

if ( ! function_exists( 'neora_child_get_contact_info' ) ) {
	/**
	 * Return editable studio contact information backed by WordPress Customizer.
	 *
	 * @return array<string, mixed>
	 */
	function neora_child_get_contact_info(): array {
		$admin_email = function_exists( 'get_option' ) ? (string) get_option( 'admin_email', 'hello@neorastudio.ir' ) : 'hello@neorastudio.ir';
		if ( '' === $admin_email ) {
			$admin_email = 'hello@neorastudio.ir';
		}

		$mod = static function ( string $key, string $default ): string {
			$raw = $default;
			if ( function_exists( 'get_theme_mod' ) ) {
				$val = trim( (string) get_theme_mod( $key, $default ) );
				$raw = '' !== $val ? $val : $default;
			}
			if ( function_exists( 'pll__' ) ) {
				return (string) pll__( $raw );
			}
			return $raw;
		};

		$info = [
			'email'        => $mod( 'neora_studio_contact_email', $admin_email ),
			'phone'        => $mod( 'neora_studio_contact_phone', '' ),
			'location'     => $mod( 'neora_studio_contact_location', __( 'Tehran · Working Worldwide', 'neora-studio' ) ),
			'availability' => $mod( 'neora_studio_contact_hours', __( 'Sunday – Thursday, 10:00 – 18:00 IRST', 'neora-studio' ) ),
			'response'     => $mod( 'neora_studio_contact_response', __( 'We reply to every inquiry within two business days.', 'neora-studio' ) ),
			'socials'      => array_filter(
				[
					__( 'Instagram', 'neora-studio' ) => $mod( 'neora_studio_social_instagram', '' ),
					__( 'LinkedIn', 'neora-studio' )  => $mod( 'neora_studio_social_linkedin', '' ),
					__( 'Behance', 'neora-studio' )   => $mod( 'neora_studio_social_behance', '' ),
					__( 'GitHub', 'neora-studio' )    => $mod( 'neora_studio_social_github', '' ),
				],
				static fn( string $url ): bool => '' !== $url
			),
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_child_contact_info', $info );
			if ( is_array( $filtered ) ) {
				$info = $filtered;
			}
		}

		return $info;
	}
}

if ( ! function_exists( 'neora_child_get_default_services' ) ) {
	/**
	 * Baseline studio service disciplines used when no `service` CPT posts are published yet.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	function neora_child_get_default_services(): array {
		$services_page = neora_child_get_page_url_by_template( 'page-templates/template-neora-services.php', '/services/' );

		$defaults = [
			[
				'post_id'     => 0,
				'slug'        => 'digital',
				'number'      => '01',
				'title'       => __( 'Digital experiences', 'neora-studio' ),
				'category'    => __( 'Web & Product', 'neora-studio' ),
				'code'        => '',
				'price'       => '',
				'copy'        => __( 'Distinctive websites built around your people, your purpose and your next chapter.', 'neora-studio' ),
				'cover_id'    => 0,
				'image_url'   => '',
				'cover_fit'   => 'auto',
				'items'       => [
					__( 'Custom website design & development', 'neora-studio' ),
					__( 'E-commerce experiences', 'neora-studio' ),
					__( 'Educational platforms & LMS', 'neora-studio' ),
					__( 'UI/UX design & redesign', 'neora-studio' ),
				],
				'href'        => $services_page . '#service-digital',
				'is_fallback' => true,
			],
			[
				'post_id'     => 0,
				'slug'        => 'brand',
				'number'      => '02',
				'title'       => __( 'Brand identity', 'neora-studio' ),
				'category'    => __( 'Identity & Direction', 'neora-studio' ),
				'code'        => '',
				'price'       => '',
				'copy'        => __( 'A visual language with a point of view — consistent, memorable and made to last.', 'neora-studio' ),
				'cover_id'    => 0,
				'image_url'   => '',
				'cover_fit'   => 'auto',
				'items'       => [
					__( 'Logo & visual identity', 'neora-studio' ),
					__( 'Art direction & brand systems', 'neora-studio' ),
					__( 'Packaging, labels & stationery', 'neora-studio' ),
					__( 'Print & editorial design', 'neora-studio' ),
				],
				'href'        => $services_page . '#service-brand',
				'is_fallback' => true,
			],
			[
				'post_id'     => 0,
				'slug'        => 'growth',
				'number'      => '03',
				'title'       => __( 'Ongoing growth', 'neora-studio' ),
				'category'    => __( 'Stewardship & Care', 'neora-studio' ),
				'code'        => '',
				'price'       => '',
				'copy'        => __( 'A good launch is a beginning. We stay close and help your digital presence evolve.', 'neora-studio' ),
				'cover_id'    => 0,
				'image_url'   => '',
				'cover_fit'   => 'auto',
				'items'       => [
					__( 'Website care & maintenance', 'neora-studio' ),
					__( 'Performance optimization', 'neora-studio' ),
					__( 'Continuous improvements', 'neora-studio' ),
					__( 'Technical support', 'neora-studio' ),
				],
				'href'        => $services_page . '#service-growth',
				'is_fallback' => true,
			],
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_child_default_services', $defaults );
			if ( is_array( $filtered ) ) {
				$defaults = $filtered;
			}
		}

		return $defaults;
	}
}

if ( ! function_exists( 'neora_child_get_services' ) ) {
	/**
	 * Query published `service` CPT posts via Neora Core metadata & CoverImageHelper,
	 * falling back cleanly to studio discipline defaults when none exist.
	 *
	 * @return array{source: string, items: array<int, array<string, mixed>>}
	 */
	function neora_child_get_services( int $limit = 12, string $term_slug = '' ): array {
		$items  = [];
		$source = 'defaults';

		if ( function_exists( 'post_type_exists' ) && post_type_exists( 'service' ) && class_exists( 'WP_Query' ) ) {
			$args = [
				'post_type'      => 'service',
				'post_status'    => 'publish',
				'posts_per_page' => max( 1, $limit ),
				'orderby'        => 'menu_order date',
				'order'          => 'ASC',
			];
			if ( '' !== $term_slug ) {
				$args['tax_query'] = [
					[
						'taxonomy' => 'service_category',
						'field'    => 'slug',
						'terms'    => $term_slug,
					],
				];
			}

			$query = new WP_Query( $args );
			if ( ! empty( $query->posts ) ) {
				$source = 'wp_cpt';
				foreach ( $query->posts as $index => $post_obj ) {
					$post_id = (int) $post_obj->ID;
					$cover   = neora_child_get_post_cover_data( $post_id, 'service', 'medium_large' );

					$cat_label = '';
					$cat_slug  = '';
					if ( function_exists( 'get_the_terms' ) ) {
						$terms = get_the_terms( $post_id, 'service_category' );
						if ( is_array( $terms ) && ! empty( $terms[0]->name ) ) {
							$cat_label = (string) $terms[0]->name;
							$cat_slug  = sanitize_key( (string) $terms[0]->slug );
						}
					}

					$summary = function_exists( 'get_post_meta' ) ? trim( (string) get_post_meta( $post_id, '_ns_service_summary', true ) ) : '';
					if ( '' === $summary && function_exists( 'get_the_excerpt' ) ) {
						$summary = trim( wp_strip_all_tags( (string) get_the_excerpt( $post_id ) ) );
					}

					$raw_deliv = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_ns_service_deliverables', true ) : '';
					$deliv     = array_slice( neora_child_parse_lines( $raw_deliv ), 0, 4 );

					$code  = function_exists( 'neora_get_service_code' ) ? (string) neora_get_service_code( $post_id ) : '';
					$price = function_exists( 'neora_get_service_formatted_price' ) ? (string) neora_get_service_formatted_price( $post_id ) : '';

					$items[] = [
						'post_id'       => $post_id,
						'slug'          => (string) ( $post_obj->post_name ?? '' ),
						'number'        => sprintf( '%02d', $index + 1 ),
						'title'         => (string) get_the_title( $post_id ),
						'category'      => $cat_label,
						'category_slug' => $cat_slug,
						'code'          => $code,
						'price'         => $price,
						'copy'          => $summary,
						'cover_id'      => $cover['cover_id'],
						'image_url'     => $cover['image_url'],
						'cover_fit'     => $cover['cover_fit'],
						'items'         => $deliv,
						'href'          => (string) get_permalink( $post_id ),
						'is_fallback'   => false,
					];
				}
				wp_reset_postdata();
			}
		}

		if ( empty( $items ) && '' === $term_slug ) {
			$items = array_slice( neora_child_get_default_services(), 0, max( 1, $limit ) );
		}

		return [
			'source' => $source,
			'items'  => $items,
		];
	}
}

if ( ! function_exists( 'neora_child_get_service_context' ) ) {
	/**
	 * Build complete structured detail context for a single `service` post.
	 *
	 * Uses only real WordPress post fields & metadata — never fabricates metrics or deliverables.
	 *
	 * @return array<string, mixed>
	 */
	function neora_child_get_service_context( int $post_id = 0 ): array {
		$id = $post_id > 0 ? $post_id : ( function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0 );

		$meta = static function ( string $key, string $fallback = '' ) use ( $id ): string {
			if ( $id <= 0 || ! function_exists( 'get_post_meta' ) ) {
				return $fallback;
			}
			$val = trim( (string) get_post_meta( $id, $key, true ) );
			return '' !== $val ? $val : $fallback;
		};

		$cover = neora_child_get_post_cover_data( $id, 'service', 'large' );

		$terms      = ( $id > 0 && function_exists( 'get_the_terms' ) ) ? get_the_terms( $id, 'service_category' ) : [];
		$categories = [];
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( isset( $term->name, $term->term_id ) ) {
					$link = function_exists( 'get_term_link' ) ? get_term_link( $term ) : '';
					$categories[] = [
						'name' => (string) $term->name,
						'slug' => (string) ( $term->slug ?? '' ),
						'url'  => is_string( $link ) ? $link : '',
					];
				}
			}
		}

		$excerpt = ( $id > 0 && function_exists( 'get_the_excerpt' ) ) ? trim( wp_strip_all_tags( (string) get_the_excerpt( $id ) ) ) : '';
		$summary = $meta( '_ns_service_summary', $excerpt );

		$raw_content = ( $id > 0 && function_exists( 'get_post_field' ) ) ? trim( (string) get_post_field( 'post_content', $id ) ) : '';
		$has_content = '' !== trim( wp_strip_all_tags( $raw_content ) );

		$stages = [];
		foreach ( neora_child_parse_lines( $meta( '_ns_service_stages' ) ) as $line ) {
			if ( str_contains( $line, '|' ) ) {
				[ $st_title, $st_copy ] = array_map( 'trim', explode( '|', $line, 2 ) );
				$stages[] = [
					'title' => $st_title,
					'copy'  => $st_copy,
				];
			} else {
				$stages[] = [
					'title' => $line,
					'copy'  => '',
				];
			}
		}

		$gallery_ids = neora_child_parse_id_list( $meta( '_ns_service_gallery' ) );
		if ( $cover['cover_id'] > 0 ) {
			$gallery_ids = array_values( array_diff( $gallery_ids, [ $cover['cover_id'] ] ) );
		}

		$related_project_ids = neora_child_parse_id_list( $meta( '_ns_service_related_projects' ) );
		$related_projects    = [];
		if ( ! empty( $related_project_ids ) && function_exists( 'get_post' ) ) {
			foreach ( $related_project_ids as $idx => $rel_id ) {
				$rel_post = get_post( $rel_id );
				if ( ! $rel_post || 'publish' !== (string) ( $rel_post->post_status ?? '' ) ) {
					continue;
				}
				$rel_cover = neora_child_get_post_cover_data( $rel_id, (string) ( $rel_post->post_type ?? 'neora_portfolio' ), 'large' );
				$rel_meta  = function_exists( 'neora_get_portfolio_meta' ) ? neora_get_portfolio_meta( $rel_id ) : [];
				$related_projects[] = [
					'post_id'   => $rel_id,
					'number'    => sprintf( '%02d', $idx + 1 ),
					'title'     => (string) get_the_title( $rel_id ),
					'category'  => ! empty( $rel_meta['client_name'] ) ? (string) $rel_meta['client_name'] : __( 'Portfolio Project', 'neora-studio' ),
					'cover_id'  => $rel_cover['cover_id'],
					'image_url' => $rel_cover['image_url'],
					'cover_fit' => $rel_cover['cover_fit'],
					'year'      => (string) ( $rel_meta['completion_year'] ?? '' ),
					'is_study'  => false,
					'href'      => (string) get_permalink( $rel_id ),
				];
			}
		}

		return [
			'post_id'          => $id,
			'title'            => $id > 0 && function_exists( 'get_the_title' ) ? (string) get_the_title( $id ) : '',
			'summary'          => $summary,
			'code'             => function_exists( 'neora_get_service_code' ) ? (string) neora_get_service_code( $id ) : '',
			'price'            => function_exists( 'neora_get_service_formatted_price' ) ? (string) neora_get_service_formatted_price( $id ) : '',
			'timeline'         => $meta( '_ns_service_timeline' ),
			'categories'       => $categories,
			'cover_id'         => $cover['cover_id'],
			'image_url'        => $cover['image_url'],
			'cover_fit'        => $cover['cover_fit'],
			'has_content'      => $has_content,
			'objectives'       => neora_child_parse_lines( $meta( '_ns_service_objectives' ) ),
			'benefits'         => neora_child_parse_lines( $meta( '_ns_service_benefits' ) ),
			'deliverables'     => neora_child_parse_lines( $meta( '_ns_service_deliverables' ) ),
			'stages'           => $stages,
			'gallery_ids'      => $gallery_ids,
			'related_projects' => $related_projects,
		];
	}
}

if ( ! function_exists( 'neora_child_get_studio_studies' ) ) {
	/**
	 * Return the baseline Neora Studio directional concept studies referenced on the homepage.
	 *
	 * Clearly framed as studio direction studies rather than fabricated client claims.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	function neora_child_get_studio_studies(): array {
		$studies = [
			'aurora'   => [
				'slug'         => 'aurora',
				'number'       => '01',
				'title'        => __( 'A world of its own', 'neora-studio' ),
				'category'     => __( 'Digital experience · Concept direction', 'neora-studio' ),
				'filter_key'   => 'digital',
				'filter_label' => __( 'Digital Experiences', 'neora-studio' ),
				'visual'       => 'aurora',
				'year'         => '2026',
				'client'       => __( 'Neora Direction Study 01', 'neora-studio' ),
				'scope'        => __( 'Interactive Direction, UI Architecture, Motion System', 'neora-studio' ),
				'summary'      => __( 'An exploration in luminous spatial depth, calm typography, and weightless navigation for next-generation digital flagship sites.', 'neora-studio' ),
				'challenge'    => __( 'Many futuristic digital experiences trade clarity and loading speed for visual noise. This direction study investigates how soft depth, disciplined contrast, and subtle motion can feel atmospheric while remaining crisp on every screen.', 'neora-studio' ),
				'solution'     => __( 'Built around an adaptive token grid, restrained radial lighting layers, and semantic typography that scales smoothly between editorial headlines and compact bilingual interfaces.', 'neora-studio' ),
				'deliverables' => [
					__( 'Art direction & visual language', 'neora-studio' ),
					__( 'Responsive grid & token architecture', 'neora-studio' ),
					__( 'Accessible motion specification', 'neora-studio' ),
					__( 'Bilingual LTR / RTL layout rules', 'neora-studio' ),
				],
			],
			'atelier'  => [
				'slug'         => 'atelier',
				'number'       => '02',
				'title'        => __( 'Objects with meaning', 'neora-studio' ),
				'category'     => __( 'Brand identity · Art direction', 'neora-studio' ),
				'filter_key'   => 'brand',
				'filter_label' => __( 'Brand Identity', 'neora-studio' ),
				'visual'       => 'atelier',
				'year'         => '2026',
				'client'       => __( 'Neora Direction Study 02', 'neora-studio' ),
				'scope'        => __( 'Visual Identity, Editorial System, Packaging Tone', 'neora-studio' ),
				'summary'      => __( 'Tactile typographic restraint pairing warm neutral materiality with modern architectural proportions.', 'neora-studio' ),
				'challenge'    => __( 'Craft-driven brands need a visual system that feels timeless on physical labels, stationery, and packaging while translating naturally to digital storefronts.', 'neora-studio' ),
				'solution'     => __( 'Paired classic serif accents with quiet editorial captions, tactile surface contrast, and modular grids designed to hold both storytelling and product specifications.', 'neora-studio' ),
				'deliverables' => [
					__( 'Wordmark & visual identity principles', 'neora-studio' ),
					__( 'Packaging & print composition rules', 'neora-studio' ),
					__( 'Editorial photography direction', 'neora-studio' ),
					__( 'Digital brand guideline tokens', 'neora-studio' ),
				],
			],
			'commerce' => [
				'slug'         => 'commerce',
				'number'       => '03',
				'title'        => __( 'A better kind of commerce', 'neora-studio' ),
				'category'     => __( 'E-commerce · Digital design', 'neora-studio' ),
				'filter_key'   => 'commerce',
				'filter_label' => __( 'E-commerce', 'neora-studio' ),
				'visual'       => 'commerce',
				'year'         => '2026',
				'client'       => __( 'Neora Direction Study 03', 'neora-studio' ),
				'scope'        => __( 'Storefront UX, Product Story Architecture, Performance', 'neora-studio' ),
				'summary'      => __( 'A quieter, slower-feeling commerce flow engineered for fast page transitions and confident product evaluation.', 'neora-studio' ),
				'challenge'    => __( 'E-commerce templates often overwhelm shoppers with competing badges and cluttered sidebars, diluting brand trust before checkout.', 'neora-studio' ),
				'solution'     => __( 'Replaced visual clutter with balanced proportions, generous product breathing room, instant filtering, and lightweight front-end architecture compatible with WooCommerce.', 'neora-studio' ),
				'deliverables' => [
					__( 'Storefront UX & category filtering', 'neora-studio' ),
					__( 'Product detail layout architecture', 'neora-studio' ),
					__( 'Checkout & account flow alignment', 'neora-studio' ),
					__( 'Core Web Vitals optimization', 'neora-studio' ),
				],
			],
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_child_studio_studies', $studies );
			if ( is_array( $filtered ) ) {
				$studies = $filtered;
			}
		}

		return $studies;
	}
}

if ( ! function_exists( 'neora_child_get_portfolio_items' ) ) {
	/**
	 * Collect portfolio items from Neora Core `neora_portfolio` CPT (with CoverImageHelper),
	 * fallback CPTs, Project Details pages, or directional studio studies.
	 *
	 * @return array{source: string, items: array<int, array<string, mixed>>}
	 */
	function neora_child_get_portfolio_items( int $limit = 24, string $term_slug = '' ): array {
		$items      = [];
		$source     = 'studies';
		$project_pt = '';

		if ( function_exists( 'post_type_exists' ) ) {
			foreach ( [ 'neora_portfolio', 'neora_project', 'portfolio', 'project' ] as $candidate_pt ) {
				if ( post_type_exists( $candidate_pt ) ) {
					$project_pt = $candidate_pt;
					break;
				}
			}
		}

		if ( '' !== $project_pt && class_exists( 'WP_Query' ) ) {
			$args = [
				'post_type'      => $project_pt,
				'post_status'    => 'publish',
				'posts_per_page' => max( 1, $limit ),
				'orderby'        => 'menu_order date',
				'order'          => 'DESC',
			];
			if ( '' !== $term_slug && 'neora_portfolio' === $project_pt ) {
				$args['tax_query'] = [
					[
						'taxonomy' => 'portfolio_category',
						'field'    => 'slug',
						'terms'    => $term_slug,
					],
				];
			}

			$query = new WP_Query( $args );
			if ( ! empty( $query->posts ) ) {
				$source  = 'wp_cpt';
				$visuals = [ 'aurora', 'atelier', 'commerce' ];
				foreach ( $query->posts as $index => $post_obj ) {
					$post_id    = (int) $post_obj->ID;
					$core_meta  = ( 'neora_portfolio' === $project_pt && function_exists( 'neora_get_portfolio_meta' ) )
						? neora_get_portfolio_meta( $post_id )
						: [
							'client_name'       => '',
							'project_url'       => '',
							'completion_year'   => '',
							'short_description' => '',
						];

					$cat_label  = __( 'Digital experience', 'neora-studio' );
					$filter_key = 'digital';
					$tax_name   = ( 'neora_portfolio' === $project_pt ) ? 'portfolio_category' : 'category';
					if ( function_exists( 'get_the_terms' ) ) {
						$terms = get_the_terms( $post_id, $tax_name );
						if ( ( ! is_array( $terms ) || empty( $terms ) ) && 'category' !== $tax_name ) {
							$terms = get_the_terms( $post_id, 'category' );
						}
						if ( is_array( $terms ) && ! empty( $terms[0]->name ) ) {
							$cat_label  = (string) $terms[0]->name;
							$filter_key = sanitize_key( (string) $terms[0]->slug );
						}
					}

					$meta_cat = function_exists( 'get_post_meta' ) ? trim( (string) get_post_meta( $post_id, '_ns_project_scope', true ) ) : '';
					if ( '' !== $meta_cat ) {
						$display_cat = $meta_cat;
					} else {
						$display_cat = $cat_label;
					}

					$cover       = neora_child_get_post_cover_data( $post_id, $project_pt, 'large' );
					$meta_visual = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_ns_project_visual', true ) : '';
					$visual      = in_array( $meta_visual, $visuals, true ) ? $meta_visual : $visuals[ $index % 3 ];

					$year = (string) ( $core_meta['completion_year'] ?? '' );
					if ( '' === $year && function_exists( 'get_post_meta' ) ) {
						$year = trim( (string) get_post_meta( $post_id, '_ns_project_year', true ) );
					}

					$summary = trim( (string) ( $core_meta['short_description'] ?? '' ) );
					if ( '' === $summary && function_exists( 'get_the_excerpt' ) ) {
						$summary = trim( wp_strip_all_tags( (string) get_the_excerpt( $post_id ) ) );
					}

					$items[] = [
						'post_id'      => $post_id,
						'number'       => sprintf( '%02d', $index + 1 ),
						'title'        => (string) get_the_title( $post_id ),
						'category'     => $display_cat,
						'filter_key'   => $filter_key,
						'filter_label' => $cat_label,
						'visual'       => $visual,
						'cover_id'     => $cover['cover_id'],
						'image_url'    => $cover['image_url'],
						'cover_fit'    => $cover['cover_fit'],
						'summary'      => $summary,
						'client'       => (string) ( $core_meta['client_name'] ?? '' ),
						'year'         => $year,
						'is_study'     => false,
						'href'         => (string) get_permalink( $post_id ),
					];
				}
				wp_reset_postdata();
			}
		}

		if ( empty( $items ) && '' === $term_slug && function_exists( 'get_pages' ) ) {
			$project_pages = get_pages(
				[
					'meta_key'    => '_wp_page_template',
					'meta_value'  => 'page-templates/template-neora-project.php',
					'post_status' => 'publish',
					'sort_column' => 'menu_order,post_date',
				]
			);
			if ( is_array( $project_pages ) && ! empty( $project_pages ) ) {
				$source  = 'wp_pages';
				$visuals = [ 'aurora', 'atelier', 'commerce' ];
				foreach ( array_slice( $project_pages, 0, max( 1, $limit ) ) as $index => $page_obj ) {
					$page_id     = (int) $page_obj->ID;
					$scope       = (string) get_post_meta( $page_id, '_ns_project_scope', true );
					$sector      = (string) get_post_meta( $page_id, '_ns_project_sector', true );
					$filter_key  = '' !== $sector ? sanitize_key( $sector ) : 'digital';
					$filter_lbl  = '' !== $sector ? $sector : __( 'Case Study', 'neora-studio' );
					$meta_visual = (string) get_post_meta( $page_id, '_ns_project_visual', true );
					$visual      = in_array( $meta_visual, $visuals, true ) ? $meta_visual : $visuals[ $index % 3 ];
					$cover_id    = function_exists( 'get_post_thumbnail_id' ) ? (int) get_post_thumbnail_id( $page_id ) : 0;
					$image_url   = function_exists( 'get_the_post_thumbnail_url' ) ? (string) get_the_post_thumbnail_url( $page_id, 'large' ) : '';

					$items[] = [
						'post_id'      => $page_id,
						'number'       => sprintf( '%02d', $index + 1 ),
						'title'        => (string) get_the_title( $page_id ),
						'category'     => '' !== $scope ? $scope : __( 'Case study · Digital & Brand', 'neora-studio' ),
						'filter_key'   => $filter_key,
						'filter_label' => $filter_lbl,
						'visual'       => $visual,
						'cover_id'     => $cover_id,
						'image_url'    => $image_url,
						'cover_fit'    => 'cover',
						'summary'      => function_exists( 'get_the_excerpt' ) ? trim( wp_strip_all_tags( (string) get_the_excerpt( $page_id ) ) ) : '',
						'client'       => (string) get_post_meta( $page_id, '_ns_project_client', true ),
						'year'         => (string) get_post_meta( $page_id, '_ns_project_year', true ),
						'is_study'     => false,
						'href'         => (string) get_permalink( $page_id ),
					];
				}
			}
		}

		if ( empty( $items ) && '' === $term_slug ) {
			$project_base = neora_child_get_page_url_by_template( 'page-templates/template-neora-project.php', '/project/' );
			foreach ( array_slice( neora_child_get_studio_studies(), 0, max( 1, $limit ) ) as $study ) {
				$href = function_exists( 'add_query_arg' )
					? (string) add_query_arg( 'study', (string) $study['slug'], $project_base )
					: $project_base . '?study=' . rawurlencode( (string) $study['slug'] );

				$items[] = [
					'post_id'      => 0,
					'slug'         => $study['slug'],
					'number'       => $study['number'],
					'title'        => $study['title'],
					'category'     => $study['category'],
					'filter_key'   => $study['filter_key'],
					'filter_label' => $study['filter_label'],
					'visual'       => $study['visual'],
					'cover_id'     => 0,
					'image_url'    => '',
					'cover_fit'    => 'auto',
					'summary'      => $study['summary'],
					'client'       => $study['client'],
					'year'         => $study['year'],
					'is_study'     => true,
					'href'         => $href,
				];
			}
		}

		return [
			'source' => $source,
			'items'  => $items,
		];
	}
}

if ( ! function_exists( 'neora_child_get_project_context' ) ) {
	/**
	 * Build normalized data for `single-neora_portfolio.php` and `template-neora-project.php`
	 * from Neora Core portfolio metadata, child case-study fields, or `?study=` concept studies.
	 *
	 * Never fabricates client info, results, or unsupported content when metadata is empty.
	 *
	 * @return array<string, mixed>
	 */
	function neora_child_get_project_context( int $post_id = 0 ): array {
		$studies = neora_child_get_studio_studies();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_study = isset( $_GET['study'] ) && is_scalar( $_GET['study'] ) ? sanitize_key( (string) wp_unslash( $_GET['study'] ) ) : '';
		$study     = ( '' !== $raw_study && isset( $studies[ $raw_study ] ) ) ? $studies[ $raw_study ] : null;

		if ( $study ) {
			return [
				'mode'             => 'study',
				'post_id'          => 0,
				'slug'             => $study['slug'],
				'number'           => $study['number'],
				'title'            => $study['title'],
				'subtitle'         => $study['summary'],
				'client'           => $study['client'],
				'year'             => $study['year'],
				'scope'            => $study['scope'],
				'sector'           => $study['filter_label'],
				'categories'       => [],
				'visual'           => $study['visual'],
				'cover_id'         => 0,
				'image_url'        => '',
				'cover_fit'        => 'auto',
				'challenge'        => $study['challenge'],
				'objectives'       => [],
				'solution'         => $study['solution'],
				'outcomes'         => [],
				'deliverables'     => $study['deliverables'],
				'gallery_ids'      => [],
				'related_services' => [],
				'live_url'         => '',
				'has_content'      => false,
				'is_study'         => true,
			];
		}

		$id        = $post_id > 0 ? $post_id : ( function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0 );
		$post_type = $id > 0 && function_exists( 'get_post_type' ) ? (string) get_post_type( $id ) : 'page';
		$title     = $id > 0 && function_exists( 'get_the_title' ) ? (string) get_the_title( $id ) : '';
		$excerpt   = $id > 0 && function_exists( 'get_the_excerpt' ) ? trim( wp_strip_all_tags( (string) get_the_excerpt( $id ) ) ) : '';

		$meta = static function ( string $key, string $fallback = '' ) use ( $id ): string {
			if ( $id <= 0 || ! function_exists( 'get_post_meta' ) ) {
				return $fallback;
			}
			$val = trim( (string) get_post_meta( $id, $key, true ) );
			return '' !== $val ? $val : $fallback;
		};

		$core_meta = ( 'neora_portfolio' === $post_type && function_exists( 'neora_get_portfolio_meta' ) )
			? neora_get_portfolio_meta( $id )
			: [
				'client_name'       => '',
				'project_url'       => '',
				'completion_year'   => '',
				'short_description' => '',
			];

		$cover = neora_child_get_post_cover_data( $id, 'neora_portfolio' === $post_type ? 'neora_portfolio' : 'page', 'full' );

		$categories = [];
		if ( $id > 0 && function_exists( 'get_the_terms' ) ) {
			$tax_name = ( 'neora_portfolio' === $post_type ) ? 'portfolio_category' : 'category';
			$terms    = get_the_terms( $id, $tax_name );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					if ( isset( $term->name, $term->term_id ) ) {
						$link = function_exists( 'get_term_link' ) ? get_term_link( $term ) : '';
						$categories[] = [
							'name' => (string) $term->name,
							'slug' => (string) ( $term->slug ?? '' ),
							'url'  => is_string( $link ) ? $link : '',
						];
					}
				}
			}
		}

		$sector_fallback = ! empty( $categories[0]['name'] ) ? (string) $categories[0]['name'] : '';
		$sector          = $meta( '_ns_project_sector', $sector_fallback );

		$client = trim( (string) ( $core_meta['client_name'] ?? '' ) );
		if ( '' === $client ) {
			$client = $meta( '_ns_project_client' );
		}

		$year = trim( (string) ( $core_meta['completion_year'] ?? '' ) );
		if ( '' === $year ) {
			$year = $meta( '_ns_project_year' );
		}

		$live_url = trim( (string) ( $core_meta['project_url'] ?? '' ) );
		if ( '' === $live_url ) {
			$live_url = $meta( '_ns_project_live_url' );
		}

		$subtitle = trim( (string) ( $core_meta['short_description'] ?? '' ) );
		if ( '' === $subtitle ) {
			$subtitle = '' !== $excerpt ? $excerpt : $meta( '_ns_project_summary' );
		}

		$visual = $meta( '_ns_project_visual', 'aurora' );
		if ( ! in_array( $visual, [ 'aurora', 'atelier', 'commerce' ], true ) ) {
			$visual = 'aurora';
		}

		$raw_content = $id > 0 && function_exists( 'get_post_field' ) ? trim( (string) get_post_field( 'post_content', $id ) ) : '';
		$has_content = '' !== trim( wp_strip_all_tags( $raw_content ) );

		$gallery_ids = neora_child_parse_id_list( $meta( '_ns_project_gallery' ) );
		if ( $cover['cover_id'] > 0 ) {
			$gallery_ids = array_values( array_diff( $gallery_ids, [ $cover['cover_id'] ] ) );
		}

		$related_service_ids = neora_child_parse_id_list( $meta( '_ns_project_services' ) );
		$related_services    = [];
		if ( ! empty( $related_service_ids ) && function_exists( 'get_post' ) ) {
			foreach ( $related_service_ids as $srv_id ) {
				$srv_post = get_post( $srv_id );
				if ( ! $srv_post || 'publish' !== (string) ( $srv_post->post_status ?? '' ) ) {
					continue;
				}
				$related_services[] = [
					'post_id' => $srv_id,
					'title'   => (string) get_the_title( $srv_id ),
					'href'    => (string) get_permalink( $srv_id ),
				];
			}
		}

		return [
			'mode'             => 'post',
			'post_id'          => $id,
			'slug'             => '',
			'number'           => $meta( '_ns_project_number', '01' ),
			'title'            => $title,
			'subtitle'         => $subtitle,
			'client'           => $client,
			'year'             => $year,
			'scope'            => $meta( '_ns_project_scope' ),
			'sector'           => $sector,
			'categories'       => $categories,
			'visual'           => $visual,
			'cover_id'         => $cover['cover_id'],
			'image_url'        => $cover['image_url'],
			'cover_fit'        => $cover['cover_fit'],
			'challenge'        => $meta( '_ns_project_challenge' ),
			'objectives'       => neora_child_parse_lines( $meta( '_ns_project_objectives' ) ),
			'solution'         => $meta( '_ns_project_solution' ),
			'outcomes'         => neora_child_parse_lines( $meta( '_ns_project_outcomes' ) ),
			'deliverables'     => neora_child_parse_lines( $meta( '_ns_project_deliverables' ) ),
			'gallery_ids'      => $gallery_ids,
			'related_services' => $related_services,
			'live_url'         => $live_url,
			'has_content'      => $has_content,
			'is_study'         => false,
		];
	}
}

if ( ! function_exists( 'neora_child_estimate_reading_time' ) ) {
	/**
	 * Estimate editorial reading time in minutes for a post.
	 */
	function neora_child_estimate_reading_time( int $post_id ): int {
		if ( $post_id <= 0 || ! function_exists( 'get_post_field' ) ) {
			return 2;
		}
		$content = wp_strip_all_tags( (string) get_post_field( 'post_content', $post_id ) );
		$words   = count( preg_split( '/\s+/u', trim( $content ), -1, PREG_SPLIT_NO_EMPTY ) ?: [] );
		return max( 1, (int) ceil( $words / 200 ) );
	}
}

if ( ! function_exists( 'neora_child_handle_contact_submission' ) ) {
	/**
	 * Process Studio Contact page inquiries securely via admin-post.
	 */
	function neora_child_handle_contact_submission(): void {
		$redirect_back = function_exists( 'wp_get_referer' ) && wp_get_referer()
			? (string) wp_get_referer()
			: neora_child_get_page_url_by_template( 'page-templates/template-neora-contact.php', '/contact/' );

		$nonce = isset( $_POST['_ns_contact_nonce'] ) ? (string) wp_unslash( $_POST['_ns_contact_nonce'] ) : '';
		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, 'neora_child_contact_submit' ) ) {
			wp_safe_redirect( add_query_arg( 'contact_status', 'nonce_error', $redirect_back ) );
			exit;
		}

		// Silent honeypot trap for automated spam bots.
		$honeypot = isset( $_POST['company_website'] ) ? trim( (string) wp_unslash( $_POST['company_website'] ) ) : '';
		if ( '' !== $honeypot ) {
			wp_safe_redirect( add_query_arg( 'contact_status', 'sent', $redirect_back ) );
			exit;
		}

		$name    = isset( $_POST['ns_name'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['ns_name'] ) ) : '';
		$email   = isset( $_POST['ns_email'] ) ? sanitize_email( (string) wp_unslash( $_POST['ns_email'] ) ) : '';
		$org     = isset( $_POST['ns_org'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['ns_org'] ) ) : '';
		$service = isset( $_POST['ns_service'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['ns_service'] ) ) : '';
		$budget  = isset( $_POST['ns_timeline'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['ns_timeline'] ) ) : '';
		$message = isset( $_POST['ns_message'] ) ? sanitize_textarea_field( (string) wp_unslash( $_POST['ns_message'] ) ) : '';

		if ( '' === $name || '' === $message || ! is_email( $email ) ) {
			wp_safe_redirect( add_query_arg( 'contact_status', 'invalid', $redirect_back ) );
			exit;
		}

		$info    = neora_child_get_contact_info();
		$to      = is_email( (string) ( $info['email'] ?? '' ) ) ? (string) $info['email'] : (string) get_option( 'admin_email' );
		$site    = (string) get_bloginfo( 'name', 'display' );
		$subject = sprintf(
			/* translators: 1: site name, 2: sender name. */
			__( '[%1$s] Studio Inquiry from %2$s', 'neora-studio' ),
			$site,
			$name
		);
		$body    = implode(
			"\n",
			[
				__( 'Name:', 'neora-studio' ) . ' ' . $name,
				__( 'Email:', 'neora-studio' ) . ' ' . $email,
				__( 'Organization:', 'neora-studio' ) . ' ' . ( '' !== $org ? $org : '—' ),
				__( 'Focus:', 'neora-studio' ) . ' ' . ( '' !== $service ? $service : '—' ),
				__( 'Timeline:', 'neora-studio' ) . ' ' . ( '' !== $budget ? $budget : '—' ),
				'',
				__( 'Message:', 'neora-studio' ),
				$message,
			]
		);
		$headers = [ 'Reply-To: ' . $name . ' <' . $email . '>' ];

		$submission = [
			'name'     => $name,
			'email'    => $email,
			'org'      => $org,
			'service'  => $service,
			'timeline' => $budget,
			'message'  => $message,
		];

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_child_contact_submitted', $submission );
		}

		$sent = function_exists( 'wp_mail' ) ? (bool) wp_mail( $to, $subject, $body, $headers ) : false;
		wp_safe_redirect( add_query_arg( 'contact_status', $sent ? 'sent' : 'mail_notice', $redirect_back ) );
		exit;
	}
}

if ( ! function_exists( 'neora_child_register_customizer' ) ) {
	/**
	 * Expose Contact Information fields in Appearance -> Customize.
	 */
	function neora_child_register_customizer( object $wp_customize ): void {
		if ( ! method_exists( $wp_customize, 'add_section' ) || ! method_exists( $wp_customize, 'add_setting' ) ) {
			return;
		}

		$wp_customize->add_section(
			'neora_studio_contact',
			[
				'title'       => __( 'Neora Studio — Contact Details', 'neora-studio' ),
				'description' => __( 'Editable contact information displayed on the Studio Contact template.', 'neora-studio' ),
				'priority'    => 160,
			]
		);

		$fields = [
			'neora_studio_contact_email'    => [ 'label' => __( 'Studio Email', 'neora-studio' ), 'default' => '', 'sanitize' => 'sanitize_email' ],
			'neora_studio_contact_phone'    => [ 'label' => __( 'Phone (optional)', 'neora-studio' ), 'default' => '', 'sanitize' => 'sanitize_text_field' ],
			'neora_studio_contact_location' => [ 'label' => __( 'Location', 'neora-studio' ), 'default' => __( 'Tehran · Working Worldwide', 'neora-studio' ), 'sanitize' => 'sanitize_text_field' ],
			'neora_studio_contact_hours'    => [ 'label' => __( 'Studio Hours', 'neora-studio' ), 'default' => __( 'Sunday – Thursday, 10:00 – 18:00 IRST', 'neora-studio' ), 'sanitize' => 'sanitize_text_field' ],
			'neora_studio_contact_response' => [ 'label' => __( 'Response Promise', 'neora-studio' ), 'default' => __( 'We reply to every inquiry within two business days.', 'neora-studio' ), 'sanitize' => 'sanitize_text_field' ],
			'neora_studio_social_instagram' => [ 'label' => __( 'Instagram URL', 'neora-studio' ), 'default' => '', 'sanitize' => 'esc_url_raw' ],
			'neora_studio_social_linkedin'  => [ 'label' => __( 'LinkedIn URL', 'neora-studio' ), 'default' => '', 'sanitize' => 'esc_url_raw' ],
			'neora_studio_social_behance'   => [ 'label' => __( 'Behance URL', 'neora-studio' ), 'default' => '', 'sanitize' => 'esc_url_raw' ],
			'neora_studio_social_github'    => [ 'label' => __( 'GitHub URL', 'neora-studio' ), 'default' => '', 'sanitize' => 'esc_url_raw' ],
		];

		foreach ( $fields as $id => $cfg ) {
			$wp_customize->add_setting(
				$id,
				[
					'default'           => $cfg['default'],
					'sanitize_callback' => $cfg['sanitize'],
				]
			);
			$wp_customize->add_control(
				$id,
				[
					'label'   => $cfg['label'],
					'section' => 'neora_studio_contact',
					'type'    => 'text',
				]
			);
		}
	}
}

if ( ! function_exists( 'neora_child_register_project_metabox' ) ) {
	/**
	 * Add Case Study detail fields for Portfolio CPT and Pages (context='normal').
	 */
	function neora_child_register_project_metabox(): void {
		if ( ! function_exists( 'add_meta_box' ) ) {
			return;
		}
		foreach ( [ 'neora_portfolio', 'page', 'neora_project', 'portfolio', 'project' ] as $screen ) {
			add_meta_box(
				'neora_studio_project_details',
				__( 'Neora Studio — Case Study Metadata', 'neora-studio' ),
				'neora_child_render_project_metabox',
				$screen,
				'normal',
				'default'
			);
		}
	}
}

if ( ! function_exists( 'neora_child_render_project_metabox' ) ) {
	/**
	 * Render case study fields inside the WordPress editor.
	 */
	function neora_child_render_project_metabox( object $post ): void {
		$post_id = isset( $post->ID ) ? (int) $post->ID : 0;
		wp_nonce_field( 'neora_child_save_project_meta', '_ns_project_meta_nonce' );
		$fields = [
			'_ns_project_scope'        => [ 'label' => __( 'Scope (e.g. Brand Identity · Web Experience)', 'neora-studio' ), 'type' => 'text' ],
			'_ns_project_sector'       => [ 'label' => __( 'Discipline / Category Label', 'neora-studio' ), 'type' => 'text' ],
			'_ns_project_challenge'    => [ 'label' => __( 'Challenges & Context', 'neora-studio' ), 'type' => 'textarea' ],
			'_ns_project_objectives'   => [ 'label' => __( 'Project Objectives (one per line)', 'neora-studio' ), 'type' => 'textarea' ],
			'_ns_project_solution'     => [ 'label' => __( 'Strategy, Implementation & Solution', 'neora-studio' ), 'type' => 'textarea' ],
			'_ns_project_outcomes'     => [ 'label' => __( 'Verified Outcomes (one per line, optional)', 'neora-studio' ), 'type' => 'textarea' ],
			'_ns_project_deliverables' => [ 'label' => __( 'Deliverables (one per line)', 'neora-studio' ), 'type' => 'textarea' ],
			'_ns_project_gallery'      => [ 'label' => __( 'Gallery Media Attachment IDs (comma-separated)', 'neora-studio' ), 'type' => 'text' ],
			'_ns_project_services'     => [ 'label' => __( 'Related Service Post IDs (comma-separated)', 'neora-studio' ), 'type' => 'text' ],
			'_ns_project_client'       => [ 'label' => __( 'Client / Partner (Pages fallback when not using Portfolio CPT)', 'neora-studio' ), 'type' => 'text' ],
			'_ns_project_year'         => [ 'label' => __( 'Year (Pages fallback)', 'neora-studio' ), 'type' => 'text' ],
			'_ns_project_live_url'     => [ 'label' => __( 'Live URL (Pages fallback)', 'neora-studio' ), 'type' => 'url' ],
		];
		echo '<p class="description">' . esc_html__( 'Extends Portfolio items and Project Details pages with structured case-study sections. Leave empty to omit unsupported sections.', 'neora-studio' ) . '</p>';
		foreach ( $fields as $key => $cfg ) {
			$val = (string) get_post_meta( $post_id, $key, true );
			echo '<p><label for="' . esc_attr( $key ) . '"><strong>' . esc_html( $cfg['label'] ) . '</strong></label><br>';
			if ( 'textarea' === $cfg['type'] ) {
				echo '<textarea id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" rows="3" class="widefat">' . esc_textarea( $val ) . '</textarea>';
			} else {
				echo '<input type="text" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $val ) . '" class="widefat" />';
			}
			echo '</p>';
		}
	}
}

if ( ! function_exists( 'neora_child_save_project_metabox' ) ) {
	/**
	 * Save optional case study fields cleanly.
	 */
	function neora_child_save_project_metabox( int $post_id ): void {
		$nonce = isset( $_POST['_ns_project_meta_nonce'] ) ? (string) wp_unslash( $_POST['_ns_project_meta_nonce'] ) : '';
		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, 'neora_child_save_project_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$text_keys = [ '_ns_project_client', '_ns_project_year', '_ns_project_scope', '_ns_project_sector', '_ns_project_gallery', '_ns_project_services' ];
		foreach ( $text_keys as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				update_post_meta( $post_id, $key, sanitize_text_field( (string) wp_unslash( $_POST[ $key ] ) ) );
			}
		}
		if ( isset( $_POST['_ns_project_live_url'] ) ) {
			update_post_meta( $post_id, '_ns_project_live_url', esc_url_raw( (string) wp_unslash( $_POST['_ns_project_live_url'] ) ) );
		}
		$area_keys = [ '_ns_project_challenge', '_ns_project_objectives', '_ns_project_solution', '_ns_project_outcomes', '_ns_project_deliverables' ];
		foreach ( $area_keys as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				update_post_meta( $post_id, $key, sanitize_textarea_field( (string) wp_unslash( $_POST[ $key ] ) ) );
			}
		}
	}
}

if ( ! function_exists( 'neora_child_register_service_metabox' ) ) {
	/**
	 * Add structured Service overview, objectives, benefits, deliverables, and stages metabox (context='normal').
	 */
	function neora_child_register_service_metabox(): void {
		if ( ! function_exists( 'add_meta_box' ) ) {
			return;
		}
		add_meta_box(
			'neora_studio_service_content',
			__( 'Neora Studio — Service Detail Structure', 'neora-studio' ),
			'neora_child_render_service_metabox',
			'service',
			'normal',
			'default'
		);
	}
}

if ( ! function_exists( 'neora_child_render_service_metabox' ) ) {
	/**
	 * Render service structure fields inside the WordPress editor.
	 */
	function neora_child_render_service_metabox( object $post ): void {
		$post_id = isset( $post->ID ) ? (int) $post->ID : 0;
		wp_nonce_field( 'neora_child_save_service_meta', '_ns_service_meta_nonce' );
		$fields = [
			'_ns_service_summary'          => [ 'label' => __( 'Short Card Summary (falls back to Excerpt)', 'neora-studio' ), 'type' => 'textarea' ],
			'_ns_service_timeline'         => [ 'label' => __( 'Typical Engagement Window (optional, e.g. 4–6 Weeks)', 'neora-studio' ), 'type' => 'text' ],
			'_ns_service_objectives'       => [ 'label' => __( 'Objectives (one per line)', 'neora-studio' ), 'type' => 'textarea' ],
			'_ns_service_benefits'         => [ 'label' => __( 'Key Benefits (one per line)', 'neora-studio' ), 'type' => 'textarea' ],
			'_ns_service_deliverables'     => [ 'label' => __( 'Deliverables (one per line; first 4 appear on card)', 'neora-studio' ), 'type' => 'textarea' ],
			'_ns_service_stages'           => [ 'label' => __( 'Implementation Stages (one per line: "Stage Title | Short description")', 'neora-studio' ), 'type' => 'textarea' ],
			'_ns_service_gallery'          => [ 'label' => __( 'Visual Gallery Attachment IDs (comma-separated)', 'neora-studio' ), 'type' => 'text' ],
			'_ns_service_related_projects' => [ 'label' => __( 'Related Portfolio Post IDs (comma-separated)', 'neora-studio' ), 'type' => 'text' ],
		];
		echo '<p class="description">' . esc_html__( 'Populate structured Service page sections alongside Core Service Code, Price, and Card Cover Image.', 'neora-studio' ) . '</p>';
		foreach ( $fields as $key => $cfg ) {
			$val = (string) get_post_meta( $post_id, $key, true );
			echo '<p><label for="' . esc_attr( $key ) . '"><strong>' . esc_html( $cfg['label'] ) . '</strong></label><br>';
			if ( 'textarea' === $cfg['type'] ) {
				echo '<textarea id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" rows="3" class="widefat">' . esc_textarea( $val ) . '</textarea>';
			} else {
				echo '<input type="text" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $val ) . '" class="widefat" />';
			}
			echo '</p>';
		}
	}
}

if ( ! function_exists( 'neora_child_save_service_metabox' ) ) {
	/**
	 * Save structured service metadata cleanly.
	 */
	function neora_child_save_service_metabox( int $post_id ): void {
		$nonce = isset( $_POST['_ns_service_meta_nonce'] ) ? (string) wp_unslash( $_POST['_ns_service_meta_nonce'] ) : '';
		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, 'neora_child_save_service_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$text_keys = [ '_ns_service_timeline', '_ns_service_gallery', '_ns_service_related_projects' ];
		foreach ( $text_keys as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				update_post_meta( $post_id, $key, sanitize_text_field( (string) wp_unslash( $_POST[ $key ] ) ) );
			}
		}
		$area_keys = [ '_ns_service_summary', '_ns_service_objectives', '_ns_service_benefits', '_ns_service_deliverables', '_ns_service_stages' ];
		foreach ( $area_keys as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				update_post_meta( $post_id, $key, sanitize_textarea_field( (string) wp_unslash( $_POST[ $key ] ) ) );
			}
		}
	}
}

if ( ! function_exists( 'neora_child_register_polylang_strings' ) ) {
	/**
	 * Register dynamic child-theme strings in Polylang's Strings Translations table.
	 *
	 * @param array<string, mixed> $strings Existing Neora Core Polylang string map.
	 * @return array<string, mixed>
	 */
	function neora_child_register_polylang_strings( array $strings ): array {
		$info = neora_child_get_contact_info();
		foreach ( [ 'location', 'availability', 'response' ] as $field ) {
			if ( ! empty( $info[ $field ] ) && is_string( $info[ $field ] ) ) {
				$strings[ 'studio_contact_' . $field ] = [
					'value'     => $info[ $field ],
					'multiline' => false,
				];
			}
		}
		return $strings;
	}
}

if ( ! function_exists( 'neora_child_register_polylang_copy_metas' ) ) {
	/**
	 * Sync non-translatable structured child metadata across Polylang translations.
	 *
	 * @param array<int, string> $metas Existing meta keys.
	 * @return array<int, string>
	 */
	function neora_child_register_polylang_copy_metas( array $metas ): array {
		$child_metas = [
			'_ns_project_year',
			'_ns_project_live_url',
			'_ns_project_visual',
			'_ns_project_gallery',
			'_ns_project_services',
			'_ns_service_gallery',
			'_ns_service_related_projects',
		];
		return array_values( array_unique( array_merge( $metas, $child_metas ) ) );
	}
}

if ( ! function_exists( 'neora_child_filter_seo_organization' ) ) {
	/**
	 * Enrich Schema.org Organization node with editable Neora Studio contact details.
	 *
	 * @param array<string, mixed> $org Existing Organization node.
	 * @return array<string, mixed>
	 */
	function neora_child_filter_seo_organization( array $org ): array {
		$info = neora_child_get_contact_info();
		if ( ! empty( $info['email'] ) && is_string( $info['email'] ) && function_exists( 'is_email' ) && is_email( $info['email'] ) ) {
			$org['email'] = 'mailto:' . $info['email'];
		}
		if ( ! empty( $info['phone'] ) && is_string( $info['phone'] ) ) {
			$org['telephone'] = $info['phone'];
		}
		if ( ! empty( $info['location'] ) && is_string( $info['location'] ) ) {
			$org['areaServed'] = $info['location'];
		}
		if ( ! empty( $info['socials'] ) && is_array( $info['socials'] ) ) {
			$same_as = array_values(
				array_filter(
					array_map( 'strval', $info['socials'] ),
					static fn( string $u ): bool => '' !== trim( $u )
				)
			);
			if ( ! empty( $same_as ) ) {
				$org['sameAs'] = $same_as;
			}
		}
		return $org;
	}
}

if ( ! function_exists( 'neora_child_filter_seo_image' ) ) {
	/**
	 * Supply CoverImageHelper social/OG image dimensions for Service & Portfolio detail pages.
	 *
	 * @param array{url: string, width: int, height: int, alt: string} $image Existing SEO image data.
	 * @return array{url: string, width: int, height: int, alt: string}
	 */
	function neora_child_filter_seo_image( array $image ): array {
		if ( ! function_exists( 'is_singular' ) || ! is_singular() || ! function_exists( 'get_queried_object_id' ) ) {
			return $image;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return $image;
		}

		$post_type = function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '';
		if ( ! in_array( $post_type, [ 'service', 'neora_portfolio' ], true ) ) {
			return $image;
		}

		$cover = neora_child_get_post_cover_data( $post_id, $post_type, 'large' );
		if ( $cover['cover_id'] > 0 && function_exists( 'wp_get_attachment_image_src' ) ) {
			$src = wp_get_attachment_image_src( $cover['cover_id'], 'large' );
			if ( is_array( $src ) && ! empty( $src[0] ) ) {
				$alt = function_exists( 'get_post_meta' ) ? trim( (string) get_post_meta( $cover['cover_id'], '_wp_attachment_image_alt', true ) ) : '';
				if ( '' === $alt && function_exists( 'get_the_title' ) ) {
					$alt = trim( (string) get_the_title( $post_id ) );
				}
				return [
					'url'    => (string) $src[0],
					'width'  => (int) ( $src[1] ?? 0 ),
					'height' => (int) ( $src[2] ?? 0 ),
					'alt'    => $alt,
				];
			}
		} elseif ( '' !== $cover['image_url'] ) {
			$image['url'] = $cover['image_url'];
			if ( '' === $image['alt'] && function_exists( 'get_the_title' ) ) {
				$image['alt'] = trim( (string) get_the_title( $post_id ) );
			}
		}

		return $image;
	}
}

if ( ! function_exists( 'neora_child_filter_seo_canonical_url' ) ) {
	/**
	 * Preserve active ?study= query parameter on concept-study project template canonicals.
	 */
	function neora_child_filter_seo_canonical_url( string $url ): string {
		if ( '' === $url || ! function_exists( 'is_page_template' ) || ! is_page_template( 'page-templates/template-neora-project.php' ) ) {
			return $url;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_study = isset( $_GET['study'] ) && is_scalar( $_GET['study'] ) ? sanitize_key( (string) wp_unslash( $_GET['study'] ) ) : '';
		if ( '' === $raw_study ) {
			return $url;
		}
		$studies = neora_child_get_studio_studies();
		if ( isset( $studies[ $raw_study ] ) && function_exists( 'add_query_arg' ) ) {
			return (string) add_query_arg( 'study', $raw_study, $url );
		}
		return $url;
	}
}

if ( ! function_exists( 'neora_child_filter_seo_description' ) ) {
	/**
	 * Populate SEO meta description from Service summary or Portfolio case-study subtitle when empty.
	 */
	function neora_child_filter_seo_description( string $description ): string {
		if ( '' !== trim( $description ) || ! function_exists( 'is_singular' ) || ! is_singular() ) {
			return $description;
		}
		$post_id = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
		if ( $post_id <= 0 ) {
			return $description;
		}

		$post_type = function_exists( 'get_post_type' ) ? (string) get_post_type( $post_id ) : '';
		if ( 'service' === $post_type ) {
			$srv = neora_child_get_service_context( $post_id );
			if ( ! empty( $srv['summary'] ) ) {
				return (string) $srv['summary'];
			}
		} elseif ( 'neora_portfolio' === $post_type || ( function_exists( 'is_page_template' ) && is_page_template( 'page-templates/template-neora-project.php' ) ) ) {
			$proj = neora_child_get_project_context( $post_id );
			if ( ! empty( $proj['subtitle'] ) ) {
				return (string) $proj['subtitle'];
			}
		}

		return $description;
	}
}

if ( ! function_exists( 'neora_child_filter_seo_breadcrumbs' ) ) {
	/**
	 * Ensure Service, Portfolio, and taxonomy archives expose accurate BreadcrumbList trails.
	 *
	 * @param array<int, array{name: string, url: string}> $crumbs Existing crumbs.
	 * @return array<int, array{name: string, url: string}>
	 */
	function neora_child_filter_seo_breadcrumbs( array $crumbs ): array {
		if ( empty( $crumbs ) || ! function_exists( 'is_singular' ) ) {
			return $crumbs;
		}
		$home_crumb = $crumbs[0];

		if ( function_exists( 'is_tax' ) && is_tax( 'service_category' ) && function_exists( 'single_term_title' ) ) {
			$term_title = trim( (string) single_term_title( '', false ) );
			if ( '' !== $term_title ) {
				return [
					$home_crumb,
					[
						'name' => __( 'Services', 'neora-studio' ),
						'url'  => neora_child_get_services_archive_url(),
					],
					[
						'name' => $term_title,
						'url'  => neora_child_get_services_archive_url(),
					],
				];
			}
		}

		if ( function_exists( 'is_tax' ) && is_tax( 'portfolio_category' ) && function_exists( 'single_term_title' ) ) {
			$term_title = trim( (string) single_term_title( '', false ) );
			if ( '' !== $term_title ) {
				return [
					$home_crumb,
					[
						'name' => __( 'Portfolio', 'neora-studio' ),
						'url'  => neora_child_get_portfolio_archive_url(),
					],
					[
						'name' => $term_title,
						'url'  => neora_child_get_portfolio_archive_url(),
					],
				];
			}
		}

		if ( is_singular( 'service' ) ) {
			$post_id = (int) get_queried_object_id();
			return [
				$home_crumb,
				[
					'name' => __( 'Services', 'neora-studio' ),
					'url'  => neora_child_get_services_archive_url(),
				],
				[
					'name' => (string) get_the_title( $post_id ),
					'url'  => (string) get_permalink( $post_id ),
				],
			];
		}

		if ( is_singular( 'neora_portfolio' ) || ( function_exists( 'is_page_template' ) && is_page_template( 'page-templates/template-neora-project.php' ) ) ) {
			$post_id = (int) get_queried_object_id();
			$proj    = neora_child_get_project_context( $post_id );
			$url     = neora_child_filter_seo_canonical_url( $post_id > 0 ? (string) get_permalink( $post_id ) : neora_child_get_portfolio_archive_url() );
			return [
				$home_crumb,
				[
					'name' => __( 'Portfolio', 'neora-studio' ),
					'url'  => neora_child_get_portfolio_archive_url(),
				],
				[
					'name' => (string) ( $proj['title'] ?? get_the_title( $post_id ) ),
					'url'  => $url,
				],
			];
		}

		return $crumbs;
	}
}

if ( ! function_exists( 'neora_child_filter_seo_schema_entities' ) ) {
	/**
	 * Emit Service, CreativeWork, AboutPage, and ContactPage Schema.org nodes via parent SeoCompat.
	 *
	 * @param array<int, array<string, mixed>> $entities Existing schema entities.
	 * @param object                           $seo      Parent SeoCompat instance.
	 * @return array<int, array<string, mixed>>
	 */
	function neora_child_filter_seo_schema_entities( array $entities, object $seo ): array {
		if ( ! function_exists( 'is_singular' ) || ! is_singular() ) {
			return $entities;
		}

		$home_url = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
		if ( function_exists( 'pll_home_url' ) ) {
			$pll_home = (string) pll_home_url();
			if ( '' !== $pll_home ) {
				$home_url = $pll_home;
			}
		}

		$page_url = method_exists( $seo, 'get_canonical_url' ) ? (string) $seo->get_canonical_url() : $home_url;
		$org_ref  = [ '@id' => $home_url . '#organization' ];
		$post_id  = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;

		if ( is_singular( 'service' ) && $post_id > 0 ) {
			$srv  = neora_child_get_service_context( $post_id );
			$node = [
				'@type'       => 'Service',
				'@id'         => $page_url . '#service',
				'name'        => (string) ( $srv['title'] ?? '' ),
				'url'         => $page_url,
				'provider'    => $org_ref,
			];
			if ( ! empty( $srv['summary'] ) ) {
				$node['description'] = (string) $srv['summary'];
			}
			if ( ! empty( $srv['categories'][0]['name'] ) ) {
				$node['serviceType'] = (string) $srv['categories'][0]['name'];
			}
			if ( ! empty( $srv['image_url'] ) ) {
				$node['image'] = (string) $srv['image_url'];
			}
			if ( ! empty( $srv['deliverables'] ) && is_array( $srv['deliverables'] ) ) {
				$node['serviceOutput'] = implode( ', ', array_slice( array_map( 'strval', $srv['deliverables'] ), 0, 5 ) );
			}
			$entities[] = $node;
		} elseif ( is_singular( 'neora_portfolio' ) || ( function_exists( 'is_page_template' ) && is_page_template( 'page-templates/template-neora-project.php' ) ) ) {
			$proj = neora_child_get_project_context( $post_id );
			$node = [
				'@type'   => 'CreativeWork',
				'@id'     => $page_url . '#creativework',
				'name'    => (string) ( $proj['title'] ?? '' ),
				'url'     => $page_url,
				'creator' => $org_ref,
			];
			if ( ! empty( $proj['subtitle'] ) ) {
				$node['description'] = (string) $proj['subtitle'];
			}
			if ( ! empty( $proj['sector'] ) ) {
				$node['genre'] = (string) $proj['sector'];
			}
			if ( ! empty( $proj['year'] ) && preg_match( '/\d{4}/', (string) $proj['year'], $ym ) ) {
				$node['copyrightYear'] = $ym[0];
			}
			if ( ! empty( $proj['deliverables'] ) && is_array( $proj['deliverables'] ) ) {
				$node['keywords'] = implode( ', ', array_slice( array_map( 'strval', $proj['deliverables'] ), 0, 6 ) );
			}
			if ( ! empty( $proj['image_url'] ) ) {
				$node['image'] = (string) $proj['image_url'];
			}
			$entities[] = $node;
		} elseif ( function_exists( 'is_page_template' ) && is_page_template( 'page-templates/template-neora-about.php' ) ) {
			$entities[] = [
				'@type' => 'AboutPage',
				'@id'   => $page_url . '#aboutpage',
				'url'   => $page_url,
				'name'  => (string) get_the_title( $post_id ),
				'about' => $org_ref,
			];
		} elseif ( function_exists( 'is_page_template' ) && is_page_template( 'page-templates/template-neora-contact.php' ) ) {
			$entities[] = [
				'@type'      => 'ContactPage',
				'@id'        => $page_url . '#contactpage',
				'url'        => $page_url,
				'name'       => (string) get_the_title( $post_id ),
				'mainEntity' => $org_ref,
			];
		}

		return $entities;
	}
}

add_action( 'customize_register', 'neora_child_register_customizer', 10 );
add_action( 'add_meta_boxes', 'neora_child_register_project_metabox', 10 );
add_action( 'add_meta_boxes_service', 'neora_child_register_service_metabox', 10 );
add_action( 'save_post', 'neora_child_save_project_metabox', 10 );
add_action( 'save_post_service', 'neora_child_save_service_metabox', 10 );
add_action( 'admin_post_neora_child_contact', 'neora_child_handle_contact_submission' );
add_action( 'admin_post_nopriv_neora_child_contact', 'neora_child_handle_contact_submission' );
add_filter( 'neora_polylang_strings', 'neora_child_register_polylang_strings', 10 );
add_filter( 'neora_polylang_copy_metas', 'neora_child_register_polylang_copy_metas', 10 );
add_filter( 'neora_theme_seo_organization', 'neora_child_filter_seo_organization', 10 );
add_filter( 'neora_theme_seo_image', 'neora_child_filter_seo_image', 10 );
add_filter( 'neora_theme_seo_canonical_url', 'neora_child_filter_seo_canonical_url', 10 );
add_filter( 'neora_theme_fallback_meta_description', 'neora_child_filter_seo_description', 10 );
add_filter( 'neora_theme_seo_breadcrumbs', 'neora_child_filter_seo_breadcrumbs', 10 );
add_filter( 'neora_theme_seo_schema_entities', 'neora_child_filter_seo_schema_entities', 10, 2 );
