<?php
/**
 * Page « Connexion HelloAsso » : assistant en quatre étapes, chacune cochée d'après
 * l'état réel, puis options et questions fréquentes.
 *
 *   1. créer la clé API dans HelloAsso ;
 *   2. la saisir et tester la connexion (la première synchronisation suit) ;
 *   3. choisir les formulaires d'adhésion et leur durée de validité ;
 *   4. coller l'adresse de notification dans HelloAsso (adhésions en direct).
 */

namespace KafeStudio\HelloAsso\Admin;

use KafeStudio\HelloAsso\Api\Config;
use KafeStudio\HelloAsso\Domain\Validity;
use KafeStudio\HelloAsso\Sync\FormRules;
use KafeStudio\HelloAsso\Wp\I18n;
use KafeStudio\HelloAsso\Wp\Settings;

defined( 'ABSPATH' ) || exit;

final class ConnectionPage {

	/** @return array<string,bool> */
	public static function steps(): array {
		$tested = Settings::connectionTested();
		$status = Settings::syncStatus();
		$forms  = array_filter( Settings::forms(), static fn( $r ) => ! empty( $r['enabled'] ) );
		return [
			'key'    => $tested,
			'test'   => $tested,
			'forms'  => $tested && $forms && $status && $status['ok'],
			'notify' => $tested && null !== Settings::lastNotice(),
		];
	}

	public function render(): void {
		$s      = Settings::all();
		$steps  = self::steps();
		$done   = count( array_filter( $steps ) );
		$next   = (string) array_search( false, $steps, true );
		?>
		<div class="wrap ksha">
			<h1><?php esc_html_e( 'Connect to HelloAsso', 'kafestudio-helloasso-adhesions' ); ?></h1>
			<?php Admin::notice(); ?>

			<div class="ksha-guide">
				<p class="ksha-guide__progress">
					<?php /* translators: %d: number of steps done */ ?>
				<strong><?php echo esc_html( sprintf( _n( '%d step out of 4', '%d steps out of 4', $done, 'kafestudio-helloasso-adhesions' ), $done ) ); ?></strong>
					<?php echo $done < 4 ? esc_html__( 'Follow the steps in order: each one ticks itself off once done.', 'kafestudio-helloasso-adhesions' ) : esc_html__( 'All set: your members now arrive in WordPress by themselves.', 'kafestudio-helloasso-adhesions' ); ?>
				</p>
				<progress max="4" value="<?php echo (int) $done; ?>"></progress>

				<?php
				// 1. Clé API
				$this->open( 1, 'key', __( 'Create your API key in HelloAsso', 'kafestudio-helloasso-adhesions' ), $steps, $next );
				?>
				<p><?php esc_html_e( 'The API key lets your site read your memberships on HelloAsso, without knowing your password. It is free.', 'kafestudio-helloasso-adhesions' ); ?></p>
				<ol class="ksha-guide__list">
					<?php /* translators: %s: address of the HelloAsso login page */ ?>
				<li><?php echo wp_kses( sprintf( __( '<a href="%s" target="_blank" rel="noopener">Log in to HelloAsso</a> with an administrator account of the organization.', 'kafestudio-helloasso-adhesions' ), 'https://auth.helloasso.com/connexion' ), [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ] ); ?></li>
					<li><?php echo wp_kses( __( 'Open <strong>My account › Integrations and API</strong>.', 'kafestudio-helloasso-adhesions' ), [ 'strong' => [] ] ); ?></li>
					<li><?php echo wp_kses( __( 'In the API key section, create the key if HelloAsso offers to: it is made of a <strong>Client ID</strong> and a <strong>Client Secret</strong>.', 'kafestudio-helloasso-adhesions' ), [ 'strong' => [] ] ); ?></li>
					<li><?php esc_html_e( 'Keep the page open: you will copy these two values in the next step.', 'kafestudio-helloasso-adhesions' ); ?></li>
				</ol>
				<p class="description"><?php esc_html_e( 'The key belongs to the organization, not to the person who creates it: it keeps working when volunteers change.', 'kafestudio-helloasso-adhesions' ); ?></p>
				<?php
				$this->close();

				// 2. Saisir et tester
				$this->open( 2, 'test', __( 'Enter the key and test the connection', 'kafestudio-helloasso-adhesions' ), $steps, $next );
				$this->connectionForm( $s );
				$this->close();

				// 3. Formulaires
				$this->open( 3, 'forms', __( 'Choose your membership forms', 'kafestudio-helloasso-adhesions' ), $steps, $next );
				$this->formsTable();
				$this->close();

				// 4. Notifications
				$this->open( 4, 'notify', __( 'Receive new memberships instantly', 'kafestudio-helloasso-adhesions' ), $steps, $next );
				$this->notifyBlock();
				$this->close();
				?>
			</div>

			<?php $this->syncCard(); ?>
			<?php $this->optionsCard( $s ); ?>
			<?php $this->faq(); ?>
		</div>
		<?php
	}

	private function open( int $n, string $key, string $title, array $steps, string $next ): void {
		$done = ! empty( $steps[ $key ] );
		printf(
			'<details class="ksha-step%s" %s><summary><span class="ksha-step__num">%s</span><span class="ksha-step__title">%s</span><span class="ksha-step__state">%s</span></summary><div class="ksha-step__body">',
			$done ? ' is-done' : '',
			// Étapes 1 et 2 ouvertes ensemble : on lit la consigne en remplissant le formulaire.
			$key === $next || ( 'key' === $next && 'test' === $key ) ? 'open' : '',
			$done ? '✓' : (int) $n,
			esc_html( $title ),
			$done ? esc_html_x( 'Done', 'setup step state', 'kafestudio-helloasso-adhesions' ) : esc_html_x( 'To do', 'setup step state', 'kafestudio-helloasso-adhesions' )
		);
	}

	private function close(): void {
		echo '</div></details>';
	}

	private function connectionForm( array $s ): void {
		$hasSecret = '' !== Settings::secret();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ksha-form">
			<?php wp_nonce_field( 'ksha_save_connection' ); ?>
			<input type="hidden" name="action" value="ksha_save_connection">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ksha-client-id"><?php esc_html_e( 'Client ID', 'kafestudio-helloasso-adhesions' ); ?></label></th>
					<td><input type="text" id="ksha-client-id" name="client_id" class="regular-text code" value="<?php echo esc_attr( (string) $s['client_id'] ); ?>" autocomplete="off" spellcheck="false"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ksha-client-secret"><?php esc_html_e( 'Client Secret', 'kafestudio-helloasso-adhesions' ); ?></label></th>
					<td>
						<input type="password" id="ksha-client-secret" name="client_secret" class="regular-text code" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo $hasSecret ? esc_attr__( 'Saved — leave empty to keep it', 'kafestudio-helloasso-adhesions' ) : ''; ?>">
						<p class="description"><?php esc_html_e( 'Encrypted before being saved, and never shown again.', 'kafestudio-helloasso-adhesions' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ksha-org"><?php esc_html_e( 'Organization', 'kafestudio-helloasso-adhesions' ); ?></label></th>
					<td>
						<input type="text" id="ksha-org" name="org_slug" class="regular-text code" value="<?php echo esc_attr( (string) $s['org_slug'] ); ?>" placeholder="<?php esc_attr_e( 'Found automatically during the test', 'kafestudio-helloasso-adhesions' ); ?>" spellcheck="false">
						<p class="description"><?php esc_html_e( 'Leave empty: it is found from the key. If your key gives access to several organizations, paste the address of the right organization\'s HelloAsso page.', 'kafestudio-helloasso-adhesions' ); ?></p>
						<?php if ( '' !== (string) $s['org_name'] && Settings::connectionTested() ) : ?>
							<?php /* translators: %s: organization name */ ?>
							<p class="ksha-ok"><?php echo esc_html( sprintf( __( 'Linked to "%s".', 'kafestudio-helloasso-adhesions' ), $s['org_name'] ) ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Environment', 'kafestudio-helloasso-adhesions' ); ?></th>
					<td>
						<fieldset>
							<label><input type="radio" name="environment" value="<?php echo esc_attr( Config::PRODUCTION ); ?>" <?php checked( Config::SANDBOX !== $s['environment'] ); ?>> <?php esc_html_e( 'HelloAsso (your real memberships)', 'kafestudio-helloasso-adhesions' ); ?></label><br>
							<label><input type="radio" name="environment" value="<?php echo esc_attr( Config::SANDBOX ); ?>" <?php checked( Config::SANDBOX, $s['environment'] ); ?>> <?php esc_html_e( 'HelloAsso sandbox (tests, helloasso-sandbox.com)', 'kafestudio-helloasso-adhesions' ); ?></label>
						</fieldset>
					</td>
				</tr>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save and test the connection', 'kafestudio-helloasso-adhesions' ); ?></button></p>
		</form>
		<?php
	}

	private function formsTable(): void {
		$forms = Settings::forms();
		$tz    = wp_timezone();
		if ( ! Settings::connectionTested() ) {
			echo '<p>' . esc_html__( 'Your membership forms will appear here once the connection succeeds.', 'kafestudio-helloasso-adhesions' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'Tick the forms whose memberships count. By default, all your membership forms are ticked, including those of past years: this is how the plugin knows who has not renewed.', 'kafestudio-helloasso-adhesions' ) . '</p>';
		if ( ! $forms ) {
			echo '<p>' . esc_html__( 'No membership form found on HelloAsso yet.', 'kafestudio-helloasso-adhesions' ) . '</p>';
			Admin::printButton( 'refresh_forms', __( 'Read my forms again', 'kafestudio-helloasso-adhesions' ) );
			return;
		}
		$labels = [
			Validity::AUTO      => __( 'As in HelloAsso', 'kafestudio-helloasso-adhesions' ),
			Validity::YEAR      => __( 'One year from payment', 'kafestudio-helloasso-adhesions' ),
			Validity::SEASON    => __( 'Until an end of season (day and month)', 'kafestudio-helloasso-adhesions' ),
			Validity::UNTIL     => __( 'Until a set date', 'kafestudio-helloasso-adhesions' ),
			Validity::UNLIMITED => __( 'No end date', 'kafestudio-helloasso-adhesions' ),
		];
		$states = [
			'Public'   => _x( 'online', 'HelloAsso form state', 'kafestudio-helloasso-adhesions' ),
			'Private'  => _x( 'online, unlisted', 'HelloAsso form state', 'kafestudio-helloasso-adhesions' ),
			'Draft'    => _x( 'draft', 'HelloAsso form state', 'kafestudio-helloasso-adhesions' ),
			'Disabled' => _x( 'closed', 'HelloAsso form state', 'kafestudio-helloasso-adhesions' ),
		];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="formulaires">
			<?php wp_nonce_field( 'ksha_save_forms' ); ?>
			<input type="hidden" name="action" value="ksha_save_forms">
			<table class="widefat striped ksha-forms">
				<thead><tr>
					<th class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Included', 'kafestudio-helloasso-adhesions' ); ?></span></th>
					<th><?php esc_html_e( 'Form', 'kafestudio-helloasso-adhesions' ); ?></th>
					<th><?php esc_html_e( 'Membership valid', 'kafestudio-helloasso-adhesions' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $forms as $slug => $rule ) : ?>
					<?php $name = 'forms[' . $slug . ']'; ?>
					<tr>
						<th scope="row" class="check-column"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( ! empty( $rule['enabled'] ) ); ?> aria-label="<?php /* translators: %s: form name */ echo esc_attr( sprintf( __( 'Include %s', 'kafestudio-helloasso-adhesions' ), $rule['title'] ?? $slug ) ); ?>"></th>
						<td>
							<strong><?php echo esc_html( (string) ( $rule['title'] ?? $slug ) ); ?></strong>
							<?php if ( ! empty( $rule['missing'] ) ) : ?>
								<br><span class="ksha-muted"><?php esc_html_e( 'No longer exists on HelloAsso: the memberships already found are kept.', 'kafestudio-helloasso-adhesions' ); ?></span>
							<?php else : ?>
								<br><span class="ksha-muted"><?php echo esc_html( $states[ $rule['state'] ?? '' ] ?? '' ); ?></span>
							<?php endif; ?>
						</td>
						<td class="ksha-rule">
							<select name="<?php echo esc_attr( $name ); ?>[mode]" data-ksha-mode>
								<?php foreach ( $labels as $mode => $label ) : ?>
									<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $rule['mode'] ?? Validity::AUTO, $mode ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<label class="ksha-rule__until" data-ksha-show="until"><?php echo esc_html_x( 'until', 'validity rule: until a date', 'kafestudio-helloasso-adhesions' ); ?> <input type="date" name="<?php echo esc_attr( $name ); ?>[until]" value="<?php echo esc_attr( (string) ( $rule['until'] ?? '' ) ); ?>"></label>
							<label class="ksha-rule__season" data-ksha-show="season"><?php esc_html_e( 'end of season (MM-DD)', 'kafestudio-helloasso-adhesions' ); ?> <input type="text" name="<?php echo esc_attr( $name ); ?>[season_end]" value="<?php echo esc_attr( (string) ( $rule['season_end'] ?? '08-31' ) ); ?>" size="5" pattern="\d{2}-\d{2}" placeholder="08-31"></label>
							<p class="description"><?php echo esc_html( FormRules::describe( $rule, $tz ) ); ?></p>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save and recalculate', 'kafestudio-helloasso-adhesions' ); ?></button>
				<span class="description"><?php esc_html_e( 'The end dates of all memberships are recalculated.', 'kafestudio-helloasso-adhesions' ); ?></span>
			</p>
		</form>
		<?php
	}

	private function notifyBlock(): void {
		$notice = Settings::lastNotice();
		?>
		<p><?php esc_html_e( 'Without this step, memberships still arrive, twice a day. With it, a membership paid on HelloAsso shows up here within seconds.', 'kafestudio-helloasso-adhesions' ); ?></p>
		<ol class="ksha-guide__list">
			<li><?php esc_html_e( 'Copy this address:', 'kafestudio-helloasso-adhesions' ); ?>
				<div class="ksha-copy">
					<input type="text" id="ksha-notify-url" class="large-text code" value="<?php echo esc_attr( Settings::notifyUrl() ); ?>" readonly>
					<button type="button" class="button" data-ksha-copy="ksha-notify-url"><?php esc_html_e( 'Copy', 'kafestudio-helloasso-adhesions' ); ?></button>
					<span class="ksha-copied" hidden><?php echo esc_html_x( 'Copied.', 'the notification address', 'kafestudio-helloasso-adhesions' ); ?></span>
				</div>
			</li>
			<li><?php echo wp_kses( __( 'In HelloAsso, open <strong>My account › Integrations and API</strong>.', 'kafestudio-helloasso-adhesions' ), [ 'strong' => [] ] ); ?></li>
			<li><?php echo wp_kses( __( 'Paste it into the <strong>Notification URL</strong> field (or "Callback URL") and save.', 'kafestudio-helloasso-adhesions' ), [ 'strong' => [] ] ); ?></li>
			<li><?php esc_html_e( 'This step ticks itself off at the next membership, order or payment received from HelloAsso.', 'kafestudio-helloasso-adhesions' ); ?></li>
		</ol>
		<p class="description"><?php esc_html_e( 'This address contains a secret key: do not publish it. Your site does not take notifications at their word: it reads each membership again directly from HelloAsso.', 'kafestudio-helloasso-adhesions' ); ?></p>
		<?php if ( $notice ) : ?>
			<?php /* translators: %s: when, e.g. "3 hours ago" or "on 2026-11-14 at 09:12" */ ?>
			<p class="ksha-ok"><?php echo esc_html( sprintf( __( 'Last notification received %s.', 'kafestudio-helloasso-adhesions' ), Admin::when( (int) $notice['at'] ) ) ); ?></p>
		<?php elseif ( ! is_ssl() || in_array( wp_parse_url( home_url(), PHP_URL_HOST ), [ 'localhost', '127.0.0.1' ], true ) ) : ?>
			<p class="ksha-warn"><?php esc_html_e( 'Your site cannot be reached over https from the Internet: HelloAsso will not be able to call it. The twice-a-day sync stays active.', 'kafestudio-helloasso-adhesions' ); ?></p>
		<?php endif; ?>
		<?php
		Admin::printButton( 'reset_notify', __( 'Create a new secret address', 'kafestudio-helloasso-adhesions' ), 'button-link', [], __( 'The current address will stop working: you will need to paste the new one into HelloAsso. Continue?', 'kafestudio-helloasso-adhesions' ) );
	}

	private function syncCard(): void {
		$status = Settings::syncStatus();
		?>
		<section class="ksha-card">
			<h2><?php echo esc_html_x( 'Sync', 'noun', 'kafestudio-helloasso-adhesions' ); ?></h2>
			<?php if ( $status ) : ?>
				<p class="<?php echo $status['ok'] ? 'ksha-ok' : 'ksha-error'; ?>">
					<?php
					echo esc_html(
						$status['ok']
							/* translators: 1: when, e.g. "3 hours ago", 2: sync summary */
							? sprintf( __( 'Last sync %1$s. %2$s', 'kafestudio-helloasso-adhesions' ), Admin::when( (int) $status['at'] ), Admin::syncSummary( $status ) )
							/* translators: 1: when, e.g. "3 hours ago", 2: error message */
							: sprintf( __( 'Last attempt %1$s: %2$s', 'kafestudio-helloasso-adhesions' ), Admin::when( (int) $status['at'] ), $status['error'] ?? '' )
					);
					?>
				</p>
			<?php endif; ?>
			<?php $next = wp_next_scheduled( \KafeStudio\HelloAsso\Wp\Cron::HOOK ); ?>
			<p class="description">
				<?php
				esc_html_e( 'All memberships are read again twice a day, in addition to notifications.', 'kafestudio-helloasso-adhesions' );
				if ( $next ) {
					/* translators: %s: date and time */
					echo ' ' . esc_html( sprintf( __( 'Next one on %s.', 'kafestudio-helloasso-adhesions' ), I18n::dateTime( (int) $next ) ) );
				}
				?>
			</p>
			<?php
			if ( Settings::isConnected() ) {
				Admin::printButton( 'sync_now', __( 'Sync now', 'kafestudio-helloasso-adhesions' ), 'button', [ 'back' => Admin::CONNECTION ] );
			}
			?>
		</section>
		<?php
	}

	private function optionsCard( array $s ): void {
		?>
		<section class="ksha-card">
			<h2><?php esc_html_e( 'Options', 'kafestudio-helloasso-adhesions' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'ksha_save_options' ); ?>
				<input type="hidden" name="action" value="ksha_save_options">
				<p>
					<label for="ksha-language"><strong><?php esc_html_e( 'Plugin language', 'kafestudio-helloasso-adhesions' ); ?></strong></label><br>
					<select id="ksha-language" name="language">
						<?php foreach ( I18n::choiceLabels() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( I18n::choice(), $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p class="description"><?php esc_html_e( 'Language of the plugin\'s screens. "Site language" follows the site language (and each administrator\'s profile language in the dashboard). Other languages appear here once their translation is installed.', 'kafestudio-helloasso-adhesions' ); ?></p>
				<p><label><input type="checkbox" name="delete_data" value="1" <?php checked( ! empty( $s['delete_data'] ) ); ?>> <?php esc_html_e( 'Delete the members and the settings when the plugin is deleted', 'kafestudio-helloasso-adhesions' ); ?></label></p>
				<p class="description"><?php esc_html_e( 'Unticked, nothing is lost if the plugin is deleted by mistake. Your memberships stay on HelloAsso anyway.', 'kafestudio-helloasso-adhesions' ); ?></p>
				<p><button type="submit" class="button"><?php esc_html_e( 'Save', 'kafestudio-helloasso-adhesions' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	private function faq(): void {
		$faq = [
			__( 'Do I need to pay HelloAsso anything?', 'kafestudio-helloasso-adhesions' )
				=> __( 'No. The API key is free for organizations, like the rest of HelloAsso.', 'kafestudio-helloasso-adhesions' ),
			__( 'Volunteers change every year: what needs to be handed over?', 'kafestudio-helloasso-adhesions' )
				=> __( 'Nothing more than administrator access to the site. The API key belongs to the organization, the list keeps itself up to date, and the history of past years stays available.', 'kafestudio-helloasso-adhesions' ),
			__( 'A member does not appear: why?', 'kafestudio-helloasso-adhesions' )
				=> __( 'Check that their form is ticked in step 3. A pending, refused or refunded payment does not make a member "up to date": the member record exists but shows as expired. Finally, click "Sync now" if notifications are not set up yet.', 'kafestudio-helloasso-adhesions' ),
			__( 'How is the end of a membership calculated?', 'kafestudio-helloasso-adhesions' )
				=> __( 'From the validity setting of the form in HelloAsso: one year from payment, or a fixed period (for example from September 1 to August 31). If this does not match your season, choose another rule in step 3.', 'kafestudio-helloasso-adhesions' ),
			__( 'The same person joins two years in a row: do they get two member records?', 'kafestudio-helloasso-adhesions' )
				=> __( 'No, as long as they keep the same first name, last name and e-mail: their memberships go on the same member record, with the history. A parent who signs up two children does get two member records.', 'kafestudio-helloasso-adhesions' ),
			__( 'HelloAsso rejects my key: what should I do?', 'kafestudio-helloasso-adhesions' )
				=> __( 'Copy the Client ID and the Client Secret again, with no space before or after. Check the environment: a sandbox key does not work on HelloAsso, and vice versa. After several failed attempts, HelloAsso blocks connections for an hour.', 'kafestudio-helloasso-adhesions' ),
			__( 'Is my members\' data sent anywhere else?', 'kafestudio-helloasso-adhesions' )
				=> __( 'No. Your site talks directly to HelloAsso; nothing goes through Kafé Studio. Member records are only visible to administrators, and the WordPress tools (Tools › Export / Erase Personal Data) apply to members.', 'kafestudio-helloasso-adhesions' ),
			__( 'Can I try it without touching my real memberships?', 'kafestudio-helloasso-adhesions' )
				=> __( 'Yes: create a test organization on helloasso-sandbox.com, generate its API key and choose "HelloAsso sandbox" as the environment.', 'kafestudio-helloasso-adhesions' ),
		];
		echo '<section class="ksha-card ksha-faq"><h2>' . esc_html__( 'Frequently asked questions', 'kafestudio-helloasso-adhesions' ) . '</h2>';
		foreach ( $faq as $q => $a ) {
			echo '<details><summary>' . esc_html( $q ) . '</summary><p>' . esc_html( $a ) . '</p></details>';
		}
		echo '</section>';
	}
}
