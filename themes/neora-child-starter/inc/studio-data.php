<?php
/**
 * Neora Studio — WordPress-editable content helpers, contact handler, and metadata.
 *
 * Keeps page content editable via WordPress (page content, Customizer, posts,
 * project meta, and filters) while providing coherent studio defaults.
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
					'meta_key'   => '_wp_page_template',
					'meta_value' => $template_rel,
					'number'     => 1,
					'post_type'  => 'page',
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
			if ( function_exists( 'get_theme_mod' ) ) {
				$val = trim( (string) get_theme_mod( $key, $default ) );
				return '' !== $val ? $val : $default;
			}
			return $default;
		};

		$info = [
			'email'        => $mod( 'neora_studio_contact_email', $admin_email ),
			'phone'        => $mod( 'neora_studio_contact_phone', '' ),
			'location'     => $mod( 'neora_studio_contact_location', __( 'Tehran · Working Worldwide', 'neora-studio' ) ),
			'availability' => $mod( 'neora_studio_contact_hours', __( 'Sunday – Thursday, 10:00 – 18:00 IRST', 'neora-studio' ) ),
			'response'     => $mod( 'neora_studio_contact_response', __( 'We reply to every inquiry within two business days.', 'neora-studio' ) ),
			'socials'      => array_filter(
				[
					'Instagram' => $mod( 'neora_studio_social_instagram', '' ),
					'LinkedIn'  => $mod( 'neora_studio_social_linkedin', '' ),
					'Behance'   => $mod( 'neora_studio_social_behance', '' ),
					'GitHub'    => $mod( 'neora_studio_social_github', '' ),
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
	 * Collect portfolio items from WordPress (CPT or Project Details pages),
	 * falling back to Neora Studio directional studies when none are published yet.
	 *
	 * @return array{source: string, items: array<int, array<string, mixed>>}
	 */
	function neora_child_get_portfolio_items(): array {
		$items      = [];
		$source     = 'studies';
		$project_pt = '';

		if ( function_exists( 'post_type_exists' ) ) {
			foreach ( [ 'neora_project', 'portfolio', 'project' ] as $candidate_pt ) {
				if ( post_type_exists( $candidate_pt ) ) {
					$project_pt = $candidate_pt;
					break;
				}
			}
		}

		if ( '' !== $project_pt && class_exists( 'WP_Query' ) ) {
			$query = new WP_Query(
				[
					'post_type'      => $project_pt,
					'post_status'    => 'publish',
					'posts_per_page' => 24,
					'orderby'        => 'menu_order date',
					'order'          => 'ASC',
				]
			);
			if ( ! empty( $query->posts ) ) {
				$source = 'wp_cpt';
				$visuals = [ 'aurora', 'atelier', 'commerce' ];
				foreach ( $query->posts as $index => $post_obj ) {
					$post_id    = (int) $post_obj->ID;
					$terms      = function_exists( 'get_the_terms' ) ? get_the_terms( $post_id, 'category' ) : [];
					$cat_label  = __( 'Digital experience', 'neora-studio' );
					$filter_key = 'digital';
					if ( is_array( $terms ) && ! empty( $terms[0]->name ) ) {
						$cat_label  = (string) $terms[0]->name;
						$filter_key = sanitize_key( (string) $terms[0]->slug );
					}
					$meta_cat = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_ns_project_scope', true ) : '';
					if ( '' !== $meta_cat ) {
						$cat_label = $meta_cat;
					}
					$meta_visual = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_ns_project_visual', true ) : '';
					$visual      = in_array( $meta_visual, $visuals, true ) ? $meta_visual : $visuals[ $index % 3 ];
					$image_url   = function_exists( 'get_the_post_thumbnail_url' ) ? (string) get_the_post_thumbnail_url( $post_id, 'large' ) : '';

					$items[] = [
						'post_id'      => $post_id,
						'number'       => sprintf( '%02d', $index + 1 ),
						'title'        => (string) get_the_title( $post_id ),
						'category'     => $cat_label,
						'filter_key'   => $filter_key,
						'filter_label' => $cat_label,
						'visual'       => $visual,
						'image_url'    => $image_url,
						'summary'      => function_exists( 'get_the_excerpt' ) ? (string) get_the_excerpt( $post_id ) : '',
						'year'         => function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_ns_project_year', true ) : '',
						'href'         => (string) get_permalink( $post_id ),
					];
				}
				wp_reset_postdata();
			}
		}

		if ( empty( $items ) && function_exists( 'get_pages' ) ) {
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
				foreach ( $project_pages as $index => $page_obj ) {
					$page_id     = (int) $page_obj->ID;
					$scope       = (string) get_post_meta( $page_id, '_ns_project_scope', true );
					$sector      = (string) get_post_meta( $page_id, '_ns_project_sector', true );
					$filter_key  = '' !== $sector ? sanitize_key( $sector ) : 'digital';
					$filter_lbl  = '' !== $sector ? $sector : __( 'Case Study', 'neora-studio' );
					$meta_visual = (string) get_post_meta( $page_id, '_ns_project_visual', true );
					$visual      = in_array( $meta_visual, $visuals, true ) ? $meta_visual : $visuals[ $index % 3 ];
					$image_url   = function_exists( 'get_the_post_thumbnail_url' ) ? (string) get_the_post_thumbnail_url( $page_id, 'large' ) : '';

					$items[] = [
						'post_id'      => $page_id,
						'number'       => sprintf( '%02d', $index + 1 ),
						'title'        => (string) get_the_title( $page_id ),
						'category'     => '' !== $scope ? $scope : __( 'Case study · Digital & Brand', 'neora-studio' ),
						'filter_key'   => $filter_key,
						'filter_label' => $filter_lbl,
						'visual'       => $visual,
						'image_url'    => $image_url,
						'summary'      => function_exists( 'get_the_excerpt' ) ? (string) get_the_excerpt( $page_id ) : '',
						'year'         => (string) get_post_meta( $page_id, '_ns_project_year', true ),
						'href'         => (string) get_permalink( $page_id ),
					];
				}
			}
		}

		if ( empty( $items ) ) {
			$project_base = neora_child_get_page_url_by_template( 'page-templates/template-neora-project.php', '/project/' );
			foreach ( neora_child_get_studio_studies() as $study ) {
				$href = function_exists( 'add_query_arg' )
					? (string) add_query_arg( 'study', (string) $study['slug'], $project_base )
					: $project_base . '?study=' . rawurlencode( (string) $study['slug'] );

				$items[] = [
					'slug'         => $study['slug'],
					'number'       => $study['number'],
					'title'        => $study['title'],
					'category'     => $study['category'],
					'filter_key'   => $study['filter_key'],
					'filter_label' => $study['filter_label'],
					'visual'       => $study['visual'],
					'image_url'    => '',
					'summary'      => $study['summary'],
					'year'         => $study['year'],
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
	 * Build normalized data for the Project Details template from WordPress post meta
	 * or an optional `?study=` concept direction key.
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
				'mode'         => 'study',
				'slug'         => $study['slug'],
				'number'       => $study['number'],
				'title'        => $study['title'],
				'subtitle'     => $study['summary'],
				'client'       => $study['client'],
				'year'         => $study['year'],
				'scope'        => $study['scope'],
				'sector'       => $study['filter_label'],
				'visual'       => $study['visual'],
				'image_url'    => '',
				'challenge'    => $study['challenge'],
				'solution'     => $study['solution'],
				'deliverables' => $study['deliverables'],
				'live_url'     => '',
				'has_content'  => false,
			];
		}

		$title       = $post_id > 0 && function_exists( 'get_the_title' ) ? (string) get_the_title( $post_id ) : __( 'Selected Case Study', 'neora-studio' );
		$excerpt     = $post_id > 0 && function_exists( 'get_the_excerpt' ) ? trim( (string) get_the_excerpt( $post_id ) ) : '';
		$meta        = static function ( string $key, string $fallback = '' ) use ( $post_id ): string {
			if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
				return $fallback;
			}
			$val = trim( (string) get_post_meta( $post_id, $key, true ) );
			return '' !== $val ? $val : $fallback;
		};

		$raw_deliverables = $meta( '_ns_project_deliverables', '' );
		$deliverables     = '' !== $raw_deliverables
			? array_values( array_filter( array_map( 'trim', explode( "
", $raw_deliverables ) ) ) )
			: [
				__( 'Research & Creative Direction', 'neora-studio' ),
				__( 'Interface & Visual System', 'neora-studio' ),
				__( 'Front-End Engineering', 'neora-studio' ),
			];

		$visual = $meta( '_ns_project_visual', 'aurora' );
		if ( ! in_array( $visual, [ 'aurora', 'atelier', 'commerce' ], true ) ) {
			$visual = 'aurora';
		}

		$post_content = $post_id > 0 && function_exists( 'get_post_field' ) ? trim( (string) get_post_field( 'post_content', $post_id ) ) : '';

		return [
			'mode'         => 'post',
			'slug'         => '',
			'number'       => '01',
			'title'        => $title,
			'subtitle'     => '' !== $excerpt ? $excerpt : $meta( '_ns_project_summary', __( 'A tailored engagement bringing strategy, visual identity, and web engineering together.', 'neora-studio' ) ),
			'client'       => $meta( '_ns_project_client', __( 'Confidential Client', 'neora-studio' ) ),
			'year'         => $meta( '_ns_project_year', gmdate( 'Y' ) ),
			'scope'        => $meta( '_ns_project_scope', __( 'Strategy · Design · Development', 'neora-studio' ) ),
			'sector'       => $meta( '_ns_project_sector', __( 'Digital Experience', 'neora-studio' ) ),
			'visual'       => $visual,
			'image_url'    => $post_id > 0 && function_exists( 'get_the_post_thumbnail_url' ) ? (string) get_the_post_thumbnail_url( $post_id, 'full' ) : '',
			'challenge'    => $meta( '_ns_project_challenge', '' ),
			'solution'     => $meta( '_ns_project_solution', '' ),
			'deliverables' => $deliverables,
			'live_url'     => $meta( '_ns_project_live_url', '' ),
			'has_content'  => '' !== $post_content,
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

		$info     = neora_child_get_contact_info();
		$to       = is_email( (string) ( $info['email'] ?? '' ) ) ? (string) $info['email'] : (string) get_option( 'admin_email' );
		$site     = (string) get_bloginfo( 'name', 'display' );
		$subject  = sprintf( '[%s] Studio Inquiry from %s', $site, $name );
		$body     = implode(
			"
",
			[
				'Name: ' . $name,
				'Email: ' . $email,
				'Organization: ' . ( '' !== $org ? $org : '—' ),
				'Focus: ' . ( '' !== $service ? $service : '—' ),
				'Timeline: ' . ( '' !== $budget ? $budget : '—' ),
				'',
				'Message:',
				$message,
			]
		);
		$headers  = [ 'Reply-To: ' . $name . ' <' . $email . '>' ];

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
			'neora_studio_contact_location' => [ 'label' => __( 'Location', 'neora-studio' ), 'default' => 'Tehran · Working Worldwide', 'sanitize' => 'sanitize_text_field' ],
			'neora_studio_contact_hours'    => [ 'label' => __( 'Studio Hours', 'neora-studio' ), 'default' => 'Sunday – Thursday, 10:00 – 18:00 IRST', 'sanitize' => 'sanitize_text_field' ],
			'neora_studio_contact_response' => [ 'label' => __( 'Response Promise', 'neora-studio' ), 'default' => 'We reply to every inquiry within two business days.', 'sanitize' => 'sanitize_text_field' ],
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
	 * Add optional Case Study metadata fields when editing Pages / Projects in WordPress.
	 */
	function neora_child_register_project_metabox(): void {
		if ( ! function_exists( 'add_meta_box' ) ) {
			return;
		}
		foreach ( [ 'page', 'neora_project', 'portfolio', 'project' ] as $screen ) {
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
			'_ns_project_client'       => __( 'Client / Partner', 'neora-studio' ),
			'_ns_project_year'         => __( 'Year', 'neora-studio' ),
			'_ns_project_scope'        => __( 'Scope (e.g. Brand Identity · Web Experience)', 'neora-studio' ),
			'_ns_project_sector'       => __( 'Category Key (digital, brand, or commerce)', 'neora-studio' ),
			'_ns_project_visual'       => __( 'Fallback Visual Theme (aurora, atelier, or commerce)', 'neora-studio' ),
			'_ns_project_live_url'     => __( 'Live Project URL (optional)', 'neora-studio' ),
			'_ns_project_deliverables' => __( 'Deliverables (one per line)', 'neora-studio' ),
		];
		echo '<p class="description">' . esc_html__( 'Used when this item uses the Project Details template or appears in Portfolio.', 'neora-studio' ) . '</p>';
		foreach ( $fields as $key => $label ) {
			$val = (string) get_post_meta( $post_id, $key, true );
			echo '<p><label for="' . esc_attr( $key ) . '"><strong>' . esc_html( $label ) . '</strong></label><br>';
			if ( '_ns_project_deliverables' === $key ) {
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
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$text_keys = [ '_ns_project_client', '_ns_project_year', '_ns_project_scope', '_ns_project_sector', '_ns_project_visual' ];
		foreach ( $text_keys as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				update_post_meta( $post_id, $key, sanitize_text_field( (string) wp_unslash( $_POST[ $key ] ) ) );
			}
		}
		if ( isset( $_POST['_ns_project_live_url'] ) ) {
			update_post_meta( $post_id, '_ns_project_live_url', esc_url_raw( (string) wp_unslash( $_POST['_ns_project_live_url'] ) ) );
		}
		if ( isset( $_POST['_ns_project_deliverables'] ) ) {
			update_post_meta( $post_id, '_ns_project_deliverables', sanitize_textarea_field( (string) wp_unslash( $_POST['_ns_project_deliverables'] ) ) );
		}
	}
}

add_action( 'customize_register', 'neora_child_register_customizer', 10 );
add_action( 'add_meta_boxes', 'neora_child_register_project_metabox', 10 );
add_action( 'save_post', 'neora_child_save_project_metabox', 10 );
add_action( 'admin_post_neora_child_contact', 'neora_child_handle_contact_submission' );
add_action( 'admin_post_nopriv_neora_child_contact', 'neora_child_handle_contact_submission' );
