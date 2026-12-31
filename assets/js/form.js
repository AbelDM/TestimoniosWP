/**
 * TestimoniosWP - Formularios Públicos y Grabador de Video WebRTC (Vanilla ES6+, CERO jQuery)
 */

(() => {
	'use strict';

	const cfg = window.twpFormData || {
		ajaxUrl: '',
		maxVideoMb: 30,
		maxVideoDurationSec: 90,
		captchaProvider: 'none',
		captchaSiteKey: '',
		i18n: {},
	};

	const formatTime = (sec) => {
		const m = String(Math.floor(sec / 60)).padStart(2, '0');
		const s = String(sec % 60).padStart(2, '0');
		return `${m}:${s}`;
	};

	/**
	 * Inicializa un formulario individual, sus estrellas interactivas y el grabador WebRTC.
	 *
	 * @param {HTMLFormElement} form
	 */
	const initForm = (form) => {
		let recordedBlob = null;

		// 1. Estrellas interactivas.
		const starBox = form.querySelector('[data-twp-star-input]');
		if (starBox) {
			const hiddenInput = starBox.querySelector('input[name="rating"]');
			const buttons = Array.from(starBox.querySelectorAll('[data-star-value]'));
			const paint = (val) => {
				buttons.forEach((btn) => {
					const v = parseInt(btn.getAttribute('data-star-value') || '0', 10);
					btn.classList.toggle('is-selected', v <= val);
				});
			};
			buttons.forEach((btn) => {
				btn.addEventListener('click', () => {
					const v = parseInt(btn.getAttribute('data-star-value') || '5', 10);
					if (hiddenInput) {
						hiddenInput.value = String(v);
					}
					paint(v);
				});
			});
		}

		// 2. Grabador de Video WebRTC.
		const webrtc = form.querySelector('[data-twp-webrtc]');
		if (webrtc) {
			const wrap = webrtc.querySelector('[data-twp-webrtc-wrap]');
			const liveVideo = webrtc.querySelector('[data-twp-webrtc-live]');
			const playbackVideo = webrtc.querySelector('[data-twp-webrtc-playback]');
			const timerEl = webrtc.querySelector('[data-twp-webrtc-timer]');
			const startBtn = webrtc.querySelector('[data-twp-rec-start]');
			const stopBtn = webrtc.querySelector('[data-twp-rec-stop]');
			const resetBtn = webrtc.querySelector('[data-twp-rec-reset]');
			const statusEl = webrtc.querySelector('[data-twp-webrtc-status]');
			const fileInput = webrtc.querySelector('[data-twp-video-input]');

			let stream = null;
			let recorder = null;
			let chunks = [];
			let elapsed = 0;
			let timerId = null;

			const stopTracks = () => {
				if (stream) {
					stream.getTracks().forEach((t) => t.stop());
					stream = null;
				}
			};

			const stopRecording = () => {
				clearInterval(timerId);
				if (recorder && recorder.state !== 'inactive') {
					recorder.stop();
				}
				stopTracks();
			};

			if (startBtn) {
				startBtn.addEventListener('click', async () => {
					if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
						if (statusEl) {
							statusEl.textContent = cfg.i18n.cameraUnsupported || 'Grabación no soportada en este navegador.';
						}
						return;
					}

					try {
						recordedBlob = null;
						chunks = [];
						elapsed = 0;
						stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });

						if (wrap) wrap.hidden = false;
						if (liveVideo) {
							liveVideo.hidden = false;
							liveVideo.srcObject = stream;
							await liveVideo.play();
						}
						if (playbackVideo) {
							playbackVideo.hidden = true;
							playbackVideo.removeAttribute('src');
						}

						const mimeType = MediaRecorder.isTypeSupported('video/webm;codecs=vp8,opus')
							? 'video/webm;codecs=vp8,opus'
							: (MediaRecorder.isTypeSupported('video/webm') ? 'video/webm' : '');

						recorder = mimeType ? new MediaRecorder(stream, { mimeType }) : new MediaRecorder(stream);

						recorder.ondataavailable = (ev) => {
							if (ev.data && ev.data.size > 0) {
								chunks.push(ev.data);
							}
						};

						recorder.onstop = () => {
							const blob = new Blob(chunks, { type: 'video/webm' });
							const maxBytes = (cfg.maxVideoMb || 30) * 1024 * 1024;
							if (blob.size > maxBytes) {
								recordedBlob = null;
								if (statusEl) statusEl.textContent = cfg.i18n.videoTooLarge || 'El video excede el tamaño máximo.';
							} else {
								recordedBlob = blob;
								if (liveVideo) liveVideo.hidden = true;
								if (playbackVideo) {
									playbackVideo.hidden = false;
									playbackVideo.src = URL.createObjectURL(blob);
								}
								if (statusEl) statusEl.textContent = cfg.i18n.videoReady || 'Video listo para enviar.';
							}
							if (stopBtn) stopBtn.hidden = true;
							if (resetBtn) resetBtn.hidden = false;
						};

						recorder.start(500);
						startBtn.hidden = true;
						if (stopBtn) stopBtn.hidden = false;
						if (resetBtn) resetBtn.hidden = true;
						if (statusEl) statusEl.textContent = cfg.i18n.recording || 'Grabando...';
						if (timerEl) timerEl.textContent = '00:00';

						const maxSec = cfg.maxVideoDurationSec || 90;
						timerId = setInterval(() => {
							elapsed += 1;
							if (timerEl) timerEl.textContent = formatTime(elapsed);
							if (elapsed >= maxSec) {
								stopRecording();
							}
						}, 1000);
					} catch {
						if (statusEl) statusEl.textContent = cfg.i18n.cameraDenied || 'Permiso de cámara/micrófono denegado.';
						stopTracks();
					}
				});
			}

			if (stopBtn) {
				stopBtn.addEventListener('click', stopRecording);
			}

			if (resetBtn) {
				resetBtn.addEventListener('click', () => {
					recordedBlob = null;
					if (playbackVideo) {
						playbackVideo.hidden = true;
						playbackVideo.removeAttribute('src');
					}
					if (wrap) wrap.hidden = true;
					if (startBtn) startBtn.hidden = false;
					if (resetBtn) resetBtn.hidden = true;
					if (statusEl) statusEl.textContent = '';
				});
			}

			if (fileInput) {
				fileInput.addEventListener('change', () => {
					if (fileInput.files && fileInput.files.length > 0) {
						recordedBlob = null;
					}
				});
			}
		}

		// 3. Envío AJAX del formulario.
		form.addEventListener('submit', async (event) => {
			event.preventDefault();

			const submitBtn = form.querySelector('[data-twp-submit-btn]');
			const feedback = form.querySelector('[data-twp-form-feedback]');
			const setFeedback = (msg, ok) => {
				if (!feedback) return;
				feedback.textContent = msg;
				feedback.className = 'twp-form-feedback ' + (ok ? 'is-success' : 'is-error');
			};

			if (submitBtn) {
				submitBtn.disabled = true;
				submitBtn.dataset.origLabel = submitBtn.textContent || '';
				submitBtn.textContent = cfg.i18n.sending || 'Enviando...';
			}

			try {
				// reCAPTCHA v3 si está configurado.
				if (cfg.captchaProvider === 'recaptcha_v3' && cfg.captchaSiteKey && window.grecaptcha) {
					const token = await new Promise((resolve) => {
						window.grecaptcha.ready(() => {
							window.grecaptcha.execute(cfg.captchaSiteKey, { action: 'twp_submit' }).then(resolve);
						});
					});
					const tokenInput = form.querySelector('[data-twp-recaptcha-v3]');
					if (tokenInput) {
						tokenInput.value = token;
					}
				}

				const formData = new FormData(form);
				if (recordedBlob) {
					formData.set('twp_video_file', recordedBlob, 'video-testimonio.webm');
				}

				const response = await fetch(cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData,
				});
				const json = await response.json();

				if (json && json.success) {
					setFeedback((json.data && json.data.message) || '¡Gracias!', true);
					form.reset();
					recordedBlob = null;
				} else {
					setFeedback((json && json.data && json.data.message) || 'Error al enviar el formulario.', false);
				}
			} catch {
				setFeedback(cfg.i18n.networkError || 'Error de conexión.', false);
			} finally {
				if (submitBtn) {
					submitBtn.disabled = false;
					submitBtn.textContent = submitBtn.dataset.origLabel || 'Enviar';
				}
			}
		});
	};

	/**
	 * Inicializa botones y modales de formularios en modo Popup.
	 */
	const initPopups = () => {
		document.querySelectorAll('[data-twp-open-form]').forEach((trigger) => {
			trigger.addEventListener('click', () => {
				const uid = trigger.getAttribute('data-twp-open-form');
				const modal = uid ? document.getElementById(uid + '-modal') : null;
				if (modal) {
					modal.hidden = false;
				}
			});
		});

		document.querySelectorAll('[data-twp-form-modal]').forEach((modal) => {
			const closeBtn = modal.querySelector('[data-twp-close-form]');
			const close = () => {
				modal.hidden = true;
			};
			if (closeBtn) {
				closeBtn.addEventListener('click', close);
			}
			modal.addEventListener('click', (ev) => {
				if (ev.target === modal) {
					close();
				}
			});
			document.addEventListener('keydown', (ev) => {
				if (ev.key === 'Escape' && !modal.hidden) {
					close();
				}
			});
		});
	};

	const boot = () => {
		document.querySelectorAll('[data-twp-submit-form]').forEach(initForm);
		initPopups();
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
