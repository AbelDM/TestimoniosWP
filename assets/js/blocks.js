/**
 * TestimoniosWP - Bloques Nativos de Gutenberg (API v3, editor iframed)
 * Sin paso de compilación requerido: Vanilla ES6+ usando las APIs nativas de wp.*
 */

(() => {
	'use strict';

	if (!window.wp || !window.wp.blocks || !window.wp.element) {
		return;
	}

	const { registerBlockType } = window.wp.blocks;
	const { createElement: el, Fragment } = window.wp.element;
	const { InspectorControls, useBlockProps } = window.wp.blockEditor;
	const { PanelBody, SelectControl, TextControl } = window.wp.components;
	const ServerSideRender = window.wp.serverSideRender;

	const data = window.twpBlocksData || {
		views: [{ label: 'Vista rápida', value: 0 }],
		forms: [{ label: 'Seleccionar formulario', value: 0 }],
		layouts: [{ label: 'Por defecto', value: '' }],
		themes: [{ label: 'Por defecto', value: '' }],
	};

	// 1. Bloque TestimoniosWP — Vista
	registerBlockType('testimonios-wp/view', {
		edit: (props) => {
			const { attributes, setAttributes } = props;
			const blockProps = useBlockProps();

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Configuración de Vista', initialOpen: true },
						el(SelectControl, {
							label: 'Vista guardada',
							value: String(attributes.viewId || 0),
							options: data.views.map((v) => ({ label: v.label, value: String(v.value) })),
							onChange: (val) => setAttributes({ viewId: parseInt(val, 10) || 0 }),
						}),
						el(SelectControl, {
							label: 'Sobreescribir Layout',
							value: attributes.layout || '',
							options: data.layouts,
							onChange: (val) => setAttributes({ layout: val }),
						}),
						el(SelectControl, {
							label: 'Sobreescribir Tema',
							value: attributes.theme || '',
							options: data.themes,
							onChange: (val) => setAttributes({ theme: val }),
						})
					)
				),
				el(
					'div',
					blockProps,
					el(ServerSideRender, {
						block: 'testimonios-wp/view',
						attributes,
					})
				)
			);
		},
		save: () => null,
	});

	// 2. Bloque TestimoniosWP — Formulario
	registerBlockType('testimonios-wp/form', {
		edit: (props) => {
			const { attributes, setAttributes } = props;
			const blockProps = useBlockProps();

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Configuración del Formulario', initialOpen: true },
						el(SelectControl, {
							label: 'Seleccionar Formulario',
							value: String(attributes.formId || 0),
							options: data.forms.map((f) => ({ label: f.label, value: String(f.value) })),
							onChange: (val) => setAttributes({ formId: parseInt(val, 10) || 0 }),
						})
					)
				),
				el(
					'div',
					blockProps,
					el(ServerSideRender, {
						block: 'testimonios-wp/form',
						attributes,
					})
				)
			);
		},
		save: () => null,
	});

	// 3. Bloque TestimoniosWP — Trust Badge
	registerBlockType('testimonios-wp/badge', {
		edit: (props) => {
			const { attributes, setAttributes } = props;
			const blockProps = useBlockProps();

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Ajustes del Trust Badge', initialOpen: true },
						el(TextControl, {
							label: 'Título',
							value: attributes.title || '',
							onChange: (val) => setAttributes({ title: val }),
						}),
						el(SelectControl, {
							label: 'Estilo',
							value: attributes.style || 'inline',
							options: [
								{ label: 'Embebido (Inline)', value: 'inline' },
								{ label: 'Flotante', value: 'floating' },
							],
							onChange: (val) => setAttributes({ style: val }),
						}),
						el(SelectControl, {
							label: 'Posición (si es flotante)',
							value: attributes.position || 'bottom-right',
							options: [
								{ label: 'Abajo Derecha', value: 'bottom-right' },
								{ label: 'Abajo Izquierda', value: 'bottom-left' },
							],
							onChange: (val) => setAttributes({ position: val }),
						}),
						el(TextControl, {
							label: 'IDs de Grupo (opcional, separados por coma)',
							value: attributes.group || '',
							onChange: (val) => setAttributes({ group: val }),
						})
					)
				),
				el(
					'div',
					blockProps,
					el(ServerSideRender, {
						block: 'testimonios-wp/badge',
						attributes,
					})
				)
			);
		},
		save: () => null,
	});
})();
