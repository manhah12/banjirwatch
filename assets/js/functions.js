/**
 * BanjirWatch Shared Helpers & General Page Functions
 * - Shared utilities & BanjirCore namespace used by map.js, location.js, dossier.js, and ai.js
 * - Scroll reveals & Bootstrap delete confirmation modal
 * - Live AJAX search, filter, and sort on Ground Reports (reports.php)
 * - Single-report live telemetry (report_detail.php) & Admin Java Servlet bridge (admin.php)
 */
(function () {
    'use strict';

    const esc = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    const sevClass = (sev) => {
        if (sev === 'Critical' || sev === 'HIGH ALERT') return 'status-pill status-critical';
        if (sev === 'Warning' || sev === 'WARNING') return 'status-pill status-warning';
        if (sev === 'Watch' || sev === 'WATCH') return 'status-pill status-watch';
        return 'status-pill status-cleared';
    };

    function formatReplyHtml(rawText) {
        const safe = esc(rawText || '').trim();
        if (!safe) return '';
        const lines = safe
            .split(/\r?\n/)
            .map((line) => line.replace(/^#{1,6}\s+/, '').replace(/^[\-\*\u2022]\s+/, '').trim())
            .filter(Boolean)
            .map((line) => line.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/\*(.+?)\*/g, '<em>$1</em>'));
        return lines.map((l) => `<p>${l}</p>`).join('');
    }

    function formatPlaceTitle(str) {
        const clean = String(str || '').trim();
        if (!clean) return 'Malaysia';
        if (clean === clean.toUpperCase() || clean === clean.toLowerCase()) {
            return clean.toLowerCase().replace(/\b([a-z])/g, (_, ch) => ch.toUpperCase());
        }
        return clean;
    }

    function setNat(id, value, hot = false) {
        const el = document.getElementById(id);
        if (!el) return;
        el.textContent = value;
        el.classList.toggle('is-hot', hot);
    }

    function haversineKm(lat1, lng1, lat2, lng2) {
        const R = 6371;
        const dLat = ((lat2 - lat1) * Math.PI) / 180;
        const dLng = ((lng2 - lng1) * Math.PI) / 180;
        const a = Math.sin(dLat / 2) ** 2
            + Math.cos((lat1 * Math.PI) / 180) * Math.cos((lat2 * Math.PI) / 180) * Math.sin(dLng / 2) ** 2;
        return 2 * R * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function makeOrganicFloodPolygon(lng, lat, radiusKm, seed = 1) {
        const pts = [];
        const steps = 28;
        const latDeg = radiusKm / 111.0;
        const lngDeg = radiusKm / (111.0 * Math.cos((lat * Math.PI) / 180));
        const p1 = (seed * 1.7) % 6.28;
        const p2 = (seed * 2.9) % 6.28;
        for (let i = 0; i <= steps; i++) {
            const ang = (i / steps) * Math.PI * 2;
            const lobe = 1 + 0.20 * Math.sin(ang * 2 + p1) + 0.12 * Math.cos(ang * 3 + p2) + 0.06 * Math.sin(ang * 5);
            pts.push([lng + Math.cos(ang) * lngDeg * lobe, lat + Math.sin(ang) * latDeg * lobe]);
        }
        return [pts];
    }

    // Shared cross-module state & registry
    const Core = {
        esc,
        sevClass,
        formatReplyHtml,
        formatPlaceTitle,
        setNat,
        haversineKm,
        makeOrganicFloodPolygon,
        state: {
            glMap: null,
            mapReady: false,
            activeLngLat: [103.3260, 3.8077],
            activeFloodZones: [],
            pickUserLocationMode: false,
            userLocation: null,
        },
    };
    window.BanjirCore = Core;

    // 1. Scroll reveals (for subpages like about.php / login.php)
    document.querySelectorAll('.reveal-up').forEach((el) => el.classList.add('is-visible'));

    // 2. Delete Confirmation Modal (Criteria A(d)(v))
    const modalEl = document.getElementById('confirmDeleteModal');
    const modalMsg = document.getElementById('confirmDeleteMessage');
    const confirmBtn = document.getElementById('confirmDeleteBtn');
    let pendingForm = null;

    if (modalEl && window.bootstrap) {
        const modal = new bootstrap.Modal(modalEl);
        document.addEventListener('submit', (e) => {
            const form = e.target;
            if (form && form.matches('form[data-confirm-delete]') && !form.dataset.confirmed) {
                e.preventDefault();
                pendingForm = form;
                modalMsg.textContent = form.dataset.confirmDelete || 'Are you sure you want to delete this record?';
                modal.show();
            }
        });
        confirmBtn?.addEventListener('click', () => {
            if (pendingForm) {
                pendingForm.dataset.confirmed = '1';
                modal.hide();
                pendingForm.submit();
            }
        });
        modalEl.addEventListener('hidden.bs.modal', () => { pendingForm = null; });
    }

    // 3. Non-map alert ticker fallback + single report page telemetry
    if (!document.getElementById('liveDistrictPanel') && document.getElementById('metTickerText')) {
        fetch('api/flood_intel.php?location=Kuantan')
            .then((r) => r.json())
            .then((d) => {
                const w = d.met_warnings?.warnings || [];
                const t = document.getElementById('metTickerText');
                if (t) t.textContent = w.length ? `MetMalaysia: ${w[0].title} — ${w[0].text}` : 'MetMalaysia: No active severe weather warnings right now.';
            })
            .catch(() => {});
    }

    const singleIntel = document.querySelector('[data-single-intel]');
    if (singleIntel) {
        fetch('api/flood_intel.php?location=' + encodeURIComponent(singleIntel.dataset.singleIntel))
            .then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
            .then((d) => {
                if (!d.ok) {
                    singleIntel.textContent = d.error || 'Live telemetry unavailable';
                    return;
                }
                const w = d.weather?.ok ? `${d.weather.temperature_c}°C, ${d.weather.rain_now_mm}mm rain` : 'Weather N/A';
                const f = d.flood?.ok ? `River ${d.flood.river_discharge_m3s} m³/s` : '';
                singleIntel.textContent = [w, f, `${d.risk_level} Risk`].filter(Boolean).join(' · ');
            })
            .catch(() => { singleIntel.textContent = 'Live telemetry unavailable'; });
    }

    // 4. Live AJAX Filtering & Sorting for Ground Report Cards (reports.php)
    const filterForm = document.getElementById('filterForm');
    const reportsGrid = document.getElementById('reportsGrid');
    const resultsCounter = document.getElementById('resultsCounter');
    const reportsErrorAlert = document.getElementById('reportsErrorAlert');
    const filterQ = document.getElementById('filterQ');
    const filterDistrict = document.getElementById('filterDistrict');
    const filterSeverity = document.getElementById('filterSeverity');
    const filterRoad = document.getElementById('filterRoad');
    const filterVerified = document.getElementById('filterVerified');
    const filterSort = document.getElementById('filterSort');
    const sevTabs = document.querySelectorAll('#severityPills .sev-tab');

    async function fetchAndRenderReports(highlight = false) {
        if (!reportsGrid || !filterForm) return;
        const params = new URLSearchParams({
            q: (filterQ?.value || '').trim(),
            district: filterDistrict?.value || '',
            severity: filterSeverity?.value || '',
            road: filterRoad?.value || '',
            verified: filterVerified?.value || '',
            sort: filterSort?.value || 'newest',
        });

        reportsGrid.style.opacity = '0.55';
        if (reportsErrorAlert) reportsErrorAlert.hidden = true;
        try {
            const res = await fetch('api/reports.php?' + params.toString());
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            reportsGrid.style.opacity = '1';
            if (!data.ok) {
                if (reportsErrorAlert) {
                    reportsErrorAlert.textContent = data.error || 'Could not refresh flood reports right now.';
                    reportsErrorAlert.hidden = false;
                }
                return;
            }

            if (resultsCounter) {
                resultsCounter.textContent = `Showing ${data.count} ${data.count === 1 ? 'report' : 'reports'}`;
            }

            if (!data.reports.length) {
                reportsGrid.innerHTML = `
                    <div class="col-12">
                        <div class="empty-state text-center py-5">
                            <h5 class="fw-bold mb-1">No ground reports match that filter</h5>
                            <p class="text-muted small mb-3">Reset filters to view all active Malaysia flood reports.</p>
                            <button type="button" class="btn btn-civic-outline btn-sm" id="emptyResetBtn">Show All Reports</button>
                        </div>
                    </div>`;
                document.getElementById('emptyResetBtn')?.addEventListener('click', resetFilters);
                return;
            }

            reportsGrid.innerHTML = data.reports.map((rep) => {
                const pct = Math.min(100, Math.max(6, Number(rep.water_depth_cm) || 0));
                const sevLow = String(rep.severity || 'watch').toLowerCase();
                const verBadge = Number(rep.verified)
                    ? '<span class="ms-1 text-success" title="Verified by NGO Coordinator"><i class="bi bi-patch-check-fill"></i></span>'
                    : '<span class="ms-1 text-muted fw-normal" style="font-size:11px;">(Pending)</span>';
                return `
                <div class="col-lg-6">
                    <article class="split-report-card h-100 ${highlight ? 'ai-highlighted' : ''}" data-report-id="${rep.id}">
                        <a href="report_detail.php?id=${rep.id}" class="split-media">
                            <img src="${esc(rep.image_url)}" alt="${esc(rep.title)}" loading="lazy"
                                 onerror="this.src='https://images.unsplash.com/photo-1642473479959-ee612e94f13e?auto=format&fit=crop&w=800&q=80'">
                            <span class="${sevClass(rep.severity)} split-sev">${esc(rep.severity)}</span>
                        </a>
                        <div class="split-body">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                <span class="small fw-semibold text-civic">${esc(rep.district)}, ${esc(rep.state)}${verBadge}</span>
                                <span class="mono small fw-bold">${rep.water_depth_cm} cm</span>
                            </div>
                            <h3 class="split-title mb-1">
                                <a href="report_detail.php?id=${rep.id}">${esc(rep.title)}</a>
                            </h3>
                            <p class="split-desc small text-muted mb-2">${esc(rep.description)}</p>
                            <div class="depth-meter mb-2"><div class="depth-fill depth-${sevLow}" style="width:${pct}%;"></div></div>
                            <div class="mt-auto d-flex flex-wrap justify-content-between align-items-center gap-2 pt-1">
                                <span class="road-chip"><i class="bi bi-signpost-split me-1"></i>${esc(rep.road_status)}</span>
                                <a href="report_detail.php?id=${rep.id}" class="split-link">Details &amp; Relief <i class="bi bi-arrow-right"></i></a>
                            </div>
                        </div>
                    </article>
                </div>`;
            }).join('');
        } catch {
            reportsGrid.style.opacity = '1';
            if (reportsErrorAlert) {
                reportsErrorAlert.textContent = 'Unable to refresh live reports right now. Please check your connection and try again.';
                reportsErrorAlert.hidden = false;
            }
        }
    }

    function resetFilters() {
        if (!filterForm) return;
        if (filterQ) filterQ.value = '';
        if (filterDistrict) filterDistrict.value = '';
        if (filterSeverity) filterSeverity.value = '';
        if (filterRoad) filterRoad.value = '';
        if (filterVerified) filterVerified.value = '';
        if (filterSort) filterSort.value = 'newest';
        sevTabs.forEach((p) => p.classList.toggle('active', p.dataset.severity === ''));
        fetchAndRenderReports();
    }

    function applyFilters(filters, noScroll = false) {
        if (!filterForm) {
            if (noScroll) return;
            const qs = new URLSearchParams();
            Object.entries(filters || {}).forEach(([k, v]) => { if (v) qs.set(k, v); });
            window.location.href = 'reports.php' + (qs.toString() ? '?' + qs.toString() : '');
            return;
        }
        if (filterQ) filterQ.value = filters.q || '';
        if (filterDistrict) {
            const d = filters.district || '';
            const hasOpt = Array.from(filterDistrict.options).some((o) => o.value.toLowerCase() === d.toLowerCase());
            if (d && !hasOpt) {
                const opt = document.createElement('option');
                opt.value = d;
                opt.textContent = d;
                filterDistrict.appendChild(opt);
            }
            filterDistrict.value = d;
        }
        if (filterSeverity) filterSeverity.value = filters.severity || '';
        if (filterRoad) filterRoad.value = filters.road || '';
        if (filterVerified && filters.verified !== undefined) filterVerified.value = filters.verified || '';
        if (filterSort) filterSort.value = filters.sort || 'newest';
        sevTabs.forEach((p) => p.classList.toggle('active', p.dataset.severity === (filters.severity || '')));
        fetchAndRenderReports(true);
        if (!noScroll) {
            document.getElementById('reports-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    if (filterForm) {
        filterForm.addEventListener('submit', (e) => { e.preventDefault(); fetchAndRenderReports(); });
        let t;
        filterQ?.addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => fetchAndRenderReports(), 250); });
        [filterDistrict, filterRoad, filterVerified, filterSort].forEach((sel) => sel?.addEventListener('change', () => fetchAndRenderReports()));
        sevTabs.forEach((tab) => {
            tab.addEventListener('click', () => {
                if (filterSeverity) filterSeverity.value = tab.dataset.severity || '';
                sevTabs.forEach((p) => p.classList.toggle('active', p === tab));
                fetchAndRenderReports();
            });
        });
        document.getElementById('resetFiltersBtn')?.addEventListener('click', resetFilters);
    }

    // 5. Admin Java Servlet Bridge KPIs (admin.php)
    if (document.body.dataset.page === 'admin.php') {
        const setBadgeFallback = () => {
            const badge = document.getElementById('servletStatusBadge');
            if (!badge) return;
            const isLocal = badge.dataset.local === '1';
            badge.innerHTML = isLocal
                ? '<span class="dot-idle"></span> PHP Fallback (Tomcat off)'
                : '<span class="dot-live"></span> Risk Engine: PHP Active';
        };

        fetch('api/servlet_bridge.php')
            .then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
            .then((d) => {
                if (!d.ok) {
                    setBadgeFallback();
                    return;
                }
                const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
                set('kpiCritical', d.critical_reports);
                set('kpiPendingAid', d.pending_aid);
                set('kpiRiskTier', d.risk_tier);
                const badge = document.getElementById('servletStatusBadge');
                if (badge) {
                    const isLocal = badge.dataset.local === '1';
                    const servletUrl = badge.dataset.servletUrl || '';
                    if (d.source === 'java-servlet' && servletUrl) {
                        badge.innerHTML = `<a href="${esc(servletUrl)}" target="_blank" rel="noopener" class="text-decoration-none text-reset d-inline-flex align-items-center gap-1" title="Open Java Servlet"><span class="dot-live"></span> Java Servlet: Active</a>`;
                    } else {
                        badge.innerHTML = isLocal
                            ? '<span class="dot-live"></span> Risk Engine: PHP Active (Tomcat off)'
                            : '<span class="dot-live"></span> Risk Engine: PHP Active';
                    }
                }
            })
            .catch(setBadgeFallback);

        // Populate Admin Edit User modal cleanly from row attributes
        const editUserModalEl = document.getElementById('editUserModal');
        const editUserForm = editUserModalEl?.querySelector('form');
        document.querySelectorAll('.edit-user-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (editUserForm) {
                    editUserForm.classList.remove('was-validated');
                    editUserForm.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
                }
                const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v || ''; };
                setVal('eu_id', btn.dataset.id);
                setVal('eu_full_name', btn.dataset.name);
                setVal('eu_email', btn.dataset.email);
                setVal('eu_phone', btn.dataset.phone);
                setVal('eu_district', btn.dataset.district);
                setVal('eu_role', btn.dataset.role || 'user');
            });
        });
        if (editUserModalEl && editUserModalEl.dataset.reopen === '1' && window.bootstrap) {
            new bootstrap.Modal(editUserModalEl).show();
        }
    }

    // Base public API (extended by dossier.js and map.js)
    window.BanjirApp = {
        esc,
        sevClass,
        formatReplyHtml,
        applyFilters,
        getUserLocation() { return Core.state.userLocation; },
        getMap() { return Core.state.glMap; },
        getActiveLngLat() { return Core.state.activeLngLat; },
    };
})();
