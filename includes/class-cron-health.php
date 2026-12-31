<?php
/**
 * Site Health check: are scheduled tasks running?
 *
 * WordPress runs scheduled tasks (WP-Cron) when the site calls itself during
 * a visit. On a server that cannot reach its own name, or with
 * DISABLE_WP_CRON set and no server cron, every plugin's scheduled work stops
 * without a word. This read-only test counts due tasks of any plugin that
 * are more than 30 minutes late and says, in plain words, how to fix it.
 * It never runs anyone's tasks.
 */
defined( 'ABSPATH' ) || exit;

class ISOFT_FMF_Cron_Health {

	/** A task this many seconds past its time counts as overdue. */
	public const LATE_AFTER = 30 * MINUTE_IN_SECONDS;

	/** Overdue this long, the test turns critical. */
	public const CRITICAL_AFTER = DAY_IN_SECONDS;

	public function register_hooks(): void {
		add_filter( 'site_status_tests', array( $this, 'register_test' ) );
	}

	/**
	 * @param array<string,array> $tests Site Health tests.
	 * @return array<string,array>
	 */
	public function register_test( array $tests ): array {
		$tests['direct']['isoft_fmf_scheduled_tasks'] = array(
			'label' => __( 'Scheduled tasks are running', 'isoft-fm-foundation' ),
			'test'  => array( $this, 'run_test' ),
		);
		return $tests;
	}

	/**
	 * Due tasks more than LATE_AFTER seconds late.
	 *
	 * @param int $now Unix time to measure against.
	 * @return array{count:int, oldest:int, hooks:array<string,int>}
	 */
	public static function overdue( int $now ): array {
		$out  = array(
			'count'  => 0,
			'oldest' => 0,
			'hooks'  => array(),
		);
		$jobs = wp_get_ready_cron_jobs();
		foreach ( $jobs as $timestamp => $hooks ) {
			$timestamp = (int) $timestamp;
			if ( $timestamp > $now - self::LATE_AFTER || ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $events ) {
				$n                     = is_array( $events ) ? count( $events ) : 1;
				$out['count']         += $n;
				$out['hooks'][ $hook ] = ( $out['hooks'][ $hook ] ?? 0 ) + $n;
			}
			if ( ! $out['oldest'] || $timestamp < $out['oldest'] ) {
				$out['oldest'] = $timestamp;
			}
		}
		arsort( $out['hooks'] );
		return $out;
	}

	/**
	 * @return array{status:string, label:string, badge:array, description:string, actions:string, test:string}
	 */
	public function run_test(): array {
		$result = array(
			'label'       => __( 'Scheduled tasks are running', 'isoft-fm-foundation' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Performance', 'isoft-fm-foundation' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'No scheduled task of any plugin is more than 30 minutes late. Background work such as thumbnails, cleanups and add-on jobs is running.', 'isoft-fm-foundation' ) . '</p>',
			'actions'     => '',
			'test'        => 'isoft_fmf_scheduled_tasks',
		);

		$now     = time();
		$overdue = self::overdue( $now );
		if ( 0 === $overdue['count'] ) {
			return $result;
		}

		$late = human_time_diff( $overdue['oldest'], $now );
		$list = '';
		foreach ( array_slice( $overdue['hooks'], 0, 5, true ) as $hook => $n ) {
			$list .= '<li><code>' . esc_html( (string) $hook ) . '</code> (' . (int) $n . ')</li>';
		}

		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$cause = __( 'WordPress is told not to run scheduled tasks itself (DISABLE_WP_CRON in wp-config.php), so a job on the server has to run them, and that job is not running.', 'isoft-fm-foundation' );
			$fix   = '<li>' . esc_html__( 'Ask the host to add a server cron job that runs every 5 minutes, for example: wp cron event run --due-now (WP-CLI), or a request to the site\'s wp-cron.php address.', 'isoft-fm-foundation' ) . '</li>'
				. '<li>' . esc_html__( 'Or remove DISABLE_WP_CRON from wp-config.php, so that WordPress runs the tasks during visits again.', 'isoft-fm-foundation' ) . '</li>';
		} else {
			$cause = __( 'WordPress runs scheduled tasks during visits, by calling its own address. That call fails when the server cannot reach the site by its own name (see the loopback test above), when a firewall blocks it, or when the site has almost no visits.', 'isoft-fm-foundation' );
			$fix   = '<li>' . esc_html__( 'Ask the host to let the server reach the site by its own name, for example with one line in the server\'s hosts file that maps the site\'s name to its address.', 'isoft-fm-foundation' ) . '</li>'
				. '<li>' . esc_html__( 'Or ask for a server cron job every 5 minutes (wp cron event run --due-now, or a request to wp-cron.php), and set DISABLE_WP_CRON to true in wp-config.php.', 'isoft-fm-foundation' ) . '</li>'
				. '<li>' . esc_html__( 'If neither is possible, another machine can request the site\'s wp-cron.php address every 5 minutes.', 'isoft-fm-foundation' ) . '</li>';
		}

		$critical                 = $overdue['oldest'] < $now - self::CRITICAL_AFTER;
		$result['status']         = $critical ? 'critical' : 'recommended';
		$result['badge']['color'] = $critical ? 'red' : 'orange';
		$result['label']          = __( 'Scheduled tasks are overdue', 'isoft-fm-foundation' );
		$result['description']    = '<p>' . esc_html(
			sprintf(
				/* translators: 1: number of tasks, 2: how late the oldest is, e.g. "3 hours" */
				_n(
					'%1$d scheduled task is late; the oldest has waited %2$s. Background work of every plugin waits with it.',
					'%1$d scheduled tasks are late; the oldest has waited %2$s. Background work of every plugin waits with it.',
					$overdue['count'],
					'isoft-fm-foundation'
				),
				$overdue['count'],
				$late
			)
		) . '</p><ul>' . $list . '</ul><p>' . esc_html( $cause ) . '</p><p><strong>' . esc_html__( 'How to fix it', 'isoft-fm-foundation' ) . '</strong></p><ul>' . $fix . '</ul>';

		return $result;
	}
}
