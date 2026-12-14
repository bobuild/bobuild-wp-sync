<?php
/**
 * A small Markdown subset for post content.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

/**
 * Converts headings, lists, links, and emphasis. Enough for descriptions that
 * arrive as Markdown from a List endpoint.
 */
final class Markdown {

	public static function to_html( string $text ): string {
		$text  = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$lines = explode( "\n", $text );
		$html  = '';
		$list  = false;
		$para  = array();

		$flush = static function () use ( &$para, &$html ): void {
			if ( array() === $para ) {
				return;
			}
			$html .= '<p>' . self::inline( implode( ' ', $para ) ) . '</p>';
			$para  = array();
		};

		foreach ( $lines as $line ) {
			if ( preg_match( '/^(#{1,6})\s+(.*)$/', $line, $match ) ) {
				$flush();
				if ( $list ) {
					$html .= '</ul>';
					$list  = false;
				}
				$level = strlen( $match[1] );
				$html .= '<h' . $level . '>' . self::inline( $match[2] ) . '</h' . $level . '>';
				continue;
			}
			if ( preg_match( '/^[-*]\s+(.*)$/', $line, $match ) ) {
				$flush();
				if ( ! $list ) {
					$html .= '<ul>';
					$list  = true;
				}
				$html .= '<li>' . self::inline( $match[1] ) . '</li>';
				continue;
			}
			if ( '' === trim( $line ) ) {
				$flush();
				if ( $list ) {
					$html .= '</ul>';
					$list  = false;
				}
				continue;
			}
			if ( $list ) {
				$html .= '</ul>';
				$list  = false;
			}
			$para[] = trim( $line );
		}
		$flush();
		if ( $list ) {
			$html .= '</ul>';
		}
		return $html;
	}

	private static function inline( string $text ): string {
		$text = htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		$text = preg_replace( '#\[(.+?)\]\((https?://[^\s)]+)\)#', '<a href="$2">$1</a>', $text );
		$text = preg_replace( '#\*\*(.+?)\*\*#', '<strong>$1</strong>', $text );
		$text = preg_replace( '#(?<!\*)\*(.+?)\*(?!\*)#', '<em>$1</em>', $text );
		return is_string( $text ) ? $text : '';
	}
}
