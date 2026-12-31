/**
 * TestimoniosWP - Motor Frontend Vanilla ES6+ (CERO jQuery)
 * Soporta: Sliders/Carousels/Thumbnails/Stacked, Filtros AJAX, Búsqueda con debounce,
 * Paginación (Números, Cargar más, Infinite Scroll), Leer más (inline/popup) y Video Facade.
 */

(() => {
	'use strict';

	const cfgGlobal = window.twpFrontendData || { ajaxUrl: '', nonce: '', i18n: {} };

	/**
	 * Abre un modal accesible con botón cerrar pequeño fuera del popup
	 * y variables CSS heredadas de la vista.
	 *
	 * @param {HTMLElement} contentNode
	 * @param {boolean} isVideo
	 * @param {HTMLElement|null} sourceRoot
	 */
	const openModal = (contentNode, isVideo = false, sourceRoot = null) => {
		const backdrop = document.createElement('div');
		backdrop.className = 'twp-modal-backdrop';
		backdrop.setAttribute('role', 'dialog');
		backdrop.setAttribute('aria-modal', 'true');

		if (sourceRoot) {
			const cs = getComputedStyle(sourceRoot);
			[
				'--twp-popup-title-color',
				'--twp-popup-title-size',
				'--twp-popup-title-weight',
				'--twp-popup-text-color',
				'--twp-popup-text-size',
				'--twp-popup-text-weight',
				'--twp-primary',
			].forEach((prop) => {
				const val = cs.getPropertyValue(prop).trim();
				if (val) {
					backdrop.style.setProperty(prop, val);
				}
			});
		}

		const wrap = document.createElement('div');
		wrap.className = 'twp-modal-wrap';

		const topbar = document.createElement('div');
		topbar.className = 'twp-modal-topbar';

		const closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'twp-modal-close';
		closeBtn.setAttribute('aria-label', cfgGlobal.i18n.close || 'Cerrar');
		closeBtn.innerHTML = '&times;';

		const dialog = document.createElement('div');
		dialog.className = isVideo ? 'twp-modal-dialog twp-modal-dialog--video' : 'twp-modal-dialog';

		const close = () => {
			document.removeEventListener('keydown', onKey);
			backdrop.remove();
		};

		const onKey = (ev) => {
			if (ev.key === 'Escape') {
				close();
			}
		};

		closeBtn.addEventListener('click', close);
		backdrop.addEventListener('click', (ev) => {
			if (ev.target === backdrop) {
				close();
			}
		});
		document.addEventListener('keydown', onKey);

		topbar.appendChild(closeBtn);
		dialog.appendChild(contentNode);
		wrap.appendChild(topbar);
		wrap.appendChild(dialog);
		backdrop.appendChild(wrap);
		document.body.appendChild(backdrop);
		closeBtn.focus();
	};

	/**
	 * Crea el nodo de reproductor (iframe YouTube/Vimeo o <video>) al hacer clic en Video Facade.
	 *
	 * @param {string} provider
	 * @param {string} embedUrl
	 * @returns {HTMLElement}
	 */
	const createVideoPlayer = (provider, embedUrl) => {
		if (provider === 'self') {
			const video = document.createElement('video');
			video.src = embedUrl;
			video.controls = true;
			video.autoplay = true;
			video.playsInline = true;
			return video;
		}

		const iframe = document.createElement('iframe');
		iframe.src = embedUrl;
		iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
		iframe.allowFullscreen = true;
		iframe.loading = 'eager';
		return iframe;
	};

	/**
	 * Controlador aislado por cada instancia de vista en la página.
	 */
	class ViewInstance {
		constructor(root) {
			this.root = root;
			this.itemsEl = root.querySelector('[data-twp-items]');
			this.stageEl = root.querySelector('[data-twp-stage]');
			this.config = this.parseConfig();
			this.state = {
				group: 0,
				rating: '',
				search: '',
				page: 1,
				loading: false,
				slideIndex: 0,
			};
			this.autoplayTimer = null;
			this.infiniteObserver = null;

			this.bindEvents();
			this.initSlider();
			this.initInfiniteScroll();
		}

		parseConfig() {
			try {
				return JSON.parse(this.root.getAttribute('data-twp-config') || '{}');
			} catch {
				return {};
			}
		}

		bindEvents() {
			// Delegación de clics dentro de la instancia (filtros, paginación, leer más, video facade).
			this.root.addEventListener('click', (event) => {
				const target = event.target;
				if (!(target instanceof HTMLElement)) {
					return;
				}

				// Video Facade (Lazy Load).
				const facade = target.closest('[data-twp-video-facade]');
				if (facade && !facade.dataset.loaded) {
					const provider = facade.getAttribute('data-provider') || 'self';
					const embedUrl = facade.getAttribute('data-embed-url') || '';
					const mode = facade.getAttribute('data-open-mode') || 'popup';
					if (!embedUrl) {
						return;
					}

					const player = createVideoPlayer(provider, embedUrl);
					if (mode === 'inline') {
						facade.dataset.loaded = '1';
						facade.innerHTML = '';
						facade.appendChild(player);
					} else {
						openModal(player, true);
					}
					return;
				}

				// Botón "Leer más".
				const readBtn = target.closest('[data-twp-read-more]');
				if (readBtn) {
					const mode = readBtn.getAttribute('data-twp-read-more');
					const wrap = readBtn.closest('[data-twp-content-wrap]');
					if (!wrap) {
						return;
					}
					const excerpt = wrap.querySelector('[data-twp-excerpt]');
					const full = wrap.querySelector('[data-twp-full]');
					if (!full) {
						return;
					}

					if (mode === 'popup') {
						const box = document.createElement('div');
						box.className = 'twp-modal-content';
						const title = readBtn.getAttribute('data-title') || '';
						const author = readBtn.getAttribute('data-author') || '';
						const role = readBtn.getAttribute('data-role') || '';
						const company = readBtn.getAttribute('data-company') || '';
						const locationText = readBtn.getAttribute('data-location') || '';
						const avatarUrl = readBtn.getAttribute('data-avatar') || '';
						const avatarShape = readBtn.getAttribute('data-avatar-shape') || 'circle';

						if (title) {
							const h = document.createElement('h3');
							h.className = 'twp-modal-title';
							h.textContent = title;
							box.appendChild(h);
						}
						const body = document.createElement('div');
						body.className = 'twp-modal-body';
						body.innerHTML = full.innerHTML;
						box.appendChild(body);

						if (author || company || role || locationText || avatarUrl) {
							const meta = document.createElement('div');
							meta.className = 'twp-modal-footer';

							const avatarWrap = document.createElement('div');
							avatarWrap.className = 'twp-modal-avatar twp-avatar--' + avatarShape;
							if (avatarUrl) {
								const img = document.createElement('img');
								img.src = avatarUrl;
								img.alt = author || '';
								img.loading = 'lazy';
								avatarWrap.appendChild(img);
							} else {
								const span = document.createElement('span');
								span.textContent = author ? author.trim().charAt(0).toUpperCase() : '★';
								avatarWrap.appendChild(span);
							}
							meta.appendChild(avatarWrap);

							const info = document.createElement('div');
							info.className = 'twp-modal-author-info';

							if (author) {
								const p = document.createElement('div');
								p.className = 'twp-modal-author';
								p.textContent = author;
								info.appendChild(p);
							}
							const orgParts = [role, company].filter(Boolean);
							if (orgParts.length > 0) {
								const org = document.createElement('div');
								org.className = 'twp-modal-org';
								org.textContent = orgParts.join(' · ');
								info.appendChild(org);
							}
							if (locationText) {
								const loc = document.createElement('div');
								loc.className = 'twp-modal-location';
								loc.textContent = locationText;
								info.appendChild(loc);
							}
							meta.appendChild(info);
							box.appendChild(meta);
						}
						openModal(box, false, this.root);
					} else {
						const expanded = !full.hidden;
						full.hidden = expanded;
						if (excerpt) {
							excerpt.hidden = !expanded;
						}
						readBtn.textContent = expanded
							? (cfgGlobal.i18n.readMore || 'Leer más')
							: (cfgGlobal.i18n.readLess || 'Leer menos');
					}
					return;
				}

				// Filtro por Grupo.
				const groupBtn = target.closest('[data-twp-filter-group]');
				if (groupBtn) {
					this.setActivePill(groupBtn);
					this.state.group = parseInt(groupBtn.getAttribute('data-twp-filter-group') || '0', 10);
					this.state.page = 1;

					if (this.config.layout === 'isotope' && this.config.paginationType === 'none') {
						this.filterIsotopeClientSide();
					} else {
						this.fetchFiltered(false);
					}
					return;
				}

				// Filtro por Estrellas.
				const ratingBtn = target.closest('[data-twp-filter-rating]');
				if (ratingBtn) {
					this.setActivePill(ratingBtn);
					this.state.rating = ratingBtn.getAttribute('data-twp-filter-rating') || '';
					this.state.page = 1;
					this.fetchFiltered(false);
					return;
				}

				// Paginación numérica.
				const pageBtn = target.closest('[data-twp-page]');
				if (pageBtn) {
					const nextPage = parseInt(pageBtn.getAttribute('data-twp-page') || '1', 10);
					if (nextPage !== this.state.page) {
						this.state.page = nextPage;
						this.fetchFiltered(false);
					}
					return;
				}

				// Botón "Cargar más".
				const loadMoreBtn = target.closest('[data-twp-load-more]');
				if (loadMoreBtn) {
					const nextPage = parseInt(loadMoreBtn.getAttribute('data-next-page') || '2', 10);
					this.state.page = nextPage;
					this.fetchFiltered(true);
				}
			});

			// Búsqueda AJAX en vivo con debounce de 300ms.
			const searchInput = this.root.querySelector('[data-twp-search]');
			if (searchInput) {
				let debounceTimer = null;
				searchInput.addEventListener('input', () => {
					clearTimeout(debounceTimer);
					debounceTimer = setTimeout(() => {
						this.state.search = searchInput.value.trim();
						this.state.page = 1;
						this.fetchFiltered(false);
					}, 300);
				});
			}
		}

		setActivePill(btn) {
			const group = btn.closest('.twp-filter-pills');
			if (!group) {
				return;
			}
			group.querySelectorAll('.twp-pill-btn').forEach((b) => b.classList.remove('is-active'));
			btn.classList.add('is-active');
		}

		filterIsotopeClientSide() {
			if (!this.itemsEl) {
				return;
			}
			const gid = String(this.state.group);
			this.itemsEl.querySelectorAll('[data-twp-card]').forEach((card) => {
				const groups = (card.getAttribute('data-groups') || '').split(/\s+/).filter(Boolean);
				const show = gid === '0' || groups.includes(gid);
				card.style.display = show ? '' : 'none';
			});
		}

		async fetchFiltered(append = false) {
			if (this.state.loading || !cfgGlobal.ajaxUrl || !this.itemsEl) {
				return;
			}

			this.state.loading = true;
			this.root.classList.add('is-loading');

			const formData = new FormData();
			formData.append('action', 'twp_filter_view');
			formData.append('nonce', cfgGlobal.nonce || '');
			formData.append('view_id', String(this.config.viewId || 0));
			formData.append('page', String(this.state.page));
			formData.append('group', String(this.state.group));
			formData.append('rating', String(this.state.rating));
			formData.append('search', String(this.state.search));
			if (this.config.configToken) {
				formData.append('config_token', this.config.configToken);
			}

			try {
				const res = await fetch(cfgGlobal.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData,
				});
				const json = await res.json();
				if (json && json.success && json.data) {
					if (append) {
						this.itemsEl.insertAdjacentHTML('beforeend', json.data.html);
					} else {
						this.itemsEl.innerHTML = json.data.html;
						this.state.slideIndex = 0;
					}

					const oldPag = this.root.querySelector('[data-twp-pagination]');
					if (oldPag) {
						oldPag.remove();
					}
					if (json.data.pagination) {
						this.root.insertAdjacentHTML('beforeend', json.data.pagination);
					}

					this.initSlider();
					this.initInfiniteScroll();
				}
			} catch (err) {
				// eslint-disable-next-line no-console
				console.error('TestimoniosWP AJAX filter error:', err);
			} finally {
				this.state.loading = false;
				this.root.classList.remove('is-loading');
			}
		}

		initInfiniteScroll() {
			if (this.infiniteObserver) {
				this.infiniteObserver.disconnect();
				this.infiniteObserver = null;
			}
			const sentinel = this.root.querySelector('[data-twp-infinite-sentinel]');
			if (!sentinel || typeof IntersectionObserver === 'undefined') {
				return;
			}

			this.infiniteObserver = new IntersectionObserver(
				(entries) => {
					entries.forEach((entry) => {
						if (entry.isIntersecting && !this.state.loading) {
							const nextPage = parseInt(sentinel.getAttribute('data-next-page') || '2', 10);
							this.state.page = nextPage;
							this.fetchFiltered(true);
						}
					});
				},
				{ rootMargin: '120px' }
			);
			this.infiniteObserver.observe(sentinel);
		}

		initSlider() {
			const layout = this.config.layout;
			if (!['carousel', 'slider', 'thumbnail_slider', 'stacked'].includes(layout) || !this.itemsEl) {
				return;
			}

			const slides = Array.from(this.itemsEl.querySelectorAll('[data-twp-card]'));
			if (slides.length <= 1) {
				return;
			}

			const getPerView = () => {
				if (layout !== 'carousel') {
					return 1;
				}
				const w = this.root.clientWidth || window.innerWidth;
				if (w <= 580) {
					return this.config.colsMobile || 1;
				}
				if (w <= 900) {
					return this.config.colsTablet || 2;
				}
				return this.config.colsDesktop || 3;
			};

			const dotsContainer = this.root.querySelector('[data-twp-dots]');
			const thumbs = Array.from(this.root.querySelectorAll('[data-twp-slide-to]'));

			const maxIndex = () => Math.max(0, slides.length - getPerView());

			const buildDots = () => {
				if (!dotsContainer) {
					return;
				}
				dotsContainer.innerHTML = '';
				const totalStops = maxIndex() + 1;
				for (let i = 0; i < totalStops; i++) {
					const dot = document.createElement('button');
					dot.type = 'button';
					dot.className = 'twp-dot' + (i === this.state.slideIndex ? ' is-active' : '');
					dot.setAttribute('aria-label', 'Slide ' + (i + 1));
					dot.addEventListener('click', () => goTo(i));
					dotsContainer.appendChild(dot);
				}
			};

			const goTo = (index) => {
				const max = maxIndex();
				if (this.config.loop) {
					if (index > max) {
						index = 0;
					} else if (index < 0) {
						index = max;
					}
				} else {
					index = Math.max(0, Math.min(max, index));
				}

				this.state.slideIndex = index;

				slides.forEach((s, idx) => {
					s.classList.toggle('is-slide-active', idx === index);
					s.classList.toggle('is-slide-next', idx === (index + 1) % slides.length);
				});

				if (layout !== 'stacked') {
					const firstCard = slides[0];
					const gap = parseFloat(getComputedStyle(this.itemsEl).gap || '0');
					const stepWidth = firstCard ? firstCard.getBoundingClientRect().width + gap : 0;
					this.itemsEl.style.transform = `translateX(-${index * stepWidth}px)`;
				}

				if (dotsContainer) {
					dotsContainer.querySelectorAll('.twp-dot').forEach((d, idx) => {
						d.classList.toggle('is-active', idx === index);
					});
				}

				thumbs.forEach((t, idx) => {
					t.classList.toggle('is-active', idx === index);
				});
			};

			const prevBtn = this.root.querySelector('[data-twp-prev]');
			const nextBtn = this.root.querySelector('[data-twp-next]');

			if (prevBtn && !prevBtn.dataset.bound) {
				prevBtn.dataset.bound = '1';
				prevBtn.addEventListener('click', () => goTo(this.state.slideIndex - 1));
			}
			if (nextBtn && !nextBtn.dataset.bound) {
				nextBtn.dataset.bound = '1';
				nextBtn.addEventListener('click', () => goTo(this.state.slideIndex + 1));
			}

			thumbs.forEach((t) => {
				if (!t.dataset.bound) {
					t.dataset.bound = '1';
					t.addEventListener('click', () => {
						goTo(parseInt(t.getAttribute('data-twp-slide-to') || '0', 10));
					});
				}
			});

			// Soporte táctil (swipe).
			if (this.stageEl && !this.stageEl.dataset.swipeBound) {
				this.stageEl.dataset.swipeBound = '1';
				let startX = 0;
				this.stageEl.addEventListener('touchstart', (e) => {
					startX = e.changedTouches[0].clientX;
				}, { passive: true });
				this.stageEl.addEventListener('touchend', (e) => {
					const diff = e.changedTouches[0].clientX - startX;
					if (Math.abs(diff) > 45) {
						goTo(this.state.slideIndex + (diff < 0 ? 1 : -1));
					}
				}, { passive: true });
			}

			buildDots();
			goTo(this.state.slideIndex);

			// Recalcular posición y puntos al rotar o redimensionar móvil/tablet.
			if (!this.root.dataset.resizeBound) {
				this.root.dataset.resizeBound = '1';
				let resizeTimer = null;
				window.addEventListener('resize', () => {
					clearTimeout(resizeTimer);
					resizeTimer = setTimeout(() => {
						buildDots();
						goTo(this.state.slideIndex);
					}, 150);
				});
			}

			// Autoplay con pausa al pasar el cursor.
			clearInterval(this.autoplayTimer);
			if (this.config.autoplay) {
				const speed = Math.max(1500, parseInt(this.config.autoplaySpeed || '5000', 10));
				const startAuto = () => {
					clearInterval(this.autoplayTimer);
					this.autoplayTimer = setInterval(() => goTo(this.state.slideIndex + 1), speed);
				};
				startAuto();

				if (this.stageEl && !this.stageEl.dataset.hoverBound) {
					this.stageEl.dataset.hoverBound = '1';
					this.stageEl.addEventListener('mouseenter', () => clearInterval(this.autoplayTimer));
					this.stageEl.addEventListener('mouseleave', startAuto);
				}
			}
		}
	}

	/**
	 * Inicializa Trust Badges flotantes cerrables.
	 */
	const initTrustBadges = () => {
		document.querySelectorAll('[data-twp-badge-close]').forEach((btn) => {
			btn.addEventListener('click', () => {
				const badge = btn.closest('[data-twp-trust-badge]');
				if (badge) {
					badge.remove();
				}
			});
		});
	};

	const boot = () => {
		document.querySelectorAll('[data-twp-instance]').forEach((el) => {
			if (!el.dataset.twpBooted) {
				el.dataset.twpBooted = '1';
				new ViewInstance(el);
			}
		});
		initTrustBadges();
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
