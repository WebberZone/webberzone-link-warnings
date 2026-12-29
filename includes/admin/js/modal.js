/**
 * Modal functionality for External Link Accessibility plugin.
 *
 * @package WebberZone\Link_Warnings
 * @since 1.0.0
 */

(function () {
	'use strict';

	const settings = typeof wzlwSettings !== 'undefined' ? wzlwSettings : {};
	const method = settings.warningMethod || 'inline';

	// Modal elements.
	let modal = null;
	let modalTitle = null;
	let modalMessage = null;
	let modalUrl = null;
	let modalContinue = null;
	let modalCancel = null;
	let modalDismiss = null;
	let currentLink = null;
	let currentRule = null;
	let focusableElements = [];
	let firstFocusable = null;
	let lastFocusable = null;
	let hiddenElements = [];

	/**
	 * Initialize modal functionality.
	 */
	function init() {
		scanNonPostLinks();

		document.addEventListener('click', handleLinkClick);

		modal = document.getElementById('wzlw-modal');
		if (!modal) {
			return;
		}

		modalTitle = modal.querySelector('#wzlw-modal-title');
		modalMessage = modal.querySelector('#wzlw-modal-message');
		modalUrl = modal.querySelector('.wzlw-modal-url-value');
		modalContinue = modal.querySelector('[data-wzlw-continue]');
		modalCancel = modal.querySelector('.wzlw-modal-cancel');
		modalDismiss = modal.querySelector('[data-wzlw-dismiss]');

		if (settings.modalTitle) modalTitle.textContent = settings.modalTitle;
		if (settings.modalMessage) modalMessage.textContent = settings.modalMessage;
		if (settings.continueText) modalContinue.textContent = settings.continueText;
		if (settings.cancelText) modalCancel.textContent = settings.cancelText;

		modal.querySelectorAll('[data-wzlw-close]').forEach(function (element) {
			element.addEventListener('click', closeModal);
		});
		modalContinue.addEventListener('click', handleContinue);
		// On the document: a click on the dialog text moves focus to the body.
		document.addEventListener('keydown', handleKeydown);
	}

	// ─── DOM scan ─────────────────────────────────────────────────────────────

	/**
	 * Scan all links not already processed by PHP and apply the same rules.
	 */
	function scanNonPostLinks() {
		if (!settings.siteHost) {
			return;
		}

		const noIconWrapperClasses = Array.isArray(settings.noIconWrapperClass) ? settings.noIconWrapperClass : (settings.noIconWrapperClass ? [settings.noIconWrapperClass] : []);
		const forceExternalWrapperClasses = Array.isArray(settings.forceExternalWrapperClass) ? settings.forceExternalWrapperClass : (settings.forceExternalWrapperClass ? [settings.forceExternalWrapperClass] : []);
		const forceExternalClasses = Array.isArray(settings.forceExternalClass) ? settings.forceExternalClass : (settings.forceExternalClass ? [settings.forceExternalClass] : []);
		const affiliateWrapperClasses = Array.isArray(settings.affiliateWrapperClass) ? settings.affiliateWrapperClass : (settings.affiliateWrapperClass ? [settings.affiliateWrapperClass] : []);
		const affiliateClasses = Array.isArray(settings.affiliateClass) ? settings.affiliateClass : (settings.affiliateClass ? [settings.affiliateClass] : []);
		const noIconClasses = Array.isArray(settings.noIconClass) ? settings.noIconClass : (settings.noIconClass ? [settings.noIconClass] : []);

		const linksNeedingRedirectUrl = [];
		const linksNeedingConfirmUrl = [];

		document.querySelectorAll('a').forEach(function (link) {
			const href = link.getAttribute('href');
			if (!href) {
				return;
			}

			if (isServerProcessed(link) || hasServerToken(link, 'data-wzlw-disabled')) {
				return;
			}

			const inNoIconWrapper = noIconWrapperClasses.length && noIconWrapperClasses.some(function (c) { return link.closest('.' + CSS.escape(c)); });
			const inForceExtWrapper = forceExternalWrapperClasses.length && forceExternalWrapperClasses.some(function (c) { return link.closest('.' + CSS.escape(c)); });
			const hasForceExtClass = forceExternalClasses.length && forceExternalClasses.some(function (c) { return link.classList.contains(c); });
			const inAffiliateWrapper = affiliateWrapperClasses.length && affiliateWrapperClasses.some(function (c) { return link.closest('.' + CSS.escape(c)); });
			const hasAffiliateClass = affiliateClasses.length && affiliateClasses.some(function (c) { return link.classList.contains(c); });
			const hasNoIconClass = noIconClasses.length && noIconClasses.some(function (c) { return link.classList.contains(c); });

			const isAffiliate = !!(inAffiliateWrapper || hasAffiliateClass);
			const isForced = !!(isAffiliate || inForceExtWrapper || hasForceExtClass);
			const checkHref = normalizeRuleHref(href);
			const rule = matchRule(checkHref);
			// Read before the configured rel attributes can add "ugc".
			const isSuppressed = hasSkipClass(link);
			if (isSuppressed) {
				['url', 'external', 'blank', 'download', 'redirect-url'].forEach(function (name) {
					link.removeAttribute('data-wzlw-' + name);
				});
			}
			const warningsDisabled = !!settings.warningsDisabled || isSuppressed;
			const ruleMethod = rule && 'exclude' !== rule.action ? rule.action : '';
			let isExcluded = !isForced && !ruleMethod && (!!rule || isExcludedHref(checkHref));
			// PHP's exclusion stands unless a force class or a rule overrides it. A marker
			// without PHP's token was written by an author and is ignored.
			if (link.hasAttribute('data-wzlw-excluded')) {
				if (isPhpExcluded(link)) {
					if (!isForced && !ruleMethod) {
						return;
					}
					isExcluded = false;
				}
				link.removeAttribute('data-wzlw-excluded');
			}
			// A rule overrides the excluded domains list, so only the site host makes its link internal.
			const isExternal = isForced || (!isExcluded && isExternalHref(checkHref, !!ruleMethod));
			const isDownload = !isExcluded && (isExternal || 'external' !== settings.downloadScope) && isDownloadHref(checkHref);
			applyLinkAttributes(link, isExternal, isAffiliate);
			// Users with warnings disabled keep the link classification but get no rule method.
			const linkRuleMethod = warningsDisabled ? '' : ruleMethod;
			if (!linkRuleMethod) {
				link.removeAttribute('data-wzlw-rule');
				link.removeAttribute('data-wzlw-method');
			}
			const hasTarget = opensNewTab(link);

			if (!linkRuleMethod && !shouldProcess(isExternal, hasTarget, isDownload)) {
				if (inNoIconWrapper && hasTarget) {
					appendAriaLabel(link);
				}
				return;
			}

			// Excluded-domain links with target=_blank reach here under scope=both.
			// Suppress modal/data attrs but keep ARIA so screen readers know the tab will open.
			if (!isExternal && !isDownload && hasTarget && isExcluded) {
				appendAriaLabel(link);
				return;
			}

			// Users with warnings disabled get the inline pass with the icon suppressed,
			// which leaves only the screen reader text for new-tab links.
			const linkMethod = warningsDisabled ? 'inline' : (linkRuleMethod || method);
			const isInlineMethod = ['inline', 'inline_modal', 'inline_redirect'].includes(linkMethod);
			const needsDataAttrs = !warningsDisabled && ['modal', 'inline_modal', 'redirect', 'inline_redirect'].includes(linkMethod);
			const needsRedirectUrl = ['redirect', 'inline_redirect'].includes(linkMethod);
			// Without PHP's token, a signed URL on the link was not written by PHP.
			const staleConfirm = isConfirmOnlyUrl(link.getAttribute('data-wzlw-redirect-url'));
			link.removeAttribute('data-wzlw-redirect-url');
			if (linkRuleMethod) {
				link.setAttribute('data-wzlw-rule', rule.id);
				link.setAttribute('data-wzlw-method', linkRuleMethod);
			}

			link.classList.add('wzlw-processed');
			if (isExternal) {
				link.classList.add('wzlw-external');
			}
			if (isDownload) {
				link.classList.add('wzlw-download');
			}
			if ((inNoIconWrapper || warningsDisabled) && noIconClasses.length) {
				noIconClasses.forEach(function (c) { link.classList.add(c); });
			}

			// Same-tab links don't open a new window.
			if (hasTarget) {
				appendAriaLabel(link);
			}

			if (needsDataAttrs) {
				link.setAttribute('data-wzlw-url', toSignableUrl(checkHref));
				if (isExternal) {
					link.setAttribute('data-wzlw-external', 'true');
				} else if (hasTarget) {
					link.setAttribute('data-wzlw-blank', 'true');
				}
				if (isDownload) {
					link.setAttribute('data-wzlw-download', 'true');
				}
				if (needsRedirectUrl) {
					(staleConfirm || isUntrustedLink(link) ? linksNeedingConfirmUrl : linksNeedingRedirectUrl).push(link);
				}
			}

			if (isInlineMethod) {
				// Indicators from a page cached before the token are kept as presentation, not trusted.
				const existing = getExistingIndicators(link);
				const indicator = buildIndicatorHtml(!!(warningsDisabled || inNoIconWrapper || hasNoIconClass || existing.visual), hasTarget && !existing.screenReader, isDownload, !hasVisibleText(link), isExternal);
				if (indicator) {
					link.insertAdjacentHTML('beforeend', indicator);
				}
			}
		});

		// Links signed by PHP in a form the browser parses differently, such as an href with
		// braces that esc_url_raw() strips, fail validation on click; sign them again.
		document.querySelectorAll('a[data-wzlw-redirect-url]').forEach(function (link) {
			if (settings.warningsDisabled || !link.hasAttribute('data-wzlw-redirect-url') || !isServerProcessed(link)) {
				return;
			}
			const destination = parseHttpUrl(link.getAttribute('href'));
			if (destination && !getRedirectUrl(link, destination) && !linksNeedingRedirectUrl.includes(link) && !linksNeedingConfirmUrl.includes(link)) {
				// A confirm-only signature from PHP stays confirm-only when the link is signed again.
				const confirmOnly = isConfirmOnlyUrl(link.getAttribute('data-wzlw-redirect-url')) || isUntrustedLink(link);
				link.setAttribute('data-wzlw-url', destination.href);
				(confirmOnly ? linksNeedingConfirmUrl : linksNeedingRedirectUrl).push(link);
			}
		});

		if (linksNeedingRedirectUrl.length) {
			fetchRedirectUrls(linksNeedingRedirectUrl, false);
		}
		if (linksNeedingConfirmUrl.length) {
			fetchRedirectUrls(linksNeedingConfirmUrl, true);
		}
	}

	/**
	 * Return true if a redirect URL carries a confirm-only signature.
	 *
	 * @param {string|null} value
	 * @return {boolean}
	 */
	function isConfirmOnlyUrl(value) {
		const url = parseHttpUrl(value);
		return !!url && '1' === url.searchParams.get('wzlw_confirm');
	}

	/**
	 * Return true if a link comes from content the site does not control, mirroring the
	 * rel="ugc" and preview checks in PHP's Content_Processor::process_content().
	 *
	 * @param {HTMLElement} link
	 * @return {boolean}
	 */
	function isUntrustedLink(link) {
		return !!settings.isPreview || (link.getAttribute('rel') || '').toLowerCase().split(/\s+/).includes('ugc');
	}

	/**
	 * Get the URL to send for signing: the href as the browser parses it, so the
	 * signed destination matches what a click would open.
	 *
	 * @param {string} href
	 * @return {string}
	 */
	function toSignableUrl(href) {
		const url = parseHttpUrl(href);
		return url ? url.href : href;
	}

	/**
	 * Return true if a link asks for no warning, mirroring PHP's Content_Processor::SKIP_CLASS.
	 * The class is ignored on user-generated links.
	 *
	 * @param {HTMLElement} link
	 * @return {boolean}
	 */
	function hasSkipClass(link) {
		return link.classList.contains('wzlw-skip-warning') && !(link.getAttribute('rel') || '').toLowerCase().split(/\s+/).includes('ugc');
	}

	/**
	 * Return true if PHP already processed this link.
	 *
	 * The marker class alone is not proof: a content author can write it, and any other
	 * attribute or indicator markup with it, so skipping on those would let any link
	 * opt out of every warning. PHP also leaves its per-request token on the link.
	 *
	 * @param {HTMLAnchorElement} link Link to test.
	 * @return {boolean}
	 */
	function isServerProcessed(link) {
		return link.classList.contains('wzlw-processed') && hasServerToken(link, 'data-wzlw-token');
	}

	/**
	 * Return true if a link attribute carries PHP's per-request token.
	 *
	 * @param {HTMLElement} link
	 * @param {string} name Attribute name.
	 * @return {boolean}
	 */
	function hasServerToken(link, name) {
		return !!settings.excludedToken && settings.excludedToken === link.getAttribute(name);
	}

	/**
	 * Return true if PHP excluded this link. PHP marks it with a per-request token,
	 * so a data-wzlw-excluded attribute written by a content author is ignored.
	 *
	 * @param {HTMLElement} link
	 * @return {boolean}
	 */
	function isPhpExcluded(link) {
		return hasServerToken(link, 'data-wzlw-excluded');
	}

	/**
	 * Apply configured rel and target attributes without replacing existing rel values.
	 *
	 * @param {HTMLAnchorElement} link Link to update.
	 * @param {boolean} isExternal Whether the link is external.
	 * @param {boolean} isAffiliate Whether the link is an affiliate link.
	 */
	function applyLinkAttributes(link, isExternal, isAffiliate) {
		let attributes = [];
		if (isExternal) {
			attributes = attributes.concat(Array.isArray(settings.linkAttributesExternal) ? settings.linkAttributesExternal : []);
		}
		if (isAffiliate) {
			attributes = attributes.concat(Array.isArray(settings.linkAttributesAffiliate) ? settings.linkAttributesAffiliate : []);
		}
		attributes = [...new Set(attributes)];

		if (attributes.includes('target_blank')) {
			link.setAttribute('target', '_blank');
		}

		const relValues = attributes.filter(function (attribute) {
			return ['nofollow', 'sponsored', 'ugc'].includes(attribute);
		});
		if (opensNewTab(link)) {
			['noopener', 'noreferrer'].forEach(function (attribute) {
				if (attributes.includes(attribute)) {
					relValues.push(attribute);
				}
			});
		}
		if (relValues.length) {
			const existing = (link.getAttribute('rel') || '').trim().split(/\s+/).filter(Boolean);
			relValues.forEach(function (value) {
				if (!existing.some(function (existingValue) { return existingValue.toLowerCase() === value; })) {
					existing.push(value);
				}
			});
			link.setAttribute('rel', existing.join(' '));
		}
	}

	/**
	 * Return true if a link opens in a new tab. HTML matches _blank case-insensitively.
	 *
	 * @param {HTMLElement} link
	 * @return {boolean}
	 */
	function opensNewTab(link) {
		return '_blank' === (link.getAttribute('target') || '').toLowerCase();
	}

	/**
	 * Determine if a URL points to an external host.
	 *
	 * @param {string} href
	 * @param {boolean} ignoreExcluded True to skip the excluded domains list.
	 * @return {boolean}
	 */
	function isExternalHref(href, ignoreExcluded) {
		if ((href.startsWith('/') && !href.startsWith('//')) || href.startsWith('#') || href.startsWith('?')) {
			return false;
		}
		try {
			const host = new URL(href, window.location.href).hostname.toLowerCase().replace(/\.$/, '');
			if (!host) {
				return false;
			}
			if (host === settings.siteHost) {
				return false;
			}
			const excludedDomains = ignoreExcluded ? [] : (settings.excludedDomains || []);
			for (const domain of excludedDomains) {
				if (domain.startsWith('*.')) {
					const base = domain.slice(2);
					if (base && host.endsWith('.' + base)) {
						return false;
					}
				} else if (host === domain) {
					return false;
				}
			}
			return true;
		} catch (e) {
			return false;
		}
	}

	/**
	 * Determine if a URL points to a configured downloadable file type.
	 *
	 * @param {string} href
	 * @return {boolean}
	 */
	function isDownloadHref(href) {
		let extensions = settings.downloadExtensions || [];
		extensions = Array.isArray(extensions) ? extensions : [extensions];
		extensions = extensions.map(function (extension) {
			return String(extension).trim().toLowerCase().replace(/^\.+/, '');
		});

		try {
			const url = new URL(href, window.location.href);
			if (!['http:', 'https:'].includes(url.protocol)) {
				return false;
			}

			const path = decodeURIComponent(url.pathname).replace(/\/+$/, '');
			const match = path.match(/\.([a-z0-9]+)$/i);
			return !!match && extensions.includes(match[1].toLowerCase());
		} catch (e) {
			return false;
		}
	}

	/**
	 * Return true if the href matches an excluded domain entry.
	 * Unlike isExternalHref, this does not check the site host.
	 *
	 * @param {string} href
	 * @return {boolean}
	 */
	function isExcludedHref(href) {
		if ((href.startsWith('/') && !href.startsWith('//')) || href.startsWith('#') || href.startsWith('?')) {
			return false;
		}
		try {
			const host = new URL(href, window.location.href).hostname.toLowerCase().replace(/\.$/, '');
			if (!host) {
				return false;
			}
			const excludedDomains = settings.excludedDomains || [];
			for (const domain of excludedDomains) {
				if (domain.startsWith('*.')) {
					const base = domain.slice(2);
					if (base && host.endsWith('.' + base)) {
						return true;
					}
				} else if (host === domain) {
					return true;
				}
			}
			return false;
		} catch (e) {
			return false;
		}
	}

	/**
	 * Lowercase ASCII letters only, mirroring PHP's Link_Rules::ascii_lower().
	 *
	 * @param {string} text
	 * @return {string}
	 */
	function asciiLower(text) {
		return text.replace(/[A-Z]/g, function (c) { return c.toLowerCase(); });
	}

	/**
	 * Normalize an href the way browsers do, mirroring PHP's Link_Rules::normalize_href().
	 *
	 * @param {string} href
	 * @return {string}
	 */
	function normalizeRuleHref(href) {
		const clean = href.replace(/[\t\n\r]/g, '').replace(/^[\x00-\x20]+|[\x00-\x20]+$/g, '');
		let cut = clean.search(/[?#]/);
		if (-1 === cut) {
			cut = clean.length;
		}
		return clean.slice(0, cut).replace(/\\/g, '/') + clean.slice(cut);
	}

	/**
	 * Build the strings a link is matched against, mirroring PHP's Link_Rules::get_subject().
	 *
	 * @param {string} href
	 * @return {{host: string, path: string}|null}
	 */
	function getRuleSubject(href) {
		const normalized = normalizeRuleHref(href);
		let rest;
		if (normalized.startsWith('//')) {
			rest = normalized.slice(2);
		} else if (/^https?:\/\//i.test(normalized)) {
			rest = normalized.replace(/^https?:\/\//i, '');
		} else if (normalized.startsWith('/')) {
			rest = (settings.siteHost || '') + normalized;
		} else {
			return null;
		}

		const hash = rest.indexOf('#');
		if (-1 !== hash) {
			rest = rest.slice(0, hash);
		}

		let split = rest.search(/[/?]/);
		if (-1 === split) {
			split = rest.length;
		}
		let host = rest.slice(0, split);
		let path = rest.slice(split);

		const at = host.lastIndexOf('@');
		if (-1 !== at) {
			host = host.slice(at + 1);
		}
		host = asciiLower(host.replace(/:\d*$/, '').replace(/\.+$/, ''));
		if (!host) {
			return null;
		}

		if ('' === path || '?' === path[0]) {
			path = '/' + path;
		}

		return { host: host, path: asciiLower(path) };
	}

	/**
	 * Match a subject against a pattern where * matches any characters,
	 * mirroring PHP's Link_Rules::wildcard_match().
	 *
	 * @param {string} pattern
	 * @param {string} subject
	 * @return {boolean}
	 */
	function wildcardMatch(pattern, subject) {
		let p = 0;
		let s = 0;
		let star = -1;
		let mark = 0;
		while (s < subject.length) {
			if (p < pattern.length && '*' !== pattern[p] && pattern[p] === subject[s]) {
				p++;
				s++;
			} else if (p < pattern.length && '*' === pattern[p]) {
				star = p++;
				mark = s;
			} else if (-1 !== star) {
				p = star + 1;
				s = ++mark;
			} else {
				return false;
			}
		}
		while (p < pattern.length && '*' === pattern[p]) {
			p++;
		}
		return p === pattern.length;
	}

	const linkRules = (Array.isArray(settings.linkRules) ? settings.linkRules : []).filter(function (rule) {
		return rule && 'string' === typeof rule.pattern && 'string' === typeof rule.action;
	});

	/**
	 * Find the first link rule that matches an href, mirroring PHP's Link_Rules::match().
	 *
	 * @param {string} href
	 * @return {Object|null}
	 */
	function matchRule(href) {
		if (!linkRules.length) {
			return null;
		}
		const subject = getRuleSubject(href);
		if (!subject) {
			return null;
		}
		for (const rule of linkRules) {
			if (matchesSubject(rule.pattern, subject)) {
				return rule;
			}
		}
		return null;
	}

	/**
	 * Match the host and path parts of a pattern separately, so a * in the host
	 * never reaches into the path, mirroring PHP's Link_Rules::matches_subject().
	 *
	 * @param {string} pattern
	 * @param {{host: string, path: string}} subject
	 * @return {boolean}
	 */
	function matchesSubject(pattern, subject) {
		const slash = pattern.indexOf('/');
		if (-1 === slash) {
			return wildcardMatch(pattern, subject.host);
		}
		return wildcardMatch(pattern.slice(0, slash), subject.host) && wildcardMatch(pattern.slice(slash), subject.path);
	}

	/**
	 * Get the rule that sets a link's warning method, from its href, never from its attributes.
	 *
	 * @param {HTMLElement} link
	 * @return {Object|null}
	 */
	function getLinkRule(link) {
		const rule = matchRule(link.getAttribute('href') || '');
		return rule && 'exclude' !== rule.action ? rule : null;
	}

	/**
	 * Mirror PHP's should_process_link() logic.
	 *
	 * @param {boolean} isExternal
	 * @param {boolean} hasTarget
	 * @return {boolean}
	 */
	function shouldProcess(isExternal, hasTarget, isDownload) {
		return 'both' === (settings.scope || 'external')
			? (isExternal || isDownload || hasTarget)
			: (isExternal || isDownload);
	}

	/**
	 * Append screen reader text to aria-label if one already exists.
	 *
	 * @param {HTMLElement} link
	 */
	function appendAriaLabel(link) {
		const srText = settings.screenReaderText || '';
		if (!srText) {
			return;
		}
		const existing = link.getAttribute('aria-label');
		if (existing && !existing.endsWith(srText)) {
			link.setAttribute('aria-label', existing + ', ' + srText);
		}
	}

	/**
	 * Build indicator HTML, mirroring PHP's get_visual_indicator() /
	 * add_indicator_to_link() logic.
	 *
	 * @param {boolean} suppress  True when the link has the no-icon class or is in a no-icon wrapper.
	 * @param {boolean} hasTarget True when the link has target="_blank".
	 * @param {boolean} isDownload True when the link points to a configured download extension.
	 * @param {boolean} iconOnly   True when the link has no visible text.
	 * @param {boolean} isExternal True when the link is external.
	 * @return {string}
	 */
	function buildIndicatorHtml(suppress, hasTarget, isDownload, iconOnly, isExternal) {
		const srText = settings.screenReaderText || '';
		const srSpan = srText && hasTarget ? '<span class="screen-reader-text">' + escHtml(srText) + '</span>' : '';

		if (suppress) {
			return srSpan;
		}

		// A visual indicator on an icon-only link breaks fixed-size icon layouts such as social buttons.
		if (iconOnly) {
			return srSpan;
		}

		const visual = settings.visualIndicator || 'icon';
		let html = srSpan;

		if ('icon' === visual || 'both' === visual) {
			const iconClass = isDownload ? 'wzlw-icon wzlw-download-icon' : 'wzlw-icon';
			// New-tab links have screen reader text; on same-tab links the icon is the only cue.
			let label = '';
			if (!hasTarget && isDownload) {
				label = settings.downloadLabel;
			} else if (!hasTarget && isExternal) {
				label = settings.externalLabel;
			}
			const a11y = label ? 'role="img" aria-label="' + escHtml(label) + '"' : 'aria-hidden="true"';
			html += '<span class="' + iconClass + '" ' + a11y + '></span>';
		}
		if ('text' === visual || 'both' === visual) {
			html += '<span class="wzlw-text" aria-hidden="true">' + escHtml(settings.indicatorText || '') + '</span>';
		}

		return html;
	}

	/**
	 * Return true if the link contains visible text, mirroring PHP's link_has_visible_text().
	 *
	 * @param {HTMLAnchorElement} link Link to test.
	 * @return {boolean}
	 */
	function hasVisibleText(link) {
		const clone = link.cloneNode(true);
		clone.querySelectorAll('svg, .screen-reader-text').forEach(function (el) { el.remove(); });
		return '' !== clone.textContent.replace(/[\s\u00a0]+/g, '');
	}

	/**
	 * Find indicators already on a link in exactly the markup PHP and this script write.
	 *
	 * Only direct children with no other attributes count, so markup that hides itself or
	 * sits inside a hidden wrapper is not mistaken for a visible indicator. Such markup
	 * only stops a duplicate; it never stops the link from being classified.
	 *
	 * @param {HTMLElement} link
	 * @return {{visual: boolean, screenReader: boolean}}
	 */
	function getExistingIndicators(link) {
		const icons = ['<span class="wzlw-icon" aria-hidden="true"></span>', '<span class="wzlw-icon wzlw-download-icon" aria-hidden="true"></span>'];
		if (settings.externalLabel) {
			icons.push('<span class="wzlw-icon" role="img" aria-label="' + escText(settings.externalLabel) + '"></span>');
		}
		if (settings.downloadLabel) {
			icons.push('<span class="wzlw-icon wzlw-download-icon" role="img" aria-label="' + escText(settings.downloadLabel) + '"></span>');
		}
		const text = '<span class="wzlw-text" aria-hidden="true">' + escText(settings.indicatorText || '') + '</span>';
		const srText = '<span class="screen-reader-text">' + escText(settings.screenReaderText || '') + '</span>';
		const children = Array.from(link.children || []).map(function (child) { return child.outerHTML; });
		return {
			visual: children.some(function (html) { return icons.includes(html) || html === text; }),
			screenReader: !!settings.screenReaderText && children.includes(srText),
		};
	}

	/**
	 * Escape text the way the browser serializes it in outerHTML.
	 *
	 * @param {string} str
	 * @return {string}
	 */
	function escText(str) {
		return str.replace(/&/g, '&amp;').replace(/\u00a0/g, '&nbsp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
	}

	/**
	 * Minimal HTML escaping for text injected via insertAdjacentHTML.
	 *
	 * @param {string} str
	 * @return {string}
	 */
	function escHtml(str) {
		return str
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	/**
	 * Build the window.open() features string for a link.
	 *
	 * noreferrer honours the link's own rel, so sites that want referrers passed to
	 * affiliate destinations can opt out of it. noopener is always set: unlike a plain
	 * target="_blank" navigation, window.open() hands the destination a live window.opener
	 * reference unless it is suppressed here.
	 *
	 * @param {HTMLElement} link
	 * @return {string}
	 */
	function windowOpenFeatures(link) {
		const rel = (link.getAttribute('rel') || '').toLowerCase().split(/\s+/);
		return rel.indexOf('noreferrer') !== -1 ? 'noopener,noreferrer' : 'noopener';
	}

	/**
	 * Fetch HMAC-signed redirect URLs for a batch of links via AJAX.
	 * Only used for redirect/inline_redirect methods.
	 *
	 * @param {HTMLElement[]} links
	 * @param {boolean} confirmOnly Whether the links need confirm-only signatures.
	 */
	function fetchRedirectUrls(links, confirmOnly) {
		links.forEach(function (link) {
			link.setAttribute('data-wzlw-signing', 'true');
		});
		const formData = new FormData();
		formData.append('action', 'wzlw_sign_urls');
		formData.append('nonce', settings.nonce || '');
		if (confirmOnly) {
			formData.append('confirm', '1');
		}
		links.forEach(function (link) {
			formData.append('urls[]', link.getAttribute('data-wzlw-url'));
		});

		fetch(settings.ajaxUrl, {
			method: 'POST',
			body: formData,
			credentials: 'same-origin',
		})
			.then(function (response) {
				return response.json();
			})
			.then(function (data) {
				if (!data.success) {
					return;
				}
				links.forEach(function (link) {
					const signed = data.data[link.getAttribute('data-wzlw-url')];
					if (signed) {
						link.setAttribute('data-wzlw-redirect-url', signed);
					}
				});
			})
			.catch(function () { })
			.then(function () {
				links.forEach(function (link) {
					link.removeAttribute('data-wzlw-signing');
				});
			});
	}

	// ─── Dismissal ("Don't show again") ───────────────────────────────────────

	const DISMISS_KEY = 'wzlwDismissed';
	const frequency = settings.modalFrequency || 'always';
	const dismissScope = settings.modalFrequencyScope || 'domain';

	/**
	 * Return the storage backend for the configured frequency, or null when
	 * dismissals are disabled or storage is unavailable (e.g. private mode).
	 *
	 * @return {Storage|null}
	 */
	function getDismissStore() {
		if ('always' === frequency) {
			return null;
		}
		try {
			return 'session' === frequency ? window.sessionStorage : window.localStorage;
		} catch (e) {
			return null;
		}
	}

	/**
	 * Read the stored dismissal map.
	 *
	 * @return {Object} Map of scope key to expiry timestamp (0 = session-only).
	 */
	function readDismissals() {
		const store = getDismissStore();
		if (!store) {
			return {};
		}
		try {
			const data = JSON.parse(store.getItem(DISMISS_KEY) || '{}');
			return data && 'object' === typeof data ? data : {};
		} catch (e) {
			return {};
		}
	}

	/**
	 * Persist the dismissal map.
	 *
	 * @param {Object} data
	 */
	function writeDismissals(data) {
		const store = getDismissStore();
		if (!store) {
			return;
		}
		try {
			store.setItem(DISMISS_KEY, JSON.stringify(data));
		} catch (e) { }
	}

	/**
	 * Build the dismissal key for a URL, honouring the configured scope.
	 *
	 * Links that match a link rule are dismissed per rule, so dismissing one modal
	 * never hides a rule's own message, such as an affiliate disclosure.
	 *
	 * @param {string} url
	 * @param {Object|null} rule Matching link rule, if any.
	 * @return {string} Empty string when no key can be derived.
	 */
	function dismissKeyFor(url, rule) {
		let key = '*';
		if ('global' !== dismissScope) {
			try {
				key = new URL(url, window.location.href).hostname.toLowerCase().replace(/\.$/, '');
			} catch (e) {
				return '';
			}
		}
		return rule ? 'rule:' + rule.id + '|' + key : key;
	}

	/**
	 * Determine whether the modal has been dismissed for a URL.
	 *
	 * @param {string} url
	 * @param {Object|null} rule Matching link rule, if any.
	 * @return {boolean}
	 */
	function isDismissed(url, rule) {
		if (!getDismissStore() || !url) {
			return false;
		}
		const key = dismissKeyFor(url, rule);
		if (!key) {
			return false;
		}
		const data = readDismissals();
		const expiry = data[key];
		if ('number' !== typeof expiry) {
			return false;
		}
		if (0 === expiry || Date.now() < expiry) {
			return true;
		}
		delete data[key];
		writeDismissals(data);
		return false;
	}

	/**
	 * Record a dismissal for a URL.
	 *
	 * @param {string} url
	 * @param {Object|null} rule Matching link rule, if any.
	 */
	function storeDismissal(url, rule) {
		if (!getDismissStore() || !url) {
			return;
		}
		const key = dismissKeyFor(url, rule);
		if (!key) {
			return;
		}
		const days = parseInt(settings.modalFrequencyDays, 10) || 30;
		const data = readDismissals();
		data[key] = 'session' === frequency ? 0 : Date.now() + days * 86400000;
		writeDismissals(data);
	}

	// ─── Click handling ───────────────────────────────────────────────────────

	function parseHttpUrl(value) {
		if (typeof value !== 'string' || !value.trim()) {
			return null;
		}
		try {
			const url = new URL(value, document.baseURI);
			return ['http:', 'https:'].includes(url.protocol) ? url : null;
		} catch (e) {
			return null;
		}
	}

	function getRedirectUrl(link, destination) {
		const url = parseHttpUrl(link.getAttribute('data-wzlw-redirect-url'));
		const base = parseHttpUrl(settings.redirectBaseUrl);
		const target = url ? parseHttpUrl(url.searchParams.get('url')) : null;
		if (!url || !base || !target || url.origin !== base.origin || url.pathname !== base.pathname ||
			url.username || url.password || url.hash || url.searchParams.getAll('url').length !== 1 ||
			target.href !== destination.href) {
			return null;
		}
		return url.href;
	}

	/**
	 * Handle link clicks.
	 *
	 * @param {Event} e Click event.
	 */
	function handleLinkClick(e) {
		if (settings.warningsDisabled) {
			return;
		}
		const link = e.target.closest('a[data-wzlw-external], a[data-wzlw-blank], a[data-wzlw-download], a[data-wzlw-rule]');
		// On a link PHP processed, only PHP's marker suppresses the warning.
		if (!link || hasServerToken(link, 'data-wzlw-disabled') || (!isServerProcessed(link) && hasSkipClass(link))) {
			return;
		}
		const destination = parseHttpUrl(link.getAttribute('href'));
		if (!destination) {
			return;
		}
		const rule = getLinkRule(link);
		if (!rule && isPhpExcluded(link)) {
			return;
		}
		// A data-wzlw-rule attribute alone is not enough: the href must match a rule.
		if (!rule && !['data-wzlw-external', 'data-wzlw-blank', 'data-wzlw-download'].some(function (name) { return link.hasAttribute(name); })) {
			return;
		}
		let linkMethod = rule ? rule.action : method;
		// A post override, which only PHP knows about, beats the rule and the global method.
		if (hasServerToken(link, 'data-wzlw-force-modal')) {
			linkMethod = 'modal';
		}

		if ('redirect' === linkMethod || 'inline_redirect' === linkMethod) {
			// Fail closed: a redirect link never opens without a warning.
			e.preventDefault();
			const redirectUrl = getRedirectUrl(link, destination);
			if (redirectUrl) {
				openUrl(redirectUrl, link);
			} else if (!link.hasAttribute('data-wzlw-signing')) {
				const message = rule && rule.message ? rule.message : (settings.modalMessage || '');
				if (!window.wzDialogV1 || !window.wzDialogV1.confirm) {
					// Without the dialog script the link would be dead, so ask with the native prompt.
					if (window.confirm([message, destination.href].filter(Boolean).join('\n\n'))) openUrl(destination.href, link);
					return;
				}
				window.wzDialogV1.confirm({
					title: settings.modalTitle || 'Leaving this site',
					message: [message, destination.href].filter(Boolean).join('\n\n'),
					confirmLabel: settings.continueText || 'Continue',
					cancelLabel: settings.cancelText || 'Cancel',
					returnFocusTo: link
				}).then(function (confirmed) {
					if (confirmed) openUrl(destination.href, link);
				});
			}
			return;
		}

		if ('modal' === linkMethod || 'inline_modal' === linkMethod) {
			// Previously dismissed: let the browser follow the link untouched.
			if (!modal || isDismissed(destination.href, rule)) {
				return;
			}
			e.preventDefault();
			currentLink = link;
			currentRule = rule;
			showModal(link, rule);
		}
	}

	/**
	 * Open a URL the way a link would: in a new tab for target="_blank" links.
	 *
	 * @param {string} url
	 * @param {HTMLElement} link
	 */
	function openUrl(url, link) {
		if (opensNewTab(link)) {
			window.open(url, '_blank', windowOpenFeatures(link));
		} else {
			window.location.href = url;
		}
	}

	// ─── Modal ────────────────────────────────────────────────────────────────

	/**
	 * Show modal.
	 *
	 * @param {HTMLElement} link Link element.
	 * @param {Object|null} rule Matching link rule, if any.
	 */
	function showModal(link, rule) {
		const url = parseHttpUrl(link.getAttribute('href'));
		if (!url) {
			return;
		}
		const isDownload = link.hasAttribute('data-wzlw-download');
		modalTitle.textContent = isDownload ? (settings.downloadModalTitle || settings.modalTitle || '') : (settings.modalTitle || '');
		modalMessage.textContent = rule && rule.message ? rule.message : (isDownload ? (settings.downloadModalMessage || settings.modalMessage || '') : (settings.modalMessage || ''));
		modalUrl.textContent = url.href;
		if (modalDismiss) {
			modalDismiss.checked = false;
		}
		if (opensNewTab(link) && settings.screenReaderText) {
			modalContinue.setAttribute('aria-label', settings.continueText + ', ' + settings.screenReaderText);
		} else {
			modalContinue.removeAttribute('aria-label');
		}
		modal.removeAttribute('hidden');
		document.body.classList.add('wzlw-modal-active');
		hiddenElements = [];
		Array.from(document.body.children).forEach(function (el) {
			if (el !== modal && !el.hasAttribute('aria-hidden')) {
				el.setAttribute('aria-hidden', 'true');
				hiddenElements.push(el);
			}
		});
		setupFocusTrap();
		if (firstFocusable) {
			firstFocusable.focus();
		}
	}

	/**
	 * Close modal.
	 */
	function closeModal() {
		modal.setAttribute('hidden', '');
		document.body.classList.remove('wzlw-modal-active');
		hiddenElements.forEach(function (el) {
			el.removeAttribute('aria-hidden');
		});
		hiddenElements = [];
		if (currentLink) {
			currentLink.focus();
		}
		currentLink = null;
		currentRule = null;
	}

	/**
	 * Handle continue button click.
	 */
	function handleContinue() {
		if (!currentLink) {
			return;
		}
		const url = parseHttpUrl(currentLink.getAttribute('href'));
		if (!url) {
			closeModal();
			return;
		}
		if (modalDismiss && modalDismiss.checked) {
			storeDismissal(url.href, currentRule);
		}
		if (opensNewTab(currentLink)) {
			window.open(url.href, '_blank', windowOpenFeatures(currentLink));
		} else {
			window.location.href = url.href;
		}
		closeModal();
	}

	/**
	 * Set up focus trap.
	 */
	function setupFocusTrap() {
		focusableElements = modal.querySelectorAll(
			'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
		);
		firstFocusable = focusableElements[0];
		lastFocusable = focusableElements[focusableElements.length - 1];
	}

	/**
	 * Handle keyboard events.
	 *
	 * @param {KeyboardEvent} e Keyboard event.
	 */
	function handleKeydown(e) {
		if (modal.hasAttribute('hidden')) {
			return;
		}
		if ('Escape' === e.key) {
			closeModal();
			return;
		}
		if ('Tab' === e.key) {
			if (!modal.contains(document.activeElement)) {
				e.preventDefault();
				(e.shiftKey ? lastFocusable : firstFocusable).focus();
				return;
			}
			if (e.shiftKey) {
				if (document.activeElement === firstFocusable) {
					e.preventDefault();
					lastFocusable.focus();
				}
			} else {
				if (document.activeElement === lastFocusable) {
					e.preventDefault();
					firstFocusable.focus();
				}
			}
		}
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
