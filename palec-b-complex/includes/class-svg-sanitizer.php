<?php
/**
 * SVG sanitizer: keeps known drawing elements, drops everything else.
 *
 * Works on the parsed document, so encoded values (&#106;avascript:) are seen
 * the same way a browser sees them.
 *
 * @package Palec_B_Complex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SVG sanitizer.
 */
class Palec_SVG_Sanitizer {

	const NS_SVG   = 'http://www.w3.org/2000/svg';
	const NS_XLINK = 'http://www.w3.org/1999/xlink';
	const NS_XML   = 'http://www.w3.org/XML/1998/namespace';

	/**
	 * Allowed elements. No script, foreignObject, handler, iframe etc.
	 */
	const ELEMENTS = array(
		'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'a', 'switch', 'view', 'style',
		'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'image',
		'text', 'tspan', 'textPath',
		'linearGradient', 'radialGradient', 'stop', 'pattern', 'clipPath', 'mask', 'marker', 'filter',
		'feBlend', 'feColorMatrix', 'feComponentTransfer', 'feComposite', 'feConvolveMatrix', 'feDiffuseLighting',
		'feDisplacementMap', 'feDistantLight', 'feDropShadow', 'feFlood', 'feFuncA', 'feFuncB', 'feFuncG', 'feFuncR',
		'feGaussianBlur', 'feImage', 'feMerge', 'feMergeNode', 'feMorphology', 'feOffset', 'fePointLight',
		'feSpecularLighting', 'feSpotLight', 'feTile', 'feTurbulence',
		'animate', 'animateMotion', 'animateTransform', 'mpath', 'set',
	);

	/**
	 * Clean SVG markup.
	 *
	 * @param string $svg Raw markup.
	 * @return string Empty string when the file cannot be made safe.
	 */
	public static function sanitize( $svg ) {
		if ( ! class_exists( 'DOMDocument' ) || '' === trim( (string) $svg ) ) {
			return '';
		}

		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $doc->loadXML( trim( $svg ), LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded || ! $doc->documentElement ) {
			return '';
		}

		// Entities can hide or multiply content; there is no safe use for them here.
		if ( $doc->doctype && $doc->doctype->entities && $doc->doctype->entities->length > 0 ) {
			return '';
		}

		// Browsers do not draw an SVG file without the namespace: add it and parse again.
		$root = $doc->documentElement;
		if ( 'svg' === $root->nodeName && null === $root->namespaceURI ) {
			$fixed = preg_replace( '/^<svg\b/', '<svg xmlns="' . self::NS_SVG . '"', $doc->saveXML( $root ), 1 );
			return self::sanitize( $fixed );
		}

		if ( 'svg' !== $root->localName || self::NS_SVG !== $root->namespaceURI ) {
			return '';
		}

		self::clean_element( $root );

		// Saving the root alone leaves out the doctype and processing instructions around it.
		$clean = $doc->saveXML( $root );
		if ( ! is_string( $clean ) || preg_match( '/<\?(?:php|=)/i', $clean ) ) {
			return '';
		}

		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . self::to_utf8( $doc, $clean ) . "\n";
	}

	/**
	 * The DOM saves in the encoding of the source file.
	 *
	 * @param DOMDocument $doc    Document.
	 * @param string      $markup Saved markup.
	 * @return string
	 */
	private static function to_utf8( DOMDocument $doc, $markup ) {
		$encoding = strtoupper( (string) $doc->encoding );
		if ( '' === $encoding || 'UTF-8' === $encoding ) {
			return $markup;
		}
		$doc->encoding = 'UTF-8';
		return (string) $doc->saveXML( $doc->documentElement );
	}

	/**
	 * Clean one element and everything inside it.
	 *
	 * @param DOMElement $element Element.
	 */
	private static function clean_element( DOMElement $element ) {
		foreach ( iterator_to_array( $element->attributes ) as $attribute ) {
			if ( ! self::is_safe_attribute( $element, $attribute ) ) {
				$element->removeAttributeNode( $attribute );
			}
		}

		foreach ( iterator_to_array( $element->childNodes ) as $child ) {
			if ( $child instanceof DOMElement ) {
				if ( self::is_safe_element( $child ) ) {
					self::clean_element( $child );
				} else {
					$element->removeChild( $child );
				}
			} elseif ( ! $child instanceof DOMText ) { // CDATA is a DOMText too.
				$element->removeChild( $child );
			}
		}
	}

	/**
	 * Whether an element may stay.
	 *
	 * @param DOMElement $element Element.
	 * @return bool
	 */
	private static function is_safe_element( DOMElement $element ) {
		if ( self::NS_SVG !== $element->namespaceURI || ! in_array( $element->localName, self::ELEMENTS, true ) ) {
			return false;
		}

		if ( 'style' === $element->localName ) {
			return self::is_safe_css( $element->textContent );
		}

		// An animation could write a script into a link after the check.
		$target = strtolower( trim( $element->getAttribute( 'attributeName' ) ) );
		return ! preg_match( '/href|^on/', $target );
	}

	/**
	 * Whether an attribute may stay.
	 *
	 * @param DOMElement $element   Owner.
	 * @param DOMAttr    $attribute Attribute.
	 * @return bool
	 */
	private static function is_safe_attribute( DOMElement $element, DOMAttr $attribute ) {
		$name  = strtolower( $attribute->localName );
		$space = (string) $attribute->namespaceURI;

		if ( ! in_array( $space, array( '', self::NS_XLINK, self::NS_XML ), true ) ) {
			return false; // Editor data (Inkscape, Sketch...).
		}
		if ( 0 === strpos( $name, 'on' ) || 'base' === $name ) {
			return false;
		}
		if ( 'href' === $name || 'src' === $name ) {
			return self::is_safe_link( $element->localName, $attribute->value );
		}

		return self::is_safe_css( $attribute->value );
	}

	/**
	 * Whether a link target is safe for the element.
	 *
	 * @param string $element Element name.
	 * @param string $url     Target.
	 * @return bool
	 */
	private static function is_safe_link( $element, $url ) {
		// Browsers ignore control characters and spaces inside the scheme.
		$url = preg_replace( '/[\x00-\x20]+/', '', $url );

		if ( '' === $url || '#' === $url[0] ) {
			return true;
		}
		if ( 'a' === $element ) {
			return (bool) preg_match( '#^(?:https?://|mailto:|tel:|/)#i', $url );
		}
		if ( 'image' === $element || 'feImage' === $element ) {
			return (bool) preg_match( '#^data:image/(?:png|jpe?g|gif|webp);base64,#i', $url );
		}
		return false;
	}

	/**
	 * Whether CSS (or a presentation attribute) loads nothing from elsewhere.
	 *
	 * @param string $css CSS.
	 * @return bool
	 */
	private static function is_safe_css( $css ) {
		if ( preg_match( '/@import|javascript:|expression\s*\(|-moz-binding|behavior\s*:/i', $css ) ) {
			return false;
		}
		if ( false === stripos( $css, 'url' ) && false === strpos( $css, '\\' ) ) {
			return true;
		}
		if ( false !== strpos( $css, '\\' ) && preg_match( '/\\\\[0-9a-f]/i', $css ) ) {
			return false; // Escaped letters could spell url( or @import.
		}

		preg_match_all( '/url\s*\(\s*["\']?\s*([^"\')]*)/i', $css, $matches );
		foreach ( $matches[1] as $url ) {
			if ( ! preg_match( '#^(?:\#|data:(?:image/(?:png|jpe?g|gif|webp)|font/|application/(?:x-)?font))#i', $url ) ) {
				return false;
			}
		}
		return true;
	}
}
