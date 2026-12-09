<?php
/**
 * Settings screen.
 *
 * @package LogsPress
 * @var array $settings
 */

defined( 'ABSPATH' ) || exit;

$logspress_name = \LogsPress\Settings::OPTION;
?>
<div class="wrap logspress-wrap">
	<h1><?php esc_html_e( 'LogsPress Settings', 'logspress' ); ?></h1>
	<?php settings_errors(); ?>

	<form method="post" action="options.php">
		<?php settings_fields( \LogsPress\Settings::GROUP ); ?>

		<h2><?php esc_html_e( 'General', 'logspress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="logspress-retention"><?php esc_html_e( 'Keep logs for', 'logspress' ); ?></label></th>
				<td>
					<input type="number" min="1" max="3650" id="logspress-retention" name="<?php echo esc_attr( $logspress_name ); ?>[retention_days]" value="<?php echo esc_attr( (string) $settings['retention_days'] ); ?>" class="small-text">
					<?php esc_html_e( 'days', 'logspress' ); ?>
					<p class="description"><?php esc_html_e( 'Older entries are deleted automatically once a day.', 'logspress' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Privacy', 'logspress' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $logspress_name ); ?>[anonymize_ip]" value="1" <?php checked( $settings['anonymize_ip'] ); ?>>
						<?php esc_html_e( 'Anonymize IP addresses (LGPD/GDPR). The last part of the IP is not stored.', 'logspress' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Site options', 'logspress' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $logspress_name ); ?>[log_options]" value="1" <?php checked( $settings['log_options'] ); ?>>
						<?php esc_html_e( 'Log changes to site options made by logged-in users (critical options are always logged).', 'logspress' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Uninstall', 'logspress' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $logspress_name ); ?>[keep_data_on_uninstall]" value="1" <?php checked( $settings['keep_data_on_uninstall'] ); ?>>
						<?php esc_html_e( 'Keep logs and settings when the plugin is deleted.', 'logspress' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Alerts', 'logspress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="logspress-emails"><?php esc_html_e( 'Send e-mails to', 'logspress' ); ?></label></th>
				<td>
					<textarea id="logspress-emails" name="<?php echo esc_attr( $logspress_name ); ?>[alert_emails]" rows="2" class="large-text"><?php echo esc_textarea( (string) $settings['alert_emails'] ); ?></textarea>
					<p class="description">
						<?php
						/* translators: %s: admin e-mail. */
						echo esc_html( sprintf( __( 'Comma separated. Empty = site admin e-mail (%s).', 'logspress' ), get_option( 'admin_email' ) ) );
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="logspress-min-severity"><?php esc_html_e( 'Alert from severity', 'logspress' ); ?></label></th>
				<td>
					<select id="logspress-min-severity" name="<?php echo esc_attr( $logspress_name ); ?>[alert_min_severity]">
						<?php foreach ( \LogsPress\severities() as $logspress_value => $logspress_label ) : ?>
							<option value="<?php echo esc_attr( $logspress_value ); ?>" <?php selected( $settings['alert_min_severity'], $logspress_value ); ?>><?php echo esc_html( $logspress_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Recommended: Critical. Lower levels can send many e-mails.', 'logspress' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="logspress-events"><?php esc_html_e( 'Also alert on these events', 'logspress' ); ?></label></th>
				<td>
					<textarea id="logspress-events" name="<?php echo esc_attr( $logspress_name ); ?>[alert_events]" rows="3" class="large-text code"><?php echo esc_textarea( implode( ', ', (array) $settings['alert_events'] ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Event slugs separated by commas, e.g. user_login, plugin_activated, post_deleted. See the "Event" column of the log.', 'logspress' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="logspress-webhook"><?php esc_html_e( 'Webhook URL', 'logspress' ); ?></label></th>
				<td>
					<input type="url" id="logspress-webhook" name="<?php echo esc_attr( $logspress_name ); ?>[webhook_url]" value="<?php echo esc_attr( (string) $settings['webhook_url'] ); ?>" class="large-text" placeholder="https://">
					<p class="description"><?php esc_html_e( 'Optional. Slack/Discord incoming webhook or any HTTPS endpoint that accepts JSON.', 'logspress' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="logspress-webhook-format"><?php esc_html_e( 'Webhook format', 'logspress' ); ?></label></th>
				<td>
					<select id="logspress-webhook-format" name="<?php echo esc_attr( $logspress_name ); ?>[webhook_format]">
						<option value="generic" <?php selected( $settings['webhook_format'], 'generic' ); ?>><?php esc_html_e( 'Generic JSON', 'logspress' ); ?></option>
						<option value="slack" <?php selected( $settings['webhook_format'], 'slack' ); ?>>Slack</option>
						<option value="discord" <?php selected( $settings['webhook_format'], 'discord' ); ?>>Discord</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Test', 'logspress' ); ?></th>
				<td>
					<button type="button" class="button" id="logspress-test-alert"><?php esc_html_e( 'Send test alert', 'logspress' ); ?></button>
					<span id="logspress-test-result" class="logspress-muted" aria-live="polite"></span>
					<p class="description"><?php esc_html_e( 'Uses the saved settings: save your changes first.', 'logspress' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Brute force detection', 'logspress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Threshold', 'logspress' ); ?></th>
				<td>
					<input type="number" min="2" max="1000" name="<?php echo esc_attr( $logspress_name ); ?>[bruteforce_attempts]" value="<?php echo esc_attr( (string) $settings['bruteforce_attempts'] ); ?>" class="small-text" aria-label="<?php esc_attr_e( 'Failed attempts', 'logspress' ); ?>">
					<?php esc_html_e( 'failed logins from the same IP within', 'logspress' ); ?>
					<input type="number" min="1" max="1440" name="<?php echo esc_attr( $logspress_name ); ?>[bruteforce_minutes]" value="<?php echo esc_attr( (string) $settings['bruteforce_minutes'] ); ?>" class="small-text" aria-label="<?php esc_attr_e( 'Minutes', 'logspress' ); ?>">
					<?php esc_html_e( 'minutes trigger a critical alert.', 'logspress' ); ?>
					<p class="description"><?php esc_html_e( 'LogsPress detects and alerts; it does not block IPs.', 'logspress' ); ?></p>
				</td>
			</tr>
		</table>

		<?php submit_button(); ?>
	</form>
</div>
