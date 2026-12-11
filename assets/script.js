/**
 * HouseRent (houserent.app) — Client-Side Interactions (Vanilla JS)
 *
 * Handles:
 *   1. Cascading location dropdowns ([data-location-chain]) via core/ajax.php
 *   2. One-click "View Phone / Call" reveal ([data-reveal-phone])
 *   3. Mobile filter drawer toggle ([data-filter-toggle])
 *   4. Details photo gallery thumbnail switcher ([data-gallery-thumb])
 */

document.addEventListener('DOMContentLoaded', () => {
    initCascadingLocations();
    initPhoneRevealButtons();
    initMobileFilterToggle();
    initGalleryThumbnails();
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
