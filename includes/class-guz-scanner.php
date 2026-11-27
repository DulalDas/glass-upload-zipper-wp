<?php
/**
 * Finds upload folders created by form plugins and lists their files safely.
 *
 * @package GlassUploadZipper
 */

defined( 'ABSPATH' ) || exit;

class GUZ_Scanner {

	/** File types that are never packed into a ZIP. */
	const BLOCKED_EXT = array( 'php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'htaccess', 'htpasswd', 'ini', 'user', 'sh', 'cgi', 'pl', 'exe', 'bat', 'cmd', 'dll' );

	/**
	 * Known form plugin folders, relative to the uploads base directory.
	 *
	 * @return array<string,string> folder => label
	 */
	public static function known_folders() {
		$known = array(
			'fluentform'       => 'Fluent Forms',
			'wpforms'          => 'WPForms',
			'forminator'       => 'Forminator',
			'gravity_forms'    => 'Gravity Forms',
			'ninja-forms'      => 'Ninja Forms',
			'wpcf7_uploads'    => 'Contact Form 7 (with add-on)',
			'cf7-uploads'      => 'Contact Form 7 (with add-on)',
			'formidable'       => 'Formidable Forms',
			'everest_forms'    => 'Everest Forms',
			'metform'          => 'MetForm',
			'jet-form-builder' => 'JetFormBuilder',
		);
		/**
		 * Filter the list of known form upload folders.
		 *
		 * @param array $known folder => label.
		 */
		return apply_filters( 'guz_known_folders', $known );
	}

	/**
	 * Custom folders saved by the admin.
	 *
	 * @return array<int,string>
	 */
	public static function custom_folders() {
		$raw = get_option( 'guz_custom_folders', '' );
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$clean = self::clean_relative( $line );
			if ( '' !== $clean ) {
				$out[] = $clean;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Normalise a user supplied relative folder. Returns '' if unsafe.
	 *
	 * @param string $rel Relative path under uploads.
	 * @return string
	 */
	public static function clean_relative( $rel ) {
		$rel = str_replace( '\\', '/', (string) $rel );
		$rel = trim( $rel, "/ \t" );
		if ( '' === $rel || false !== strpos( $rel, "\0" ) ) {
			return '';
		}
		foreach ( explode( '/', $rel ) as $seg ) {
			if ( '' === $seg || '.' === $seg || '..' === $seg ) {
				return '';
			}
		}
		return $rel;
	}

	/**
	 * Absolute path for a relative folder, only if it is a real directory inside uploads.
	 *
	 * @param string $rel Relative folder.
	 * @return string Empty if not valid.
	 */
	public static function resolve( $rel ) {
		$rel = self::clean_relative( $rel );
		if ( '' === $rel ) {
			return '';
		}
		$up   = wp_get_upload_dir();
		$base = realpath( $up['basedir'] );
		$path = realpath( $base . '/' . $rel );
		if ( ! $base || ! $path || ! is_dir( $path ) ) {
			return '';
		}
		if ( 0 !== strpos( $path . DIRECTORY_SEPARATOR, $base . DIRECTORY_SEPARATOR ) ) {
			return '';
		}
		return $path;
	}

	/**
	 * All folders that exist: known first, then custom.
	 *
	 * @return array<int,array{rel:string,label:string,path:string}>
	 */
	public static function folders() {
		$list = array();
		foreach ( self::known_folders() as $rel => $label ) {
			$p = self::resolve( $rel );
			if ( $p ) {
				$list[ $rel ] = array( 'rel' => $rel, 'label' => $label, 'path' => $p );
			}
		}
		foreach ( self::custom_folders() as $rel ) {
			$p = self::resolve( $rel );
			if ( $p && ! isset( $list[ $rel ] ) ) {
				$list[ $rel ] = array( 'rel' => $rel, 'label' => __( 'Custom folder', 'glass-upload-zipper' ), 'path' => $p );
			}
		}
		return array_values( $list );
	}

	/**
	 * List files in a folder.
	 *
	 * @param string   $path  Absolute folder path.
	 * @param int|null $from  Unix time, only files modified at or after.
	 * @param int|null $to    Unix time, only files modified at or before.
	 * @param string[] $exts  Lowercase extensions to keep, empty for all.
	 * @param int      $limit Max files to return (safety).
	 * @return array{files:array,total_size:int,truncated:bool,skipped:int}
	 */
	public static function files( $path, $from = null, $to = null, array $exts = array(), $limit = 20000 ) {
		$files   = array();
		$size    = 0;
		$skipped = 0;
		$trunc   = false;
		if ( ! is_dir( $path ) ) {
			return compact( 'files' ) + array( 'total_size' => 0, 'truncated' => false, 'skipped' => 0 );
		}
		try {
			$it = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY
			);
			foreach ( $it as $f ) {
				if ( ! $f->isFile() || $f->isLink() ) {
					continue;
				}
				$name = $f->getFilename();
				$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
				if ( 0 === strpos( $name, '.' ) || in_array( $ext, self::BLOCKED_EXT, true ) || 'index.html' === $name ) {
					++$skipped;
					continue;
				}
				if ( $exts && ! in_array( $ext, $exts, true ) ) {
					continue;
				}
				$m = $f->getMTime();
				if ( ( null !== $from && $m < $from ) || ( null !== $to && $m > $to ) ) {
					continue;
				}
				if ( count( $files ) >= $limit ) {
					$trunc = true;
					break;
				}
				$real = $f->getRealPath();
				if ( ! $real || 0 !== strpos( $real, $path ) ) {
					continue;
				}
				$s       = (int) $f->getSize();
				$size   += $s;
				$files[] = array(
					'path'  => $real,
					'rel'   => ltrim( str_replace( '\\', '/', substr( $real, strlen( $path ) ) ), '/' ),
					'size'  => $s,
					'mtime' => $m,
				);
			}
		} catch ( Exception $e ) {
			$trunc = true;
		}
		return array( 'files' => $files, 'total_size' => $size, 'truncated' => $trunc, 'skipped' => $skipped );
	}

	/**
	 * Parse a comma separated extension list.
	 *
	 * @param string $raw Raw text.
	 * @return string[]
	 */
	public static function parse_exts( $raw ) {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', strtolower( (string) $raw ) ) as $e ) {
			$e = ltrim( preg_replace( '/[^a-z0-9.]/', '', $e ), '.' );
			if ( '' !== $e && ! in_array( $e, self::BLOCKED_EXT, true ) ) {
				$out[] = $e;
			}
		}
		return array_values( array_unique( $out ) );
	}
}
