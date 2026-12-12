<?php
/**
 * Neora Theme — SEO Plugin Compatibility & Structured Metadata Layer.
 *
 * Prevents duplicate title, meta description, canonical, hreflang, OpenGraph,
 * and Schema.org markup when Yoast SEO, Rank Math, SEOPress, All in One SEO,
 * or The SEO Framework is active, while providing comprehensive, filterable SEO
 * tags and JSON-LD structured data when no dedicated SEO plugin is installed.
 *
 * @package NeoraTheme\Compat
 */

declare(strict_types=1);

namespace NeoraTheme\Compat;

final class SeoCompat {

	private LocaleContext $i18n;

	public function __construct( ?LocaleContext $i18n = null ) {
		$this->i18n = $i18n ?? new LocaleContext();
	}

	/**
	 * Detect whether a dedicated SEO plugin manages document metadata.
	 */
	public function has_seo_plugin(): bool {
		$detected = defined( 'WPSEO_VERSION' )
			|| defined( 'RANK_MATH_VERSION' )
			|| defined( 'SEOPRESS_VERSION' )
			|| defined( 'AIOSEO_VERSION' )
			|| defined( 'THE_SEO_FRAMEWORK_VERSION' );

		if ( function_exists( 'apply_filters' ) ) {
			$detected = (bool) apply_filters( 'neora_theme_has_seo_plugin', $detected );
		}

		return $detected;
	}

	/**
	 * Determine whether the theme should output a basic meta description fallback.
	 */
	public function should_emit_meta_description(): bool {
		$emit = ! $this->has_seo_plugin();

		if ( function_exists( 'apply_filters' ) ) {
			$emit = (bool) apply_filters( 'neora_theme_emit_meta_description', $emit );
		}

		return $emit;
	}

	/**
	 * Determine whether the theme should output canonical links.
	 */
	public function should_emit_canonical(): bool {
		$emit = ! $this->has_seo_plugin();

		if ( function_exists( 'apply_filters' ) ) {
			$emit = (bool) apply_filters( 'neora_theme_emit_canonical', $emit );
		}

		return $emit;
	}

	/**
	 * Determine whether the theme should output Open Graph and Twitter Card tags.
	 */
	public function should_emit_open_graph(): bool {
		$emit = ! $this->has_seo_plugin();

		if ( function_exists( 'apply_filters' ) ) {
			$emit = (bool) apply_filters( 'neora_theme_emit_open_graph', $emit );
		}

		return $emit;
	}

	/**
	 * Determine whether the theme should output hreflang alternate links.
	 *
	 * Automatically yields to Polylang's frontend link emitter when active to avoid duplicate tags.
	 */
	public function should_emit_hreflang(): bool {
		$emit = ! $this->has_seo_plugin();

		$polylang_emits_links = class_exists( 'PLL_Frontend_Links' ) && function_exists( 'PLL' ) && is_object( PLL() ) && ! empty( PLL()->links );
		if ( $polylang_emits_links ) {
			$emit = false;
		}

		if ( function_exists( 'apply_filters' ) ) {
			$force = (bool) apply_filters( 'neora_theme_force_hreflang', false );
			if ( $force && ! $this->has_seo_plugin() ) {
				$emit = true;
			}
			$emit = (bool) apply_filters( 'neora_theme_emit_hreflang', $emit );
		}

		return $emit;
	}

	/**
	 * Determine whether the theme should output Schema.org JSON-LD structured data.
	 */
	public function should_emit_schema(): bool {
		$emit = ! $this->has_seo_plugin();

		if ( function_exists( 'apply_filters' ) ) {
			$emit = (bool) apply_filters( 'neora_theme_emit_schema', $emit );
		}

		return $emit;
	}

	/**
	 * Remove WordPress core singular rel_canonical when SeoCompat manages canonicals uniformly.
	 */
	public function maybe_suppress_core_canonical(): void {
		if ( ! $this->should_emit_canonical() ) {
			return;
		}
		if ( function_exists( 'has_action' ) && function_exists( 'remove_action' ) && false !== has_action( 'wp_head', 'rel_canonical' ) ) {
			remove_action( 'wp_head', 'rel_canonical', 10 );
		}
	}

	/**
	 * Resolve fallback meta description text for singular posts, archives, or site front/home.
	 */
	public function get_fallback_meta_description(): string {
		if ( ! $this->should_emit_meta_description() ) {
			return '';
		}

		$description = '';
		if ( function_exists( 'is_singular' ) && is_singular() && function_exists( 'get_queried_object' ) ) {
			$post = get_queried_object();
			if ( is_object( $post ) && ! empty( $post->post_excerpt ) ) {
				$description = (string) $post->post_excerpt;
			} elseif ( is_object( $post ) && ! empty( $post->post_content ) ) {
				$raw         = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( (string) $post->post_content ) : strip_tags( (string) $post->post_content );
				$description = function_exists( 'wp_trim_words' ) ? wp_trim_words( $raw, 28, '...' ) : substr( trim( $raw ), 0, 160 );
			}
		} elseif ( function_exists( 'is_archive' ) && is_archive() && function_exists( 'get_the_archive_description' ) ) {
			$raw_arch = (string) get_the_archive_description();
			$stripped = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $raw_arch ) : strip_tags( $raw_arch );
			if ( '' !== trim( $stripped ) ) {
				$description = function_exists( 'wp_trim_words' ) ? wp_trim_words( $stripped, 28, '...' ) : substr( trim( $stripped ), 0, 160 );
			}
		}

		if ( '' === trim( $description ) && function_exists( 'get_bloginfo' ) ) {
			$description = (string) get_bloginfo( 'description', 'display' );
		}

		$description = trim( preg_replace( '/\s+/', ' ', $description ) ?? '' );

		if ( function_exists( 'apply_filters' ) ) {
			$description = (string) apply_filters( 'neora_theme_fallback_meta_description', $description );
		}

		return trim( $description );
	}

	/**
	 * Resolve canonical URL for the current WordPress query context.
	 */
	public function get_canonical_url(): string {
		if ( ! $this->should_emit_canonical() ) {
			return '';
		}

		if ( ( function_exists( 'is_404' ) && is_404() ) || ( function_exists( 'is_search' ) && is_search() ) ) {
			$filtered = function_exists( 'apply_filters' ) ? (string) apply_filters( 'neora_theme_seo_canonical_url', '' ) : '';
			return trim( $filtered );
		}

		$url = '';

		if ( function_exists( 'is_front_page' ) && is_front_page() ) {
			if ( function_exists( 'pll_home_url' ) ) {
				$url = (string) pll_home_url();
			} elseif ( function_exists( 'home_url' ) ) {
				$url = (string) home_url( '/' );
			}
		} elseif ( function_exists( 'is_singular' ) && is_singular() ) {
			if ( function_exists( 'wp_get_canonical_url' ) ) {
				$canon = wp_get_canonical_url();
				if ( is_string( $canon ) ) {
					$url = $canon;
				}
			}
			if ( '' === $url && function_exists( 'get_permalink' ) ) {
				$perma = get_permalink();
				if ( is_string( $perma ) ) {
					$url = $perma;
				}
			}
		} elseif ( function_exists( 'is_home' ) && is_home() ) {
			$posts_page = function_exists( 'get_option' ) ? (int) get_option( 'page_for_posts' ) : 0;
			if ( $posts_page > 0 && function_exists( 'get_permalink' ) ) {
				$url = (string) get_permalink( $posts_page );
			} elseif ( function_exists( 'home_url' ) ) {
				$url = (string) home_url( '/' );
			}
		} elseif ( function_exists( 'is_post_type_archive' ) && is_post_type_archive() && function_exists( 'get_post_type_archive_link' ) ) {
			$pt = function_exists( 'get_query_var' ) ? get_query_var( 'post_type' ) : '';
			if ( is_array( $pt ) ) {
				$pt = reset( $pt );
			}
			if ( is_string( $pt ) && '' !== $pt ) {
				$link = get_post_type_archive_link( $pt );
				if ( is_string( $link ) ) {
					$url = $link;
				}
			}
		} elseif ( ( ( function_exists( 'is_tax' ) && is_tax() ) || ( function_exists( 'is_category' ) && is_category() ) || ( function_exists( 'is_tag' ) && is_tag() ) ) && function_exists( 'get_queried_object' ) && function_exists( 'get_term_link' ) ) {
			$term = get_queried_object();
			if ( is_object( $term ) ) {
				$link = get_term_link( $term );
				if ( is_string( $link ) ) {
					$url = $link;
				}
			}
		} elseif ( function_exists( 'is_author' ) && is_author() && function_exists( 'get_queried_object_id' ) && function_exists( 'get_author_posts_url' ) ) {
			$author_id = (int) get_queried_object_id();
			if ( $author_id > 0 ) {
				$url = (string) get_author_posts_url( $author_id );
			}
		}

		$paged = function_exists( 'get_query_var' ) ? (int) get_query_var( 'paged' ) : 0;
		if ( $paged > 1 && function_exists( 'get_pagenum_link' ) && ! ( function_exists( 'is_singular' ) && is_singular() ) ) {
			$paged_url = (string) get_pagenum_link( $paged );
			if ( '' !== $paged_url ) {
				$url = $paged_url;
			}
		}

		if ( '' === $url && function_exists( 'home_url' ) ) {
			$url = (string) home_url( '/' );
		}

		if ( function_exists( 'apply_filters' ) ) {
			$url = (string) apply_filters( 'neora_theme_seo_canonical_url', $url );
		}

		return trim( $url );
	}

	/**
	 * Resolve normalized hreflang alternate entries via Polylang or filters.
	 *
	 * @return array<int, array{hreflang: string, href: string}>
	 */
	public function get_hreflang_links(): array {
		$links        = [];
		$default_href = '';
		$default_slug = function_exists( 'pll_default_language' ) ? (string) pll_default_language( 'slug' ) : '';

		if ( function_exists( 'pll_the_languages' ) ) {
			$langs = pll_the_languages(
				[
					'raw'           => 1,
					'hide_if_empty' => 0,
				]
			);
			if ( is_array( $langs ) ) {
				foreach ( $langs as $item ) {
					if ( ! is_array( $item ) || empty( $item['url'] ) ) {
						continue;
					}
					$raw_loc = (string) ( $item['locale'] ?? $item['slug'] ?? '' );
					$tag     = $this->normalize_hreflang_tag( $raw_loc );
					if ( '' === $tag ) {
						continue;
					}
					$href    = (string) $item['url'];
					$links[] = [
						'hreflang' => $tag,
						'href'     => $href,
					];
					$slug    = (string) ( $item['slug'] ?? '' );
					if ( '' === $default_href && ( '' === $default_slug || $slug === $default_slug ) ) {
						$default_href = $href;
					}
				}
				if ( '' !== $default_href && count( $links ) > 1 ) {
					$links[] = [
						'hreflang' => 'x-default',
						'href'     => $default_href,
					];
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_seo_hreflang_links', $links );
			if ( is_array( $filtered ) ) {
				$links = $filtered;
			}
		}

		return array_values(
			array_filter(
				$links,
				static fn( $row ): bool => is_array( $row ) && ! empty( $row['hreflang'] ) && ! empty( $row['href'] )
			)
		);
	}

	/**
	 * Resolve clean document title for Open Graph and Schema markup.
	 */
	public function get_document_title(): string {
		$title = '';
		if ( function_exists( 'wp_get_document_title' ) ) {
			$title = trim( (string) wp_get_document_title() );
		}
		if ( '' === $title && function_exists( 'is_singular' ) && is_singular() && function_exists( 'single_post_title' ) ) {
			$title = trim( (string) single_post_title( '', false ) );
		}
		if ( '' === $title && function_exists( 'get_bloginfo' ) ) {
			$title = trim( (string) get_bloginfo( 'name', 'display' ) );
		}

		if ( function_exists( 'apply_filters' ) ) {
			$title = trim( (string) apply_filters( 'neora_theme_seo_title', $title ) );
		}

		return $title;
	}

	/**
	 * Resolve primary SEO / social share image dimensions and alt text.
	 *
	 * @return array{url: string, width: int, height: int, alt: string}
	 */
	public function get_featured_image_data(): array {
		$image = [
			'url'    => '',
			'width'  => 0,
			'height' => 0,
			'alt'    => '',
		];

		if ( function_exists( 'is_singular' ) && is_singular() && function_exists( 'get_queried_object_id' ) ) {
			$post_id = (int) get_queried_object_id();
			if ( $post_id > 0 && function_exists( 'get_post_thumbnail_id' ) ) {
				$thumb_id = (int) get_post_thumbnail_id( $post_id );
				if ( $thumb_id > 0 ) {
					$image = $this->resolve_attachment_image_data( $thumb_id, 'large' );
				}
			}
		}

		if ( '' === $image['url'] && function_exists( 'get_theme_mod' ) ) {
			$logo_id = (int) get_theme_mod( 'custom_logo', 0 );
			if ( $logo_id > 0 ) {
				$image = $this->resolve_attachment_image_data( $logo_id, 'full' );
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_seo_image', $image, $this );
			if ( is_array( $filtered ) ) {
				$image = [
					'url'    => (string) ( $filtered['url'] ?? '' ),
					'width'  => (int) ( $filtered['width'] ?? 0 ),
					'height' => (int) ( $filtered['height'] ?? 0 ),
					'alt'    => (string) ( $filtered['alt'] ?? '' ),
				];
			}
		}

		return $image;
	}

	/**
	 * Collect Open Graph and Twitter social card properties.
	 *
	 * @return array<string, mixed>
	 */
	public function get_open_graph_data(): array {
		if ( ! $this->should_emit_open_graph() ) {
			return [];
		}

		$title       = $this->get_document_title();
		$description = $this->get_fallback_meta_description();
		$url         = $this->get_canonical_url();
		$site_name   = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'name', 'display' ) ) : '';
		$locale      = $this->i18n->locale();
		$og_type     = ( function_exists( 'is_singular' ) && is_singular( 'post' ) ) ? 'article' : 'website';
		$image       = $this->get_featured_image_data();

		$alternates = [];
		if ( function_exists( 'pll_the_languages' ) ) {
			$langs = pll_the_languages( [ 'raw' => 1, 'hide_if_empty' => 0 ] );
			if ( is_array( $langs ) ) {
				foreach ( $langs as $lang_row ) {
					if ( is_array( $lang_row ) && empty( $lang_row['current_lang'] ) && ! empty( $lang_row['locale'] ) ) {
						$alternates[] = str_replace( '-', '_', (string) $lang_row['locale'] );
					}
				}
			}
		}

		$data = [
			'og:type'             => $og_type,
			'og:title'            => $title,
			'og:description'      => $description,
			'og:url'              => $url,
			'og:site_name'        => $site_name,
			'og:locale'           => str_replace( '-', '_', $locale ),
			'og:locale:alternate' => array_values( array_unique( $alternates ) ),
			'og:image'            => $image['url'],
			'og:image:width'      => $image['width'] > 0 ? (string) $image['width'] : '',
			'og:image:height'     => $image['height'] > 0 ? (string) $image['height'] : '',
			'og:image:alt'        => $image['alt'],
			'twitter:card'        => '' !== $image['url'] ? 'summary_large_image' : 'summary',
			'twitter:title'       => $title,
			'twitter:description' => $description,
			'twitter:image'       => $image['url'],
			'twitter:image:alt'   => $image['alt'],
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_seo_open_graph', $data, $this );
			if ( is_array( $filtered ) ) {
				$data = $filtered;
			}
		}

		return $data;
	}

	/**
	 * Build breadcrumb items for the active page/archive/singular view.
	 *
	 * @return array<int, array{name: string, url: string}>
	 */
	public function get_breadcrumbs(): array {
		$home_url = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
		if ( function_exists( 'pll_home_url' ) ) {
			$pll_home = (string) pll_home_url();
			if ( '' !== $pll_home ) {
				$home_url = $pll_home;
			}
		}

		$home_label = function_exists( '__' ) ? __( 'Home', 'neora-theme' ) : 'Home';
		$items      = [
			[
				'name' => $home_label,
				'url'  => $home_url,
			],
		];

		if ( function_exists( 'is_front_page' ) && is_front_page() ) {
			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( 'neora_theme_seo_breadcrumbs', $items, $this );
				if ( is_array( $filtered ) ) {
					$items = $filtered;
				}
			}
			return $items;
		}

		$current_url = $this->get_canonical_url();
		if ( '' === $current_url ) {
			$current_url = $home_url;
		}

		if ( function_exists( 'is_singular' ) && is_singular() && function_exists( 'get_queried_object' ) ) {
			$post      = get_queried_object();
			$post_type = is_object( $post ) && ! empty( $post->post_type ) ? (string) $post->post_type : 'post';

			if ( ! in_array( $post_type, [ 'page', 'post' ], true ) && function_exists( 'get_post_type_object' ) && function_exists( 'get_post_type_archive_link' ) ) {
				$pto          = get_post_type_object( $post_type );
				$archive_link = get_post_type_archive_link( $post_type );
				if ( is_object( $pto ) && is_string( $archive_link ) && '' !== $archive_link ) {
					$items[] = [
						'name' => (string) ( $pto->labels->name ?? $post_type ),
						'url'  => $archive_link,
					];
				}
			} elseif ( 'post' === $post_type && function_exists( 'get_option' ) ) {
				$posts_page = (int) get_option( 'page_for_posts' );
				if ( $posts_page > 0 && function_exists( 'get_permalink' ) && function_exists( 'get_the_title' ) ) {
					$items[] = [
						'name' => (string) get_the_title( $posts_page ),
						'url'  => (string) get_permalink( $posts_page ),
					];
				}
			}

			$items[] = [
				'name' => is_object( $post ) && ! empty( $post->post_title ) ? (string) $post->post_title : $this->get_document_title(),
				'url'  => $current_url,
			];
		} elseif ( function_exists( 'is_post_type_archive' ) && is_post_type_archive() && function_exists( 'post_type_archive_title' ) ) {
			$items[] = [
				'name' => trim( (string) post_type_archive_title( '', false ) ),
				'url'  => $current_url,
			];
		} elseif ( ( ( function_exists( 'is_tax' ) && is_tax() ) || ( function_exists( 'is_category' ) && is_category() ) || ( function_exists( 'is_tag' ) && is_tag() ) ) && function_exists( 'single_term_title' ) ) {
			$items[] = [
				'name' => trim( (string) single_term_title( '', false ) ),
				'url'  => $current_url,
			];
		} elseif ( function_exists( 'is_home' ) && is_home() ) {
			$items[] = [
				'name' => function_exists( '__' ) ? __( 'Insights', 'neora-theme' ) : 'Insights',
				'url'  => $current_url,
			];
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_seo_breadcrumbs', $items, $this );
			if ( is_array( $filtered ) ) {
				$items = $filtered;
			}
		}

		return array_values(
			array_filter(
				$items,
				static fn( $row ): bool => is_array( $row ) && ! empty( $row['name'] ) && ! empty( $row['url'] )
			)
		);
	}

	/**
	 * Build Schema.org JSON-LD @graph payload for the current page.
	 *
	 * @return array<string, mixed>
	 */
	public function get_schema_graph(): array {
		if ( ! $this->should_emit_schema() ) {
			return [];
		}

		$home_url = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
		if ( function_exists( 'pll_home_url' ) ) {
			$pll_home = (string) pll_home_url();
			if ( '' !== $pll_home ) {
				$home_url = $pll_home;
			}
		}

		$site_name   = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'name', 'display' ) ) : 'Neora Studio';
		$site_desc   = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'description', 'display' ) ) : '';
		$lang_tag    = $this->normalize_hreflang_tag( $this->i18n->locale() );
		$page_url    = $this->get_canonical_url();
		$page_url    = '' !== $page_url ? $page_url : $home_url;
		$title       = $this->get_document_title();
		$description = $this->get_fallback_meta_description();
		$image       = $this->get_featured_image_data();

		$org_id     = $home_url . '#organization';
		$website_id = $home_url . '#website';
		$webpage_id = $page_url . '#webpage';
		$crumb_id   = $page_url . '#breadcrumb';

		$organization = [
			'@type' => 'Organization',
			'@id'   => $org_id,
			'name'  => '' !== $site_name ? $site_name : 'Neora Studio',
			'url'   => $home_url,
		];
		if ( '' !== $site_desc ) {
			$organization['description'] = $site_desc;
		}
		if ( function_exists( 'get_theme_mod' ) ) {
			$logo_id = (int) get_theme_mod( 'custom_logo', 0 );
			if ( $logo_id > 0 ) {
				$logo_data = $this->resolve_attachment_image_data( $logo_id, 'full' );
				if ( '' !== $logo_data['url'] ) {
					$organization['logo'] = [
						'@type' => 'ImageObject',
						'url'   => $logo_data['url'],
					];
				}
			}
		}
		if ( function_exists( 'apply_filters' ) ) {
			$filtered_org = apply_filters( 'neora_theme_seo_organization', $organization, $this );
			if ( is_array( $filtered_org ) ) {
				$organization = $filtered_org;
			}
		}

		$website = [
			'@type'      => 'WebSite',
			'@id'        => $website_id,
			'url'        => $home_url,
			'name'       => $organization['name'],
			'inLanguage' => $lang_tag,
			'publisher'  => [ '@id' => $org_id ],
		];

		$is_archive_page = ( function_exists( 'is_archive' ) && is_archive() ) || ( function_exists( 'is_home' ) && is_home() );
		$webpage         = [
			'@type'      => $is_archive_page ? 'CollectionPage' : 'WebPage',
			'@id'        => $webpage_id,
			'url'        => $page_url,
			'name'       => '' !== $title ? $title : $organization['name'],
			'inLanguage' => $lang_tag,
			'isPartOf'   => [ '@id' => $website_id ],
		];
		if ( '' !== $description ) {
			$webpage['description'] = $description;
		}
		if ( '' !== $image['url'] ) {
			$webpage['primaryImageOfPage'] = [
				'@type' => 'ImageObject',
				'url'   => $image['url'],
			];
		}

		$graph       = [ $organization, $website ];
		$breadcrumbs = $this->get_breadcrumbs();
		if ( count( $breadcrumbs ) > 1 ) {
			$webpage['breadcrumb'] = [ '@id' => $crumb_id ];
			$list_items            = [];
			foreach ( $breadcrumbs as $idx => $crumb ) {
				$list_items[] = [
					'@type'    => 'ListItem',
					'position' => $idx + 1,
					'name'     => $crumb['name'],
					'item'     => $crumb['url'],
				];
			}
			$graph[] = [
				'@type'           => 'BreadcrumbList',
				'@id'             => $crumb_id,
				'itemListElement' => $list_items,
			];
		}

		array_unshift( $graph, $webpage );

		$entities = [];
		if ( function_exists( 'is_singular' ) && is_singular( 'post' ) && function_exists( 'get_queried_object' ) ) {
			$post = get_queried_object();
			if ( is_object( $post ) ) {
				$article = [
					'@type'            => 'Article',
					'@id'              => $page_url . '#article',
					'headline'         => ! empty( $post->post_title ) ? (string) $post->post_title : $webpage['name'],
					'description'      => $description,
					'inLanguage'       => $lang_tag,
					'mainEntityOfPage' => [ '@id' => $webpage_id ],
					'publisher'        => [ '@id' => $org_id ],
				];
				if ( function_exists( 'get_the_date' ) ) {
					$article['datePublished'] = (string) get_the_date( 'c', (int) ( $post->ID ?? 0 ) );
				}
				if ( function_exists( 'get_the_modified_date' ) ) {
					$article['dateModified'] = (string) get_the_modified_date( 'c', (int) ( $post->ID ?? 0 ) );
				}
				if ( function_exists( 'get_the_author' ) ) {
					$author_name = trim( (string) get_the_author() );
					if ( '' !== $author_name ) {
						$article['author'] = [
							'@type' => 'Person',
							'name'  => $author_name,
						];
					}
				}
				if ( '' !== $image['url'] ) {
					$article['image'] = [ $image['url'] ];
				}
				$entities[] = $article;
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_entities = apply_filters( 'neora_theme_seo_schema_entities', $entities, $this );
			if ( is_array( $filtered_entities ) ) {
				$entities = $filtered_entities;
			}
		}

		foreach ( $entities as $entity ) {
			if ( is_array( $entity ) && ! empty( $entity['@type'] ) ) {
				$graph[] = $entity;
			}
		}

		$payload = [
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_payload = apply_filters( 'neora_theme_seo_schema_graph', $payload, $this );
			if ( is_array( $filtered_payload ) ) {
				$payload = $filtered_payload;
			}
		}

		return $payload;
	}

	/**
	 * Output a safe meta description tag when no SEO plugin is present.
	 */
	public function render_meta_description(): void {
		$description = $this->get_fallback_meta_description();
		if ( '' === $description ) {
			return;
		}

		echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
	}

	/**
	 * Output canonical <link> when no SEO plugin is active.
	 */
	public function render_canonical(): void {
		$url = $this->get_canonical_url();
		if ( '' === $url ) {
			return;
		}

		echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
	}

	/**
	 * Output hreflang alternate links when active and not already emitted by Polylang.
	 */
	public function render_hreflang_links(): void {
		if ( ! $this->should_emit_hreflang() ) {
			return;
		}

		foreach ( $this->get_hreflang_links() as $entry ) {
			echo '<link rel="alternate" hreflang="' . esc_attr( $entry['hreflang'] ) . '" href="' . esc_url( $entry['href'] ) . '" />' . "\n";
		}
	}

	/**
	 * Output Open Graph and Twitter social card meta tags when no SEO plugin is active.
	 */
	public function render_open_graph(): void {
		$data = $this->get_open_graph_data();
		if ( empty( $data ) ) {
			return;
		}

		$og_props = [
			'og:type',
			'og:title',
			'og:description',
			'og:url',
			'og:site_name',
			'og:locale',
			'og:image',
			'og:image:width',
			'og:image:height',
			'og:image:alt',
		];

		foreach ( $og_props as $prop ) {
			$val = isset( $data[ $prop ] ) ? trim( (string) $data[ $prop ] ) : '';
			if ( '' === $val ) {
				continue;
			}
			$escaped = ( 'og:url' === $prop || 'og:image' === $prop ) ? esc_url( $val ) : esc_attr( $val );
			echo '<meta property="' . esc_attr( $prop ) . '" content="' . $escaped . '" />' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}

		if ( ! empty( $data['og:locale:alternate'] ) && is_array( $data['og:locale:alternate'] ) ) {
			foreach ( $data['og:locale:alternate'] as $alt_loc ) {
				$alt_val = trim( (string) $alt_loc );
				if ( '' !== $alt_val ) {
					echo '<meta property="og:locale:alternate" content="' . esc_attr( $alt_val ) . '" />' . "\n";
				}
			}
		}

		foreach ( [ 'twitter:card', 'twitter:title', 'twitter:description', 'twitter:image', 'twitter:image:alt' ] as $name ) {
			$val = isset( $data[ $name ] ) ? trim( (string) $data[ $name ] ) : '';
			if ( '' === $val ) {
				continue;
			}
			$escaped = ( 'twitter:image' === $name ) ? esc_url( $val ) : esc_attr( $val );
			echo '<meta name="' . esc_attr( $name ) . '" content="' . $escaped . '" />' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}
	}

	/**
	 * Output structured Schema.org JSON-LD graph when no SEO plugin is active.
	 */
	public function render_schema_json_ld(): void {
		$payload = $this->get_schema_graph();
		if ( empty( $payload ) || empty( $payload['@graph'] ) ) {
			return;
		}

		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;
		$json  = function_exists( 'wp_json_encode' )
			? wp_json_encode( $payload, $flags )
			: json_encode( $payload, $flags );

		if ( ! is_string( $json ) || '' === $json ) {
			return;
		}

		echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Encoded safely with JSON_HEX_TAG|JSON_HEX_AMP.
	}

	/**
	 * Unified document head emitter hooked onto `wp_head`.
	 */
	public function render_document_head(): void {
		$this->render_meta_description();
		$this->render_canonical();
		$this->render_hreflang_links();
		$this->render_open_graph();
		$this->render_schema_json_ld();
	}

	private function normalize_hreflang_tag( string $raw_locale ): string {
		$clean = str_replace( '_', '-', trim( $raw_locale ) );
		$parts = explode( '-', $clean );
		if ( '' === $parts[0] ) {
			return '';
		}
		if ( ! empty( $parts[1] ) ) {
			return strtolower( $parts[0] ) . '-' . strtoupper( $parts[1] );
		}
		return strtolower( $parts[0] );
	}

	/**
	 * Resolve image URL, dimensions, and alt attribute from an attachment ID.
	 *
	 * @return array{url: string, width: int, height: int, alt: string}
	 */
	private function resolve_attachment_image_data( int $attachment_id, string $size = 'large' ): array {
		$result = [
			'url'    => '',
			'width'  => 0,
			'height' => 0,
			'alt'    => '',
		];
		if ( $attachment_id <= 0 ) {
			return $result;
		}

		if ( function_exists( 'wp_get_attachment_image_src' ) ) {
			$src = wp_get_attachment_image_src( $attachment_id, $size );
			if ( is_array( $src ) && ! empty( $src[0] ) ) {
				$result['url']    = (string) $src[0];
				$result['width']  = (int) ( $src[1] ?? 0 );
				$result['height'] = (int) ( $src[2] ?? 0 );
			}
		} elseif ( function_exists( 'wp_get_attachment_image_url' ) ) {
			$url = wp_get_attachment_image_url( $attachment_id, $size );
			if ( is_string( $url ) ) {
				$result['url'] = $url;
			}
		}

		if ( function_exists( 'get_post_meta' ) ) {
			$result['alt'] = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		}

		return $result;
	}
}
