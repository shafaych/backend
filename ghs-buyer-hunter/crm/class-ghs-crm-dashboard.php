<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GHS_CRM_Dashboard {

	private static function card( $label, $value, $hint, $url ) {
		printf(
			'<a href="%s" class="ghs-card-d"><div class="n">%s</div><div class="l">%s</div><div class="h">%s</div></a>',
			esc_url( admin_url( 'admin.php?page=' . $url ) ),
			esc_html( $value ),
			esc_html( $label ),
			esc_html( $hint )
		);
	}

	public static function render() {
		if ( ! current_user_can( GHS_CRM_Admin::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		GHS_CRM_DB::maybe_install();
		global $wpdb;
		$replies = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . GHS_CRM_DB::table_messages() . " WHERE direction = 'in' AND status = 'new'" );
		$drafts  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . GHS_CRM_DB::table_drafts() . " WHERE status = 'draft'" );
		$tasks   = GHS_CRM_Tasks::due_now();
		$open    = (float) $wpdb->get_var( 'SELECT COALESCE(SUM(value_usd),0) FROM ' . GHS_CRM_DB::table_deals() . " WHERE stage NOT IN ('delivered','lost')" );
		$prod    = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . GHS_CRM_DB::table_orders() . " WHERE status = 'in_production'" );
		$per     = array();
		foreach ( (array) $wpdb->get_results( 'SELECT stage, COUNT(*) c FROM ' . GHS_CRM_DB::table_deals() . ' GROUP BY stage' ) as $r ) {
			$per[ $r->stage ] = (int) $r->c;
		}
		$max = max( 1, $per ? max( $per ) : 1 );
		?>
		<div class="wrap">
		<h1>CRM Dashboard</h1>
		<style>
		.ghs-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin:14px 0;max-width:1100px}
		.ghs-card-d{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px;text-decoration:none;color:#1d2327;display:block}
		.ghs-card-d:hover{border-color:#2271b1}
		.ghs-card-d .n{font-size:28px;font-weight:700}.ghs-card-d .l{font-weight:600}.ghs-card-d .h{color:#646970;font-size:12px;margin-top:2px}
		.ghs-bar{background:#e5e7eb;border-radius:3px;height:10px;width:100%}.ghs-bar i{display:block;background:#2271b1;height:10px;border-radius:3px}
		</style>
		<div class="ghs-cards">
			<?php
			self::card( 'New replies waiting', $replies, 'Customers ke jawab jo abhi nahi dekhe', 'ghs-crm-inbox' );
			self::card( 'Drafts waiting for approval', $drafts, 'AI ne likha, aap ka Send baaqi', 'ghs-crm-inbox' );
			self::card( 'Tasks due today', count( $tasks ), 'Aaj aur guzre hue kaam', 'ghs-crm-tasks' );
			self::card( 'Open deals value', '$' . number_format( $open, 0 ), 'Delivered/Lost ke ilawa sab deals', 'ghs-crm-pipeline' );
			self::card( 'Orders in production', $prod, 'Abhi tayar ho rahe orders', 'ghs-crm-orders' );
			?>
		</div>

		<div style="display:flex;gap:24px;flex-wrap:wrap;max-width:1100px">
			<div style="flex:1;min-width:300px">
				<h2>Deals per stage</h2>
				<table class="widefat striped"><tbody>
				<?php foreach ( GHS_CRM_Pipeline::STAGES as $k => $label ) : $n = $per[ $k ] ?? 0; ?>
					<tr><td style="width:150px"><?php echo esc_html( $label ); ?></td>
					<td><div class="ghs-bar"><i style="width:<?php echo (int) round( 100 * $n / $max ); ?>%"></i></div></td>
					<td style="width:30px;text-align:right"><strong><?php echo (int) $n; ?></strong></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			</div>
			<div style="flex:1;min-width:300px">
				<h2>Today list</h2>
				<table class="widefat striped"><tbody>
				<?php if ( ! $tasks ) : ?><tr><td>Aaj koi task nahi.</td></tr><?php endif; ?>
				<?php foreach ( array_slice( $tasks, 0, 15 ) as $t ) : ?>
					<tr><td><strong><?php echo esc_html( $t->title ); ?></strong><br>
						<?php echo esc_html( ( $t->company ?: $t->email ) . ' - ' . $t->owner . ' - due ' . $t->due_date ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=ghs-crm-tasks' ) ); ?>">All tasks &rarr;</a></p>
			</div>
		</div>
		</div>
		<?php
	}
}
