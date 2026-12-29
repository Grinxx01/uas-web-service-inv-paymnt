/* Aruna Hospitality Cloud — Dashboard SPA (vanilla JS, hash router, no build step) */
(function () {
    'use strict';

    const bootEl = document.getElementById('bootstrap-data');
    if (!bootEl) return;

    const BOOT = JSON.parse(bootEl.textContent);
    const API = BOOT.urls.api;
    const USER = BOOT.user;
    const META = BOOT.meta;
    const PERM = USER.permissions || {};
    let CSRF = BOOT.csrf || document.querySelector('meta[name="csrf-token"]')?.content || '';

    const appView = document.getElementById('appView');
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const modalRoot = document.getElementById('modalRoot');
    const toastWrap = document.getElementById('toastWrap');

    let navSeq = 0;
    let activeCleanup = null;

    /* ---------------------------------------------------------------------
     | Small utilities
     |--------------------------------------------------------------------- */
    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[ch]));

    const fmtMoney = (value) => 'Rp ' + Number(value || 0).toLocaleString('id-ID');

    function shortMoney(value) {
        const n = Number(value || 0);
        if (n >= 1e9) return 'Rp ' + (n / 1e9).toFixed(1).replace('.', ',') + ' M';
        if (n >= 1e6) return 'Rp ' + (n / 1e6).toFixed(1).replace('.', ',') + ' jt';
        if (n >= 1e3) return 'Rp ' + Math.round(n / 1e3) + ' rb';
        return 'Rp ' + n;
    }

    const dateOnly = (value) => {
        if (!value) return '—';
        const d = new Date(String(value).length <= 10 ? value + 'T00:00:00' : value);
        if (Number.isNaN(d.getTime())) return '—';
        return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(d);
    };

    const dateTime = (value) => {
        if (!value) return '—';
        const d = new Date(value);
        if (Number.isNaN(d.getTime())) return '—';
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: META.timezone || 'Asia/Makassar', day: 'numeric', month: 'short', year: 'numeric',
            hour: '2-digit', minute: '2-digit',
        }).format(d) + ' WITA';
    };

    const plural = (n, word) => `${n} ${word}`;

    function todayISO() {
        const parts = new Intl.DateTimeFormat('en-CA', { timeZone: META.timezone || 'Asia/Makassar' }).format(new Date());
        return parts;
    }

    function addDaysISO(iso, days) {
        const d = new Date(iso + 'T00:00:00');
        d.setDate(d.getDate() + days);
        return d.toISOString().slice(0, 10);
    }

    function diffNights(checkIn, checkOut) {
        if (!checkIn || !checkOut) return 0;
        const a = new Date(checkIn + 'T00:00:00');
        const b = new Date(checkOut + 'T00:00:00');
        return Math.round((b - a) / 86400000);
    }

    function uuid() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
        return 'key-' + Date.now() + '-' + Math.random().toString(16).slice(2, 12);
    }

    function shortCode(code) {
        return String(code || '').split('-').slice(-1)[0] || String(code || '');
    }

    /* ---------------------------------------------------------------------
     | API client & toasts
     |--------------------------------------------------------------------- */
    class ApiError extends Error {
        constructor(payload, status) {
            super((payload && payload.message) || 'Permintaan gagal diproses.');
            this.status = status;
            this.error = payload && payload.error;
            this.errors = (payload && payload.errors) || null;
            this.payload = payload || {};
        }
    }

    function xsrfHeaderValue() {
        const match = document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='));
        return match ? decodeURIComponent(match.slice('XSRF-TOKEN='.length)) : null;
    }

    async function api(path, { method = 'GET', body, headers = {}, redirectOn401 = true } = {}) {
        const finalHeaders = {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...headers,
        };

        if (body !== undefined) finalHeaders['Content-Type'] = 'application/json';

        if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
            const xsrf = xsrfHeaderValue();
            if (xsrf) finalHeaders['X-XSRF-TOKEN'] = xsrf;
            finalHeaders['X-CSRF-TOKEN'] = CSRF;
        }

        let response;
        try {
            response = await fetch(API + path, {
                method,
                credentials: 'same-origin',
                headers: finalHeaders,
                body: body !== undefined ? JSON.stringify(body) : undefined,
            });
        } catch (networkError) {
            throw new ApiError({ message: 'Tidak dapat menghubungi server. Periksa koneksi lalu coba lagi.' }, 0);
        }

        let json = {};
        try { json = await response.json(); } catch (parseError) { json = {}; }

        if (response.status === 401 && redirectOn401) {
            toast('Sesi Anda telah berakhir. Mengalihkan ke halaman masuk…', 'danger');
            setTimeout(() => { window.location.href = BOOT.urls.landing + '/login'; }, 900);
            throw new ApiError(json, 401);
        }

        if (!response.ok) throw new ApiError(json, response.status);

        return json;
    }

    function toast(message, type = 'success', timeout = 4800) {
        if (!toastWrap) return;
        const icon = type === 'danger' ? 'bi-exclamation-octagon-fill' : (type === 'info' ? 'bi-info-circle-fill' : 'bi-check-circle-fill');
        const el = document.createElement('div');
        el.className = 'app-toast' + (type === 'danger' ? ' danger' : (type === 'info' ? ' info' : ''));
        el.setAttribute('role', 'status');
        el.innerHTML = `<i class="bi ${icon}" style="font-size:1.05rem;line-height:1.2;"></i><div class="flex-grow-1">${esc(message)}</div>
            <button type="button" class="btn-close btn-close-white btn-sm" aria-label="Tutup" style="font-size:.6rem;"></button>`;
        const remove = () => {
            el.classList.add('toast-out');
            setTimeout(() => el.remove(), 260);
        };
        $('button', el).addEventListener('click', remove);
        toastWrap.appendChild(el);
        setTimeout(remove, timeout);
    }

    function handleError(error) {
        if (error instanceof ApiError && error.status === 401) return;
        if (error instanceof ApiError && error.status === 403) {
            toast(error.message || 'Anda tidak memiliki izin untuk aksi ini.', 'danger');
            return;
        }
        toast(error.message || 'Terjadi kesalahan tak terduga.', 'danger');
    }

    /* ---------------------------------------------------------------------
     | Modal & dialog helpers
     |--------------------------------------------------------------------- */
    function openModal({ title, body, footer = '', size = 'modal-lg', onMount }) {
        const wrap = document.createElement('div');
        wrap.innerHTML = `<div class="modal fade" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog ${size} modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">${title}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">${body}</div>
                    ${footer ? `<div class="modal-footer">${footer}</div>` : ''}
                </div>
            </div>
        </div>`;
        const modalEl = wrap.firstElementChild;
        modalRoot.appendChild(modalEl);
        const modal = new bootstrap.Modal(modalEl);
        modalEl.addEventListener('hidden.bs.modal', () => {
            modal.dispose();
            modalEl.remove();
        });
        modal.show();
        if (onMount) onMount(modalEl, modal);
        return { el: modalEl, modal };
    }

    function confirmModal({ title, message, confirmLabel = 'Ya, lanjutkan', tone = 'ink', onConfirm }) {
        return openModal({
            title,
            size: 'modal-md',
            body: `<div class="d-flex gap-3 align-items-start">
                    <span class="kpi-icon" style="background:${tone === 'coral' ? 'var(--coral)' : 'var(--gold)'};flex-shrink:0;"><i class="bi bi-exclamation-triangle-fill"></i></span>
                    <div class="text-muted-ink" style="color:var(--ink);">${message}</div>
                </div>`,
            footer: `<button type="button" class="btn btn-paper" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-${tone}" data-confirm>${esc(confirmLabel)}</button>`,
            onMount(el, modal) {
                const btn = $('[data-confirm]', el);
                btn.addEventListener('click', async () => {
                    const original = btn.innerHTML;
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Memproses…';
                    try {
                        await onConfirm();
                        modal.hide();
                    } catch (error) {
                        handleError(error);
                        btn.disabled = false;
                        btn.innerHTML = original;
                    }
                });
            },
        });
    }

    function showResultModal({ title, tone = 'lime', message, details = [], onClose }) {
        const rows = details.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${v}</dd>`).join('');
        const color = tone === 'coral' ? 'var(--coral)' : (tone === 'gold' ? 'var(--gold)' : 'var(--lime)');
        openModal({
            title,
            size: 'modal-md',
            body: `<div class="callout mb-3" style="background:${color};"><strong>${esc(message)}</strong></div>
                ${rows ? `<dl class="info-list">${rows}</dl>` : ''}`,
            footer: '<button type="button" class="btn btn-ink" data-bs-dismiss="modal">Tutup</button>',
            onMount(el, modal) {
                el.addEventListener('hidden.bs.modal', () => { if (onClose) onClose(); });
            },
        });
    }

    function showFormErrors(form, error) {
        $$('.is-invalid', form).forEach((input) => input.classList.remove('is-invalid'));
        $$('.invalid-feedback.js-error', form).forEach((node) => node.remove());
        $$('.js-form-alert', form).forEach((node) => node.remove());

        const alertBox = document.createElement('div');
        alertBox.className = 'callout js-form-alert mb-3';
        alertBox.style.background = '#ffe0d8';

        if (error && error.errors && typeof error.errors === 'object') {
            const keys = Object.keys(error.errors);
            keys.forEach((key) => {
                const field = form.querySelector(`[name="${CSS.escape(key)}"]`) || form.querySelector(`[name="${CSS.escape(key.split('.')[0])}"]`);
                const messages = error.errors[key];
                if (field) {
                    field.classList.add('is-invalid');
                    const feedback = document.createElement('div');
                    feedback.className = 'invalid-feedback js-error d-block';
                    feedback.textContent = messages[0];
                    const groupAnchor = field.closest('.input-group') || field;
                    groupAnchor.insertAdjacentElement('afterend', feedback);
                }
            });
            alertBox.innerHTML = `<strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Periksa kembali isian Anda.</strong>
                <ul class="mb-0 ps-3 mt-1 small">${keys.map((k) => `<li>${esc(error.errors[k][0])}</li>`).join('')}</ul>`;
        } else {
            alertBox.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i> ${esc(error && error.message ? error.message : 'Terjadi kesalahan.')}`;
        }

        form.prepend(alertBox);
        const firstInvalid = $('.is-invalid', form);
        if (firstInvalid) firstInvalid.focus();
    }

    async function copyText(text) {
        try {
            await navigator.clipboard.writeText(text);
            toast('Disalin ke papan klip.');
        } catch (error) {
            toast('Gagal menyalin otomatis. Salin secara manual.', 'info');
        }
    }

    /* ---------------------------------------------------------------------
     | Shared render helpers
     |--------------------------------------------------------------------- */
    const TONES = {
        reservation: { PENDING: 'warning', CONFIRMED: 'success', CHECKED_IN: 'info', CHECKED_OUT: 'neutral', CANCELLED: 'danger', EXPIRED: 'muted' },
        invoice: { UNPAID: 'warning', PAID: 'success', FAILED: 'danger', EXPIRED: 'muted', CANCELLED: 'neutral' },
        payment: { PENDING: 'info', PAID: 'success', FAILED: 'danger' },
        room: { AVAILABLE: 'success', MAINTENANCE: 'warning', INACTIVE: 'muted' },
    };

    const toneOf = (kind, value) => (TONES[kind] && TONES[kind][value]) || 'neutral';

    const badge = (status, label, kind) => `<span class="status-badge tone-${toneOf(kind, status)}">${esc(label || status)}</span>`;

    const options = (list, selected, placeholder) => {
        let html = placeholder !== undefined ? `<option value="">${esc(placeholder)}</option>` : '';
        (list || []).forEach((item) => {
            const value = item.value;
            html += `<option value="${esc(value)}" ${String(selected || '') === String(value) ? 'selected' : ''}>${esc(item.label)}</option>`;
        });
        return html;
    };

    function skeletonPage() {
        return `<div class="page-head"><div><div class="skeleton mb-2" style="width:220px;height:30px;"></div><div class="skeleton" style="width:340px;height:14px;"></div></div></div>
            <div class="kpi-grid">${'<div class="kpi-card"><div class="skeleton" style="height:80px;"></div></div>'.repeat(4)}</div>
            <div class="panel"><div class="skeleton" style="height:240px;"></div></div>`;
    }

    function pageHead(title, subtitle, actions = '') {
        return `<div class="page-head fade-in">
            <div><h1>${title}</h1><p>${subtitle}</p></div>
            ${actions ? `<div class="page-actions">${actions}</div>` : ''}
        </div>`;
    }

    function emptyState(colspan, icon, title, text) {
        return `<tr><td colspan="${colspan}"><div class="empty-state">
            <span class="icon"><i class="bi ${icon}"></i></span><h4>${esc(title)}</h4><p>${esc(text)}</p>
        </div></td></tr>`;
    }

    function emptyBox(icon, title, text) {
        return `<div class="empty-state"><span class="icon"><i class="bi ${icon}"></i></span><h4>${esc(title)}</h4><p>${esc(text)}</p></div>`;
    }

    function pagination(meta, path, query) {
        if (!meta || !meta.last_page || meta.last_page <= 1) return '';
        const buildHref = (page) => {
            const params = new URLSearchParams(query.toString());
            if (page <= 1) params.delete('page'); else params.set('page', page);
            const qs = params.toString();
            return `#${path}${qs ? '?' + qs : ''}`;
        };
        const cur = meta.current_page;
        const last = meta.last_page;
        const pages = [];
        for (let p = 1; p <= last; p++) {
            if (p === 1 || p === last || Math.abs(p - cur) <= 1) pages.push(p);
            else if (pages[pages.length - 1] !== '…') pages.push('…');
        }
        const numbers = pages.map((p) => p === '…'
            ? '<li class="page-item disabled"><span class="page-link">…</span></li>'
            : `<li class="page-item ${p === cur ? 'active' : ''}"><a class="page-link" href="${buildHref(p)}">${p}</a></li>`).join('');
        return `<nav class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3" aria-label="Navigasi halaman">
            <div class="small text-muted-ink">Menampilkan <strong>${meta.from ?? 0}–${meta.to ?? 0}</strong> dari <strong>${meta.total ?? 0}</strong> data</div>
            <ul class="pagination">
                <li class="page-item ${cur <= 1 ? 'disabled' : ''}"><a class="page-link" href="${buildHref(Math.max(1, cur - 1))}">‹</a></li>
                ${numbers}
                <li class="page-item ${cur >= last ? 'disabled' : ''}"><a class="page-link" href="${buildHref(Math.min(last, cur + 1))}">›</a></li>
            </ul>
        </nav>`;
    }

    function applyFilters(form, path) {
        const params = new URLSearchParams();
        Array.from(form.elements).forEach((field) => {
            if (!field.name) return;
            const value = String(field.value || '').trim();
            if (value !== '') params.set(field.name, value);
        });
        const qs = params.toString();
        const target = `#${path}${qs ? '?' + qs : ''}`;
        if (window.location.hash === target) router(); else window.location.hash = target;
    }

    function bindFilters(form, path) {
        if (!form) return;
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            applyFilters(form, path);
        });
        $$('select', form).forEach((select) => select.addEventListener('change', () => applyFilters(form, path)));
        let timer = null;
        $$('input[type="search"]', form).forEach((input) => {
            input.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(() => applyFilters(form, path), 450);
            });
        });
    }

    function queryWithout(query, ...keys) {
        const params = new URLSearchParams(query.toString());
        keys.forEach((key) => params.delete(key));
        return params.toString();
    }

    function buildHash(path, params) {
        const qs = params.toString();
        return `#${path}${qs ? '?' + qs : ''}`;
    }

    function reloadCurrent() {
        router();
    }

    /* ---------------------------------------------------------------------
     | Shared dialogs: reservation, payment, gateway simulation, credentials
     |--------------------------------------------------------------------- */
    async function openReservationModal({ roomId = null, reservation = null } = {}) {
        let rooms = [];
        try {
            const roomsRes = await api('/rooms?per_page=100&sort=number');
            rooms = roomsRes.data || [];
        } catch (error) {
            handleError(error);
            return;
        }

        const isEdit = reservation !== null;
        const isStaff = !!PERM.is_staff;
        const preselectedRoom = roomId || (reservation ? reservation.room_id : '');
        const today = todayISO();
        const defaultIn = reservation ? reservation.check_in : today;
        const defaultOut = reservation ? reservation.check_out : addDaysISO(today, 1);

        const roomOptions = rooms.map((room) => {
            const unavailable = room.status !== 'AVAILABLE';
            const selected = String(preselectedRoom) === String(room.id);
            return `<option value="${room.id}" ${selected ? 'selected' : ''} ${unavailable && !selected ? 'disabled' : ''}>
                ${esc(room.name)} · ${esc(room.type_label)} · ${fmtMoney(room.rate_per_night)}/malam${unavailable ? ' (' + esc(room.status_label) + ')' : ''}
            </option>`;
        }).join('');

        const body = `<form id="reservationForm" novalidate>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label" for="res_room">Kamar</label>
                    <select class="form-select" id="res_room" name="room_id" required>
                        <option value="">— Pilih kamar —</option>
                        ${roomOptions}
                    </select>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="res_check_in">Tanggal check-in</label>
                    <input type="date" class="form-control" id="res_check_in" name="check_in" value="${esc(defaultIn)}" ${!isEdit ? `min="${today}"` : ''} required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="res_check_out">Tanggal check-out</label>
                    <input type="date" class="form-control" id="res_check_out" name="check_out" value="${esc(defaultOut)}" ${!isEdit ? `min="${addDaysISO(defaultIn, 1)}` : ''} required>
                </div>
                <div class="col-sm-4">
                    <label class="form-label" for="res_guests">Jumlah tamu</label>
                    <input type="number" class="form-control" id="res_guests" name="guests" min="1" max="10" value="${esc(reservation?.guests ?? 1)}">
                </div>
                ${isStaff ? `
                <div class="col-sm-8">
                    <label class="form-label" for="res_guest_name">Nama tamu ${isEdit ? '' : '<span class="text-muted-ink fw-normal">(wajib untuk staf)</span>'}</label>
                    <input type="text" class="form-control" id="res_guest_name" name="guest_name" value="${esc(reservation?.guest_name || '')}" maxlength="120" ${isEdit ? '' : 'required'}>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="res_guest_email">Email tamu</label>
                    <input type="email" class="form-control" id="res_guest_email" name="guest_email" value="${esc(reservation?.guest_email || '')}" maxlength="160">
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="res_guest_phone">Telepon tamu</label>
                    <input type="text" class="form-control" id="res_guest_phone" name="guest_phone" value="${esc(reservation?.guest_phone || '')}" maxlength="30">
                </div>` : ''}
                <div class="col-12">
                    <label class="form-label" for="res_notes">Catatan</label>
                    <textarea class="form-control" id="res_notes" name="notes" rows="2" maxlength="1000" placeholder="Permintaan khusus, estimasi kedatangan, dsb.">${esc(reservation?.notes || '')}</textarea>
                </div>
                <div class="col-12">
                    <div class="callout lime d-flex flex-wrap justify-content-between align-items-center gap-2" id="resPricePreview"></div>
                    <div class="form-text mt-2"><i class="bi bi-shield-check"></i> Total akhir selalu dihitung ulang oleh server; harga di atas hanya pratinjau.</div>
                </div>
            </div>
        </form>`;

        const footer = `<button type="button" class="btn btn-paper" data-bs-dismiss="modal">Batal</button>
            <button type="submit" form="reservationForm" class="btn btn-ink" id="resSubmit">
                <i class="bi bi-calendar2-plus"></i> ${isEdit ? 'Simpan Perubahan' : 'Buat Reservasi'}
            </button>`;

        openModal({
            title: isEdit ? `Ubah Reservasi <span class="mono">${esc(reservation.code)}</span>` : 'Buat Reservasi Baru',
            body,
            footer,
            size: 'modal-lg',
            onMount(el, modal) {
                const form = $('#reservationForm', el);
                const roomSelect = $('#res_room', el);
                const checkIn = $('#res_check_in', el);
                const checkOut = $('#res_check_out', el);
                const preview = $('#resPricePreview', el);
                const submitBtn = $('#resSubmit', el);

                const updatePreview = () => {
                    const room = rooms.find((r) => String(r.id) === String(roomSelect.value));
                    const nights = diffNights(checkIn.value, checkOut.value);
                    if (!room) { preview.innerHTML = '<span><i class="bi bi-info-circle"></i> Pilih kamar untuk melihat estimasi total.</span>'; return; }
                    if (nights <= 0) { preview.innerHTML = '<span><i class="bi bi-exclamation-triangle"></i> Tanggal check-out harus setelah check-in.</span>'; return; }
                    preview.innerHTML = `<span><strong>${nights} malam</strong> × ${fmtMoney(room.rate_per_night)}</span>
                        <span class="money money-md">= ${fmtMoney(nights * room.rate_per_night)}</span>`;
                };

                checkIn.addEventListener('change', () => {
                    if (checkOut.value && checkOut.value <= checkIn.value) checkOut.value = addDaysISO(checkIn.value, 1);
                    if (!isEdit) checkOut.min = addDaysISO(checkIn.value, 1);
                    updatePreview();
                });
                checkOut.addEventListener('change', updatePreview);
                roomSelect.addEventListener('change', updatePreview);
                updatePreview();

                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const payload = {
                        room_id: Number(roomSelect.value),
                        check_in: checkIn.value,
                        check_out: checkOut.value,
                        guests: Number($('#res_guests', el).value || 1),
                        notes: $('#res_notes', el).value.trim() || null,
                    };
                    if (!payload.room_id) { showFormErrors(form, new ApiError({ message: 'Pilih kamar terlebih dahulu.' }, 422)); return; }
                    if (isStaff) {
                        payload.guest_name = $('#res_guest_name', el).value.trim();
                        payload.guest_email = $('#res_guest_email', el).value.trim() || null;
                        payload.guest_phone = $('#res_guest_phone', el).value.trim() || null;
                    }
                    if (isEdit) payload.version = reservation.version;

                    const original = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Menyimpan…';
                    try {
                        const response = isEdit
                            ? await api(`/reservations/${encodeURIComponent(reservation.code)}`, { method: 'PUT', body: payload })
                            : await api('/reservations', { method: 'POST', body: payload });
                        modal.hide();
                        toast(response.message);
                        const code = response.data.code;
                        if (isEdit) reloadCurrent(); else window.location.hash = `#/reservations/${encodeURIComponent(code)}`;
                    } catch (error) {
                        showFormErrors(form, error);
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = original;
                    }
                });
            },
        });
    }

    function openPaymentModal(invoice, { onDone } = {}) {
        const payable = ['UNPAID', 'FAILED'].includes(invoice.status);
        const outstanding = Number(invoice.outstanding_amount || 0);
        const idempotencyKey = uuid();

        const body = `<form id="paymentForm" novalidate>
            <div class="callout mb-3 d-flex flex-wrap justify-content-between gap-2">
                <span>Tagihan <strong class="mono">${esc(invoice.number)}</strong> · ${esc(invoice.guest_name)}</span>
                <span>Sisa tagihan: <strong class="money">${fmtMoney(outstanding)}</strong></span>
            </div>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label" for="pay_amount">Nominal pembayaran (IDR)</label>
                    <input type="number" class="form-control" id="pay_amount" name="amount" min="1" step="1" value="${outstanding}" required>
                    <div class="form-text">Nominal wajib <strong>tepat sama</strong> dengan sisa tagihan. Kurang/lebih akan ditolak server.</div>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="pay_method">Metode pembayaran</label>
                    <select class="form-select" id="pay_method" name="method" required>${options(META.payment_methods, 'VIRTUAL_ACCOUNT')}</select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="pay_reference">Referensi <span class="text-muted-ink fw-normal">(opsional)</span></label>
                    <input type="text" class="form-control" id="pay_reference" name="reference" maxlength="120" placeholder="mis. VA-123456789">
                </div>
                <div class="col-12">
                    <div class="form-text"><i class="bi bi-lightning-charge"></i> Permintaan ini membawa <code>Idempotency-Key: ${esc(idempotencyKey.slice(0, 8))}…</code> sehingga klik ganda tidak membuat transaksi ganda.</div>
                </div>
            </div>
        </form>`;

        openModal({
            title: 'Buat Transaksi Pembayaran',
            body,
            size: 'modal-lg',
            footer: `<button type="button" class="btn btn-paper" data-bs-dismiss="modal">Batal</button>
                <button type="submit" form="paymentForm" class="btn btn-lime" id="paySubmit"><i class="bi bi-credit-card-2-front"></i> Buat Pembayaran</button>`,
            onMount(el, modal) {
                const form = $('#paymentForm', el);
                const submitBtn = $('#paySubmit', el);
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const original = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Memproses…';
                    try {
                        const response = await api(`/invoices/${invoice.id}/payments`, {
                            method: 'POST',
                            headers: { 'Idempotency-Key': idempotencyKey },
                            body: {
                                amount: Number($('#pay_amount', el).value),
                                method: $('#pay_method', el).value,
                                reference: $('#pay_reference', el).value.trim() || null,
                            },
                        });
                        modal.hide();
                        toast(response.message);
                        if (onDone) onDone(response); else reloadCurrent();
                    } catch (error) {
                        showFormErrors(form, error);
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = original;
                    }
                });
            },
        });
    }

    function openSimulateModal(payment, outcome) {
        const isSuccess = outcome === 'success';
        const body = `<form id="simulateForm" novalidate>
            <div class="callout mb-3 ${isSuccess ? 'lime' : 'coral'}">
                <strong>${isSuccess ? 'Simulasi gateway berhasil' : 'Simulasi gateway gagal'}</strong><br>
                <span class="small">Sistem akan mengirim callback bertanda tangan HMAC ke <code>PUT /api/v1/payments/${esc(payment.number)}/status</code> dengan status <strong>${isSuccess ? 'PAID' : 'FAILED'}</strong> dan nominal ${fmtMoney(payment.amount)}.</span>
            </div>
            ${!isSuccess ? `<div class="mb-3">
                <label class="form-label" for="sim_reason">Alasan kegagalan</label>
                <select class="form-select" id="sim_reason" name="reason">
                    <option value="INSUFFICIENT_FUNDS">INSUFFICIENT_FUNDS — dana tidak cukup</option>
                    <option value="CARD_DECLINED">CARD_DECLINED — kartu ditolak</option>
                    <option value="EXPIRED_CHANNEL">EXPIRED_CHANNEL — kanal kedaluwarsa</option>
                    <option value="TIMEOUT">TIMEOUT — gateway timeout</option>
                </select>
            </div>` : ''}
            <div class="form-text">${isSuccess ? 'Jika berhasil, tagihan menjadi LUNAS dan reservasi PENDING otomatis dikonfirmasi.' : 'Jika gagal, tagihan tetap dapat dibayar ulang dengan transaksi baru.'}</div>
        </form>`;
        openModal({
            title: isSuccess ? 'Simulasi Gateway: Sukses' : 'Simulasi Gateway: Gagal',
            body,
            size: 'modal-md',
            footer: `<button type="button" class="btn btn-paper" data-bs-dismiss="modal">Batal</button>
                <button type="submit" form="simulateForm" class="btn ${isSuccess ? 'btn-lime' : 'btn-coral'}" id="simSubmit">
                    <i class="bi bi-send-check"></i> Kirim Callback ${isSuccess ? 'PAID' : 'FAILED'}
                </button>`,
            onMount(el, modal) {
                const form = $('#simulateForm', el);
                const submitBtn = $('#simSubmit', el);
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const original = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Memproses callback…';
                    try {
                        const payload = { outcome };
                        if (!isSuccess) payload.reason = $('#sim_reason', el).value;
                        const response = await api(`/payments/${payment.id}/simulate`, { method: 'POST', body: payload });
                        modal.hide();
                        toast(response.message, isSuccess ? 'success' : 'info');
                        reloadCurrent();
                    } catch (error) {
                        showFormErrors(form, error);
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = original;
                    }
                });
            },
        });
    }

    function openSandboxModal(payment) {
        const body = `<form id="sandboxForm" novalidate>
            <div class="callout mb-3">
                <span class="small"><i class="bi bi-bug"></i> Mode demo: kirim callback langsung ke gateway sandbox untuk menguji <strong>signature invalid</strong>, <strong>nominal salah</strong>, atau <strong>replay event</strong>. Callback valid untuk pembayaran <strong>PENDING</strong> diproses seperti gateway sungguhan.</span>
            </div>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label" for="sb_status">Status callback</label>
                    <select class="form-select" id="sb_status" name="status">
                        <option value="PAID">PAID — berhasil</option>
                        <option value="FAILED">FAILED — gagal</option>
                    </select>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="sb_amount">Nominal (amount)</label>
                    <input type="number" class="form-control" id="sb_amount" name="amount" value="${payment.amount}" min="1" step="1">
                    <div class="form-text">Ubah untuk menguji <code>CALLBACK_AMOUNT_MISMATCH</code>.</div>
                </div>
                <div class="col-12" id="sb_reason_wrap" style="display:none;">
                    <label class="form-label" for="sb_reason">Alasan kegagalan</label>
                    <input type="text" class="form-control" id="sb_reason" name="reason" value="INSUFFICIENT_FUNDS" maxlength="255">
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="sb_valid_sig" name="valid_signature" checked>
                        <label class="form-check-label small fw-semibold" for="sb_valid_sig">Kirim dengan tanda tangan HMAC valid (hapus centang untuk menguji penolakan signature)</label>
                    </div>
                </div>
            </div>
        </form>`;
        openModal({
            title: 'Uji Callback Sandbox',
            body,
            size: 'modal-lg',
            footer: `<button type="button" class="btn btn-paper" data-bs-dismiss="modal">Batal</button>
                <button type="submit" form="sandboxForm" class="btn btn-ink" id="sbSubmit"><i class="bi bi-send"></i> Kirim Callback Sandbox</button>`,
            onMount(el, modal) {
                const form = $('#sandboxForm', el);
                const submitBtn = $('#sbSubmit', el);
                const statusSelect = $('#sb_status', el);
                const reasonWrap = $('#sb_reason_wrap', el);
                statusSelect.addEventListener('change', () => { reasonWrap.style.display = statusSelect.value === 'FAILED' ? '' : 'none'; });
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const original = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Mengirim…';
                    try {
                        const payload = {
                            status: statusSelect.value,
                            valid_signature: $('#sb_valid_sig', el).checked,
                            amount: Number($('#sb_amount', el).value) || null,
                        };
                        if (statusSelect.value === 'FAILED') payload.reason = $('#sb_reason', el).value.trim() || null;
                        const response = await api(`/payments/${payment.id}/callback-sandbox`, { method: 'POST', body: payload });
                        const sb = response.data.sandbox || {};
                        modal.hide();
                        const details = [
                            ['HTTP status', `<strong class="mono">${esc(sb.http_status ?? '—')}</strong>`],
                            ['Error code', `<code>${esc(sb.error || '—')}</code>`],
                            ['Status pembayaran', esc(sb.payment_status || '—')],
                            ['Status tagihan', esc(sb.invoice_status || '—')],
                            ['Status reservasi', esc(sb.reservation_status || '—')],
                            ['Integration log', sb.integration_log_id ? `#${esc(sb.integration_log_id)}` : '—'],
                        ];
                        if (sb.context) details.push(['Konteks', `<code>${esc(JSON.stringify(sb.context))}</code>`]);
                        showResultModal({
                            title: sb.http_status === 200 ? 'Callback Sandbox Diproses' : 'Callback Sandbox Ditolak',
                            tone: sb.http_status === 200 ? 'lime' : 'coral',
                            message: sb.message || response.message,
                            details,
                            onClose: () => reloadCurrent(),
                        });
                    } catch (error) {
                        showFormErrors(form, error);
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = original;
                    }
                });
            },
        });
    }

    function showCredentialsModal(title, data, onClose) {
        const client = data.client || {};
        const secretBlock = data.signing_secret
            ? `<div class="mb-3">
                    <div class="form-label">Signing secret (HMAC)</div>
                    <div class="d-flex gap-2 align-items-stretch">
                        <code class="json-block flex-grow-1" id="credSecret" style="max-height:none;padding:.6rem .7rem;">${esc(data.signing_secret)}</code>
                        <button type="button" class="btn btn-lime btn-sm align-self-center" data-copy="${esc(data.signing_secret)}"><i class="bi bi-clipboard"></i></button>
                    </div>
                </div>`
            : `<div class="callout mb-3 small">Klien ini tidak memiliki signing secret (tidak membutuhkan callback bertanda tangan).</div>`;

        openModal({
            title,
            size: 'modal-lg',
            body: `<div class="callout gold mb-3"><strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Simpan sekarang!</strong> API key dan signing secret hanya ditampilkan satu kali. Server menyimpan API key dalam bentuk hash dan tidak bisa menampilkannya lagi.</div>
                <div class="mb-3 small text-muted-ink">Klien <strong style="color:var(--ink);">${esc(client.name || '')}</strong> (<code>${esc(client.client_id || '')}</code>) · scopes: ${(client.scopes || []).map((s) => `<code>${esc(s)}</code>`).join(' ')}</div>
                <div class="mb-3">
                    <div class="form-label">API key (header <code>X-API-Key</code>, bersama <code>X-Client-Id</code>)</div>
                    <div class="d-flex gap-2 align-items-stretch">
                        <code class="json-block flex-grow-1" style="max-height:none;padding:.6rem .7rem;">${esc(data.api_key || '')}</code>
                        <button type="button" class="btn btn-lime btn-sm align-self-center" data-copy="${esc(data.api_key || '')}"><i class="bi bi-clipboard"></i></button>
                    </div>
                </div>
                ${secretBlock}`,
            footer: '<button type="button" class="btn btn-ink" data-bs-dismiss="modal">Saya sudah menyimpannya</button>',
            onMount(el, modal) {
                $$('[data-copy]', el).forEach((btn) => btn.addEventListener('click', () => copyText(btn.dataset.copy)));
                el.addEventListener('hidden.bs.modal', () => { if (onClose) onClose(); });
            },
        });
    }

    function lockHtml(message) {
        return `<div class="role-lock fade-in">
            <span class="lock-icon"><i class="bi bi-shield-lock-fill"></i></span>
            <h2 class="mb-2" style="font-size:1.5rem;">Akses terbatas</h2>
            <p class="text-muted-ink mb-3">${esc(message || 'Peran Anda tidak memiliki izin untuk membuka halaman ini.')}</p>
            <div class="chip chip-paper mb-3"><i class="bi bi-person-badge"></i> Peran Anda: ${esc(USER.role_label)}</div>
            <div><a href="#/" class="btn btn-ink"><i class="bi bi-arrow-left"></i> Kembali ke Dashboard</a></div>
        </div>`;
    }

    /* ---------------------------------------------------------------------
     | View: Dashboard
     |--------------------------------------------------------------------- */
    const TONE_COLORS = { success: 'var(--lime)', warning: 'var(--gold)', info: 'var(--blue)', danger: 'var(--coral)', muted: '#d8cfc0', neutral: '#aeb6c2' };

    function revenueChart(points) {
        const w = 640, h = 250, padL = 20, padR = 20, padT = 30, padB = 44;
        const max = Math.max(1, ...points.map((p) => Number(p.total || 0)));
        const innerW = w - padL - padR;
        const innerH = h - padT - padB;
        const gap = 18;
        const barW = Math.min(72, (innerW - gap * Math.max(0, points.length - 1)) / Math.max(1, points.length));
        const colors = ['#2F5BFF', '#2F5BFF', '#00BFA6', '#00BFA6', '#FFC53D', '#C9F25B'];
        const totalW = points.length * barW + Math.max(0, points.length - 1) * gap;
        const startX = padL + (innerW - totalW) / 2;
        let html = `<svg viewBox="0 0 ${w} ${h}" class="chart-svg" role="img" aria-label="Grafik pendapatan enam bulan terakhir">`;
        for (let i = 0; i <= 3; i++) {
            const y = padT + innerH - (innerH * i / 3);
            html += `<line x1="${padL}" y1="${y}" x2="${w - padR}" y2="${y}" stroke="rgba(14,17,22,.12)" stroke-width="1.5" stroke-dasharray="4 6"/>`;
            html += `<text x="${padL}" y="${y - 6}" font-size="10" font-weight="600" fill="#5B6470">${i === 0 ? '0' : shortMoney(max * i / 3)}</text>`;
        }
        points.forEach((point, index) => {
            const total = Number(point.total || 0);
            const barH = Math.max(total > 0 ? 8 : 2, innerH * (total / max));
            const x = startX + index * (barW + gap);
            const y = padT + innerH - barH;
            html += `<g><rect x="${x}" y="${y}" width="${barW}" height="${barH}" rx="6" fill="${colors[index % colors.length]}" stroke="#0E1116" stroke-width="2.5"/>`;
            if (total > 0) html += `<text x="${x + barW / 2}" y="${y - 8}" text-anchor="middle" font-size="10.5" font-weight="700" fill="#0E1116">${shortMoney(total)}</text>`;
            html += `<text x="${x + barW / 2}" y="${h - 14}" text-anchor="middle" font-size="11" font-weight="700" fill="#5B6470">${esc(point.label)}</text></g>`;
        });
        html += '</svg>';
        return html;
    }

    function statusBreakdown(counts, optionList, kind) {
        return (optionList || []).map((opt) => {
            const count = Number(counts[opt.value] || 0);
            const total = Math.max(1, Object.values(counts || {}).reduce((sum, n) => sum + Number(n || 0), 0));
            const pct = Math.round((count / total) * 100);
            const color = TONE_COLORS[toneOf(kind, opt.value)] || 'var(--lime)';
            return `<div class="mb-2">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="status-badge tone-${toneOf(kind, opt.value)}">${esc(opt.label)}</span>
                    <span class="small fw-bold">${count} <span class="text-muted-ink fw-normal">· ${pct}%</span></span>
                </div>
                <div class="progress-thin"><div class="bar" style="width:${pct}%;background:${color};"></div></div>
            </div>`;
        }).join('');
    }

    async function renderDashboard(el) {
        const response = await api('/dashboard/summary');
        const d = response.data;
        const m = d.metrics;

        const kpis = [
            { label: 'Pendapatan Terkumpul', value: fmtMoney(m.revenue_collected), note: `Total ditagihkan ${fmtMoney(m.billed_amount)}`, icon: 'bi-cash-stack', color: 'var(--lime)' },
            { label: 'Piutang Berjalan', value: fmtMoney(m.outstanding_amount), note: `${d.invoices_by_status.UNPAID || 0} tagihan belum dibayar · ${d.invoices_by_status.FAILED || 0} gagal`, icon: 'bi-hourglass-split', color: 'var(--gold)' },
            { label: 'Reservasi Aktif', value: String(m.reservations_active), note: `Dari total ${m.reservations_total} reservasi`, icon: 'bi-calendar2-check', color: 'var(--blue)' },
            { label: 'Keberhasilan Pembayaran', value: `${m.payment_success_rate}%`, note: `${d.payments_by_status.PAID || 0} berhasil · ${d.payments_by_status.FAILED || 0} gagal · ${d.payments_by_status.PENDING || 0} menunggu`, icon: 'bi-credit-card-2-front', color: 'var(--coral)' },
        ];

        const recentReservationRows = (d.recent_reservations || []).length
            ? d.recent_reservations.map((r) => `<tr class="clickable" data-href="#/reservations/${encodeURIComponent(r.code)}" tabindex="0">
                    <td><div class="cell-main mono">${esc(r.code)}</div><div class="cell-sub">${esc(r.guest_name)}</div></td>
                    <td><div class="fw-semibold small">${esc(r.room?.name || '—')}</div><div class="cell-sub">${esc(r.room?.number || '')}</div></td>
                    <td><div class="small fw-semibold">${dateOnly(r.check_in)}</div><div class="cell-sub">${r.nights} malam</div></td>
                    <td class="text-end"><div class="money">${fmtMoney(r.total_amount)}</div></td>
                    <td>${badge(r.status, r.status_label, 'reservation')}</td>
                </tr>`).join('')
            : emptyState(5, 'bi-calendar2-x', 'Belum ada reservasi', 'Reservasi yang dibuat akan muncul di sini.');

        const recentPaymentRows = (d.recent_payments || []).length
            ? d.recent_payments.map((p) => `<a href="#/payments/${p.id}" class="list-row text-decoration-none text-reset">
                    <span class="lr-icon" style="background:${p.status === 'PAID' ? 'var(--lime)' : (p.status === 'FAILED' ? 'var(--coral)' : 'var(--gold)')};"><i class="bi ${p.status === 'PAID' ? 'bi-check2' : (p.status === 'FAILED' ? 'bi-x-lg' : 'bi-hourglass')}"></i></span>
                    <div class="flex-grow-1 overflow-hidden">
                        <div class="fw-bold small text-truncate">${esc(p.invoice?.guest_name || 'Tagihan')} <span class="mono text-muted-ink">· ${esc(p.method_label)}</span></div>
                        <div class="cell-sub text-truncate">${esc(p.number)} · ${esc(p.invoice_number || '')} · ${dateTime(p.paid_at || p.failed_at || p.created_at)}</div>
                    </div>
                    <div class="text-end"><div class="money small">${fmtMoney(p.amount)}</div><div class="mt-1">${badge(p.status, p.status_label, 'payment')}</div></div>
                </a>`).join('')
            : emptyBox('bi-credit-card', 'Belum ada transaksi', 'Transaksi pembayaran akan tercatat di sini.');

        const upcoming = (d.upcoming_stays || []).length
            ? `<div class="row g-3">${d.upcoming_stays.map((r) => `<div class="col-md-6 col-xl-3">
                    <a href="#/reservations/${encodeURIComponent(r.code)}" class="surface-soft d-block p-3 h-100 text-decoration-none text-reset hover-lift">
                        <div class="d-flex justify-content-between align-items-start mb-2"><span class="chip chip-ink">${dateOnly(r.check_in)}</span>${badge(r.status, r.status_label, 'reservation')}</div>
                        <div class="font-display fw-bold" style="font-size:1.02rem;">${esc(r.guest_name)}</div>
                        <div class="small text-muted-ink mt-1"><i class="bi bi-door-open"></i> ${esc(r.room?.name || '—')} · ${r.nights} malam</div>
                    </a>
                </div>`).join('')}</div>`
            : emptyBox('bi-suitcase', 'Tidak ada kedatangan terdekat', 'Reservasi terkonfirmasi dengan check-in dalam waktu dekat akan tampil di sini.');

        el.innerHTML = `
            ${pageHead(
                `Halo, ${esc(USER.name.split(' ')[0])} <span class="text-muted-ink" style="font-weight:500;">· ringkasan operasional</span>`,
                `Masuk sebagai <strong>${esc(USER.role_label)}</strong>. ${PERM.is_staff ? 'Anda melihat data operasional sesuai peran Anda.' : 'Anda melihat reservasi dan tagihan milik Anda sendiri.'}`,
                `<button type="button" class="btn btn-paper btn-sm" id="dashRefresh"><i class="bi bi-arrow-clockwise"></i> Segarkan</button>
                 <button type="button" class="btn btn-lime btn-sm" id="dashNewReservation"><i class="bi bi-calendar2-plus"></i> Reservasi Baru</button>`
            )}
            <div class="kpi-grid fade-in">
                ${kpis.map((kpi) => `<div class="kpi-card">
                    <div class="kpi-top"><span class="kpi-label">${esc(kpi.label)}</span><span class="kpi-icon" style="background:${kpi.color}"><i class="bi ${kpi.icon}"></i></span></div>
                    <div class="kpi-value">${kpi.value}</div>
                    <div class="kpi-note">${esc(kpi.note)}</div>
                </div>`).join('')}
            </div>

            <div class="row g-4 mb-4">
                <div class="col-xl-7">
                    <div class="panel h-100 fade-in">
                        <div class="panel-head">
                            <div><h2 class="panel-title">Pendapatan 6 Bulan Terakhir</h2><p class="panel-sub">Akumulasi transaksi pembayaran berstatus PAID per bulan.</p></div>
                            <span class="chip chip-lime"><i class="bi bi-graph-up-arrow"></i> ${fmtMoney(m.revenue_collected)}</span>
                        </div>
                        ${revenueChart(d.revenue_by_month || [])}
                        <div class="row g-2 mt-2">
                            <div class="col-4"><div class="surface-soft p-2 text-center"><div class="small text-muted-ink">Kamar tersedia</div><div class="money money-md">${d.rooms?.available ?? 0}/${d.rooms?.total ?? 0}</div></div></div>
                            <div class="col-4"><div class="surface-soft p-2 text-center"><div class="small text-muted-ink">Perawatan</div><div class="money money-md">${d.rooms?.maintenance ?? 0}</div></div></div>
                            <div class="col-4"><div class="surface-soft p-2 text-center"><div class="small text-muted-ink">Nonaktif</div><div class="money money-md">${d.rooms?.inactive ?? 0}</div></div></div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-5">
                    <div class="panel h-100 fade-in">
                        <div class="panel-head"><div><h2 class="panel-title">Komposisi Status</h2><p class="panel-sub">Tiga status domain yang terpisah namun direkonsiliasi.</p></div></div>
                        <div class="small fw-800 text-uppercase text-muted-ink mb-2" style="letter-spacing:.08em;">Reservasi</div>
                        ${statusBreakdown(d.reservations_by_status, META.reservation_statuses, 'reservation')}
                        <div class="small fw-800 text-uppercase text-muted-ink mb-2 mt-3" style="letter-spacing:.08em;">Tagihan</div>
                        ${statusBreakdown(d.invoices_by_status, META.invoice_statuses, 'invoice')}
                        <div class="small fw-800 text-uppercase text-muted-ink mb-2 mt-3" style="letter-spacing:.08em;">Pembayaran</div>
                        ${statusBreakdown(d.payments_by_status, META.payment_statuses, 'payment')}
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-xl-7">
                    <div class="panel h-100 fade-in">
                        <div class="panel-head">
                            <div><h2 class="panel-title">Reservasi Terbaru</h2><p class="panel-sub">Lima reservasi terakhir yang dapat Anda lihat.</p></div>
                            <a href="#/reservations" class="btn btn-paper btn-sm">Semua reservasi <i class="bi bi-arrow-right"></i></a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-ink align-middle">
                                <thead><tr><th>Kode / Tamu</th><th>Kamar</th><th>Menginap</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                                <tbody>${recentReservationRows}</tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-xl-5">
                    <div class="panel h-100 fade-in">
                        <div class="panel-head">
                            <div><h2 class="panel-title">Transaksi Terbaru</h2><p class="panel-sub">Aktivitas pembayaran terkini.</p></div>
                            <a href="#/payments" class="btn btn-paper btn-sm">Semua <i class="bi bi-arrow-right"></i></a>
                        </div>
                        ${recentPaymentRows}
                    </div>
                </div>
            </div>

            <div class="panel fade-in">
                <div class="panel-head"><div><h2 class="panel-title">Kedatangan &amp; Menginap Terdekat</h2><p class="panel-sub">Reservasi CONFIRMED atau CHECKED_IN yang perlu perhatian operasional.</p></div></div>
                ${upcoming}
            </div>`;

        $('#dashRefresh', el).addEventListener('click', reloadCurrent);
        $('#dashNewReservation', el).addEventListener('click', () => openReservationModal());

        $$('tr.clickable, [data-href]', el).forEach((row) => {
            row.addEventListener('click', () => { if (row.dataset.href) window.location.hash = row.dataset.href; });
            row.addEventListener('keydown', (event) => {
                if ((event.key === 'Enter' || event.key === ' ') && row.dataset.href) { event.preventDefault(); window.location.hash = row.dataset.href; }
            });
        });
    }

    function bindRowNavigation(root) {
        $$('tr.clickable[data-href]', root).forEach((row) => {
            row.addEventListener('click', (event) => {
                if (event.target.closest('a, button, input, select')) return;
                window.location.hash = row.dataset.href;
            });
            row.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' && event.target === row) window.location.hash = row.dataset.href;
            });
        });
    }

    /* ---------------------------------------------------------------------
     | View: Reservations list
     |--------------------------------------------------------------------- */
    async function renderReservations(el, params, ctx) {
        const query = ctx.query;
        const apiQuery = new URLSearchParams();
        ['status', 'search', 'page'].forEach((key) => { if (query.get(key)) apiQuery.set(key, query.get(key)); });
        apiQuery.set('per_page', '10');

        const response = await api('/reservations?' + apiQuery.toString());
        if (!ctx.isCurrent()) return;
        const rows = response.data || [];

        const body = rows.length ? rows.map((r) => `<tr class="clickable" data-href="#/reservations/${encodeURIComponent(r.code)}" tabindex="0">
                <td><div class="cell-main mono">${esc(r.code)}</div><div class="cell-sub">${esc(r.guest_name)}${r.user_id === USER.id ? ' · <span class="chip chip-lime" style="padding:.05rem .4rem;font-size:.62rem;">Milik Anda</span>' : ''}</div></td>
                <td><div class="fw-semibold small">${esc(r.room?.name || '—')}</div><div class="cell-sub">No. ${esc(r.room?.number || '—')} · ${esc(r.room?.type_label || '')}</div></td>
                <td><div class="small fw-semibold">${dateOnly(r.check_in)} → ${dateOnly(r.check_out)}</div><div class="cell-sub">${r.nights} malam</div></td>
                <td class="text-end"><div class="money">${fmtMoney(r.total_amount)}</div></td>
                <td>${badge(r.status, r.status_label, 'reservation')}</td>
                <td>${r.invoice ? `${badge(r.invoice.status, r.invoice.status_label, 'invoice')}<div class="cell-sub mono mt-1">${esc(r.invoice.number)}</div>` : '<span class="chip chip-paper">Belum ada tagihan</span>'}</td>
                <td class="text-end"><a href="#/reservations/${encodeURIComponent(r.code)}" class="btn btn-paper btn-sm" aria-label="Lihat detail ${esc(r.code)}"><i class="bi bi-arrow-right"></i></a></td>
            </tr>`).join('') : emptyState(7, 'bi-calendar2-x', 'Tidak ada reservasi ditemukan', 'Ubah filter pencarian atau buat reservasi baru.');

        el.innerHTML = `
            ${pageHead('Reservasi', 'Kelola reservasi kamar. Total dihitung server dari malam × tarif; status reservasi terpisah dari status tagihan.', `
                <button type="button" class="btn btn-lime" id="resNewBtn"><i class="bi bi-calendar2-plus"></i> Reservasi Baru</button>`)}
            <form class="filter-bar" id="filterForm">
                <div class="filter-field search">
                    <label class="form-label visually-hidden" for="f_search">Cari</label>
                    <input type="search" class="form-control" id="f_search" name="search" value="${esc(query.get('search') || '')}" placeholder="Cari kode, nama tamu, email…">
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="f_status">Status</label>
                    <select class="form-select" id="f_status" name="status">${options(META.reservation_statuses, query.get('status'), 'Semua status')}</select>
                </div>
                <button type="submit" class="btn btn-ink btn-sm"><i class="bi bi-funnel"></i> Terapkan</button>
                <a href="#/reservations" class="btn btn-ghost btn-sm">Reset</a>
            </form>
            <div class="table-wrap fade-in">
                <div class="table-responsive">
                    <table class="table table-ink align-middle">
                        <thead><tr><th>Kode / Tamu</th><th>Kamar</th><th>Tanggal</th><th class="text-end">Total</th><th>Status</th><th>Tagihan</th><th></th></tr></thead>
                        <tbody>${body}</tbody>
                    </table>
                </div>
            </div>
            ${pagination(response.meta, '/reservations', query)}`;

        bindFilters($('#filterForm', el), '/reservations');
        $$('tr.clickable', el).forEach((row) => {
            row.addEventListener('click', (event) => { if (!event.target.closest('a')) window.location.hash = row.dataset.href; });
            row.addEventListener('keydown', (event) => { if (event.key === 'Enter') window.location.hash = row.dataset.href; });
        });
        $('#resNewBtn', el).addEventListener('click', () => openReservationModal());

        if (query.get('new') === '1') {
            const roomId = query.get('room');
            const rest = new URLSearchParams(query.toString());
            rest.delete('new');
            rest.delete('room');
            history.replaceState(null, '', buildHash('/reservations', rest));
            openReservationModal({ roomId });
        }
    }

    /* ---------------------------------------------------------------------
     | View: Reservation detail
     |--------------------------------------------------------------------- */
    async function renderReservationDetail(el, params, ctx) {
        const code = decodeURIComponent(params[0]);
        const response = await api(`/reservations/${encodeURIComponent(code)}`);
        if (!ctx.isCurrent()) return;
        const r = response.data;
        const isOwner = r.user_id === USER.id;
        const canManage = !!PERM.can_manage_reservations;

        const canEdit = r.status === 'PENDING' && (canManage || (!PERM.is_staff && isOwner));
        const canCancel = (canManage && ['PENDING', 'CONFIRMED'].includes(r.status)) || (!PERM.is_staff && isOwner && r.status === 'PENDING');
        const canCheckIn = canManage && r.status === 'CONFIRMED';
        const canCheckOut = canManage && r.status === 'CHECKED_IN';
        const canIssueInvoice = !r.invoice && ['PENDING', 'CONFIRMED'].includes(r.status) && (canManage || (!PERM.is_staff && isOwner && r.status === 'PENDING'));

        const actions = [];
        if (canEdit) actions.push(`<button type="button" class="btn btn-paper" id="resEditBtn"><i class="bi bi-pencil-square"></i> Ubah</button>`);
        if (canIssueInvoice) actions.push(`<button type="button" class="btn btn-blue" id="resInvoiceBtn"><i class="bi bi-receipt-cutoff"></i> Terbitkan Tagihan</button>`);
        if (canCheckIn) actions.push(`<button type="button" class="btn btn-teal" id="resCheckInBtn"><i class="bi bi-box-arrow-in-right"></i> Check-in</button>`);
        if (canCheckOut) actions.push(`<button type="button" class="btn btn-teal" id="resCheckOutBtn"><i class="bi bi-box-arrow-right"></i> Check-out</button>`);
        if (canCancel) actions.push(`<button type="button" class="btn btn-coral" id="resCancelBtn"><i class="bi bi-x-circle"></i> Batalkan</button>`);
        if (r.invoice) actions.push(`<a href="#/invoices/${r.invoice.id}" class="btn btn-lime"><i class="bi bi-receipt"></i> Lihat Tagihan</a>`);

        const timelineItems = [
            ['Reservasi dibuat', r.created_at],
            ['Batas pembayaran (hold)', r.hold_expires_at],
            ['Terkonfirmasi', r.confirmed_at],
            ['Check-in', r.checked_in_at],
            ['Check-out', r.checked_out_at],
            ['Dibatalkan', r.cancelled_at],
            ['Kedaluwarsa', r.expired_at],
        ].filter(([, value]) => !!value).map(([label, value], index) => `<li class="${index === 0 ? 'info' : ''}"><div class="tl-title">${esc(label)}</div><div class="tl-meta">${dateTime(value)}</div></li>`).join('');

        const invoice = r.invoice;
        const invoicePanel = invoice ? `
            <div class="panel mb-4 fade-in">
                <div class="panel-head">
                    <div><h2 class="panel-title">Tagihan <span class="mono">${esc(invoice.number)}</span></h2><p class="panel-sub">Diterbitkan ${dateTime(invoice.created_at)} · jatuh tempo ${dateTime(invoice.due_date)}</p></div>
                    ${badge(invoice.status, invoice.status_label, 'invoice')}
                </div>
                <dl class="info-list mb-3">
                    <div class="info-item"><dt>Total tagihan</dt><dd class="money">${fmtMoney(invoice.total_amount)}</dd></div>
                    <div class="info-item"><dt>Sudah dibayar</dt><dd class="money">${fmtMoney(invoice.amount_paid)}</dd></div>
                    <div class="info-item"><dt>Sisa tagihan</dt><dd class="money" style="color:${invoice.outstanding_amount > 0 ? 'var(--coral)' : 'var(--ink)'};">${fmtMoney(invoice.outstanding_amount)}</dd></div>
                    <div class="info-item"><dt>Dibayar pada</dt><dd>${dateTime(invoice.paid_at)}</dd></div>
                    ${invoice.last_failure_reason ? `<div class="info-item full"><dt>Alasan kegagalan terakhir</dt><dd><code>${esc(invoice.last_failure_reason)}</code></dd></div>` : ''}
                </dl>
                <a href="#/invoices/${invoice.id}" class="btn btn-paper btn-sm"><i class="bi bi-box-arrow-up-right"></i> Buka detail tagihan</a>
            </div>` : `
            <div class="panel mb-4 fade-in">
                <div class="panel-head"><div><h2 class="panel-title">Tagihan</h2><p class="panel-sub">Belum ada tagihan yang diterbitkan untuk reservasi ini.</p></div></div>
                <div class="callout small"><i class="bi bi-info-circle"></i> Tagihan diterbitkan oleh Sistem Pembayaran melalui <code>POST /api/v1/invoices</code> setelah Sistem Reservasi mengirimkan data reservasi.</div>
            </div>`;

        const paymentsPanel = (r.payments && r.payments.length) ? `
            <div class="panel fade-in">
                <div class="panel-head"><div><h2 class="panel-title">Transaksi Pembayaran</h2><p class="panel-sub">Seluruh percobaan pembayaran untuk tagihan reservasi ini.</p></div></div>
                <div class="table-responsive">
                    <table class="table table-ink align-middle mb-0">
                        <thead><tr><th>Nomor</th><th>Metode</th><th class="text-end">Nominal</th><th>Status</th><th></th></tr></thead>
                        <tbody>${r.payments.map((p) => `<tr>
                            <td><div class="cell-main mono">${esc(p.number)}</div><div class="cell-sub">${dateTime(p.created_at)}</div></td>
                            <td><div class="small fw-semibold">${esc(p.method_label)}</div><div class="cell-sub">${esc(p.reference || '—')}</div></td>
                            <td class="text-end"><span class="money">${fmtMoney(p.amount)}</span></td>
                            <td>${badge(p.status, p.status_label, 'payment')}</td>
                            <td class="text-end"><a href="#/payments/${p.id}" class="btn btn-paper btn-sm"><i class="bi bi-arrow-right"></i></a></td>
                        </tr>`).join('')}</tbody>
                    </table>
                </div>
            </div>` : '';

        el.innerHTML = `
            <div class="mb-3 fade-in"><a href="#/reservations" class="btn btn-ghost btn-sm"><i class="bi bi-arrow-left"></i> Kembali ke daftar reservasi</a></div>
            ${pageHead(
                `<span class="mono">${esc(r.code)}</span> ${badge(r.status, r.status_label, 'reservation')}`,
                `Reservasi atas nama <strong>${esc(r.guest_name)}</strong> · versi data <span class="mono">v${esc(r.version)}</span>${isOwner ? ' · <span class="chip chip-lime">Milik Anda</span>' : ''}`,
                actions.join('')
            )}
            <div class="detail-grid">
                <div>
                    <div class="panel mb-4 fade-in">
                        <div class="panel-head"><div><h2 class="panel-title">Informasi Reservasi</h2><p class="panel-sub">Detail tamu, kamar, dan jadwal menginap.</p></div></div>
                        <dl class="info-list">
                            <div class="info-item"><dt>Nama tamu</dt><dd>${esc(r.guest_name)}</dd></div>
                            <div class="info-item"><dt>Email tamu</dt><dd>${esc(r.guest_email || '—')}</dd></div>
                            <div class="info-item"><dt>Telepon tamu</dt><dd>${esc(r.guest_phone || '—')}</dd></div>
                            <div class="info-item"><dt>Jumlah tamu</dt><dd>${esc(r.guests ?? '—')} orang</dd></div>
                            <div class="info-item"><dt>Kamar</dt><dd>${esc(r.room?.name || '—')} <span class="text-muted-ink">(No. ${esc(r.room?.number || '—')} · Lantai ${esc(r.room?.floor ?? '—')})</span></dd></div>
                            <div class="info-item"><dt>Tipe kamar</dt><dd>${esc(r.room?.type_label || '—')} · kapasitas ${esc(r.room?.capacity ?? '—')} tamu</dd></div>
                            <div class="info-item"><dt>Check-in</dt><dd>${dateOnly(r.check_in)}</dd></div>
                            <div class="info-item"><dt>Check-out</dt><dd>${dateOnly(r.check_out)}</dd></div>
                            <div class="info-item"><dt>Durasi</dt><dd>${r.nights} malam</dd></div>
                            <div class="info-item"><dt>Tarif per malam</dt><dd class="money">${fmtMoney(r.rate_per_night)}</dd></div>
                            <div class="info-item full"><dt>Catatan</dt><dd>${esc(r.notes || '—')}</dd></div>
                            ${r.cancellation_reason ? `<div class="info-item full"><dt>Alasan pembatalan</dt><dd>${esc(r.cancellation_reason)}</dd></div>` : ''}
                        </dl>
                    </div>
                    ${invoicePanel}
                    ${paymentsPanel}
                </div>
                <aside>
                    <div class="panel mb-4 fade-in" style="box-shadow:6px 6px 0 var(--lime);">
                        <div class="panel-head"><div><h2 class="panel-title">Ringkasan Biaya</h2><p class="panel-sub">Dihitung otomatis oleh server.</p></div></div>
                        <div class="d-flex justify-content-between small mb-1"><span class="text-muted-ink">${r.nights} malam × ${fmtMoney(r.rate_per_night)}</span><span class="fw-bold">${fmtMoney(r.total_amount)}</span></div>
                        <hr class="my-2" style="border-color:var(--ink);opacity:.2;">
                        <div class="d-flex justify-content-between align-items-end mb-3"><span class="fw-bold">Total reservasi</span><span class="money money-lg">${fmtMoney(r.total_amount)}</span></div>
                        ${invoice ? `<div class="d-flex justify-content-between align-items-center mb-1"><span class="small text-muted-ink">Status tagihan</span>${badge(invoice.status, invoice.status_label, 'invoice')}</div>
                            <div class="d-flex justify-content-between align-items-center"><span class="small text-muted-ink">Sisa tagihan</span><span class="money money-md" style="color:${invoice.outstanding_amount > 0 ? 'var(--coral)' : 'var(--ink)'};">${fmtMoney(invoice.outstanding_amount)}</span></div>` : '<div class="callout small">Belum ada tagihan yang diterbitkan.</div>'}
                    </div>
                    <div class="panel fade-in">
                        <div class="panel-head"><div><h2 class="panel-title">Linimasa</h2><p class="panel-sub">Jejak perpindahan status reservasi.</p></div></div>
                        <ul class="timeline">${timelineItems}</ul>
                    </div>
                </aside>
            </div>`;

        const checkInBtn2 = $('#resEditBtn', el);
        if (checkInBtn2) checkInBtn2.addEventListener('click', () => openReservationModal({ reservation: r }));

        const invoiceBtn = $('#resInvoiceBtn', el);
        if (invoiceBtn) invoiceBtn.addEventListener('click', async () => {
            const original = invoiceBtn.innerHTML;
            invoiceBtn.disabled = true;
            invoiceBtn.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Menerbitkan…';
            try {
                const res = await api(`/reservations/${encodeURIComponent(r.code)}/invoice`, { method: 'POST' });
                toast(res.message);
                reloadCurrent();
            } catch (error) {
                handleError(error);
                invoiceBtn.disabled = false;
                invoiceBtn.innerHTML = original;
            }
        });

        const bindTransition = (selector, payload, title, message, confirmLabel, tone) => {
            const btn = $(selector, el);
            if (!btn) return;
            btn.addEventListener('click', () => {
                confirmModal({
                    title, message, confirmLabel, tone,
                    onConfirm: async () => {
                        const res = await api(`/reservations/${encodeURIComponent(r.code)}/transition`, { method: 'POST', body: payload });
                        toast(res.message);
                        reloadCurrent();
                    },
                });
            });
        };

        bindTransition('#resCheckInBtn', { status: 'CHECKED_IN', version: r.version }, 'Konfirmasi Check-in',
            `Tandai tamu <strong>${esc(r.guest_name)}</strong> telah check-in ke kamar <strong>${esc(r.room?.name || '')}</strong>?`, 'Ya, check-in', 'teal');
        bindTransition('#resCheckOutBtn', { status: 'CHECKED_OUT', version: r.version }, 'Konfirmasi Check-out',
            `Tandai tamu <strong>${esc(r.guest_name)}</strong> telah check-out dari kamar <strong>${esc(r.room?.name || '')}</strong>?`, 'Ya, check-out', 'teal');

        const cancelBtn = $('#resCancelBtn', el);
        if (cancelBtn) {
            cancelBtn.addEventListener('click', () => {
                openModal({
                    title: `Batalkan Reservasi <span class="mono">${esc(r.code)}</span>`,
                    size: 'modal-md',
                    body: `<form id="cancelForm" novalidate>
                        <div class="callout mb-3" style="background:#ffe0d8;"><i class="bi bi-exclamation-triangle-fill"></i> Pembatalan bersifat final. Jika tagihan sudah terbit, tagihan akan dibatalkan dan transaksi pending dibatalkan.${r.invoice?.status === 'PAID' ? '<br><strong>Perhatian:</strong> tagihan sudah LUNAS — pembatalan oleh staf akan menandai tagihan dibatalkan (proses refund manual).' : ''}</div>
                        <label class="form-label" for="cancel_reason">Alasan pembatalan <span class="text-muted-ink fw-normal">(opsional)</span></label>
                        <textarea class="form-control" id="cancel_reason" name="reason" rows="3" maxlength="255" placeholder="mis. tamu berubah rencana"></textarea>
                    </form>`,
                    footer: `<button type="button" class="btn btn-paper" data-bs-dismiss="modal">Kembali</button>
                        <button type="button" class="btn btn-coral" id="cancelSubmit"><i class="bi bi-x-circle"></i> Ya, Batalkan Reservasi</button>`,
                    onMount(modalEl, modal) {
                        const btn = $('#cancelSubmit', modalEl);
                        btn.addEventListener('click', async () => {
                            const original = btn.innerHTML;
                            btn.disabled = true;
                            btn.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Membatalkan…';
                            try {
                                const res = await api(`/reservations/${encodeURIComponent(r.code)}/transition`, {
                                    method: 'POST',
                                    body: { status: 'CANCELLED', reason: $('#cancel_reason', modalEl).value.trim() || null, version: r.version },
                                });
                                modal.hide();
                                toast(res.message);
                                reloadCurrent();
                            } catch (error) {
                                handleError(error);
                                btn.disabled = false;
                                btn.innerHTML = original;
                            }
                        });
                    },
                });
            });
        }
    }

    /* ---------------------------------------------------------------------
     | View: Rooms
     |--------------------------------------------------------------------- */
    function openRoomModal(room = null) {
        const isEdit = room !== null;
        const body = `<form id="roomForm" novalidate>
            <div class="row g-3">
                <div class="col-sm-4">
                    <label class="form-label" for="room_number">Nomor kamar</label>
                    <input type="text" class="form-control" id="room_number" name="number" value="${esc(room?.number || '')}" maxlength="12" placeholder="mis. 601" required>
                </div>
                <div class="col-sm-8">
                    <label class="form-label" for="room_name">Nama kamar</label>
                    <input type="text" class="form-control" id="room_name" name="name" value="${esc(room?.name || '')}" maxlength="120" placeholder="mis. Padjajaran 601" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="room_type">Tipe kamar</label>
                    <select class="form-select" id="room_type" name="type" required>${options(META.room_types, room?.type || 'STANDARD')}</select>
                </div>
                <div class="col-sm-3">
                    <label class="form-label" for="room_capacity">Kapasitas</label>
                    <input type="number" class="form-control" id="room_capacity" name="capacity" min="1" max="10" value="${esc(room?.capacity ?? 2)}" required>
                </div>
                <div class="col-sm-3">
                    <label class="form-label" for="room_floor">Lantai</label>
                    <input type="number" class="form-control" id="room_floor" name="floor" min="1" max="60" value="${esc(room?.floor ?? 1)}" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="room_rate">Tarif per malam (IDR)</label>
                    <input type="number" class="form-control" id="room_rate" name="rate_per_night" min="1000" max="100000000" step="500" value="${esc(room?.rate_per_night ?? 500000)}" required>
                </div>
                <div class="col-sm-3">
                    <label class="form-label" for="room_variant">Ilustrasi</label>
                    <select class="form-select" id="room_variant" name="image_variant" required>${options((META.room_image_variants || []).map((v) => ({ value: v, label: v.charAt(0).toUpperCase() + v.slice(1) })), room?.image_variant || 'standard')}</select>
                </div>
                <div class="col-sm-3">
                    <label class="form-label" for="room_status">Status</label>
                    <select class="form-select" id="room_status" name="status" required>${options(META.room_statuses, room?.status || 'AVAILABLE')}</select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="room_description">Deskripsi</label>
                    <textarea class="form-control" id="room_description" name="description" rows="2" maxlength="2000">${esc(room?.description || '')}</textarea>
                </div>
                <div class="col-12">
                    <label class="form-label" for="room_amenities">Fasilitas <span class="text-muted-ink fw-normal">(pisahkan dengan koma)</span></label>
                    <input type="text" class="form-control" id="room_amenities" name="amenities" value="${esc((room?.amenities || []).join(', '))}" placeholder="Wi-Fi 100 Mbps, AC, Smart TV 43&quot;, Air panas">
                </div>
            </div>
        </form>`;

        openModal({
            title: isEdit ? `Ubah Kamar <span class="mono">${esc(room.number)}</span>` : 'Tambah Kamar Baru',
            body,
            size: 'modal-lg',
            footer: `<button type="button" class="btn btn-paper" data-bs-dismiss="modal">Batal</button>
                <button type="submit" form="roomForm" class="btn btn-ink" id="roomSubmit"><i class="bi bi-door-open"></i> ${isEdit ? 'Simpan Perubahan' : 'Tambah Kamar'}</button>`,
            onMount(el, modal) {
                const form = $('#roomForm', el);
                const submitBtn = $('#roomSubmit', el);
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const amenities = $('#room_amenities', el).value.split(',').map((item) => item.trim()).filter(Boolean);
                    const payload = {
                        number: $('#room_number', el).value.trim(),
                        name: $('#room_name', el).value.trim(),
                        type: $('#room_type', el).value,
                        capacity: Number($('#room_capacity', el).value),
                        floor: Number($('#room_floor', el).value),
                        rate_per_night: Number($('#room_rate', el).value),
                        image_variant: $('#room_variant', el).value,
                        status: $('#room_status', el).value,
                        description: $('#room_description', el).value.trim() || null,
                        amenities,
                    };
                    const original = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Menyimpan…';
                    try {
                        const response = isEdit
                            ? await api(`/rooms/${room.id}`, { method: 'PUT', body: payload })
                            : await api('/rooms', { method: 'POST', body: payload });
                        modal.hide();
                        toast(response.message);
                        reloadCurrent();
                    } catch (error) {
                        showFormErrors(form, error);
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = original;
                    }
                });
            },
        });
    }

    async function renderRooms(el, params, ctx) {
        const query = ctx.query;
        const apiQuery = new URLSearchParams();
        ['search', 'type', 'status'].forEach((key) => { if (query.get(key)) apiQuery.set(key, query.get(key)); });
        apiQuery.set('per_page', '100');

        const response = await api('/rooms?' + apiQuery.toString());
        if (!ctx.isCurrent()) return;
        const rooms = response.data || [];
        const canManage = !!PERM.can_manage_reservations;

        const cards = rooms.length ? rooms.map((room) => `<div class="col-md-6 col-xl-4 col-xxl-3">
                <article class="room-card">
                    <div class="room-media">
                        <img src="${esc(room.image_url)}" alt="Ilustrasi kamar ${esc(room.name)}" loading="lazy">
                        <span class="chip chip-ink">${esc(room.type_label)}</span>
                        <span class="status-badge tone-${toneOf('room', room.status)} room-status">${esc(room.status_label)}</span>
                    </div>
                    <div class="room-body">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <h3 class="room-name">${esc(room.name)}</h3>
                            <span class="chip chip-paper">No. ${esc(room.number)}</span>
                        </div>
                        <p class="text-muted-ink small mb-2" style="min-height:3.6em;">${esc(room.description || 'Tanpa deskripsi.')}</p>
                        <div class="d-flex flex-wrap gap-2 mb-1">
                            <span class="chip chip-paper"><i class="bi bi-people-fill"></i> ${room.capacity} tamu</span>
                            <span class="chip chip-paper"><i class="bi bi-layers"></i> Lantai ${room.floor}</span>
                        </div>
                        <div class="amenity-list">${(room.amenities || []).slice(0, 5).map((a) => `<span class="chip">${esc(a)}</span>`).join('') || '<span class="chip">Tanpa fasilitas tercatat</span>'}</div>
                        <div class="room-price mt-auto mb-3">${fmtMoney(room.rate_per_night)} <small>/ malam</small></div>
                        <div class="d-flex flex-wrap gap-2">
                            ${canManage ? `
                                <button type="button" class="btn btn-paper btn-sm flex-grow-1" data-edit-room="${room.id}"><i class="bi bi-pencil-square"></i> Ubah</button>
                                <button type="button" class="btn btn-coral btn-sm" data-delete-room="${room.id}" aria-label="Hapus kamar ${esc(room.number)}"><i class="bi bi-trash3"></i></button>` : `
                                ${room.status === 'AVAILABLE' ? `<a href="#/reservations?new=1&room=${room.id}" class="btn btn-ink btn-sm flex-grow-1"><i class="bi bi-calendar2-plus"></i> Pesan kamar ini</a>` : '<span class="chip chip-paper w-100 justify-content-center">Sedang tidak tersedia</span>'}`}
                        </div>
                    </div>
                </article>
            </div>`).join('') : `<div class="col-12"><div class="surface">${emptyBox('bi-door-closed', 'Tidak ada kamar ditemukan', 'Ubah filter atau tambahkan kamar baru.')}</div></div>`;

        el.innerHTML = `
            ${pageHead('Kamar &amp; Tarif', 'Katalog kamar hotel beserta tarif per malam. Tarif di sini menjadi dasar perhitungan total reservasi oleh server.', `
                ${canManage ? '<button type="button" class="btn btn-lime" id="roomNewBtn"><i class="bi bi-plus-lg"></i> Tambah Kamar</button>' : ''}`)}
            <form class="filter-bar" id="filterForm">
                <div class="filter-field search">
                    <label class="form-label visually-hidden" for="rf_search">Cari kamar</label>
                    <input type="search" class="form-control" id="rf_search" name="search" value="${esc(query.get('search') || '')}" placeholder="Cari nama, nomor, atau tipe kamar…">
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="rf_type">Tipe</label>
                    <select class="form-select" id="rf_type" name="type">${options(META.room_types, query.get('type'), 'Semua tipe')}</select>
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="rf_status">Status</label>
                    <select class="form-select" id="rf_status" name="status">${options(META.room_statuses, query.get('status'), 'Semua status')}</select>
                </div>
                <button type="submit" class="btn btn-ink btn-sm"><i class="bi bi-funnel"></i> Terapkan</button>
                <a href="#/rooms" class="btn btn-ghost btn-sm">Reset</a>
                <span class="chip chip-paper ms-auto"><i class="bi bi-door-open"></i> ${rooms.length} kamar</span>
            </form>
            <div class="row g-4 fade-in">${cards}</div>`;

        bindFilters($('#filterForm', el), '/rooms');
        const newBtn = $('#roomNewBtn', el);
        if (newBtn) newBtn.addEventListener('click', () => openRoomModal());

        $$('[data-edit-room]', el).forEach((btn) => {
            btn.addEventListener('click', () => {
                const room = rooms.find((item) => String(item.id) === btn.dataset.editRoom);
                if (room) openRoomModal(room);
            });
        });
        $$('[data-delete-room]', el).forEach((btn) => {
            btn.addEventListener('click', () => {
                const room = rooms.find((item) => String(item.id) === btn.dataset.deleteRoom);
                if (!room) return;
                confirmModal({
                    title: `Hapus Kamar ${esc(room.number)}?`,
                    message: `Kamar <strong>${esc(room.name)}</strong> akan dihapus. Jika kamar memiliki riwayat reservasi, kamar tidak dihapus melainkan dinonaktifkan (INACTIVE) demi integritas data. Kamar dengan reservasi aktif tidak dapat dihapus.`,
                    confirmLabel: 'Hapus Kamar',
                    tone: 'coral',
                    onConfirm: async () => {
                        const res = await api(`/rooms/${room.id}`, { method: 'DELETE' });
                        toast(res.message);
                        reloadCurrent();
                    },
                });
            });
        });
    }

    /* ---------------------------------------------------------------------
     | View: Invoices list
     |--------------------------------------------------------------------- */
    async function renderInvoices(el, params, ctx) {
        const query = ctx.query;
        const apiQuery = new URLSearchParams();
        ['status', 'search', 'page'].forEach((key) => { if (query.get(key)) apiQuery.set(key, query.get(key)); });
        apiQuery.set('per_page', '10');

        const response = await api('/invoices?' + apiQuery.toString());
        if (!ctx.isCurrent()) return;
        const rows = response.data || [];

        const body = rows.length ? rows.map((inv) => `<tr class="clickable" data-href="#/invoices/${inv.id}" tabindex="0">
                <td><div class="cell-main mono">${esc(inv.number)}</div><div class="cell-sub">${inv.reservation_code ? esc(inv.reservation_code) : '—'}</div></td>
                <td><div class="fw-semibold small">${esc(inv.guest_name)}</div><div class="cell-sub">${esc(inv.guest_email || '')}</div></td>
                <td><div class="small fw-semibold">${dateOnly(inv.check_in)} → ${dateOnly(inv.check_out)}</div><div class="cell-sub">${inv.nights} malam × ${fmtMoney(inv.rate_per_night)}</div></td>
                <td class="text-end"><div class="money">${fmtMoney(inv.total_amount)}</div><div class="cell-sub">Dibayar ${fmtMoney(inv.amount_paid)}</div></td>
                <td class="text-end"><span class="money" style="color:${inv.outstanding_amount > 0 ? 'var(--coral)' : 'var(--muted)'};">${fmtMoney(inv.outstanding_amount)}</span></td>
                <td>${badge(inv.status, inv.status_label, 'invoice')}</td>
                <td><div class="small fw-semibold">${dateTime(inv.due_date).replace(' WITA', '')}</div></td>
                <td class="text-end"><a href="#/invoices/${inv.id}" class="btn btn-paper btn-sm" aria-label="Detail tagihan ${esc(inv.number)}"><i class="bi bi-arrow-right"></i></a></td>
            </tr>`).join('') : emptyState(8, 'bi-receipt', 'Tidak ada tagihan ditemukan', 'Tagihan diterbitkan dari reservasi oleh Sistem Reservasi.');

        el.innerHTML = `
            ${pageHead('Tagihan', 'Tagihan diterbitkan Sistem Pembayaran dari data reservasi. Nominal divalidasi ulang terhadap malam × tarif sebelum tagihan disimpan.', '')}
            <form class="filter-bar" id="filterForm">
                <div class="filter-field search">
                    <label class="form-label visually-hidden" for="if_search">Cari tagihan</label>
                    <input type="search" class="form-control" id="if_search" name="search" value="${esc(query.get('search') || '')}" placeholder="Cari nomor tagihan, nama tamu, kode reservasi…">
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="if_status">Status</label>
                    <select class="form-select" id="if_status" name="status">${options(META.invoice_statuses, query.get('status'), 'Semua status')}</select>
                </div>
                <button type="submit" class="btn btn-ink btn-sm"><i class="bi bi-funnel"></i> Terapkan</button>
                <a href="#/invoices" class="btn btn-ghost btn-sm">Reset</a>
            </form>
            <div class="table-wrap fade-in">
                <div class="table-responsive">
                    <table class="table table-ink align-middle">
                        <thead><tr><th>Nomor / Reservasi</th><th>Tamu</th><th>Menginap</th><th class="text-end">Total</th><th class="text-end">Sisa</th><th>Status</th><th>Jatuh Tempo</th><th></th></tr></thead>
                        <tbody>${body}</tbody>
                    </table>
                </div>
            </div>
            ${pagination(response.meta, '/invoices', query)}`;

        bindFilters($('#filterForm', el), '/invoices');
        bindRowNavigation(el);
    }

    /* ---------------------------------------------------------------------
     | View: Invoice detail
     |--------------------------------------------------------------------- */
    async function renderInvoiceDetail(el, params, ctx) {
        const id = params[0];
        const response = await api(`/invoices/${encodeURIComponent(id)}`);
        if (!ctx.isCurrent()) return;
        const inv = response.data;
        const isOwner = inv.reservation && inv.reservation.user_id === USER.id;
        const canManagePayments = !!PERM.can_manage_payments;
        const payable = ['UNPAID', 'FAILED'].includes(inv.status);
        const canPay = payable && (canManagePayments || (!PERM.is_staff && isOwner));

        const payments = inv.payments || [];
        const paymentRows = payments.length ? payments.map((p) => `<tr>
                <td><div class="cell-main mono">${esc(p.number)}</div><div class="cell-sub">${dateTime(p.created_at)}</div></td>
                <td><div class="small fw-semibold">${esc(p.method_label)}</div><div class="cell-sub">${esc(p.reference || '—')}</div></td>
                <td class="text-end"><span class="money">${fmtMoney(p.amount)}</span></td>
                <td>${badge(p.status, p.status_label, 'payment')}</td>
                <td class="text-end">
                    <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                        ${canManagePayments && p.status === 'PENDING' ? `
                            <button type="button" class="btn btn-lime btn-sm" data-sim="${p.id}" data-outcome="success" title="Simulasi gateway sukses"><i class="bi bi-check2"></i> Sukses</button>
                            <button type="button" class="btn btn-coral btn-sm" data-sim="${p.id}" data-outcome="failed" title="Simulasi gateway gagal"><i class="bi bi-x-lg"></i> Gagal</button>
                            <button type="button" class="btn btn-paper btn-sm" data-sandbox="${p.id}" title="Uji callback sandbox"><i class="bi bi-bug"></i></button>` : ''}
                        <a href="#/payments/${p.id}" class="btn btn-paper btn-sm" aria-label="Detail pembayaran ${esc(p.number)}"><i class="bi bi-arrow-right"></i></a>
                    </div>
                </td>
            </tr>`).join('') : emptyTableRow(5);

        function emptyTableRow(colspan) {
            return `<tr><td colspan="${colspan}"><div class="empty-state py-4"><span class="icon"><i class="bi bi-credit-card"></i></span><h4>Belum ada transaksi</h4><p>Belum ada percobaan pembayaran untuk tagihan ini.</p></div></td></tr>`;
        }

        const paidPct = inv.total_amount > 0 ? Math.min(100, Math.round((inv.amount_paid / inv.total_amount) * 100)) : 0;

        el.innerHTML = `
            <div class="mb-3 fade-in"><a href="#/invoices" class="btn btn-ghost btn-sm"><i class="bi bi-arrow-left"></i> Kembali ke daftar tagihan</a></div>
            ${pageHead(
                `<span class="mono">${esc(inv.number)}</span> ${badge(inv.status, inv.status_label, 'invoice')}`,
                `Tagihan untuk <strong>${esc(inv.guest_name)}</strong>${inv.reservation ? ` · reservasi <a href="#/reservations/${encodeURIComponent(inv.reservation.code)}" class="mono fw-bold">${esc(inv.reservation.code)}</a>` : ''}`,
                canPay ? `<button type="button" class="btn btn-lime btn-lg" id="payNowBtn"><i class="bi bi-credit-card-2-front"></i> Bayar Sekarang</button>` : ''
            )}
            <div class="detail-grid">
                <div>
                    <div class="panel mb-4 fade-in">
                        <div class="panel-head"><div><h2 class="panel-title">Rincian Tagihan</h2><p class="panel-sub">Data dari Sistem Reservasi yang telah diverifikasi.</p></div></div>
                        <dl class="info-list">
                            <div class="info-item"><dt>Nomor tagihan</dt><dd class="mono">${esc(inv.number)}</dd></div>
                            <div class="info-item"><dt>Kode reservasi</dt><dd class="mono">${inv.reservation_code ? esc(inv.reservation_code) : '—'}</dd></div>
                            <div class="info-item"><dt>Nama tamu</dt><dd>${esc(inv.guest_name)}</dd></div>
                            <div class="info-item"><dt>Email tamu</dt><dd>${esc(inv.guest_email || '—')}</dd></div>
                            <div class="info-item"><dt>Tipe kamar</dt><dd>${esc(inv.room_type_label || inv.room_type || '—')}</dd></div>
                            <div class="info-item"><dt>Durasi</dt><dd>${inv.nights} malam</dd></div>
                            <div class="info-item"><dt>Check-in</dt><dd>${dateOnly(inv.check_in)}</dd></div>
                            <div class="info-item"><dt>Check-out</dt><dd>${dateOnly(inv.check_out)}</dd></div>
                            <div class="info-item"><dt>Tarif per malam</dt><dd class="money">${fmtMoney(inv.rate_per_night)}</dd></div>
                            <div class="info-item"><dt>Subtotal (${inv.nights} × tarif)</dt><dd class="money">${fmtMoney(inv.subtotal)}</dd></div>
                            <div class="info-item"><dt>Pajak &amp; biaya layanan</dt><dd class="money">${fmtMoney(inv.tax_amount)}</dd></div>
                            <div class="info-item"><dt>Total tagihan</dt><dd class="money money-md">${fmtMoney(inv.total_amount)}</dd></div>
                            <div class="info-item"><dt>Jatuh tempo</dt><dd>${dateTime(inv.due_date)}</dd></div>
                            <div class="info-item"><dt>Dibayar pada</dt><dd>${dateTime(inv.paid_at)}</dd></div>
                            ${inv.expired_at ? `<div class="info-item"><dt>Kedaluwarsa pada</dt><dd>${dateTime(inv.expired_at)}</dd></div>` : ''}
                            ${inv.failed_at ? `<div class="info-item"><dt>Gagal pada</dt><dd>${dateTime(inv.failed_at)}</dd></div>` : ''}
                            ${inv.last_failure_reason ? `<div class="info-item"><dt>Alasan kegagalan terakhir</dt><dd><code>${esc(inv.last_failure_reason)}</code></dd></div>` : ''}
                            <div class="info-item full"><dt>Catatan</dt><dd>${esc(inv.notes || '—')}</dd></div>
                        </dl>
                    </div>

                    <div class="panel fade-in">
                        <div class="panel-head">
                            <div><h2 class="panel-title">Transaksi Pembayaran</h2><p class="panel-sub">Riwayat percobaan pembayaran untuk tagihan ini.</p></div>
                            <span class="chip chip-paper"><i class="bi bi-clock-history"></i> ${payments.length} transaksi</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-ink align-middle mb-0">
                                <thead><tr><th>Nomor</th><th>Metode</th><th class="text-end">Nominal</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
                                <tbody>${paymentRows}</tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <aside>
                    <div class="panel mb-4 fade-in" style="box-shadow:6px 6px 0 ${inv.status === 'PAID' ? 'var(--lime)' : 'var(--gold)'};">
                        <div class="panel-head"><div><h2 class="panel-title">Status Pembayaran</h2><p class="panel-sub">Nominal wajib tepat sama dengan sisa tagihan.</p></div></div>
                        <div class="d-flex justify-content-between align-items-end mb-2">
                            <span class="small text-muted-ink">Total tagihan</span>
                            <span class="money money-lg">${fmtMoney(inv.total_amount)}</span>
                        </div>
                        <div class="progress-thin mb-2"><div class="bar" style="width:${paidPct}%;background:${inv.status === 'PAID' ? 'var(--lime)' : 'var(--blue)'};"></div></div>
                        <div class="d-flex justify-content-between small mb-1"><span class="text-muted-ink">Sudah dibayar</span><span class="fw-bold">${fmtMoney(inv.amount_paid)} (${paidPct}%)</span></div>
                        <div class="d-flex justify-content-between align-items-center"><span class="text-muted-ink">Sisa tagihan</span><span class="money money-md" style="color:${inv.outstanding_amount > 0 ? 'var(--coral)' : 'var(--ink)'};">${fmtMoney(inv.outstanding_amount)}</span></div>
                        <hr class="my-3" style="border-color:var(--ink);opacity:.2;">
                        ${canPay ? `<button type="button" class="btn btn-lime w-100" id="payNowBtnSide"><i class="bi bi-credit-card-2-front"></i> Bayar ${fmtMoney(inv.outstanding_amount)}</button>
                            <div class="form-text mt-2 text-center">Anda akan membuat transaksi pembayaran berstatus PENDING, lalu gateway mengonfirmasinya lewat callback bertanda tangan.</div>` : ''}
                        ${inv.status === 'PAID' ? '<div class="callout lime small"><i class="bi bi-check-circle-fill"></i> Tagihan lunas. Sistem Pembayaran telah mengirim notifikasi ke Sistem Reservasi.</div>' : ''}
                        ${inv.status === 'EXPIRED' ? '<div class="callout small"><i class="bi bi-clock-history"></i> Tagihan kedaluwarsa karena melewati batas waktu pembayaran. Reservasi terkait juga kedaluwarsa.</div>' : ''}
                        ${inv.status === 'CANCELLED' ? '<div class="callout small"><i class="bi bi-slash-circle"></i> Tagihan dibatalkan mengikuti pembatalan reservasi.</div>' : ''}
                        ${!canPay && payable && !canManagePayments && PERM.is_staff ? '<div class="callout small"><i class="bi bi-lock"></i> Hanya Admin Sistem Pembayaran atau tamu pemilik yang dapat membuat pembayaran.</div>' : ''}
                    </div>
                    ${inv.reservation ? `<div class="panel fade-in">
                        <div class="panel-head"><div><h2 class="panel-title">Reservasi Terkait</h2></div></div>
                        <div class="d-flex justify-content-between small mb-2"><span class="text-muted-ink">Kode</span><span class="mono fw-bold">${esc(inv.reservation.code)}</span></div>
                        <div class="d-flex justify-content-between small mb-2"><span class="text-muted-ink">Status reservasi</span>${badge(inv.reservation.status, inv.reservation.status_label, 'reservation')}</div>
                        <div class="d-flex justify-content-between small mb-3"><span class="text-muted-ink">Kamar</span><span class="fw-semibold">${esc(inv.reservation.room?.name || '—')}</span></div>
                        <a href="#/reservations/${encodeURIComponent(inv.reservation.code)}" class="btn btn-paper btn-sm w-100"><i class="bi bi-arrow-up-right"></i> Buka reservasi</a>
                    </div>` : ''}
                </aside>
            </div>`;

        const triggerPay = () => openPaymentModal(inv, {
            onDone: (res) => {
                const paymentId = res.data && res.data.id ? res.data.id : (res.data && res.data.payment && res.data.payment.id);
                if (canManagePayments && paymentId) window.location.hash = `#/payments/${paymentId}`;
                else reloadCurrent();
            },
        });
        ['#payNowBtn', '#payNowBtnSide'].forEach((selector) => {
            const btn = $(selector, el);
            if (btn) btn.addEventListener('click', triggerPay);
        });

        $$('[data-sim]', el).forEach((btn) => {
            btn.addEventListener('click', () => {
                const payment = payments.find((p) => String(p.id) === btn.dataset.sim);
                if (payment) openSimulateModal(payment, btn.dataset.outcome);
            });
        });
        $$('[data-sandbox]', el).forEach((btn) => {
            btn.addEventListener('click', () => {
                const payment = payments.find((p) => String(p.id) === btn.dataset.sandbox);
                if (payment) openSandboxModal(payment);
            });
        });
    }

    /* ---------------------------------------------------------------------
     | View: Payments list
     |--------------------------------------------------------------------- */
    async function renderPayments(el, params, ctx) {
        const query = ctx.query;
        const apiQuery = new URLSearchParams();
        ['status', 'method', 'search', 'page'].forEach((key) => { if (query.get(key)) apiQuery.set(key, query.get(key)); });
        apiQuery.set('per_page', '10');

        const response = await api('/payments?' + apiQuery.toString());
        if (!ctx.isCurrent()) return;
        const rows = response.data || [];

        const body = rows.length ? rows.map((p) => `<tr class="clickable" data-href="#/payments/${p.id}" tabindex="0">
                <td><div class="cell-main mono">${esc(p.number)}</div><div class="cell-sub">${esc(p.reference || 'Tanpa referensi')}</div></td>
                <td><div class="small fw-semibold mono">${esc(p.invoice_number || '—')}</div><div class="cell-sub">${esc(p.invoice?.guest_name || '')}</div></td>
                <td><div class="small fw-semibold">${esc(p.method_label)}</div><div class="cell-sub">${esc(p.initiator?.name || 'Sistem')}</div></td>
                <td class="text-end"><span class="money">${fmtMoney(p.amount)}</span></td>
                <td>${badge(p.status, p.status_label, 'payment')}</td>
                <td><div class="small fw-semibold">${dateTime(p.paid_at || p.failed_at || p.created_at).replace(' WITA', '')}</div><div class="cell-sub">${p.paid_at ? 'Lunas' : (p.failed_at ? 'Gagal' : 'Dibuat')}</div></td>
                <td class="text-end"><a href="#/payments/${p.id}" class="btn btn-paper btn-sm" aria-label="Detail pembayaran ${esc(p.number)}"><i class="bi bi-arrow-right"></i></a></td>
            </tr>`).join('') : emptyState(7, 'bi-credit-card', 'Tidak ada transaksi pembayaran', 'Transaksi muncul setelah tagihan dibayar oleh tamu atau admin pembayaran.');

        el.innerHTML = `
            ${pageHead('Pembayaran', 'Pantau transaksi pembayaran dan status konfirmasi gateway. Setiap callback gateway tercatat dengan signature dan event id unik.', '')}
            <form class="filter-bar" id="filterForm">
                <div class="filter-field search">
                    <label class="form-label visually-hidden" for="pf_search">Cari pembayaran</label>
                    <input type="search" class="form-control" id="pf_search" name="search" value="${esc(query.get('search') || '')}" placeholder="Cari nomor pembayaran, referensi, tamu…">
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="pf_status">Status</label>
                    <select class="form-select" id="pf_status" name="status">${options(META.payment_statuses, query.get('status'), 'Semua status')}</select>
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="pf_method">Metode</label>
                    <select class="form-select" id="pf_method" name="method">${options(META.payment_methods, query.get('method'), 'Semua metode')}</select>
                </div>
                <button type="submit" class="btn btn-ink btn-sm"><i class="bi bi-funnel"></i> Terapkan</button>
                <a href="#/payments" class="btn btn-ghost btn-sm">Reset</a>
            </form>
            <div class="table-wrap fade-in">
                <div class="table-responsive">
                    <table class="table table-ink align-middle">
                        <thead><tr><th>Nomor / Referensi</th><th>Tagihan / Tamu</th><th>Metode / Inisiator</th><th class="text-end">Nominal</th><th>Status</th><th>Waktu</th><th></th></tr></thead>
                        <tbody>${body}</tbody>
                    </table>
                </div>
            </div>
            ${pagination(response.meta, '/payments', query)}`;

        bindFilters($('#filterForm', el), '/payments');
        bindRowNavigation(el);
    }

    /* ---------------------------------------------------------------------
     | View: Payment detail
     |--------------------------------------------------------------------- */
    async function renderPaymentDetail(el, params, ctx) {
        const id = params[0];
        const response = await api(`/payments/${encodeURIComponent(id)}`);
        if (!ctx.isCurrent()) return;
        const p = response.data;
        const canManagePayments = !!PERM.can_manage_payments;
        const demoMode = !!META.demo_mode;
        const callbacks = p.callbacks || [];

        const callbackRows = callbacks.length ? callbacks.map((cb) => `<tr>
                <td><span class="mono small fw-bold">${esc(cb.event_id)}</span></td>
                <td>${badge(cb.status, cb.status, 'payment')}</td>
                <td>${cb.outcome ? `<span class="chip ${cb.outcome === 'accepted' ? 'chip-lime' : 'chip-coral'}">${esc(cb.outcome)}</span>` : '—'}</td>
                <td>${cb.signature_valid ? '<span class="status-badge tone-success">Valid</span>' : '<span class="status-badge tone-danger">Invalid</span>'}</td>
                <td><div class="small">${dateTime(cb.processed_at || cb.created_at)}</div>${cb.rejection_reason ? `<div class="cell-sub"><code>${esc(cb.rejection_reason)}</code></div>` : ''}</td>
            </tr>`).join('') : `<tr><td colspan="5"><div class="empty-state py-4"><span class="icon"><i class="bi bi-shield-check"></i></span><h4>Belum ada callback</h4><p>Callback gateway akan tercatat di sini setelah dikirim.</p></div></td></tr>`;

        el.innerHTML = `
            <div class="mb-3 fade-in"><a href="#/payments" class="btn btn-ghost btn-sm"><i class="bi bi-arrow-left"></i> Kembali ke daftar pembayaran</a></div>
            ${pageHead(
                `<span class="mono">${esc(p.number)}</span> ${badge(p.status, p.status_label, 'payment')}`,
                `Transaksi pembayaran untuk tagihan <a href="#/invoices/${p.invoice_id}" class="fw-bold">${esc(p.invoice?.number || p.invoice_number || '—')}</a> · dibuat oleh ${esc(p.initiator?.name || 'Sistem')}`
            )}
            <div class="detail-grid">
                <div>
                    <div class="panel mb-4 fade-in">
                        <div class="panel-head"><div><h2 class="panel-title">Rincian Transaksi</h2><p class="panel-sub">Data transaksi yang tersimpan di Sistem Pembayaran.</p></div></div>
                        <dl class="info-list">
                            <div class="info-item"><dt>Nomor pembayaran</dt><dd class="mono">${esc(p.number)}</dd></div>
                            <div class="info-item"><dt>Tagihan</dt><dd><a href="#/invoices/${p.invoice_id}" class="mono fw-bold">${esc(p.invoice?.number || p.invoice_number || '—')}</a></dd></div>
                            <div class="info-item"><dt>Nominal</dt><dd class="money money-md">${fmtMoney(p.amount)}</dd></div>
                            <div class="info-item"><dt>Metode</dt><dd>${esc(p.method_label)}</dd></div>
                            <div class="info-item"><dt>Referensi</dt><dd class="mono">${esc(p.reference || '—')}</dd></div>
                            <div class="info-item"><dt>Referensi gateway</dt><dd class="mono">${esc(p.gateway_reference || '—')}</dd></div>
                            <div class="info-item"><dt>Status</dt><dd>${badge(p.status, p.status_label, 'payment')}</dd></div>
                            <div class="info-item"><dt>Inisiator</dt><dd>${esc(p.initiator?.name || 'Sistem')}${p.initiator ? ` <span class="text-muted-ink">(${esc(p.initiator.role)})</span>` : ''}</dd></div>
                            <div class="info-item"><dt>Dibuat</dt><dd>${dateTime(p.created_at)}</dd></div>
                            <div class="info-item"><dt>Dibayar</dt><dd>${dateTime(p.paid_at)}</dd></div>
                            <div class="info-item"><dt>Gagal</dt><dd>${dateTime(p.failed_at)}</dd></div>
                            <div class="info-item"><dt>Idempotency key</dt><dd class="mono small">${esc(p.idempotency_key || '—')}</dd></div>
                            ${p.failure_reason ? `<div class="info-item full"><dt>Alasan kegagalan</dt><dd><code>${esc(p.failure_reason)}</code></dd></div>` : ''}
                        </dl>
                    </div>

                    <div class="panel fade-in">
                        <div class="panel-head">
                            <div><h2 class="panel-title">Callback Gateway</h2><p class="panel-sub">Jejak callback <code>PUT /api/v1/payments/{payment}/status</code> beserta validasi signature, nominal, dan event id.</p></div>
                            <span class="chip chip-paper"><i class="bi bi-shield-lock"></i> ${callbacks.length} callback</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-ink align-middle mb-0">
                                <thead><tr><th>Event ID</th><th>Status</th><th>Hasil</th><th>Signature</th><th>Waktu / Alasan</th></tr></thead>
                                <tbody>${callbackRows}</tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <aside>
                    <div class="panel mb-4 fade-in" style="box-shadow:6px 6px 0 ${p.status === 'PAID' ? 'var(--lime)' : (p.status === 'FAILED' ? 'var(--coral)' : 'var(--gold)')};">
                        <div class="panel-head"><div><h2 class="panel-title">Status Transaksi</h2><p class="panel-sub">Status pembayaran terpisah dari status tagihan &amp; reservasi.</p></div></div>
                        <div class="money money-lg mb-2">${fmtMoney(p.amount)}</div>
                        <div class="mb-3">${badge(p.status, p.status_label, 'payment')}</div>
                        ${p.status === 'PENDING' ? `<div class="callout mb-3 small"><i class="bi bi-hourglass-split"></i> Menunggu konfirmasi gateway. Transaksi akan gagal otomatis bila melewati batas waktu ${esc(META.payment_timeout_minutes)} menit.</div>` : ''}
                        ${p.status === 'PAID' ? '<div class="callout lime mb-3 small"><i class="bi bi-check-circle-fill"></i> Pembayaran terverifikasi. Tagihan menjadi LUNAS dan notifikasi dikirim ke Sistem Reservasi.</div>' : ''}
                        ${p.status === 'FAILED' ? '<div class="callout mb-3 small" style="background:#ffe0d8;"><i class="bi bi-x-circle-fill"></i> Pembayaran gagal. Tagihan dapat dibayar ulang dengan transaksi baru.</div>' : ''}

                        ${canManagePayments && p.status === 'PENDING' ? `
                            <div class="small fw-800 text-uppercase text-muted-ink mb-2" style="letter-spacing:.08em;">Simulasi Gateway</div>
                            <div class="d-grid gap-2 mb-3">
                                <button type="button" class="btn btn-lime" id="simSuccessBtn"><i class="bi bi-check-circle"></i> Simulasikan Sukses (PAID)</button>
                                <button type="button" class="btn btn-coral" id="simFailedBtn"><i class="bi bi-x-circle"></i> Simulasikan Gagal (FAILED)</button>
                            </div>` : ''}
                        ${canManagePayments && demoMode ? `
                            <div class="small fw-800 text-uppercase text-muted-ink mb-2" style="letter-spacing:.08em;">Mode Demo / Pengujian</div>
                            <button type="button" class="btn btn-paper w-100" id="sandboxBtn"><i class="bi bi-bug"></i> Uji Callback Sandbox</button>
                            <div class="form-text mt-2">Kirim callback valid, signature salah, nominal salah, atau replay event id untuk menguji keamanan integrasi.</div>` : ''}
                        ${!canManagePayments ? `<div class="callout small"><i class="bi bi-lock"></i> ${PERM.is_staff ? 'Hanya Admin Sistem Pembayaran yang dapat melakukan simulasi gateway dan callback.' : 'Pembayaran Anda sedang diproses. Admin Sistem Pembayaran akan mengonfirmasi melalui gateway.'}</div>` : ''}
                    </div>
                    <div class="panel fade-in">
                        <div class="panel-head"><div><h2 class="panel-title">Tagihan Terkait</h2></div></div>
                        <div class="d-flex justify-content-between small mb-2"><span class="text-muted-ink">Nomor</span><span class="mono fw-bold">${esc(p.invoice?.number || p.invoice_number || '—')}</span></div>
                        <div class="d-flex justify-content-between small mb-2"><span class="text-muted-ink">Status tagihan</span>${p.invoice ? badge(p.invoice.status, p.invoice.status_label, 'invoice') : '—'}</div>
                        <div class="d-flex justify-content-between small mb-3"><span class="text-muted-ink">Total tagihan</span><span class="money">${fmtMoney(p.invoice?.total_amount || 0)}</span></div>
                        <a href="#/invoices/${p.invoice_id}" class="btn btn-paper btn-sm w-100"><i class="bi bi-receipt"></i> Buka tagihan</a>
                    </div>
                </aside>
            </div>`;

        const simSuccess = $('#simSuccessBtn', el);
        if (simSuccess) simSuccess.addEventListener('click', () => openSimulateModal(p, 'success'));
        const simFailed = $('#simFailedBtn', el);
        if (simFailed) simFailed.addEventListener('click', () => openSimulateModal(p, 'failed'));
        const sandboxBtn = $('#sandboxBtn', el);
        if (sandboxBtn) sandboxBtn.addEventListener('click', () => openSandboxModal(p));
    }

    /* ---------------------------------------------------------------------
     | View: Reconciliation
     |--------------------------------------------------------------------- */
    function openReconciliationModal() {
        const canRepair = !!PERM.can_manage_payments;
        const body = `<form id="reconForm" novalidate>
            <div class="callout mb-3 small"><i class="bi bi-arrow-left-right"></i> Rekonsiliasi memeriksa konsistensi lintas sistem: pembayaran PAID ↔ tagihan PAID ↔ reservasi CONFIRMED, tagihan PAID tanpa pembayaran, selisih nominal terbayar, serta tagihan lewat jatuh tempo. Tanpa opsi perbaiki, proses hanya melaporkan temuan.</div>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label" for="rec_start">Tanggal awal periode <span class="text-muted-ink fw-normal">(opsional)</span></label>
                    <input type="date" class="form-control" id="rec_start" name="period_start">
                    <div class="form-text">Kosong = 30 hari ke belakang.</div>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="rec_end">Tanggal akhir periode <span class="text-muted-ink fw-normal">(opsional)</span></label>
                    <input type="date" class="form-control" id="rec_end" name="period_end">
                    <div class="form-text">Kosong = akhir hari ini.</div>
                </div>
                <div class="col-12">
                    <div class="surface-soft p-3">
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" id="rec_repair" name="repair" value="1" ${canRepair ? '' : 'disabled'}>
                            <label class="form-check-label fw-bold" for="rec_repair">Perbaiki ketidaksesuaian otomatis</label>
                        </div>
                        <div class="form-text mb-0">${canRepair ? 'Sinkronkan pembayaran PAID → tagihan → reservasi, dan kedaluwarsakan tagihan lewat jatuh tempo. Setiap perbaikan dicatat di audit log.' : 'Opsi perbaikan hanya untuk <strong>Admin Sistem Pembayaran</strong>. Anda tetap dapat menjalankan mode laporan.'}</div>
                    </div>
                </div>
            </div>
        </form>`;

        openModal({
            title: 'Jalankan Rekonsiliasi',
            body,
            size: 'modal-lg',
            footer: `<button type="button" class="btn btn-paper" data-bs-dismiss="modal">Batal</button>
                <button type="submit" form="reconForm" class="btn btn-ink" id="recSubmit"><i class="bi bi-play-fill"></i> Jalankan Rekonsiliasi</button>`,
            onMount(el, modal) {
                const form = $('#reconForm', el);
                const submitBtn = $('#recSubmit', el);
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const original = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Menjalankan…';
                    try {
                        const payload = {
                            period_start: $('#rec_start', el).value || null,
                            period_end: $('#rec_end', el).value || null,
                            repair: canRepair && $('#rec_repair', el).checked,
                        };
                        const res = await api('/reconciliation', { method: 'POST', body: payload });
                        modal.hide();
                        toast(res.message);
                        window.location.hash = `#/reconciliation/${res.data.id}`;
                    } catch (error) {
                        showFormErrors(form, error);
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = original;
                    }
                });
            },
        });
    }

    const runBadge = (run) => {
        const unresolved = Number(run.summary?.unresolved || 0);
        const total = Number(run.summary?.discrepancies || 0);
        if (total === 0) return '<span class="status-badge tone-success">Bersih</span>';
        return unresolved > 0 ? '<span class="status-badge tone-danger">Ada Temuan</span>' : '<span class="status-badge tone-success">Temuan Selesai</span>';
    };

    async function renderReconciliation(el, params, ctx) {
        const query = ctx.query;
        const apiQuery = new URLSearchParams();
        if (query.get('page')) apiQuery.set('page', query.get('page'));
        apiQuery.set('per_page', '10');

        const response = await api('/reconciliation?' + apiQuery.toString());
        if (!ctx.isCurrent()) return;
        const rows = response.data || [];

        const body = rows.length ? rows.map((run) => `<tr class="clickable" data-href="#/reconciliation/${run.id}" tabindex="0">
                <td><div class="cell-main mono">${esc(run.code)}</div><div class="cell-sub">${esc(run.runner?.name || 'Sistem / CLI')}</div></td>
                <td><div class="small fw-semibold">${dateOnly(run.period_start)} → ${dateOnly(run.period_end)}</div><div class="cell-sub">${dateTime(run.started_at)}</div></td>
                <td class="text-end"><span class="money">${run.summary?.invoices_checked ?? 0}</span><div class="cell-sub">tagihan</div></td>
                <td class="text-end"><span class="money">${run.summary?.discrepancies ?? 0}</span><div class="cell-sub">temuan</div></td>
                <td class="text-end"><span class="money" style="color:${(run.summary?.unresolved ?? 0) > 0 ? 'var(--coral)' : 'var(--ink)'};">${run.summary?.unresolved ?? 0}</span><div class="cell-sub">belum selesai</div></td>
                <td>${runBadge(run)}</td>
                <td class="text-end"><a href="#/reconciliation/${run.id}" class="btn btn-paper btn-sm" aria-label="Detail rekonsiliasi ${esc(run.code)}"><i class="bi bi-arrow-right"></i></a></td>
            </tr>`).join('') : emptyState(7, 'bi-arrow-left-right', 'Belum ada riwayat rekonsiliasi', 'Jalankan rekonsiliasi pertama untuk memeriksa konsistensi data lintas sistem.');

        el.innerHTML = `
            ${pageHead(
                'Rekonsiliasi',
                'Periksa dan selaraskan status reservasi, tagihan, serta pembayaran lintas Sistem Reservasi dan Sistem Pembayaran.',
                `<button type="button" class="btn btn-lime" id="reconRunBtn"><i class="bi bi-play-fill"></i> Jalankan Rekonsiliasi</button>`
            )}
            <div class="callout mb-4 small fade-in">
                <i class="bi bi-info-circle-fill"></i> Pemeriksaan mencakup: pembayaran <strong>PAID</strong> yang belum tercermin pada tagihan/reservasi, tagihan <strong>PAID</strong> tanpa pembayaran atau dengan nominal tidak cocok, serta tagihan lewat jatuh tempo. Perbaikan otomatis hanya oleh Admin Sistem Pembayaran.
            </div>
            <div class="table-wrap fade-in">
                <div class="table-responsive">
                    <table class="table table-ink align-middle">
                        <thead><tr><th>Kode / Pelaksana</th><th>Periode / Waktu</th><th class="text-end">Diperiksa</th><th class="text-end">Temuan</th><th class="text-end">Belum Selesai</th><th>Hasil</th><th></th></tr></thead>
                        <tbody>${body}</tbody>
                    </table>
                </div>
            </div>
            ${pagination(response.meta, '/reconciliation', query)}`;

        $('#reconRunBtn', el).addEventListener('click', openReconciliationModal);
        bindRowNavigation(el);
    }

    async function renderReconciliationDetail(el, params, ctx) {
        const response = await api(`/reconciliation/${encodeURIComponent(params[0])}`);
        if (!ctx.isCurrent()) return;
        const run = response.data;
        const s = run.summary || {};
        const discrepancies = run.discrepancies || [];

        const kpis = [
            ['Reservasi diperiksa', s.reservations_checked ?? 0, 'bi-calendar2-check', 'var(--blue)'],
            ['Tagihan diperiksa', s.invoices_checked ?? 0, 'bi-receipt', 'var(--gold)'],
            ['Pembayaran diperiksa', s.payments_checked ?? 0, 'bi-credit-card', 'var(--teal)'],
            ['Temuan', s.discrepancies ?? 0, 'bi-exclamation-diamond', 'var(--coral)'],
            ['Belum selesai', s.unresolved ?? 0, 'bi-hourglass-split', 'var(--coral)'],
            ['Cocok', s.matched ?? 0, 'bi-check2-circle', 'var(--lime)'],
        ];

        const discHtml = discrepancies.length ? `<div class="discrepancy-list">${discrepancies.map((d) => `<div class="discrepancy-item ${d.resolved ? 'resolved' : ''}">
                <span class="kpi-icon" style="background:${d.resolved ? 'var(--lime)' : 'var(--coral)'};flex-shrink:0;"><i class="bi ${d.resolved ? 'bi-check2' : 'bi-exclamation-triangle'}"></i></span>
                <div class="flex-grow-1">
                    <span class="di-code">${esc(d.code)}</span>
                    <div class="fw-semibold" style="font-size:.9rem;">${esc(d.message)}</div>
                    <div class="small text-muted-ink mt-1">
                        ${d.entity_type ? `<span class="chip chip-paper me-1">${esc(d.entity_type)}${d.reference ? ' · ' + esc(d.reference) : ''}</span>` : ''}
                        ${d.resolved ? '<span class="status-badge tone-success">Sudah diperbaiki</span>' : '<span class="status-badge tone-danger">Perlu tindak lanjut</span>'}
                    </div>
                </div>
            </div>`).join('')}</div>` : `<div class="callout lime"><i class="bi bi-check-circle-fill"></i> Tidak ada ketidaksesuaian pada periode ini. Semua status konsisten.</div>`;

        el.innerHTML = `
            <div class="mb-3 fade-in"><a href="#/reconciliation" class="btn btn-ghost btn-sm"><i class="bi bi-arrow-left"></i> Kembali ke riwayat rekonsiliasi</a></div>
            ${pageHead(
                `<span class="mono">${esc(run.code)}</span> ${runBadge(run)}`,
                `Periode <strong>${dateOnly(run.period_start)}</strong> s/d <strong>${dateOnly(run.period_end)}</strong> · dijalankan ${dateTime(run.started_at)} oleh ${esc(run.runner?.name || 'Sistem / CLI')} · selesai ${dateTime(run.finished_at)}`,
                s.repair_requested ? `<span class="chip chip-lime"><i class="bi bi-tools"></i> Mode perbaikan</span>` : `<span class="chip chip-paper"><i class="bi bi-file-earmark-text"></i> Mode laporan</span>`
            )}
            <div class="kpi-grid fade-in">
                ${kpis.map(([label, value, icon, color]) => `<div class="kpi-card">
                    <div class="kpi-top"><span class="kpi-label">${esc(label)}</span><span class="kpi-icon" style="background:${color}"><i class="bi ${icon}"></i></span></div>
                    <div class="kpi-value">${value}</div>
                </div>`).join('')}
            </div>
            <div class="panel fade-in">
                <div class="panel-head">
                    <div><h2 class="panel-title">Daftar Temuan</h2><p class="panel-sub">${discrepancies.length} temuan · ${s.repaired ?? 0} diperbaiki · ${s.unresolved ?? 0} belum selesai</p></div>
                </div>
                ${discHtml}
            </div>`;
    }

    /* ---------------------------------------------------------------------
     | View: Integration (logs & system clients)
     |--------------------------------------------------------------------- */
    function openLogDetailModal(log) {
        const pretty = (value) => {
            if (value === null || value === undefined) return '—';
            try { return JSON.stringify(value, null, 2); } catch (error) { return String(value); }
        };
        openModal({
            title: `Detail Log <span class="mono">#${esc(log.id)}</span>`,
            size: 'modal-xl',
            body: `<dl class="info-list mb-3">
                    <div class="info-item"><dt>Waktu</dt><dd>${dateTime(log.created_at)}</dd></div>
                    <div class="info-item"><dt>Sistem / Arah</dt><dd>${esc(log.system)} · ${esc(log.direction)}</dd></div>
                    <div class="info-item"><dt>Endpoint</dt><dd class="mono">${esc(log.method)} ${esc(log.endpoint)}</dd></div>
                    <div class="info-item"><dt>Status</dt><dd>${esc(log.status)} · HTTP ${esc(log.response_status ?? '—')}</dd></div>
                    <div class="info-item"><dt>Signature</dt><dd>${log.signature_valid === null || log.signature_valid === undefined ? '—' : (log.signature_valid ? 'Valid' : 'Invalid')}</dd></div>
                    <div class="info-item"><dt>Durasi / Korelasi</dt><dd>${esc(log.duration_ms ?? '—')} ms · <span class="mono small">${esc(log.correlation_id || '—')}</span></dd></div>
                    ${log.error ? `<div class="info-item full"><dt>Error</dt><dd><code>${esc(log.error)}</code></dd></div>` : ''}
                </dl>
                <div class="small fw-800 text-uppercase text-muted-ink mb-1" style="letter-spacing:.08em;">Request Headers</div>
                <pre class="json-block mb-3">${esc(pretty(log.request_headers))}</pre>
                <div class="small fw-800 text-uppercase text-muted-ink mb-1" style="letter-spacing:.08em;">Request Body</div>
                <pre class="json-block mb-3">${esc(pretty(log.request_body))}</pre>
                <div class="small fw-800 text-uppercase text-muted-ink mb-1" style="letter-spacing:.08em;">Response Body</div>
                <pre class="json-block">${esc(pretty(log.response_body))}</pre>`,
            footer: '<button type="button" class="btn btn-ink" data-bs-dismiss="modal">Tutup</button>',
        });
    }

    function openClientModal(client = null, allScopes = []) {
        const isEdit = client !== null;
        const activeScopes = client ? (client.scopes || []) : [];
        const scopeChecks = allScopes.map((scope) => `<div class="col-sm-6">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="scopes" id="scope_${esc(scope.replace(':', '_'))}" value="${esc(scope)}" ${activeScopes.includes(scope) ? 'checked' : ''}>
                    <label class="form-check-label small fw-semibold mono" for="scope_${esc(scope.replace(':', '_'))}">${esc(scope)}</label>
                </div>
            </div>`).join('');

        const body = `<form id="clientForm" novalidate>
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label" for="cl_name">Nama klien sistem</label>
                    <input type="text" class="form-control" id="cl_name" name="name" value="${esc(client?.name || '')}" maxlength="120" placeholder="mis. Channel OTA Partner" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="cl_client_id">Client ID</label>
                    <input type="text" class="form-control mono" id="cl_client_id" name="client_id" value="${esc(client?.client_id || '')}" maxlength="64" placeholder="mis. ota-partner" ${isEdit ? 'disabled' : 'required'}>
                    <div class="form-text">${isEdit ? 'Client ID tidak dapat diubah.' : 'Huruf kecil, angka, dash/underscore.'}</div>
                </div>
                <div class="col-12">
                    <div class="form-label mb-1">Scopes</div>
                    <div class="surface-soft p-3"><div class="row g-2">${scopeChecks}</div></div>
                    <div class="form-text">Scope <code>payments:callback</code> dan <code>reservations:write</code> memerlukan signing secret HMAC.</div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="cl_ips">Allowed IPs <span class="text-muted-ink fw-normal">(opsional, pisahkan dengan koma; kosong = semua IP)</span></label>
                    <input type="text" class="form-control mono" id="cl_ips" name="allowed_ips" value="${esc((client?.allowed_ips || []).join(', '))}" placeholder="mis. 127.0.0.1, 10.0.0.5">
                </div>
                ${isEdit ? `<div class="col-sm-6">
                    <label class="form-label" for="cl_active">Status</label>
                    <select class="form-select" id="cl_active" name="is_active">
                        <option value="1" ${client.is_active ? 'selected' : ''}>Aktif</option>
                        <option value="0" ${!client.is_active ? 'selected' : ''}>Nonaktif / dicabut</option>
                    </select>
                </div>` : `<div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="cl_secret" name="signing_secret" value="1">
                        <label class="form-check-label small fw-semibold" for="cl_secret">Selalu buat signing secret (otomatis dibuat bila scope callback/notifikasi dipilih)</label>
                    </div>
                </div>`}
            </div>
        </form>`;

        openModal({
            title: isEdit ? `Ubah Klien Sistem <span class="mono">${esc(client.client_id)}</span>` : 'Daftarkan Klien Sistem Baru',
            body,
            size: 'modal-lg',
            footer: `<button type="button" class="btn btn-paper" data-bs-dismiss="modal">Batal</button>
                <button type="submit" form="clientForm" class="btn btn-ink" id="clientSubmit"><i class="bi bi-key"></i> ${isEdit ? 'Simpan Perubahan' : 'Buat Klien & Kredensial'}</button>`,
            onMount(el, modal) {
                const form = $('#clientForm', el);
                const submitBtn = $('#clientSubmit', el);
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const scopes = $$('input[name="scopes"]:checked', el).map((cb) => cb.value);
                    const ips = $('#cl_ips', el).value.split(',').map((s) => s.trim()).filter(Boolean);
                    if (scopes.length === 0) { showFormErrors(form, new ApiError({ message: 'Pilih minimal satu scope.' }, 422)); return; }
                    let payload;
                    if (isEdit) {
                        payload = { name: $('#cl_name', el).value.trim(), scopes, allowed_ips: ips, is_active: $('#cl_active', el).value === '1' };
                    } else {
                        payload = { name: $('#cl_name', el).value.trim(), client_id: $('#cl_client_id', el).value.trim(), scopes, allowed_ips: ips, signing_secret: $('#cl_secret', el).checked };
                    }
                    const original = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="spin"><i class="bi bi-arrow-repeat"></i></span> Menyimpan…';
                    try {
                        const response = isEdit
                            ? await api(`/integration/clients/${client.id}`, { method: 'PUT', body: payload })
                            : await api('/integration/clients', { method: 'POST', body: payload });
                        modal.hide();
                        toast(response.message);
                        if (!isEdit) {
                            showCredentialsModal('Kredensial Klien Sistem Baru', response.data, () => reloadCurrent());
                            // refresh list behind the credentials modal
                            const q = new URLSearchParams(window.location.hash.split('?')[1] || '');
                            q.set('tab', 'clients');
                            window.location.hash = `#/integration?${q.toString()}`;
                        } else {
                            reloadCurrent();
                        }
                    } catch (error) {
                        showFormErrors(form, error);
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = original;
                    }
                });
            },
        });
    }

    async function renderIntegration(el, params, ctx) {
        const query = ctx.query;
        const tab = query.get('tab') === 'clients' ? 'clients' : 'logs';
        const canManagePayments = !!PERM.can_manage_payments;

        const tabs = `<div class="tabs-pill mb-4">
            <a href="#/integration?tab=logs" class="text-decoration-none"><button type="button" class="${tab === 'logs' ? 'active' : ''}"><i class="bi bi-journal-code"></i> Log Integrasi</button></a>
            <a href="#/integration?tab=clients" class="text-decoration-none"><button type="button" class="${tab === 'clients' ? 'active' : ''}"><i class="bi bi-key"></i> Klien Sistem</button></a>
        </div>`;

        if (tab === 'clients') {
            const response = await api('/integration/clients');
            if (!ctx.isCurrent()) return;
            const clients = response.data || [];

            const cards = clients.map((client) => `<div class="col-lg-6">
                    <div class="panel h-100" style="box-shadow:${client.is_active ? '4px 4px 0 var(--ink)' : '4px 4px 0 #b9b2a4'};">
                        <div class="panel-head">
                            <div>
                                <h3 class="panel-title mb-1">${esc(client.name)}</h3>
                                <div class="mono small text-muted-ink">${esc(client.client_id)}</div>
                            </div>
                            ${client.is_active ? '<span class="status-badge tone-success">Aktif</span>' : '<span class="status-badge tone-muted">Dicabut / Nonaktif</span>'}
                        </div>
                        <div class="d-flex flex-wrap gap-1 mb-3">${(client.scopes || []).map((scope) => `<span class="chip chip-paper mono" style="font-size:.68rem;">${esc(scope)}</span>`).join('')}</div>
                        <dl class="info-list mb-3">
                            <div class="info-item"><dt>Prefix API key</dt><dd class="mono">${esc(client.key_prefix || '—')}…</dd></div>
                            <div class="info-item"><dt>Signing secret</dt><dd>${client.has_signing_secret ? '<span class="status-badge tone-success">Tersimpan</span>' : '<span class="status-badge tone-muted">Tidak ada</span>'}</dd></div>
                            <div class="info-item"><dt>Allowed IPs</dt><dd class="mono small">${esc((client.allowed_ips || []).join(', ') || 'Semua IP')}</dd></div>
                            <div class="info-item"><dt>Terakhir digunakan</dt><dd>${dateTime(client.last_used_at)}</dd></div>
                            ${client.revoked_at ? `<div class="info-item full"><dt>Dicabut pada</dt><dd>${dateTime(client.revoked_at)}</dd></div>` : ''}
                        </dl>
                        ${canManagePayments ? `<div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-paper btn-sm" data-edit-client="${client.id}"><i class="bi bi-pencil-square"></i> Ubah</button>
                            <button type="button" class="btn btn-gold btn-sm" data-rotate-client="${client.id}"><i class="bi bi-arrow-repeat"></i> Rotasi Kredensial</button>
                            <button type="button" class="btn btn-coral btn-sm" data-revoke-client="${client.id}" ${client.is_active ? '' : 'disabled'}><i class="bi bi-slash-circle"></i> Cabut Akses</button>
                        </div>` : '<div class="form-text"><i class="bi bi-lock"></i> Pengelolaan kredensial hanya oleh Admin Sistem Pembayaran.</div>'}
                    </div>
                </div>`).join('');

            el.innerHTML = `
                ${pageHead('Integrasi Sistem', 'Kelola kredensial klien sistem (API key + scope + signing secret) dan pantau lalu lintas integrasi antar sistem.', canManagePayments ? `<button type="button" class="btn btn-lime" id="clientNewBtn"><i class="bi bi-plus-lg"></i> Klien Sistem Baru</button>` : '')}
                ${tabs}
                <div class="row g-4 fade-in">${cards || `<div class="col-12"><div class="surface">${emptyBox('bi-key', 'Belum ada klien sistem', 'Daftarkan klien sistem untuk mengaktifkan integrasi mesin-ke-mesin.')}</div></div>`}</div>`;

            const newBtn = $('#clientNewBtn', el);
            if (newBtn) newBtn.addEventListener('click', () => openClientModal(null, META.system_scopes));

            $$('[data-edit-client]', el).forEach((btn) => btn.addEventListener('click', () => {
                const client = clients.find((item) => String(item.id) === btn.dataset.editClient);
                if (client) openClientModal(client, META.system_scopes);
            }));

            $$('[data-rotate-client]', el).forEach((btn) => btn.addEventListener('click', () => {
                const client = clients.find((item) => String(item.id) === btn.dataset.rotateClient);
                if (!client) return;
                confirmModal({
                    title: 'Rotasi Kredensial Klien?',
                    message: `API key dan signing secret lama milik <strong>${esc(client.name)}</strong> akan langsung tidak berlaku. Klien harus segera memakai kredensial baru. Lanjutkan?`,
                    confirmLabel: 'Rotasi Sekarang',
                    tone: 'gold',
                    onConfirm: async () => {
                        const res = await api(`/integration/clients/${client.id}/rotate`, { method: 'POST' });
                        toast(res.message);
                        showCredentialsModal('Kredensial Baru', res.data, () => reloadCurrent());
                    },
                });
            }));

            $$('[data-revoke-client]', el).forEach((btn) => btn.addEventListener('click', () => {
                const client = clients.find((item) => String(item.id) === btn.dataset.revokeClient);
                if (!client) return;
                confirmModal({
                    title: 'Cabut Akses Klien Sistem?',
                    message: `Klien <strong>${esc(client.name)}</strong> (<code>${esc(client.client_id)}</code>) tidak akan bisa memanggil API lagi sampai diaktifkan kembali.`,
                    confirmLabel: 'Cabut Akses',
                    tone: 'coral',
                    onConfirm: async () => {
                        const res = await api(`/integration/clients/${client.id}/revoke`, { method: 'POST' });
                        toast(res.message);
                        reloadCurrent();
                    },
                });
            }));
            return;
        }

        // Logs tab
        const apiQuery = new URLSearchParams();
        ['search', 'system', 'status', 'direction', 'page'].forEach((key) => { if (query.get(key)) apiQuery.set(key, query.get(key)); });
        apiQuery.set('per_page', '15');
        const response = await api('/integration/logs?' + apiQuery.toString());
        if (!ctx.isCurrent()) return;
        const logs = response.data || [];

        const rows = logs.length ? logs.map((log) => `<tr>
                <td><div class="small fw-semibold">${dateTime(log.created_at).replace(' WITA', '')}</div><div class="cell-sub">${esc(log.duration_ms ?? '—')} ms</div></td>
                <td><span class="chip chip-paper mono" style="font-size:.68rem;">${esc(log.system)}</span><div class="cell-sub mt-1">${esc(log.direction)}</div></td>
                <td><div class="small fw-bold mono">${esc(log.method)} ${esc(log.endpoint)}</div><div class="cell-sub mono">${esc(log.correlation_id ? log.correlation_id.slice(0, 18) + '…' : '')}</div></td>
                <td><span class="mono fw-bold">${esc(log.response_status ?? '—')}</span></td>
                <td>${log.status === 'success' ? '<span class="status-badge tone-success">success</span>' : '<span class="status-badge tone-danger">' + esc(log.status || 'error') + '</span>'}${log.error ? `<div class="cell-sub mono mt-1">${esc(log.error)}</div>` : ''}</td>
                <td>${log.signature_valid === null || log.signature_valid === undefined ? '<span class="text-muted-ink">—</span>' : (log.signature_valid ? '<span class="status-badge tone-success">Valid</span>' : '<span class="status-badge tone-danger">Invalid</span>')}</td>
                <td class="text-end"><button type="button" class="btn btn-paper btn-sm" data-log="${log.id}" aria-label="Lihat detail log ${log.id}"><i class="bi bi-code-square"></i> Detail</button></td>
            </tr>`).join('') : `<tr><td colspan="7">${emptyBox('bi-journal-code', 'Tidak ada log integrasi', 'Lalu lintas integrasi antar sistem akan tercatat di sini.')}</td></tr>`;

        el.innerHTML = `
            ${pageHead('Integrasi Sistem', 'Pantau setiap panggilan API antar sistem: request, response, signature, dan korelasi.', '')}
            ${tabs}
            <form class="filter-bar" id="filterForm">
                <div class="filter-field search">
                    <label class="form-label visually-hidden" for="lf_search">Cari log</label>
                    <input type="search" class="form-control" id="lf_search" name="search" value="${esc(query.get('search') || '')}" placeholder="Cari endpoint, error, sistem…">
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="lf_system">Sistem</label>
                    <select class="form-select" id="lf_system" name="system">
                        <option value="">Semua sistem</option>
                        <option value="reservation-system" ${query.get('system') === 'reservation-system' ? 'selected' : ''}>reservation-system</option>
                        <option value="payment-gateway" ${query.get('system') === 'payment-gateway' ? 'selected' : ''}>payment-gateway</option>
                        <option value="payment-inbound" ${query.get('system') === 'payment-inbound' ? 'selected' : ''}>payment-inbound</option>
                    </select>
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="lf_status">Status</label>
                    <select class="form-select" id="lf_status" name="status">
                        <option value="">Semua status</option>
                        <option value="success" ${query.get('status') === 'success' ? 'selected' : ''}>success</option>
                        <option value="rejected" ${query.get('status') === 'rejected' ? 'selected' : ''}>rejected</option>
                    </select>
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="lf_direction">Arah</label>
                    <select class="form-select" id="lf_direction" name="direction">
                        <option value="">Semua arah</option>
                        <option value="inbound" ${query.get('direction') === 'inbound' ? 'selected' : ''}>inbound</option>
                        <option value="outbound" ${query.get('direction') === 'outbound' ? 'selected' : ''}>outbound</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-ink btn-sm"><i class="bi bi-funnel"></i> Terapkan</button>
                <a href="#/integration?tab=logs" class="btn btn-ghost btn-sm">Reset</a>
            </form>
            <div class="table-wrap fade-in">
                <div class="table-responsive">
                    <table class="table table-ink align-middle">
                        <thead><tr><th>Waktu</th><th>Sistem / Arah</th><th>Endpoint</th><th>HTTP</th><th>Status</th><th>Signature</th><th></th></tr></thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>
            </div>
            ${pagination(response.meta, '/integration', query)}`;

        bindFilters($('#filterForm', el), '/integration');
        $$('[data-log]', el).forEach((btn) => btn.addEventListener('click', () => {
            const log = logs.find((item) => String(item.id) === btn.dataset.log);
            if (log) openLogDetailModal(log);
        }));
    }

    /* ---------------------------------------------------------------------
     | View: Audit log
     |--------------------------------------------------------------------- */
    async function renderAudit(el, params, ctx) {
        const query = ctx.query;
        const apiQuery = new URLSearchParams();
        ['search', 'actor_type', 'page'].forEach((key) => { if (query.get(key)) apiQuery.set(key, query.get(key)); });
        apiQuery.set('per_page', '20');

        const response = await api('/audit-logs?' + apiQuery.toString());
        if (!ctx.isCurrent()) return;
        const logs = response.data || [];

        const rows = logs.length ? logs.map((log) => `<tr>
                <td><div class="small fw-semibold">${dateTime(log.created_at).replace(' WITA', '')}</div><div class="cell-sub mono">${esc(log.ip_address || '—')}</div></td>
                <td><div class="small fw-bold">${esc(log.actor_name || '—')}</div><div class="cell-sub">${esc(log.actor_type || '—')}${log.actor_id ? ' #' + esc(log.actor_id) : ''}</div></td>
                <td><span class="chip chip-paper mono" style="font-size:.67rem;">${esc(log.action)}</span></td>
                <td><div class="small" style="max-width:34rem;">${esc(log.description)}</div></td>
                <td><div class="small mono">${esc(log.subject_type || '—')}${log.subject_id ? ' #' + esc(log.subject_id) : ''}</div></td>
                <td class="text-end">${log.metadata && Object.keys(log.metadata).length ? `<button type="button" class="btn btn-paper btn-sm" data-audit="${log.id}" aria-label="Lihat metadata audit ${log.id}"><i class="bi bi-braces"></i></button>` : ''}</td>
            </tr>`).join('') : emptyState(6, 'bi-journal-text', 'Tidak ada log audit', 'Aktivitas pengguna dan sistem akan tercatat di sini.');

        el.innerHTML = `
            ${pageHead('Audit Log', 'Jejak audit seluruh aksi penting: autentikasi, perubahan reservasi & kamar, tagihan, pembayaran, callback, rekonsiliasi, dan kredensial integrasi.', '')}
            <form class="filter-bar" id="filterForm">
                <div class="filter-field search">
                    <label class="form-label visually-hidden" for="af_search">Cari audit</label>
                    <input type="search" class="form-control" id="af_search" name="search" value="${esc(query.get('search') || '')}" placeholder="Cari aksi, deskripsi, nama aktor…">
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="af_actor">Tipe aktor</label>
                    <select class="form-select" id="af_actor" name="actor_type">
                        <option value="">Semua aktor</option>
                        <option value="user" ${query.get('actor_type') === 'user' ? 'selected' : ''}>Pengguna (user)</option>
                        <option value="system" ${query.get('actor_type') === 'system' ? 'selected' : ''}>Sistem (system)</option>
                        <option value="client" ${query.get('actor_type') === 'client' ? 'selected' : ''}>Klien sistem (client)</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-ink btn-sm"><i class="bi bi-funnel"></i> Terapkan</button>
                <a href="#/audit" class="btn btn-ghost btn-sm">Reset</a>
            </form>
            <div class="table-wrap fade-in">
                <div class="table-responsive">
                    <table class="table table-ink align-middle">
                        <thead><tr><th>Waktu / IP</th><th>Aktor</th><th>Aksi</th><th>Deskripsi</th><th>Subjek</th><th></th></tr></thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>
            </div>
            ${pagination(response.meta, '/audit', query)}`;

        bindFilters($('#filterForm', el), '/audit');
        $$('[data-audit]', el).forEach((btn) => btn.addEventListener('click', () => {
            const log = logs.find((item) => String(item.id) === btn.dataset.audit);
            if (!log) return;
            let meta = '';
            try { meta = JSON.stringify(log.metadata, null, 2); } catch (error) { meta = String(log.metadata); }
            openModal({
                title: `Metadata Audit <span class="mono">#${esc(log.id)}</span>`,
                size: 'modal-lg',
                body: `<dl class="info-list mb-3">
                        <div class="info-item"><dt>Aksi</dt><dd class="mono">${esc(log.action)}</dd></div>
                        <div class="info-item"><dt>Aktor</dt><dd>${esc(log.actor_name || '—')} (${esc(log.actor_type || '—')})</dd></div>
                        <div class="info-item full"><dt>Deskripsi</dt><dd>${esc(log.description)}</dd></div>
                    </dl>
                    <pre class="json-block">${esc(meta)}</pre>`,
                footer: '<button type="button" class="btn btn-ink" data-bs-dismiss="modal">Tutup</button>',
            });
        }));
    }

    /* ---------------------------------------------------------------------
     | View: Team & roles
     |--------------------------------------------------------------------- */
    async function renderTeam(el, params, ctx) {
        const query = ctx.query;
        const apiQuery = new URLSearchParams();
        ['search', 'role'].forEach((key) => { if (query.get(key)) apiQuery.set(key, query.get(key)); });
        apiQuery.set('per_page', '100');

        const response = await api('/users?' + apiQuery.toString());
        if (!ctx.isCurrent()) return;
        const users = response.data || [];

        const permChips = (user) => {
            const p = user.permissions || {};
            const chips = [];
            if (p.is_staff) chips.push(['Staf hotel', 'chip-paper']);
            if (p.can_manage_reservations) chips.push(['Kelola kamar & reservasi', 'chip-teal']);
            if (p.can_manage_payments) chips.push(['Kelola pembayaran & integrasi', 'chip-coral']);
            if (p.can_view_management) chips.push(['Rekonsiliasi & audit', 'chip-blue']);
            if (!p.is_staff) chips.push(['Hanya data milik sendiri', 'chip-lime']);
            return chips.map(([label, cls]) => `<span class="chip ${cls}">${esc(label)}</span>`).join('');
        };

        const cards = users.map((user) => `<div class="col-md-6 col-xl-4">
                <div class="panel h-100 fade-in">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="avatar-circle" style="width:52px;height:52px;font-size:1rem;">${esc(user.initials)}</span>
                        <div class="overflow-hidden">
                            <div class="font-display fw-bold text-truncate" style="font-size:1.05rem;">${esc(user.name)}${user.id === USER.id ? ' <span class="chip chip-lime" style="padding:.05rem .4rem;font-size:.6rem;">Anda</span>' : ''}</div>
                            <div class="small text-muted-ink text-truncate">${esc(user.email)}</div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="chip chip-ink">${esc(user.role_label)}</span>
                        ${user.is_active ? '<span class="status-badge tone-success">Aktif</span>' : '<span class="status-badge tone-danger">Nonaktif</span>'}
                    </div>
                    <div class="small text-muted-ink mb-3"><i class="bi bi-telephone"></i> ${esc(user.phone || 'Belum ada nomor telepon')}</div>
                    <div class="d-flex flex-wrap gap-1 mb-3">${permChips(user)}</div>
                    <div class="form-text mt-auto">Terdaftar ${dateOnly(user.created_at)}</div>
                </div>
            </div>`).join('');

        el.innerHTML = `
            ${pageHead('Tim &amp; Peran', 'Daftar pengguna dan staf hotel beserta peran dan batas aksesnya. Akun demo memakai kata sandi <code>password</code>.', '')}
            <form class="filter-bar" id="filterForm">
                <div class="filter-field search">
                    <label class="form-label visually-hidden" for="tf_search">Cari pengguna</label>
                    <input type="search" class="form-control" id="tf_search" name="search" value="${esc(query.get('search') || '')}" placeholder="Cari nama atau email…">
                </div>
                <div class="filter-field">
                    <label class="form-label visually-hidden" for="tf_role">Peran</label>
                    <select class="form-select" id="tf_role" name="role">${options(META.roles, query.get('role'), 'Semua peran')}</select>
                </div>
                <button type="submit" class="btn btn-ink btn-sm"><i class="bi bi-funnel"></i> Terapkan</button>
                <a href="#/team" class="btn btn-ghost btn-sm">Reset</a>
                <span class="chip chip-paper ms-auto"><i class="bi bi-people"></i> ${users.length} pengguna</span>
            </form>
            <div class="row g-4">${cards || `<div class="col-12"><div class="surface">${emptyBox('bi-people', 'Tidak ada pengguna ditemukan', 'Ubah filter pencarian.')}</div></div>`}</div>`;

        bindFilters($('#filterForm', el), '/team');
    }

    /* ---------------------------------------------------------------------
     | Router & app bootstrap
     |--------------------------------------------------------------------- */
    const routes = [
        { re: /^\/?$/, nav: 'dashboard', crumb: 'Aruna · Workspace', title: 'Dashboard', render: renderDashboard },
        { re: /^\/reservations$/, nav: 'reservations', crumb: 'Operasional · Reservasi', title: 'Reservasi', render: renderReservations },
        { re: /^\/reservations\/([^/]+)$/, nav: 'reservations', crumb: 'Operasional · Reservasi', title: 'Detail Reservasi', render: renderReservationDetail },
        { re: /^\/rooms$/, nav: 'rooms', crumb: 'Operasional · Kamar', title: 'Kamar & Tarif', render: renderRooms },
        { re: /^\/invoices$/, nav: 'invoices', crumb: 'Keuangan · Tagihan', title: 'Tagihan', render: renderInvoices },
        { re: /^\/invoices\/([^/]+)$/, nav: 'invoices', crumb: 'Keuangan · Tagihan', title: 'Detail Tagihan', render: renderInvoiceDetail },
        { re: /^\/payments$/, nav: 'payments', crumb: 'Keuangan · Pembayaran', title: 'Pembayaran', render: renderPayments },
        { re: /^\/payments\/([^/]+)$/, nav: 'payments', crumb: 'Keuangan · Pembayaran', title: 'Detail Pembayaran', render: renderPaymentDetail },
        { re: /^\/reconciliation$/, nav: 'reconciliation', crumb: 'Sistem & Kontrol · Rekonsiliasi', title: 'Rekonsiliasi', render: renderReconciliation, guard: () => !!PERM.can_view_management, guardMessage: 'Halaman rekonsiliasi hanya dapat diakses oleh Manajemen Hotel, Admin Sistem Reservasi, dan Admin Sistem Pembayaran.' },
        { re: /^\/reconciliation\/([^/]+)$/, nav: 'reconciliation', crumb: 'Sistem & Kontrol · Rekonsiliasi', title: 'Detail Rekonsiliasi', render: renderReconciliationDetail, guard: () => !!PERM.can_view_management, guardMessage: 'Halaman rekonsiliasi hanya dapat diakses oleh Manajemen Hotel, Admin Sistem Reservasi, dan Admin Sistem Pembayaran.' },
        { re: /^\/integration$/, nav: 'integration', crumb: 'Sistem & Kontrol · Integrasi', title: 'Integrasi Sistem', render: renderIntegration, guard: () => !!(PERM.can_manage_payments || PERM.can_view_management), guardMessage: 'Halaman integrasi hanya dapat diakses oleh Admin Sistem Pembayaran dan Manajemen Hotel.' },
        { re: /^\/audit$/, nav: 'audit', crumb: 'Sistem & Kontrol · Audit Log', title: 'Audit Log', render: renderAudit, guard: () => !!PERM.can_view_management, guardMessage: 'Audit log hanya dapat diakses oleh Manajemen Hotel, Admin Sistem Reservasi, dan Admin Sistem Pembayaran.' },
        { re: /^\/team$/, nav: 'team', crumb: 'Aruna · Tim', title: 'Tim & Peran', render: renderTeam },
    ];

    function setTopbar(crumb, title) {
        const crumbEl = document.getElementById('topbarCrumb');
        const titleEl = document.getElementById('topbarTitle');
        if (crumbEl) crumbEl.textContent = crumb;
        if (titleEl) titleEl.textContent = title;
    }

    function errorHtml(message) {
        return `<div class="role-lock fade-in">
            <span class="lock-icon" style="background:var(--coral);"><i class="bi bi-cloud-slash"></i></span>
            <h2 class="mb-2" style="font-size:1.4rem;">Gagal memuat data</h2>
            <p class="text-muted-ink mb-3">${esc(message || 'Terjadi kesalahan saat menghubungi server.')}</p>
            <button type="button" class="btn btn-ink" id="retryBtn"><i class="bi bi-arrow-clockwise"></i> Coba Lagi</button>
        </div>`;
    }

    function notFoundHtml(message) {
        return `<div class="role-lock fade-in">
            <span class="lock-icon"><i class="bi bi-search"></i></span>
            <h2 class="mb-2" style="font-size:1.4rem;">Data tidak ditemukan</h2>
            <p class="text-muted-ink mb-3">${esc(message || 'Data yang Anda cari tidak tersedia atau bukan milik Anda.')}</p>
            <a href="#/" class="btn btn-ink"><i class="bi bi-house-door"></i> Kembali ke Dashboard</a>
        </div>`;
    }

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.remove('show');
    }

    async function router() {
        if (activeCleanup) {
            try { activeCleanup(); } catch (error) { /* ignore */ }
            activeCleanup = null;
        }
        const seq = ++navSeq;
        const raw = window.location.hash.replace(/^#/, '') || '/';
        const [pathRaw, queryPart = ''] = raw.split('?');
        const path = pathRaw.startsWith('/') ? pathRaw : '/' + pathRaw;
        const query = new URLSearchParams(queryPart);

        let route = null;
        let match = null;
        for (const candidate of routes) {
            const m = candidate.re.exec(path);
            if (m) { route = candidate; match = m; break; }
        }

        $$('.side-link[data-nav]').forEach((link) => link.classList.toggle('active', !!route && link.dataset.nav === route.nav));
        closeSidebar();

        if (!route) {
            setTopbar('Aruna · Tidak ditemukan', 'Halaman tidak ditemukan');
            document.title = `Tidak ditemukan — ${META.app_name}`;
            appView.innerHTML = notFoundHtml(`Rute ${path} tidak dikenali oleh dashboard.`);
            return;
        }

        setTopbar(route.crumb, route.title);
        document.title = `${route.title} — ${META.app_name}`;

        if (route.guard && !route.guard()) {
            appView.innerHTML = lockHtml(route.guardMessage);
            return;
        }

        appView.innerHTML = skeletonPage();
        window.scrollTo({ top: 0, behavior: 'auto' });

        const ctx = { query, path, isCurrent: () => seq === navSeq };
        try {
            await route.render(appView, match.slice(1), ctx);
        } catch (error) {
            if (seq !== navSeq) return;
            if (error instanceof ApiError && error.status === 401) return;
            if (error instanceof ApiError && error.status === 403) { appView.innerHTML = lockHtml(error.message); return; }
            if (error instanceof ApiError && error.status === 404) { appView.innerHTML = notFoundHtml(error.message); return; }
            appView.innerHTML = errorHtml(error && error.message ? error.message : null);
            const retry = document.getElementById('retryBtn');
            if (retry) retry.addEventListener('click', () => router());
        }
    }

    /* Sidebar (mobile) */
    const menuToggle = document.getElementById('menuToggle');
    if (menuToggle) {
        menuToggle.addEventListener('click', () => {
            sidebar.classList.add('open');
            backdrop.classList.add('show');
        });
    }
    if (backdrop) backdrop.addEventListener('click', closeSidebar);
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') closeSidebar(); });

    /* Hide nav items the user cannot access */
    $$('[data-perm]').forEach((node) => {
        const perm = node.dataset.perm;
        const visible = perm === 'management' ? !!PERM.can_view_management
            : perm === 'integration' ? !!(PERM.can_manage_payments || PERM.can_view_management)
            : true;
        if (!visible) node.style.display = 'none';
    });

    /* Topbar clock (Asia/Makassar) */
    const clockEl = document.getElementById('topbarClock');
    if (clockEl) {
        const tick = () => {
            const now = new Date();
            const formatted = new Intl.DateTimeFormat('id-ID', {
                timeZone: META.timezone || 'Asia/Makassar', weekday: 'short', day: 'numeric', month: 'short',
                hour: '2-digit', minute: '2-digit', second: '2-digit',
            }).format(now);
            clockEl.innerHTML = `<i class="bi bi-clock"></i> ${esc(formatted)} WITA`;
        };
        tick();
        setInterval(tick, 1000);
    }

    window.addEventListener('hashchange', router);
    router();
})();
