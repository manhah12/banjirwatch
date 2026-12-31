/**
 * BanjirWatch User Location Module ("You are here" Pin & Malaysian Address Autocomplete)
 * - Opt-in GPS/IP detection (api/geolocate.php), Pick on Map, quick town chips
 * - Live Malaysian street & address autocomplete (api/address_suggest.php)
 * - 3.5 km blue proximity ring & live distance readout to nearest active banjir zone
 */
(function () {
    'use strict';
    const Core = window.BanjirCore;
    if (!Core) return;
    const { esc, haversineKm, makeOrganicFloodPolygon } = Core;
    const S = Core.state;
    let userHereMarker = null;

    // "You Are Here" User Location System (Prominent Prompt -> GPS/IP Detect -> Manual Town / Quick Chips / Pick on Map)
    function initUserLocation() {
        const STORAGE_LOC = 'banjirwatch_user_loc_v1';
        const SESSION_DISMISS = 'banjirwatch_loc_dismissed_sess';

        const permCard = document.getElementById('locPermCard');
        const permFeedback = document.getElementById('locPermFeedback');
        const permManualForm = document.getElementById('locPermManualForm');
        const permManualInput = document.getElementById('locPermManualInput');
        const editorCard = document.getElementById('locEditorCard');
        const statusBox = document.getElementById('locCurrentStatus');
        const scanBtn = document.getElementById('locScanHereBtn');
        const locateTopBtn = document.getElementById('mapLocateBtn');
        const locateTopLbl = document.getElementById('mapLocateLabel');
        const manualForm = document.getElementById('locManualForm');
        const manualInput = document.getElementById('locManualInput');
        const pickBanner = document.getElementById('pickMapBanner');

        const isMYCoord = (lat, lng) => (lat >= 0.85 && lat <= 7.45) && ((lng >= 99.55 && lng <= 104.55) || (lng >= 109.50 && lng <= 119.35));

        const showFeedback = (html) => {
            if (statusBox) statusBox.innerHTML = html;
            if (permFeedback) {
                permFeedback.innerHTML = html;
                permFeedback.hidden = false;
            }
        };

        const describeNearestBanjir = (lat, lng) => {
            if (!S.activeFloodZones.length) return '';
            let best = null, bestKm = 99999;
            S.activeFloodZones.forEach((z) => {
                const km = haversineKm(lat, lng, z.lat, z.lng);
                if (km < bestKm) { bestKm = km; best = z; }
            });
            if (!best) return '';
            if (bestKm <= 5) {
                return `<div class="text-danger fw-bold mt-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Flood nearby: ${esc(best.district)} (${bestKm.toFixed(1)} km · ${best.water_depth_cm} cm ${esc(best.severity)})</div>`;
            }
            if (bestKm <= 25) {
                return `<div class="text-warning fw-semibold mt-1"><i class="bi bi-info-circle-fill me-1"></i>Nearest banjir: ${esc(best.district)} (${bestKm.toFixed(1)} km · ${esc(best.severity)})</div>`;
            }
            return `<div class="text-success fw-semibold mt-1"><i class="bi bi-check-circle-fill me-1"></i>Clear nearby · Nearest banjir: ${esc(best.district)} (${bestKm.toFixed(0)} km)</div>`;
        };

        const renderUserStatusBox = () => {
            if (!statusBox) return;
            if (!S.userLocation) {
                statusBox.innerHTML = 'Not set yet — allow GPS/IP or type your Malaysian town below.';
                if (scanBtn) scanBtn.hidden = true;
                return;
            }
            statusBox.innerHTML = `
                <div><strong>${esc(S.userLocation.label)}</strong> <span class="text-muted">(${esc(S.userLocation.source)})</span></div>
                ${describeNearestBanjir(S.userLocation.lat, S.userLocation.lng)}
            `;
            if (scanBtn) scanBtn.hidden = false;
        };

        // Soft translucent blue 5 km proximity ring around "You are here" when zoomed in
        const syncUserRadiusRing = (lng, lat) => {
            if (!S.glMap || !S.mapReady) return;
            const ringPoly = {
                type: 'FeatureCollection',
                features: [{
                    type: 'Feature',
                    geometry: { type: 'Polygon', coordinates: makeOrganicFloodPolygon(lng, lat, 3.5, 99) },
                }],
            };
            if (S.glMap.getSource('user-radius-src')) {
                S.glMap.getSource('user-radius-src').setData(ringPoly);
            } else {
                const beforeLayer = S.glMap.getLayer('banjir-zone-outer-fill') ? 'banjir-zone-outer-fill' : undefined;
                S.glMap.addSource('user-radius-src', { type: 'geojson', data: ringPoly });
                S.glMap.addLayer({
                    id: 'user-radius-fill',
                    type: 'fill',
                    source: 'user-radius-src',
                    paint: {
                        'fill-color': '#2563EB',
                        'fill-opacity': ['interpolate', ['linear'], ['zoom'], 8.5, 0, 11, 0.08, 13, 0.10],
                    },
                }, beforeLayer);
                S.glMap.addLayer({
                    id: 'user-radius-line',
                    type: 'line',
                    source: 'user-radius-src',
                    paint: {
                        'line-color': '#2563EB',
                        'line-width': 1.5,
                        'line-dasharray': [4, 3],
                        'line-opacity': ['interpolate', ['linear'], ['zoom'], 8.5, 0, 11, 0.45],
                    },
                }, beforeLayer);
            }
        };

        const setUserHereLocation = (loc, save = true) => {
            if (!S.glMap || !loc || !Number.isFinite(loc.lat) || !Number.isFinite(loc.lng)) return;
            S.userLocation = loc;
            if (save) {
                try { localStorage.setItem(STORAGE_LOC, JSON.stringify(loc)); } catch {}
            }
            if (permCard) permCard.hidden = true;
            locateTopBtn?.classList.add('active');

            const shortLbl = String(loc.label || 'You').split(',')[0].slice(0, 16);
            if (locateTopLbl) locateTopLbl.textContent = shortLbl;

            if (userHereMarker) userHereMarker.remove();
            const pin = document.createElement('div');
            pin.className = 'user-here-pin';
            pin.title = `You are here: ${loc.label} (click to edit or check nearby flood)`;
            pin.innerHTML = `
                <span class="user-here-tag"><i class="bi bi-geo-alt-fill me-1"></i>You are here · ${esc(shortLbl)}</span>
                <div class="user-here-dot-wrap">
                    <div class="user-here-pulse"></div>
                    <div class="user-here-core"></div>
                </div>
            `;
            pin.addEventListener('click', (e) => {
                e.stopPropagation();
                if (editorCard) editorCard.hidden = !editorCard.hidden;
                renderUserStatusBox();
            });
            userHereMarker = new maplibregl.Marker({ element: pin, anchor: 'bottom', offset: [0, 13], subpixelPositioning: true })
                .setLngLat([loc.lng, loc.lat])
                .addTo(S.glMap);
            userHereMarker.getElement().style.zIndex = '25';

            syncUserRadiusRing(loc.lng, loc.lat);
            renderUserStatusBox();
        };

        window.__setUserHereLocation = setUserHereLocation;
        window.__refreshUserDistance = renderUserStatusBox;

        const setByTownName = async (townQuery, flyAndScan = true) => {
            const q = String(townQuery || '').trim();
            if (!q) return;
            showFeedback(`Finding "${esc(q)}" in Malaysia...`);
            try {
                const res = await fetch('api/flood_intel.php?location=' + encodeURIComponent(q));
                const d = await res.json();
                if (!d.ok || !d.place || d.place.found === false) {
                    showFeedback(`<span class="text-danger">Could not find "${esc(q)}" in Malaysia. Try Kuantan, UMPSA, Shah Alam, or Penang.</span>`);
                    return;
                }
                const lbl = d.place.state && !d.place.name.toLowerCase().includes(d.place.state.toLowerCase())
                    ? `${d.place.name}, ${d.place.state}`
                    : d.place.name;
                setUserHereLocation({ lat: Number(d.place.lat), lng: Number(d.place.lng), label: lbl, source: 'set manually' }, true);
                if (manualInput) manualInput.value = '';
                if (permManualInput) permManualInput.value = '';
                if (editorCard) editorCard.hidden = false;
                if (flyAndScan) {
                    Core.renderIntelSection?.(d, null, null, true);
                    if (window.__openDockSheet) window.__openDockSheet('ai');
                }
            } catch {
                showFeedback('<span class="text-danger">Could not resolve location right now.</span>');
            }
        };

        const detectByIp = async () => {
            showFeedback('Checking your Malaysian IP location...');
            try {
                const res = await fetch('api/geolocate.php');
                const d = await res.json();
                if (d.ok && d.in_malaysia) {
                    const lbl = d.city && d.region && d.city !== d.region ? `${d.city}, ${d.region}` : (d.city || d.region || 'Malaysia');
                    setUserHereLocation({ lat: d.lat, lng: d.lng, label: lbl, source: 'via IP' }, true);
                    if (editorCard) editorCard.hidden = false;
                    return;
                }
                if (editorCard) editorCard.hidden = false;
                showFeedback('Could not auto-detect inside Malaysia — please type your Malaysian town below.');
            } catch {
                if (editorCard) editorCard.hidden = false;
                showFeedback('Auto-detect unavailable — please type your Malaysian town below.');
            }
        };

        const detectLocationWithPermission = () => {
            showFeedback('Requesting GPS / IP location...');
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    (pos) => {
                        const lat = pos.coords.latitude;
                        const lng = pos.coords.longitude;
                        if (isMYCoord(lat, lng)) {
                            const st = Core.findMalaysiaState?.(lng, lat) || 'Malaysia';
                            setUserHereLocation({ lat, lng, label: st, source: 'via GPS' }, true);
                            if (editorCard) editorCard.hidden = false;
                        } else {
                            detectByIp();
                        }
                    },
                    () => { detectByIp(); },
                    { enableHighAccuracy: false, timeout: 3500, maximumAge: 60000 }
                );
            } else {
                detectByIp();
            }
        };

        const enterPickMode = () => {
            S.pickUserLocationMode = true;
            if (permCard) permCard.hidden = true;
            if (editorCard) editorCard.hidden = true;
            if (pickBanner) pickBanner.hidden = false;
            if (S.glMap) S.glMap.getCanvas().style.cursor = 'crosshair';
        };

        // Restore saved location OR show clear "Set your 'You are here' pin" prompt right away!
        try {
            const saved = localStorage.getItem(STORAGE_LOC);
            if (saved) {
                const parsed = JSON.parse(saved);
                if (parsed && Number.isFinite(parsed.lat) && Number.isFinite(parsed.lng)) {
                    setUserHereLocation(parsed, false);
                }
            } else if (!sessionStorage.getItem(SESSION_DISMISS)) {
                setTimeout(() => {
                    if (!S.userLocation && permCard) permCard.hidden = false;
                }, 500);
            }
        } catch {}

        document.getElementById('locPermAllowBtn')?.addEventListener('click', detectLocationWithPermission);
        document.getElementById('locPermPickBtn')?.addEventListener('click', enterPickMode);
        document.getElementById('locPermDismissBtn')?.addEventListener('click', () => {
            if (permCard) permCard.hidden = true;
            try { sessionStorage.setItem(SESSION_DISMISS, '1'); } catch {}
        });
        permManualForm?.addEventListener('submit', (e) => {
            e.preventDefault();
            setByTownName(permManualInput?.value, true);
        });
        document.querySelectorAll('#locQuickChips .loc-quick-chip').forEach((chip) => {
            chip.addEventListener('click', () => setByTownName(chip.dataset.town, true));
        });

        locateTopBtn?.addEventListener('click', () => {
            if (!S.userLocation) {
                if (permCard) permCard.hidden = !permCard.hidden;
                return;
            }
            if (permCard) permCard.hidden = true;
            if (editorCard) editorCard.hidden = !editorCard.hidden;
            renderUserStatusBox();
        });
        document.getElementById('locEditorCloseBtn')?.addEventListener('click', () => {
            if (editorCard) editorCard.hidden = true;
        });
        document.getElementById('locDetectAgainBtn')?.addEventListener('click', detectLocationWithPermission);
        document.getElementById('locPickOnMapBtn')?.addEventListener('click', enterPickMode);
        document.getElementById('pickMapCancelBtn')?.addEventListener('click', () => {
            S.pickUserLocationMode = false;
            if (pickBanner) pickBanner.hidden = true;
            if (S.glMap) S.glMap.getCanvas().style.cursor = '';
        });

        scanBtn?.addEventListener('click', () => {
            if (!S.userLocation) return;
            if (editorCard) editorCard.hidden = true;
            Core.loadCoordIntel?.(S.userLocation.lat, S.userLocation.lng, S.userLocation.label);
        });

        // Live Malaysian Street & Address Autocomplete (Photon + Gazetteer + Nominatim)
        const attachAddressAutocomplete = (inputEl, listEl) => {
            if (!inputEl || !listEl) return;
            let timer = null;
            let ctrl = null;
            let items = [];
            let activeIdx = -1;

            const closeList = () => {
                listEl.hidden = true;
                listEl.innerHTML = '';
                items = [];
                activeIdx = -1;
            };

            const selectItem = async (item) => {
                if (!item) return;
                closeList();
                inputEl.value = '';
                let lat = item.lat !== null && item.lat !== undefined ? Number(item.lat) : NaN;
                let lng = item.lng !== null && item.lng !== undefined ? Number(item.lng) : NaN;
                let title = item.title;
                let subtitle = item.subtitle || '';
                let stateHint = subtitle.split(',').pop()?.trim() || '';

                // Resolve Esri ArcGIS magicKey to exact score=100 street coordinates
                if ((!Number.isFinite(lat) || !Number.isFinite(lng)) && item.magic_key) {
                    showFeedback(`Locating "${esc(item.title)}"...`);
                    try {
                        const res = await fetch(
                            `api/address_suggest.php?resolve_key=${encodeURIComponent(item.magic_key)}&text=${encodeURIComponent(item.full_text || item.title)}`
                        );
                        const resolved = await res.json();
                        if (!resolved.ok || !Number.isFinite(Number(resolved.lat)) || !Number.isFinite(Number(resolved.lng))) {
                            showFeedback('<span class="text-danger">Could not resolve street coordinates — try Pick on Map.</span>');
                            return;
                        }
                        lat = Number(resolved.lat);
                        lng = Number(resolved.lng);
                        title = resolved.title || title;
                        subtitle = resolved.subtitle || subtitle;
                        stateHint = resolved.state || stateHint;
                    } catch {
                        showFeedback('<span class="text-danger">Address lookup failed — try Pick on Map.</span>');
                        return;
                    }
                }

                if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
                const fullLbl = subtitle && !title.toLowerCase().includes(subtitle.toLowerCase())
                    ? `${title}, ${subtitle}`
                    : title;
                setUserHereLocation({
                    lat,
                    lng,
                    label: fullLbl,
                    source: 'address selected',
                }, true);
                if (editorCard) editorCard.hidden = false;
                Core.loadCoordIntel?.(lat, lng, stateHint, title);
            };

            const paintActive = () => {
                listEl.querySelectorAll('.loc-suggest-item').forEach((btn, idx) => {
                    btn.classList.toggle('active', idx === activeIdx);
                });
            };

            const renderSuggestions = (list) => {
                items = list;
                activeIdx = -1;
                const rowsHtml = items.map((s, idx) => `
                    <button type="button" class="loc-suggest-item" data-idx="${idx}" role="option">
                        <i class="bi bi-geo-alt-fill"></i>
                        <div class="min-w-0">
                            <div class="loc-suggest-title">${esc(s.title)}</div>
                            ${s.subtitle ? `<div class="loc-suggest-sub">${esc(s.subtitle)}</div>` : ''}
                        </div>
                    </button>
                `).join('');
                const pickRowHtml = `
                    <button type="button" class="loc-suggest-pick" data-pick-map="1">
                        <i class="bi bi-cursor-fill"></i>
                        <span>Can't see exact house? <strong>Pin on map</strong> or paste Google Maps link</span>
                    </button>
                `;
                listEl.innerHTML = rowsHtml + pickRowHtml;
                listEl.hidden = false;
                listEl.querySelectorAll('.loc-suggest-item').forEach((btn) => {
                    btn.addEventListener('mousedown', (ev) => {
                        ev.preventDefault();
                        const idx = Number(btn.dataset.idx);
                        selectItem(items[idx]);
                    });
                });
                listEl.querySelector('[data-pick-map]')?.addEventListener('mousedown', (ev) => {
                    ev.preventDefault();
                    closeList();
                    enterPickMode();
                });
            };

            inputEl.addEventListener('input', () => {
                const q = inputEl.value.trim();
                clearTimeout(timer);
                if (q.length < 2) {
                    closeList();
                    return;
                }
                timer = setTimeout(async () => {
                    if (ctrl) ctrl.abort();
                    ctrl = new AbortController();
                    try {
                        const res = await fetch('api/address_suggest.php?q=' + encodeURIComponent(q), { signal: ctrl.signal });
                        const d = await res.json();
                        if (d.ok && Array.isArray(d.suggestions) && inputEl.value.trim() === q) {
                            renderSuggestions(d.suggestions);
                        }
                    } catch { /* aborted or offline */ }
                }, 220);
            });

            inputEl.addEventListener('keydown', (e) => {
                if (listEl.hidden || !items.length) return;
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    activeIdx = (activeIdx + 1) % items.length;
                    paintActive();
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    activeIdx = (activeIdx - 1 + items.length) % items.length;
                    paintActive();
                } else if (e.key === 'Enter' && activeIdx >= 0) {
                    e.preventDefault();
                    selectItem(items[activeIdx]);
                } else if (e.key === 'Escape') {
                    closeList();
                }
            });

            inputEl.addEventListener('blur', () => {
                setTimeout(closeList, 160);
            });
        };

        attachAddressAutocomplete(permManualInput, document.getElementById('locPermSuggestList'));
        attachAddressAutocomplete(manualInput, document.getElementById('locManualSuggestList'));

        manualForm?.addEventListener('submit', (e) => {
            e.preventDefault();
            const listEl = document.getElementById('locManualSuggestList');
            if (listEl) listEl.hidden = true;
            setByTownName(manualInput?.value, true);
        });
    }

    Core.initUserLocation = initUserLocation;
})();
