<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Quotes, orders aur PDF ka logic. */
class GHS_CRM_Quotes {

	const QUOTE_STATUS   = array( 'draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'rejected' => 'Rejected' );
	const ORDER_STATUS   = array( 'confirmed' => 'Confirmed', 'in_production' => 'In production', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled' );
	const PAYMENT_STATUS = array( 'unpaid' => 'Unpaid', 'advance_paid' => 'Advance paid', 'paid' => 'Paid' );

	public static function number( $id ) {
		return 'GHS-Q-' . gmdate( 'Y' ) . '-' . str_pad( (string) $id, 4, '0', STR_PAD_LEFT );
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . GHS_CRM_DB::table_quotes() . ' WHERE id = %d', $id ) );
	}

	public static function get_order( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . GHS_CRM_DB::table_orders() . ' WHERE id = %d', $id ) );
	}

	public static function items( $quote ) {
		$list = json_decode( $quote->items, true );
		return is_array( $list ) ? $list : array();
	}

	/** POST rows ko saaf karke items + total banata hai. */
	public static function build_items( $post ) {
		$items = array();
		$sum   = 0.0;
		$p = isset( $post['it_product'] ) && is_array( $post['it_product'] ) ? wp_unslash( $post['it_product'] ) : array();
		$d = isset( $post['it_desc'] ) && is_array( $post['it_desc'] ) ? wp_unslash( $post['it_desc'] ) : array();
		$q = isset( $post['it_qty'] ) && is_array( $post['it_qty'] ) ? $post['it_qty'] : array();
		$u = isset( $post['it_price'] ) && is_array( $post['it_price'] ) ? $post['it_price'] : array();
		foreach ( $p as $i => $name ) {
			$name = sanitize_text_field( $name );
			if ( '' === $name ) {
				continue;
			}
			$qty   = isset( $q[ $i ] ) ? max( 0, absint( $q[ $i ] ) ) : 0;
			$price = isset( $u[ $i ] ) ? max( 0, round( (float) $u[ $i ], 2 ) ) : 0;
			$items[] = array(
				'product' => $name,
				'desc'    => isset( $d[ $i ] ) ? sanitize_text_field( $d[ $i ] ) : '',
				'qty'     => $qty,
				'price'   => $price,
			);
			$sum += $qty * $price;
		}
		return array( $items, $sum );
	}

	public static function latest_open_deal( $customer_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . GHS_CRM_DB::table_deals() . " WHERE customer_id = %d AND stage NOT IN ('lost','delivered') ORDER BY updated_at DESC LIMIT 1", $customer_id ) );
	}

	public static function mark_sent( $id ) {
		global $wpdb;
		$qt = self::get( $id );
		if ( ! $qt || 'draft' !== $qt->status ) {
			return;
		}
		$wpdb->update( GHS_CRM_DB::table_quotes(), array( 'status' => 'sent', 'sent_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		GHS_CRM_Customers::add_event( $qt->customer_id, 'quote', 'Quote sent: ' . self::number( $id ), 'Total $' . number_format( (float) $qt->total, 2 ) );
		if ( $qt->deal_id ) {
			GHS_CRM_Pipeline::move( $qt->deal_id, 'quote_sent' );
		}
	}

	public static function mark_rejected( $id ) {
		global $wpdb;
		$qt = self::get( $id );
		if ( ! $qt || in_array( $qt->status, array( 'accepted', 'rejected' ), true ) ) {
			return;
		}
		$wpdb->update( GHS_CRM_DB::table_quotes(), array( 'status' => 'rejected', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		GHS_CRM_Customers::add_event( $qt->customer_id, 'quote', 'Quote rejected: ' . self::number( $id ), '' );
	}

	/** Accepted => Order banta hai. Return order id. */
	public static function accept( $id ) {
		global $wpdb;
		$qt = self::get( $id );
		if ( ! $qt || 'accepted' === $qt->status ) {
			return 0;
		}
		$now = current_time( 'mysql' );
		$wpdb->update( GHS_CRM_DB::table_quotes(), array( 'status' => 'accepted', 'updated_at' => $now ), array( 'id' => $id ) );
		$wpdb->insert( GHS_CRM_DB::table_orders(), array(
			'quote_id'    => (int) $id,
			'customer_id' => (int) $qt->customer_id,
			'deal_id'     => (int) $qt->deal_id,
			'total'       => $qt->total,
			'order_date'  => current_time( 'Y-m-d' ),
			'status'      => 'confirmed',
			'payment_status' => 'unpaid',
			'created_at'  => $now,
			'updated_at'  => $now,
		) );
		$oid = (int) $wpdb->insert_id;
		GHS_CRM_Customers::add_event( $qt->customer_id, 'order', 'Quote accepted, order #' . $oid . ' created', 'Total $' . number_format( (float) $qt->total, 2 ) );
		if ( $qt->deal_id ) {
			GHS_CRM_Pipeline::move( $qt->deal_id, 'order_confirmed' );
		}
		return $oid;
	}

	public static function update_order( $id, $row ) {
		global $wpdb;
		$old = self::get_order( $id );
		if ( ! $old ) {
			return;
		}
		$row['updated_at'] = current_time( 'mysql' );
		$wpdb->update( GHS_CRM_DB::table_orders(), $row, array( 'id' => $id ) );
		if ( $old->status !== $row['status'] ) {
			GHS_CRM_Customers::add_event( $old->customer_id, 'order', 'Order #' . $id . ' status: ' . self::ORDER_STATUS[ $row['status'] ], '' );
			$map = array( 'in_production' => 'in_production', 'delivered' => 'delivered' );
			if ( $old->deal_id && isset( $map[ $row['status'] ] ) ) {
				GHS_CRM_Pipeline::move( $old->deal_id, $map[ $row['status'] ] );
			}
		}
		if ( $old->payment_status !== $row['payment_status'] ) {
			GHS_CRM_Customers::add_event( $old->customer_id, 'order', 'Order #' . $id . ' payment: ' . self::PAYMENT_STATUS[ $row['payment_status'] ], '' );
		}
	}

	private static function txt( $s ) {
		$o = @iconv( 'UTF-8', 'windows-1252//TRANSLIT//IGNORE', (string) $s );
		return false === $o ? preg_replace( '/[^\x20-\x7E]/', '?', (string) $s ) : $o;
	}

	/** Logo ko safed background wali JPEG banata hai (FPDF PNG alpha nahi samajhta). */
	private static function logo_file() {
		$url = get_option( 'ghs_crm_logo_url', '' );
		if ( '' === $url || ! function_exists( 'imagecreatefromstring' ) ) {
			return '';
		}
		$aid  = attachment_url_to_postid( $url );
		$path = $aid ? get_attached_file( $aid ) : '';
		if ( ! $path || ! file_exists( $path ) ) {
			return '';
		}
		$img = @imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore
		if ( ! $img ) {
			return '';
		}
		$w = imagesx( $img );
		$h = imagesy( $img );
		$bg = imagecreatetruecolor( $w, $h );
		imagefill( $bg, 0, 0, imagecolorallocate( $bg, 255, 255, 255 ) );
		imagecopy( $bg, $img, 0, 0, 0, 0, $w, $h );
		$tmp = wp_tempnam( 'ghs-logo' ) . '.jpg';
		imagejpeg( $bg, $tmp, 90 );
		return $tmp;
	}

	public static function output_pdf( $id ) {
		require_once GHS_CRM_DIR . 'lib/fpdf.php';
		$qt = self::get( $id );
		$c  = $qt ? GHS_CRM_Customers::get( $qt->customer_id ) : null;
		if ( ! $qt || ! $c ) {
			wp_die( 'Quote not found.' );
		}
		$pdf = new FPDF( 'P', 'mm', 'A4' );
		$pdf->SetAutoPageBreak( true, 20 );
		$pdf->AddPage();
		$logo = self::logo_file();
		if ( $logo ) {
			$pdf->Image( $logo, 15, 12, 40 );
			@unlink( $logo ); // phpcs:ignore
		} else {
			$pdf->SetFont( 'Helvetica', 'B', 20 );
			$pdf->SetXY( 15, 14 );
			$pdf->Cell( 80, 10, 'GHS Custom Gear' );
		}
		$pdf->SetFont( 'Helvetica', 'B', 22 );
		$pdf->SetXY( 120, 14 );
		$pdf->Cell( 75, 10, 'QUOTATION', 0, 1, 'R' );
		$pdf->SetFont( 'Helvetica', '', 10 );
		$pdf->SetXY( 120, 24 );
		$pdf->MultiCell( 75, 5.5, 'No: ' . self::number( $id ) . "\nDate: " . gmdate( 'Y-m-d', strtotime( $qt->created_at ) ) . "\nValid until: " . ( $qt->valid_until ?: '-' ), 0, 'R' );

		$pdf->SetXY( 15, 42 );
		$pdf->SetFont( 'Helvetica', 'B', 10 );
		$pdf->Cell( 90, 6, 'From', 0, 0 );
		$pdf->Cell( 90, 6, 'To', 0, 1 );
		$pdf->SetFont( 'Helvetica', '', 10 );
		$y = $pdf->GetY();
		$pdf->MultiCell( 90, 5.5, "GHS Custom Gear\nCustom sportswear manufacturer\nSialkot, Pakistan\ninfo@ghscustomgear.com\nghscustomgear.com" );
		$pdf->SetXY( 105, $y );
		$to = trim( $c->company ) . "\n" . trim( $c->contact_name ) . "\n" . $c->email . "\n" . trim( $c->city . ' ' . $c->country );
		$pdf->MultiCell( 90, 5.5, self::txt( $to ) );

		$pdf->SetY( max( $pdf->GetY(), $y + 30 ) + 6 );
		$pdf->SetFillColor( 30, 41, 59 );
		$pdf->SetTextColor( 255, 255, 255 );
		$pdf->SetFont( 'Helvetica', 'B', 10 );
		$pdf->Cell( 55, 8, ' Product', 0, 0, 'L', true );
		$pdf->Cell( 60, 8, ' Description', 0, 0, 'L', true );
		$pdf->Cell( 20, 8, 'Qty', 0, 0, 'R', true );
		$pdf->Cell( 22, 8, 'Unit USD', 0, 0, 'R', true );
		$pdf->Cell( 23, 8, 'Total USD', 0, 1, 'R', true );
		$pdf->SetTextColor( 0, 0, 0 );
		$pdf->SetFont( 'Helvetica', '', 9 );
		foreach ( self::items( $qt ) as $it ) {
			$pdf->Cell( 55, 7, ' ' . self::txt( mb_substr( $it['product'], 0, 30 ) ), 'B', 0 );
			$pdf->Cell( 60, 7, ' ' . self::txt( mb_substr( $it['desc'], 0, 36 ) ), 'B', 0 );
			$pdf->Cell( 20, 7, (string) (int) $it['qty'], 'B', 0, 'R' );
			$pdf->Cell( 22, 7, number_format( (float) $it['price'], 2 ), 'B', 0, 'R' );
			$pdf->Cell( 23, 7, number_format( $it['qty'] * $it['price'], 2 ), 'B', 1, 'R' );
		}
		$pdf->Ln( 3 );
		$pdf->SetFont( 'Helvetica', '', 10 );
		$pdf->Cell( 155, 7, 'Shipping', 0, 0, 'R' );
		$pdf->Cell( 25, 7, number_format( (float) $qt->shipping, 2 ), 0, 1, 'R' );
		$pdf->SetFont( 'Helvetica', 'B', 11 );
		$pdf->Cell( 155, 8, 'TOTAL (USD)', 0, 0, 'R' );
		$pdf->Cell( 25, 8, number_format( (float) $qt->total, 2 ), 0, 1, 'R' );
		if ( '' !== trim( $qt->notes ) ) {
			$pdf->Ln( 6 );
			$pdf->SetFont( 'Helvetica', 'B', 10 );
			$pdf->Cell( 0, 6, 'Notes', 0, 1 );
			$pdf->SetFont( 'Helvetica', '', 9 );
			$pdf->MultiCell( 0, 5, self::txt( $qt->notes ) );
		}
		$pdf->SetY( -22 );
		$pdf->SetFont( 'Helvetica', 'I', 8 );
		$pdf->Cell( 0, 5, 'GHS Custom Gear - Sialkot, Pakistan - 26 years of experience - info@ghscustomgear.com', 0, 0, 'C' );
		$pdf->Output( 'D', self::number( $id ) . '.pdf' );
		exit;
	}
}
