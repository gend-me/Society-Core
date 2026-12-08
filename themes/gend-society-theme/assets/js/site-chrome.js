/**
 * GenD Society theme — 3D tilt of the marketing header (#main-3d-header).
 * Moved out of the header template part so the part stays plain markup.
 * Only runs while the header is visible (it is hidden for logged-in members).
 */
(function () {
	if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
		return;
	}
	document.addEventListener('mousemove', function (e) {
		var header = document.getElementById('main-3d-header');
		if (!header || getComputedStyle(header).display === 'none') {
			return;
		}
		var x = (window.innerWidth / 2 - e.pageX) / 130;
		var y = (window.innerHeight / 2 - e.pageY) / 130;
		header.style.transform = 'rotateY(' + (-x) + 'deg) rotateX(' + (y / 2) + 'deg)';
	});
})();

/**
 * Sign-in popup (2026-11-19). Any link with data-gs-login (the header "Log in" button) opens a dialog
 * holding WordPress's own compact login (wp-login.php?interim-login=1), so every login check, security
 * plugin and the site's login styling still apply. The link's href stays the normal login page, which
 * is what visitors get with no JavaScript, no <dialog> support, or a modified click (new tab).
 * On a successful login WordPress marks the frame's body .interim-login-success; the page then reloads
 * signed in.
 */
(function () {
	var dialog = null;
	var frame = null;

	function onFrameLoad() {
		var doc;
		try {
			doc = frame.contentDocument;
		} catch (err) {
			return;
		}
		if (!doc || !doc.body) {
			return;
		}
		if (doc.body.classList.contains('interim-login-success')) {
			window.location.reload();
			return;
		}
		// Fit the login page to the popup: drop its logo and the "session expired" notice, centre the form.
		var st = doc.createElement('style');
		st.textContent = 'html,body{background:transparent!important;min-height:0!important}'
			+ '#login{width:auto!important;max-width:360px;padding:4px 20px 0!important;margin:0 auto!important}'
			+ '#login h1,#login .message,#backtoblog,#nav,.privacy-policy-page-link,.language-switcher{display:none!important}';
		doc.head.appendChild(st);
	}

	function build() {
		dialog = document.createElement('dialog');
		dialog.className = 'gs-login-dialog';
		dialog.setAttribute('aria-labelledby', 'gs-login-title');
		dialog.innerHTML = '<div class="gs-login-dialog__head">'
			+ '<h2 class="gs-login-dialog__title" id="gs-login-title">Log in</h2>'
			+ '<button type="button" class="gs-login-dialog__close" aria-label="Close">×</button>'
			+ '</div>'
			+ '<iframe class="gs-login-dialog__frame" title="Log in to gend.me"></iframe>'
			+ '<div class="gs-login-dialog__foot">'
			+ '<a href="/wp-login.php?action=lostpassword">Forgot password?</a>'
			+ '<a href="/launch" data-gsh-launch="" data-gsh-title="Start your 7-day free trial">New here? Start Free Trial</a>'
			+ '</div>';
		document.body.appendChild(dialog);
		frame = dialog.querySelector('iframe');
		frame.addEventListener('load', onFrameLoad);
		dialog.querySelector('.gs-login-dialog__close').addEventListener('click', function () {
			dialog.close();
		});
		// A click on the dimmed backdrop lands on the dialog element itself.
		dialog.addEventListener('click', function (e) {
			if (e.target === dialog) {
				dialog.close();
			}
		});
	}

	document.addEventListener('click', function (e) {
		var link = e.target.closest ? e.target.closest('[data-gs-login]') : null;
		if (!link || typeof HTMLDialogElement === 'undefined') {
			return;
		}
		if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
			return;
		}
		e.preventDefault();
		if (!dialog) {
			build();
		}
		frame.src = '/wp-login.php?interim-login=1';
		dialog.showModal();
	});
})();
