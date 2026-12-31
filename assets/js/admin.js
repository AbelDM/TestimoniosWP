/**
 * TestimoniosWP - Interactividad Admin (Vanilla ES6+ sin dependencias de jQuery)
 */

(() => {
	'use strict';

	/**
	 * Inicializa el previsualizador de estrellas en el metabox del revisor.
	 */
	const initRatingPreview = () => {
		const select = document.getElementById('twp_rating');
		const preview = document.querySelector('[data-twp-rating-preview]');
		if (!select || !preview) {
			return;
		}

		const renderStars = () => {
			const val = parseFloat(select.value) || 0;
			const full = Math.floor(val);
			const half = val - full >= 0.5 ? 1 : 0;
			const empty = Math.max(0, 5 - full - half);
			preview.textContent = '★'.repeat(full) + (half ? '½' : '') + '☆'.repeat(empty);
		};

		renderStars();
		select.addEventListener('change', renderStars);
	};

	/**
	 * Inicializa todos los repeaters (Perfiles sociales y Campos personalizados).
	 */
	const initRepeaters = () => {
		document.querySelectorAll('[data-twp-repeater]').forEach((repeater) => {
			const rowsContainer = repeater.querySelector('[data-twp-repeater-rows]');
			const template = repeater.querySelector('[data-twp-repeater-template]');
			const addBtn = repeater.querySelector('[data-twp-add-row]');

			if (!rowsContainer || !template || !addBtn) {
				return;
			}

			addBtn.addEventListener('click', () => {
				const fragment = template.content.cloneNode(true);
				rowsContainer.appendChild(fragment);
			});

			rowsContainer.addEventListener('click', (event) => {
				const target = event.target;
				if (!(target instanceof HTMLElement)) {
					return;
				}
				const removeBtn = target.closest('[data-twp-remove-row]');
				if (removeBtn) {
					const row = removeBtn.closest('.twp-repeater__row');
					if (row) {
						row.remove();
					}
				}
			});
		});
	};

	/**
	 * Selector nativo de medios de WordPress para miniatura de video.
	 */
	const initMediaButtons = () => {
		document.querySelectorAll('[data-twp-media-target]').forEach((button) => {
			button.addEventListener('click', (event) => {
				event.preventDefault();
				if (typeof window.wp === 'undefined' || !window.wp.media) {
					return;
				}

				const selector = button.getAttribute('data-twp-media-target');
				const input = selector ? document.querySelector(selector) : null;
				if (!input) {
					return;
				}

				const i18n = (window.twpAdminData && window.twpAdminData.i18n) || {};
				const frame = window.wp.media({
					title: i18n.selectPoster || 'Seleccionar imagen',
					button: { text: i18n.useImage || 'Usar imagen' },
					library: { type: 'image' },
					multiple: false,
				});

				frame.on('select', () => {
					const attachment = frame.state().get('selection').first().toJSON();
					if (attachment && attachment.url) {
						input.value = attachment.url;
					}
				});

				frame.open();
			});
		});
	};

	/**
	 * Reordenamiento Drag & Drop (menu_order) en la tabla de testimonios.
	 */
	const initDragAndDropOrder = () => {
		const tbody = document.getElementById('the-list');
		if (!tbody || !window.twpAdminData || window.twpAdminData.postType !== 'twp_testimonial') {
			return;
		}

		let draggedRow = null;

		const rows = () => Array.from(tbody.querySelectorAll('tr[id^="post-"]'));

		rows().forEach((row) => {
			const handle = row.querySelector('.twp-drag-handle');
			if (!handle) {
				return;
			}

			row.setAttribute('draggable', 'true');

			row.addEventListener('dragstart', (event) => {
				draggedRow = row;
				row.classList.add('twp-row-dragging');
				if (event.dataTransfer) {
					event.dataTransfer.effectAllowed = 'move';
					event.dataTransfer.setData('text/plain', row.id);
				}
			});

			row.addEventListener('dragend', () => {
				row.classList.remove('twp-row-dragging');
				rows().forEach((r) => r.classList.remove('twp-row-drop-target'));
				draggedRow = null;
			});

			row.addEventListener('dragover', (event) => {
				event.preventDefault();
				if (!draggedRow || draggedRow === row) {
					return;
				}
				rows().forEach((r) => r.classList.remove('twp-row-drop-target'));
				row.classList.add('twp-row-drop-target');
			});

			row.addEventListener('drop', async (event) => {
				event.preventDefault();
				if (!draggedRow || draggedRow === row) {
					return;
				}
				row.classList.remove('twp-row-drop-target');
				tbody.insertBefore(draggedRow, row);

				const orderedIds = rows()
					.map((r) => r.id.replace('post-', ''))
					.filter((id) => /^\d+$/.test(id));

				if (orderedIds.length === 0) {
					return;
				}

				const formData = new FormData();
				formData.append('action', 'twp_reorder_testimonials');
				formData.append('nonce', window.twpAdminData.reorderNonce || '');
				formData.append('order', orderedIds.join(','));

				try {
					const response = await fetch(window.twpAdminData.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						body: formData,
					});
					const json = await response.json();
					if (!json.success) {
						// eslint-disable-next-line no-console
						console.error('TestimoniosWP reorder error:', json);
					}
				} catch (err) {
					// eslint-disable-next-line no-console
					console.error('TestimoniosWP reorder request failed:', err);
				}
			});
		});
	};

	/**
	 * Reordenamiento Drag & Drop de campos dentro del Form Builder.
	 */
	const initFormFieldSorting = () => {
		document.querySelectorAll('[data-twp-sortable-fields]').forEach((container) => {
			let dragging = null;
			container.querySelectorAll('.twp-form-field-row').forEach((row) => {
				row.addEventListener('dragstart', () => {
					dragging = row;
					row.classList.add('twp-row-dragging');
				});
				row.addEventListener('dragend', () => {
					row.classList.remove('twp-row-dragging');
					dragging = null;
				});
				row.addEventListener('dragover', (ev) => {
					ev.preventDefault();
					if (!dragging || dragging === row) return;
					const rect = row.getBoundingClientRect();
					const after = (ev.clientY - rect.top) > (rect.height / 2);
					container.insertBefore(dragging, after ? row.nextSibling : row);
				});
			});
		});
	};

	/**
	 * Generador QR Code ISO/IEC 18004 (Byte mode, EC-L, Versiones 1-6) 100% local en SVG.
	 * Cero llamadas a APIs externas (privacidad Zero-Trust).
	 */
	const generateQrSvg = (text) => {
		const bytes = new TextEncoder().encode(text);
		// Capacidades Byte mode EC-L para versiones 1..6.
		const specs = [
			null,
			{ size: 21, total: 26, data: 19, ec: 7, align: [] },
			{ size: 25, total: 44, data: 34, ec: 10, align: [18] },
			{ size: 29, total: 70, data: 55, ec: 15, align: [22] },
			{ size: 33, total: 100, data: 80, ec: 20, align: [26] },
			{ size: 37, total: 134, data: 108, ec: 26, align: [30] },
			{ size: 41, total: 172, data: 136, ec: 18, blocks: 2, align: [34] },
		];
		let ver = 1;
		while (ver < 6 && bytes.length + 2 > specs[ver].data) ver++;
		const spec = specs[ver];
		const size = spec.size;

		// GF(256) para Reed-Solomon (polinomio 0x11d).
		const exp = new Uint8Array(512);
		const log = new Uint8Array(256);
		let x = 1;
		for (let i = 0; i < 255; i++) {
			exp[i] = x;
			log[x] = i;
			x <<= 1;
			if (x & 0x100) x ^= 0x11d;
		}
		for (let i = 255; i < 512; i++) exp[i] = exp[i - 255];
		const gfMul = (a, b) => (a === 0 || b === 0 ? 0 : exp[log[a] + log[b]]);
		const rsGenPoly = (deg) => {
			let poly = [1];
			for (let i = 0; i < deg; i++) {
				const next = new Array(poly.length + 1).fill(0);
				for (let j = 0; j < poly.length; j++) {
					next[j] ^= poly[j];
					next[j + 1] ^= gfMul(poly[j], exp[i]);
				}
				poly = next;
			}
			return poly;
		};
		const rsEncode = (data, ecLen) => {
			const gen = rsGenPoly(ecLen);
			const res = new Uint8Array(data.length + ecLen);
			res.set(data);
			for (let i = 0; i < data.length; i++) {
				const factor = res[i];
				if (factor !== 0) {
					for (let j = 0; j < gen.length; j++) {
						res[i + j] ^= gfMul(gen[j], factor);
					}
				}
			}
			return res.slice(data.length);
		};

		// Construir flujo de bits (modo Byte 0100 + longitud 8 bits + datos + terminador + padding).
		const bits = [];
		const pushBits = (val, len) => {
			for (let i = len - 1; i >= 0; i--) bits.push((val >> i) & 1);
		};
		pushBits(0b0100, 4);
		pushBits(Math.min(bytes.length, spec.data - 2), 8);
		for (let i = 0; i < Math.min(bytes.length, spec.data - 2); i++) pushBits(bytes[i], 8);
		pushBits(0, Math.min(4, spec.data * 8 - bits.length));
		while (bits.length % 8 !== 0) bits.push(0);
		const dataBytes = [];
		for (let i = 0; i < bits.length; i += 8) {
			let b = 0;
			for (let j = 0; j < 8; j++) b = (b << 1) | bits[i + j];
			dataBytes.push(b);
		}
		const pads = [0xec, 0x11];
		let pIdx = 0;
		while (dataBytes.length < spec.data) dataBytes.push(pads[pIdx++ % 2]);

		let codewords = [];
		if (spec.blocks === 2) {
			const half = spec.data / 2;
			const b1 = dataBytes.slice(0, half);
			const b2 = dataBytes.slice(half);
			const e1 = rsEncode(b1, spec.ec);
			const e2 = rsEncode(b2, spec.ec);
			for (let i = 0; i < half; i++) codewords.push(b1[i], b2[i]);
			for (let i = 0; i < spec.ec; i++) codewords.push(e1[i], e2[i]);
		} else {
			const ec = rsEncode(dataBytes, spec.ec);
			codewords = [...dataBytes, ...ec];
		}

		// Matriz del QR.
		const grid = Array.from({ length: size }, () => new Int8Array(size).fill(-1));
		const reserved = Array.from({ length: size }, () => new Uint8Array(size));
		const setMod = (r, c, val, isFunc = true) => {
			if (r < 0 || c < 0 || r >= size || c >= size) return;
			grid[r][c] = val ? 1 : 0;
			if (isFunc) reserved[r][c] = 1;
		};

		const drawFinder = (r0, c0) => {
			for (let r = -1; r <= 7; r++) {
				for (let c = -1; c <= 7; c++) {
					const rr = r0 + r;
					const cc = c0 + c;
					if (rr < 0 || cc < 0 || rr >= size || cc >= size) continue;
					const dark = (r >= 0 && r <= 6 && (c === 0 || c === 6))
						|| (c >= 0 && c <= 6 && (r === 0 || r === 6))
						|| (r >= 2 && r <= 4 && c >= 2 && c <= 4);
					setMod(rr, cc, dark, true);
				}
			}
		};
		drawFinder(0, 0);
		drawFinder(0, size - 7);
		drawFinder(size - 7, 0);

		for (let i = 8; i < size - 8; i++) {
			setMod(6, i, i % 2 === 0, true);
			setMod(i, 6, i % 2 === 0, true);
		}
		setMod(size - 8, 8, true, true);

		spec.align.forEach((a) => {
			for (let r = -2; r <= 2; r++) {
				for (let c = -2; c <= 2; c++) {
					setMod(a + r, a + c, Math.max(Math.abs(r), Math.abs(c)) !== 1, true);
				}
			}
		});

		// Reservar áreas de formato.
		for (let i = 0; i < 9; i++) {
			reserved[8][i] = 1;
			reserved[i][8] = 1;
		}
		for (let i = 0; i < 8; i++) {
			reserved[8][size - 1 - i] = 1;
			reserved[size - 1 - i][8] = 1;
		}

		// Colocar datos con máscara 0: (r + c) % 2 === 0.
		const allBits = [];
		codewords.forEach((cw) => {
			for (let i = 7; i >= 0; i--) allBits.push((cw >> i) & 1);
		});
		let bitPos = 0;
		let up = true;
		for (let col = size - 1; col > 0; col -= 2) {
			if (col === 6) col--;
			for (let i = 0; i < size; i++) {
				const r = up ? size - 1 - i : i;
				for (let dx = 0; dx < 2; dx++) {
					const c = col - dx;
					if (!reserved[r][c]) {
						let bit = bitPos < allBits.length ? allBits[bitPos++] : 0;
						if ((r + c) % 2 === 0) bit ^= 1;
						grid[r][c] = bit;
					}
				}
			}
			up = !up;
		}

		// Información de formato para EC-L (01) + Mask 0 (000) -> 0x77c4 (111011111000100).
		const fmt = 0x77c4;
		for (let i = 0; i < 6; i++) setMod(i, 8, (fmt >> i) & 1, true);
		setMod(7, 8, (fmt >> 6) & 1, true);
		setMod(8, 8, (fmt >> 7) & 1, true);
		setMod(8, 7, (fmt >> 8) & 1, true);
		for (let i = 9; i < 15; i++) setMod(8, 14 - i, (fmt >> i) & 1, true);
		for (let i = 0; i < 8; i++) setMod(8, size - 1 - i, (fmt >> i) & 1, true);
		for (let i = 8; i < 15; i++) setMod(size - 15 + i, 8, (fmt >> i) & 1, true);

		const quiet = 2;
		const dim = size + quiet * 2;
		let path = '';
		for (let r = 0; r < size; r++) {
			for (let c = 0; c < size; c++) {
				if (grid[r][c] === 1) {
					path += `M${c + quiet},${r + quiet}h1v1h-1z`;
				}
			}
		}

		return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${dim} ${dim}" width="168" height="168" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#ffffff"/><path d="${path}" fill="#0f172a"/></svg>`;
	};

	const initQrGenerator = () => {
		document.querySelectorAll('[data-twp-qr-url]').forEach((box) => {
			const url = box.getAttribute('data-twp-qr-url');
			const target = box.querySelector('[data-twp-qr-canvas]');
			const dlBtn = box.querySelector('[data-twp-qr-download]');
			if (!url || !target) return;

			const svg = generateQrSvg(url);
			target.innerHTML = svg;

			if (dlBtn) {
				dlBtn.addEventListener('click', () => {
					const blob = new Blob([svg], { type: 'image/svg+xml;charset=utf-8' });
					const a = document.createElement('a');
					a.href = URL.createObjectURL(blob);
					a.download = 'testimonios-wp-qr.svg';
					a.click();
				});
			}
		});
	};

	document.addEventListener('DOMContentLoaded', () => {
		initRatingPreview();
		initRepeaters();
		initMediaButtons();
		initDragAndDropOrder();
		initFormFieldSorting();
		initQrGenerator();
	});
})();
