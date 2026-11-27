/* CoWeb Bundles — the "חבילה" tab: rows of product (+ variation for a variable product) and quantity. */
jQuery(function ($) {
	var cfg = window.cowebBundlesAdmin || {};
	var showClass = 'show_if_' + cfg.type;

	// A bundle is sold like a simple product: show the price, tax, stock and shipping
	// fields WooCommerce marks for simple products for the bundle type too.
	$('#woocommerce-product-data .show_if_simple').addClass(showClass);
	$('.options_group.pricing').addClass(showClass);
	$('select#product-type').trigger('change');

	var $panel = $('#coweb_bundle_product_data');
	if (!$panel.length) {
		return;
	}
	var tpl = $('#coweb-bundles-row').html();

	function fillVariations($row, productId) {
		var $var = $row.find('.coweb-bundles-variation');
		$var.prop('hidden', true).empty().append($('<option value="0">').text(cfg.i18n.pick));
		if (!productId) {
			return;
		}
		$.getJSON(cfg.ajaxUrl, { action: 'coweb_bundles_variations', nonce: cfg.nonce, product: productId })
			.done(function (res) {
				if (!res || !res.success || !res.data.variable) {
					return; // not a variable product: the product itself goes in the bundle
				}
				if (!res.data.variations.length) {
					$var.empty().append($('<option value="0">').text(cfg.i18n.none));
				}
				$.each(res.data.variations, function (_, v) {
					$var.append($('<option>').val(v.id).text(v.label));
				});
				$var.prop('hidden', false);
			});
	}

	$panel.on('click', '.coweb-bundles-add', function () {
		$panel.find('.coweb-bundles-table tbody').append(tpl);
		// WooCommerce's picker turns new .wc-product-search selects into search boxes on this event.
		$(document.body).trigger('wc-enhanced-select-init');
	});

	$panel.on('change', '.coweb-bundles-product', function () {
		fillVariations($(this).closest('tr'), $(this).val());
	});

	$panel.on('click', '.coweb-bundles-remove', function () {
		$(this).closest('tr').remove();
	});
});
