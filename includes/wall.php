<?php
/**
 * Sponsor wall: query, templates, shortcode, block and availability binding.
 *
 * @package SponsorMaestro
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
			'grid'     => __( 'Logo grid', 'sponsor-maestro' ),
			'strip'    => __( 'Logo strip (one row that wraps)', 'sponsor-maestro' ),
			'rows'     => __( 'Tier rows (tier name left, logos right)', 'sponsor-maestro' ),
			'cards'    => __( 'Cards (logo + description)', 'sponsor-maestro' ),
			'featured' => __( 'Featured (big logo + description + button)', 'sponsor-maestro' ),
			'list'     => __( 'Names only', 'sponsor-maestro' ),
			'email'    => __( 'Email HTML (tables, inline styles)', 'sponsor-maestro' ),
		)
	);
}

/**
 * Normalise wall arguments. Shared by the block, the shortcode and the HTML export.
 *
 * Columns and logo height take one value, or one per tier, top tier first: "3,4,6".
 *
 * @param array $args Raw args.
 * @return array
 */
function spag_wall_args( $args ) {
	$defaults = array(
		'template'    => spag_setting( 'template' ),
		'tier'        => '',
		'status'      => spag_setting( 'exclude_expired' ) ? 'current' : 'all',
		'sort'        => spag_setting( 'sort' ),
		'limit'       => 0,
		'show_desc'   => spag_setting( 'show_desc' ),
		'show_name'   => 0,
		'group'       => 0,
		'heading'     => 'h3',
		'tier_desc'   => 1,
		'columns'     => '',
		'logo_height' => '',
		'links'       => 1,
		'greyscale'   => 0,
		'align'       => 'center',
		'tile'        => 'border',
		'cta_url'     => '',
		'cta_title'   => '',
		'cta_text'    => '',
		'cta_label'   => '',
	);
	$args     = wp_parse_args(
		array_filter(
			(array) $args,
			function ( $v ) {
				return null !== $v && '' !== $v;
			}
		),
		$defaults
	);

	if ( 'spotlight' === $args['template'] ) {
		$args['template'] = 'featured'; // Old name.
	}
	$args['template']    = array_key_exists( $args['template'], spag_templates() ) ? $args['template'] : 'grid';
	$args['status']      = in_array( $args['status'], array( 'current', 'past', 'all' ), true ) ? $args['status'] : 'current';
	$args['sort']        = in_array( $args['sort'], array( 'tier', 'manual', 'name', 'random', 'newest' ), true ) ? $args['sort'] : 'tier';
	$args['limit']       = absint( $args['limit'] );
	$args['heading']     = in_array( $args['heading'], array( 'h2', 'h3', 'h4', 'p' ), true ) ? $args['heading'] : 'h3';
	$args['align']       = in_array( $args['align'], array( 'left', 'center' ), true ) ? $args['align'] : 'center';
	$args['tile']        = in_array( $args['tile'], array( 'none', 'border', 'background' ), true ) ? $args['tile'] : 'border';
	$args['greyscale']   = in_array( (string) $args['greyscale'], array( 'dim', 'grey' ), true ) ? (string) $args['greyscale'] : ( filter_var( $args['greyscale'], FILTER_VALIDATE_BOOLEAN ) ? 'grey' : '' );
	$args['columns']     = spag_int_list( $args['columns'], 1, 12 );
	$args['logo_height'] = spag_int_list( $args['logo_height'], 12, 400 );
	foreach ( array( 'show_desc', 'show_name', 'group', 'tier_desc', 'links' ) as $key ) {
		$args[ $key ] = filter_var( $args[ $key ], FILTER_VALIDATE_BOOLEAN );
	}
	foreach ( array( 'cta_title', 'cta_text', 'cta_label' ) as $key ) {
		$args[ $key ] = sanitize_text_field( (string) $args[ $key ] );
	}
	$args['cta_url'] = esc_url_raw( (string) $args['cta_url'] );
	if ( 'rows' === $args['template'] ) {
		$args['group'] = true; // Rows are tiers by definition.
	}
	$args['tier'] = array_filter( array_map( 'sanitize_title', is_array( $args['tier'] ) ? $args['tier'] : explode( ',', (string) $args['tier'] ) ) );
	return $args;
}

/**
 * "3, 4, 6" or array( 3, 4, 6 ) to a clean list of integers within bounds.
 *
 * @param mixed $value Value.
 * @param int   $min   Lowest allowed.
 * @param int   $max   Highest allowed.
 * @return int[]
 */
function spag_int_list( $value, $min, $max ) {
	$list = is_array( $value ) ? $value : explode( ',', (string) $value );
	$out  = array();
	foreach ( $list as $v ) {
		$v = (int) trim( (string) $v );
		if ( $v ) {
			$out[] = max( $min, min( $max, $v ) );
		}
	}
	return $out;
}

/**
 * Value for the n-th group from a per-tier list; the last value repeats.
 *
 * @param int[] $list     Values.
 * @param int   $index    Group index, 0 = first.
 * @param int   $fallback Used when the list is empty.
 * @return int
 */
function spag_nth( $list, $index, $fallback ) {
	if ( ! $list ) {
		return $fallback;
	}
	return $list[ min( $index, count( $list ) - 1 ) ];
}

/**
 * Size of a logo for balanced sizing: a 3:1 logo keeps the base height,
 * others scale so they cover the same area.
 *
 * @param int $logo_id Attachment ID.
 * @return array|null { scale: float, ratio: float }
 */
function spag_logo_metrics( $logo_id ) {
	$meta = $logo_id ? wp_get_attachment_metadata( $logo_id ) : array();
	if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
		return null;
	}
	$ratio = $meta['width'] / $meta['height'];
	return array(
		'scale' => round( min( 1.5, sqrt( 3 / $ratio ) ), 3 ),
		'ratio' => round( $ratio, 3 ),
	);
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
		if ( ( 'current' === $args['status'] && ! $active ) || ( 'past' === $args['status'] && ( $active || spag_is_upcoming( $post->ID ) ) ) ) {
			continue;
		}
		$tier = spag_sponsor_tier( $post->ID );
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
	$dates    = spag_get_dates( $post->ID );
	$active   = spag_is_active( $post->ID );
	list( $url, $internal ) = spag_sponsor_link( $post->ID );

	return array(
		'id'         => $post->ID,
		'name'       => $post->post_title,
		'desc'       => $post->post_content,
		'url'        => $url,
		'internal'   => $internal,
		'logo_id'    => (int) get_post_thumbnail_id( $post ),
		'tier'       => $tier,
		'tier_name'  => $tdata['name'] ?? '',
		'rank'       => $tdata['rank'] ?? 0,
		'logo_width' => $tdata['logo_width'] ?? 160,
		'logo_shape' => $tdata['logo_shape'] ?? 'free',
		'active'     => $active,
		'start'      => $dates['start'],
		'ends'       => $active ? $dates['end'] : '',
		'since'      => $dates['start'] ? $dates['start'] : get_the_date( 'Y-m-d', $post ),
	);
}

/**
 * Where a sponsor links to: its website, or its sponsor page when chosen and published.
 *
 * @param int $post_id Sponsor ID.
 * @return array { 0: string URL, 1: bool links to a page on this site }
 */
function spag_sponsor_link( $post_id ) {
	$url      = (string) get_post_meta( $post_id, 'spag_url', true );
	$internal = false;
	$page_id  = (int) get_post_meta( $post_id, 'spag_page_id', true );
	if ( 'page' === get_post_meta( $post_id, 'spag_link_to', true ) && $page_id && 'publish' === get_post_status( $page_id ) ) {
		$url      = get_permalink( $page_id );
		$internal = true;
	}
	return array( apply_filters( 'spag_sponsor_url', $url, $post_id ), $internal );
}

/**
 * Target and rel attributes for a sponsor website link, with a leading space.
 *
 * @param int $sponsor_id Sponsor.
 * @return string
 */
function spag_link_attrs_tail( $sponsor_id = 0 ) {
	$link = spag_link_settings( $sponsor_id );
	return ( $link['new_tab'] ? ' target="_blank"' : '' ) . ( '' !== $link['rel'] ? ' rel="' . esc_attr( $link['rel'] ) . '"' : '' );
}

/**
 * Link attributes for a sponsor URL. Pages on this site open in the same tab with no rel.
 * data-sponsor holds the sponsor ID, so scripts can tell whose link it is.
 *
 * @param string $url        URL.
 * @param bool   $internal   Links to a page on this site.
 * @param int    $sponsor_id Sponsor, for its own link settings.
 * @return string
 */
function spag_link_attrs( $url, $internal = false, $sponsor_id = 0 ) {
	$attrs = ' href="' . esc_url( $url ) . '"' . ( $sponsor_id ? ' data-sponsor="' . (int) $sponsor_id . '"' : '' );
	if ( $internal ) {
		return $attrs;
	}
	return $attrs . spag_link_attrs_tail( $sponsor_id );
}

/**
 * Render a wall.
 *
 * @param array $args Wall args, see spag_wall_args().
 * @return string HTML.
 */
function spag_render_wall( $args = array() ) {
	$args     = spag_wall_args( $args );
	$sponsors = spag_get_wall_sponsors( $args );
	if ( ! $sponsors && ! $args['cta_url'] ) {
		return '';
	}

	if ( 'email' === $args['template'] ) {
		return spag_render_email( $sponsors, $args );
	}

	wp_enqueue_style( 'spag-wall', SPAG_URL . 'assets/wall.css', array(), SPAG_VERSION );

	$groups = array();
	if ( $args['group'] ) {
		$ranks = array();
		foreach ( $sponsors as $s ) {
			$groups[ $s['tier'] ][] = $s;
			$ranks[ $s['tier'] ]    = $s['rank'];
		}
		// Top tier first, whatever the sort inside each tier.
		uksort(
			$groups,
			function ( $a, $b ) use ( $ranks ) {
				return $ranks[ $b ] <=> $ranks[ $a ];
			}
		);
	} else {
		$groups[''] = $sponsors;
	}
	if ( ! $groups ) {
		$groups[''] = array();
	}

	$classes = array(
		'spag-walls',
		'spag-walls--' . $args['template'],
		'spag-align--' . $args['align'],
		'spag-tile--' . $args['tile'],
	);
	if ( $args['greyscale'] ) {
		$classes[] = 'spag-tone--' . $args['greyscale'];
	}
	$html  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '">';
	$index = 0;
	$last  = count( $groups ) - 1;
	foreach ( $groups as $tier => $items ) {
		$html .= spag_render_group( (string) $tier, $items, $args, $index, $index === $last );
		++$index;
	}
	$html .= '</div>';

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
 * One group of sponsors: a tier with its heading, or all sponsors.
 *
 * @param string  $tier  Tier slug, '' when not grouped.
 * @param array[] $items Sponsors.
 * @param array   $args  Wall args.
 * @param int     $index Group position, 0 = first (top tier).
 * @param bool    $last  Last group: the CTA card goes here.
 * @return string
 */
function spag_render_group( $tier, $items, $args, $index, $last ) {
	$defaults = array(
		'grid'     => array( $args['group'] ? 3 : 5, $args['group'] ? 56 : 44 ),
		'strip'    => array( 0, 40 ),
		'rows'     => array( 3, 56 ),
		'cards'    => array( 3, 44 ),
		'featured' => array( 1, 80 ),
		'list'     => array( 3, 0 ),
	);
	list( $cols_default, $height_default ) = $defaults[ $args['template'] ];
	// Lower tiers get more columns and smaller logos unless told otherwise.
	$cols   = spag_nth( $args['columns'], $index, $cols_default ? $cols_default + ( $args['group'] && 'grid' === $args['template'] ? $index : 0 ) : 0 );
	$height = spag_nth( $args['logo_height'], $index, (int) round( $height_default * pow( .8, $args['group'] ? $index : 0 ) ) );

	$style = '--spag-logo-h:' . $height . 'px' . ( $cols ? ';--spag-cols:' . $cols : '' );
	$html  = '<section class="spag-group' . ( $tier ? ' spag-group--' . esc_attr( sanitize_html_class( $tier ) ) : '' ) . '" style="' . esc_attr( $style ) . '">';

	if ( '' !== $tier ) {
		$term = get_term_by( 'slug', $tier, 'spag_tier' );
		$tag  = $args['heading'];
		$html .= '<div class="spag-group__head">';
		$html .= '<' . $tag . ' class="spag-group__title">' . esc_html( $term ? $term->name : $tier ) . '</' . $tag . '>';
		if ( $args['tier_desc'] && $term && '' !== trim( $term->description ) ) {
			$html .= '<p class="spag-group__desc">' . esc_html( $term->description ) . '</p>';
		}
		$html .= '</div>';
	}

	$html .= '<div class="spag-wall spag-wall--' . esc_attr( $args['template'] ) . '">';
	foreach ( $items as $s ) {
		$html .= spag_render_item( $s, $args );
	}
	if ( $last && $args['cta_url'] && 'list' !== $args['template'] ) {
		$html .= spag_wall_cta_html( $args );
	}
	$html .= '</div></section>';
	return $html;
}

/**
 * "Become a sponsor" card at the end of a wall.
 *
 * @param array $args Wall args.
 * @return string
 */
function spag_wall_cta_html( $args ) {
	$title = '' !== $args['cta_title'] ? $args['cta_title'] : __( 'Your logo here', 'sponsor-maestro' );
	$label = '' !== $args['cta_label'] ? $args['cta_label'] : __( 'Become a sponsor', 'sponsor-maestro' );
	$html  = '<div class="spag-item spag-cta-card">';
	$html .= '<p class="spag-cta-card__title">' . esc_html( $title ) . '</p>';
	if ( '' !== $args['cta_text'] ) {
		$html .= '<p class="spag-cta-card__text">' . esc_html( $args['cta_text'] ) . '</p>';
	}
	$html .= '<a class="spag-cta-card__link" href="' . esc_url( $args['cta_url'] ) . '">' . esc_html( $label ) . '</a>';
	return $html . '</div>';
}

/**
 * Logo image with balanced sizing, or the name when there's no logo.
 *
 * @param array $s Sponsor data.
 * @return string
 */
function spag_logo_html( $s ) {
	$metrics = spag_logo_metrics( $s['logo_id'] );
	if ( ! $s['logo_id'] || ! $metrics ) {
		return '<span class="spag-logo spag-logo--text">' . esc_html( $s['name'] ) . '</span>';
	}
	return wp_get_attachment_image(
		$s['logo_id'],
		'medium_large',
		false,
		array(
			'class'   => 'spag-logo',
			'alt'     => $s['name'],
			'style'   => '--spag-logo-scale:' . $metrics['scale'] . ';--spag-logo-ratio:' . $metrics['ratio'],
			'loading' => 'lazy',
		)
	);
}

/**
 * Description HTML (bold, italic, links).
 *
 * @param string $desc Raw post content.
 * @return string
 */
function spag_desc_html( $desc, $sponsor_id = 0 ) {
	return spag_desc_links( wp_kses_post( has_blocks( $desc ) ? do_blocks( $desc ) : wpautop( $desc ) ), $sponsor_id );
}

/**
 * Give every external link in a description the sponsor's link settings (rel and new tab).
 * Links to this site are left alone.
 *
 * @param string $html       Description HTML.
 * @param int    $sponsor_id Sponsor ID, for its own link settings.
 * @return string
 */
function spag_desc_links( $html, $sponsor_id = 0 ) {
	if ( false === strpos( $html, '<a' ) ) {
		return $html;
	}
	$link = spag_link_settings( $sponsor_id );
	$home = wp_parse_url( home_url(), PHP_URL_HOST );
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'a' ) ) {
		$host = wp_parse_url( (string) $tags->get_attribute( 'href' ), PHP_URL_HOST );
		if ( ! $host || $host === $home ) {
			continue;
		}
		if ( '' !== $link['rel'] ) {
			$tags->set_attribute( 'rel', $link['rel'] );
		} else {
			$tags->remove_attribute( 'rel' );
		}
		if ( $link['new_tab'] ) {
			$tags->set_attribute( 'target', '_blank' );
		} else {
			$tags->remove_attribute( 'target' );
		}
		if ( $sponsor_id ) {
			$tags->set_attribute( 'data-sponsor', (string) (int) $sponsor_id );
		}
	}
	return $tags->get_updated_html();
}

add_filter( 'the_content', 'spag_sponsor_page_links', 20 );

/**
 * On a sponsor page, links to the sponsor's website get its ID (data-sponsor).
 * Added on display: the Button block in the editor would reject an unknown attribute.
 *
 * @param string $content Page content.
 * @return string
 */
function spag_sponsor_page_links( $content ) {
	if ( 'spag_page' !== get_post_type() || false === strpos( $content, '<a' ) ) {
		return $content;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'spag_sponsor',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => 'spag_page_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup, sponsor pages only.
			'meta_value'     => get_the_ID(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	$site = $ids ? wp_parse_url( (string) get_post_meta( $ids[0], 'spag_url', true ), PHP_URL_HOST ) : '';
	if ( ! $site ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	while ( $tags->next_tag( 'a' ) ) {
		if ( wp_parse_url( (string) $tags->get_attribute( 'href' ), PHP_URL_HOST ) === $site ) {
			$tags->set_attribute( 'data-sponsor', (string) $ids[0] );
		}
	}
	return $tags->get_updated_html();
}

/**
 * One sponsor in a web template.
 *
 * @param array $s    Sponsor data.
 * @param array $args Wall args.
 * @return string
 */
function spag_render_item( $s, $args ) {
	$link  = $s['url'] && $args['links'] ? spag_link_attrs( $s['url'], $s['internal'], $s['id'] ) : '';
	$open  = $link ? '<a class="spag-item__link"' . $link . '>' : '';
	$close = $link ? '</a>' : '';
	$cls   = 'spag-item spag-item--' . sanitize_html_class( $s['tier'] );
	$name  = $args['show_name'] ? '<p class="spag-item__name">' . $open . esc_html( $s['name'] ) . $close . '</p>' : '';
	$desc  = $args['show_desc'] && trim( $s['desc'] ) ? '<div class="spag-item__body">' . spag_desc_html( $s['desc'], $s['id'] ) . '</div>' : '';

	switch ( $args['template'] ) {
		case 'list':
			return '<span class="' . esc_attr( $cls ) . '">' . $open . esc_html( $s['name'] ) . $close . '</span>';

		case 'cards':
			return '<div class="' . esc_attr( $cls ) . '"><div class="spag-item__logo">' . $open . spag_logo_html( $s ) . $close . '</div>' . $name . $desc . '</div>';

		case 'featured':
			$button = $link ? '<p class="spag-item__more"><a class="spag-item__button"' . $link . '>' . esc_html(
				/* translators: %s: sponsor name */
				sprintf( __( 'Visit %s', 'sponsor-maestro' ), $s['name'] )
			) . '</a></p>' : '';
			return '<div class="' . esc_attr( $cls ) . '"><div class="spag-item__logo">' . $open . spag_logo_html( $s ) . $close . '</div><div class="spag-item__main">' . $name . $desc . $button . '</div></div>';

		default: // grid, strip, rows.
			return '<div class="' . esc_attr( $cls ) . '">' . $open . spag_logo_html( $s ) . $close . $name . '</div>';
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
		$width = $s['logo_width'] ? min( 560, (int) $s['logo_width'] ) : 560;
		$url   = $s['url'] ? $s['url'] : '#';
		$html .= '<tr><td align="center" style="padding:16px 20px;border-bottom:1px solid #eeeeee;">';
		if ( $s['logo_id'] ) {
			$src   = wp_get_attachment_image_url( $s['logo_id'], 'full' );
			$html .= '<a href="' . esc_url( $url ) . '" target="_blank"><img src="' . esc_url( $src ) . '" width="' . $width . '" alt="' . esc_attr( $s['name'] ) . '" style="display:block;width:' . $width . 'px;max-width:100%;height:auto;border:0;"></a>';
		} else {
			$html .= '<a href="' . esc_url( $url ) . '" target="_blank" style="' . $font . 'font-size:20px;font-weight:bold;color:#111111;text-decoration:none;">' . esc_html( $s['name'] ) . '</a>';
		}
		if ( $args['show_desc'] && trim( $s['desc'] ) ) {
			$desc  = wp_kses(
				wpautop( $s['desc'] ),
				array(
					'p'      => array(),
					'br'     => array(),
					'a'      => array( 'href' => true ),
					'strong' => array(),
					'b'      => array(),
					'em'     => array(),
					'i'      => array(),
				)
			);
			$desc  = str_replace( array( '<p>', '<a ' ), array( '<p style="' . $font . 'margin:10px 0 0;">', '<a style="color:#1a5fb4;" target="_blank" ' ), $desc );
			$html .= $desc;
		}
		$html .= '</td></tr>';
	}
	$html .= '</table>';
	return apply_filters( 'spag_email_html', $html, $sponsors, $args );
}

/**
 * Sponsor Wall block attributes to wall args.
 *
 * @param array $attrs Block attributes.
 * @return array
 */
function spag_block_wall_args( $attrs ) {
	$map  = array(
		'template'   => 'template',
		'tier'       => 'tier',
		'status'     => 'status',
		'sort'       => 'sort',
		'limit'      => 'limit',
		'group'      => 'group',
		'heading'    => 'heading',
		'tierDesc'   => 'tier_desc',
		'columns'    => 'columns',
		'logoHeight' => 'logo_height',
		'logoAlign'  => 'align',
		'tile'       => 'tile',
		'greyscale'  => 'greyscale',
		'showName'   => 'show_name',
		'showDesc'   => 'show_desc',
		'links'      => 'links',
		'ctaUrl'     => 'cta_url',
		'ctaTitle'   => 'cta_title',
		'ctaText'    => 'cta_text',
		'ctaLabel'   => 'cta_label',
	);
	$args = array();
	foreach ( $map as $attr => $arg ) {
		if ( array_key_exists( $attr, $attrs ) ) {
			$args[ $arg ] = is_bool( $attrs[ $attr ] ) ? (int) $attrs[ $attr ] : $attrs[ $attr ];
		}
	}
	return $args;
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
		$text = __( 'Available', 'sponsor-maestro' );
	} elseif ( 0 === $a['left'] ) {
		$text = __( 'Sold out', 'sponsor-maestro' );
	} else {
		/* translators: 1: spots left, 2: total spots */
		$text = sprintf( __( '%1$d of %2$d left', 'sponsor-maestro' ), $a['left'], $a['spots'] );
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
					$html = spag_render_wall( spag_block_wall_args( $attrs ) );
					if ( '' === $html && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
						$html = '<p>' . esc_html__( 'No sponsors match these settings.', 'sponsor-maestro' ) . '</p>';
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
					'label'              => __( 'Sponsor tier availability', 'sponsor-maestro' ),
					'get_value_callback' => function ( $source_args ) {
						return spag_availability_text( $source_args['tier'] ?? '', $source_args['date'] ?? '' );
					},
				)
			);
		}
	}
);
