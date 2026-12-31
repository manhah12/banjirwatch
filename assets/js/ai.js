/**
 * BanjirWatch Inline AI Controller (No corner chat popup)
 * Connects the main command bar directly to DeepSeek so natural queries control:
 * - Live flood telemetry, radar, JPS rivers, MetMalaysia warnings, banjir news & reports
 * - Scalable floating YouTube / MP4 Video Player with Audio
 * - Gemini Google Search Grounding web search + clickable web source pills
 * - 3D Drone Orbit / Flood Tours, Geodesic Route Drawer, Voice Announcer, and Map FX
 */
(function () {
    'use strict';

    const STORAGE_KEY = 'banjirwatch_ai_history_v1';
    const esc = (s) => (window.BanjirApp ? window.BanjirApp.esc(s) : String(s ?? ''));
    const form = document.getElementById('aiCommandForm');
    const input = document.getElementById('aiCommandInput');
    const btn = document.getElementById('aiCommandBtn');

    // Global API Key Shortcut Modal (works on EVERY page via Ctrl+Shift+K or key button!)
    const apiModalEl = document.getElementById('apiKeysModal');
    const apiModal = (apiModalEl && window.bootstrap) ? new bootstrap.Modal(apiModalEl) : null;
    const apiForm = document.getElementById('apiKeysForm');
    const apiDsInput = document.getElementById('apiKeyDeepseekInput');
    const apiGmInput = document.getElementById('apiKeyGeminiInput');
    const apiDsStatus = document.getElementById('apiKeyDeepseekStatus');
    const apiGmStatus = document.getElementById('apiKeyGeminiStatus');
    const apiFeedback = document.getElementById('apiKeysFeedback');
    const apiSaveBtn = document.getElementById('apiKeysSaveBtn');

    async function openApiKeysModal() {
        if (!apiModal) return;
        if (apiDsInput) apiDsInput.value = '';
        if (apiGmInput) apiGmInput.value = '';
        if (apiFeedback) { apiFeedback.hidden = true; apiFeedback.textContent = ''; }
        apiModal.show();
        try {
            const r = await fetch('api/save_keys.php');
            const d = await r.json();
            if (d.ok) {
                if (apiDsStatus) {
                    apiDsStatus.innerHTML = d.has_deepseek
                        ? `<span class="text-success fw-semibold">Set (${esc(d.deepseek_masked)})</span>`
                        : '<span class="text-danger fw-semibold">Not set</span>';
                }
                if (apiGmStatus) {
                    apiGmStatus.innerHTML = d.has_gemini
                        ? `<span class="text-success fw-semibold">Set (${esc(d.gemini_masked)})</span>`
                        : '<span class="text-muted">Using keyless fallback</span>';
                }
            } else {
                if (apiDsStatus) apiDsStatus.textContent = 'Restricted';
                if (apiGmStatus) apiGmStatus.textContent = 'Restricted';
                if (apiFeedback) {
                    apiFeedback.className = 'small mt-2 text-warning-emphasis fw-semibold';
                    apiFeedback.textContent = d.error || 'Administrator access is required to manage API keys.';
                    apiFeedback.hidden = false;
                }
            }
        } catch {
            if (apiDsStatus) apiDsStatus.textContent = 'Unavailable';
            if (apiGmStatus) apiGmStatus.textContent = 'Unavailable';
        }
    }

    window.__openApiKeysModal = openApiKeysModal;
    document.getElementById('openApiKeysBtn')?.addEventListener('click', openApiKeysModal);

    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            openApiKeysModal();
        }
    });

    apiForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const ds = (apiDsInput?.value || '').trim();
        const gm = (apiGmInput?.value || '').trim();
        if (!ds && !gm) {
            if (apiFeedback) {
                apiFeedback.className = 'small mt-2 text-muted';
                apiFeedback.textContent = 'Paste a DeepSeek or Gemini API key above before saving.';
                apiFeedback.hidden = false;
            }
            return;
        }
        if (apiSaveBtn) apiSaveBtn.disabled = true;
        try {
            const csrf = document.getElementById('apiKeysCsrf')?.value || '';
            const res = await fetch('api/save_keys.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: csrf, deepseek_api_key: ds, gemini_api_key: gm }),
            });
            const d = await res.json();
            if (d.ok) {
                if (apiDsStatus) {
                    apiDsStatus.innerHTML = d.has_deepseek
                        ? `<span class="text-success fw-semibold">Set (${esc(d.deepseek_masked)})</span>`
                        : '<span class="text-danger fw-semibold">Not set</span>';
                }
                if (apiGmStatus) {
                    apiGmStatus.innerHTML = d.has_gemini
                        ? `<span class="text-success fw-semibold">Set (${esc(d.gemini_masked)})</span>`
                        : '<span class="text-muted">Using keyless fallback</span>';
                }
                if (apiDsInput) apiDsInput.value = '';
                if (apiGmInput) apiGmInput.value = '';
                if (apiFeedback) {
                    apiFeedback.className = 'small mt-2 text-success fw-semibold';
                    apiFeedback.textContent = 'Saved to config.local.php! DeepSeek & Web Search are ready to use right now.';
                    apiFeedback.hidden = false;
                }
            } else if (apiFeedback) {
                apiFeedback.className = 'small mt-2 text-danger fw-semibold';
                apiFeedback.textContent = d.error || 'Failed to save API keys.';
                apiFeedback.hidden = false;
            }
        } catch {
            if (apiFeedback) {
                apiFeedback.className = 'small mt-2 text-danger fw-semibold';
                apiFeedback.textContent = 'Could not reach api/save_keys.php. Please check your server connection.';
                apiFeedback.hidden = false;
            }
        } finally {
            if (apiSaveBtn) apiSaveBtn.disabled = false;
        }
    });

    if (!form || !input) return;

    let history = [];
    try {
        const saved = sessionStorage.getItem(STORAGE_KEY);
        if (saved) history = JSON.parse(saved);
        if (!Array.isArray(history)) history = [];
    } catch {
        history = [];
    }

    function saveHistory() {
        try { sessionStorage.setItem(STORAGE_KEY, JSON.stringify(history.slice(-10))); } catch {}
    }

    async function runCommand(message) {
        const clean = message.trim();
        if (!clean) return;

        // Unlock browser audio cleanly inside the real user-gesture submit event!
        window.BanjirPowers?.unlockAudio?.();

        input.disabled = true;
        if (btn) btn.disabled = true;

        const summaryEl = document.getElementById('dossierSummary');
        const actionsEl = document.getElementById('dossierActions');
        const actBox = document.getElementById('interactiveActions');
        if (window.__openDockSheet) window.__openDockSheet('ai');
        if (summaryEl) {
            summaryEl.textContent = `Running DeepSeek command for "${clean}"...`;
        }
        if (actionsEl) {
            actionsEl.innerHTML = '<span class="action-pill"><i class="bi bi-arrow-repeat me-1"></i>Thinking &amp; fetching live tools...</span>';
        }
        if (actBox) {
            actBox.innerHTML = '';
            actBox.hidden = true;
        }

        try {
            const res = await fetch('api/ai.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    message: clean,
                    history: history.slice(-8),
                    page: document.body.dataset.page || 'index.php',
                    user_location: window.BanjirApp?.getUserLocation ? window.BanjirApp.getUserLocation() : null,
                }),
            });
            const data = await res.json();

            if (!data.ok) {
                if (actionsEl) actionsEl.innerHTML = '';
                if (summaryEl) summaryEl.textContent = data.error || 'Could not reach DeepSeek right now.';
                if (data.needs_api_key && actBox) {
                    actBox.innerHTML = '<button type="button" class="reply-action-btn primary" id="aiPromptAddKeyBtn"><i class="bi bi-key-fill"></i>Insert Your API Key (Ctrl+Shift+K)</button>';
                    actBox.hidden = false;
                    document.getElementById('aiPromptAddKeyBtn')?.addEventListener('click', openApiKeysModal);
                }
                return;
            }

            const labels = Array.isArray(data.action_labels) ? data.action_labels : [];
            history.push({ role: 'user', content: clean });
            history.push({ role: 'assistant', content: data.reply });
            saveHistory();

            let updatedMonitor = false;
            let extraReportLink = null;
            let webSourcesPayload = null;

            if (Array.isArray(data.actions)) {
                data.actions.forEach((act) => {
                    if (act.type === 'show_dossier' && act.intel && window.BanjirApp) {
                        window.BanjirApp.renderIntelSection(act.intel, data.reply, labels, true);
                        updatedMonitor = true;
                        const pName = (act.intel.place?.name || '').toLowerCase();
                        document.querySelectorAll('.live-city-btn').forEach((b) => {
                            b.classList.toggle('active', (b.dataset.city || '').toLowerCase() === pName);
                        });
                    } else if (act.type === 'play_video' && window.BanjirPowers?.playVideo) {
                        window.BanjirPowers.playVideo(act);
                    } else if (act.type === 'control_video' && window.BanjirPowers?.controlVideo) {
                        window.BanjirPowers.controlVideo(act.command);
                    } else if (act.type === 'show_web_sources' && Array.isArray(act.sources)) {
                        webSourcesPayload = act;
                    } else if (act.type === 'cinematic' && window.BanjirPowers?.runCinematic) {
                        window.BanjirPowers.runCinematic(act);
                    } else if (act.type === 'draw_route' && window.BanjirPowers?.drawRoute) {
                        window.BanjirPowers.drawRoute(act);
                    } else if (act.type === 'clear_route' && window.BanjirPowers?.clearRoute) {
                        window.BanjirPowers.clearRoute();
                    } else if (act.type === 'speak_sfx' && window.BanjirPowers?.speakAndSfx) {
                        window.BanjirPowers.speakAndSfx(act);
                    } else if (act.type === 'fun_effect' && window.BanjirPowers?.triggerFunEffect) {
                        window.BanjirPowers.triggerFunEffect(act.effect);
                    } else if (act.type === 'flood_sim' && window.BanjirFun?.launchFloodSim) {
                        window.BanjirFun.launchFloodSim(act);
                    } else if (act.type === 'clear_flood_sim' && window.BanjirFun?.clearFloodSim) {
                        window.BanjirFun.clearFloodSim();
                    } else if (act.type === 'drop_pins' && window.BanjirFun?.dropAiPins) {
                        window.BanjirFun.dropAiPins(act.pins, act.title);
                    } else if (act.type === 'clear_pins' && window.BanjirFun?.clearAiPins) {
                        window.BanjirFun.clearAiPins();
                    } else if (act.type === 'generate_image' && window.BanjirFun?.showAiImage) {
                        window.BanjirFun.showAiImage(act.prompt, { aspect: act.aspect });
                    } else if (act.type === 'close_image' && window.BanjirFun?.closeImageCard) {
                        window.BanjirFun.closeImageCard();
                    } else if (act.type === 'control_map' && window.BanjirApp?.controlMap) {
                        window.BanjirApp.controlMap(act.command, act.layer || '');
                    } else if (act.type === 'focus_river' && act.station && window.BanjirApp?.focusRiver) {
                        window.BanjirApp.focusRiver(act.station);
                    } else if (act.type === 'fit_land_points' && Array.isArray(act.points) && window.BanjirApp?.fitLandPoints) {
                        window.BanjirApp.fitLandPoints(act.points);
                    } else if (act.type === 'show_reports_link' && act.url) {
                        extraReportLink = act;
                    } else if (act.type === 'apply_filters' && window.BanjirApp) {
                        window.BanjirApp.applyFilters(act.filters || {}, Boolean(act.no_scroll));
                    } else if (act.type === 'navigate' && act.url) {
                        setTimeout(() => { window.location.href = act.url; }, 650);
                    }
                });
            }

            if (!updatedMonitor) {
                if (actionsEl) {
                    actionsEl.innerHTML = labels.map((l) => `<span class="action-pill"><i class="bi bi-check2-circle me-1"></i>${esc(l)}</span>`).join('');
                }
                if (summaryEl) {
                    summaryEl.innerHTML = window.BanjirApp?.formatReplyHtml
                        ? window.BanjirApp.formatReplyHtml(data.reply)
                        : esc(data.reply);
                }
            }

            if (webSourcesPayload && actBox) {
                const icon = webSourcesPayload.engine === 'gemini_google_search' ? 'bi-google' : 'bi-globe2';
                const pills = webSourcesPayload.sources.slice(0, 4).map((s) => {
                    const shortTitle = String(s.title || 'Source').slice(0, 42);
                    return `<a href="${esc(s.url)}" target="_blank" rel="noopener" class="reply-action-btn web-source-pill"><i class="bi ${icon}"></i>${esc(shortTitle)}</a>`;
                }).join('');
                if (pills) {
                    actBox.insertAdjacentHTML('beforeend', pills);
                    actBox.hidden = false;
                }
            }

            if (extraReportLink && actBox) {
                const linkHtml = `<a href="${esc(extraReportLink.url)}" class="reply-action-btn primary"><i class="bi bi-list-ul"></i>View ${Number(extraReportLink.count || 0)} Matching Reports</a>`;
                actBox.insertAdjacentHTML('afterbegin', linkHtml);
                actBox.hidden = false;
            }

            input.value = '';
        } catch {
            if (actionsEl) actionsEl.innerHTML = '';
            if (summaryEl) summaryEl.textContent = 'Connection error — please check your server and database connection.';
        } finally {
            input.disabled = false;
            if (btn) btn.disabled = false;
            input.focus();
        }
    }

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        runCommand(input.value);
    });
})();
