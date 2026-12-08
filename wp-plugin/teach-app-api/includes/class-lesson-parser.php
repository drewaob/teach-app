<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/**
 * Splits rendered lesson HTML into native media blocks (YouTube, Vimeo, MP4, PDF, audio, Drive files,
 * other embeds) and the remaining HTML. Pure PHP (DOM + regex), no WordPress calls.
 */
class Lesson_Parser {

	/** @return array|null  A media descriptor, or null when the URL is not recognised. */
	public static function classify( $url ) {
		$url = trim( html_entity_decode( (string) $url ) );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return null;
		}
		if ( preg_match( '#(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^"\']*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})#i', $url, $m ) ) {
			return array( 'type' => 'youtube', 'id' => $m[1], 'url' => 'https://www.youtube.com/watch?v=' . $m[1] );
		}
		if ( preg_match( '#vimeo\.com/(?:video/)?(\d+)#i', $url, $m ) ) {
			return array( 'type' => 'vimeo', 'id' => $m[1], 'url' => 'https://player.vimeo.com/video/' . $m[1] );
		}
		if ( preg_match( '#drive\.google\.com/(?:file/d/|open\?id=|uc\?(?:[^"\']*&)?id=)([A-Za-z0-9_-]+)#i', $url, $m ) ) {
			return array(
				'type'         => 'drive',
				'id'           => $m[1],
				'url'          => 'https://drive.google.com/file/d/' . $m[1] . '/view',
				'download_url' => 'https://drive.google.com/uc?export=download&id=' . $m[1],
			);
		}
		$path = strtolower( (string) parse_url( $url, PHP_URL_PATH ) );
		if ( preg_match( '#\.pdf$#', $path ) ) {
			return array( 'type' => 'pdf', 'url' => $url );
		}
		if ( preg_match( '#\.(mp3|m4a|aac|ogg|oga|wav|flac)$#', $path ) ) {
			return array( 'type' => 'audio', 'url' => $url );
		}
		if ( preg_match( '#\.(mp4|m4v|webm|mov)$#', $path ) ) {
			return array( 'type' => 'video', 'url' => $url );
		}
		return null;
	}

	/**
	 * @return array{media: array<int,array>, html: string}
	 */
	public static function parse( $html ) {
		$media = array();
		$seen  = array();
		$add   = static function ( $item, $title = '' ) use ( &$media, &$seen ) {
			$key = $item['type'] . '|' . ( $item['id'] ?? $item['url'] );
			if ( isset( $seen[ $key ] ) ) {
				return;
			}
			$seen[ $key ] = true;
			$item['title'] = trim( (string) $title );
			$media[]       = $item;
		};

		if ( '' === trim( (string) $html ) ) {
			return array( 'media' => array(), 'html' => '' );
		}
		$prev = libxml_use_internal_errors( true );
		$dom  = new \DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8" ?><div id="teach-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$root = $dom->getElementById( 'teach-root' );
		if ( ! $root ) {
			return array( 'media' => array(), 'html' => (string) $html );
		}
		$remove = array();

		foreach ( iterator_to_array( $dom->getElementsByTagName( 'iframe' ) ) as $node ) {
			$src   = $node->getAttribute( 'src' ) ?: $node->getAttribute( 'data-src' );
			$title = $node->getAttribute( 'title' );
			$c     = self::classify( $src );
			if ( $c ) {
				$add( $c, $title );
			} elseif ( preg_match( '#^(https?:)?//#i', $src ) ) {
				$add( array( 'type' => 'embed', 'url' => ( 0 === strpos( $src, '//' ) ? 'https:' : '' ) . $src ), $title );
			}
			$remove[] = $node;
		}
		foreach ( iterator_to_array( $dom->getElementsByTagName( 'video' ) ) as $node ) {
			$urls = array( $node->getAttribute( 'src' ) );
			foreach ( $node->getElementsByTagName( 'source' ) as $s ) {
				$urls[] = $s->getAttribute( 'src' );
			}
			foreach ( $urls as $u ) {
				if ( $u ) {
					$c = self::classify( $u ) ?: ( preg_match( '#^https?://#i', $u ) ? array( 'type' => 'video', 'url' => $u ) : null );
					if ( $c ) {
						$add( $c, $node->getAttribute( 'title' ) );
						break;
					}
				}
			}
			$remove[] = $node;
		}
		foreach ( iterator_to_array( $dom->getElementsByTagName( 'audio' ) ) as $node ) {
			$urls = array( $node->getAttribute( 'src' ) );
			foreach ( $node->getElementsByTagName( 'source' ) as $s ) {
				$urls[] = $s->getAttribute( 'src' );
			}
			foreach ( $urls as $u ) {
				if ( preg_match( '#^https?://#i', (string) $u ) ) {
					$add( array( 'type' => 'audio', 'url' => $u ) );
					break;
				}
			}
			$remove[] = $node;
		}
		foreach ( array( 'embed', 'object' ) as $tag ) {
			foreach ( iterator_to_array( $dom->getElementsByTagName( $tag ) ) as $node ) {
				$u = $node->getAttribute( 'src' ) ?: $node->getAttribute( 'data' );
				$c = self::classify( $u );
				if ( $c ) {
					$add( $c );
				}
				$remove[] = $node;
			}
		}
		// Links to files, and PDF-embed plugins that keep the URL in a data-* attribute.
		$xp = new \DOMXPath( $dom );
		foreach ( $xp->query( '//a[@href]' ) as $a ) {
			$c = self::classify( $a->getAttribute( 'href' ) );
			if ( $c && in_array( $c['type'], array( 'pdf', 'audio', 'video', 'drive' ), true ) ) {
				$add( $c, trim( $a->textContent ) );
			}
		}
		foreach ( $xp->query( '//*[@*[contains(name(),"data-") and (contains(.,".pdf") or contains(.,"drive.google.com"))]]' ) as $el ) {
			foreach ( $el->attributes as $attr ) {
				if ( 0 === strpos( $attr->name, 'data-' ) ) {
					$c = self::classify( $attr->value );
					if ( $c ) {
						$add( $c, $el->getAttribute( 'title' ) );
					}
				}
			}
		}
		foreach ( $remove as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}
		$out = '';
		foreach ( $root->childNodes as $child ) {
			$out .= $dom->saveHTML( $child );
		}
		return array( 'media' => $media, 'html' => trim( $out ) );
	}
}
