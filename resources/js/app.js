
/* Fecha y hora: dos controles visibles sincronizados al campo schedule_local */
document.querySelectorAll('[data-schedule-value]').forEach((hidden) => {
    if (!(hidden instanceof HTMLInputElement)) return;
    const scope = hidden.closest('form') ?? document;
    const date = scope.querySelector('[data-schedule-date]');
    const time = scope.querySelector('[data-schedule-time]');
    if (!(date instanceof HTMLInputElement) || !(time instanceof HTMLInputElement)) return;
    const sync = () => {
        hidden.value = date.value !== '' && time.value !== '' ? `${date.value}T${time.value}` : '';
    };
    date.addEventListener('input', sync);
    date.addEventListener('change', sync);
    time.addEventListener('input', sync);
    time.addEventListener('change', sync);
    sync();
});
document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const message = form.getAttribute('data-confirm');
        if (message && !window.confirm(message)) event.preventDefault();
    });
});

document.querySelectorAll('button[data-confirm]').forEach((button) => {
    button.addEventListener('click', (event) => {
        if (!window.confirm(button.getAttribute('data-confirm'))) event.preventDefault();
    });
});

const errorSummary = document.querySelector('.flash--error[tabindex="-1"]');
if (errorSummary instanceof HTMLElement) errorSummary.focus({ preventScroll: false });

/* Navegación lateral móvil */
const sidebar = document.getElementById('app-sidebar');
const navToggle = document.querySelector('[data-nav-toggle]');
const navBackdrop = document.querySelector('[data-nav-backdrop]');
const navClose = document.querySelector('[data-nav-close]');

const setNavOpen = (open) => {
    if (!(sidebar instanceof HTMLElement)) return;
    document.body.classList.toggle('nav-open', open);
    if (navToggle instanceof HTMLButtonElement) navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
        const firstLink = sidebar.querySelector('.side-nav a');
        if (firstLink instanceof HTMLElement) firstLink.focus({ preventScroll: true });
    } else if (navToggle instanceof HTMLElement) {
        navToggle.focus({ preventScroll: true });
    }
};

if (navToggle instanceof HTMLButtonElement && sidebar instanceof HTMLElement) {
    navToggle.addEventListener('click', () => setNavOpen(!document.body.classList.contains('nav-open')));
    if (navClose instanceof HTMLButtonElement) navClose.addEventListener('click', () => setNavOpen(false));
    if (navBackdrop instanceof HTMLButtonElement) navBackdrop.addEventListener('click', () => setNavOpen(false));
    window.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.body.classList.contains('nav-open')) setNavOpen(false);
    });
    window.addEventListener('resize', () => {
        if (window.innerWidth > 1023 && document.body.classList.contains('nav-open')) {
            document.body.classList.remove('nav-open');
            navToggle.setAttribute('aria-expanded', 'false');
        }
    });
}

/* Pestañas del panel de contenido */
document.querySelectorAll('.content-drawer').forEach((drawer) => {
    const tabs = Array.from(drawer.querySelectorAll('[data-content-tab]'));
    const panels = Array.from(drawer.querySelectorAll('[data-content-panel]'));
    if (tabs.length === 0 || panels.length === 0) return;

    const activateTab = (key, focus = false) => {
        let activeTab = null;
        tabs.forEach((tab) => {
            const selected = tab.dataset.contentTab === key;
            if (selected) activeTab = tab;
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.setAttribute('tabindex', selected ? '0' : '-1');
        });
        panels.forEach((panel) => {
            panel.hidden = panel.dataset.contentPanel !== key;
        });
        const returnTab = drawer.querySelector('input[name="return_tab"]');
        if (returnTab instanceof HTMLInputElement) returnTab.value = key;
        if (focus && activeTab instanceof HTMLElement) activeTab.focus({ preventScroll: true });
        const body = drawer.querySelector('.content-drawer__body');
        if (body instanceof HTMLElement) body.scrollTop = 0;
    };

    tabs.forEach((tab, index) => {
        if (!(tab instanceof HTMLButtonElement)) return;
        tab.addEventListener('click', () => activateTab(tab.dataset.contentTab ?? 'guion'));
        tab.addEventListener('keydown', (event) => {
            let nextIndex = null;
            if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length;
            if (event.key === 'Home') nextIndex = 0;
            if (event.key === 'End') nextIndex = tabs.length - 1;
            if (nextIndex === null) return;
            event.preventDefault();
            const next = tabs[nextIndex];
            if (next instanceof HTMLButtonElement) {
                activateTab(next.dataset.contentTab ?? 'guion', true);
            }
        });
    });
});

/* Editar guion bajo demanda */
document.querySelectorAll('[data-edit-toggle]').forEach((button) => {
    if (!(button instanceof HTMLButtonElement)) return;
    const panelId = button.dataset.editToggle;
    const panel = panelId ? document.querySelector(`[data-edit-panel="${panelId}"]`) : null;
    if (!(panel instanceof HTMLElement)) return;
    button.addEventListener('click', () => {
        const opening = panel.hidden;
        panel.hidden = !opening;
        button.setAttribute('aria-expanded', opening ? 'true' : 'false');
        button.textContent = opening ? 'Ocultar edición' : 'Editar guion';
        if (opening) {
            const firstField = panel.querySelector('textarea, input, select');
            if (firstField instanceof HTMLElement) firstField.focus({ preventScroll: true });
        }
    });
});

/* Editar copies bajo demanda y mantener lectura sincronizada */
document.querySelectorAll('[data-copy-edit-toggle]').forEach((button) => {
    if (!(button instanceof HTMLButtonElement)) return;
    const field = button.dataset.copyEditToggle;
    const editor = field ? document.querySelector(`[data-copy-editor="${field}"]`) : null;
    const read = field ? document.querySelector(`[data-copy-read="${field}"]`) : null;
    const source = field ? document.getElementById(field) : null;
    if (!(editor instanceof HTMLElement) || !(source instanceof HTMLTextAreaElement)) return;

    const syncRead = () => {
        if (!(read instanceof HTMLElement)) return;
        const value = source.value;
        const placeholder = 'Sin copy todavía. Usa Editar para añadirlo.';
        read.textContent = value.trim() === '' ? placeholder : value;
        read.classList.toggle('is-empty', value.trim() === '');
    };

    source.addEventListener('input', syncRead);
    button.addEventListener('click', () => {
        const opening = editor.hidden;
        editor.hidden = !opening;
        button.setAttribute('aria-expanded', opening ? 'true' : 'false');
        button.textContent = opening ? 'Listo' : 'Editar';
        if (opening) source.focus({ preventScroll: true });
        else syncRead();
    });
});

/* Teleprompter */
const teleprompter = document.querySelector('[data-teleprompter]');
const teleprompterOpen = document.querySelector('[data-teleprompter-open]');

if (teleprompter instanceof HTMLElement && teleprompterOpen instanceof HTMLButtonElement) {
    const closeButton = teleprompter.querySelector('[data-teleprompter-close]');
    const fullscreenButton = teleprompter.querySelector('[data-teleprompter-fullscreen]');
    const scrollArea = teleprompter.querySelector('[data-teleprompter-scroll]');
    let previousFocus = null;

    const isFullscreen = () => document.fullscreenElement === teleprompter || teleprompter.classList.contains('is-pseudo-fullscreen');
    const updateFullscreenLabel = () => {
        if (fullscreenButton instanceof HTMLButtonElement) {
            fullscreenButton.textContent = isFullscreen() ? 'Salir de pantalla completa' : 'Pantalla completa';
        }
    };

    const closeTeleprompter = () => {
        if (document.fullscreenElement === teleprompter && document.exitFullscreen) document.exitFullscreen().catch(() => {});
        teleprompter.classList.remove('is-pseudo-fullscreen');
        teleprompter.hidden = true;
        document.body.classList.remove('teleprompter-open');
        updateFullscreenLabel();
        if (previousFocus instanceof HTMLElement) previousFocus.focus({ preventScroll: true });
    };

    teleprompterOpen.addEventListener('click', () => {
        previousFocus = document.activeElement;
        teleprompter.hidden = false;
        document.body.classList.add('teleprompter-open');
        if (scrollArea instanceof HTMLElement) scrollArea.scrollTop = 0;
        if (closeButton instanceof HTMLButtonElement) closeButton.focus({ preventScroll: true });
    });

    if (closeButton instanceof HTMLButtonElement) closeButton.addEventListener('click', closeTeleprompter);
    if (fullscreenButton instanceof HTMLButtonElement) {
        fullscreenButton.addEventListener('click', async () => {
            try {
                if (document.fullscreenElement === teleprompter) {
                    await document.exitFullscreen();
                } else if (teleprompter.requestFullscreen) {
                    await teleprompter.requestFullscreen();
                } else {
                    teleprompter.classList.toggle('is-pseudo-fullscreen');
                }
            } catch {
                teleprompter.classList.toggle('is-pseudo-fullscreen');
            }
            updateFullscreenLabel();
        });
    }

    document.addEventListener('fullscreenchange', updateFullscreenLabel);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !teleprompter.hidden) {
            event.preventDefault();
            closeTeleprompter();
        }
    });
}

/* Copiar copies */
const copyTextFallback = (text) => {
    const helper = document.createElement('textarea');
    helper.value = text;
    helper.setAttribute('readonly', '');
    helper.style.position = 'fixed';
    helper.style.opacity = '0';
    helper.style.pointerEvents = 'none';
    document.body.append(helper);
    helper.select();
    try {
        return document.execCommand('copy');
    } catch {
        return false;
    } finally {
        helper.remove();
    }
};

document.querySelectorAll('[data-copy-target]').forEach((button) => {
    if (!(button instanceof HTMLButtonElement)) return;
    const targetId = button.dataset.copyTarget;
    const source = targetId ? document.getElementById(targetId) : null;
    const feedback = targetId ? document.querySelector(`[data-copy-feedback="${targetId}"]`) : null;
    if (!(source instanceof HTMLTextAreaElement)) return;

    button.addEventListener('click', async () => {
        const text = source.value.trim();
        if (text === '') {
            if (feedback instanceof HTMLElement) feedback.textContent = 'Nada para copiar.';
            return;
        }
        let copied = false;
        try {
            if (navigator.clipboard?.writeText) {
                await navigator.clipboard.writeText(text);
                copied = true;
            }
        } catch {
            copied = false;
        }
        if (!copied) copied = copyTextFallback(text);
        if (feedback instanceof HTMLElement) {
            feedback.textContent = copied ? 'Copiado al portapapeles.' : 'No se pudo copiar. Selecciona el texto y usa Ctrl+C.';
        }
        if (copied) {
            const originalLabel = button.innerHTML;
            button.textContent = 'Copiado';
            window.setTimeout(() => {
                button.innerHTML = originalLabel;
                if (feedback instanceof HTMLElement) feedback.textContent = '';
            }, 1600);
        }
    });
});

/* Checklist de producción */
document.querySelectorAll('[data-add-task]').forEach((button) => {
    if (!(button instanceof HTMLButtonElement)) return;
    const section = button.closest('[data-tasks-section]');
    const list = section?.querySelector('[data-new-task-list]');
    if (!(list instanceof HTMLElement)) return;
    button.addEventListener('click', () => {
        const row = document.createElement('div');
        row.className = 'task-row task-row--new';
        const input = document.createElement('input');
        input.className = 'task-row__title';
        input.type = 'text';
        input.name = 'new_tasks[]';
        input.maxLength = 255;
        input.placeholder = 'Nueva tarea de producción';
        input.setAttribute('aria-label', 'Nueva tarea de producción');
        row.append(input);
        list.append(row);
        input.focus();
    });
});

/* Selector de archivos integrado al diseño */
document.querySelectorAll('input[type="file"]').forEach((input) => {
    if (!(input instanceof HTMLInputElement) || input.dataset.fileDropReady) return;
    input.dataset.fileDropReady = '1';
    if (!input.id) input.id = `file-${Math.random().toString(36).slice(2, 8)}`;

    const accept = input.accept || '';
    const isVideo = accept.includes('video');
    const isImage = accept.includes('image');
    const multiple = input.multiple;
    const isCover = input.matches('[data-cover]');
    const existingUrl = input.dataset.existingMedia || input.dataset.existingCover || '';
    let slideUrls = [];
    try { slideUrls = JSON.parse(input.dataset.existingUrls || '[]'); } catch (error) { slideUrls = []; }
    const existingCount = Number(input.dataset.existingSlides || 0) || slideUrls.length;
    const existingName = input.dataset.existingName
        || (multiple && existingCount > 0 ? `${existingCount} ${existingCount === 1 ? 'imagen actual' : 'imágenes actuales'}` : '');
    const existingPreviewUrl = existingUrl || slideUrls[0] || '';
    const saved = Boolean(existingName || existingPreviewUrl || existingCount);

    const emptyTitle = isVideo
        ? 'Arrastra tu video aquí o pulsa para seleccionarlo'
        : multiple
            ? 'Arrastra las imágenes aquí o pulsa para seleccionarlas'
            : isCover
                ? 'Arrastra tu portada aquí o pulsa para seleccionarla'
                : 'Arrastra una imagen aquí o pulsa para seleccionarla';
    const emptyMeta = isVideo
        ? 'MP4 · hasta 100 MB · Reels, Threads y TikTok en 9:16; YouTube admite horizontal o Shorts'
        : multiple
            ? 'JPG, PNG o WebP · de 2 a 10 imágenes · hasta 8 MB cada una'
            : 'JPG, PNG o WebP · hasta 8 MB · idealmente vertical 9:16';
    const actionLabel = isVideo ? 'Elegir video' : multiple ? 'Elegir imágenes' : 'Elegir portada';
    const changeLabel = isVideo ? 'Cambiar video' : multiple ? 'Cambiar imágenes' : 'Cambiar portada';
    const fileIcon = isVideo
        ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3.5" y="5" width="17" height="14" rx="3"/><path d="m10 9 5 3-5 3z"/></svg>'
        : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="3"/><circle cx="9" cy="10" r="1.6"/><path d="m4.5 17 4.7-4.5 3.2 3 2.4-2.2 4.7 4.2"/></svg>';

    const wrapper = document.createElement('div');
    wrapper.className = 'file-drop';
    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);
    input.classList.add('file-drop__input');

    const zone = document.createElement('label');
    zone.className = 'file-drop__zone';
    zone.htmlFor = input.id;
    zone.innerHTML = `
        <span class="file-drop__preview" hidden><img alt="Vista previa del archivo seleccionado"></span>
        <span class="file-drop__icon" aria-hidden="true">${fileIcon}</span>
        <span class="file-drop__body">
            <strong class="file-drop__title"></strong>
            <span class="file-drop__meta"></span>
        </span>
        <span class="button button--secondary button--small file-drop__action"></span>
    `;
    wrapper.appendChild(zone);

    const clear = document.createElement('button');
    clear.type = 'button';
    clear.className = 'file-drop__clear';
    clear.setAttribute('aria-label', 'Quitar archivo seleccionado');
    clear.title = 'Quitar archivo seleccionado';
    clear.textContent = '×';
    clear.hidden = true;
    wrapper.appendChild(clear);

    const title = zone.querySelector('.file-drop__title');
    const meta = zone.querySelector('.file-drop__meta');
    const action = zone.querySelector('.file-drop__action');
    const preview = zone.querySelector('.file-drop__preview');
    const previewImg = preview?.querySelector('img');
    const icon = zone.querySelector('.file-drop__icon');
    let thumbUrl = null;

    const formatSize = (bytes) => {
        if (bytes >= 1048576) return `${(bytes / 1048576).toFixed(1).replace('.', ',')} MB`;
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    };
    const fileNameFromUrl = (url) => {
        try { return decodeURIComponent(new URL(url, window.location.href).pathname.split('/').filter(Boolean).pop() || ''); }
        catch { return ''; }
    };

    const renderFile = () => {
        if (thumbUrl) { URL.revokeObjectURL(thumbUrl); thumbUrl = null; }
        const files = [...(input.files ?? [])];

        if (files.length > 0) {
            const totalSize = files.reduce((sum, file) => sum + file.size, 0);
            title.textContent = files.map((file) => file.name).join(', ');
            meta.innerHTML = `<span class="file-drop__badge">Nuevo</span> ${formatSize(totalSize)} · listo para subir`;
            action.textContent = changeLabel;
            clear.hidden = false;
            zone.classList.add('has-file');
            if (isImage && !isVideo) {
                thumbUrl = URL.createObjectURL(files[0]);
                previewImg.src = thumbUrl;
                preview.hidden = false;
                icon.hidden = true;
            } else {
                preview.hidden = true;
                icon.hidden = false;
            }
            return;
        }

        if (saved) {
            title.textContent = existingName || fileNameFromUrl(existingPreviewUrl) || 'Archivo actual';
            meta.innerHTML = `<span class="file-drop__badge">Archivo actual</span> ${isVideo ? 'Listo para reemplazar' : emptyMeta}`;
            action.textContent = changeLabel;
            clear.hidden = true;
            zone.classList.add('has-file');
            if (isImage && !isVideo && existingPreviewUrl) {
                previewImg.src = existingPreviewUrl;
                preview.hidden = false;
                icon.hidden = true;
            } else {
                preview.hidden = true;
                icon.hidden = false;
            }
            return;
        }

        title.textContent = emptyTitle;
        meta.textContent = emptyMeta;
        action.textContent = actionLabel;
        clear.hidden = true;
        zone.classList.remove('has-file');
        preview.hidden = true;
        icon.hidden = false;
        previewImg?.removeAttribute('src');
    };

    input.addEventListener('change', renderFile);
    clear.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        input.value = '';
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    zone.addEventListener('dragover', (event) => {
        event.preventDefault();
        zone.classList.add('is-dragging');
    });
    zone.addEventListener('dragleave', () => zone.classList.remove('is-dragging'));
    zone.addEventListener('drop', (event) => {
        event.preventDefault();
        zone.classList.remove('is-dragging');
        const dropped = [...(event.dataTransfer?.files ?? [])];
        if (dropped.length === 0 || typeof DataTransfer === 'undefined') return;
        const transfer = new DataTransfer();
        (multiple ? dropped : dropped.slice(0, 1)).forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    renderFile();
});

/* Compositor de publicaciones: video, carrusel o enlace */
document.querySelectorAll('form[data-composer]').forEach((form) => {
    const labels = { facebook: 'Facebook', instagram: 'Instagram', threads: 'Threads', youtube: 'YouTube', tiktok: 'TikTok' };
    const formatInputs = [...form.querySelectorAll('input[name="content_type"]')];
    const limits = { facebook: 2000, instagram: 1800, threads: 450, youtube: 4900, tiktok: 2200 };
    const networkBoxes = [...form.querySelectorAll('[data-network]')];
    const common = form.querySelector('[data-text="common"]');
    const media = form.querySelector('[data-media]');
    const cover = form.querySelector('[data-cover]');
    const slidesInput = form.querySelector('[data-slides]');
    const pageUrl = form.querySelector('[data-page-url]');
    const tabs = form.querySelector('.composer-preview__tabs');
    const previewText = form.querySelector('[data-preview-text]');
    const previewMedia = form.querySelector('[data-preview-media]');
    const previewNetwork = form.querySelector('[data-preview-network]');
    const warnings = form.querySelector('[data-warnings]');
    const overrideToggle = form.querySelector('[data-override-toggle]');
    const overrides = form.querySelector('#c-overrides');
    const siteHost = form.dataset.siteHost || 'tu-sitio.example';
    const format = () => {
        const value = form.querySelector('input[name="content_type"]:checked')?.value;
        return ['link', 'carousel'].includes(value) ? value : 'video';
    };
    const allowedByFormat = {
        video: ['facebook', 'instagram', 'threads', 'youtube', 'tiktok'],
        carousel: ['facebook', 'instagram', 'threads'],
        link: ['facebook', 'threads'],
    };
    const selected = () => networkBoxes.filter((box) => box.checked).map((box) => box.value);
    const textFor = (network) => (form.querySelector(`[data-text="${network}"]`)?.value.trim() || common?.value.trim() || '');
    const existingMediaUrl = media?.dataset.existingMedia || '';
    let existingSlides = [];
    try { existingSlides = JSON.parse(slidesInput?.dataset.existingUrls || '[]'); } catch (error) { existingSlides = []; }
    let active = selected()[0] ?? 'facebook';
    let videoObjectUrl = null;
    let coverObjectUrl = null;
    let slideUrls = [];

    const render = () => {
        const currentFormat = format();
        form.dataset.format = currentFormat;
        networkBoxes.forEach((box) => {
            const ok = (allowedByFormat[currentFormat] ?? []).includes(box.value);
            const toggle = box.closest('.network-toggle');
            box.disabled = !ok;
            if (!ok) box.checked = false;
            if (toggle) {
                toggle.classList.toggle('is-disabled', !ok);
                toggle.setAttribute('aria-disabled', ok ? 'false' : 'true');
                const hint = toggle.querySelector('[data-network-hint]');
                if (hint) {
                    const hintKey = currentFormat === 'link' ? 'hintLink' : currentFormat === 'carousel' ? 'hintCarousel' : 'hintVideo';
                    const fallback = currentFormat === 'link' ? 'Solo con enlace' : currentFormat === 'carousel' ? 'Solo con carrusel' : 'Solo con video';
                    hint.textContent = ok ? (toggle.dataset[hintKey] ?? hint.textContent) : fallback;
                }
            }
        });

        const nets = selected();
        if (!nets.includes(active)) active = nets[0] ?? 'facebook';

        form.querySelectorAll('[data-format-panel]').forEach((panel) => {
            const hidden = panel.dataset.formatPanel !== currentFormat;
            panel.hidden = hidden;
            panel.querySelectorAll('input, select, textarea, button').forEach((control) => { control.disabled = hidden; });
        });
        form.querySelectorAll('[data-override-for]').forEach((field) => { field.hidden = !nets.includes(field.dataset.overrideFor); });
        form.querySelectorAll('[data-youtube-fields]').forEach((panel) => {
            const hidden = currentFormat !== 'video' || !nets.includes('youtube');
            panel.hidden = hidden;
            panel.querySelectorAll('input, select, textarea').forEach((control) => { control.disabled = hidden; });
        });

        if (tabs) {
            tabs.innerHTML = '';
            nets.forEach((network) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'composer-preview__tab' + (network === active ? ' is-active' : '');
                const iconSource = form.querySelector(`[data-network][value="${network}"]`)?.closest('.network-toggle')?.querySelector('.network-toggle__icon');
                if (iconSource) {
                    const icon = document.createElement('span');
                    icon.className = 'composer-preview__tab-icon';
                    icon.setAttribute('aria-hidden', 'true');
                    icon.innerHTML = iconSource.innerHTML;
                    button.appendChild(icon);
                }
                button.setAttribute('aria-label', labels[network]);
                button.title = labels[network];
                button.addEventListener('click', () => { active = network; render(); });
                tabs.appendChild(button);
            });
        }

        const text = textFor(active);
        const formatLabel = currentFormat === 'link' ? 'Enlace' : currentFormat === 'carousel' ? 'Carrusel' : 'Video';
        previewNetwork.textContent = `${labels[active] ?? active} · ${formatLabel}`;
        previewText.textContent = text !== '' ? text : 'Tu texto aparecerá aquí.';
        previewText.classList.toggle('is-empty', text === '');

        if (videoObjectUrl) URL.revokeObjectURL(videoObjectUrl);
        videoObjectUrl = media?.files?.[0] ? URL.createObjectURL(media.files[0]) : null;
        if (coverObjectUrl) URL.revokeObjectURL(coverObjectUrl);
        coverObjectUrl = cover?.files?.[0] ? URL.createObjectURL(cover.files[0]) : null;
        slideUrls.forEach((url) => URL.revokeObjectURL(url));
        slideUrls = [...(slidesInput?.files ?? [])].map((slide) => URL.createObjectURL(slide));

        const displaySlides = slideUrls.length > 0 ? slideUrls : existingSlides;
        const gallery = form.querySelector('[data-existing-slides-preview]');
        if (gallery) {
            gallery.innerHTML = '';
            displaySlides.forEach((url, index) => {
                const img = document.createElement('img');
                img.src = url;
                img.alt = 'Imagen ' + (index + 1) + ' del carrusel';
                gallery.appendChild(img);
            });
            gallery.hidden = displaySlides.length === 0;
        }

        if (currentFormat === 'video') {
            previewMedia.className = 'composer-card__media composer-card__media--reel';
            previewMedia.textContent = '';
            const videoSrc = videoObjectUrl || existingMediaUrl;
            if (videoSrc) {
                const video = document.createElement('video');
                video.src = videoSrc;
                video.controls = true;
                video.muted = true;
                video.playsInline = true;
                video.preload = 'metadata';
                video.poster = coverObjectUrl || cover?.dataset.existingCover || '';
                previewMedia.appendChild(video);
            } else {
                previewMedia.textContent = '▶ Tu video · Reel / Short / TikTok';
            }
        } else if (currentFormat === 'carousel') {
            previewMedia.className = 'composer-card__media composer-card__media--carousel';
            previewMedia.textContent = '';
            if (displaySlides.length === 0) {
                previewMedia.textContent = 'Tus imágenes (de 2 a 10)';
            } else {
                displaySlides.slice(0, 4).forEach((url, index) => {
                    const img = document.createElement('img');
                    img.src = url;
                    img.alt = 'Imagen ' + (index + 1);
                    previewMedia.appendChild(img);
                });
                const badge = document.createElement('span');
                badge.className = 'composer-card__count';
                badge.textContent = displaySlides.length + ' imágenes';
                previewMedia.appendChild(badge);
            }
        } else {
            let host = '';
            try { host = new URL(pageUrl?.value ?? '').host; } catch { host = ''; }
            previewMedia.className = 'composer-card__media composer-card__media--link';
            previewMedia.textContent = host !== '' ? host : siteHost;
        }

        const notes = [];
        const netsNow = selected();
        if (netsNow.length === 0) notes.push('Elige al menos un canal.');
        netsNow.forEach((network) => {
            const value = textFor(network);
            if (value === '' && network !== 'youtube') notes.push(`Falta el texto para ${labels[network]}.`);
            else if (value.length > limits[network]) notes.push(`${labels[network]}: el texto pasa de ${limits[network]} caracteres (${value.length}).`);
        });
        if (currentFormat === 'video' && !(media?.files?.length) && !existingMediaUrl) notes.push('Sube tu video MP4 para publicarlo.');
        if (currentFormat === 'carousel') {
            if (displaySlides.length < 2) notes.push('Sube de 2 a 10 imágenes para el carrusel.');
            if (displaySlides.length > 10) notes.push('Un carrusel admite hasta 10 imágenes.');
        }
        if (currentFormat === 'link' && (pageUrl?.value ?? '') === '') notes.push('Pega el enlace del post de tu sitio.');
        warnings.innerHTML = '';
        notes.forEach((note) => {
            const li = document.createElement('li');
            li.textContent = note;
            warnings.appendChild(li);
        });
    };

    formatInputs.forEach((input) => input.addEventListener('change', () => render()));
    overrideToggle?.addEventListener('click', () => {
        const open = overrides.hidden;
        overrides.hidden = !open;
        overrideToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    form.addEventListener('input', render);
    form.addEventListener('change', render);
    render();
});


/* Mostrar u ocultar contraseña */
document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    if (!(button instanceof HTMLButtonElement)) return;
    const input = document.getElementById(button.dataset.passwordToggle || '');
    if (!(input instanceof HTMLInputElement)) return;
    const showIcon = button.querySelector('.password-toggle__show');
    const hideIcon = button.querySelector('.password-toggle__hide');

    button.addEventListener('click', () => {
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.setAttribute('aria-pressed', visible ? 'true' : 'false');
        button.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
        if (showIcon instanceof HTMLElement) showIcon.hidden = visible;
        if (hideIcon instanceof HTMLElement) hideIcon.hidden = !visible;
        input.focus({ preventScroll: true });
    });
});
