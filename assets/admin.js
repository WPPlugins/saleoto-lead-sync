(function () {
	'use strict';

	document.querySelectorAll('.saleoto-lead-toggle-all').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var group = btn.getAttribute('data-group');
			if (!group) {
				return;
			}
			var cbs = document.querySelectorAll('.saleoto-lead-cb-' + group);
			var anyOff = Array.prototype.some.call(cbs, function (cb) {
				return !cb.checked;
			});
			Array.prototype.forEach.call(cbs, function (cb) {
				cb.checked = anyOff;
			});
		});
	});
})();
