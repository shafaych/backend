<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * IMAP receiving (read-only, never changes your mailbox) and SMTP sending.
 */
class GHS_CRM_Mail {

	/* ---------- RECEIVE ---------- */

	private static function open() {
		if ( ! function_exists( 'imap_open' ) ) {
			return array( null, 'The PHP "imap" extension is not enabled on your hosting. In Hostinger hPanel: Websites > Manage > PHP Configuration > PHP Extensions > tick "imap" > Save.' );
		}
		$host = trim( (string) GHS_CRM_Core::get( 'imap_host' ) );
		$port = (int) GHS_CRM_Core::get( 'imap_port' ) ?: 993;
		$user = trim( (string) GHS_CRM_Core::get( 'imap_user' ) );
		$pass = GHS_CRM_Core::secret( 'imap_pass' );
		if ( ! $host || ! $user || ! $pass ) { return array( null, 'Email login is not saved yet (Settings page).' ); }
		$conn = @imap_open( '{' . $host . ':' . $port . '/imap/ssl}INBOX', $user, $pass, OP_READONLY, 1, array( 'DISABLE_AUTHENTICATOR' => 'GSSAPI' ) );
		if ( ! $conn ) {
			$err = imap_last_error();
			imap_errors();
			imap_alerts();
			return array( null, 'Could not log in to IMAP: ' . ( $err ?: 'unknown error' ) );
		}
		return array( $conn, '' );
	}

	public static function test_imap() {
		list( $conn, $err ) = self::open();
		if ( ! $conn ) { return new WP_Error( 'ghs', $err ); }
		$n = imap_num_msg( $conn );
		imap_close( $conn );
		return 'Connected. The inbox has ' . (int) $n . ' emails.';
	}

	/** Fetch new emails (by UID, so reading mail in webmail does not matter). */
	public static function fetch_new( $max = 20 ) {
		list( $conn, $err ) = self::open();
		if ( ! $conn ) { return array( 'ok' => false, 'count' => 0, 'error' => $err ); }

		$own   = strtolower( self::from_email() );
		$since = strtotime( (string) GHS_CRM_Core::get( 'imap_since' ) . ' 00:00:00 UTC' ) ?: time();
		$last  = (int) get_option( 'ghs_crm_imap_last_uid', 0 );
		$uids  = array();

		if ( $last > 0 ) {
			$ov = imap_fetch_overview( $conn, ( $last + 1 ) . ':*', FT_UID );
			if ( $ov ) { foreach ( $ov as $o ) { if ( (int) $o->uid > $last ) { $uids[] = (int) $o->uid; } } }
		} else {
			$found = imap_search( $conn, 'SINCE "' . gmdate( 'd-M-Y', $since ) . '"', SE_UID );
			$uids  = $found ? array_map( 'intval', $found ) : array();
		}
		sort( $uids );
		$uids  = array_slice( $uids, 0, $max );
		$count = 0;

		foreach ( $uids as $uid ) {
			$raw = imap_fetchheader( $conn, $uid, FT_UID );
			$h   = imap_rfc822_parse_headers( $raw );
			$ok  = self::should_import( $h, $raw, $own, $since );
			if ( $ok ) {
				$from  = $h->from[0];
				$email = strtolower( $from->mailbox . '@' . $from->host );
				$name  = ! empty( $from->personal ) ? self::decode_header( $from->personal ) : '';
				$cid   = GHS_CRM_Core::upsert_customer( array( 'name' => $name, 'email' => $email, 'source' => 'Email' ) );
				if ( $cid ) {
					$body = self::clean_body( self::get_body( $conn, $uid ) );
					$subj = ! empty( $h->subject ) ? self::decode_header( $h->subject ) : '(no subject)';
					$mid  = isset( $h->message_id ) ? trim( $h->message_id ) : '';
					$rep  = isset( $h->in_reply_to ) ? trim( $h->in_reply_to ) : '';
					if ( GHS_CRM_Core::add_inbound( $cid, $subj, $body, $mid, $rep ) ) { $count++; }
				}
			}
			update_option( 'ghs_crm_imap_last_uid', $uid, false );
		}
		imap_errors();
		imap_alerts();
		imap_close( $conn );
		return array( 'ok' => true, 'count' => $count, 'error' => '' );
	}

	private static function should_import( $h, $raw, $own, $since ) {
		if ( empty( $h->from[0] ) || empty( $h->from[0]->mailbox ) || empty( $h->from[0]->host ) ) { return false; }
		$email = strtolower( $h->from[0]->mailbox . '@' . $h->from[0]->host );
		if ( $email === $own ) { return false; }
		if ( preg_match( '/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|bounce)/i', $h->from[0]->mailbox ) ) { return false; }
		if ( preg_match( '/^Auto-Submitted:\s*(?!no\b)/mi', $raw ) ) { return false; }
		if ( preg_match( '/^(Precedence:\s*(bulk|junk|list)|X-Autoreply:|X-Autorespond:|List-Unsubscribe:)/mi', $raw ) ) { return false; }
		$ts = ! empty( $h->date ) ? strtotime( $h->date ) : time();
		if ( $ts && $ts < $since ) { return false; }
		return true;
	}

	private static function decode_header( $str ) {
		$out = '';
		foreach ( (array) imap_mime_header_decode( $str ) as $p ) {
			$cs   = strtolower( $p->charset );
			$out .= ( $cs === 'default' || $cs === 'utf-8' ) ? $p->text : self::to_utf8( $p->text, $cs );
		}
		return trim( $out );
	}

	private static function to_utf8( $text, $charset ) {
		if ( ! $charset || strtolower( $charset ) === 'utf-8' ) { return $text; }
		$r = @mb_convert_encoding( $text, 'UTF-8', $charset );
		return $r !== false && $r !== null ? $r : $text;
	}

	private static function get_body( $conn, $uid ) {
		$s = imap_fetchstructure( $conn, $uid, FT_UID );
		$plain = '';
		$html  = '';
		if ( $s ) { self::walk( $conn, $uid, $s, '', $plain, $html ); }
		if ( trim( $plain ) !== '' ) { return $plain; }
		$html = preg_replace( '#<(style|script)[^>]*>.*?</\1>#is', '', $html );
		$html = preg_replace( '#<(br|/p|/div|/tr|/li)[^>]*>#i', "\n", $html );
		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	}

	private static function walk( $conn, $uid, $p, $section, &$plain, &$html ) {
		if ( (int) $p->type === 1 && ! empty( $p->parts ) ) {
			foreach ( $p->parts as $i => $sub ) {
				self::walk( $conn, $uid, $sub, $section === '' ? (string) ( $i + 1 ) : $section . '.' . ( $i + 1 ), $plain, $html );
			}
			return;
		}
		if ( (int) $p->type !== 0 ) { return; }
		if ( ! empty( $p->disposition ) && strtolower( $p->disposition ) === 'attachment' ) { return; }
		$data = imap_fetchbody( $conn, $uid, $section === '' ? '1' : $section, FT_UID | FT_PEEK );
		if ( (int) $p->encoding === 3 ) { $data = base64_decode( $data ); }
		elseif ( (int) $p->encoding === 4 ) { $data = quoted_printable_decode( $data ); }
		$charset = 'UTF-8';
		if ( ! empty( $p->parameters ) ) {
			foreach ( $p->parameters as $q ) { if ( strtolower( $q->attribute ) === 'charset' ) { $charset = $q->value; } }
		}
		$data = self::to_utf8( $data, $charset );
		if ( strtoupper( $p->subtype ) === 'HTML' ) { $html .= $data; } else { $plain .= $data; }
	}

	/** Remove quoted earlier messages and trim length. */
	private static function clean_body( $t ) {
		$t = str_replace( array( "\r\n", "\r" ), "\n", $t );
		$t = preg_split( '/\n(?:On .{5,250}?wrote:|-{2,}\s*Original Message\s*-{2,}|_{5,}\n?From:|From:.{3,200}\nSent:)/si', "\n" . $t, 2 )[0];
		$lines = array();
		foreach ( explode( "\n", $t ) as $l ) { if ( substr( ltrim( $l ), 0, 1 ) !== '>' ) { $lines[] = $l; } }
		$t = trim( implode( "\n", $lines ) );
		$t = preg_replace( "/\n{3,}/", "\n\n", $t );
		return mb_substr( $t, 0, 6000 );
	}

	/* ---------- SEND ---------- */

	public static function from_email() {
		$e = trim( (string) GHS_CRM_Core::get( 'from_email' ) );
		if ( ! $e ) { $e = trim( (string) GHS_CRM_Core::get( 'smtp_user' ) ); }
		if ( ! $e ) { $e = trim( (string) GHS_CRM_Core::get( 'imap_user' ) ); }
		return $e;
	}

	private static function smtp_creds() {
		$user = trim( (string) GHS_CRM_Core::get( 'smtp_user' ) ) ?: trim( (string) GHS_CRM_Core::get( 'imap_user' ) );
		$pass = GHS_CRM_Core::has_secret( 'smtp_pass' ) ? GHS_CRM_Core::secret( 'smtp_pass' ) : GHS_CRM_Core::secret( 'imap_pass' );
		return array( $user, $pass );
	}

	/** Send an email through Hostinger SMTP. Returns the Message-ID string or WP_Error. */
	public static function send( $to, $to_name, $subject, $body, $in_reply_to = '' ) {
		list( $user, $pass ) = self::smtp_creds();
		$host = trim( (string) GHS_CRM_Core::get( 'smtp_host' ) );
		$port = (int) GHS_CRM_Core::get( 'smtp_port' ) ?: 465;
		if ( ! $user || ! $pass || ! $host ) { return new WP_Error( 'ghs', 'SMTP login is not saved yet (Settings page).' ); }

		$from_email = self::from_email();
		$from_name  = (string) GHS_CRM_Core::get( 'from_name' );
		$error      = null;

		$init = function ( $m ) use ( $host, $port, $user, $pass, $from_email, $from_name ) {
			$m->isSMTP();
			$m->Host        = $host;
			$m->Port        = $port;
			$m->SMTPAuth    = true;
			$m->Username    = $user;
			$m->Password    = $pass;
			$m->SMTPSecure  = $port === 465 ? 'ssl' : 'tls';
			$m->SMTPAutoTLS = $port !== 465;
			$m->Timeout     = 25;
			$m->setFrom( $from_email, $from_name, false );
		};
		$fail = function ( $e ) use ( &$error ) { $error = $e; };
		add_action( 'phpmailer_init', $init, 9999 );
		add_action( 'wp_mail_failed', $fail );

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( $in_reply_to ) {
			$headers[] = 'In-Reply-To: ' . $in_reply_to;
			$headers[] = 'References: ' . $in_reply_to;
		}
		if ( GHS_CRM_Core::get( 'bcc_self' ) && $from_email ) { $headers[] = 'Bcc: ' . $from_email; }

		$recipient = $to_name ? sprintf( '"%s" <%s>', str_replace( '"', '', $to_name ), $to ) : $to;
		$ok = wp_mail( $recipient, $subject, $body, $headers );

		remove_action( 'phpmailer_init', $init, 9999 );
		remove_action( 'wp_mail_failed', $fail );

		if ( ! $ok ) {
			return new WP_Error( 'ghs', $error instanceof WP_Error ? $error->get_error_message() : 'Sending failed.' );
		}
		global $phpmailer;
		$mid = ( is_object( $phpmailer ) && method_exists( $phpmailer, 'getLastMessageID' ) ) ? $phpmailer->getLastMessageID() : '';
		return $mid ?: 'sent-' . wp_generate_password( 12, false );
	}

	public static function test_smtp() {
		list( $user ) = self::smtp_creds();
		$to = self::from_email() ?: $user;
		$r  = self::send( $to, '', 'GHS Smart CRM test email', "This is a test email from GHS Smart CRM.\nIf you can read this, sending works.", '' );
		return is_wp_error( $r ) ? $r : 'Test email sent to ' . $to . '. Check that inbox.';
	}
}
