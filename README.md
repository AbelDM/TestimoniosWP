# TestimoniosWP

**TestimoniosWP** es un plugin profesional de WordPress para gestión de testimonios, reseñas verificadas, video-testimonios WebRTC y prueba social, diseñado con **PHP 8.1+** (PSR-4, tipado estricto), **Vanilla JavaScript ES6+** (cero jQuery en el frontend) y seguridad **Zero-Trust**.

- **Autor:** Abel Daza
- **Soporte WhatsApp:** [+51 994447715](https://wa.me/51994447715)
- **Requisitos:** WordPress 6.5+ / 7.x, PHP 8.1+, compatible con Multisite y editor iframed de Gutenberg (API v3).
- **Versión actual:** `1.0.0`

---

## Características Principales

### 1. Gestión Completa de Testimonios (`twp_testimonial` + `twp_group`)
- **16+ campos del revisor:** Nombre completo, Email privado (nunca expuesto en frontend), Cargo/Posición, Empresa, URL, Título, Contenido, Valoración 0.5–5.0 ★, Avatar/Foto, Ubicación y País con bandera, Teléfono privado, Fecha personalizada, Etiqueta de **Cliente Verificado**, **26 Perfiles Sociales SVG**, Video (YouTube, Vimeo, MP4/WebM) y **Campos Personalizados Ilimitados**.
- Moderación inteligente con **auto-publicación si calificación ≥ X estrellas**, contador de pendientes en el menú lateral, duplicación en 1 clic y reordenamiento **Drag & Drop (`menu_order`)**.
- Inicio 100% limpio (sin datos falsos ni inventados al activar), con acción opcional para importar plantillas de vistas y formularios.

### 2. Views Builder: 13 Layouts, 15 Temas y 15 Estilos de Estrellas
- **Layouts:** Grid, Carousel, Slider (efectos Slide, Fade, Flip 3D y Spring), Thumbnail Slider, Masonry, Isotope Filter, Bento Grid, Marquee (ticker continuo), List, Zigzag List, Stacked Cards, Spotlight y Polaroid.
- **15 temas visuales** preconfigurados, variables CSS aisladas por instancia (múltiples vistas en la misma página sin colisiones), Container Queries, Google Fonts opcionales y límite de palabras con **"Leer más"** expandible o en Popup.
- **Filtros AJAX en vivo** por Grupo y Estrellas, **Búsqueda AJAX instantánea** (debounce) y **Paginación AJAX** (Números, Cargar más e Infinite Scroll).
- **Review Badge / Trust Widget** embebible o flotante (`[twp_badge]`).

### 3. Video Testimonios (Grabador WebRTC + Video Facade)
- **Grabador WebRTC integrado** en el formulario frontend con cronómetro, límite de duración y tamaño configurable, previsualización y envío directo.
- **Video Facade (Lazy Load):** Renderiza solo la miniatura con botón Play y carga el `<iframe>` (`youtube-nocookie.com` / Vimeo `dnt=1`) o `<video>` en modo inline o Lightbox únicamente al hacer clic.

### 4. Formularios Ilimitados, Enlace Mágico, QR Local y Webhooks HMAC
- Formularios en modo **Inline** o **Popup/Modal** con campos ordenables por Drag & Drop.
- **Enlace Mágico móvil (`?twp_collect={id}`)** + botón para compartir por **WhatsApp** + generador de **Código QR SVG 100% local** (sin servicios de terceros).
- Notificaciones por correo (administradores múltiples, cliente "Recibido" y cliente "Aprobado y publicado").
- **Webhooks salientes firmados con HMAC-SHA256** (`X-TWP-Signature`) vía `wp_safe_remote_post()` para Zapier, n8n, Make o Telegram.

### 5. Bloques Nativos de Gutenberg, SEO Schema y Módulo de IA (BYOK)
- **3 Bloques nativos API v3** (`testimonios-wp/view`, `testimonios-wp/form`, `testimonios-wp/badge`) + **Patrones de Bloques** listos.
- **Schema JSON-LD** (`AggregateRating` + `Review`) con detección automática de Yoast, RankMath, SEOPress y AIOSEO para evitar duplicados.
- **Inteligencia Artificial BYOK (Google Gemini, OpenAI, Groq):** API Keys cifradas con **AES-256-GCM/CBC**, **AI Review Summary** (`[twp_ai_summary]`) y **Build with AI** para generar vistas por prompt.

### 6. Seguridad Zero-Trust y Actualizaciones Automáticas
- Verificación estricta de capacidades (`current_user_can`) y nonces CSRF en todas las acciones.
- Protección multicapa en formularios: **Honeypot**, **Rate Limiting por IP**, **Google reCAPTCHA v2/v3** y **Cloudflare Turnstile**.
- Validación de MIME real (`finfo_file` + `wp_check_filetype_and_ext`) en subidas de fotos y videos.
- Protección contra **CSV Injection** al exportar, `unserialize` seguro sin clases y `wp_safe_remote_*` en todas las peticiones externas.
- **Actualizaciones automáticas nativas** conectadas a [`wp-plugins-updates`](https://github.com/AbelDM/wp-plugins-updates) con botón manual **"Buscar actualizaciones ahora"**.

---

## Instalación

1. Descarga `testimonios-wp-1.0.0.zip` desde la sección de [Releases](https://github.com/AbelDM/TestimoniosWP/releases).
2. En tu panel de WordPress ve a **Plugins → Añadir nuevo → Subir plugin**.
3. Selecciona el archivo ZIP, instálalo y actívalo.

## Shortcodes Disponibles

| Shortcode | Descripción |
| :--- | :--- |
| `[twp_view id="123"]` | Renderiza una vista creada en Views Builder. |
| `[twp_form id="456"]` | Muestra un formulario de envío (inline o popup). |
| `[twp_badge style="inline"]` | Muestra el Trust Badge con promedio y total de reseñas (`inline` o `floating`). |
| `[twp_ai_summary]` | Muestra el último resumen ejecutivo generado con IA. |

---

## Licencia

GPL-2.0-or-later — Desarrollado por **Abel Daza**.
