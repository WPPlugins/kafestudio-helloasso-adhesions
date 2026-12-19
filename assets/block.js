/**
 * Bloc « Formulaire HelloAsso » (rendu côté serveur, aucun outil de compilation).
 */
(function (wp) {
	'use strict';
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var c = wp.components;
	var ServerSideRender = wp.serverSideRender;
	var data = window.kshaBlock || {};
	var forms = data.forms || [];
	// Textes traduits fournis par Front\Embed (anglais en secours).
	var t = data.i18n || {};

	var MODES = t.modes || [
		{ label: 'Full form', value: 'formulaire' },
		{ label: 'Button', value: 'bouton' },
		{ label: 'Vertical card', value: 'vignette' },
		{ label: 'Horizontal card', value: 'vignette-horizontale' },
		{ label: 'Counter (fundraising)', value: 'compteur' }
	];

	function isHelloAsso(url) {
		return /^https:\/\/(www\.)?helloasso(-sandbox)?\.com\/associations\/[a-z0-9-]+\/[a-z0-9-]+\/[a-z0-9-]+/i.test(url || '');
	}

	wp.blocks.registerBlockType('kafestudio/helloasso-formulaire', {
		apiVersion: 3,
		title: t.title || 'HelloAsso form',
		description: t.description || 'HelloAsso membership, event tickets, donation or shop, right in the page.',
		category: 'embed',
		icon: 'heart',
		keywords: t.keywords || ['helloasso', 'membership', 'tickets', 'donation', 'membership fee'],
		attributes: {
			url: { type: 'string', default: '' },
			affichage: { type: 'string', default: 'formulaire' },
			hauteur: { type: 'number', default: 0 },
			conseil: { type: 'boolean', default: false }
		},
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = useBlockProps();
			var choices = [{ label: t.chooseForm || '— Choose a form —', value: '' }].concat(forms);

			var picker = el('div', { className: 'ksha-block-picker' },
				forms.length ? el(c.SelectControl, {
					label: t.form || 'Form',
					value: forms.some(function (f) { return f.value === a.url; }) ? a.url : '',
					options: choices,
					onChange: function (v) { if (v) { set({ url: v }); } }
				}) : null,
				el(c.TextControl, {
					label: forms.length ? (t.orAddress || 'Or HelloAsso page address') : (t.address || 'HelloAsso page address'),
					help: t.addressHelp || 'Copy the address of the form from HelloAsso, for example https://www.helloasso.com/associations/my-club/adhesions/membership-2026-2027',
					value: a.url,
					onChange: function (v) { set({ url: v.trim() }); }
				})
			);

			return el(Fragment, null,
				el(InspectorControls, null,
					el(c.PanelBody, { title: t.display || 'Display', initialOpen: true },
						el(c.SelectControl, {
							label: t.displayType || 'Display type',
							value: a.affichage,
							options: MODES,
							onChange: function (v) { set({ affichage: v }); }
						}),
						el(c.ToggleControl, {
							label: t.tip || 'Explain the voluntary contribution to HelloAsso',
							help: t.tipHelp || 'Adds a box above the form: the contribution suggested by HelloAsso can be changed or set to zero.',
							checked: !!a.conseil,
							onChange: function (v) { set({ conseil: v }); }
						}),
						el(c.TextControl, {
							label: t.height || 'Starting height (pixels)',
							help: t.heightHelp || 'Leave 0: the full form adjusts to its content by itself.',
							type: 'number',
							value: a.hauteur || 0,
							onChange: function (v) { set({ hauteur: parseInt(v, 10) || 0 }); }
						})
					)
				),
				el('div', blockProps,
					isHelloAsso(a.url)
						? el(Fragment, null,
							el(ServerSideRender, { block: 'kafestudio/helloasso-formulaire', attributes: a }),
							props.isSelected ? picker : null)
						: el(c.Placeholder, { icon: 'heart', label: t.title || 'HelloAsso form', instructions: t.instructions || 'Choose the form to display.' }, picker)
				)
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
