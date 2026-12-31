/**
 * BanjirWatch 3D Malaysia Flood Map Engine (MapLibre GL JS 4.7.1)
 * - Bright Ocean-Blue Malaysia ADM1 map with automatic ESRI World Imagery satellite cross-fade
 * - Live RainViewer NEXRAD Doppler Radar (lazy 1-frame startup + 6-frame playback)
 * - Official Malaysia JPS River Alert gauges, Red Banjir Flood Zones, & town-label hover pop-outs
 * - Negeri-specific Zoom-In Live News & 1-click 3D Orbit left-drag camera mode
 */
(function () {
    'use strict';
    const Core = window.BanjirCore;
    if (!Core) return;
    const { esc, sevClass, formatPlaceTitle, setNat, haversineKm, makeOrganicFloodPolygon } = Core;
    const S = Core.state;

    // 2.6 MapLibre GL JS — 3D Terrain + 3D Buildings + Live RainViewer Clouds + Live Wind Streamlines + Ocean Buoys
    let activeRadarMarker = null;
    let activeRadarLabelMarker = null;
    let countryMarker = null;
    let primaryCityMarkers = [];
    let secondaryCityMarkers = [];
    let riverAlertMarkers = [];
    let riverSubAlertMarkers = [];
    let overviewHotDots = [];
    let cityLabelRegistry = new Map();
    let syncMarkerVisibilityRef = null;
    let labelHoverPopup = null;
    let satelliteForceMode = 'auto';
    let radarEnabled = true;
    let riversEnabled = true;
    let radarPlaying = false;
    let terrainActive = false;
    let userManualPitch = false;
    let radarAnimTimer = null;
    let pendingFlyData = null;
    let latestLocalNews = null;
    let zoomNewsDismissedState = '';
    const negeriNewsCache = new Map();
    let negeriNewsReqSeq = 0;
    let negeriCheckTimer = null;
    let activeZoomNegeri = '';
    const NEGERI_NEWS_MIN_ZOOM = 8.4;

    // Strict Malaysia Land Point-in-Polygon Index (prevents clicking/zooming into open sea!)
    let malaysiaLandPolys = [];

    function ringContainsPoint(ring, lng, lat) {
        let inside = false;
        for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
            const xi = ring[i][0], yi = ring[i][1];
            const xj = ring[j][0], yj = ring[j][1];
            const intersect = ((yi > lat) !== (yj > lat))
                && (lng < ((xj - xi) * (lat - yi)) / (yj - yi + 1e-12) + xi);
            if (intersect) inside = !inside;
        }
        return inside;
    }

    function findMalaysiaState(lng, lat) {
        for (let i = 0; i < malaysiaLandPolys.length; i++) {
            const feat = malaysiaLandPolys[i];
            if (lng < feat.minLng || lng > feat.maxLng || lat < feat.minLat || lat > feat.maxLat) continue;
            for (let p = 0; p < feat.polygons.length; p++) {
                const poly = feat.polygons[p];
                if (!ringContainsPoint(poly[0], lng, lat)) continue;
                let inHole = false;
                for (let h = 1; h < poly.length; h++) {
                    if (ringContainsPoint(poly[h], lng, lat)) { inHole = true; break; }
                }
                if (!inHole) return feat.name;
            }
        }
        return null;
    }
    Core.findMalaysiaState = findMalaysiaState;

    async function loadMalaysiaLandPolygons() {
        try {
            const res = await fetch('assets/data/malaysia.geojson');
            const geo = await res.json();
            if (!geo || !Array.isArray(geo.features)) return;
            malaysiaLandPolys = geo.features.map((f) => {
                const name = f.properties?.shapeName || f.properties?.name || 'Malaysia';
                const g = f.geometry || {};
                const polygons = g.type === 'MultiPolygon' ? g.coordinates : (g.type === 'Polygon' ? [g.coordinates] : []);
                let minLng = 999, maxLng = -999, minLat = 999, maxLat = -999;
                polygons.forEach((poly) => {
                    (poly[0] || []).forEach(([x, y]) => {
                        if (x < minLng) minLng = x;
                        if (x > maxLng) maxLng = x;
                        if (y < minLat) minLat = y;
                        if (y > maxLat) maxLat = y;
                    });
                });
                return { name, polygons, minLng, maxLng, minLat, maxLat };
            });
            scheduleNegeriZoomNews();
        } catch { /* fallback to bounds if needed */ }
    }

    // National status panel (top-left): live counts that also act on the map
    const natState = { alertRivers: [], riverIdx: 0, rainCells: [] };


    function buildTownHoverHtml(entry) {
        const zones = entry.floodZones || [];
        const rivers = entry.riverAlerts || [];

        if (zones.length) {
            const top = zones[0];
            const sevKey = top.severity === 'Critical' ? 'danger' : (top.severity === 'Warning' ? 'warning' : 'alert');
            const extraCount = zones.length > 1 ? ` · +${zones.length - 1} more` : '';
            const riverLine = rivers.length
                ? `<div class="dot-tip-sub" style="color:#B45309;font-weight:600;">River ${esc(rivers[0].status)}: ${esc(rivers[0].name)} (<span class="mono">${rivers[0].level_m} m</span>)</div>`
                : '';
            const ppsLine = top.pps_shelter
                ? `<div class="dot-tip-sub" style="color:#0369A1;font-weight:600;">PPS: ${esc(top.pps_shelter)}</div>`
                : '';
            return `
                <div class="dot-tip-inner">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <strong style="font-size:12.5px;color:#0F2942;">${esc(entry.name)}</strong>
                        <span class="jps-badge sev-${sevKey}">${esc(top.severity)}</span>
                    </div>
                    <div class="dot-tip-sub" style="font-weight:600;color:#0F2942;">${esc(top.title)}</div>
                    <div class="dot-tip-sub">
                        Depth: <strong class="mono">${top.water_depth_cm} cm</strong> · ${esc(top.road_status)}${esc(extraCount)}
                    </div>
                    ${ppsLine}
                    ${riverLine}
                    <div class="dot-tip-hint">Click label to zoom in &amp; view live news</div>
                </div>`;
        }

        if (rivers.length) {
            const st = rivers[0];
            const stKey = String(st.status || 'ALERT').toLowerCase();
            const trendTxt = st.trend === 'RISING' ? 'Rising \u2191' : (st.trend === 'RECEDING' ? 'Receding \u2193' : 'Steady');
            return `
                <div class="dot-tip-inner">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <strong style="font-size:12.5px;color:#0F2942;">${esc(entry.name)}</strong>
                        <span class="jps-badge sev-${esc(stKey)}">${esc(st.status)}</span>
                    </div>
                    <div class="dot-tip-sub" style="font-weight:600;color:#0F2942;">${esc(st.name)}</div>
                    <div class="dot-tip-sub">JPS River Gauge · <strong class="mono">${st.level_m} m</strong> (${trendTxt})</div>
                    <div class="dot-tip-hint">Click label to zoom in &amp; view live weather</div>
                </div>`;
        }

        return `
            <div class="dot-tip-inner">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <strong style="font-size:12.5px;color:#0F2942;">${esc(entry.name)}</strong>
                    <span class="jps-badge sev-normal">Monitored</span>
                </div>
                <div class="dot-tip-sub">No active ground flood reports right now</div>
                <div class="dot-tip-hint">Click label to inspect live weather &amp; radar</div>
            </div>`;
    }

    function buildRiverAlertHoverHtml(grp) {
        const st = grp.primary;
        const stKey = String(st.status || 'ALERT').toLowerCase();
        const trendTxt = st.trend === 'RISING' ? 'Rising \u2191' : (st.trend === 'RECEDING' ? 'Receding \u2193' : 'Steady');
        const stateNice = formatPlaceTitle(st.state || 'Malaysia');
        const moreLine = grp.stations.length > 1
            ? `<div class="dot-tip-sub">+${grp.stations.length - 1} other elevated gauge nearby</div>`
            : '';
        return `
            <div class="dot-tip-inner">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <strong style="font-size:12.5px;color:#0F2942;">${esc(grp.label)}</strong>
                    <span class="jps-badge sev-${esc(stKey)}">${esc(st.status)}</span>
                </div>
                <div class="dot-tip-sub" style="font-weight:600;color:#0F2942;">${esc(st.name)} · ${esc(stateNice)}</div>
                <div class="dot-tip-sub">JPS River Level: <strong class="mono">${st.level_m} m</strong> (${trendTxt})</div>
                ${moreLine}
                <div class="dot-tip-hint">Click label to inspect JPS river gauge</div>
            </div>`;
    }

    function refreshTownDotStyle(entry) {
        if (!entry?.labelEl) return;
        const dotEl = entry.labelEl.querySelector('.city-mini-dot');
        if (!dotEl) return;
        const topZone = (entry.floodZones || [])[0];
        const topRiver = (entry.riverAlerts || [])[0];
        let cls = '';
        if (topZone) {
            cls = topZone.severity === 'Critical' ? 'dot-hot' : (topZone.severity === 'Warning' ? 'dot-warning' : 'dot-alert');
        } else if (topRiver) {
            cls = topRiver.status === 'DANGER' ? 'dot-hot' : (topRiver.status === 'WARNING' ? 'dot-warning' : 'dot-alert');
        } else if (entry.hasHotDot) {
            cls = 'dot-hot';
        }
        dotEl.className = `city-mini-dot ${cls}`.trim();
    }

    function ensureTownFloodDot(entry, severity = 'Critical') {
        if (!S.glMap || !entry || entry.dotMarker) return;
        const pinCls = severity === 'Critical' ? 'radar-critical' : (severity === 'Warning' ? 'radar-warning' : 'radar-watch');
        const dot = document.createElement('div');
        dot.className = `radar-pin ${pinCls}`;
        dot.style.width = '18px';
        dot.style.height = '18px';
        dot.innerHTML = '<div class="ring"></div><div class="core" style="top:4px;left:4px;width:10px;height:10px;"></div>';
        dot.addEventListener('click', (e) => {
            e.stopPropagation();
            labelHoverPopup?.remove();
            Core.loadLiveIntel?.(entry.name, true, true);
        });
        entry.dotMarker = new maplibregl.Marker({ element: dot, subpixelPositioning: true })
            .setLngLat([entry.lng, entry.lat])
            .addTo(S.glMap);
        entry.hasHotDot = true;
        overviewHotDots.push(entry.dotMarker);
    }

    function registerTownLabel({ name, lat, lng, isSub = false, isHot = false, severity = 'Critical', floodZone = null, labelOffset = null }) {
        if (!S.glMap) return null;
        const cleanName = formatPlaceTitle(name);
        const key = cleanName.toLowerCase();
        let entry = cityLabelRegistry.get(key);

        if (!entry) {
            const el = document.createElement('button');
            el.type = 'button';
            el.className = 'my-city-marker';
            if (isSub) el.style.display = 'none';
            el.innerHTML = `<span class="city-mini-dot ${isHot ? 'dot-hot' : ''}"></span><span>${esc(cleanName)}</span>`;

            entry = {
                key,
                name: cleanName,
                lat: Number(lat),
                lng: Number(lng),
                isSub,
                hasHotDot: isHot,
                dotMarker: null,
                labelMarker: null,
                labelEl: el,
                floodZones: floodZone ? [floodZone] : [],
                riverAlerts: [],
            };

            el.addEventListener('mouseenter', () => {
                if (!labelHoverPopup) return;
                labelHoverPopup
                    .setLngLat([entry.lng, entry.lat])
                    .setHTML(buildTownHoverHtml(entry))
                    .addTo(S.glMap);
            });
            el.addEventListener('mouseleave', () => { labelHoverPopup?.remove(); });
            el.addEventListener('click', (e) => {
                e.stopPropagation();
                labelHoverPopup?.remove();
                Core.loadLiveIntel?.(entry.name, true, true);
            });

            if (isHot) ensureTownFloodDot(entry, severity);

            entry.labelMarker = new maplibregl.Marker({ element: el, offset: labelOffset || [0, -18], subpixelPositioning: true })
                .setLngLat([entry.lng, entry.lat])
                .addTo(S.glMap);

            if (isSub) secondaryCityMarkers.push(entry.labelMarker);
            else primaryCityMarkers.push(entry.labelMarker);

            cityLabelRegistry.set(key, entry);
        } else if (floodZone) {
            if (!entry.floodZones.some((z) => z.id === floodZone.id)) {
                entry.floodZones.push(floodZone);
            }
            if (isHot) ensureTownFloodDot(entry, severity);
        }

        refreshTownDotStyle(entry);
        return entry;
    }

    function jpsPopupHtml(p) {
        const stKey = String(p.status || 'NORMAL').toLowerCase();
        const barColor = stKey === 'danger' ? '#DC2626' : (stKey === 'warning' ? '#EA580C' : (stKey === 'alert' ? '#F59E0B' : '#0284C7'));
        const trendTxt = p.trend === 'RISING' ? 'Rising \u2191' : (p.trend === 'RECEDING' ? 'Receding \u2193' : 'Steady \u2192');
        const dangerLine = p.danger_m ? `<span>Danger: <strong>${p.danger_m} m</strong></span>` : '';
        return `
            <div class="jps-popup">
                <div class="jps-popup-head">
                    <strong style="font-size:13px;color:#0F2942;">${esc(p.name)}</strong>
                    <span class="jps-badge sev-${esc(stKey)}">${esc(p.status)}</span>
                </div>
                <div style="font-size:11.5px;color:#647F96;">${esc(p.district)}, ${esc(p.state)} \u00b7 ${esc(p.basin || 'JPS station')}</div>
                <div class="d-flex justify-content-between align-items-baseline mt-2" style="font-size:12.5px;">
                    <span>Level: <strong class="mono">${p.level_m} m</strong></span>
                    <span style="font-size:11px;font-weight:600;color:${barColor};">${trendTxt}</span>
                </div>
                <div class="jps-meter"><div class="jps-meter-fill" style="width:${Number(p.fill_pct || 30)}%;background:${barColor};"></div></div>
                <div class="d-flex justify-content-between" style="font-size:10.5px;color:#647F96;">
                    <span>Normal: ${p.normal_m ?? '--'} m</span>
                    ${dangerLine}
                </div>
            </div>`;
    }

    function initNationalStatus() {
        const panel = document.getElementById('natStatus');
        if (!panel) return;

        const tick = () => {
            const t = new Date().toLocaleTimeString('en-MY', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'Asia/Kuala_Lumpur' });
            setNat('natClock', `${t} MYT`);
        };
        tick();
        setInterval(tick, 30000);

        fetch('api/reports.php?severity=Critical')
            .then((r) => r.json())
            .then((d) => { if (d.ok) setNat('natReports', String(d.count), d.count > 0); })
            .catch(() => setNat('natReports', '\u2013'));

        panel.querySelector('[data-nat="rivers"]')?.addEventListener('click', () => {
            if (!S.glMap || !natState.alertRivers.length) return;
            const s = natState.alertRivers[natState.riverIdx % natState.alertRivers.length];
            natState.riverIdx++;
            const fly = window.__runMapFlyTo || ((o) => S.glMap.flyTo(o));
            fly({ center: [s.lng, s.lat], zoom: 11.5, pitch: 40, bearing: 0, duration: 1800, essential: true });
            S.glMap.once('moveend', () => {
                new maplibregl.Popup({ offset: 10, maxWidth: '280px' }).setLngLat([s.lng, s.lat]).setHTML(jpsPopupHtml(s)).addTo(S.glMap);
            });
        });

        panel.querySelector('[data-nat="rain"]')?.addEventListener('click', () => {
            if (!S.glMap || !natState.rainCells.length) return;
            window.BanjirApp?.fitLandPoints(natState.rainCells);
        });

        panel.querySelector('[data-nat="warnings"]')?.addEventListener('click', () => {
            if (window.__openDockSheet) window.__openDockSheet('news');
        });
    }

    async function loadMalaysiaAtmosphere() {
        try {
            const res = await fetch('api/atmosphere.php');
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (!data.ok) {
                setNat('natRain', '\u2013');
                return;
            }

            if (Array.isArray(data.rain_cells)) {
                natState.rainCells = data.rain_cells;
                const total = Number(data.land_station_count || 19);
                setNat('natRain', `${data.rain_cells.length}/${total}`, data.rain_cells.length >= total / 2);
            }
        } catch {
            setNat('natRain', '\u2013');
        }
    }

    // Official Malaysia JPS / Public Infobanjir River Water-Level Gauge Layer (api.data.gov.my/flood-warning)
    async function initJpsRiverLayer() {
        if (!S.glMap || !S.mapReady) return;
        try {
            const res = await fetch('api/rivers.php');
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (!data.ok || !Array.isArray(data.stations) || !data.stations.length) {
                setNat('natRivers', '\u2013');
                return;
            }
            natState.alertRivers = data.stations
                .filter((s) => ['ALERT', 'WARNING', 'DANGER'].includes(s.status))
                .sort((a, b) => Number(b.fill_pct) - Number(a.fill_pct));
            setNat('natRivers', `${natState.alertRivers.length}/${data.stations.length}`, natState.alertRivers.length > 0);

            // Extract a clean short town/locality name for any JPS river alert station (e.g. "Sg. Belat di Sri Damai" -> "Sri Damai")
            const extractRiverPlaceName = (st, nearTown) => {
                const rawName = String(st.name || '').trim();
                if (nearTown) {
                    const m = rawName.match(/\bdi\s+(.+)$/i);
                    if (m && m[1]) {
                        return formatPlaceTitle(m[1].replace(/\s*\(.*?\)\s*/g, '').trim());
                    }
                    const cleaned = rawName.replace(/^Sg\.?\s*/i, 'Sg. ').trim();
                    return formatPlaceTitle(cleaned.slice(0, 22));
                }
                return formatPlaceTitle(st.district || rawName || st.state || 'River Alert');
            };

            // Tag whether each elevated river alert is right next to a main town (<= 22 km) so dot & label ALWAYS appear together!
            const alertFeatures = natState.alertRivers.map((s) => {
                const sLat = Number(s.lat);
                const sLng = Number(s.lng);
                let nearTown = null;
                cityLabelRegistry.forEach((entry) => {
                    if (!nearTown && haversineKm(sLat, sLng, entry.lat, entry.lng) <= 22) {
                        nearTown = entry;
                    }
                });
                return {
                    type: 'Feature',
                    geometry: { type: 'Point', coordinates: [sLng, sLat] },
                    properties: { ...s, is_sub_river: nearTown ? 1 : 0 },
                };
            });

            S.glMap.addSource('jps-rivers-src', {
                type: 'geojson',
                data: { type: 'FeatureCollection', features: alertFeatures },
            });

            // Primary elevated JPS river alerts (e.g. Raub, Sik) — visible with their town label at all overview & mid zooms
            S.glMap.addLayer({
                id: 'jps-rivers-halo',
                type: 'circle',
                source: 'jps-rivers-src',
                filter: ['==', ['get', 'is_sub_river'], 0],
                paint: {
                    'circle-radius': ['interpolate', ['linear'], ['zoom'], 5, 10, 10, 15],
                    'circle-color': [
                        'match', ['get', 'status'],
                        'DANGER',  'rgba(220, 38, 38, 0.30)',
                        'WARNING', 'rgba(234, 88, 12, 0.28)',
                        'rgba(245, 158, 11, 0.28)',
                    ],
                    'circle-stroke-width': 0,
                },
            });

            S.glMap.addLayer({
                id: 'jps-rivers-dot',
                type: 'circle',
                source: 'jps-rivers-src',
                filter: ['==', ['get', 'is_sub_river'], 0],
                paint: {
                    'circle-radius': [
                        'interpolate', ['linear'], ['zoom'],
                        5,  ['match', ['get', 'status'], 'DANGER', 6.5, 'WARNING', 6.0, 5.5],
                        10, ['match', ['get', 'status'], 'DANGER', 8.0, 'WARNING', 7.2, 6.5],
                    ],
                    'circle-color': [
                        'match', ['get', 'status'],
                        'DANGER',  '#DC2626',
                        'WARNING', '#EA580C',
                        '#F59E0B',
                    ],
                    'circle-stroke-color': '#FFFFFF',
                    'circle-stroke-width': 1.6,
                    'circle-opacity': 0.96,
                },
            });

            // Close sub-river alerts near a main town (e.g. Sri Damai near Kuantan): dot & name pill appear TOGETHER at zoom >= 7.2!
            S.glMap.addLayer({
                id: 'jps-rivers-halo-sub',
                type: 'circle',
                source: 'jps-rivers-src',
                minzoom: 7.2,
                filter: ['==', ['get', 'is_sub_river'], 1],
                paint: {
                    'circle-radius': ['interpolate', ['linear'], ['zoom'], 7.2, 10, 11, 15],
                    'circle-color': [
                        'match', ['get', 'status'],
                        'DANGER',  'rgba(220, 38, 38, 0.30)',
                        'WARNING', 'rgba(234, 88, 12, 0.28)',
                        'rgba(245, 158, 11, 0.28)',
                    ],
                    'circle-stroke-width': 0,
                },
            });

            S.glMap.addLayer({
                id: 'jps-rivers-dot-sub',
                type: 'circle',
                source: 'jps-rivers-src',
                minzoom: 7.2,
                filter: ['==', ['get', 'is_sub_river'], 1],
                paint: {
                    'circle-radius': [
                        'interpolate', ['linear'], ['zoom'],
                        7.2, ['match', ['get', 'status'], 'DANGER', 6.5, 'WARNING', 6.0, 5.5],
                        11,  ['match', ['get', 'status'], 'DANGER', 8.0, 'WARNING', 7.2, 6.5],
                    ],
                    'circle-color': [
                        'match', ['get', 'status'],
                        'DANGER',  '#DC2626',
                        'WARNING', '#EA580C',
                        '#F59E0B',
                    ],
                    'circle-stroke-color': '#FFFFFF',
                    'circle-stroke-width': 1.6,
                    'circle-opacity': 0.96,
                },
            });

            const bindRiverClick = (layerId) => {
                S.glMap.on('mouseenter', layerId, () => {
                    S.glMap.getCanvas().style.cursor = 'pointer';
                });
                S.glMap.on('mouseleave', layerId, () => {
                    if (!S.pickUserLocationMode) S.glMap.getCanvas().style.cursor = '';
                });
                S.glMap.on('click', layerId, (e) => {
                    const feat = e.features?.[0];
                    if (!feat) return;
                    e.originalEvent._jpsClicked = true;
                    labelHoverPopup?.remove();
                    new maplibregl.Popup({ offset: 10, maxWidth: '280px' })
                        .setLngLat(feat.geometry.coordinates)
                        .setHTML(jpsPopupHtml(feat.properties))
                        .addTo(S.glMap);
                });
            };
            bindRiverClick('jps-rivers-dot');
            bindRiverClick('jps-rivers-dot-sub');

            // Give EVERY elevated JPS river alert dot its own town/locality name label (ZERO orphan unlabeled dots!)
            riverAlertMarkers.forEach((m) => m.remove());
            riverSubAlertMarkers.forEach((m) => m.remove());
            riverAlertMarkers = [];
            riverSubAlertMarkers = [];
            const riverGroups = [];
            const sevRank = { DANGER: 3, WARNING: 2, ALERT: 1 };

            natState.alertRivers.forEach((st) => {
                const sLat = Number(st.lat);
                const sLng = Number(st.lng);
                if (!Number.isFinite(sLat) || !Number.isFinite(sLng)) return;

                let mergedTown = null;
                cityLabelRegistry.forEach((entry) => {
                    if (!mergedTown && haversineKm(sLat, sLng, entry.lat, entry.lng) <= 22) {
                        mergedTown = entry;
                    }
                });
                if (mergedTown && !mergedTown.riverAlerts.some((x) => x.name === st.name)) {
                    mergedTown.riverAlerts.push(st);
                }

                const isSubRiver = Boolean(mergedTown);
                const placeLabel = extractRiverPlaceName(st, isSubRiver);
                let grp = riverGroups.find((g) => g.isSub === isSubRiver && (g.key === placeLabel.toLowerCase() || haversineKm(sLat, sLng, g.lat, g.lng) <= 12));
                if (!grp) {
                    grp = { key: placeLabel.toLowerCase(), label: placeLabel, lat: sLat, lng: sLng, primary: st, stations: [st], isSub: isSubRiver };
                    riverGroups.push(grp);
                } else {
                    grp.stations.push(st);
                    if ((sevRank[st.status] || 0) > (sevRank[grp.primary.status] || 0)) {
                        grp.primary = st;
                        grp.lat = sLat;
                        grp.lng = sLng;
                    }
                }
            });

            riverGroups.forEach((grp) => {
                const st = grp.primary;
                const stKey = String(st.status || 'ALERT').toLowerCase();
                const dotCls = stKey === 'danger' ? 'dot-hot' : (stKey === 'warning' ? 'dot-warning' : 'dot-alert');

                const el = document.createElement('button');
                el.type = 'button';
                el.className = 'my-city-marker';
                if (grp.isSub) el.style.display = 'none';
                el.innerHTML = `<span class="city-mini-dot ${dotCls}"></span><span>${esc(grp.label)}</span>`;
                el.addEventListener('mouseenter', () => {
                    if (!labelHoverPopup) return;
                    labelHoverPopup
                        .setLngLat([grp.lng, grp.lat])
                        .setHTML(buildRiverAlertHoverHtml(grp))
                        .addTo(S.glMap);
                });
                el.addEventListener('mouseleave', () => { labelHoverPopup?.remove(); });
                el.addEventListener('click', (e) => {
                    e.stopPropagation();
                    labelHoverPopup?.remove();
                    const fly = window.__runMapFlyTo || ((o) => S.glMap.flyTo(o));
                    fly({ center: [grp.lng, grp.lat], zoom: 11.8, pitch: 40, bearing: 0, duration: 1350, essential: true });
                    S.glMap.once('moveend', () => {
                        new maplibregl.Popup({ offset: 10, maxWidth: '280px' })
                            .setLngLat([grp.lng, grp.lat])
                            .setHTML(jpsPopupHtml(st))
                            .addTo(S.glMap);
                    });
                });

                const m = new maplibregl.Marker({ element: el, offset: [0, -18], subpixelPositioning: true })
                    .setLngLat([grp.lng, grp.lat])
                    .addTo(S.glMap);
                if (grp.isSub) riverSubAlertMarkers.push(m);
                else riverAlertMarkers.push(m);
            });
            syncMarkerVisibilityRef?.(true);

            document.getElementById('mapRiversToggleBtn')?.addEventListener('click', (e) => {
                riversEnabled = !riversEnabled;
                e.currentTarget.classList.toggle('active', riversEnabled);
                const vis = riversEnabled ? 'visible' : 'none';
                ['jps-rivers-dot', 'jps-rivers-halo', 'jps-rivers-dot-sub', 'jps-rivers-halo-sub'].forEach((lid) => {
                    if (S.glMap.getLayer(lid)) S.glMap.setLayoutProperty(lid, 'visibility', vis);
                });
                syncMarkerVisibilityRef?.(true);
            });
        } catch {
            setNat('natRivers', '\u2013');
        }
    }

    function applySatelliteMode() {
        if (!S.glMap || !S.mapReady) return;
        const lbl = document.getElementById('satToggleLabel');
        const btn = document.getElementById('mapSatToggleBtn');

        if (satelliteForceMode === 'satellite') {
            S.glMap.setLayoutProperty('esri-satellite', 'visibility', 'visible');
            S.glMap.setLayoutProperty('esri-labels', 'visibility', 'visible');
            S.glMap.setLayerZoomRange('esri-satellite', 0, 24);
            S.glMap.setLayerZoomRange('esri-labels', 0, 24);
            S.glMap.setPaintProperty('esri-satellite', 'raster-opacity', 1);
            S.glMap.setPaintProperty('esri-labels', 'raster-opacity', 0.95);
            S.glMap.setLayoutProperty('malaysia-fill', 'visibility', 'none');
            if (lbl) lbl.textContent = 'Earth On';
            btn?.classList.add('active');
        } else if (satelliteForceMode === 'tactical') {
            S.glMap.setLayoutProperty('esri-satellite', 'visibility', 'none');
            S.glMap.setLayoutProperty('esri-labels', 'visibility', 'none');
            S.glMap.setLayoutProperty('malaysia-fill', 'visibility', 'visible');
            S.glMap.setPaintProperty('malaysia-fill', 'fill-opacity', 0.96);
            if (lbl) lbl.textContent = 'Blue Map';
            btn?.classList.remove('active');
        } else {
            S.glMap.setLayoutProperty('esri-satellite', 'visibility', 'visible');
            S.glMap.setLayoutProperty('esri-labels', 'visibility', 'visible');
            S.glMap.setLayerZoomRange('esri-satellite', 7.4, 24);
            S.glMap.setLayerZoomRange('esri-labels', 8.2, 24);
            S.glMap.setPaintProperty('esri-satellite', 'raster-opacity', ['interpolate', ['linear'], ['zoom'], 7.4, 0, 9.4, 1]);
            S.glMap.setPaintProperty('esri-labels', 'raster-opacity', ['interpolate', ['linear'], ['zoom'], 8.2, 0, 10.2, 0.95]);
            S.glMap.setLayoutProperty('malaysia-fill', 'visibility', 'visible');
            S.glMap.setPaintProperty('malaysia-fill', 'fill-opacity', ['interpolate', ['linear'], ['zoom'], 7.6, 0.96, 9.2, 0]);
            if (lbl) lbl.textContent = 'Auto';
            btn?.classList.remove('active');
        }
    }

    // Ultra-lightweight RainViewer Radar: loads ONLY 1 latest frame at startup; extra 5 frames load lazily ONLY when Play is clicked!
    async function initRainViewerRadar() {
        if (!S.glMap || !S.mapReady) return;
        const timeBadge = document.getElementById('radarTimeBadge');
        const clockShort = document.getElementById('radarClockShort');
        const playBtn = document.getElementById('mapRadarPlayBtn');
        const playIcon = document.getElementById('radarPlayIcon');
        const radarOpacityExpr = ['interpolate', ['linear'], ['zoom'], 5, 0.72, 9.5, 0.36, 11.5, 0];

        let host = '';
        let slice = [];
        let frames = [];
        let activeIdx = 0;

        const ensureFrameMounted = (idx) => {
            const f = frames[idx];
            if (!f || f.mounted) return;
            const beforeLayer = S.glMap.getLayer('jps-rivers-halo') ? 'jps-rivers-halo' : undefined;
            S.glMap.addSource(f.srcId, { type: 'raster', tiles: [f.tileUrl], tileSize: 256, maxzoom: 7 });
            S.glMap.addLayer({
                id: f.layerId,
                type: 'raster',
                source: f.srcId,
                maxzoom: 11.6,
                layout: { visibility: 'none' },
                paint: {
                    'raster-opacity': radarOpacityExpr,
                    'raster-fade-duration': 0,
                },
            }, beforeLayer);
            f.mounted = true;
        };

        const showRadarFrame = (idx) => {
            if (!frames.length) return;
            activeIdx = ((idx % frames.length) + frames.length) % frames.length;
            if (radarEnabled) ensureFrameMounted(activeIdx);
            frames.forEach((f, i) => {
                if (!f.mounted || !S.glMap.getLayer(f.layerId)) return;
                S.glMap.setLayoutProperty(f.layerId, 'visibility', (radarEnabled && i === activeIdx) ? 'visible' : 'none');
            });
            const hhmm = frames[activeIdx].hhmm;
            if (timeBadge) timeBadge.textContent = radarEnabled ? `Live Radar · ${hhmm} MYT` : 'Live Radar: Off';
            if (clockShort) clockShort.textContent = hhmm;
        };

        try {
            const res = await fetch('https://api.rainviewer.com/public/weather-maps.json');
            const data = await res.json();
            host = data?.host || '';
            const past = data?.radar?.past || [];
            if (!host || !past.length) {
                if (timeBadge) timeBadge.textContent = 'Rain Radar: Standby';
            } else {
                slice = past.slice(-6);
                frames = slice.map((item, i) => ({
                    srcId: `rv-src-${i}`,
                    layerId: `rv-lyr-${i}`,
                    tileUrl: `${host}${item.path}/256/{z}/{x}/{y}/4/1_0.png`,
                    hhmm: new Date(item.time * 1000).toLocaleTimeString('en-MY', { hour: '2-digit', minute: '2-digit', hour12: false }),
                    mounted: false,
                }));
                // Mount ONLY the single latest live frame on load (cuts radar tile/GPU load by 6x!)
                showRadarFrame(frames.length - 1);
            }
        } catch {
            if (timeBadge) timeBadge.textContent = 'Rain Radar: Offline';
        }

        document.getElementById('mapRadarToggleBtn')?.addEventListener('click', (e) => {
            radarEnabled = !radarEnabled;
            e.currentTarget.classList.toggle('active', radarEnabled);
            if (!radarEnabled && radarPlaying) {
                clearInterval(radarAnimTimer);
                radarPlaying = false;
                playBtn?.classList.remove('active');
                if (playIcon) playIcon.className = 'bi bi-play-fill';
            }
            showRadarFrame(activeIdx);
        });

        playBtn?.addEventListener('click', () => {
            if (!frames.length) return;
            if (!radarEnabled) {
                radarEnabled = true;
                document.getElementById('mapRadarToggleBtn')?.classList.add('active');
            }
            radarPlaying = !radarPlaying;
            playBtn.classList.toggle('active', radarPlaying);
            if (playIcon) playIcon.className = radarPlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill';
            if (radarPlaying) {
                showRadarFrame(activeIdx + 1);
                radarAnimTimer = setInterval(() => showRadarFrame(activeIdx + 1), 700);
            } else {
                clearInterval(radarAnimTimer);
                showRadarFrame(frames.length - 1);
            }
        });
    }

    function initMalaysia3DMap() {
        const mapEl = document.getElementById('liveFloodMap');
        if (!mapEl || !window.maplibregl) return;

        S.glMap = new maplibregl.Map({
            container: 'liveFloodMap',
            center: [109.2, 4.15],
            zoom: 5.8,
            minZoom: 5.75,
            maxZoom: 17.5,
            maxPitch: 82,
            pitch: 0,
            bearing: 0,
            dragPan: true,
            dragRotate: true,
            boxZoom: false,
            pitchWithRotate: true,
            attributionControl: false,
            fadeDuration: 0,
            maxTileCacheSize: 45,
            style: {
                version: 8,
                sources: {
                    'esri-sat-src': {
                        type: 'raster',
                        tiles: ['https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}'],
                        tileSize: 256,
                        attribution: '&copy; Esri World Imagery',
                    },
                    'esri-lbl-src': {
                        type: 'raster',
                        tiles: ['https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}'],
                        tileSize: 256,
                    },
                    'malaysia-geo': {
                        type: 'geojson',
                        data: 'assets/data/malaysia.geojson',
                        tolerance: 0.5,
                    },
                },
                layers: [
                    // Solid crisp bright sky-ocean background (instant GPU fill, zero FBO terrain overhead!)
                    {
                        id: 'ocean-bg',
                        type: 'background',
                        paint: { 'background-color': '#9ECAE8' },
                    },
                    // High-res ESRI Satellite (minzoom 7.4 so ZERO hidden satellite tiles download at overview!)
                    {
                        id: 'esri-satellite',
                        type: 'raster',
                        source: 'esri-sat-src',
                        minzoom: 7.4,
                        paint: {
                            'raster-opacity': ['interpolate', ['linear'], ['zoom'], 7.4, 0, 9.4, 1],
                            'raster-fade-duration': 0,
                        },
                    },
                    // Crisp street/place labels over satellite (minzoom 8.2 so ZERO hidden labels download at overview!)
                    {
                        id: 'esri-labels',
                        type: 'raster',
                        source: 'esri-lbl-src',
                        minzoom: 8.2,
                        paint: {
                            'raster-opacity': ['interpolate', ['linear'], ['zoom'], 8.2, 0, 10.2, 0.95],
                            'raster-fade-duration': 0,
                        },
                    },
                    // Crisp civic ocean-blue Malaysia states fill (maxzoom 9.5 so GPU skips it at street level!)
                    {
                        id: 'malaysia-fill',
                        type: 'fill',
                        source: 'malaysia-geo',
                        maxzoom: 9.5,
                        paint: {
                            'fill-color': '#1B6CA8',
                            'fill-opacity': ['interpolate', ['linear'], ['zoom'], 7.6, 0.95, 9.2, 0],
                        },
                    },
                    // Crisp pure-white Malaysia coastline & state borders
                    {
                        id: 'malaysia-border',
                        type: 'line',
                        source: 'malaysia-geo',
                        maxzoom: 12.2,
                        paint: {
                            'line-color': '#FFFFFF',
                            'line-width': ['interpolate', ['linear'], ['zoom'], 5, 1.35, 10, 0.75],
                            'line-opacity': ['interpolate', ['linear'], ['zoom'], 8.5, 0.95, 12, 0.25],
                        },
                    },
                ],
            },
        });

        S.glMap.addControl(new maplibregl.NavigationControl({ visualizePitch: true }), 'bottom-right');
        S.glMap.addControl(new maplibregl.AttributionControl({ compact: true }), 'bottom-left');

        // Make mouse-wheel zoom snappy & responsive (~2.5x faster than MapLibre's slow default!)
        S.glMap.scrollZoom.setWheelZoomRate(1 / 170);
        S.glMap.scrollZoom.setZoomRate(1 / 55);

        S.glMap.on('load', () => {
            S.mapReady = true;

            // Clean "Malaysia" pill badge (no broken Windows MY emoji text)
            const myPill = document.createElement('div');
            myPill.className = 'my-country-pill';
            myPill.innerHTML = '<span>Malaysia</span>';
            countryMarker = new maplibregl.Marker({ element: myPill, subpixelPositioning: true }).setLngLat([112.2, 3.1]).addTo(S.glMap);

            // Shared hover pop-out anchored cleanly ABOVE any hovered town/city name label (auto-flips near viewport edges!)
            labelHoverPopup = new maplibregl.Popup({
                closeButton: false,
                closeOnClick: false,
                offset: {
                    bottom: [0, -34],
                    'bottom-left': [-6, -34],
                    'bottom-right': [6, -34],
                    top: [0, 12],
                    'top-left': [-6, 12],
                    'top-right': [6, 12],
                    left: [46, -18],
                    right: [-46, -18],
                },
                maxWidth: '285px',
                className: 'dot-hover-tip',
            });
            window.__labelHoverPopup = labelHoverPopup;

            // Town name labels above EVERY flood dot — ZERO unlabeled dots at any zoom level!
            const initialHotTowns = { Kuantan: 'Critical', Kemaman: 'Critical', Temerloh: 'Warning', Gambang: 'Warning' };
            const closeSubTowns = ['Pekan'];
            const customOffsets = { Gambang: [0, 18] };
            primaryCityMarkers = [];
            secondaryCityMarkers = [];
            overviewHotDots = [];
            cityLabelRegistry = new Map();

            if (window.BANJIR_DISTRICTS) {
                Object.entries(window.BANJIR_DISTRICTS).forEach(([name, info]) => {
                    const sev = initialHotTowns[name] || '';
                    registerTownLabel({
                        name,
                        lat: info.lat,
                        lng: info.lng,
                        isSub: closeSubTowns.includes(name),
                        isHot: Boolean(sev),
                        severity: sev || 'Watch',
                        labelOffset: customOffsets[name] || null,
                    });
                });
            }

            // Load Malaysia land polygons + active red Banjir Flood Zones (then JPS Rivers so alerts merge cleanly with any dynamic flood town!)
            loadMalaysiaLandPolygons();
            initBanjirZonesLayer().finally(() => initJpsRiverLayer());
            initRainViewerRadar();
            loadMalaysiaAtmosphere();
            Core.initUserLocation?.();

            if (pendingFlyData) {
                flyMapToLocation(pendingFlyData.data, pendingFlyData.shouldZoom);
                pendingFlyData = null;
            }
        });

        // Left-click is purely for dragging/panning & clicking explicit pins/pills (no random empty-ground weather popups!).
        // Only explicit armed target-picker modes (Flood Sim, "Pick on Map") capture a plain map click.
        S.glMap.on('click', (e) => {
            if (typeof window.__mapClickInterceptor === 'function') {
                const fn = window.__mapClickInterceptor;
                window.__mapClickInterceptor = null;
                S.glMap.getCanvas().style.cursor = '';
                fn(e.lngLat, findMalaysiaState(e.lngLat.lng, e.lngLat.lat));
                return;
            }
            if (e.originalEvent?._jpsClicked || e.originalEvent?._banjirZoneClicked) return;
            if (!S.pickUserLocationMode) return;

            const { lng, lat } = e.lngLat;
            const stateName = findMalaysiaState(lng, lat);
            if (!stateName) return;
            S.pickUserLocationMode = false;
            const banner = document.getElementById('pickMapBanner');
            if (banner) banner.hidden = true;
            S.glMap.getCanvas().style.cursor = '';
            if (window.__setUserHereLocation) {
                window.__setUserHereLocation({
                    lat,
                    lng,
                    label: `${stateName} (${lat.toFixed(2)}°N, ${lng.toFixed(2)}°E)`,
                    source: 'pinned on map',
                }, true);
            }
        });

        // Protect WebGL context & suppress right-click context menu.
        // Best-overall 3D Look-Around:
        // - Normal mode: Left-drag pans; Shift+Left-Drag (or native Right-drag) orbits 3D anytime
        // - 3D Orbit mode (toggle via 3D button): regular Left-drag smoothly spins 360° & tilts 0°..82° (zero browser Mouse Gesture conflicts!)
        const mapCanvas = S.glMap.getCanvas();
        mapCanvas.addEventListener('contextmenu', (e) => e.preventDefault());
        mapCanvas.addEventListener('webglcontextlost', (e) => e.preventDefault());

        let orbitMode = false;
        let shiftDrag = null;
        let shiftRaf = 0;
        let pendingShiftCam = null;

        const syncOrbitBtnUi = () => {
            const btn3d = document.getElementById('mapZoomInBtn');
            if (!btn3d) return;
            btn3d.classList.toggle('active', orbitMode);
            btn3d.innerHTML = orbitMode
                ? '<i class="bi bi-arrows-move me-1"></i>3D Orbit'
                : '<i class="bi bi-badge-3d me-1"></i>3D';
            btn3d.title = orbitMode
                ? '3D Orbit ON: Left-drag to look around 360° & tilt · Click again for Pan'
                : 'Switch to 3D Orbit mode (Left-drag looks around · or hold Shift+Left-drag anytime)';
        };

        const setOrbitMode = (enabled) => {
            orbitMode = Boolean(enabled);
            if (!S.glMap) return;
            if (orbitMode) {
                userManualPitch = true;
                S.glMap.dragPan.disable();
                if (!S.pickUserLocationMode && typeof window.__mapClickInterceptor !== 'function') {
                    mapCanvas.style.cursor = 'grab';
                }
            } else {
                S.glMap.dragPan.enable();
                if (!S.pickUserLocationMode && typeof window.__mapClickInterceptor !== 'function') {
                    mapCanvas.style.cursor = '';
                }
            }
            syncOrbitBtnUi();
        };

        const endShiftLook = () => {
            if (!shiftDrag) return;
            if (shiftRaf) { cancelAnimationFrame(shiftRaf); shiftRaf = 0; }
            pendingShiftCam = null;
            if (S.glMap && !orbitMode) S.glMap.dragPan.enable();
            try { mapCanvas.releasePointerCapture(shiftDrag.pointerId); } catch {}
            shiftDrag = null;
            if (!S.pickUserLocationMode && typeof window.__mapClickInterceptor !== 'function') {
                mapCanvas.style.cursor = orbitMode ? 'grab' : '';
            }
        };

        mapCanvas.addEventListener('pointerdown', (e) => {
            if (e.button !== 0) return;
            // Never interfere with armed map click pickers (Flood Sim / Pick on Map)
            if (S.pickUserLocationMode || typeof window.__mapClickInterceptor === 'function') return;
            if (!orbitMode && !e.shiftKey) return;
            e.preventDefault();
            onUserInteract();
            userManualPitch = true;
            S.glMap.stop();
            S.glMap.dragPan.disable();
            try { mapCanvas.setPointerCapture(e.pointerId); } catch {}
            shiftDrag = {
                pointerId: e.pointerId,
                startX: e.clientX,
                startY: e.clientY,
                startBearing: S.glMap.getBearing(),
                startPitch: S.glMap.getPitch(),
            };
            mapCanvas.style.cursor = 'grabbing';
        });

        mapCanvas.addEventListener('pointermove', (e) => {
            if (!shiftDrag || !S.glMap) return;
            if ((e.buttons & 1) === 0) {
                endShiftLook();
                return;
            }
            const dx = e.clientX - shiftDrag.startX;
            const dy = e.clientY - shiftDrag.startY;
            pendingShiftCam = {
                bearing: shiftDrag.startBearing + dx * 0.48,
                pitch: Math.max(0, Math.min(82, shiftDrag.startPitch - dy * 0.42)),
            };
            if (!shiftRaf) {
                shiftRaf = requestAnimationFrame(() => {
                    shiftRaf = 0;
                    if (!S.glMap || !pendingShiftCam) return;
                    S.glMap.jumpTo(pendingShiftCam);
                });
            }
        });

        mapCanvas.addEventListener('pointerup', endShiftLook);
        mapCanvas.addEventListener('pointercancel', endShiftLook);
        window.addEventListener('blur', endShiftLook);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && orbitMode) {
                endShiftLook();
                setOrbitMode(false);
            }
        });

        // Gently keep panning centered around Malaysia without blocking 3D rotation/pitch!
        let clampingPan = false;
        S.glMap.on('drag', () => {
            if (clampingPan || shiftDrag || autoCamActive) return;
            const c = S.glMap.getCenter();
            const cLng = Math.max(98.5, Math.min(120.8, c.lng));
            const cLat = Math.max(0.2, Math.min(8.2, c.lat));
            if (cLng !== c.lng || cLat !== c.lat) {
                clampingPan = true;
                S.glMap.setCenter([cLng, cLat]);
                clampingPan = false;
            }
        });

        // Single source of truth for exact upright initial Malaysia overview alignment
        const OVERVIEW_VIEW = {
            center: [109.2, 4.15],
            zoom: 5.8,
            pitch: 0,
            bearing: 0,
            padding: { top: 0, bottom: 0, left: 0, right: 0 },
        };

        let autoCamActive = false;
        let autoCamSafetyTimer = null;
        let settleTimer = null;

        const runFlyTo = (opts) => {
            clearTimeout(settleTimer);
            clearTimeout(autoCamSafetyTimer);
            autoCamActive = true;
            S.glMap.flyTo(opts);
            const clearFlag = () => {
                autoCamActive = false;
                clearTimeout(autoCamSafetyTimer);
            };
            S.glMap.once('moveend', clearFlag);
            autoCamSafetyTimer = setTimeout(clearFlag, (opts.duration || 1600) + 220);
        };

        const runEaseTo = (opts) => {
            clearTimeout(settleTimer);
            clearTimeout(autoCamSafetyTimer);
            autoCamActive = true;
            S.glMap.easeTo(opts);
            const clearFlag = () => {
                autoCamActive = false;
                clearTimeout(autoCamSafetyTimer);
            };
            S.glMap.once('moveend', clearFlag);
            autoCamSafetyTimer = setTimeout(clearFlag, (opts.duration || 600) + 180);
        };

        const resetToOverview = (duration = 900) => {
            endShiftLook();
            setOrbitMode(false);
            userManualPitch = false;
            runFlyTo({ ...OVERVIEW_VIEW, duration, essential: true });
        };

        window.__runMapFlyTo = runFlyTo;
        window.__resetToOverview = resetToOverview;

        const sync3dBtnState = () => { syncOrbitBtnUi(); };

        // Cancel pending auto-settle immediately whenever user touches wheel/touch/drag;
        // Right-click drag (rotate/pitch) sets userManualPitch so the 3D camera stays right where you aim it!
        const onUserInteract = () => {
            clearTimeout(settleTimer);
            autoCamActive = false;
        };
        S.glMap.getCanvas().addEventListener('wheel', () => {
            onUserInteract();
            if (S.glMap && S.glMap.getZoom() <= 7.0) userManualPitch = false;
        }, { passive: true });
        S.glMap.getCanvas().addEventListener('touchstart', onUserInteract, { passive: true });
        S.glMap.on('dragstart', (e) => { if (e.originalEvent) onUserInteract(); });
        S.glMap.on('zoomstart', (e) => { if (e.originalEvent) onUserInteract(); });
        S.glMap.on('rotatestart', (e) => {
            if (e.originalEvent) {
                onUserInteract();
                userManualPitch = true;
            }
        });
        S.glMap.on('pitchstart', (e) => {
            if (e.originalEvent) {
                onUserInteract();
                userManualPitch = true;
            }
        });
        S.glMap.on('pitch', sync3dBtnState);

        // Zoom-bucket memoized visibility sync (0 DOM writes during 99% of zoom frames -> buttery 60-120fps!)
        let lastVisKey = '';
        const syncMarkerVisibility = (force = false) => {
            const z = S.glMap.getZoom();
            const b1 = z > 7.2 ? 1 : 0;
            const b2 = z < 8.8 ? 1 : 0;
            const b3 = z < 9.0 ? 1 : 0;
            const b4 = z < 12.2 ? 1 : 0;
            const b5 = (z >= 7.5 && z < 12.2) ? 1 : 0;
            const b6 = z >= NEGERI_NEWS_MIN_ZOOM ? 1 : 0;
            const b7 = (riversEnabled && z < 12.2) ? 1 : 0;
            const b8 = (riversEnabled && z >= 7.2 && z < 12.2) ? 1 : 0;
            const key = `${b1}${b2}${b3}${b4}${b5}${b6}${b7}${b8}|${activeZoomNegeri}|${zoomNewsDismissedState}`;
            if (!force && key === lastVisKey) return;
            lastVisKey = key;

            if (countryMarker) countryMarker.getElement().style.opacity = b1 ? '0' : '1';
            overviewHotDots.forEach((m) => { m.getElement().style.display = b2 ? 'block' : 'none'; });
            if (activeRadarMarker) activeRadarMarker.getElement().style.display = b3 ? 'block' : 'none';
            if (activeRadarLabelMarker) activeRadarLabelMarker.getElement().style.display = b3 ? 'inline-flex' : 'none';
            primaryCityMarkers.forEach((m) => { m.getElement().style.display = b4 ? 'inline-flex' : 'none'; });
            secondaryCityMarkers.forEach((m) => { m.getElement().style.display = b5 ? 'inline-flex' : 'none'; });
            riverAlertMarkers.forEach((m) => { m.getElement().style.display = b7 ? 'inline-flex' : 'none'; });
            riverSubAlertMarkers.forEach((m) => { m.getElement().style.display = b8 ? 'inline-flex' : 'none'; });
            if (!b6) {
                const card = document.getElementById('zoomNewsCard');
                if (card) card.hidden = true;
                activeZoomNegeri = '';
            }
        };
        syncMarkerVisibilityRef = syncMarkerVisibility;

        const scheduleCameraAlignment = () => {
            syncMarkerVisibility();
            if (shiftDrag || autoCamActive || window.__suspendCameraAlign) return;

            clearTimeout(settleTimer);
            settleTimer = setTimeout(() => {
                if (!S.glMap || shiftDrag || autoCamActive || window.__suspendCameraAlign) return;
                const z = S.glMap.getZoom();
                const pitch = S.glMap.getPitch();
                const bearing = S.glMap.getBearing();
                const pad = S.glMap.getPadding();
                const c = S.glMap.getCenter();

                const isTiltedOrPadded = pitch > 0.3 || Math.abs(bearing) > 0.3 || (pad.bottom || 0) > 2 || (pad.top || 0) > 2;

                // Stage A: Zoomed out to Malaysia overview (z <= 6.8) -> snap cleanly into exact initial alignment
                // (unless the user explicitly right-click tilted the overview camera right now!)
                if (z <= 6.8 && !userManualPitch) {
                    const isOffCenter = Math.abs(c.lng - OVERVIEW_VIEW.center[0]) > 0.3
                        || Math.abs(c.lat - OVERVIEW_VIEW.center[1]) > 0.25
                        || Math.abs(z - OVERVIEW_VIEW.zoom) > 0.15;
                    const ds = document.getElementById('dockSheet');
                    if (ds && !ds.hidden) ds.hidden = true;
                    if (isTiltedOrPadded || isOffCenter) {
                        runEaseTo({ ...OVERVIEW_VIEW, duration: 540 });
                    }
                    return;
                }

                // Stage B: Mid-level zoom out (6.8 < z <= 10.8) -> flatten auto-tilted city zoom back upright,
                // while respecting manual right-click 3D look-around angles!
                if (z <= 10.8 && isTiltedOrPadded && !userManualPitch) {
                    runEaseTo({
                        pitch: 0,
                        bearing: 0,
                        padding: { top: 0, bottom: 0, left: 0, right: 0 },
                        duration: 420,
                    });
                }
            }, 220);
        };

        S.glMap.on('zoom', () => {
            syncMarkerVisibility();
            if (S.glMap.getZoom() < NEGERI_NEWS_MIN_ZOOM) {
                const card = document.getElementById('zoomNewsCard');
                if (card) card.hidden = true;
                activeZoomNegeri = '';
            }
        });
        S.glMap.on('zoomend', () => {
            if (shiftDrag) return;
            scheduleCameraAlignment();
            scheduleNegeriZoomNews();
        });
        S.glMap.on('moveend', () => {
            if (shiftDrag) return;
            scheduleCameraAlignment();
            scheduleNegeriZoomNews();
        });

        document.getElementById('mapOverviewBtn')?.addEventListener('click', () => {
            resetToOverview(1350);
        });
        document.getElementById('mapZoomInBtn')?.addEventListener('click', () => {
            if (!S.glMap) return;
            if (orbitMode) {
                setOrbitMode(false);
                return;
            }
            setOrbitMode(true);
            if (S.glMap.getPitch() < 12) {
                runEaseTo({ pitch: 55, duration: 550 });
            }
        });
        document.getElementById('mapSatToggleBtn')?.addEventListener('click', () => {
            satelliteForceMode = satelliteForceMode === 'auto' ? 'satellite' : (satelliteForceMode === 'satellite' ? 'tactical' : 'auto');
            applySatelliteMode();
        });

        // Compact Bottom Dock Sheet controls
        const dockSheet = document.getElementById('dockSheet');
        const tabAi = document.getElementById('sheetTabAi');
        const tabNews = document.getElementById('sheetTabNews');
        const viewAi = document.getElementById('sheetViewAi');
        const viewNews = document.getElementById('sheetViewNews');

        const openSheet = (mode = 'ai') => {
            if (!dockSheet) return;
            dockSheet.hidden = false;
            const isNews = mode === 'news';
            tabAi?.classList.toggle('active', !isNews);
            tabNews?.classList.toggle('active', isNews);
            if (viewAi) viewAi.hidden = isNews;
            if (viewNews) viewNews.hidden = !isNews;
        };

        window.__openDockSheet = openSheet;

        tabAi?.addEventListener('click', () => openSheet('ai'));
        tabNews?.addEventListener('click', () => openSheet('news'));
        document.getElementById('dockSheetCloseBtn')?.addEventListener('click', () => {
            if (dockSheet) dockSheet.hidden = true;
        });
        document.getElementById('dockStatusToggle')?.addEventListener('click', () => {
            if (!dockSheet) return;
            if (!dockSheet.hidden && !viewAi?.hidden) dockSheet.hidden = true;
            else openSheet('ai');
        });
        document.getElementById('dockNewsBtn')?.addEventListener('click', () => {
            if (!dockSheet) return;
            if (!dockSheet.hidden && !viewNews?.hidden) dockSheet.hidden = true;
            else openSheet('news');
        });
    }

    // Helper: Haversine distance in km between two Malaysia coordinates

    async function initBanjirZonesLayer() {
        if (!S.glMap || !S.mapReady) return;
        try {
            const res = await fetch('api/flood_zones.php');
            const data = await res.json();
            if (!data.ok || !Array.isArray(data.zones) || !data.zones.length) return;
            S.activeFloodZones = data.zones;

            const outerFeatures = [];
            const coreFeatures = [];
            data.zones.forEach((z, idx) => {
                const seed = Number(z.id || idx + 1);
                outerFeatures.push({
                    type: 'Feature',
                    geometry: { type: 'Polygon', coordinates: makeOrganicFloodPolygon(z.lng, z.lat, z.radius_km, seed) },
                    properties: z,
                });
                coreFeatures.push({
                    type: 'Feature',
                    geometry: { type: 'Polygon', coordinates: makeOrganicFloodPolygon(z.lng, z.lat, z.radius_km * 0.52, seed + 4) },
                    properties: z,
                });
            });

            const beforeLayer = S.glMap.getLayer('jps-rivers-halo') ? 'jps-rivers-halo' : undefined;

            S.glMap.addSource('banjir-outer-src', { type: 'geojson', data: { type: 'FeatureCollection', features: outerFeatures } });
            S.glMap.addSource('banjir-core-src',  { type: 'geojson', data: { type: 'FeatureCollection', features: coreFeatures } });

            // Translucent outer banjir zone (invisible at overview, soft clear crimson tint when zoomed in!)
            S.glMap.addLayer({
                id: 'banjir-zone-outer-fill',
                type: 'fill',
                source: 'banjir-outer-src',
                paint: {
                    'fill-color': [
                        'match', ['get', 'severity'],
                        'Critical', '#DC2626',
                        'Warning',  '#EA580C',
                        '#F59E0B',
                    ],
                    'fill-opacity': [
                        'interpolate', ['linear'], ['zoom'],
                        8.2, 0,
                        9.8, 0.16,
                        12.5, 0.22,
                    ],
                },
            }, beforeLayer);

            // Slightly deeper translucent banjir core right over the flooded road/riverbank
            S.glMap.addLayer({
                id: 'banjir-zone-core-fill',
                type: 'fill',
                source: 'banjir-core-src',
                paint: {
                    'fill-color': [
                        'match', ['get', 'severity'],
                        'Critical', '#B91C1C',
                        'Warning',  '#C2410C',
                        '#D97706',
                    ],
                    'fill-opacity': [
                        'interpolate', ['linear'], ['zoom'],
                        8.8, 0,
                        10.6, 0.18,
                        13.0, 0.24,
                    ],
                },
            }, beforeLayer);

            // Crisp dashed crimson perimeter border when zoomed in
            S.glMap.addLayer({
                id: 'banjir-zone-border',
                type: 'line',
                source: 'banjir-outer-src',
                paint: {
                    'line-color': [
                        'match', ['get', 'severity'],
                        'Critical', '#DC2626',
                        'Warning',  '#EA580C',
                        '#D97706',
                    ],
                    'line-width': ['interpolate', ['linear'], ['zoom'], 9, 1.2, 13, 2.2],
                    'line-dasharray': [3, 2],
                    'line-opacity': ['interpolate', ['linear'], ['zoom'], 8.6, 0, 10.5, 0.72],
                },
            }, beforeLayer);

            S.glMap.on('mouseenter', 'banjir-zone-outer-fill', () => {
                if (S.glMap.getZoom() >= 9.0) S.glMap.getCanvas().style.cursor = 'pointer';
            });
            S.glMap.on('mouseleave', 'banjir-zone-outer-fill', () => {
                if (!S.pickUserLocationMode) S.glMap.getCanvas().style.cursor = '';
            });
            S.glMap.on('click', 'banjir-zone-outer-fill', (e) => {
                if (S.glMap.getZoom() < 9.0 || S.pickUserLocationMode) return;
                const feat = e.features?.[0];
                if (!feat) return;
                e.originalEvent._banjirZoneClicked = true;
                const p = feat.properties;
                const badgeCls = p.severity === 'Critical' ? 'danger' : (p.severity === 'Warning' ? 'warning' : 'alert');
                new maplibregl.Popup({ offset: 8, maxWidth: '280px' })
                    .setLngLat(e.lngLat)
                    .setHTML(`
                        <div class="jps-popup">
                            <div class="jps-popup-head">
                                <strong style="font-size:13px;color:#991B1B;">Banjir Zone · ${esc(p.district)}</strong>
                                <span class="jps-badge sev-${badgeCls}">${esc(p.severity)}</span>
                            </div>
                            <div style="font-size:12px;font-weight:600;color:#0F2942;margin-bottom:4px;">${esc(p.title)}</div>
                            <div style="font-size:11.5px;color:#3F5B73;">
                                Water depth: <strong class="mono">${p.water_depth_cm} cm</strong> · Road: <strong>${esc(p.road_status)}</strong>
                            </div>
                            ${p.pps_shelter ? `<div style="font-size:11px;color:#0369A1;margin-top:3px;font-weight:600;">PPS: ${esc(p.pps_shelter)}</div>` : ''}
                            <a href="report_detail.php?id=${Number(p.id)}" class="btn btn-sm btn-danger w-100 mt-2" style="font-size:11.5px;">View Flood Report &amp; Relief →</a>
                        </div>
                    `)
                    .addTo(S.glMap);
            });

            // Bind live flood zones to their town name labels (and auto-create a dot + town label for ANY new/random flooded place!)
            data.zones.forEach((z) => {
                const distName = formatPlaceTitle(z.district || z.state || 'Flood Zone');
                const key = distName.toLowerCase();
                let entry = cityLabelRegistry.get(key);
                if (!entry) {
                    cityLabelRegistry.forEach((existing) => {
                        if (!entry && haversineKm(Number(z.lat), Number(z.lng), existing.lat, existing.lng) <= 16) {
                            entry = existing;
                        }
                    });
                }
                if (entry) {
                    if (!entry.floodZones.some((f) => f.id === z.id)) {
                        entry.floodZones.push(z);
                    }
                    if (z.severity === 'Critical' || z.severity === 'Warning') {
                        ensureTownFloodDot(entry, z.severity);
                    }
                    refreshTownDotStyle(entry);
                } else {
                    // Random/newly reported Malaysian town -> automatically show red dot + town name pill above it!
                    registerTownLabel({
                        name: distName,
                        lat: z.lat,
                        lng: z.lng,
                        isSub: false,
                        isHot: true,
                        severity: z.severity || 'Warning',
                        floodZone: z,
                    });
                }
            });
            syncMarkerVisibilityRef?.(true);

            // Refresh user distance readout if "You are here" is already placed
            if (S.userLocation && window.__refreshUserDistance) window.__refreshUserDistance();
        } catch { /* ignore */ }
    }

    // Negeri-Aware Zoom-In Live Banjir News Card:
    // ONLY appears when zoomed into a specific Malaysian negeri (z >= 8.4) and automatically switches
    // to that exact negeri's live banjir news whenever you zoom or pan into another negeri!
    function normalizeNegeriName(raw) {
        const s = String(raw || '').trim();
        if (!s) return '';
        const low = s.toLowerCase();
        if (low === 'malacca') return 'Melaka';
        if (low === 'pulau pinang') return 'Penang';
        if (low === 'trengganu') return 'Terengganu';
        if (low.includes('kuala lumpur')) return 'Kuala Lumpur';
        if (low.includes('putrajaya')) return 'Putrajaya';
        if (low.includes('labuan')) return 'Labuan';
        return s;
    }

    function renderNewsListForNegeri(negeriName, articles) {
        const lbl = document.getElementById('liveNewsCityLabel');
        if (lbl) lbl.textContent = negeriName;
        const newsBox = document.getElementById('liveNewsList');
        if (!newsBox) return;
        if (!Array.isArray(articles) || !articles.length) {
            newsBox.innerHTML = `<div class="small text-muted">No recent banjir headlines found for ${esc(negeriName)}.</div>`;
            return;
        }
        newsBox.innerHTML = articles.slice(0, 5).map((a) => `
            <a href="${esc(a.link)}" target="_blank" rel="noopener" class="news-row">
                <div class="fw-semibold small mb-1">${esc(a.title)}</div>
                <div class="text-muted" style="font-size:11.5px;">
                    <span class="fw-semibold">${esc(a.source)}</span> &middot; ${esc(a.published)}
                    <i class="bi bi-box-arrow-up-right ms-1"></i>
                </div>
            </a>
        `).join('');
    }

    function applyNegeriNewsCard(payload) {
        const card = document.getElementById('zoomNewsCard');
        if (!card || !payload || !Array.isArray(payload.articles) || !payload.articles.length) {
            if (card) card.hidden = true;
            return;
        }
        const top = payload.articles[0];
        latestLocalNews = {
            state: payload.state,
            articles: payload.articles,
            thumb: payload.thumb,
            title: top.title,
            source: top.source,
        };

        const thumbEl = document.getElementById('zoomNewsThumb');
        const placeEl = document.getElementById('zoomNewsPlace');
        const headEl = document.getElementById('zoomNewsHeadline');
        const metaEl = document.getElementById('zoomNewsMeta');
        if (thumbEl) thumbEl.src = payload.thumb;
        if (placeEl) placeEl.textContent = `LIVE NEWS · ${payload.state.toUpperCase()}`;
        if (headEl) headEl.textContent = top.title;
        if (metaEl) metaEl.textContent = `${top.source} · +${Math.max(0, payload.articles.length - 1)} more ${payload.state} headlines`;

        renderNewsListForNegeri(payload.state, payload.articles);

        const z = S.glMap ? S.glMap.getZoom() : 0;
        if (z >= NEGERI_NEWS_MIN_ZOOM && zoomNewsDismissedState !== payload.state) {
            card.hidden = false;
        } else {
            card.hidden = true;
        }
    }

    function syncZoomNewsForViewport() {
        const card = document.getElementById('zoomNewsCard');
        if (!S.glMap || !card) return;
        const z = S.glMap.getZoom();
        if (z < NEGERI_NEWS_MIN_ZOOM || !malaysiaLandPolys.length) {
            card.hidden = true;
            activeZoomNegeri = '';
            return;
        }

        const c = S.glMap.getCenter();
        const rawState = findMalaysiaState(c.lng, c.lat);
        if (!rawState) {
            // Over South China Sea / Straits of Malacca / outside Malaysia -> NEVER show news!
            card.hidden = true;
            activeZoomNegeri = '';
            return;
        }

        const negeri = normalizeNegeriName(rawState);
        if (zoomNewsDismissedState === negeri) {
            card.hidden = true;
            activeZoomNegeri = negeri;
            return;
        }

        const key = negeri.toLowerCase();
        if (negeriNewsCache.has(key)) {
            activeZoomNegeri = negeri;
            applyNegeriNewsCard(negeriNewsCache.get(key));
            return;
        }

        // Switching to a brand-new negeri: immediately hide previous negeri's card so stale news NEVER leaks across states!
        if (activeZoomNegeri !== negeri) {
            card.hidden = true;
            activeZoomNegeri = negeri;
        }

        const seq = ++negeriNewsReqSeq;
        fetch(`api/state_news.php?state=${encodeURIComponent(negeri)}`)
            .then((r) => r.json())
            .then((data) => {
                if (!data?.ok || !Array.isArray(data.articles) || !data.articles.length) {
                    if (seq === negeriNewsReqSeq && card) card.hidden = true;
                    return;
                }
                const payload = {
                    state: data.state || negeri,
                    thumb: data.thumb || '',
                    articles: data.articles,
                };
                negeriNewsCache.set(key, payload);

                // Only show if user is STILL zoomed into this exact negeri!
                if (seq !== negeriNewsReqSeq || !S.glMap || S.glMap.getZoom() < NEGERI_NEWS_MIN_ZOOM) return;
                const cur = S.glMap.getCenter();
                const stillState = normalizeNegeriName(findMalaysiaState(cur.lng, cur.lat));
                if (stillState.toLowerCase() !== key) return;
                applyNegeriNewsCard(payload);
            })
            .catch(() => {
                if (seq === negeriNewsReqSeq && card) card.hidden = true;
            });
    }

    function scheduleNegeriZoomNews() {
        clearTimeout(negeriCheckTimer);
        negeriCheckTimer = setTimeout(syncZoomNewsForViewport, 160);
    }

    // Also pre-warm cache when a specific town intel loads (only displayed if viewport is actually zoomed into that negeri!)
    function updateZoomNewsCard(data) {
        if (!data?.ok || !data?.place) return;
        const negeri = normalizeNegeriName(data.place.state || '');
        const articles = data.news?.articles || [];
        if (!negeri || !articles.length) return;
        const fallbackPhotos = [
            'https://images.unsplash.com/photo-1642473479959-ee612e94f13e?auto=format&fit=crop&w=320&q=80',
            'https://images.unsplash.com/photo-1664848191103-84147f4e3f88?auto=format&fit=crop&w=320&q=80',
            'https://images.unsplash.com/photo-1503899036084-c55cdd92da26?auto=format&fit=crop&w=320&q=80',
        ];
        const thumbUrl = data.ground_reports?.[0]?.image_url || fallbackPhotos[negeri.length % fallbackPhotos.length];
        const key = negeri.toLowerCase();
        // Only cache state-level intel (never overwrite a clean state cache with a narrow sub-town query unless empty)
        if (!negeriNewsCache.has(key) && String(data.place.name || '').toLowerCase() === key) {
            negeriNewsCache.set(key, { state: negeri, thumb: thumbUrl, articles });
        }
        scheduleNegeriZoomNews();
    }

    document.getElementById('zoomNewsOpenBtn')?.addEventListener('click', () => {
        if (latestLocalNews?.state && Array.isArray(latestLocalNews.articles)) {
            renderNewsListForNegeri(latestLocalNews.state, latestLocalNews.articles);
        }
        if (window.__openDockSheet) window.__openDockSheet('news');
    });
    document.getElementById('zoomNewsCloseBtn')?.addEventListener('click', () => {
        if (activeZoomNegeri) zoomNewsDismissedState = activeZoomNegeri;
        const card = document.getElementById('zoomNewsCard');
        if (card) card.hidden = true;
    });


    function flyMapToLocation(data, shouldZoom = true) {
        if (!data?.ok || !data?.place || data.place.found === false) return;
        const lat = Number(data.place.lat);
        const lng = Number(data.place.lng);
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
        // Strict Malaysia land bounding check (never fly to foreign coordinates or middle of the sea)
        const inMY = (lat >= 0.85 && lat <= 7.45) && ((lng >= 99.55 && lng <= 104.55) || (lng >= 109.50 && lng <= 119.35));
        if (!inMY) return;

        S.activeLngLat = [lng, lat];
        const coordsEl = document.getElementById('liveCoordsLabel');
        if (coordsEl) coordsEl.textContent = `${lat.toFixed(2)}°N, ${lng.toFixed(2)}°E`;

        if (!S.glMap || !S.mapReady) {
            pendingFlyData = { data, shouldZoom };
            return;
        }

        const riskKey = String(data.risk_level || 'watch').toLowerCase();
        const cls = ['critical', 'warning', 'watch', 'low'].includes(riskKey) ? `radar-${riskKey}` : 'radar-watch';

        if (activeRadarMarker) {
            activeRadarMarker.remove();
            activeRadarMarker = null;
        }
        if (activeRadarLabelMarker) {
            activeRadarLabelMarker.remove();
            activeRadarLabelMarker = null;
        }

        // Only place a dynamic probe dot + town name pill when NOT overlapping "You are here" or an existing town label
        const nearUserPin = S.userLocation
            && Number.isFinite(S.userLocation.lat)
            && Number.isFinite(S.userLocation.lng)
            && haversineKm(lat, lng, S.userLocation.lat, S.userLocation.lng) < 3.0;
        let hasExistingLabel = false;
        cityLabelRegistry.forEach((entry) => {
            if (!hasExistingLabel && (entry.key === String(data.place.name || '').toLowerCase() || haversineKm(lat, lng, entry.lat, entry.lng) < 12.0)) {
                hasExistingLabel = true;
            }
        });

        const isFloodingHere = ['critical', 'warning'].includes(riskKey)
            || (Array.isArray(data.ground_reports) && data.ground_reports.some((r) => ['Critical', 'Warning'].includes(r.severity)));

        if (isFloodingHere && !nearUserPin && !hasExistingLabel) {
            const pinEl = document.createElement('div');
            pinEl.className = `radar-pin ${cls}`;
            pinEl.innerHTML = '<div class="ring"></div><div class="core"></div>';
            if (S.glMap.getZoom() >= 9.0) pinEl.style.display = 'none';

            const rainTxt = data.weather?.ok
                ? `${data.weather.temperature_c}°C · ${data.weather.rain_label || (data.weather.rain_now_mm + ' mm')}`
                : '';
            const ppsTxt = data.place.pps ? `<div class="dot-tip-sub" style="color:#0369A1;font-weight:600;">PPS: ${esc(data.place.pps)}</div>` : '';
            const sevBadgeCls = riskKey === 'critical' ? 'danger' : (riskKey === 'warning' ? 'warning' : (riskKey === 'watch' ? 'alert' : 'normal'));

            const popup = new maplibregl.Popup({ offset: 16 }).setHTML(
                `<strong>${esc(data.place.name)}</strong> · ${esc(data.risk_level)} Risk<div style="font-size:12px;color:#3F5B73;margin-top:2px;">${esc(rainTxt)}</div>${ppsTxt}`
            );

            activeRadarMarker = new maplibregl.Marker({ element: pinEl, subpixelPositioning: true })
                .setLngLat([lng, lat])
                .setPopup(popup)
                .addTo(S.glMap);

            // Put the town/place name label directly above the dot, with hover pop-out on the label!
            const lblEl = document.createElement('button');
            lblEl.type = 'button';
            lblEl.className = 'my-city-marker';
            const dotCls = riskKey === 'critical' ? 'dot-hot' : (riskKey === 'warning' ? 'dot-warning' : (riskKey === 'watch' ? 'dot-alert' : ''));
            lblEl.innerHTML = `<span class="city-mini-dot ${dotCls}"></span><span>${esc(formatPlaceTitle(data.place.name))}</span>`;
            if (S.glMap.getZoom() >= 9.0) lblEl.style.display = 'none';

            lblEl.addEventListener('mouseenter', () => {
                labelHoverPopup
                    ?.setLngLat([lng, lat])
                    .setHTML(`
                        <div class="dot-tip-inner">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <strong style="font-size:12.5px;color:#0F2942;">${esc(formatPlaceTitle(data.place.name))}</strong>
                                <span class="jps-badge sev-${sevBadgeCls}">${esc(data.risk_level)}</span>
                            </div>
                            ${rainTxt ? `<div class="dot-tip-sub">${esc(rainTxt)}</div>` : ''}
                            ${ppsTxt}
                            <div class="dot-tip-hint">Click label to zoom in &amp; refresh</div>
                        </div>
                    `)
                    .addTo(S.glMap);
            });
            lblEl.addEventListener('mouseleave', () => { labelHoverPopup?.remove(); });
            lblEl.addEventListener('click', (e) => {
                e.stopPropagation();
                labelHoverPopup?.remove();
                Core.loadLiveIntel?.(data.place.name, true, true);
            });

            activeRadarLabelMarker = new maplibregl.Marker({ element: lblEl, offset: [0, -18], subpixelPositioning: true })
                .setLngLat([lng, lat])
                .addTo(S.glMap);
        }

        if (shouldZoom) {
            const fly = window.__runMapFlyTo || ((o) => S.glMap.flyTo(o));
            fly({
                center: [lng, lat],
                zoom: 13.6,
                padding: { top: 80, bottom: 240, left: 0, right: 0 },
                pitch: 58,
                bearing: -16,
                duration: 1350,
                essential: true,
            });
            // Popup stays available on marker click; the summary sheet already shows the same numbers
        }
    }

    // Instant 0ms zoom-in helper so clicking any city pill or Malaysian land flies IMMEDIATELY while live APIs load in parallel!
    function startInstantZoom(lng, lat, displayName = '') {
        if (!S.glMap || !S.mapReady || !Number.isFinite(lng) || !Number.isFinite(lat)) return;
        S.activeLngLat = [lng, lat];
        const fly = window.__runMapFlyTo || ((o) => S.glMap.flyTo(o));
        fly({
            center: [lng, lat],
            zoom: 13.6,
            padding: { top: 80, bottom: 240, left: 0, right: 0 },
            pitch: 58,
            bearing: -16,
            duration: 1300,
            essential: true,
        });
        if (displayName) {
            const h = document.getElementById('liveDistrictHeading');
            if (h) h.textContent = displayName;
            const st = document.getElementById('sheetTitle');
            if (st) st.textContent = displayName;
            const sum = document.getElementById('dossierSummary');
            if (sum) sum.textContent = `Loading live weather, JPS rivers, and banjir news for ${displayName}...`;
        }
    }

    Core.flyMapToLocation = flyMapToLocation;
    Core.startInstantZoom = startInstantZoom;
    Core.updateZoomNewsCard = updateZoomNewsCard;

    Object.assign(window.BanjirApp, {
        resetToOverview() {
            if (window.__resetToOverview) window.__resetToOverview(1100);
        },
        focusRiver(station) {
            if (!S.glMap || !station) return;
            const lat = Number(station.lat);
            const lng = Number(station.lng);
            if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
            S.activeLngLat = [lng, lat];

            // Sync Summary Sheet header & telemetry chips to this JPS river station (never show stale previous city!)
            const stTitle = document.getElementById('sheetTitle');
            if (stTitle) stTitle.textContent = `${station.name} · ${station.district}, ${station.state}`;
            const stBadge = document.getElementById('sheetRiskBadge');
            if (stBadge) {
                const statusMap = { DANGER: 'Critical', WARNING: 'Warning', ALERT: 'Watch', NORMAL: 'Cleared' };
                const mapped = statusMap[String(station.status || '').toUpperCase()] || 'Watch';
                stBadge.className = sevClass(mapped);
                stBadge.textContent = `JPS ${station.status}`;
            }
            const telStrip = document.getElementById('liveTelemetryStrip');
            if (telStrip) {
                const chips = [
                    `<span class="telemetry-mini-chip chip-rain-active"><i class="bi bi-water"></i>Level: ${station.level_m} m</span>`,
                    station.danger_m ? `<span class="telemetry-mini-chip"><i class="bi bi-exclamation-triangle"></i>Danger: ${station.danger_m} m (${station.fill_pct}%)</span>` : '',
                    `<span class="telemetry-mini-chip"><i class="bi bi-graph-up-arrow"></i>Trend: ${esc(station.trend || 'Steady')}</span>`,
                    station.basin ? `<span class="telemetry-mini-chip"><i class="bi bi-geo-alt"></i>${esc(station.basin)}</span>` : '',
                ].filter(Boolean);
                telStrip.innerHTML = chips.join('');
            }
            const rainChart = document.getElementById('hourlyRainChart');
            if (rainChart) rainChart.hidden = true;
            const actBox = document.getElementById('interactiveActions');
            if (actBox) {
                actBox.innerHTML = `
                    <button type="button" class="reply-action-btn" data-act="overview"><i class="bi bi-globe-asia-australia"></i>Malaysia</button>
                    <a href="report_form.php?district=${encodeURIComponent(station.district || '')}" class="reply-action-btn"><i class="bi bi-plus-circle"></i>Report Flood Here</a>
                `;
                actBox.hidden = false;
                actBox.querySelector('[data-act="overview"]')?.addEventListener('click', () => {
                    if (window.__resetToOverview) window.__resetToOverview(1100);
                });
            }

            const fly = window.__runMapFlyTo || ((o) => S.glMap.flyTo(o));
            fly({
                center: [lng, lat],
                zoom: 12.2,
                padding: { top: 80, bottom: 220, left: 0, right: 0 },
                pitch: 45,
                bearing: 0,
                duration: 1800,
                essential: true,
            });
            S.glMap.once('moveend', () => {
                new maplibregl.Popup({ offset: 10, maxWidth: '280px' })
                    .setLngLat([lng, lat])
                    .setHTML(jpsPopupHtml(station))
                    .addTo(S.glMap);
            });
        },
        fitLandPoints(points) {
            if (!S.glMap || !Array.isArray(points) || !points.length) return;
            const valid = points.filter((pt) => {
                const lat = Number(pt.lat), lng = Number(pt.lng);
                return Number.isFinite(lat) && Number.isFinite(lng) && ((lng >= 99.55 && lng <= 104.55) || (lng >= 109.50 && lng <= 119.35));
            });
            if (!valid.length) return;
            if (valid.length === 1) {
                const fly = window.__runMapFlyTo || ((o) => S.glMap.flyTo(o));
                fly({ center: [Number(valid[0].lng), Number(valid[0].lat)], zoom: 10.5, pitch: 0, bearing: 0, padding: { top: 0, bottom: 0, left: 0, right: 0 }, duration: 1400, essential: true });
                return;
            }
            const bounds = new maplibregl.LngLatBounds();
            valid.forEach((pt) => bounds.extend([Number(pt.lng), Number(pt.lat)]));
            S.glMap.fitBounds(bounds, {
                padding: { top: 130, bottom: 130, left: 80, right: 80 },
                maxZoom: 7.4,
                pitch: 0,
                bearing: 0,
                duration: 1400,
            });
        },
        controlMap(command, layer = '') {
            if (!S.glMap && !['open_news', 'open_summary', 'close_sheet'].includes(command)) return;
            if (command === 'overview') {
                if (window.__resetToOverview) window.__resetToOverview(1100);
            } else if (command === 'zoom_3d') {
                (window.__runMapFlyTo || ((o) => S.glMap.flyTo(o)))({ center: S.activeLngLat, zoom: 14.5, pitch: 56, bearing: -15, duration: 1600, essential: true });
            } else if (command === 'play_radar') {
                if (!radarPlaying) document.getElementById('mapRadarPlayBtn')?.click();
            } else if (command === 'pause_radar') {
                if (radarPlaying) document.getElementById('mapRadarPlayBtn')?.click();
            } else if (command === 'show_layer' || command === 'hide_layer') {
                const wantOn = command === 'show_layer';
                if (layer === 'rain' && radarEnabled !== wantOn) document.getElementById('mapRadarToggleBtn')?.click();
                if (layer === 'rivers' && riversEnabled !== wantOn) document.getElementById('mapRiversToggleBtn')?.click();
            } else if (command === 'map_mode' && ['auto', 'satellite', 'tactical'].includes(layer)) {
                satelliteForceMode = layer;
                applySatelliteMode();
            } else if (command === 'open_news') {
                if (window.__openDockSheet) window.__openDockSheet('news');
            } else if (command === 'open_summary') {
                if (window.__openDockSheet) window.__openDockSheet('ai');
            } else if (command === 'close_sheet') {
                const ds = document.getElementById('dockSheet');
                if (ds) ds.hidden = true;
            }
        },
    });

    initMalaysia3DMap();
    initNationalStatus();

    // Initial background scan keeps full Malaysia map 100% open & unobstructed (sheet closed!)
    if (document.getElementById('liveDistrictPanel')) {
        Core.loadLiveIntel?.('Kuantan', false, false);
    }
})();
