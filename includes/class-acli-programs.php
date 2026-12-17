<?php
/**
 * Affiliate program registry: which links count as affiliate clicks and how to read them.
 *
 * @package AffiliateClickInsights
 */

defined( 'ABSPATH' ) || exit;

/**
 * Knows every supported affiliate program, which ones the site owner turned on,
 * and how to turn a clicked URL into a program, merchant and product.
 */
class ACLI_Programs {

	/**
	 * Built-in programs. Hosts match the link's domain or any subdomain of it.
	 *
	 * @return array<string, array>
	 */
	public static function presets() {
		$amazon_tlds = array( 'com', 'co.uk', 'de', 'fr', 'it', 'es', 'ca', 'com.au', 'co.jp', 'in', 'nl', 'se', 'pl', 'com.be', 'com.mx', 'com.br', 'sg', 'ae', 'sa', 'com.tr', 'eg', 'ie' );
		$amazon      = array( 'amzn.to', 'amzn.eu', 'amzn.asia' );
		foreach ( $amazon_tlds as $tld ) {
			$amazon[] = 'amazon.' . $tld;
		}

		$ebay_tlds = array( 'com', 'co.uk', 'de', 'fr', 'it', 'es', 'ca', 'com.au', 'ie', 'nl', 'at', 'ch', 'be', 'pl' );
		$ebay      = array( 'ebay.us', 'ebay.to' );
		foreach ( $ebay_tlds as $tld ) {
			$ebay[] = 'ebay.' . $tld;
		}

		$presets = array(
			'amazon'       => array(
				'label' => 'Amazon Associates',
				'hosts' => $amazon,
			),
			'awin'         => array(
				'label' => 'Awin',
				'hosts' => array( 'awin1.com', 'tidd.ly' ),
			),
			'cj'           => array(
				'label' => 'CJ Affiliate',
				'hosts' => array( 'anrdoezrs.net', 'jdoqocy.com', 'tkqlhce.com', 'dpbolvw.net', 'kqzyfj.com', 'emjcd.com', 'qksrv.net', 'ftjcfx.com', 'lduhtrp.net', 'tqlkg.com', 'awltovhc.com', 'yceml.net' ),
			),
			'impact'       => array(
				'label' => 'Impact',
				'hosts' => array( 'sjv.io', 'pxf.io', '7eer.net', 'evyy.net', 'ojrq.net' ),
			),
			'rakuten'      => array(
				'label' => 'Rakuten Advertising',
				'hosts' => array( 'linksynergy.com' ),
			),
			'shareasale'   => array(
				'label' => 'ShareASale',
				'hosts' => array( 'shareasale.com' ),
			),
			'partnerize'   => array(
				'label' => 'Partnerize',
				'hosts' => array( 'prf.hn' ),
			),
			'skimlinks'    => array(
				'label' => 'Skimlinks',
				'hosts' => array( 'go.skimresources.com', 'go.redirectingat.com' ),
			),
			'sovrn'        => array(
				'label' => 'Sovrn Commerce (VigLink)',
				'hosts' => array( 'redirect.viglink.com', 'sovrn.co' ),
			),
			'ebay'         => array(
				'label' => 'eBay Partner Network',
				'hosts' => $ebay,
			),
			'webgains'     => array(
				'label' => 'Webgains',
				'hosts' => array( 'track.webgains.com' ),
			),
			'tradedoubler' => array(
				'label' => 'Tradedoubler',
				'hosts' => array( 'clk.tradedoubler.com', 'tradedoubler.com' ),
			),
			'clickbank'    => array(
				'label' => 'ClickBank',
				'hosts' => array( 'hop.clickbank.net' ),
			),
			'flexoffers'   => array(
				'label' => 'FlexOffers',
				'hosts' => array( 'track.flexlinkspro.com', 'track.flexlinks.com' ),
			),
			'admitad'      => array(
				'label' => 'Admitad',
				'hosts' => array( 'ad.admitad.com', 'alitems.com' ),
			),
		);

		/**
		 * Filters the built-in affiliate programs.
		 *
		 * Each entry: 'label' (string) and 'hosts' (array of domains; subdomains match too).
		 *
		 * @param array $presets Programs keyed by slug.
		 */
		return apply_filters( 'acli_program_presets', $presets );
	}

	/**
	 * Custom link rules the site owner added, parsed from the settings textarea.
	 *
	 * Each line is "Label | pattern". A pattern starting with "/" is a path on this
	 * site (for cloaked links such as /go/); anything else is a domain.
	 *
	 * @return array<string, array> Keyed by slug x-{pattern}.
	 */
	public static function custom_rules() {
		$raw   = (string) ACLI_Plugin::get_option( 'custom_rules' );
		$rules = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				continue;
			}
			$parts   = array_map( 'trim', explode( '|', $line, 2 ) );
			$pattern = isset( $parts[1] ) ? $parts[1] : $parts[0];
			$label   = $parts[0];
			$pattern = self::normalise_pattern( $pattern );
			if ( '' === $pattern ) {
				continue;
			}
			$is_path = ( 0 === strpos( $pattern, '/' ) );
			// Slug comes from the pattern so reports keep their label when lines are reordered.
			$slug           = substr( 'x-' . sanitize_title( str_replace( array( '.', '/' ), '-', trim( $pattern, '/' ) ) ), 0, 40 );
			$rules[ $slug ] = array(
				'label' => sanitize_text_field( $label ),
				'hosts' => $is_path ? array() : array( $pattern ),
				'paths' => $is_path ? array( $pattern ) : array(),
			);
		}
		return $rules;
	}

	/**
	 * Turns user input into a bare domain or a path prefix.
	 *
	 * @param string $pattern Raw pattern.
	 * @return string
	 */
	public static function normalise_pattern( $pattern ) {
		$pattern = strtolower( trim( $pattern ) );
		if ( '' === $pattern ) {
			return '';
		}
		if ( 0 === strpos( $pattern, '/' ) ) {
			return '/' . trim( preg_replace( '#[^a-z0-9/_\-.]#', '', $pattern ), '/' ) . '/';
		}
		$pattern = preg_replace( '#^[a-z]+://#', '', $pattern );
		$pattern = preg_replace( '#^www\.#', '', $pattern );
		$pattern = preg_replace( '#[/?\#].*$#', '', $pattern );
		return preg_replace( '/[^a-z0-9.\-]/', '', $pattern );
	}

	/**
	 * Programs the site owner turned on (presets they ticked plus custom rules).
	 *
	 * @return array<string, array>
	 */
	public static function enabled() {
		$selected = (array) ACLI_Plugin::get_option( 'programs' );
		$all      = self::presets();
		$enabled  = array();
		foreach ( $selected as $slug ) {
			if ( isset( $all[ $slug ] ) ) {
				$enabled[ $slug ] = $all[ $slug ] + array( 'paths' => array() );
			}
		}
		return $enabled + self::custom_rules();
	}

	/**
	 * Label for a program slug, including disabled and custom ones.
	 *
	 * @param string $slug Program slug.
	 * @return string
	 */
	public static function label( $slug ) {
		$all = self::presets() + self::custom_rules();
		return isset( $all[ $slug ] ) ? $all[ $slug ]['label'] : $slug;
	}

	/**
	 * Data the front-end script needs to spot affiliate links.
	 *
	 * @return array{hosts: string[], paths: string[]}
	 */
	public static function for_script() {
		$hosts = array();
		$paths = array();
		foreach ( self::enabled() as $program ) {
			$hosts = array_merge( $hosts, $program['hosts'] );
			$paths = array_merge( $paths, $program['paths'] );
		}
		return array(
			'hosts' => array_values( array_unique( $hosts ) ),
			'paths' => array_values( array_unique( $paths ) ),
		);
	}

	/**
	 * Does a host equal a domain or sit under it?
	 *
	 * @param string $host   Link host.
	 * @param string $domain Domain rule.
	 * @return bool
	 */
	public static function host_matches( $host, $domain ) {
		$host = preg_replace( '/^www\./', '', strtolower( $host ) );
		return $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain;
	}

	/**
	 * Works out which enabled program a URL belongs to.
	 *
	 * @param string $url Absolute URL.
	 * @return string|null Program slug, or null if the link is not an affiliate link.
	 */
	public static function match( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return null;
		}
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$path      = isset( $parts['path'] ) ? strtolower( trailingslashit( $parts['path'] ) ) : '/';

		foreach ( self::enabled() as $slug => $program ) {
			foreach ( $program['hosts'] as $domain ) {
				if ( self::host_matches( $parts['host'], $domain ) ) {
					return $slug;
				}
			}
			if ( $program['paths'] && self::host_matches( $parts['host'], preg_replace( '/^www\./', '', (string) $site_host ) ) ) {
				foreach ( $program['paths'] as $prefix ) {
					if ( 0 === strpos( $path, $prefix ) ) {
						return $slug;
					}
				}
			}
		}
		return null;
	}

	/**
	 * Reads the destination merchant and product out of an affiliate URL.
	 *
	 * Networks wrap the shop's URL in a query parameter (Awin "ued", CJ "url",
	 * Rakuten "murl", Impact "u"...). When found, the merchant is the shop's domain
	 * and the product is its path. Amazon products are identified by ASIN.
	 *
	 * @param string $url     Clicked URL.
	 * @param string $program Program slug.
	 * @return array{merchant: string, product: string}
	 */
	public static function describe( $url, $program ) {
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? preg_replace( '/^www\./', '', strtolower( $parts['host'] ) ) : '';
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			wp_parse_str( $parts['query'], $query );
		}

		$destination = self::destination_url( $url, $query );
		if ( $destination ) {
			$dest_parts = wp_parse_url( $destination );
			$dest_host  = isset( $dest_parts['host'] ) ? preg_replace( '/^www\./', '', strtolower( $dest_parts['host'] ) ) : '';
			if ( $dest_host ) {
				$url   = $destination;
				$host  = $dest_host;
				$parts = $dest_parts;
			}
		}

		$path     = isset( $parts['path'] ) ? $parts['path'] : '/';
		$merchant = $host;
		$product  = '';

		if ( preg_match( '#(?:/dp/|/gp/product/|/gp/aw/d/|/exec/obidos/asin/|/o/asin/)([a-z0-9]{10})#i', $path, $m ) ) {
			$product = 'ASIN ' . strtoupper( $m[1] );
		} elseif ( preg_match( '#/itm/(?:[^/]+/)?(\d{9,15})#', $path, $m ) ) {
			$product = 'eBay item ' . $m[1];
		} elseif ( in_array( $host, array( 'amzn.to', 'amzn.eu', 'amzn.asia', 'tidd.ly', 'ebay.us', 'ebay.to' ), true ) ) {
			$product = $host . $path;
		} else {
			$product = $host . untrailingslashit( $path );
		}

		$site_host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( $host === $site_host ) {
			$merchant = self::label( $program );
			$product  = untrailingslashit( $path );
		}

		if ( 'amazon' === $program && 0 === strpos( $merchant, 'amzn.' ) ) {
			$merchant = 'amazon (short link)';
		}

		/**
		 * Filters the merchant and product read from a clicked URL.
		 *
		 * @param array  $info    Keys 'merchant' and 'product'.
		 * @param string $url     Destination URL (unwrapped when possible).
		 * @param string $program Program slug.
		 */
		$info = apply_filters(
			'acli_describe_link',
			array(
				'merchant' => $merchant,
				'product'  => $product,
			),
			$url,
			$program
		);

		return array(
			'merchant' => substr( sanitize_text_field( (string) $info['merchant'] ), 0, 100 ),
			'product'  => substr( sanitize_text_field( (string) $info['product'] ), 0, 191 ),
		);
	}

	/**
	 * Finds a wrapped shop URL inside a network link.
	 *
	 * @param string $url   Network URL.
	 * @param array  $query Parsed query string.
	 * @return string Destination URL or empty string.
	 */
	protected static function destination_url( $url, $query ) {
		foreach ( array( 'ued', 'murl', 'url', 'u', 'urllink', 'dest', 'destination', 'dl', 'deeplink', 'link', 'p' ) as $key ) {
			if ( empty( $query[ $key ] ) || ! is_string( $query[ $key ] ) ) {
				continue;
			}
			$candidate = $query[ $key ];
			if ( 0 !== strpos( $candidate, 'http' ) && false !== strpos( $candidate, '%3A' ) ) {
				$candidate = rawurldecode( $candidate );
			}
			if ( 'urllink' === $key && 0 !== strpos( $candidate, 'http' ) ) {
				$candidate = 'https://' . $candidate;
			}
			if ( preg_match( '#^https?://#i', $candidate ) ) {
				return $candidate;
			}
		}
		// Partnerize style: /destination:https://shop.example/...
		if ( preg_match( '#/destination:(https?(?::|%3A).+)$#i', $url, $m ) ) {
			return rawurldecode( $m[1] );
		}
		return '';
	}
}
