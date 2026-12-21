<?php
/**
 * isoft_fmf_set_file_created_at() (1.0.1, feature file_created_at): an
 * importer repairs the date a file was added, the date its card shows.
 */

class FileCreatedAtTest extends WP_UnitTestCase {

	/** One file row on a draft download; returns [download, file]. */
	private function file(): array {
		$download = (int) isoft_fmf_create_draft_download( array( 'title' => 'Dated' ) );
		$file     = (int) ( new ISOFT_FMF_Files_Service() )->add_external( $download, 'https://example.org/act.pdf' );
		return array( $download, $file );
	}

	public function test_it_sets_the_date_and_the_card_reads_it(): void {
		list( , $file ) = $this->file();

		$this->assertTrue( isoft_fmf_set_file_created_at( $file, '2015-06-04 09:30:00' ) );

		$this->assertSame( '2015-06-04 09:30:00', ( new ISOFT_FMF_File_Manager() )->get_file( $file )->created_at );
	}

	public function test_setting_the_same_date_again_changes_nothing(): void {
		list( , $file ) = $this->file();
		isoft_fmf_set_file_created_at( $file, '2020-01-15 00:00:00' );

		$this->assertTrue( isoft_fmf_set_file_created_at( $file, '2020-01-15 00:00:00' ) );
		$this->assertSame( '2020-01-15 00:00:00', ( new ISOFT_FMF_File_Manager() )->get_file( $file )->created_at );
	}

	public function test_it_announces_the_change_once(): void {
		list( $download, $file ) = $this->file();
		$seen                    = array();
		$listener                = static function ( $type, $id ) use ( &$seen ): void {
			$seen[] = array( $type, $id );
		};
		add_action( 'isoft_fmf_content_changed', $listener, 10, 2 );

		isoft_fmf_set_file_created_at( $file, '2019-03-01 12:00:00' );
		isoft_fmf_set_file_created_at( $file, '2019-03-01 12:00:00' );
		remove_action( 'isoft_fmf_content_changed', $listener, 10 );

		$this->assertSame( array( array( 'download', $download ) ), $seen );
	}

	/**
	 * @dataProvider bad_dates
	 */
	public function test_a_bad_date_is_refused_and_nothing_changes( string $date ): void {
		list( , $file ) = $this->file();
		isoft_fmf_set_file_created_at( $file, '2018-05-05 10:00:00' );

		$result = isoft_fmf_set_file_created_at( $file, $date );

		$this->assertWPError( $result );
		$this->assertSame( 'isoft_fmf_bad_date', $result->get_error_code() );
		$this->assertSame( '2018-05-05 10:00:00', ( new ISOFT_FMF_File_Manager() )->get_file( $file )->created_at );
	}

	public static function bad_dates(): array {
		return array(
			'empty'          => array( '' ),
			'date only'      => array( '2018-05-05' ),
			'impossible day' => array( '2018-02-30 10:00:00' ),
			'in the future'  => array( '2099-01-01 00:00:00' ),
			'not a date'     => array( 'yesterday' ),
		);
	}

	public function test_an_unknown_file_is_refused(): void {
		$result = isoft_fmf_set_file_created_at( 999999, '2018-05-05 10:00:00' );

		$this->assertWPError( $result );
		$this->assertSame( 'isoft_fmf_file_not_found', $result->get_error_code() );
	}

	public function test_a_new_files_date_is_site_time_and_can_be_set_back(): void {
		// FD-9: a site behind the database's clock. The column default would
		// stamp the database's time, which the setter then calls the future.
		update_option( 'timezone_string', 'Pacific/Pago_Pago' );
		list( , $file ) = $this->file();

		$stamped = ( new ISOFT_FMF_File_Manager() )->get_file( $file )->created_at;
		$this->assertLessThan( 120, abs( strtotime( $stamped ) - strtotime( current_time( 'mysql' ) ) ) );
		$this->assertTrue( isoft_fmf_set_file_created_at( $file, $stamped ) );
	}

	public function test_the_feature_is_announced(): void {
		$this->assertTrue( isoft_fmf_has_feature( 'file_created_at' ) );
		$this->assertTrue( function_exists( 'isoft_fmf_set_file_created_at' ) );
	}
}
