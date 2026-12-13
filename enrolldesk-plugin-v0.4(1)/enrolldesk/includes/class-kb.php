<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Knowledge base search. */
class EnrollDesk_KB {

	/** Matches any word in the title, keywords, or solution; ranks by how many words match. */
	public static function search( $query, $limit = 10 ) {
		global $wpdb;
		$t     = EnrollDesk_Database::t( 'knowledge_base' );
		$words = array_filter( array_unique( preg_split( '/\s+/', strtolower( trim( $query ) ) ) ), function ( $w ) {
			return strlen( $w ) >= 3;
		} );
		if ( ! $words ) {
			return array();
		}
		$words  = array_slice( $words, 0, 8 );
		$where  = array();
		$params = array();
		foreach ( $words as $w ) {
			$like     = '%' . $wpdb->esc_like( $w ) . '%';
			$where[]  = '(title LIKE %s OR keywords LIKE %s OR solution_text LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$t` WHERE " . implode( ' OR ', $where ) . ' LIMIT 100', $params ) );
		foreach ( $rows as $r ) {
			$hay      = strtolower( $r->title . ' ' . $r->keywords . ' ' . $r->solution_text );
			$r->score = 0;
			foreach ( $words as $w ) {
				if ( false !== strpos( $hay, $w ) ) {
					$r->score++;
				}
			}
		}
		usort( $rows, function ( $a, $b ) {
			return $b->score <=> $a->score;
		} );
		return array_slice( $rows, 0, $limit );
	}
}
