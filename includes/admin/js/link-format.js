/**
 * Block editor toggles for the link classes of WebberZone Link Warnings.
 *
 * @package WebberZone\Link_Warnings
 * @since 1.8.0
 */

(function (wp) {
	'use strict';

	const { applyFormat, getActiveFormat, registerFormatType } = wp.richText;
	const { RichTextToolbarButton } = wp.blockEditor;
	const { createElement, Fragment } = wp.element;
	const { __ } = wp.i18n;
	const settings = typeof wzlwLinkFormat !== 'undefined' ? wzlwLinkFormat : {};

	const noIconClasses = settings.noIconClass || [];
	const forceClasses = settings.forceExternalClass || [];
	const skipClass = settings.skipClass || 'wzlw-skip-warning';

	// Each toggle is on when a link has one of its marks. The two exclude each other.
	const toggles = [
		{
			key: 'suppress',
			marks: [skipClass],
			add: noIconClasses.slice(0, 1).concat(skipClass),
			remove: noIconClasses.concat(skipClass),
			icon: 'hidden',
			title: __('Suppress link warning', 'webberzone-link-warnings'),
		},
		{
			key: 'external',
			marks: forceClasses,
			add: forceClasses.slice(0, 1),
			remove: forceClasses,
			icon: 'external',
			title: __('Treat as external link', 'webberzone-link-warnings'),
		},
	];

	/**
	 * Check whether a toggle is on.
	 *
	 * @param {string[]} classes Classes of the link.
	 * @param {Object}   toggle  Toggle.
	 * @return {boolean}
	 */
	function isOn(classes, toggle) {
		return classes.some((name) => toggle.marks.includes(name));
	}

	/**
	 * Get the classes of a link format. Older WordPress versions do not register the class attribute.
	 *
	 * @param {Object} link Link format.
	 * @return {string[]}
	 */
	function getClasses(link) {
		const value = (link.attributes && link.attributes.class) || (link.unregisteredAttributes && link.unregisteredAttributes.class) || '';
		return value.split(/\s+/).filter(Boolean);
	}

	/**
	 * Switch a toggle on or off for the whole link.
	 *
	 * @param {Object} value  Rich text value.
	 * @param {Object} link   Active link format.
	 * @param {Object} toggle Toggle.
	 * @return {Object} Updated rich text value.
	 */
	function toggleClass(value, link, toggle) {
		const current = getClasses(link);
		let next;
		if (isOn(current, toggle)) {
			next = current.filter((name) => !toggle.remove.includes(name));
		} else {
			const off = toggles.filter((other) => other !== toggle && isOn(current, other)).flatMap((other) => other.remove);
			next = current.filter((name) => !off.includes(name));
			next = next.concat(toggle.add.filter((name) => !next.includes(name)));
		}

		const attributes = { ...link.attributes };
		const unregisteredAttributes = { ...link.unregisteredAttributes };
		delete attributes.class;
		delete unregisteredAttributes.class;
		if (next.length) {
			attributes.class = next.join(' ');
		}

		// Cover the whole link, as formatting only the selection would split it in two.
		const find = (index) => (value.formats[index] || []).find((format) => 'core/link' === format.type);
		const touching = [value.start, value.start - 1].filter(find);
		if (!touching.length) {
			return value;
		}
		let start = touching.find((index) => find(index) === link) ?? touching[0];
		const target = find(start);
		let end = start + 1;
		while (find(start - 1) === target) {
			start--;
		}
		while (find(end) === target) {
			end++;
		}

		const updated = applyFormat(value, { ...link, attributes, unregisteredAttributes }, start, end);
		return { ...updated, start: value.start, end: value.end };
	}

	/**
	 * Render the toggles while the cursor or selection is in a link.
	 *
	 * @param {Object} props Format edit props.
	 * @return {Object|null}
	 */
	function Edit({ value, onChange }) {
		const link = getActiveFormat(value, 'core/link');
		if (!link) {
			return null;
		}
		const current = getClasses(link);

		return createElement(
			Fragment,
			null,
			toggles.filter((toggle) => toggle.add.length).map((toggle) =>
				createElement(RichTextToolbarButton, {
					key: toggle.key,
					icon: toggle.icon,
					title: toggle.title,
					isActive: isOn(current, toggle),
					onClick: () => onChange(toggleClass(value, link, toggle)),
				})
			)
		);
	}

	// Never applied to content: registering a format is how a toolbar control is added.
	registerFormatType('wzlw/link-options', {
		title: __('Link warning options', 'webberzone-link-warnings'),
		tagName: 'span',
		className: 'wzlw-link-options',
		edit: Edit,
	});
})(window.wp);
