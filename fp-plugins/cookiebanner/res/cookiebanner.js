// Loaded with defer. Without JavaScript the notice stays in the footer.
(function () {
	const banner = document.getElementById('cookie_banner');
	const button = banner && banner.querySelector('#btn-primary');
	if (!button) {
		return;
	}

	const root = document.documentElement;
	const viewport = window.visualViewport;
	const observer = window.ResizeObserver && new ResizeObserver(reserveSpace);
	let animation;

	// Leave enough scroll range to move the last control above the notice.
	function reserveSpace() {
		if (!banner.hidden) {
			root.style.setProperty('--cookiebanner-height', (banner.offsetHeight + 8) + 'px');
		}
	}

	// Pinch zoom and the on-screen keyboard can change the visible rectangle.
	function fitBanner() {
		if (viewport && viewport.width > 0 && viewport.height > 0) {
			banner.style.width = viewport.width + 'px';
			banner.style.left = viewport.offsetLeft + 'px';
			banner.style.bottom = Math.max(0, window.innerHeight - viewport.offsetTop - viewport.height) + 'px';
			banner.style.maxHeight = viewport.height / 2 + 'px';
			banner.classList.toggle('cookiebanner-compact', viewport.width < 160);
		}
		reserveSpace();
	}

	function hideBanner() {
		banner.hidden = true;
		root.classList.remove('cookiebanner-open');
		root.style.removeProperty('--cookiebanner-height');
		window.removeEventListener('resize', fitBanner);
		if (viewport) {
			viewport.removeEventListener('resize', fitBanner);
			viewport.removeEventListener('scroll', fitBanner);
		}
		if (observer) {
			observer.disconnect();
		}
	}

	function fade(show) {
		const opacity = getComputedStyle(banner).opacity;
		if (animation) {
			animation.cancel();
		}
		if (banner.animate && !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) {
			animation = banner.animate({ opacity: show ? [0, 1] : [opacity, 0] }, {
				duration: show ? 250 : 180,
				easing: 'ease-out'
			});
			if (!show) {
				animation.onfinish = hideBanner;
			}
		} else if (!show) {
			hideBanner();
		}
	}

	function showBanner() {
		document.body.appendChild(banner);
		banner.hidden = false;
		root.classList.add('cookiebanner-open');
		fitBanner();
		window.addEventListener('resize', fitBanner);
		if (viewport) {
			viewport.addEventListener('resize', fitBanner);
			viewport.addEventListener('scroll', fitBanner);
		}
		if (observer) {
			observer.observe(banner);
		}
		fade(true);
	}

	button.addEventListener('click', function () {
		document.cookie = 'cookiebanner=1; path=/';
		fade(false);
	});
	button.hidden = false;

	const reset = document.getElementById('DeleteCookie');
	if (reset) {
		reset.addEventListener('click', function (event) {
			event.preventDefault();
			document.cookie = 'cookiebanner=; path=/; Max-Age=0';
			showBanner();
		});
	}

	banner.hidden = /(?:^|;\s*)cookiebanner=1(?:;|$)/.test(document.cookie);
	if (!banner.hidden) {
		showBanner();
	}
})();
