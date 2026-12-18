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
 *
 * 2026-12-18 (owner: "the login popup on gend.me should be a built form instead of using the iframe; the iframe
 * oauth is only needed for users signing in from other sites"): where the theme sets window.gsLoginForm (gend.me and
 * its gend.me/... sites, whose wp-login.php is WordPress's own form), the popup holds a form of its own. It posts the
 * same fields to wp-login.php in the background (interim-login, so WordPress answers with its success page instead of
 * a redirect): every login check and security plugin still runs. Success reloads the page signed in; WordPress's own
 * error message shows in the form; any other answer (a plugin's extra step) is sent as a normal page login instead.
 * Other sites keep the frame: their sign-in page carries "Continue with gend.me".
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

	var built = !!window.gsLoginForm;
	var coarse = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
	var EYE = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';

	function formHtml() {
		return '<form class="gs-login-form" action="/wp-login.php" method="post" novalidate>'
			+ '<p class="gs-login-form__err" role="alert" hidden></p>'
			+ '<label class="gs-login-form__f" data-b><span>Email or username</span>'
			+ '<input type="text" name="log" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" enterkeyhint="next" required></label>'
			+ '<label class="gs-login-form__f" data-b><span>Password</span><span class="gs-login-form__pw">'
			+ '<input type="password" name="pwd" autocomplete="current-password" enterkeyhint="go" required>'
			+ '<button type="button" class="gs-login-form__eye" aria-label="Show password" aria-pressed="false">' + EYE + '</button></span></label>'
			+ '<label class="gs-login-form__rem" data-b><input type="checkbox" name="rememberme" value="forever"> Keep me signed in</label>'
			+ '<button type="submit" class="gs-login-form__go" data-b="pill">Log in</button>'
			+ '</form>';
	}

	function say(form, msg) {
		var el = form.querySelector('.gs-login-form__err');
		el.textContent = msg || '';
		el.hidden = !msg;
	}

	// Anything WordPress did not answer as "signed in" or "wrong details": log in as a normal page instead.
	function pageLogin(form) {
		var f = document.createElement('form');
		f.method = 'post';
		f.action = '/wp-login.php';
		f.hidden = true;
		[['log', form.log.value], ['pwd', form.pwd.value], ['redirect_to', window.location.href], ['wp-submit', 'Log In']]
			.concat(form.rememberme.checked ? [['rememberme', 'forever']] : [])
			.forEach(function (kv) {
				var i = document.createElement('input');
				i.type = 'hidden'; i.name = kv[0]; i.value = kv[1];
				f.appendChild(i);
			});
		document.body.appendChild(f);
		f.submit();
	}

	function submit(form) {
		var go = form.querySelector('.gs-login-form__go');
		if (go.disabled) {
			return;
		}
		var miss = !form.log.value.trim() ? form.log : (!form.pwd.value ? form.pwd : null);
		if (miss) {
			say(form, miss === form.log ? 'Enter your email or username.' : 'Enter your password.');
			miss.setAttribute('aria-invalid', 'true');
			miss.focus();
			return;
		}
		form.log.removeAttribute('aria-invalid');
		form.pwd.removeAttribute('aria-invalid');
		say(form, '');
		go.disabled = true;
		go.setAttribute('aria-busy', 'true');
		go.textContent = 'Logging in…';
		var body = new URLSearchParams();
		body.set('log', form.log.value.trim());
		body.set('pwd', form.pwd.value);
		if (form.rememberme.checked) {
			body.set('rememberme', 'forever');
		}
		body.set('wp-submit', 'Log In');
		body.set('interim-login', '1');
		body.set('redirect_to', window.location.href);
		var done = function () {
			go.disabled = false;
			go.removeAttribute('aria-busy');
			go.textContent = 'Log in';
		};
		fetch('/wp-login.php', { method: 'POST', body: body, credentials: 'same-origin', redirect: 'follow' })
			.then(function (r) { return r.text(); })
			.then(function (html) {
				var doc = new DOMParser().parseFromString(html, 'text/html');
				if (doc.body && doc.body.classList.contains('interim-login-success')) {
					go.textContent = 'Signed in';
					window.location.reload();
					return;
				}
				var err = doc.getElementById('login_error');
				if (err) {
					done();
					var t = (err.textContent || '').replace(/\s+/g, ' ').replace(/\s*Lost your password\?\s*$/i, '').trim();
					say(form, t || 'Those details did not match. Please try again.');
					form.pwd.value = '';
					form.pwd.setAttribute('aria-invalid', 'true');
					form.pwd.focus();
					return;
				}
				pageLogin(form);
			})
			.catch(function () {
				done();
				say(form, 'We could not reach the server. Check your connection and try again.');
			});
	}

	function bindForm() {
		var form = dialog.querySelector('.gs-login-form');
		var eye = form.querySelector('.gs-login-form__eye');
		eye.addEventListener('click', function () {
			var show = form.pwd.type === 'password';
			form.pwd.type = show ? 'text' : 'password';
			eye.setAttribute('aria-pressed', show ? 'true' : 'false');
			eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
		});
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			submit(form);
		});
		form.log.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && !e.isComposing) {
				e.preventDefault();
				form.pwd.focus();
			}
		});
	}

	// Cinematic entrance (same as the Register popup, Leo guest-auth.js): the card opens like a shutter (CSS) and
	// its pieces (title, fields, button, links) arrive one after another. Reduced motion: a short fade only.
	function buildIn() {
		clearTimeout(dialog._gsBT);
		var items = dialog.querySelectorAll('[data-b]');
		for (var i = 0; i < items.length; i++) {
			items[i].style.setProperty('--b', String(i));
		}
		dialog.removeAttribute('data-build');
		void dialog.offsetWidth; // restart the animations on every open
		dialog.setAttribute('data-build', 'in');
		dialog._gsBT = setTimeout(function () { dialog.removeAttribute('data-build'); }, 260 + items.length * 60 + 800);
	}

	function build() {
		dialog = document.createElement('dialog');
		dialog.className = 'gs-login-dialog';
		dialog.setAttribute('aria-labelledby', 'gs-login-title');
		dialog.innerHTML = '<div class="gs-login-dialog__head">'
			+ (built
				? '<div class="gs-login-dialog__headtxt"><h2 class="gs-login-dialog__title" id="gs-login-title" data-b>Log in</h2>'
					+ '<p class="gs-login-dialog__sub" data-b>Welcome back &middot; Members</p></div>'
				: '<h2 class="gs-login-dialog__title" id="gs-login-title">Log in</h2>')
			+ '<button type="button" class="gs-login-dialog__close" aria-label="Close">×</button>'
			+ '</div>'
			+ (built ? formHtml() : '<iframe class="gs-login-dialog__frame" title="Log in to gend.me"></iframe>')
			+ '<div class="gs-login-dialog__foot">'
			+ '<a href="/wp-login.php?action=lostpassword"' + (built ? ' data-b' : '') + '>Forgot password?</a>'
			+ '<a href="/launch" data-gsh-launch="" data-gsh-title="Start your 7-day free trial"' + (built ? ' data-b' : '') + '>New here? Start Free Trial</a>'
			+ '</div>';
		document.body.appendChild(dialog);
		if (built) {
			dialog.classList.add('gs-login-dialog--form');
			dialog.querySelector('.gs-login-dialog__title').setAttribute('tabindex', '-1');
			bindForm();
		} else {
			frame = dialog.querySelector('iframe');
			frame.addEventListener('load', onFrameLoad);
		}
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
		if (built) {
			var form = dialog.querySelector('.gs-login-form');
			say(form, '');
			dialog.showModal();
			buildIn();
			// Phones: no keyboard over the popup before they choose a field; elsewhere straight into the first field.
			if (coarse) {
				dialog.querySelector('.gs-login-dialog__title').focus();
			} else {
				form.log.focus();
			}
			return;
		}
		frame.src = '/wp-login.php?interim-login=1';
		dialog.showModal();
	});
})();
