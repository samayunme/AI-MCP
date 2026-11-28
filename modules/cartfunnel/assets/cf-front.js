/* CartFunnel on funnel steps: order bumps, product options and the two-step checkout. */
(function ($) {
	'use strict';
	var C = window.CartFunnel || {};
	if (!C.step) { return; }
	function url(endpoint) { return (C.ajax || '').replace('%%endpoint%%', endpoint); }
	function refresh() { $(document.body).trigger('update_checkout'); }
	function busy(el, on) { $(el).toggleClass('cf-busy', !!on); }

	/* Order bumps */
	$(document.body).on('change', '.cf-bump-toggle', function () {
		var box = $(this).closest('.cf-bump');
		var on = this.checked;
		box.toggleClass('is-on', on);
		busy(box, true);
		$.post(url('cartfunnel_bump'), { nonce: C.nonce, step: $(this).data('step'), bump: $(this).data('bump'), on: on ? 1 : 0 })
			.always(function () { busy(box, false); refresh(); });
	});

	/* Product options: radio / checkbox and quantity */
	function sendOptions(wrap) {
		var items = [];
		var mode = wrap.data('mode');
		wrap.find('.cf-option').each(function () {
			var row = $(this);
			var pick = row.find('input[name="cf_option"]');
			var qty = row.find('.cf-option-qty');
			var chosen = mode === 'none' ? true : pick.is(':checked');
			row.toggleClass('is-on', chosen);
			if (chosen) { items.push({ product: mode === 'none' ? qty.data('product') : pick.val(), qty: qty.length ? qty.val() : 1 }); }
		});
		if (!items.length) { return; }
		busy(wrap, true);
		$.post(url('cartfunnel_options'), { nonce: C.nonce, step: wrap.data('step'), items: items })
			.always(function () { busy(wrap, false); refresh(); });
	}
	var timer;
	$(document.body).on('change', '.cf-options input[name="cf_option"]', function () { sendOptions($(this).closest('.cf-options')); });
	$(document.body).on('input change', '.cf-options .cf-option-qty', function () {
		var wrap = $(this).closest('.cf-options');
		clearTimeout(timer);
		timer = setTimeout(function () { sendOptions(wrap); }, 500);
	});
	$(document.body).on('click', '.cf-option-qty', function (e) { e.stopPropagation(); });

	/* Two-step checkout: details first, then payment */
	if (C.layout === 'two-step') {
		$(function () {
			var form = $('form.checkout');
			if (!form.length || form.find('.cf-steps-nav').length) { return; }
			var details = form.find('#customer_details');
			var review = form.find('#order_review_heading, #order_review');
			if (!details.length) { return; }
			var nav = $('<div class="cf-steps-nav"><span class="is-active">1. ' + 'Your details' + '</span><span>2. ' + 'Payment' + '</span></div>');
			form.prepend(nav);
			var next = $('<p class="cf-step-next"><button type="button" class="button alt cf-button">' + C.i18n.next + '</button></p>');
			var back = $('<p class="cf-step-back"><a href="#">&larr; ' + C.i18n.back + '</a></p>');
			details.after(next);
			review.first().before(back);
			function show(step, quiet) {
				var one = step === 1;
				details.toggle(one); next.toggle(one);
				review.toggle(!one); back.toggle(!one);
				nav.find('span').eq(0).toggleClass('is-active', one);
				nav.find('span').eq(1).toggleClass('is-active', !one);
				if (!quiet) { $('html, body').animate({ scrollTop: form.offset().top - 40 }, 200); }
			}
			next.on('click', 'button', function () {
				var ok = true;
				details.find('.validate-required:visible').each(function () {
					var f = $(this).find('input, select, textarea').first();
					if (f.length && !String(f.val() || '').trim() && f.attr('type') !== 'checkbox') { ok = false; $(this).addClass('woocommerce-invalid'); }
				});
				if (!ok) { details.find('.woocommerce-invalid').first().find('input, select').first().trigger('focus'); return; }
				show(2);
			});
			back.on('click', 'a', function (e) { e.preventDefault(); show(1); });
			show(1, true);
			$(document.body).on('checkout_error', function () { if (details.find('.woocommerce-invalid').length) { show(1); } });
		});
	}
})(jQuery);
