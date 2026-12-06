(function () {
	'use strict';
	var toast = document.getElementById('es-toast');
	function showToast(msg) {
		if (!toast) return;
		toast.textContent = msg;
		toast.classList.add('is-visible');
		setTimeout(function () { toast.classList.remove('is-visible'); }, 3200);
	}
	if (toast && toast.classList.contains('is-visible') && toast.textContent.trim()) {
		setTimeout(function () { toast.classList.remove('is-visible'); }, 3400);
	}
	var copyBtn = document.getElementById('es-copy-rule');
	if (copyBtn && navigator.clipboard) {
		copyBtn.addEventListener('click', function () {
			navigator.clipboard.writeText(copyBtn.getAttribute('data-rule') || '').then(function () {
				showToast(typeof ESYNC_DATA !== 'undefined' ? ESYNC_DATA.copied : 'Copied!');
			});
		});
	}
})();
