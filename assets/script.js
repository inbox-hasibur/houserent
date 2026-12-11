/**
 * HouseRent (houserent.app) — Client-Side Interactions (Vanilla JS)
 *
 * Handles:
 *   1. Cascading location dropdowns ([data-location-chain]) via core/ajax.php
 *   2. One-click "View Phone / Call" reveal ([data-reveal-phone])
 *   3. Mobile filter drawer toggle ([data-filter-toggle])
 *   4. Details photo gallery thumbnail switcher ([data-gallery-thumb])
 *   5. Live signboard photo preview & OCR auto-fill ([data-signboard-input], [data-ocr-scan-btn])
 */

document.addEventListener('DOMContentLoaded', () => {
    initCascadingLocations();
    initPhoneRevealButtons();
    initMobileFilterToggle();
    initGalleryThumbnails();
    initSignboardUploadAndOcr();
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
                // Reset all downstream dropdowns when a parent changes.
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
 * Handles one-click "View Phone / Call" buttons and swaps to a clickable tel: link.
 */
function initPhoneRevealButtons() {
    document.addEventListener('click', async (event) => {
        const btn = event.target.closest('[data-reveal-phone]');
        if (!btn || btn.disabled) {
            return;
        }

        const listingId = btn.dataset.listingId;
        if (!listingId) {
            return;
        }

        const ajaxUrl      = btn.dataset.ajaxUrl || 'core/ajax.php';
        const originalText = btn.textContent;
        btn.disabled       = true;
        btn.textContent    = 'Loading phone...';

        try {
            const body = new URLSearchParams({
                action: 'reveal_phone',
                listing_id: listingId,
            });

            const res = await fetch(ajaxUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                },
                body: body.toString(),
            });

            const data = await res.json();
            if (!res.ok || !data.ok || !data.phone) {
                throw new Error(data.error || 'Could not reveal phone');
            }

            const callLink = document.createElement('a');
            callLink.href = data.tel || '#';
            callLink.className = btn.className.replace('btn-primary', 'btn-secondary');
            callLink.textContent = `Call ${data.phone}`;
            btn.replaceWith(callLink);
        } catch (err) {
            btn.disabled = false;
            btn.textContent = originalText;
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
    const catSelect  = document.querySelector('[data-ocr-category]');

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
            setOcrStatus(statusBox, 'error', 'Image exceeds 5 MB limit. Please select a smaller photo.');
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
        setOcrStatus(statusBox, 'info', 'Photo ready. Click "Scan Phone from Signboard" or enter details manually.');
    });

    if (!scanBtn) {
        return;
    }

    scanBtn.addEventListener('click', async () => {
        const file = fileInput.files && fileInput.files[0];
        if (!file) {
            setOcrStatus(statusBox, 'warning', 'Choose a signboard photo first.');
            return;
        }

        const ajaxUrl      = scanBtn.dataset.ajaxUrl || 'core/ajax.php';
        const csrfToken    = scanBtn.dataset.csrf || '';
        const originalText = scanBtn.textContent;

        scanBtn.disabled = true;
        scanBtn.textContent = 'Scanning signboard...';
        setOcrStatus(statusBox, 'info', 'Scanning image for phone number and rent clues...');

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
            if (data.category && catSelect && !catSelect.dataset.userChanged) {
                catSelect.value = String(data.category);
            }

            const type = data.phone ? 'success' : 'warning';
            setOcrStatus(statusBox, type, data.message || 'Scan completed.');
        } catch (err) {
            setOcrStatus(statusBox, 'warning', (err && err.message) ? err.message : 'OCR unavailable. Please enter phone manually.');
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
}

/**
 * Updates the OCR status alert banner safely using textContent.
 */
function setOcrStatus(statusBox, type, message) {
    if (!statusBox) {
        return;
    }

    statusBox.className = `alert alert-${type}`;
    statusBox.textContent = message;
    statusBox.hidden = false;
}
