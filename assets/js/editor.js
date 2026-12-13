/*!
 * WPNoinlink block-editor format: "Hide from crawlers".
 * Select a linked text and press the toolbar button; the link is then always converted.
 */
(function (wp) {
	'use strict';
	if (!wp || !wp.richText || !wp.element) return;

	var el = wp.element.createElement;
	var rt = wp.richText;
	var be = wp.blockEditor || wp.editor;
	var __ = (wp.i18n && wp.i18n.__) || function (s) { return s; };
	var NAME = 'wpnoinlink/hide';
	var TITLE = __('Hide from crawlers (WPNoinlink)', 'wpnoinlink');

	rt.registerFormatType(NAME, {
		title: TITLE,
		tagName: 'span',
		className: 'wpnl-mark',
		edit: function (props) {
			return el(be.RichTextToolbarButton, {
				icon: 'hidden',
				title: TITLE,
				isActive: props.isActive,
				onClick: function () {
					props.onChange(rt.toggleFormat(props.value, { type: NAME }));
				}
			});
		}
	});
})(window.wp);
