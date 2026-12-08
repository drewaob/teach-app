<?php
namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

/**
 * Splits rendered lesson HTML into native media blocks (YouTube, Vimeo, MP4, PDF, audio, Drive files,
 * other embeds) and the remaining HTML. Pure PHP (DOM + regex), no WordPress calls.
 */
class Lesson_Parser {

	/** Encodes spaces / non-ASCII characters of a URL path without double-encoding existing %XX. */
	public static function normalize_url( $url ) {
		$p = parse_url( $url );
		if ( ! $p || empty( $p['host'] ) ) {
			return $url;
		}
		$path = '';
		if ( isset( $p['path'] ) ) {
			$path = implode( '/', array_map( static function ( $seg ) {
				return rawurlencode( rawurldecode( $seg ) );
			}, explode( '/', $p['path'] ) ) );
		}
		$out = ( $p['scheme'] ?? 'https' ) . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ) . $path;
		if ( isset( $p['query'] ) ) {
			$out .= '?' . preg_replace_callback( '/[^\x21-\x7e]/', static function ( $m ) {
				return rawurlencode( $m[0] );
			}, $p['query'] );
		}
		return $out;
	}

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
		// Viewers that wrap a document URL (Google Docs viewer, PDF.js, PDF-embed plugins).
		if ( preg_match( '#(?:docs\.google\.com/viewer|/viewer\.html|/pdfjs/|pdf-viewer)[^\s]*[?&](?:url|file|src)=([^&\s]+)#i', $url, $m ) ) {
			$inner = self::classify( urldecode( $m[1] ) );
			if ( $inner ) {
				return $inner;
			}
		}
		if ( preg_match( '#drive\.google\.com/(?:file/d/|open\?id=|uc\?(?:[^"\']*&)?id=)([A-Za-z0-9_-]+)#i', $url, $m ) ) {
			return array(
				'type'         => 'drive',
				'id'           => $m[1],
				'url'          => 'https://drive.google.com/file/d/' . $m[1] . '/view',
				'download_url' => 'https://drive.google.com/uc?export=download&id=' . $m[1],
			);
		}
		if ( preg_match( '#docs\.google\.com/(document|presentation|spreadsheets)/d/([A-Za-z0-9_-]+)#i', $url, $m ) ) {
			return array( 'type' => 'link', 'id' => $m[2], 'url' => 'https://docs.google.com/' . $m[1] . '/d/' . $m[2] . '/preview' );
		}
		if ( preg_match( '#books\.google\.[a-z.]+/#i', $url ) ) {
			return array( 'type' => 'link', 'url' => $url );
		}
		$url  = self::normalize_url( $url );
		$path = strtolower( rawurldecode( (string) parse_url( $url, PHP_URL_PATH ) ) );
		if ( preg_match( '#\.pdf$#', $path ) || preg_match( '#\.pdf(?:[?\#]|$)#i', $url ) ) {
			return array( 'type' => 'pdf', 'url' => $url );
		}
		if ( preg_match( '#\.(mp3|m4a|aac|ogg|oga|wav|flac)$#', $path ) ) {
			return array( 'type' => 'audio', 'url' => $url );
		}
		if ( preg_match( '#\.(mp4|m4v|webm|mov)$#', $path ) ) {
			return array( 'type' => 'video', 'url' => $url );
		}
		if ( preg_match( '#\.(docx?|pptx?|xlsx?|rtf|epub|zip)$#', $path ) ) {
			return array( 'type' => 'file', 'url' => $url );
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

		// <details>/<summary> accordions (not rendered by the app): flatten into a heading + its content.
		foreach ( iterator_to_array( $dom->getElementsByTagName( 'details' ) ) as $det ) {
			$div = $dom->createElement( 'div' );
			foreach ( iterator_to_array( $det->childNodes ) as $child ) {
				if ( 'summary' === strtolower( $child->nodeName ) ) {
					$h = $dom->createElement( 'h3' );
					$h->appendChild( $dom->createTextNode( trim( $child->textContent ) ) );
					$div->appendChild( $h );
				} else {
					$div->appendChild( $child );
				}
			}
			$det->parentNode->replaceChild( $div, $det );
		}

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
		// Links: files always become resource rows; any other link that is alone in its block
		// (menus of "Lecture 1", "Lecture 2"...) becomes a row too, and is removed from the HTML.
		$xp = new \DOMXPath( $dom );
		$home = function_exists( 'home_url' ) ? untrailingslashit( home_url() ) : '';
		foreach ( iterator_to_array( $xp->query( '//a[@href]' ) ) as $a ) {
			$href = trim( html_entity_decode( $a->getAttribute( 'href' ) ) );
			if ( $home && preg_match( '#^/(?!/)#', $href ) ) {
				$href = $home . $href; // Site-relative link.
			}
			if ( ! preg_match( '#^(https?:)?//#i', $href ) ) {
				continue;
			}
			$c     = self::classify( $href );
			$label = trim( preg_replace( '/\s+/u', ' ', $a->textContent ) );
			$alone = false;
			$par   = $a->parentNode;
			if ( $par && $par !== $root && in_array( strtolower( $par->nodeName ), array( 'p', 'li', 'div', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b' ), true ) ) {
				$alone = trim( preg_replace( '/\s+/u', ' ', $par->textContent ) ) === $label;
			}
			if ( ! $c && ! ( $alone && '' !== $label ) ) {
				continue; // Normal inline link: stays in the HTML.
			}
			$c = $c ?: array( 'type' => 'link', 'url' => ( 0 === strpos( $href, '//' ) ? 'https:' : '' ) . $href );
			$add( $c, $label );
			$node = $a;
			while ( $node->parentNode && $node->parentNode !== $root && '' === trim( preg_replace( '/\s+/u', '', str_replace( $node->textContent, '', $node->parentNode->textContent ) ) ) ) {
				$node = $node->parentNode;
			}
			$remove[] = $node;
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
