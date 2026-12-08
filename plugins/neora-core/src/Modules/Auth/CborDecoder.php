<?php
/**
 * Neora Core — Minimal RFC 8949 CBOR Decoder for WebAuthn / COSE.
 *
 * @package NeoraStudio\NeoraCore\Modules\Auth
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Auth;

use RuntimeException;

final class CborDecoder {

	private const MAX_DEPTH = 16;
	private const MAX_ITEMS = 512;

	private string $data;
	private int $length;
	private int $offset = 0;

	private function __construct( string $data ) {
		$this->data   = $data;
		$this->length = strlen( $data );
	}

	/**
	 * Decode a single CBOR item from binary bytes.
	 *
	 * @throws RuntimeException On malformed or oversized CBOR input.
	 */
	public static function decode( string $bytes ): mixed {
		if ( '' === $bytes || strlen( $bytes ) > 65536 ) {
			throw new RuntimeException( 'Invalid CBOR payload size.' );
		}

		$decoder = new self( $bytes );
		$value   = $decoder->read_item( 0 );

		if ( $decoder->offset !== $decoder->length ) {
			throw new RuntimeException( 'Trailing bytes in CBOR payload.' );
		}

		return $value;
	}

	private function read_item( int $depth ): mixed {
		if ( $depth > self::MAX_DEPTH ) {
			throw new RuntimeException( 'CBOR nesting depth exceeded.' );
		}

		$initial = $this->read_uint8();
		$major   = $initial >> 5;
		$info    = $initial & 0x1F;

		if ( 31 === $info ) {
			throw new RuntimeException( 'Indefinite-length CBOR items are not supported.' );
		}

		return match ( $major ) {
			0 => $this->read_unsigned( $info ),
			1 => -1 - $this->read_unsigned( $info ),
			2 => $this->read_bytes( $this->read_length( $info ) ),
			3 => $this->read_bytes( $this->read_length( $info ) ),
			4 => $this->read_array( $this->read_length( $info ), $depth + 1 ),
			5 => $this->read_map( $this->read_length( $info ), $depth + 1 ),
			6 => $this->skip_tag_and_read( $info, $depth ),
			7 => $this->read_simple( $info ),
			default => throw new RuntimeException( 'Unsupported CBOR major type.' ),
		};
	}

	private function skip_tag_and_read( int $info, int $depth ): mixed {
		$this->read_unsigned( $info );
		return $this->read_item( $depth + 1 );
	}

	private function read_simple( int $info ): mixed {
		return match ( $info ) {
			20 => false,
			21 => true,
			22 => null,
			default => throw new RuntimeException( 'Unsupported CBOR simple value.' ),
		};
	}

	private function read_length( int $info ): int {
		$val = $this->read_unsigned( $info );
		if ( $val < 0 || $val > 65536 ) {
			throw new RuntimeException( 'CBOR length out of bounds.' );
		}
		return $val;
	}

	private function read_unsigned( int $info ): int {
		if ( $info < 24 ) {
			return $info;
		}
		if ( 24 === $info ) {
			return $this->read_uint8();
		}
		if ( 25 === $info ) {
			$bytes = $this->read_bytes( 2 );
			$unp   = unpack( 'n', $bytes );
			return (int) ( $unp[1] ?? 0 );
		}
		if ( 26 === $info ) {
			$bytes = $this->read_bytes( 4 );
			$unp   = unpack( 'N', $bytes );
			return (int) ( $unp[1] ?? 0 );
		}
		if ( 27 === $info ) {
			$bytes = $this->read_bytes( 8 );
			$unp   = unpack( 'J', $bytes );
			$val   = $unp[1] ?? 0;
			if ( ! is_int( $val ) || $val < 0 ) {
				throw new RuntimeException( 'CBOR uint64 overflow.' );
			}
			return $val;
		}

		throw new RuntimeException( 'Invalid CBOR additional info.' );
	}

	/**
	 * @return array<int, mixed>
	 */
	private function read_array( int $count, int $depth ): array {
		if ( $count > self::MAX_ITEMS ) {
			throw new RuntimeException( 'CBOR array too large.' );
		}

		$out = [];
		for ( $i = 0; $i < $count; ++$i ) {
			$out[] = $this->read_item( $depth );
		}
		return $out;
	}

	/**
	 * @return array<int|string, mixed>
	 */
	private function read_map( int $count, int $depth ): array {
		if ( $count > self::MAX_ITEMS ) {
			throw new RuntimeException( 'CBOR map too large.' );
		}

		$out = [];
		for ( $i = 0; $i < $count; ++$i ) {
			$key = $this->read_item( $depth );
			if ( ! is_int( $key ) && ! is_string( $key ) ) {
				throw new RuntimeException( 'CBOR map keys must be int or string.' );
			}
			$out[ $key ] = $this->read_item( $depth );
		}
		return $out;
	}

	private function read_uint8(): int {
		if ( $this->offset >= $this->length ) {
			throw new RuntimeException( 'Unexpected end of CBOR data.' );
		}
		$val = ord( $this->data[ $this->offset ] );
		++$this->offset;
		return $val;
	}

	private function read_bytes( int $len ): string {
		if ( $len < 0 || ( $this->offset + $len ) > $this->length ) {
			throw new RuntimeException( 'Unexpected end of CBOR bytes.' );
		}
		$slice         = substr( $this->data, $this->offset, $len );
		$this->offset += $len;
		return $slice;
	}
}
