/**
 * BanjirWatch Live Location Dossier & Telemetry Renderer
 * - Loads live weather, 12-hour rainfall forecast bars, MetMalaysia advisories & banjir news
 * - Updates the compact bottom dock bar & expandable Summary / News sheet
 */
(function () {
    'use strict';
    const Core = window.BanjirCore;
    if (!Core) return;
    const { esc, sevClass, formatReplyHtml, setNat } = Core;
    const S = Core.state;

    function renderInteractiveButtons(data) {
        const box = document.getElementById('interactiveActions');
        if (!box) return;
        if (!data || !data.place) {
            box.hidden = true;
            box.innerHTML = '';
            return;
        }

        const place = data.place.name || 'Malaysia';
        const gList = data.ground_reports || [];
        const buttons = [];

        if (gList.length) {
            buttons.push(`<a href="report_detail.php?id=${gList[0].id}" class="reply-action-btn primary"><i class="bi bi-file-earmark-text"></i>Report (${gList[0].water_depth_cm} cm)</a>`);
        }

        buttons.push(`<button type="button" class="reply-action-btn" data-act="zoom-3d"><i class="bi bi-badge-3d"></i>3D Street Zoom</button>`);
        buttons.push(`<button type="button" class="reply-action-btn" data-act="overview"><i class="bi bi-globe-asia-australia"></i>Malaysia</button>`);
        buttons.push(`<a href="report_form.php?district=${encodeURIComponent(place)}" class="reply-action-btn"><i class="bi bi-plus-circle"></i>Report Here</a>`);

        box.innerHTML = buttons.join('');
        box.hidden = false;

        box.querySelector('[data-act="zoom-3d"]')?.addEventListener('click', () => {
            (window.__runMapFlyTo || ((o) => S.glMap?.flyTo(o)))({ center: S.activeLngLat, zoom: 15.2, pitch: 62, bearing: 20, duration: 1900, essential: true });
        });
        box.querySelector('[data-act="overview"]')?.addEventListener('click', () => {
            window.__resetToOverview?.(1350);
        });
    }

    // 3. Render Live Area Monitor + Warnings + News Rail + Top Alert Ticker
    function renderIntelSection(data, customBriefing = null, actionLabels = null, shouldZoom = true) {
        if (!data || !data.ok) return;

        const placeName = data.place?.name || 'Malaysia';
        const stateName = data.place?.state || '';
        const set = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };

        // Compact bottom dock summary update (never duplicate state like "George Town, Penang, Penang")
        set('liveDistrictHeading', placeName);
        const alreadyHasState = stateName && placeName.toLowerCase().includes(stateName.toLowerCase());
        set('sheetTitle', (stateName && !alreadyHasState) ? `${placeName}, ${stateName}` : placeName);
        set('liveNewsCityLabel', placeName);

        const riskEl = document.getElementById('liveCityRisk');
        const sheetRisk = document.getElementById('sheetRiskBadge');
        [riskEl, sheetRisk].forEach((el) => {
            if (!el) return;
            el.className = sevClass(data.risk_level);
            el.textContent = data.risk_level;
        });

        const dockDot = document.getElementById('dockStatusDot');
        if (dockDot) {
            dockDot.style.background = data.risk_level === 'Critical' ? '#DC2626'
                : (data.risk_level === 'Warning' ? '#D97706'
                : (data.risk_level === 'Watch' ? '#0284C7' : '#16A34A'));
        }

        const gList = data.ground_reports || [];
        const tempStr = data.weather?.ok ? `${data.weather.temperature_c}°C` : '--°C';
        const isRaining = Boolean(data.weather?.is_raining);
        const rainStr = data.weather?.ok
            ? (isRaining
                ? (data.weather.rain_now_mm >= 0.1 ? `Raining ${data.weather.rain_now_mm}mm` : 'Raining now')
                : (data.weather.condition || 'Dry'))
            : '--';
        const windStr = data.weather?.ok
            ? `${data.weather.wind_kmh} km/h ${data.weather.wind_compass || ''}${data.weather.wind_gust_kmh > data.weather.wind_kmh + 3 ? ` (Gusts ${data.weather.wind_gust_kmh})` : ''}`
            : '';
        const repStr = gList.length ? `${gList.length} ${gList.length === 1 ? 'report' : 'reports'}` : '0 reports';
        set('dockMetricsText', `${tempStr} · ${rainStr} · ${repStr}`);

        // Live Telemetry Strip inside expanded Summary Sheet (Weather, Rain, Pressure, MetMalaysia, Wind, Wave, River)
        const telStrip = document.getElementById('liveTelemetryStrip');
        if (telStrip) {
            const chips = [];
            if (data.weather?.ok) {
                chips.push(`<span class="telemetry-mini-chip"><i class="bi bi-thermometer-half"></i>${data.weather.temperature_c}°C · ${esc(data.weather.condition)}</span>`);
                chips.push(`<span class="telemetry-mini-chip ${isRaining ? 'chip-rain-active' : ''}"><i class="bi bi-cloud-rain-heavy"></i>${esc(data.weather.rain_label || (data.weather.rain_now_mm + ' mm'))} · 3d: ${data.weather.rain_3day_mm} mm</span>`);
                chips.push(`<span class="telemetry-mini-chip"><i class="bi bi-wind"></i>${esc(windStr)}</span>`);
                if (data.weather.pressure_hpa) {
                    chips.push(`<span class="telemetry-mini-chip"><i class="bi bi-speedometer2"></i>${data.weather.pressure_hpa} hPa</span>`);
                }
            }
            if (data.met_forecast?.ok && data.met_forecast.current_text) {
                chips.push(`<span class="telemetry-mini-chip ${data.met_forecast.is_raining ? 'chip-rain-active' : ''}"><i class="bi bi-broadcast"></i>MetMalaysia (${esc(data.met_forecast.period)}): ${esc(data.met_forecast.current_text)}</span>`);
            }
            if (data.marine?.ok) {
                const st = data.marine.sea_temp_c !== null ? ` · Sea ${data.marine.sea_temp_c}°C` : '';
                chips.push(`<span class="telemetry-mini-chip"><i class="bi bi-tsunami"></i>Wave ${data.marine.wave_height_m}m${st}</span>`);
            }
            if (data.jps_river?.ok) {
                const isHotRiv = ['ALERT', 'WARNING', 'DANGER'].includes(String(data.jps_river.status || '').toUpperCase());
                chips.push(`<span class="telemetry-mini-chip ${isHotRiv ? 'chip-rain-active' : ''}"><i class="bi bi-water"></i>JPS ${esc(data.jps_river.name)}: ${data.jps_river.level_m}m (${esc(data.jps_river.status)})</span>`);
            } else if (data.flood?.ok) {
                chips.push(`<span class="telemetry-mini-chip"><i class="bi bi-water"></i>River ${data.flood.river_discharge_m3s} m³/s</span>`);
            }
            telStrip.innerHTML = chips.join('');
        }

        // 12-Hour Meteorological Rainfall Forecast Bar Chart
        const rainChart = document.getElementById('hourlyRainChart');
        if (rainChart) {
            const hrs = data.weather?.hourly_rain || [];
            if (hrs.length) {
                const maxMm = Math.max(2.0, ...hrs.map((h) => Number(h.mm || 0)));
                const peakMm = Math.max(...hrs.map((h) => Number(h.mm || 0)));
                const barsHtml = hrs.map((h) => {
                    const mm = Number(h.mm || 0);
                    const pct = mm > 0 ? Math.max(14, Math.round((mm / maxMm) * 100)) : Math.max(8, Math.round((Number(h.prob || 0) / 100) * 35));
                    const isHeavy = mm >= 4.0;
                    return `
                        <div class="rain-col" title="${esc(h.hour)}: ${mm} mm (${h.prob}% rain chance)">
                            <div class="rain-bar-track">
                                <div class="rain-bar-fill ${isHeavy ? 'heavy' : ''}" style="height:${pct}%;opacity:${mm > 0 ? 1 : 0.35};"></div>
                            </div>
                            <span class="rain-col-lbl">${esc(h.hour)}</span>
                        </div>
                    `;
                }).join('');
                rainChart.innerHTML = `
                    <div class="hourly-rain-head">
                        <span><i class="bi bi-bar-chart-fill text-civic me-1"></i>12-Hour Rainfall Forecast</span>
                        <span class="mono">Peak ${peakMm.toFixed(1)} mm/h</span>
                    </div>
                    <div class="hourly-rain-bars">${barsHtml}</div>
                `;
                rainChart.hidden = false;
            } else {
                rainChart.hidden = true;
            }
        }

        // Action pills & Briefing text
        const actionsEl = document.getElementById('dossierActions');
        if (actionsEl && Array.isArray(actionLabels)) {
            actionsEl.innerHTML = actionLabels.map((l) =>
                `<span class="action-pill"><i class="bi bi-check2-circle me-1"></i>${esc(l)}</span>`
            ).join('');
        } else if (actionsEl && customBriefing === null) {
            actionsEl.innerHTML = '';
        }

        const summaryEl = document.getElementById('dossierSummary');
        if (summaryEl) {
            const text = customBriefing || `${data.advice} ${gList.length ? `Active local report: ${gList[0].title} (${gList[0].water_depth_cm} cm, ${gList[0].road_status}).` : ''}`;
            summaryEl.innerHTML = formatReplyHtml(text);
        }

        // Smooth 3D flyTo + pulsing radar beacon + interactive buttons + zoom-in local news card
        Core.updateZoomNewsCard?.(data);
        Core.flyMapToLocation?.(data, shouldZoom);
        renderInteractiveButtons(data);

        // Pulse the panel gently when updated
        const panel = document.getElementById('liveDistrictPanel');
        if (panel) {
            panel.classList.remove('panel-updated');
            void panel.offsetWidth;
            panel.classList.add('panel-updated');
        }

        // Update Top MetMalaysia Ticker + Warnings List
        const warnings = data.met_warnings?.warnings || [];
        setNat('natWarnings', String(data.met_warnings?.count ?? warnings.length), warnings.length > 0);
        const tickerEl = document.getElementById('metTickerText');
        if (tickerEl) {
            tickerEl.textContent = warnings.length
                ? `MetMalaysia: ${warnings[0].title} — ${warnings[0].text}`
                : 'MetMalaysia: No active severe national thunderstorm or continuous rain warnings at this hour.';
        }

        const warnBox = document.getElementById('metWarningsList');
        if (warnBox) {
            if (data.met_warnings && data.met_warnings.ok === false) {
                warnBox.innerHTML = `<div class="small text-warning-emphasis p-2 bg-light rounded-2"><i class="bi bi-wifi-off me-1"></i>${esc(data.met_warnings.error || 'MetMalaysia warnings temporarily unavailable.')}</div>`;
            } else if (!warnings.length) {
                warnBox.innerHTML = `<div class="small text-muted p-2 bg-light rounded-2"><i class="bi bi-check-circle text-success me-1"></i>No active MetMalaysia severe warnings right now.</div>`;
            } else {
                warnBox.innerHTML = warnings.slice(0, 3).map((w) => {
                    const lvl = w.level === 'severe' ? 'severe' : (w.level === 'storm' ? 'storm' : 'rain');
                    const statesHtml = Array.isArray(w.states) && w.states.length
                        ? `<div class="warn-states">${w.states.map((s) => `<span class="warn-state-tag">${esc(s)}</span>`).join('')}</div>`
                        : '';
                    const untilHtml = w.until ? `<span class="warn-until">${esc(w.until)}</span>` : '';
                    return `
                        <div class="warning-item warn-${lvl}">
                            <div class="warn-head">
                                <span class="warn-dot"></span>
                                <span class="warn-title">${esc(w.title)}</span>
                                ${untilHtml}
                            </div>
                            ${statesHtml}
                            <div class="warn-desc" title="${esc(w.full_text || w.text)}">${esc(w.text)}</div>
                        </div>
                    `;
                }).join('');
            }
        }

        // Live Banjir News Rail
        const newsBox = document.getElementById('liveNewsList');
        if (newsBox) {
            const articles = data.news?.articles || [];
            if (data.news && data.news.ok === false) {
                newsBox.innerHTML = `<div class="small text-warning-emphasis"><i class="bi bi-wifi-off me-1"></i>${esc(data.news.error || 'Live banjir news feed temporarily unavailable.')}</div>`;
            } else if (!articles.length) {
                newsBox.innerHTML = `<div class="small text-muted">No recent banjir headlines found for ${esc(placeName)}.</div>`;
            } else {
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
        }
    }

    let intelReqSeq = 0;

    function showIntelUnavailable(label, msg) {
        const summaryEl = document.getElementById('dossierSummary');
        const riskEl = document.getElementById('liveCityRisk');
        const sheetRisk = document.getElementById('sheetRiskBadge');
        if (summaryEl) {
            summaryEl.textContent = msg || `Live weather and flood telemetry for ${label || 'this area'} is temporarily unavailable. Please retry shortly.`;
        }
        [riskEl, sheetRisk].forEach((el) => {
            if (el) {
                el.className = 'status-pill status-watch';
                el.textContent = 'Offline';
            }
        });
    }

    async function loadLiveIntel(city, shouldZoom = false, openSummary = false) {
        const seq = ++intelReqSeq;
        let alreadyFlew = false;
        if (shouldZoom && window.BANJIR_DISTRICTS && window.BANJIR_DISTRICTS[city]) {
            const info = window.BANJIR_DISTRICTS[city];
            Core.startInstantZoom?.(Number(info.lng), Number(info.lat), city);
            alreadyFlew = true;
            if (openSummary && window.__openDockSheet) window.__openDockSheet('ai');
        }
        try {
            const res = await fetch('api/flood_intel.php?location=' + encodeURIComponent(city));
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (seq !== intelReqSeq) return; // ignore stale response if user clicked another town!
            if (!data.ok) {
                showIntelUnavailable(city, data.error);
                return;
            }
            renderIntelSection(data, null, null, shouldZoom && !alreadyFlew);
            if (openSummary && window.__openDockSheet) window.__openDockSheet('ai');
        } catch {
            if (seq === intelReqSeq) showIntelUnavailable(city);
        }
    }

    async function loadCoordIntel(lat, lng, stateName = '', label = '') {
        const seq = ++intelReqSeq;
        Core.startInstantZoom?.(Number(lng), Number(lat), label || stateName || 'Malaysia');
        if (window.__openDockSheet) window.__openDockSheet('ai');
        try {
            const stateQs = stateName ? `&state=${encodeURIComponent(stateName)}` : '';
            const labelQs = label ? `&label=${encodeURIComponent(label)}` : '';
            const res = await fetch(`api/flood_intel.php?lat=${encodeURIComponent(lat.toFixed(5))}&lng=${encodeURIComponent(lng.toFixed(5))}${stateQs}${labelQs}`);
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (seq !== intelReqSeq) return;
            if (!data.ok) {
                showIntelUnavailable(label || stateName, data.error);
                return;
            }
            renderIntelSection(data, null, null, false);
            if (window.__openDockSheet) window.__openDockSheet('ai');
        } catch {
            if (seq === intelReqSeq) showIntelUnavailable(label || stateName);
        }
    }

    Core.renderIntelSection = renderIntelSection;
    Core.loadLiveIntel = loadLiveIntel;
    Core.loadCoordIntel = loadCoordIntel;
    if (window.BanjirApp) {
        window.BanjirApp.renderIntelSection = renderIntelSection;
    }
})();
