<?php
defined( 'ABSPATH' ) || exit;

/**
 * The download log in WordPress's privacy tools (Tools > Export Personal
 * Data and Erase Personal Data). A person's rows are those with their user
 * ID. Erasing keeps the row, so download counts and statistics stay right,
 * and removes who it was: user, login, IP address, user agent and referer.
 */
class ISOFT_FMF_Privacy {

	private const PAGE = 500;

	public function register_hooks(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
		add_action( 'admin_init', array( $this, 'add_policy_text' ) );
	}

	/**
	 * @param array<string, array<string, mixed>> $exporters Registered exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_exporter( array $exporters ): array {
		$exporters['isoft-fm-foundation'] = array(
			'exporter_friendly_name' => __( 'Download log', 'isoft-fm-foundation' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * @param array<string, array<string, mixed>> $erasers Registered erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_eraser( array $erasers ): array {
		$erasers['isoft-fm-foundation'] = array(
			'eraser_friendly_name' => __( 'Download log', 'isoft-fm-foundation' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	public function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'I-Soft File Manager: Foundation', 'isoft-fm-foundation' ),
			wp_kses_post(
				'<p>' . __( 'When someone downloads a file, the site records which file, when, and, for a signed-in visitor, their user name. If detailed logging is turned on, it also records the IP address, the browser\'s user agent and the page the download came from. Entries are deleted after the number of days set under Settings. A person can ask for their entries with the site\'s personal data export, and have them removed with the personal data erasure; the download itself stays counted.', 'isoft-fm-foundation' ) . '</p>'
			)
		);
	}

	/**
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( string $email, int $page = 1 ): array {
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		global $wpdb;
		$page = max( 1, $page );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy export from the custom log table, paged.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, download_id, file_id, ip_address, user_agent, referer, downloaded_at FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d',
				$wpdb->prefix . 'isoft_fmf_download_log',
				$user->ID,
				self::PAGE,
				( $page - 1 ) * self::PAGE
			)
		);
		$rows = is_array( $rows ) ? $rows : array();

		$data = array();
		foreach ( $rows as $row ) {
			$fields = array(
				array(
					'name'  => __( 'Download', 'isoft-fm-foundation' ),
					'value' => get_the_title( (int) $row->download_id ),
				),
				array(
					'name'  => __( 'Date', 'isoft-fm-foundation' ),
					'value' => (string) $row->downloaded_at,
				),
			);
			foreach ( array(
				'ip_address' => __( 'IP address', 'isoft-fm-foundation' ),
				'user_agent' => __( 'User agent', 'isoft-fm-foundation' ),
				'referer'    => __( 'Referer', 'isoft-fm-foundation' ),
			) as $column => $label ) {
				if ( ! empty( $row->$column ) ) {
					$fields[] = array(
						'name'  => $label,
						'value' => (string) $row->$column,
					);
				}
			}
			$data[] = array(
				'group_id'    => 'isoft-fmf-download-log',
				'group_label' => __( 'Downloads', 'isoft-fm-foundation' ),
				'item_id'     => 'isoft-fmf-download-' . (int) $row->id,
				'data'        => $fields,
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE,
		);
	}

	/**
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( string $email, int $page = 1 ): array {
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		global $wpdb;
		// Always the first page: erased rows no longer match.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy erasure in the custom log table, in batches.
		$changed = (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET user_id = NULL, user_login = NULL, ip_address = NULL, user_agent = NULL, referer = NULL WHERE user_id = %d LIMIT %d',
				$wpdb->prefix . 'isoft_fmf_download_log',
				$user->ID,
				self::PAGE
			)
		);

		return array(
			'items_removed'  => $changed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $changed < self::PAGE,
		);
	}
}
