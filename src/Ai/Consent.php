<?php
/**
 * Screen where a person lets a program in.
 *
 * @package WPOpenBuilder
 */

namespace WPOpenBuilder\Ai;

/**
 * It has no scripts, and it does not choose for the person.
 */
final class Consent {

	/**
	 * Explains each level in plain words.
	 */
	public static function levels(): array {
		return array(
			'read'    => array( __( 'Only look', 'wp-open-builder' ), __( 'It reads pages, entries and design. It cannot change anything.', 'wp-open-builder' ) ),
			'draft'   => array( __( 'Prepare drafts', 'wp-open-builder' ), __( 'It creates pages and changes drafts. You decide what is published.', 'wp-open-builder' ) ),
			'publish' => array( __( 'Publish', 'wp-open-builder' ), __( 'It also changes and publishes what visitors see.', 'wp-open-builder' ) ),
			'admin'   => array( __( 'Manage the site', 'wp-open-builder' ), __( 'It can also ask for changes in settings, plugins and users. You approve each one of them.', 'wp-open-builder' ) ),
		);
	}

	/**
	 * Shows the screen and ends.
	 *
	 * @param string   $name     Name that the program gives itself.
	 * @param string   $redirect Where the answer goes.
	 * @param string   $action   Action of the nonce.
	 * @param string[] $levels   Levels that this user can give.
	 * @param string   $problem  What was missing.
	 */
	public static function show( string $name, string $redirect, string $action, array $levels, string $problem ): never {
		$host  = (string) wp_parse_url( $redirect, PHP_URL_HOST );
		$local = in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true );
		/* translators: %s: name of a program. */
		self::open( sprintf( __( 'Connect %s', 'wp-open-builder' ), $name ) );
		?>
		<h1><?php /* translators: %s: name of a program. */ echo esc_html( sprintf( __( '%s wants to work in your site', 'wp-open-builder' ), $name ) ); ?></h1>
		<p>
			<?php
			echo esc_html(
				$local
					? __( 'It is a program on this computer.', 'wp-open-builder' )
					/* translators: %s: address. */
					: sprintf( __( 'The answer will go to %s.', 'wp-open-builder' ), $host )
			);
			echo ' ' . esc_html__( 'Continue only if you started this connection just now.', 'wp-open-builder' );
			?>
		</p>
		<p class="who">
			<?php
			/* translators: 1: name of the site, 2: name of the user. */
			echo esc_html( sprintf( __( 'Site: %1$s. It will act as %2$s.', 'wp-open-builder' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), wp_get_current_user()->display_name ) );
			?>
		</p>
		<form method="post">
			<?php wp_nonce_field( $action ); ?>
			<?php if ( '' !== $problem ) : ?>
				<p class="problem" role="alert"><?php echo esc_html( $problem ); ?></p>
			<?php endif; ?>
			<fieldset>
				<legend><?php esc_html_e( 'What can it do?', 'wp-open-builder' ); ?></legend>
				<?php foreach ( array_intersect_key( self::levels(), array_flip( $levels ) ) as $level => list( $title, $text ) ) : ?>
					<label><input type="radio" name="level" value="<?php echo esc_attr( $level ); ?>"><span><b><?php echo esc_html( $title ); ?></b><small><?php echo esc_html( $text ); ?></small></span></label>
				<?php endforeach; ?>
			</fieldset>
			<label class="days"><?php esc_html_e( 'The connection ends', 'wp-open-builder' ); ?>
				<select name="days">
					<?php foreach ( OAuth::DAYS as $days ) : ?>
						<option value="<?php echo esc_attr( (string) $days ); ?>" <?php selected( 90, $days ); ?>>
							<?php
							/* translators: %d: number of days. */
							echo esc_html( $days ? sprintf( __( 'in %d days', 'wp-open-builder' ), $days ) : __( 'when I revoke it', 'wp-open-builder' ) );
							?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>
			<p class="note"><?php esc_html_e( 'Deleting, users, plugins, settings and sending data to a new address always wait for your approval in WordPress. Every change is recorded and can be undone.', 'wp-open-builder' ); ?></p>
			<div class="buttons"><button name="deny" value="1" class="line"><?php esc_html_e( 'Cancel', 'wp-open-builder' ); ?></button><button name="allow" value="1"><?php esc_html_e( 'Connect', 'wp-open-builder' ); ?></button></div>
		</form>
		<?php
		self::close();
	}

	/**
	 * Explains why it cannot continue, and ends.
	 *
	 * @param string $message Message.
	 */
	public static function error( string $message ): never {
		status_header( 400 );
		self::open( __( 'It could not connect', 'wp-open-builder' ) );
		echo '<h1>' . esc_html__( 'It could not connect', 'wp-open-builder' ) . '</h1><p role="alert">' . esc_html( $message ) . '</p><p>' . esc_html__( 'Go back to the program and start the connection again.', 'wp-open-builder' ) . '</p>';
		self::close();
	}

	/**
	 * Starts the page.
	 *
	 * @param string $title Title.
	 */
	private static function open( string $title ): void {
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?php echo esc_html( $title ); ?></title>
<style>
:root{color-scheme:light dark;--ink:light-dark(#1d2433,#eceff6);--soft:light-dark(#596275,#a6afc2);--line:light-dark(#d3d9e5,#3b4254);--paper:light-dark(#fff,#1b2030);--brand:light-dark(#2f4bd8,#8fa2ff);--on:light-dark(#fff,#10131c)}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:grid;place-items:center;padding:1.5rem;background:light-dark(#eef1f7,#11141d);color:var(--ink);font:16px/1.5 system-ui,sans-serif}
main{width:100%;max-width:30rem;padding:2rem;border-radius:12px;background:var(--paper);border:1px solid var(--line)}
h1{margin:0 0 .75rem;font-size:1.45rem;line-height:1.25;text-wrap:balance}
p{margin:.5rem 0}.who,small,.note{color:var(--soft)}small,.note{display:block;font-size:.875rem}
fieldset{margin:1.25rem 0;padding:0;border:0}legend{margin-bottom:.5rem;font-weight:600}
fieldset label{display:flex;gap:.75rem;padding:.75rem;border:1px solid var(--line);border-radius:8px;margin-bottom:.5rem;cursor:pointer}
fieldset label:has(:checked){border-color:var(--brand);box-shadow:inset 0 0 0 1px var(--brand)}
input{margin:.3rem 0 0;accent-color:var(--brand)}
.days{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap}select{font:inherit;padding:.4rem .6rem;border:1px solid var(--line);border-radius:6px;background:var(--paper);color:var(--ink)}
.problem{padding:.6rem .75rem;border-radius:6px;background:light-dark(#fdecea,#4a1d1a);color:light-dark(#8f1d14,#ffcdc7)}
.buttons{display:flex;justify-content:flex-end;gap:.75rem;margin-top:1.5rem}
button{font:inherit;font-weight:600;min-height:2.75rem;padding:.5rem 1.25rem;border-radius:8px;border:1px solid var(--brand);background:var(--brand);color:var(--on);cursor:pointer}
button.line{background:transparent;border-color:var(--line);color:var(--ink)}
:focus-visible{outline:2px solid var(--brand);outline-offset:2px}
</style>
</head>
<body><main>
		<?php
	}

	/**
	 * Ends the page.
	 */
	private static function close(): never {
		echo '</main></body></html>';
		exit;
	}
}
