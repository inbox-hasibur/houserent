/**
 * HouseRent (houserent.app) - Client-Side Interactions (Vanilla JS)
 *
 * Handles:
 *   1. Cascading location dropdowns ([data-location-chain]) via core/ajax.php
 *   2. Direct dial tracking ([data-track-phone]) & one-tap copy ([data-copy-phone])
 *   3. Mobile filter drawer toggle ([data-filter-toggle])
 *   4. Details photo gallery thumbnail switcher ([data-gallery-thumb])
 *   5. Live signboard photo preview & OCR auto-fill ([data-signboard-input], [data-ocr-scan-btn])
 *   6. Mark Rented, Report Vacant Again & Co-Tenant Team-Up AJAX actions
 */

document.addEventListener('DOMContentLoaded', () => {
    initCascadingLocations();
    initPhoneDialAndCopy();
    initMobileFilterToggle();
    initGalleryThumbnails();
    initSignboardUploadAndOcr();
    initStatusReportActions();
    initTeamUpActions();
});

/**
 * Wires Country -> Division -> City -> Area cascading selects inside [data-location-chain].
 */
function initCascadingLocations() {
    const chains = document.querySelectorAll('[data-location-chain]');

    chains.forEach((chain) => {
        const ajaxUrl = chain.dataset.ajaxUrl || 'core/ajax.php';
        const levels  = ['country', 'division', 'city', 'area'];
        const selects = levels.map((lvl) => chain.querySelector(`[data-location-level="${lvl}"]`));

        selects.forEach((selectEl, index) => {
            if (!selectEl) {
                return;
            }

            selectEl.addEventListener('change', async () => {
                for (let i = index + 1; i < selects.length; i++) {
                    const child = selects[i];
                    if (child) {
                        const placeholder = child.dataset.placeholder || 'All';
                        resetLocationSelect(child, placeholder, true);
                    }
                }

                const parentId   = selectEl.value;
                const nextSelect = selects[index + 1];
                if (!parentId || !nextSelect) {
                    return;
                }

                const nextPlaceholder = nextSelect.dataset.placeholder || 'All';
                resetLocationSelect(nextSelect, 'Loading...', true);

                try {
                    const url = `${ajaxUrl}?action=locations&parent_id=${encodeURIComponent(parentId)}`;
                    const res = await fetch(url, { headers: { Accept: 'application/json' } });
                    const data = await res.json();

                    if (!res.ok || !data.ok || !Array.isArray(data.locations)) {
                        resetLocationSelect(nextSelect, nextPlaceholder, true);
                        return;
                    }

                    resetLocationSelect(nextSelect, nextPlaceholder, data.locations.length === 0);
                    data.locations.forEach((loc) => {
                        const opt = document.createElement('option');
                        opt.value = String(loc.id);
                        opt.textContent = String(loc.name);
                        nextSelect.appendChild(opt);
                    });
                } catch (err) {
                    resetLocationSelect(nextSelect, nextPlaceholder, true);
                }
            });
        });
    });
}

/**
 * Replaces options in a location <select> safely without innerHTML injection.
 */
function resetLocationSelect(selectEl, placeholderText, isDisabled) {
    selectEl.innerHTML = '';
    const defaultOpt = document.createElement('option');
    defaultOpt.value = '';
    defaultOpt.textContent = placeholderText;
    selectEl.appendChild(defaultOpt);
    selectEl.disabled = isDisabled;
}

/**
 * Tracks phone_views in background when dialing tel: and copies numbers on tap.
 */
function initPhoneDialAndCopy() {
    document.addEventListener('click', async (event) => {
        const dialLink = event.target.closest('[data-track-phone]');
        if (dialLink && !dialLink.dataset.tracked) {
            dialLink.dataset.tracked = '1';
            const listingId = dialLink.dataset.listingId;
            const ajaxUrl   = dialLink.dataset.ajaxUrl || 'core/ajax.php';
            if (listingId) {
                const params = new URLSearchParams({ action: 'reveal_phone', listing_id: listingId });
                if (navigator.sendBeacon) {
                    navigator.sendBeacon(ajaxUrl, params);
                } else {
                    fetch(ajaxUrl, {
                        method: 'POST',
                        keepalive: true,
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                        body: params.toString(),
                    }).catch(() => {});
                }
            }
            return;
        }

        const copyBtn = event.target.closest('[data-copy-phone]');
        if (!copyBtn) {
            return;
        }

        const phone = copyBtn.dataset.copyPhone || '';
        if (!phone) {
            return;
        }

        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(phone);
            } else {
                const temp = document.createElement('textarea');
                temp.value = phone;
                temp.style.position = 'fixed';
                temp.style.opacity = '0';
                document.body.appendChild(temp);
                temp.select();
                document.execCommand('copy');
                temp.remove();
            }

            const labelEl = copyBtn.querySelector('[data-copy-label]');
            if (labelEl) {
                const orig = labelEl.textContent;
                labelEl.textContent = 'Copied!';
                window.setTimeout(() => {
                    labelEl.textContent = orig;
                }, 1600);
            }
        } catch (err) {
            // Silently ignore clipboard restrictions
        }
    });
}

/**
 * Toggles the sidebar filter panel on mobile viewports (< 820px).
 */
function initMobileFilterToggle() {
    const toggleBtn   = document.querySelector('[data-filter-toggle]');
    const filterPanel = document.querySelector('[data-filter-panel]');
    if (!toggleBtn || !filterPanel) {
        return;
    }

    toggleBtn.addEventListener('click', () => {
        const isOpen = filterPanel.classList.toggle('is-open');
        toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        toggleBtn.textContent = isOpen ? 'Hide Filters' : 'Show Filters';
    });
}

/**
 * Switches the main photo on details.php when clicking gallery thumbnails.
 */
function initGalleryThumbnails() {
    const mainImg = document.querySelector('[data-gallery-main]');
    const caption = document.querySelector('[data-gallery-caption]');
    const thumbs  = document.querySelectorAll('[data-gallery-thumb]');

    if (!mainImg || thumbs.length === 0) {
        return;
    }

    thumbs.forEach((thumb) => {
        thumb.addEventListener('click', () => {
            const fullSrc = thumb.dataset.fullSrc;
            if (!fullSrc) {
                return;
            }

            mainImg.src = fullSrc;
            mainImg.alt = thumb.dataset.fullAlt || mainImg.alt;
            if (caption) {
                caption.textContent = thumb.dataset.fullCaption || '';
            }

            thumbs.forEach((item) => item.classList.remove('is-selected'));
            thumb.classList.add('is-selected');
        });
    });
}

/**
 * Shows live signboard image preview and triggers core/ajax.php?action=ocr_scan.
 */
function initSignboardUploadAndOcr() {
    const fileInput  = document.querySelector('[data-signboard-input]');
    const previewBox = document.querySelector('[data-signboard-preview]');
    const previewImg = document.querySelector('[data-signboard-preview-img]');
    const scanBtn    = document.querySelector('[data-ocr-scan-btn]');
    const statusBox  = document.querySelector('[data-ocr-status]');
    const phoneInput = document.querySelector('[data-ocr-phone]');
    const rentInput  = document.querySelector('[data-ocr-rent]');
    const catRadios  = document.querySelectorAll('[data-ocr-category]');
    const catSelect  = document.querySelector('select[data-ocr-category]');

    if (!fileInput) {
        return;
    }

    let currentObjectUrl = null;

    fileInput.addEventListener('change', () => {
        const file = fileInput.files && fileInput.files[0];

        if (currentObjectUrl) {
            URL.revokeObjectURL(currentObjectUrl);
            currentObjectUrl = null;
        }

        if (!file) {
            if (previewBox) {
                previewBox.hidden = true;
            }
            if (scanBtn) {
                scanBtn.disabled = true;
            }
            return;
        }

        if (file.size > 5 * 1024 * 1024) {
            setInlineStatus(statusBox, 'error', 'Image exceeds 5 MB limit. Please select a smaller photo.');
            fileInput.value = '';
            if (previewBox) {
                previewBox.hidden = true;
            }
            if (scanBtn) {
                scanBtn.disabled = true;
            }
            return;
        }

        if (previewBox && previewImg) {
            currentObjectUrl = URL.createObjectURL(file);
            previewImg.src = currentObjectUrl;
            previewBox.hidden = false;
        }

        if (scanBtn) {
            scanBtn.disabled = false;
        }
        setInlineStatus(statusBox, 'info', 'Photo ready. Click "Scan Phone from Signboard" or enter details manually.');
    });

    if (!scanBtn) {
        return;
    }

    scanBtn.addEventListener('click', async () => {
        const file = fileInput.files && fileInput.files[0];
        if (!file) {
            setInlineStatus(statusBox, 'warning', 'Choose a signboard photo first.');
            return;
        }

        const ajaxUrl      = scanBtn.dataset.ajaxUrl || 'core/ajax.php';
        const csrfToken    = scanBtn.dataset.csrf || '';
        const originalText = scanBtn.textContent;

        scanBtn.disabled = true;
        scanBtn.textContent = 'Scanning signboard...';
        setInlineStatus(statusBox, 'info', 'Scanning image for phone number and rent clues...');

        try {
            const formData = new FormData();
            formData.append('action', 'ocr_scan');
            formData.append('csrf_token', csrfToken);
            formData.append('signboard_photo', file);

            const res  = await fetch(ajaxUrl, { method: 'POST', body: formData });
            const data = await res.json();

            if (!res.ok || !data.ok) {
                throw new Error(data.error || 'OCR scan failed.');
            }

            if (data.phone && phoneInput) {
                phoneInput.value = String(data.phone);
            }
            if (data.rent && rentInput && !rentInput.value) {
                rentInput.value = String(data.rent);
            }
            if (data.category) {
                if (catSelect && !catSelect.dataset.userChanged) {
                    catSelect.value = String(data.category);
                } else if (catRadios.length > 0) {
                    const targetRadio = Array.from(catRadios).find((r) => r.value === String(data.category));
                    const userPicked  = Array.from(catRadios).some((r) => r.dataset.userChanged === '1');
                    if (targetRadio && !userPicked) {
                        targetRadio.checked = true;
                    }
                }
            }

            const type = data.phone ? 'success' : 'warning';
            setInlineStatus(statusBox, type, data.message || 'Scan completed.');
        } catch (err) {
            setInlineStatus(statusBox, 'warning', (err && err.message) ? err.message : 'OCR unavailable. Please enter phone manually.');
        } finally {
            scanBtn.disabled = false;
            scanBtn.textContent = originalText;
        }
    });

    if (catSelect) {
        catSelect.addEventListener('change', () => {
            catSelect.dataset.userChanged = '1';
        });
    }
    catRadios.forEach((radio) => {
        radio.addEventListener('change', () => {
            radio.dataset.userChanged = '1';
        });
    });
}

/**
 * Handles "Mark as Rented" (index.php & details.php) and "Report Vacant Again" (details.php).
 */
function initStatusReportActions() {
    // Quick Mark Rented button on index.php cards (updates card in place)
    document.addEventListener('click', async (event) => {
        const btn = event.target.closest('[data-mark-rented-card]');
        if (!btn || btn.disabled) {
            return;
        }

        if (!window.confirm('Mark this listing as rented and move it to the grayed-out archive?')) {
            return;
        }

        const ajaxUrl      = btn.dataset.ajaxUrl || 'core/ajax.php';
        const originalText = btn.textContent;
        btn.disabled       = true;
        btn.textContent    = 'Updating...';

        try {
            const data = await postAjaxForm(ajaxUrl, {
                action: 'mark_rented',
                listing_id: btn.dataset.listingId || '',
                csrf_token: btn.dataset.csrf || '',
                note: 'Reported rented from browse feed',
            });

            const card = btn.closest('.listing-card');
            if (card) {
                card.classList.add('is-grayed');
                const statusPill = card.querySelector('[data-status-pill]');
                if (statusPill) {
                    statusPill.className = 'pill pill-grayed';
                    statusPill.textContent = data.badge_text || 'Marked rented Just now';
                }
            }
            btn.remove();
        } catch (err) {
            btn.disabled = false;
            btn.textContent = originalText;
            window.alert((err && err.message) ? err.message : 'Could not update listing status.');
        }
    });

    // Status Report forms on details.php ([data-status-form])
    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-status-form]');
        if (!form) {
            return;
        }
        event.preventDefault();

        const ajaxUrl   = form.dataset.ajaxUrl || 'core/ajax.php';
        const statusBox = form.querySelector('[data-form-status]');
        const submitBtn = form.querySelector('button[type="submit"]');
        const origText  = submitBtn ? submitBtn.textContent : '';

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting...';
        }

        try {
            const formData = new FormData(form);
            const params   = new URLSearchParams(formData);
            const data     = await postAjaxForm(ajaxUrl, params);

            setInlineStatus(statusBox, 'success', data.message || 'Submitted.');
            if (formData.get('action') === 'mark_rented') {
                window.setTimeout(() => window.location.reload(), 650);
            } else if (submitBtn) {
                submitBtn.textContent = 'Reported';
            }
        } catch (err) {
            setInlineStatus(statusBox, 'error', (err && err.message) ? err.message : 'Action failed.');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = origText;
            }
        }
    });
}

/**
 * Handles Co-Tenant Team-Up create, join request, and accept/decline actions on details.php.
 */
function initTeamUpActions() {
    // Create Team-Up or Join Team-Up form submission
    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-teamup-form]');
        if (!form) {
            return;
        }
        event.preventDefault();

        const ajaxUrl   = form.dataset.ajaxUrl || 'core/ajax.php';
        const statusBox = form.querySelector('[data-form-status]');
        const submitBtn = form.querySelector('button[type="submit"]');
        const origText  = submitBtn ? submitBtn.textContent : '';

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving...';
        }

        try {
            const params = new URLSearchParams(new FormData(form));
            const data   = await postAjaxForm(ajaxUrl, params);

            setInlineStatus(statusBox, 'success', data.message || 'Saved.');
            window.setTimeout(() => window.location.reload(), 600);
        } catch (err) {
            setInlineStatus(statusBox, 'error', (err && err.message) ? err.message : 'Could not complete request.');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = origText;
            }
        }
    });

    // Accept / Decline Team-Up join request buttons
    document.addEventListener('click', async (event) => {
        const btn = event.target.closest('[data-teamup-respond]');
        if (!btn || btn.disabled) {
            return;
        }

        const ajaxUrl   = btn.dataset.ajaxUrl || 'core/ajax.php';
        const requestId = btn.dataset.requestId || '';
        const decision  = btn.dataset.decision || '';
        const csrfToken = btn.dataset.csrf || '';
        const statusBox = document.querySelector('[data-teamup-global-status]');

        btn.disabled = true;

        try {
            const data = await postAjaxForm(ajaxUrl, {
                action: 'teamup_respond',
                request_id: requestId,
                decision: decision,
                csrf_token: csrfToken,
            });

            if (statusBox) {
                setInlineStatus(statusBox, 'success', data.message || 'Request updated.');
            }
            window.setTimeout(() => window.location.reload(), 500);
        } catch (err) {
            btn.disabled = false;
            if (statusBox) {
                setInlineStatus(statusBox, 'error', (err && err.message) ? err.message : 'Could not update request.');
            }
        }
    });
}

/**
 * Sends a URL-encoded POST request to core/ajax.php and throws on JSON error responses.
 */
async function postAjaxForm(ajaxUrl, payload) {
    const body = payload instanceof URLSearchParams ? payload : new URLSearchParams(payload);
    const res  = await fetch(ajaxUrl, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        },
        body: body.toString(),
    });

    const data = await res.json();
    if (!res.ok || !data.ok) {
        throw new Error((data && data.error) ? data.error : 'Request failed.');
    }

    return data;
}

/**
 * Updates an inline alert banner safely using textContent.
 */
function setInlineStatus(statusBox, type, message) {
    if (!statusBox) {
        return;
    }

    statusBox.className = `alert alert-${type}`;
    statusBox.textContent = message;
    statusBox.hidden = false;
}
