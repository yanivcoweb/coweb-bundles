/* CoWeb Bundles — add / remove rows in the "תכולת החבילה" box. */
jQuery(function ($) {
	var $box = $('#coweb-bundles');
	if (!$box.length) {
		return;
	}
	var tpl = $('#coweb-bundles-row').html();

	$box.on('click', '.coweb-bundles-add', function () {
		$box.find('.coweb-bundles-table tbody').append(tpl);
		// WooCommerce's picker turns new .wc-product-search selects into search boxes on this event.
		$(document.body).trigger('wc-enhanced-select-init');
	});

	$box.on('click', '.coweb-bundles-remove', function () {
		$(this).closest('tr').remove();
	});
});
