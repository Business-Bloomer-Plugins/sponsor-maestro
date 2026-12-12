<?php
/**
 * Sponsor wall: query, templates, shortcode, block and availability binding.
 *
 * @package SponsorshipAgent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wall templates.
 *
 * @return array slug => label
 */
function spag_templates() {
	return apply_filters(
		'spag_templates',
		array(
			'grid'      => __( 'Logo grid', 'sponsorship-agent' ),
			'cards'     => __( 'Cards (logo + description)', 'sponsorship-agent' ),
			'spotlight' => __( 'Spotlight (big cards)', 'sponsorship-agent' ),
			'list'      => __( 'Text list', 'sponsorship-agent' ),
			'email'     => __( 'Email HTML (tables, inline styles)', 'sponsorship-agent' ),
		)
	);
}

/**
 * Normalise wall arguments.
 *
 * @param array $args Raw args.
 * @return array
 */
function spag_wall_args( $args ) {
	$defaults = array(
		'template'  => spag_setting( 'template' ),
		'tier'      => '',
		'status'    => spag_setting( 'exclude_expired' ) ? 'current' : 'all',
		'sort'      => spag_setting( 'sort' ),
		'limit'     => 0,
		'show_desc' => spag_setting( 'show_desc' ),
		'group'     => 0,
	);
	$args     = wp_parse_args( array_filter( (array) $args, function ( $v ) {
		return null !== $v && '' !== $v;
	} ), $defaults );

	$args['template']  = array_key_exists( $args['template'], spag_templates() ) ? $args['template'] : 'grid';
	$args['status']    = in_array( $args['status'], array( 'current', 'past', 'all' ), true ) ? $args['status'] : 'current';
	$args['sort']      = in_array( $args['sort'], array( 'tier', 'manual', 'name', 'random', 'newest' ), true ) ? $args['sort'] : 'tier';
	$args['limit']     = absint( $args['limit'] );
	$args['show_desc'] = filter_var( $args['show_desc'], FILTER_VALIDATE_BOOLEAN );
	$args['group']     = filter_var( $args['group'], FILTER_VALIDATE_BOOLEAN );
	$args['tier']      = array_filter( array_map( 'sanitize_title', is_array( $args['tier'] ) ? $args['tier'] : explode( ',', (string) $args['tier'] ) ) );
	return $args;
}

/**
 * Sponsors for a wall.
 *
 * @param array $args template, tier, status (current|past|all), sort, limit.
 * @return array[]
 */
function spag_get_wall_sponsors( $args = array() ) {
	$args  = spag_wall_args( $args );
	$posts = get_posts(
		array(
			'post_type'      => 'spag_sponsor',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
		)
	);

	$out = array();
	foreach ( $posts as $post ) {
		if ( 'hidden' === get_post_meta( $post->ID, 'spag_status', true ) ) {
			continue;
		}
		$active = spag_is_active( $post->ID );
		if ( ( 'current' === $args['status'] && ! $active ) || ( 'past' === $args['status'] && $active ) ) {
			continue;
		}
		// Current walls group by the running tier; past and all walls by the highest tier ever booked.
		$tier = 'current' === $args['status'] ? spag_sponsor_tier( $post->ID ) : spag_sponsor_top_tier( $post->ID );
		if ( $args['tier'] && ! in_array( $tier, $args['tier'], true ) ) {
			continue;
		}
		$out[] = spag_sponsor_data( $post, $tier );
	}

	switch ( $args['sort'] ) {
		case 'name':
			usort(
				$out,
				function ( $a, $b ) {
					return strcasecmp( $a['name'], $b['name'] );
				}
			);
			break;
		case 'random':
			shuffle( $out );
			break;
		case 'newest':
			usort(
				$out,
				function ( $a, $b ) {
					return strcmp( $b['since'], $a['since'] );
				}
			);
			break;
		case 'tier':
			// Stable: keeps manual order inside each tier.
			$i = 0;
			foreach ( $out as &$s ) {
				$s['_i'] = $i++;
			}
			unset( $s );
			usort(
				$out,
				function ( $a, $b ) {
					return ( $b['rank'] <=> $a['rank'] ) ?: ( $a['_i'] <=> $b['_i'] );
				}
			);
			break;
	}

	if ( $args['limit'] ) {
		$out = array_slice( $out, 0, $args['limit'] );
	}

	/**
	 * Filter the sponsors of a wall.
	 *
	 * @param array[] $out  Sponsors.
	 * @param array   $args Wall args.
	 */
	return apply_filters( 'spag_wall_sponsors', $out, $args );
}

/**
 * Display data of a sponsor.
 *
 * @param WP_Post $post Sponsor.
 * @param string  $tier Tier slug it shows in.
 * @return array
 */
function spag_sponsor_data( $post, $tier = '' ) {
	$tier     = $tier ? $tier : spag_sponsor_tier( $post->ID );
	$term     = $tier ? get_term_by( 'slug', $tier, 'spag_tier' ) : null;
	$tdata    = $term ? spag_tier_data( $term ) : array();
	$bookings = spag_get_bookings( $post->ID );
	$current  = spag_current_booking( $post->ID );
	$url      = (string) get_post_meta( $post->ID, 'spag_url', true );

	return array(
		'id'         => $post->ID,
		'name'       => $post->post_title,
		'short'      => $post->post_excerpt,
		'long'       => $post->post_content,
		'url'        => apply_filters( 'spag_sponsor_url', $url, $post->ID ),
		'page'       => spag_setting( 'single_pages' ) ? get_permalink( $post ) : '',
		'logo_id'    => (int) get_post_thumbnail_id( $post ),
		'tier'       => $tier,
		'tier_name'  => $tdata['name'] ?? '',
		'rank'       => $tdata['rank'] ?? 0,
		'logo_width' => $tdata['logo_width'] ?? 160,
		'active'     => spag_is_active( $post->ID ),
		'ends'       => $current ? $current['end'] : '',
		'since'      => $bookings ? $bookings[0]['start'] : get_the_date( 'Y-m-d', $post ),
	);
}

/**
 * Link attributes for a sponsor URL.
 *
 * @param string $url URL.
 * @return string
 */
function spag_link_attrs( $url ) {
	$attrs = ' href="' . esc_url( $url ) . '"';
	if ( ! spag_setting( 'same_tab' ) ) {
		$attrs .= ' target="_blank"';
	}
	return $attrs . ' rel="sponsored noopener"';
}

/**
 * Render a wall.
 *
 * @param array $args Wall args.
 * @return string HTML.
 */
function spag_render_wall( $args = array() ) {
	$args     = spag_wall_args( $args );
	$sponsors = spag_get_wall_sponsors( $args );
	if ( ! $sponsors ) {
		return '';
	}

	if ( 'email' === $args['template'] ) {
		return spag_render_email( $sponsors, $args );
	}

	wp_enqueue_style( 'spag-wall', SPAG_URL . 'assets/wall.css', array(), SPAG_VERSION );

	$groups = array();
	if ( $args['group'] ) {
		foreach ( $sponsors as $s ) {
			$groups[ $s['tier_name'] ][] = $s;
		}
	} else {
		$groups[''] = $sponsors;
	}

	$html = '';
	foreach ( $groups as $label => $items ) {
		if ( '' !== $label ) {
			$html .= '<h3 class="spag-wall__tier">' . esc_html( $label ) . '</h3>';
		}
		$html .= '<div class="spag-wall spag-wall--' . esc_attr( $args['template'] ) . '">';
		foreach ( $items as $s ) {
			$html .= spag_render_item( $s, $args );
		}
		$html .= '</div>';
	}

	/**
	 * Filter the wall HTML.
	 *
	 * @param string  $html     HTML.
	 * @param array[] $sponsors Sponsors.
	 * @param array   $args     Wall args.
	 */
	return apply_filters( 'spag_wall_html', $html, $sponsors, $args );
}

/**
 * Logo image or name fallback.
 *
 * @param array $s     Sponsor data.
 * @param int   $width Max width.
 * @return string
 */
function spag_logo_html( $s, $width ) {
	if ( $s['logo_id'] ) {
		return wp_get_attachment_image(
			$s['logo_id'],
			'medium_large',
			false,
			array(
				'class'   => 'spag-logo',
				'alt'     => $s['name'],
				'style'   => 'max-width:' . (int) $width . 'px',
				'loading' => 'lazy',
			)
		);
	}
	return '<span class="spag-logo spag-logo--text">' . esc_html( $s['name'] ) . '</span>';
}

/**
 * One sponsor in a web template.
 *
 * @param array $s    Sponsor data.
 * @param array $args Wall args.
 * @return string
 */
function spag_render_item( $s, $args ) {
	$link  = $s['url'] ? spag_link_attrs( $s['url'] ) : '';
	$open  = $link ? '<a' . $link . '>' : '';
	$close = $link ? '</a>' : '';
	$cls   = 'spag-item spag-item--' . sanitize_html_class( $s['tier'] );

	switch ( $args['template'] ) {
		case 'list':
			return '<span class="' . esc_attr( $cls ) . '">' . $open . esc_html( $s['name'] ) . $close . '</span>';

		case 'cards':
		case 'spotlight':
			$width = 'spotlight' === $args['template'] ? max( 280, $s['logo_width'] ) : $s['logo_width'];
			$html  = '<div class="' . esc_attr( $cls ) . '" style="--spag-logo:' . (int) $width . 'px">';
			$html .= '<div class="spag-item__logo">' . $open . spag_logo_html( $s, $width ) . $close . '</div>';
			if ( $args['show_desc'] ) {
				$html .= '<div class="spag-item__body">';
				if ( $s['short'] ) {
					$html .= '<p class="spag-item__short">' . esc_html( $s['short'] ) . '</p>';
				}
				if ( 'spotlight' === $args['template'] && $s['long'] ) {
					$html .= '<div class="spag-item__long">' . wp_kses_post( wpautop( $s['long'] ) ) . '</div>';
				}
				if ( $s['page'] ) {
					$html .= '<a class="spag-item__more" href="' . esc_url( $s['page'] ) . '">' . esc_html__( 'More about', 'sponsorship-agent' ) . ' ' . esc_html( $s['name'] ) . '</a>';
				}
				$html .= '</div>';
			}
			return $html . '</div>';

		default:
			return '<div class="' . esc_attr( $cls ) . '" style="--spag-logo:' . (int) $s['logo_width'] . 'px">' . $open . spag_logo_html( $s, $s['logo_width'] ) . $close . '</div>';
	}
}

/**
 * Email-safe HTML: tables, inline styles, absolute image URLs.
 *
 * @param array[] $sponsors Sponsors.
 * @param array   $args     Wall args.
 * @return string
 */
function spag_render_email( $sponsors, $args ) {
	$font = 'font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#333333;';
	$html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;margin:0 auto;border-collapse:collapse;">';
	foreach ( $sponsors as $s ) {
		$width = min( 560, (int) $s['logo_width'] );
		$url   = $s['url'] ? $s['url'] : '#';
		$html .= '<tr><td align="center" style="padding:16px 20px;border-bottom:1px solid #eeeeee;">';
		if ( $s['logo_id'] ) {
			$src   = wp_get_attachment_image_url( $s['logo_id'], 'full' );
			$html .= '<a href="' . esc_url( $url ) . '" target="_blank"><img src="' . esc_url( $src ) . '" width="' . $width . '" alt="' . esc_attr( $s['name'] ) . '" style="display:block;width:' . $width . 'px;max-width:100%;height:auto;border:0;"></a>';
		} else {
			$html .= '<a href="' . esc_url( $url ) . '" target="_blank" style="' . $font . 'font-size:20px;font-weight:bold;color:#111111;text-decoration:none;">' . esc_html( $s['name'] ) . '</a>';
		}
		if ( $args['show_desc'] && $s['short'] ) {
			$html .= '<p style="' . $font . 'margin:10px 0 0;">' . esc_html( $s['short'] ) . '</p>';
		}
		$html .= '</td></tr>';
	}
	$html .= '</table>';
	return apply_filters( 'spag_email_html', $html, $sponsors, $args );
}

add_shortcode(
	'spag_wall',
	function ( $atts ) {
		return spag_render_wall( (array) $atts );
	}
);

add_shortcode(
	'spag_availability',
	function ( $atts ) {
		$atts = shortcode_atts(
			array(
				'tier' => '',
				'date' => '',
			),
			$atts
		);
		return esc_html( spag_availability_text( $atts['tier'], $atts['date'] ) );
	}
);

/**
 * Human text for tier stock, e.g. "1 of 1 left".
 *
 * @param string $tier Tier slug.
 * @param string $date YYYY-MM-DD in the period.
 * @return string
 */
function spag_availability_text( $tier, $date = '' ) {
	$a = spag_tier_availability( sanitize_title( $tier ), $date );
	if ( ! $a ) {
		return '';
	}
	if ( null === $a['left'] ) {
		$text = __( 'Available', 'sponsorship-agent' );
	} elseif ( 0 === $a['left'] ) {
		$text = __( 'Sold out', 'sponsorship-agent' );
	} else {
		/* translators: 1: spots left, 2: total spots */
		$text = sprintf( __( '%1$d of %2$d left', 'sponsorship-agent' ), $a['left'], $a['spots'] );
	}
	return apply_filters( 'spag_availability_text', $text, $a );
}

add_action(
	'init',
	function () {
		register_block_type(
			SPAG_DIR . 'blocks/wall',
			array(
				'render_callback' => function ( $attrs ) {
					$html = spag_render_wall(
						array(
							'template'  => $attrs['template'] ?? '',
							'tier'      => $attrs['tier'] ?? '',
							'status'    => $attrs['status'] ?? '',
							'sort'      => $attrs['sort'] ?? '',
							'limit'     => $attrs['limit'] ?? 0,
							'show_desc' => $attrs['showDesc'] ?? null,
							'group'     => $attrs['group'] ?? 0,
						)
					);
					if ( '' === $html && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
						$html = '<p>' . esc_html__( 'No sponsors match these settings.', 'sponsorship-agent' ) . '</p>';
					}
					return $html ? '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>' : '';
				},
			)
		);

		// Native blocks can show stock: bind a Paragraph's content to spag/availability with args { "tier": "gold" }.
		if ( function_exists( 'register_block_bindings_source' ) ) {
			register_block_bindings_source(
				'spag/availability',
				array(
					'label'              => __( 'Sponsor tier availability', 'sponsorship-agent' ),
					'get_value_callback' => function ( $source_args ) {
						return spag_availability_text( $source_args['tier'] ?? '', $source_args['date'] ?? '' );
					},
				)
			);
		}
	}
);
