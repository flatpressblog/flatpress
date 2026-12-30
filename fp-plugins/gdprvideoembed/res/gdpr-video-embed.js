/**
 * GDPR-Video-Embed | non-dynamic part
 */
function escapeHTML(str) {
	var div = document.createElement('div');
	div.appendChild(document.createTextNode(str));
	return div.innerHTML;
}

(function () {
	// Only handle supported embed URLs. The Newsbox preview uses srcdoc.
	function getVideo(frame) {
		var source = frame.getAttribute('data-src') || frame.getAttribute('src');
		if (!source || frame.hasAttribute('srcdoc')) {
			return null;
		}

		try {
			var url = new URL(source, document.baseURI);
			if (url.protocol !== 'https:' && url.protocol !== 'http:') {
				return null;
			}

			var match;
			if (/(^|\.)youtube(-nocookie)?\.com$/.test(url.hostname)) {
				match = url.pathname.match(/^\/embed\/([^/]+)/);
				return match ? { platform: 'youtube', value: match[1] } : null;
			}
			if (/(^|\.)vimeo\.com$/.test(url.hostname)) {
				match = url.pathname.match(/^\/video\/([^/]+)/);
				return match ? { platform: 'vimeo', value: match[1] } : null;
			}
			if (/(^|\.)facebook\.com$/.test(url.hostname) && url.pathname === '/plugins/video.php') {
				var href = new URL(url.searchParams.get('href'));
				if (/^https?:$/.test(href.protocol) && /(^|\.)facebook\.com$/.test(href.hostname)) {
					return { platform: 'facebook', value: href.href };
				}
			}
		} catch (error) {
			// A malformed URL must not interrupt the remaining frames.
			return null;
		}
		return null;
	}

	window.video_iframes = [];
	document.addEventListener('DOMContentLoaded', function () {
		// Take a snapshot before replacing any frames.
		document.querySelectorAll('iframe').forEach(function (frame) {
			var video = getVideo(frame);
			if (!video) {
				return;
			}

			var placeholder = document.createElement('article');
			var width = frame.getAttribute('width');
			var height = frame.getAttribute('height');
			var floatClass = 'video-float-nofloat';
			if (frame.classList.contains('right')) {
				floatClass = 'video-float-right';
			} else if (frame.classList.contains('left')) {
				floatClass = 'video-float-left';
			}

			placeholder.className = 'video-responsive_bbcode_video ' + floatClass;
			placeholder.dataset.index = window.video_iframes.push(frame) - 1;
			frame.parentNode.classList.remove('video-float-left', 'video-float-right', 'video-float-nofloat');
			frame.parentNode.classList.add(floatClass);
			if (width && height) {
				placeholder.setAttribute('style', 'width: ' + width + 'px; height: ' + height + 'px');
			}

			var token = video.platform === 'facebook' ? /%video_url%/g : /%id%/g;
			placeholder.innerHTML = window.gdprConfig.text[video.platform].replace(token, function () {
				return escapeHTML(video.value);
			});

			// Each consent button restores only its own frame.
			var button = placeholder.querySelector('button');
			button.type = 'button';
			button.addEventListener('click', function () {
				if (frame.dataset.src) {
					frame.src = frame.dataset.src;
					frame.removeAttribute('data-src');
				}
				placeholder.parentNode.replaceChild(frame, placeholder);
			});
			frame.parentNode.replaceChild(placeholder, frame);
		});
	});
})();
