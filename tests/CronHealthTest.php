<?php
/**
 * Site Health: "Scheduled tasks are overdue" when due tasks of any plugin
 * are more than 30 minutes late (read-only; never runs them).
 */

class CronHealthTest extends WP_UnitTestCase {

	private array $jobs = array();

	public function set_up(): void {
		parent::set_up();
		add_filter( 'pre_get_ready_cron_jobs', array( $this, 'jobs' ) );
	}

	public function tear_down(): void {
		remove_filter( 'pre_get_ready_cron_jobs', array( $this, 'jobs' ) );
		parent::tear_down();
	}

	public function jobs(): array {
		return $this->jobs;
	}

	private function job( int $when, string $hook ): void {
		$this->jobs[ $when ][ $hook ][ md5( $hook . $when ) ] = array(
			'schedule' => false,
			'args'     => array(),
		);
	}

	public function test_the_test_is_registered(): void {
		$tests = apply_filters( 'site_status_tests', array( 'direct' => array() ) );

		$this->assertArrayHasKey( 'isoft_fmf_scheduled_tasks', $tests['direct'] );
	}

	public function test_no_late_tasks_is_good(): void {
		$this->job( time() - 5 * MINUTE_IN_SECONDS, 'just_due' );

		$result = ( new ISOFT_FMF_Cron_Health() )->run_test();

		$this->assertSame( 'good', $result['status'] );
	}

	public function test_tasks_late_by_hours_are_recommended_and_named(): void {
		$this->job( time() - 2 * HOUR_IN_SECONDS, 'orbit_feed' );
		$this->job( time() - HOUR_IN_SECONDS, 'orbit_feed' );
		$this->job( time() - HOUR_IN_SECONDS, 'sentinel_tick' );

		$result = ( new ISOFT_FMF_Cron_Health() )->run_test();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( '3 scheduled tasks are late', $result['description'] );
		$this->assertStringContainsString( '<code>orbit_feed</code> (2)', $result['description'] );
		$this->assertStringContainsString( 'sentinel_tick', $result['description'] );
	}

	public function test_a_day_late_is_critical(): void {
		$this->job( time() - 2 * DAY_IN_SECONDS, 'stuck' );

		$result = ( new ISOFT_FMF_Cron_Health() )->run_test();

		$this->assertSame( 'critical', $result['status'] );
	}

	public function test_overdue_counts_only_tasks_past_the_margin(): void {
		$now = time();
		$this->job( $now - 40 * MINUTE_IN_SECONDS, 'late' );
		$this->job( $now - 10 * MINUTE_IN_SECONDS, 'fresh' );

		$overdue = ISOFT_FMF_Cron_Health::overdue( $now );

		$this->assertSame( 1, $overdue['count'] );
		$this->assertSame( array( 'late' => 1 ), $overdue['hooks'] );
	}
}
