/* global app, jQuery */
(function ($) {
	'use strict';

	function resolveMainPageApp() {
		var appName = 'MANAGEMENT';
		var $body = $('body');
		if ($body.attr('data-app') !== appName) {
			$body.attr('data-app', appName);
		}
		try {
			window.__mkAppName = appName;
		} catch (e) { /* ignore */ }
	}

	$(function () {
		resolveMainPageApp();
		if (typeof app !== 'undefined' && app.event) {
			app.event.on('post.AjaxSave', resolveMainPageApp);
		}
	});
})(jQuery);
