<?php
/**
 * "מה בחבילה" table on a bundle's product page.
 *
 * @var array<string,mixed> $ctx  rows, components (?float), bundle (float), savings {amount, percent}
 */
defined('ABSPATH') || exit;

$rows       = $ctx['rows'];
$components = $ctx['components'];
$bundle     = (float) $ctx['bundle'];
$savings    = $ctx['savings'];
$has_prices = $components !== null;
?>
<section class="cdb-bundle" aria-labelledby="cdb-bundle-title">
	<h2 class="cdb-bundle__title" id="cdb-bundle-title">מה בחבילה</h2>
	<table class="cdb-bundle__table">
		<thead>
			<tr>
				<th class="cdb-bundle__th-item" colspan="2">מוצר</th>
				<th class="cdb-bundle__th-qty">כמות</th>
				<?php if ($has_prices) : ?>
					<th class="cdb-bundle__th-price">מחיר ליחידה</th>
					<th class="cdb-bundle__th-total">סה"כ</th>
				<?php endif; ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $row) : ?>
				<tr>
					<td class="cdb-bundle__thumb"><?php echo $row['thumb']; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					<td class="cdb-bundle__name">
						<?php if ($row['permalink']) : ?>
							<a href="<?php echo esc_url($row['permalink']); ?>"><?php echo esc_html($row['name']); ?></a>
						<?php else : ?>
							<?php echo esc_html($row['name']); ?>
						<?php endif; ?>
						<?php if ($row['variation'] !== '') : ?>
							<small class="cdb-bundle__variation"><?php echo esc_html($row['variation']); ?></small>
						<?php endif; ?>
					</td>
					<td class="cdb-bundle__qty"><?php echo (int) $row['qty']; ?></td>
					<?php if ($has_prices) : ?>
						<td class="cdb-bundle__price"><?php echo wp_kses_post(wc_price((float) $row['unit_price'])); ?></td>
						<td class="cdb-bundle__total"><?php echo wp_kses_post(wc_price((float) $row['line_total'])); ?></td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
		<?php // The comparison rows only make sense when the bundle actually beats buying the parts. ?>
		<?php if ($has_prices && $savings['amount'] > 0) : ?>
			<tfoot>
				<tr>
					<th colspan="4">שווי הרכיבים בנפרד</th>
					<td class="cdb-bundle__total"><?php echo wp_kses_post(wc_price((float) $components)); ?></td>
				</tr>
				<tr class="cdb-bundle__bundle-row">
					<th colspan="4">מחיר החבילה</th>
					<td class="cdb-bundle__total"><?php echo wp_kses_post(wc_price($bundle)); ?></td>
				</tr>
			</tfoot>
		<?php endif; ?>
	</table>
	<?php if ($savings['amount'] > 0) : ?>
		<p class="cdb-bundle__savings">
			בחבילה אתם חוסכים <strong><?php echo wp_kses_post(wc_price((float) $savings['amount'])); ?></strong>
			(<?php echo (int) $savings['percent']; ?>%) לעומת קנייה של כל מוצר בנפרד.
		</p>
	<?php endif; ?>
</section>
