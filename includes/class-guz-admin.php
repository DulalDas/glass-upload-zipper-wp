<?php
/**
 * Admin page and ZIP download handler.
 *
 * @package GlassUploadZipper
 */

defined( 'ABSPATH' ) || exit;

class GUZ_Admin {

	const CAP = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_guz_download', array( __CLASS__, 'download' ) );
		add_action( 'admin_post_guz_save', array( __CLASS__, 'save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GUZ_DIR . 'glass-upload-zipper.php' ), array( __CLASS__, 'links' ) );
	}

	public static function links( $l ) {
		array_unshift( $l, '<a href="' . esc_url( admin_url( 'tools.php?page=glass-upload-zipper' ) ) . '">' . esc_html__( 'Open', 'glass-upload-zipper' ) . '</a>' );
		return $l;
	}

	public static function menu() {
		add_management_page( __( 'Upload Zipper', 'glass-upload-zipper' ), __( 'Upload Zipper', 'glass-upload-zipper' ), self::CAP, 'glass-upload-zipper', array( __CLASS__, 'page' ) );
	}

	public static function assets( $hook ) {
		if ( 'tools_page_glass-upload-zipper' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'guz-admin', GUZ_URL . 'assets/admin.css', array(), GUZ_VERSION );
	}

	private static function max_bytes() {
		$mb = (int) get_option( 'guz_max_mb', 500 );
		return max( 1, min( 5000, $mb ) ) * 1024 * 1024;
	}

	private static function human( $b ) {
		return size_format( $b, 1 );
	}

	/** Read a date field (Y-m-d) into a timestamp in the site timezone. */
	private static function date_ts( $v, $end = false ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ) {
			return null;
		}
		$tz = wp_timezone();
		$d  = date_create( $v . ( $end ? ' 23:59:59' : ' 00:00:00' ), $tz );
		return $d ? $d->getTimestamp() : null;
	}

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'glass-upload-zipper' ) );
		}
		$folders = GUZ_Scanner::folders();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		$ext  = isset( $_GET['ext'] ) ? sanitize_text_field( wp_unslash( $_GET['ext'] ) ) : '';
		$msg  = isset( $_GET['guz_msg'] ) ? sanitize_key( wp_unslash( $_GET['guz_msg'] ) ) : '';
		// phpcs:enable
		$exts = GUZ_Scanner::parse_exts( $ext );
		$f_ts = self::date_ts( $from );
		$t_ts = self::date_ts( $to, true );

		$rows = array();
		$tot_files = 0;
		$tot_size  = 0;
		foreach ( $folders as $f ) {
			$r             = GUZ_Scanner::files( $f['path'], $f_ts, $t_ts, $exts );
			$f['count']    = count( $r['files'] );
			$f['size']     = $r['total_size'];
			$f['trunc']    = $r['truncated'];
			$f['skipped']  = $r['skipped'];
			$rows[]        = $f;
			$tot_files    += $f['count'];
			$tot_size     += $f['size'];
		}
		$max = self::max_bytes();
		echo '<div class="wrap"><div class="gl-wrap">';
		echo '<h1>' . esc_html__( 'Upload Zipper', 'glass-upload-zipper' ) . '</h1>';
		echo '<p class="gl-sub">' . esc_html__( 'Download all files that visitors uploaded through your forms as one ZIP.', 'glass-upload-zipper' ) . '</p>';
		$notes = array(
			'saved'  => array( 'ok', __( 'Settings saved.', 'glass-upload-zipper' ) ),
			'none'   => array( 'err', __( 'Nothing to download. Pick at least one folder that has matching files.', 'glass-upload-zipper' ) ),
			'big'    => array( 'err', __( 'The selected files are larger than your size limit. Narrow the dates or raise the limit below.', 'glass-upload-zipper' ) ),
			'nozip'  => array( 'err', __( 'Your server has no ZIP support (PHP ZipArchive). Ask your host to enable the zip extension.', 'glass-upload-zipper' ) ),
			'failed' => array( 'err', __( 'Could not create the ZIP file. Check that your server can write temporary files.', 'glass-upload-zipper' ) ),
		);
		if ( isset( $notes[ $msg ] ) ) {
			echo '<div class="gl-note ' . esc_attr( $notes[ $msg ][0] ) . '">' . esc_html( $notes[ $msg ][1] ) . '</div>';
		}
		echo '<div class="gl-grid" style="margin-bottom:16px">';
		echo '<div class="gl-stat"><b>' . esc_html( (string) count( $folders ) ) . '</b><span>' . esc_html__( 'Upload folders found', 'glass-upload-zipper' ) . '</span></div>';
		echo '<div class="gl-stat"><b>' . esc_html( number_format_i18n( $tot_files ) ) . '</b><span>' . esc_html__( 'Matching files', 'glass-upload-zipper' ) . '</span></div>';
		echo '<div class="gl-stat"><b>' . esc_html( self::human( $tot_size ) ) . '</b><span>' . esc_html__( 'Total size', 'glass-upload-zipper' ) . '</span></div>';
		echo '</div>';

		// Filters.
		echo '<form method="get" class="gl-card"><input type="hidden" name="page" value="glass-upload-zipper">';
		echo '<h2>' . esc_html__( 'Filter files', 'glass-upload-zipper' ) . '</h2><div class="gl-grid">';
		echo '<div><label for="guz-from">' . esc_html__( 'Uploaded from', 'glass-upload-zipper' ) . '</label><input type="date" id="guz-from" name="from" value="' . esc_attr( $from ) . '"></div>';
		echo '<div><label for="guz-to">' . esc_html__( 'Uploaded until', 'glass-upload-zipper' ) . '</label><input type="date" id="guz-to" name="to" value="' . esc_attr( $to ) . '"></div>';
		echo '<div><label for="guz-ext">' . esc_html__( 'File types (optional)', 'glass-upload-zipper' ) . '</label><input type="text" id="guz-ext" name="ext" placeholder="pdf, jpg, docx" value="' . esc_attr( $ext ) . '"></div>';
		echo '</div><p><button class="gl-btn alt" type="submit">' . esc_html__( 'Apply filters', 'glass-upload-zipper' ) . '</button></p></form>';

		// Folders and download.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gl-card">';
		wp_nonce_field( 'guz_download' );
		echo '<input type="hidden" name="action" value="guz_download"><input type="hidden" name="from" value="' . esc_attr( $from ) . '"><input type="hidden" name="to" value="' . esc_attr( $to ) . '"><input type="hidden" name="ext" value="' . esc_attr( $ext ) . '">';
		echo '<h2>' . esc_html__( 'Choose folders', 'glass-upload-zipper' ) . '</h2>';
		if ( ! $rows ) {
			echo '<p class="gl-sub">' . esc_html__( 'No form upload folders found yet. They appear after a visitor uploads a file through a supported form. You can also add your own folder below.', 'glass-upload-zipper' ) . '</p>';
		} else {
			echo '<table><thead><tr><th style="width:36px"></th><th>' . esc_html__( 'Source', 'glass-upload-zipper' ) . '</th><th>' . esc_html__( 'Folder', 'glass-upload-zipper' ) . '</th><th>' . esc_html__( 'Files', 'glass-upload-zipper' ) . '</th><th>' . esc_html__( 'Size', 'glass-upload-zipper' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				echo '<tr><td><input type="checkbox" name="folders[]" value="' . esc_attr( $r['rel'] ) . '"' . ( $r['count'] ? ' checked' : ' disabled' ) . ' aria-label="' . esc_attr( $r['label'] ) . '"></td>';
				echo '<td>' . esc_html( $r['label'] ) . '</td><td><code>' . esc_html( $r['rel'] ) . '</code></td><td>' . esc_html( number_format_i18n( $r['count'] ) ) . ( $r['trunc'] ? ' +' : '' ) . '</td><td>' . esc_html( self::human( $r['size'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			echo '<p style="margin-top:16px"><button class="gl-btn" type="submit">' . esc_html__( 'Download selected as ZIP', 'glass-upload-zipper' ) . '</button> <span class="gl-pill">' . esc_html( sprintf( /* translators: %s: size */ __( 'Limit: %s', 'glass-upload-zipper' ), self::human( $max ) ) ) . '</span></p>';
		}
		echo '</form>';

		// Settings.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="gl-card">';
		wp_nonce_field( 'guz_save' );
		echo '<input type="hidden" name="action" value="guz_save"><h2>' . esc_html__( 'Settings', 'glass-upload-zipper' ) . '</h2>';
		echo '<label for="guz-custom">' . esc_html__( 'Extra folders inside wp-content/uploads (one per line, for example my-form-files)', 'glass-upload-zipper' ) . '</label>';
		echo '<textarea id="guz-custom" name="custom" rows="3">' . esc_textarea( (string) get_option( 'guz_custom_folders', '' ) ) . '</textarea>';
		echo '<label for="guz-max">' . esc_html__( 'Maximum ZIP size in MB', 'glass-upload-zipper' ) . '</label><input type="number" id="guz-max" name="max_mb" min="1" max="5000" value="' . esc_attr( (string) (int) get_option( 'guz_max_mb', 500 ) ) . '" style="max-width:160px">';
		echo '<p><button class="gl-btn alt" type="submit">' . esc_html__( 'Save settings', 'glass-upload-zipper' ) . '</button></p></form>';
		echo '<p class="gl-credit">Created by <a href="https://www.facebook.com/share/1CJkZsQtna/" target="_blank" rel="noopener noreferrer">Dulal Das</a></p>';
		echo '</div></div>';
	}

	public static function save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'glass-upload-zipper' ), 403 );
		}
		check_admin_referer( 'guz_save' );
		$lines = array();
		$raw   = isset( $_POST['custom'] ) ? sanitize_textarea_field( wp_unslash( $_POST['custom'] ) ) : '';
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $l ) {
			$c = GUZ_Scanner::clean_relative( $l );
			if ( '' !== $c ) {
				$lines[] = $c;
			}
		}
		update_option( 'guz_custom_folders', implode( "\n", array_unique( $lines ) ), false );
		$mb = isset( $_POST['max_mb'] ) ? absint( $_POST['max_mb'] ) : 500;
		update_option( 'guz_max_mb', max( 1, min( 5000, $mb ) ), false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'glass-upload-zipper', 'guz_msg' => 'saved' ), admin_url( 'tools.php' ) ) );
		exit;
	}

	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'glass-upload-zipper', 'guz_msg' => $msg ), admin_url( 'tools.php' ) ) );
		exit;
	}

	public static function download() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'glass-upload-zipper' ), 403 );
		}
		check_admin_referer( 'guz_download' );
		if ( ! class_exists( 'ZipArchive' ) ) {
			self::back( 'nozip' );
		}
		$allowed = array();
		foreach ( GUZ_Scanner::folders() as $f ) {
			$allowed[ $f['rel'] ] = $f;
		}
		$want = isset( $_POST['folders'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['folders'] ) ) : array();
		$from = isset( $_POST['from'] ) ? self::date_ts( sanitize_text_field( wp_unslash( $_POST['from'] ) ) ) : null;
		$to   = isset( $_POST['to'] ) ? self::date_ts( sanitize_text_field( wp_unslash( $_POST['to'] ) ), true ) : null;
		$exts = GUZ_Scanner::parse_exts( isset( $_POST['ext'] ) ? sanitize_text_field( wp_unslash( $_POST['ext'] ) ) : '' );

		$jobs  = array();
		$total = 0;
		foreach ( $want as $rel ) {
			if ( ! isset( $allowed[ $rel ] ) ) {
				continue; // Only folders the scanner itself approved.
			}
			$r = GUZ_Scanner::files( $allowed[ $rel ]['path'], $from, $to, $exts );
			if ( $r['files'] ) {
				$jobs[ $rel ] = $r['files'];
				$total       += $r['total_size'];
			}
		}
		if ( ! $jobs ) {
			self::back( 'none' );
		}
		if ( $total > self::max_bytes() ) {
			self::back( 'big' );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$tmp = wp_tempnam( 'guz-zip' );
		$zip = new ZipArchive();
		if ( ! $tmp || true !== $zip->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			self::back( 'failed' );
		}
		$manifest = "folder,file,size_bytes,modified\n";
		$used     = array();
		foreach ( $jobs as $rel => $files ) {
			foreach ( $files as $f ) {
				$name = str_replace( '/', '_', $rel ) . '/' . $f['rel'];
				$base = $name;
				$i    = 2;
				while ( isset( $used[ strtolower( $name ) ] ) ) {
					$info = pathinfo( $base );
					$name = ( '.' === $info['dirname'] ? '' : $info['dirname'] . '/' ) . $info['filename'] . '-' . $i++ . ( isset( $info['extension'] ) ? '.' . $info['extension'] : '' );
				}
				$used[ strtolower( $name ) ] = 1;
				$zip->addFile( $f['path'], $name );
				$cell      = '"' . str_replace( '"', '""', ltrim( preg_replace( '/^[=+\-@\t\r]/', "'$0", $name ) ) ) . '"';
				$manifest .= '"' . str_replace( '"', '""', $rel ) . '",' . $cell . ',' . $f['size'] . ',' . gmdate( 'Y-m-d H:i:s', $f['mtime'] ) . "\n";
			}
		}
		$zip->addFromString( 'manifest.csv', $manifest );
		if ( ! $zip->close() || ! file_exists( $tmp ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP_Filesystem.FileSystemWritesDisallowed
			self::back( 'failed' );
		}
		$fname = sanitize_file_name( 'form-uploads-' . wp_date( 'Y-m-d-His' ) . '.zip' );
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $fname . '"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $tmp ); // phpcs:ignore WordPress.WP_Filesystem.FileSystemReadsDisallowed
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP_Filesystem.FileSystemWritesDisallowed
		exit;
	}
}
