<?php
/**
 * The download log shows each entry's permanent number, finds an entry by
 * "#<number>" and sorts by date both ways (1.0.0).
 */
class LogEntryNumberTest extends WP_UnitTestCase {

	private int $download_id;
	/** @var int[] Entry IDs, oldest first. */
	private array $entries = array();

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->download_id = self::factory()->post->create( array( 'post_type' => 'isoft_fmf_file' ) );
		// Inserted out of date order: an imported old row gets a higher ID.
		foreach ( array( '2026-03-01 10:00:00', '2026-01-01 10:00:00', '2026-02-01 10:00:00' ) as $when ) {
			$wpdb->insert(
				$wpdb->prefix . 'isoft_fmf_download_log',
				array(
					'download_id'   => $this->download_id,
					'file_id'       => 0,
					'downloaded_at' => $when,
					'log_date'      => substr( $when, 0, 10 ),
				)
			);
			$this->entries[ $when ] = (int) $wpdb->insert_id;
		}
	}

	private function dates( string $order ): array {
		$rows = ISOFT_FMF_Log_Access::page( $this->download_id, '', 10, 0, $order )['rows'];
		return array_map( static fn( $row ) => substr( $row->downloaded_at, 0, 10 ), $rows );
	}

	public function test_newest_first_by_default_and_oldest_first_on_request(): void {
		$this->assertSame( array( '2026-03-01', '2026-02-01', '2026-01-01' ), $this->dates( 'desc' ) );
		$this->assertSame( array( '2026-01-01', '2026-02-01', '2026-03-01' ), $this->dates( 'asc' ) );
		$this->assertSame( $this->dates( 'desc' ), $this->dates( 'anything else' ) );
	}

	public function test_rows_carry_their_permanent_number(): void {
		$rows = ISOFT_FMF_Log_Access::page( $this->download_id, '', 10, 0 )['rows'];

		$this->assertSame( $this->entries['2026-03-01 10:00:00'], (int) $rows[0]->id );
	}

	public function test_hash_number_finds_one_entry(): void {
		$wanted = $this->entries['2026-02-01 10:00:00'];

		$page = ISOFT_FMF_Log_Access::page( 0, '#' . $wanted, 10, 0 );
		$this->assertSame( 1, $page['total'] );
		$this->assertSame( $wanted, (int) $page['rows'][0]->id );

		$this->assertSame( 1, ISOFT_FMF_Log_Access::page( 0, '# ' . $wanted, 10, 0 )['total'] );
		$this->assertSame( 0, ISOFT_FMF_Log_Access::page( 0, '#999999999', 10, 0 )['total'] );
	}

	public function test_the_rest_route_passes_the_order(): void {
		$request = new WP_REST_Request( 'GET', '/isoft-fm-foundation/v1/logs' );
		$request->set_param( 'download_id', $this->download_id );
		$request->set_param( 'order', 'asc' );

		$items = rest_get_server()->dispatch( $request )->get_data()['items'];

		$this->assertSame( $this->entries['2026-01-01 10:00:00'], (int) $items[0]->id );
	}
}
