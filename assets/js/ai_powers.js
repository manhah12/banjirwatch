/**
 * BanjirWatch DeepSeek Superpowers Engine
 * 1. Scalable & Draggable Floating YouTube / MP4 Video Player with Audio (MP4 native + YouTube HD seamless dual-engine)
 * 2. 3D Cinematic Drone Orbit & Multi-Stop Malaysia Flood Tour
 * 3. Geodesic Distance & Evacuation Route Arc Drawer on MapLibre
 * 4. Browser Voice Broadcaster (EN / Bahasa Melayu) + Web Audio Synthesizer SFX
 * 5. Interactive Map FX Canvas (Confetti, Thunderstorm Lightning+Rain, Seismic Shake, Sonar Ping, Night/Retro Vibes)
 */
(function () {
    'use strict';

    const esc = (s) => (window.BanjirApp ? window.BanjirApp.esc(s) : String(s ?? ''));

    // =========================================================================
    // 1. Web Audio Synthesizer & Voice Broadcaster (Zero external audio files!)
    // =========================================================================
    let audioCtx = null;

    function unlockAudio() {
        try {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return null;
            if (!audioCtx) audioCtx = new AC();
            if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => {});
            return audioCtx;
        } catch {
            return null;
        }
    }

    function playSfx(kind) {
        if (!kind || kind === 'none') return;
        const ctx = unlockAudio();
        if (!ctx) return;
        const now = ctx.currentTime;

        if (kind === 'radar_ping') {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(1180, now);
            osc.frequency.exponentialRampToValueAtTime(760, now + 0.55);
            gain.gain.setValueAtTime(0.001, now);
            gain.gain.linearRampToValueAtTime(0.18, now + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0008, now + 0.72);
            osc.connect(gain).connect(ctx.destination);
            osc.start(now);
            osc.stop(now + 0.75);
        } else if (kind === 'flood_siren') {
            // Crisp 3-pulse civil defense attention chime (pleasant yet unmistakable)
            [0, 0.42, 0.84].forEach((offset) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(660, now + offset);
                osc.frequency.linearRampToValueAtTime(880, now + offset + 0.18);
                osc.frequency.linearRampToValueAtTime(660, now + offset + 0.36);
                gain.gain.setValueAtTime(0.001, now + offset);
                gain.gain.linearRampToValueAtTime(0.16, now + offset + 0.04);
                gain.gain.exponentialRampToValueAtTime(0.001, now + offset + 0.38);
                osc.connect(gain).connect(ctx.destination);
                osc.start(now + offset);
                osc.stop(now + offset + 0.4);
            });
        } else if (kind === 'fanfare') {
            [523.25, 659.25, 783.99, 1046.5].forEach((freq, i) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                const t = now + i * 0.09;
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(freq, t);
                gain.gain.setValueAtTime(0.001, t);
                gain.gain.linearRampToValueAtTime(0.14, t + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, t + 0.45);
                osc.connect(gain).connect(ctx.destination);
                osc.start(t);
                osc.stop(t + 0.48);
            });
        } else if (kind === 'thunder') {
            const len = Math.floor(ctx.sampleRate * 2.2);
            const buf = ctx.createBuffer(1, len, ctx.sampleRate);
            const ch = buf.getChannelData(0);
            for (let i = 0; i < len; i++) {
                ch[i] = (Math.random() * 2 - 1) * Math.exp(-i / (ctx.sampleRate * 0.85));
            }
            const src = ctx.createBufferSource();
            src.buffer = buf;
            const filter = ctx.createBiquadFilter();
            filter.type = 'lowpass';
            filter.frequency.setValueAtTime(160, now);
            filter.frequency.exponentialRampToValueAtTime(52, now + 2.0);
            const gain = ctx.createGain();
            gain.gain.setValueAtTime(0.01, now);
            gain.gain.linearRampToValueAtTime(0.42, now + 0.08);
            gain.gain.exponentialRampToValueAtTime(0.002, now + 2.1);
            src.connect(filter).connect(gain).connect(ctx.destination);
            src.start(now);
        }
    }

    function speakAndSfx(act) {
        if (!act) return;
        if (act.stop_speaking) {
            try { window.speechSynthesis?.cancel(); } catch {}
            return;
        }
        if (act.sfx && act.sfx !== 'none') {
            playSfx(act.sfx);
        }
        const text = String(act.speech_text || '').trim();
        if (text && 'speechSynthesis' in window) {
            try {
                window.speechSynthesis.cancel();
                const utt = new SpeechSynthesisUtterance(text);
                const lang = act.lang || 'en-US';
                utt.lang = lang;
                utt.rate = 1.03;
                const voices = window.speechSynthesis.getVoices() || [];
                const match = voices.find((v) => v.lang.toLowerCase().startsWith(lang.slice(0, 2).toLowerCase()));
                if (match) utt.voice = match;
                window.speechSynthesis.speak(utt);
            } catch {}
        }
    }

    // =========================================================================
    // 2. Scalable & Draggable Floating YouTube / MP4 Video Player
    // =========================================================================
    const dock = document.getElementById('mapVideoDock');
    const dragHandle = document.getElementById('videoDragHandle');
    const resizeHandle = document.getElementById('videoResizeHandle');
    const nativeVideo = document.getElementById('mapNativeVideo');
    const ytFrame = document.getElementById('mapYoutubeFrame');
    const modeBadge = document.getElementById('videoModeBadge');
    const titleEl = document.getElementById('videoDockTitle');
    const subEl = document.getElementById('videoDockSub');
    const statusOverlay = document.getElementById('videoStatusOverlay');
    const statusText = document.getElementById('videoStatusText');
    const unmutePill = document.getElementById('videoUnmutePill');
    const modeToggleBtn = document.getElementById('vidModeToggleBtn');
    const audioToggleBtn = document.getElementById('vidAudioToggleBtn');
    const audioIcon = document.getElementById('vidAudioIcon');
    const playlistToggleBtn = document.getElementById('vidPlaylistToggleBtn');
    const playlistCountEl = document.getElementById('vidPlaylistCount');
    const playlistDrawer = document.getElementById('videoPlaylistDrawer');
    const openYtLink = document.getElementById('vidOpenYtLink');
    const minBtn = document.getElementById('vidMinBtn');
    const closeBtn = document.getElementById('vidCloseBtn');

    const SIZE_PRESETS = { small: 340, medium: 500, large: 720, theater: 960 };

    const vidState = {
        playlist: [],
        index: 0,
        current: null,
        mode: 'mp4',       // 'mp4' | 'embed'
        muted: false,
        minimized: false,
        sizeKey: 'medium',
        positioned: false,
        reqSeq: 0,
    };

    function syncAudioIcon() {
        if (!audioIcon) return;
        audioIcon.className = vidState.muted ? 'bi bi-volume-mute-fill text-danger' : 'bi bi-volume-up-fill';
    }

    function clampDockToViewport() {
        if (!dock || dock.hidden) return;
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const rect = dock.getBoundingClientRect();
        const maxLeft = Math.max(8, vw - rect.width - 8);
        const maxTop = Math.max(76, vh - Math.min(rect.height, 140) - 8);
        const curLeft = parseFloat(dock.style.left) || rect.left;
        const curTop = parseFloat(dock.style.top) || rect.top;
        dock.style.left = `${Math.max(8, Math.min(maxLeft, curLeft))}px`;
        dock.style.top = `${Math.max(76, Math.min(maxTop, curTop))}px`;
    }

    function setDockSize(sizeKey) {
        if (!dock) return;
        const vw = window.innerWidth;
        const targetW = sizeKey === 'theater'
            ? Math.min(1040, vw - 32)
            : Math.min(SIZE_PRESETS[sizeKey] || 500, vw - 24);
        vidState.sizeKey = sizeKey;
        dock.style.width = `${Math.max(280, Math.round(targetW))}px`;
        document.querySelectorAll('[data-vid-size]').forEach((b) => {
            b.classList.toggle('active', b.dataset.vidSize === sizeKey);
        });
        if (!vidState.positioned || sizeKey === 'theater') {
            const isWide = sizeKey === 'theater' || sizeKey === 'large';
            dock.style.left = isWide
                ? `${Math.max(12, Math.round((vw - targetW) / 2))}px`
                : `${Math.max(12, Math.round(vw - targetW - 18))}px`;
            dock.style.top = `${sizeKey === 'theater' ? 84 : 124}px`;
            vidState.positioned = true;
        } else {
            clampDockToViewport();
        }
    }

    function setVideoMinimized(flag) {
        if (!dock) return;
        vidState.minimized = Boolean(flag);
        dock.classList.toggle('is-minimized', vidState.minimized);
        if (minBtn) {
            minBtn.innerHTML = vidState.minimized ? '<i class="bi bi-arrows-angle-expand"></i>' : '<i class="bi bi-dash-lg"></i>';
            minBtn.title = vidState.minimized ? 'Restore video' : 'Minimize (audio keeps playing)';
        }
    }

    function ytPostCmd(func) {
        if (!ytFrame || ytFrame.hidden || !ytFrame.contentWindow) return;
        try {
            ytFrame.contentWindow.postMessage(JSON.stringify({ event: 'command', func, args: '' }), '*');
        } catch {}
    }

    function setVideoMuted(flag) {
        vidState.muted = Boolean(flag);
        if (nativeVideo && !nativeVideo.hidden) {
            nativeVideo.muted = vidState.muted;
            if (!vidState.muted) {
                nativeVideo.volume = 1.0;
                nativeVideo.play().catch(() => {});
            }
        }
        if (ytFrame && !ytFrame.hidden) {
            ytPostCmd(vidState.muted ? 'mute' : 'unMute');
        }
        if (unmutePill) unmutePill.hidden = true;
        syncAudioIcon();
    }

    function stopMediaPlayback() {
        vidState.reqSeq++;
        if (nativeVideo) {
            nativeVideo.pause();
            nativeVideo.removeAttribute('src');
            nativeVideo.load();
            nativeVideo.hidden = true;
        }
        if (ytFrame) {
            ytFrame.src = 'about:blank';
            ytFrame.hidden = true;
        }
        if (statusOverlay) statusOverlay.hidden = true;
        if (unmutePill) unmutePill.hidden = true;
    }

    function startYoutubeEmbed(video) {
        if (!ytFrame || !video) return;
        if (nativeVideo) {
            nativeVideo.pause();
            nativeVideo.removeAttribute('src');
            nativeVideo.hidden = true;
        }
        vidState.mode = 'embed';
        if (modeBadge) {
            modeBadge.textContent = 'YT HD';
            modeBadge.classList.remove('is-mp4');
        }
        if (modeToggleBtn) {
            modeToggleBtn.textContent = 'MP4';
            modeToggleBtn.title = 'Switch to Native MP4 stream';
            modeToggleBtn.hidden = !video.video_id || video.video_id === 'direct';
        }
        if (statusOverlay) statusOverlay.hidden = true;
        if (unmutePill) unmutePill.hidden = true;

        const sep = video.embed_url.includes('?') ? '&' : '?';
        const origin = encodeURIComponent(window.location.origin || 'http://localhost');
        ytFrame.hidden = false;
        ytFrame.src = `${video.embed_url}${sep}origin=${origin}&mute=${vidState.muted ? 1 : 0}`;
        syncAudioIcon();
    }

    function startNativeMp4Url(streamUrl, labelMode = 'MP4') {
        if (!nativeVideo) return;
        if (ytFrame) {
            ytFrame.src = 'about:blank';
            ytFrame.hidden = true;
        }
        vidState.mode = 'mp4';
        if (modeBadge) {
            modeBadge.textContent = labelMode;
            modeBadge.classList.add('is-mp4');
        }
        if (modeToggleBtn && vidState.current) {
            modeToggleBtn.textContent = 'YT HD';
            modeToggleBtn.title = 'Switch to YouTube HD Embed';
            modeToggleBtn.hidden = !vidState.current.embed_url;
        }
        if (statusOverlay) statusOverlay.hidden = true;

        nativeVideo.hidden = false;
        nativeVideo.muted = vidState.muted;
        nativeVideo.volume = 1.0;
        nativeVideo.src = streamUrl;
        nativeVideo.load();

        const playPromise = nativeVideo.play();
        if (playPromise && typeof playPromise.then === 'function') {
            playPromise.then(() => {
                if (unmutePill) unmutePill.hidden = true;
            }).catch(() => {
                // Browser autoplay policy blocked unmuted play -> immediately play muted & show 1-click Unmute button!
                nativeVideo.muted = true;
                vidState.muted = true;
                syncAudioIcon();
                nativeVideo.play().catch(() => {});
                if (unmutePill) unmutePill.hidden = false;
            });
        }
        syncAudioIcon();
    }

    async function loadVideoItem(video, preferMp4 = true) {
        if (!dock || !video) return;
        const seq = ++vidState.reqSeq;
        vidState.current = video;

        dock.hidden = false;
        setVideoMinimized(false);
        if (titleEl) titleEl.textContent = video.title || 'YouTube Video';
        if (subEl) {
            const parts = [video.channel, video.duration, video.views].filter(Boolean);
            subEl.textContent = parts.join(' · ') || 'YouTube';
        }
        if (openYtLink) {
            openYtLink.href = video.watch_url || '#';
            openYtLink.hidden = !video.watch_url;
        }

        // Direct MP4 URL -> play immediately in HTML5 <video>
        if (video.mp4_url) {
            startNativeMp4Url(video.mp4_url, 'MP4');
            return;
        }

        // If user asked for YT HD embed directly
        if (!preferMp4 || !video.video_id || video.video_id === 'direct') {
            startYoutubeEmbed(video);
            return;
        }

        // Try native YouTube MP4 with audio first; gracefully auto-fallback to instant YouTube HD if clip is DASH-only/live!
        if (nativeVideo) { nativeVideo.pause(); nativeVideo.hidden = true; }
        if (ytFrame) { ytFrame.src = 'about:blank'; ytFrame.hidden = true; }
        if (statusOverlay) statusOverlay.hidden = false;
        if (statusText) statusText.textContent = 'Fetching YouTube MP4 with audio...';

        try {
            const res = await fetch(`api/youtube.php?action=mp4&v=${encodeURIComponent(video.video_id)}`);
            const data = await res.json();
            if (seq !== vidState.reqSeq) return;
            if (data.ok && data.stream_url) {
                startNativeMp4Url(data.stream_url, 'MP4');
                return;
            }
        } catch {
            if (seq !== vidState.reqSeq) return;
        }

        // Seamless instant fallback to YouTube HD Embed so 100% of YouTube videos play with audio!
        if (seq === vidState.reqSeq) {
            startYoutubeEmbed(video);
        }
    }

    function renderPlaylistDrawer() {
        if (!playlistDrawer || !playlistToggleBtn) return;
        const list = vidState.playlist || [];
        if (list.length <= 1) {
            playlistToggleBtn.hidden = true;
            playlistDrawer.hidden = true;
            return;
        }
        playlistToggleBtn.hidden = false;
        if (playlistCountEl) playlistCountEl.textContent = `Results (${list.length})`;
        playlistDrawer.innerHTML = list.map((v, idx) => `
            <button type="button" class="vid-pl-item ${idx === vidState.index ? 'active' : ''}" data-pl-idx="${idx}">
                ${v.thumbnail ? `<img src="${esc(v.thumbnail)}" alt="" class="vid-pl-thumb">` : ''}
                <div class="min-w-0 flex-grow-1">
                    <div class="vid-pl-title text-truncate">${esc(v.title)}</div>
                    <div class="vid-pl-meta text-truncate">${esc(v.channel)}${v.duration ? ' · ' + esc(v.duration) : ''}</div>
                </div>
            </button>
        `).join('');
        playlistDrawer.querySelectorAll('[data-pl-idx]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.plIdx);
                if (!Number.isFinite(idx) || !vidState.playlist[idx]) return;
                vidState.index = idx;
                renderPlaylistDrawer();
                loadVideoItem(vidState.playlist[idx], vidState.mode === 'mp4');
            });
        });
    }

    // Bind floating video window buttons, drag-to-move, and corner drag-to-scale!
    if (dock) {
        document.querySelectorAll('[data-vid-size]').forEach((b) => {
            b.addEventListener('click', (e) => {
                e.stopPropagation();
                setVideoMinimized(false);
                setDockSize(b.dataset.vidSize || 'medium');
            });
        });

        modeToggleBtn?.addEventListener('click', (e) => {
            e.stopPropagation();
            if (!vidState.current) return;
            if (vidState.mode === 'mp4') {
                startYoutubeEmbed(vidState.current);
            } else {
                loadVideoItem(vidState.current, true);
            }
        });

        audioToggleBtn?.addEventListener('click', (e) => {
            e.stopPropagation();
            setVideoMuted(!vidState.muted);
        });

        unmutePill?.addEventListener('click', (e) => {
            e.stopPropagation();
            setVideoMuted(false);
        });

        playlistToggleBtn?.addEventListener('click', (e) => {
            e.stopPropagation();
            if (playlistDrawer) playlistDrawer.hidden = !playlistDrawer.hidden;
        });

        minBtn?.addEventListener('click', (e) => {
            e.stopPropagation();
            setVideoMinimized(!vidState.minimized);
        });

        closeBtn?.addEventListener('click', (e) => {
            e.stopPropagation();
            stopMediaPlayback();
            dock.hidden = true;
            if (playlistDrawer) playlistDrawer.hidden = true;
        });

        // Smooth drag-to-move by header bar
        dragHandle?.addEventListener('mousedown', (e) => {
            if (e.target.closest('button, a')) return;
            e.preventDefault();
            const rect = dock.getBoundingClientRect();
            const startX = e.clientX;
            const startY = e.clientY;
            const origLeft = rect.left;
            const origTop = rect.top;
            vidState.positioned = true;
            dock.classList.add('is-dragging');

            const onMove = (ev) => {
                const nx = Math.max(8, Math.min(window.innerWidth - rect.width - 8, origLeft + (ev.clientX - startX)));
                const ny = Math.max(76, Math.min(window.innerHeight - 60, origTop + (ev.clientY - startY)));
                dock.style.left = `${Math.round(nx)}px`;
                dock.style.top = `${Math.round(ny)}px`;
            };
            const onUp = () => {
                dock.classList.remove('is-dragging');
                window.removeEventListener('mousemove', onMove);
                window.removeEventListener('mouseup', onUp);
            };
            window.addEventListener('mousemove', onMove);
            window.addEventListener('mouseup', onUp);
        });

        // Smooth corner drag-to-scale (maintains crisp 16:9 video aspect ratio!)
        resizeHandle?.addEventListener('mousedown', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const rect = dock.getBoundingClientRect();
            const startX = e.clientX;
            const startW = rect.width;
            dock.classList.add('is-dragging');
            document.querySelectorAll('[data-vid-size]').forEach((b) => b.classList.remove('active'));

            const onMove = (ev) => {
                const maxW = Math.min(1160, window.innerWidth - rect.left - 12);
                const newW = Math.max(280, Math.min(maxW, startW + (ev.clientX - startX)));
                dock.style.width = `${Math.round(newW)}px`;
            };
            const onUp = () => {
                dock.classList.remove('is-dragging');
                window.removeEventListener('mousemove', onMove);
                window.removeEventListener('mouseup', onUp);
            };
            window.addEventListener('mousemove', onMove);
            window.addEventListener('mouseup', onUp);
        });

        window.addEventListener('resize', clampDockToViewport);
    }

    function playVideo(act) {
        if (!dock || !act?.video) return;
        vidState.playlist = Array.isArray(act.playlist) && act.playlist.length ? act.playlist : [act.video];
        vidState.index = 0;
        vidState.muted = false;
        setDockSize(act.size || 'medium');
        renderPlaylistDrawer();
        loadVideoItem(act.video, act.prefer_mp4 !== false);
    }

    function controlVideo(cmd) {
        if (!dock) return;
        if (cmd === 'close') {
            stopMediaPlayback();
            dock.hidden = true;
            if (playlistDrawer) playlistDrawer.hidden = true;
        } else if (cmd === 'minimize') {
            setVideoMinimized(true);
        } else if (cmd === 'restore') {
            dock.hidden = false;
            setVideoMinimized(false);
        } else if (cmd === 'resize_small') {
            setVideoMinimized(false);
            setDockSize('small');
        } else if (cmd === 'resize_medium') {
            setVideoMinimized(false);
            setDockSize('medium');
        } else if (cmd === 'resize_large') {
            setVideoMinimized(false);
            setDockSize('large');
        } else if (cmd === 'resize_theater') {
            setVideoMinimized(false);
            setDockSize('theater');
        } else if (cmd === 'mode_mp4' && vidState.current) {
            loadVideoItem(vidState.current, true);
        } else if (cmd === 'mode_embed' && vidState.current) {
            startYoutubeEmbed(vidState.current);
        } else if (cmd === 'next_video' && vidState.playlist.length > 1) {
            vidState.index = (vidState.index + 1) % vidState.playlist.length;
            renderPlaylistDrawer();
            loadVideoItem(vidState.playlist[vidState.index], vidState.mode === 'mp4');
        } else if (cmd === 'mute') {
            setVideoMuted(true);
        } else if (cmd === 'unmute') {
            setVideoMuted(false);
        }
    }

    // =========================================================================
    // 3. Floating Active HUD Pill (Tours / Routes / Vibe Modes)
    // =========================================================================
    const fxHud = document.getElementById('mapFxHud');
    const fxHudText = document.getElementById('mapFxHudText');
    const fxHudClearBtn = document.getElementById('mapFxHudClearBtn');

    function showHud(text) {
        if (!fxHud || !fxHudText) return;
        fxHudText.textContent = text;
        fxHud.hidden = false;
    }

    function hideHud() {
        if (fxHud) fxHud.hidden = true;
    }

    // =========================================================================
    // 4. 3D Cinematic Drone Orbit & Multi-Stop Malaysia Flood Tour
    // =========================================================================
    let orbitRaf = null;
    let tourTimer = null;
    let tourActive = false;

    function stopCinematic() {
        tourActive = false;
        if (orbitRaf) { cancelAnimationFrame(orbitRaf); orbitRaf = null; }
        if (tourTimer) { clearTimeout(tourTimer); tourTimer = null; }
    }

    function startOrbitLoop(durationSec = 18) {
        const glMap = window.BanjirApp?.getMap?.();
        if (!glMap) return;
        let lastTs = performance.now();
        const endAt = lastTs + durationSec * 1000;
        tourActive = true;

        const cancelOnTouch = () => {
            stopCinematic();
            hideHud();
            glMap.off('dragstart', cancelOnTouch);
            glMap.off('wheel', cancelOnTouch);
        };
        glMap.once('dragstart', cancelOnTouch);
        glMap.once('wheel', cancelOnTouch);

        const step = (ts) => {
            if (!tourActive || ts >= endAt) {
                stopCinematic();
                hideHud();
                return;
            }
            const dt = (ts - lastTs) / 1000;
            lastTs = ts;
            glMap.setBearing((glMap.getBearing() + dt * 16) % 360);
            orbitRaf = requestAnimationFrame(step);
        };
        orbitRaf = requestAnimationFrame(step);
    }

    function runCinematic(act) {
        const glMap = window.BanjirApp?.getMap?.();
        if (!glMap || !act) return;
        stopCinematic();

        if (act.mode === 'stop') {
            hideHud();
            return;
        }

        if (act.mode === 'orbit') {
            const t = act.target;
            const center = t ? [Number(t.lng), Number(t.lat)] : (window.BanjirApp?.getActiveLngLat?.() || glMap.getCenter().toArray());
            const label = t ? `3D Drone Orbit · ${t.name}` : '3D Drone Orbit';
            showHud(label);
            const fly = window.__runMapFlyTo || ((o) => glMap.flyTo(o));
            fly({ center, zoom: 14.3, pitch: 60, bearing: glMap.getBearing(), duration: 1500, essential: true });
            glMap.once('moveend', () => startOrbitLoop(act.duration_sec || 18));
            return;
        }

        if (act.mode === 'flood_tour' && Array.isArray(act.stops) && act.stops.length) {
            tourActive = true;
            let idx = 0;
            const stops = act.stops;

            const cancelTour = () => {
                stopCinematic();
                hideHud();
            };
            glMap.once('dragstart', cancelTour);

            const visitNext = () => {
                if (!tourActive) return;
                if (idx >= stops.length) {
                    stopCinematic();
                    hideHud();
                    if (window.__resetToOverview) window.__resetToOverview(1100);
                    return;
                }
                const s = stops[idx];
                showHud(`Flood Tour (${idx + 1}/${stops.length}) · ${s.name} (${s.severity}${s.depth_cm ? ' · ' + s.depth_cm + ' cm' : ''})`);
                const fly = window.__runMapFlyTo || ((o) => glMap.flyTo(o));
                fly({
                    center: [Number(s.lng), Number(s.lat)],
                    zoom: 13.4,
                    pitch: 56,
                    bearing: -25 + idx * 18,
                    duration: 1800,
                    essential: true,
                });
                idx++;
                tourTimer = setTimeout(visitNext, 4200);
            };
            visitNext();
        }
    }

    // =========================================================================
    // 5. Geodesic Distance & Route Arc Drawer on MapLibre
    // =========================================================================
    let routeBadgeMarker = null;

    function clearRoute() {
        const glMap = window.BanjirApp?.getMap?.();
        if (routeBadgeMarker) { routeBadgeMarker.remove(); routeBadgeMarker = null; }
        if (!glMap) return;
        ['ai-route-dots', 'ai-route-line', 'ai-route-glow'].forEach((lid) => {
            if (glMap.getLayer(lid)) glMap.removeLayer(lid);
        });
        ['ai-route-src', 'ai-route-pts-src'].forEach((sid) => {
            if (glMap.getSource(sid)) glMap.removeSource(sid);
        });
    }

    function drawRoute(act) {
        const glMap = window.BanjirApp?.getMap?.();
        if (!glMap || !act?.from || !act?.to) return;
        clearRoute();

        const x1 = Number(act.from.lng), y1 = Number(act.from.lat);
        const x2 = Number(act.to.lng),   y2 = Number(act.to.lat);
        if (![x1, y1, x2, y2].every(Number.isFinite)) return;

        // Smooth curved geodesic arc
        const steps = 48;
        const dx = x2 - x1;
        const dy = y2 - y1;
        const distDeg = Math.hypot(dx, dy);
        const curveHeight = Math.min(0.85, distDeg * 0.16);
        const nx = distDeg > 0.001 ? -dy / distDeg : 0;
        const ny = distDeg > 0.001 ? dx / distDeg : 0;
        const coords = [];
        for (let i = 0; i <= steps; i++) {
            const t = i / steps;
            const arch = Math.sin(t * Math.PI) * curveHeight;
            coords.push([x1 + dx * t + nx * arch, y1 + dy * t + ny * arch]);
        }

        glMap.addSource('ai-route-src', {
            type: 'geojson',
            data: { type: 'Feature', geometry: { type: 'LineString', coordinates: coords } },
        });
        glMap.addSource('ai-route-pts-src', {
            type: 'geojson',
            data: {
                type: 'FeatureCollection',
                features: [
                    { type: 'Feature', geometry: { type: 'Point', coordinates: [x1, y1] }, properties: { label: act.from.name } },
                    { type: 'Feature', geometry: { type: 'Point', coordinates: [x2, y2] }, properties: { label: act.to.name } },
                ],
            },
        });

        glMap.addLayer({
            id: 'ai-route-glow',
            type: 'line',
            source: 'ai-route-src',
            paint: { 'line-color': 'rgba(2, 132, 199, 0.28)', 'line-width': 9 },
        });
        glMap.addLayer({
            id: 'ai-route-line',
            type: 'line',
            source: 'ai-route-src',
            paint: {
                'line-color': '#0284C7',
                'line-width': 3.5,
                'line-dasharray': [2.2, 1.5],
            },
        });
        glMap.addLayer({
            id: 'ai-route-dots',
            type: 'circle',
            source: 'ai-route-pts-src',
            paint: {
                'circle-radius': 6.5,
                'circle-color': '#0284C7',
                'circle-stroke-color': '#FFFFFF',
                'circle-stroke-width': 2.5,
            },
        });

        const mid = coords[Math.floor(steps / 2)];
        const pill = document.createElement('div');
        pill.className = 'route-distance-pill';
        pill.innerHTML = `<i class="bi bi-signpost-split-fill"></i><strong>${esc(act.straight_km)} km</strong><span>· ~${esc(act.drive_label)} drive</span>`;
        routeBadgeMarker = new maplibregl.Marker({ element: pill, subpixelPositioning: true })
            .setLngLat(mid)
            .addTo(glMap);

        const bounds = new maplibregl.LngLatBounds();
        bounds.extend([x1, y1]);
        bounds.extend([x2, y2]);
        glMap.fitBounds(bounds, {
            padding: { top: 140, bottom: 170, left: 100, right: 100 },
            maxZoom: 11.2,
            pitch: 0,
            bearing: 0,
            duration: 1200,
        });

        showHud(`${act.from.name} → ${act.to.name} · ${act.straight_km} km (~${act.drive_label})`);
    }

    // =========================================================================
    // 6. Interactive Map Visual FX Canvas (0% idle CPU when inactive!)
    // =========================================================================
    const fxCanvas = document.getElementById('mapFxCanvas');
    let fxRaf = null;
    let activeVibe = '';

    function stopCanvasFx() {
        if (fxRaf) { cancelAnimationFrame(fxRaf); fxRaf = null; }
        if (fxCanvas) {
            const ctx = fxCanvas.getContext('2d');
            if (ctx) ctx.clearRect(0, 0, fxCanvas.width, fxCanvas.height);
            fxCanvas.hidden = true;
        }
    }

    function prepFxCanvas() {
        if (!fxCanvas) return null;
        fxCanvas.hidden = false;
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        const w = fxCanvas.clientWidth || window.innerWidth;
        const h = fxCanvas.clientHeight || window.innerHeight;
        fxCanvas.width = Math.round(w * dpr);
        fxCanvas.height = Math.round(h * dpr);
        const ctx = fxCanvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        return { ctx, w, h };
    }

    function runConfettiFx() {
        stopCanvasFx();
        const setup = prepFxCanvas();
        if (!setup) return;
        const { ctx, w, h } = setup;
        playSfx('fanfare');

        const colors = ['#0284C7', '#DC2626', '#F59E0B', '#16A34A', '#7C3AED', '#EC4899', '#38BDF8'];
        const pieces = Array.from({ length: 130 }, () => ({
            x: w * 0.5 + (Math.random() - 0.5) * 180,
            y: h * 0.62,
            vx: (Math.random() - 0.5) * 14,
            vy: -Math.random() * 14 - 5,
            size: 5 + Math.random() * 6,
            rot: Math.random() * Math.PI * 2,
            vrot: (Math.random() - 0.5) * 0.25,
            color: colors[Math.floor(Math.random() * colors.length)],
            life: 1.0,
        }));

        const start = performance.now();
        const tick = (ts) => {
            const elapsed = (ts - start) / 1000;
            ctx.clearRect(0, 0, w, h);
            let alive = 0;
            pieces.forEach((p) => {
                p.vy += 0.28;
                p.vx *= 0.99;
                p.x += p.vx;
                p.y += p.vy;
                p.rot += p.vrot;
                if (elapsed > 2.4) p.life -= 0.03;
                if (p.life > 0 && p.y < h + 40) {
                    alive++;
                    ctx.save();
                    ctx.globalAlpha = Math.max(0, p.life);
                    ctx.translate(p.x, p.y);
                    ctx.rotate(p.rot);
                    ctx.fillStyle = p.color;
                    ctx.fillRect(-p.size / 2, -p.size / 3, p.size, p.size * 0.62);
                    ctx.restore();
                }
            });
            if (alive > 0 && elapsed < 4.5) {
                fxRaf = requestAnimationFrame(tick);
            } else {
                stopCanvasFx();
            }
        };
        fxRaf = requestAnimationFrame(tick);
    }

    function runStormFx() {
        stopCanvasFx();
        const setup = prepFxCanvas();
        if (!setup) return;
        const { ctx, w, h } = setup;
        playSfx('thunder');

        const drops = Array.from({ length: 140 }, () => ({
            x: Math.random() * (w + 200),
            y: Math.random() * h,
            len: 14 + Math.random() * 20,
            speed: 14 + Math.random() * 12,
        }));

        const bolt = (bx) => {
            ctx.beginPath();
            let x = bx;
            let y = 0;
            ctx.moveTo(x, y);
            while (y < h * 0.68) {
                x += (Math.random() - 0.5) * 44;
                y += 22 + Math.random() * 28;
                ctx.lineTo(x, y);
            }
            ctx.strokeStyle = 'rgba(224, 242, 254, 0.95)';
            ctx.lineWidth = 3;
            ctx.shadowColor = '#38BDF8';
            ctx.shadowBlur = 18;
            ctx.stroke();
            ctx.shadowBlur = 0;
        };

        const start = performance.now();
        let nextFlash = 0.25;
        let flashAlpha = 0;
        let boltX = w * 0.5;

        const tick = (ts) => {
            const elapsed = (ts - start) / 1000;
            const fade = elapsed > 4.6 ? Math.max(0, 1 - (elapsed - 4.6) / 1.4) : 1;
            ctx.clearRect(0, 0, w, h);

            // Storm tint
            ctx.fillStyle = `rgba(12, 36, 62, ${0.26 * fade})`;
            ctx.fillRect(0, 0, w, h);

            // Lightning flash + bolt
            if (elapsed >= nextFlash && elapsed < 4.5) {
                flashAlpha = 0.55;
                boltX = w * (0.2 + Math.random() * 0.6);
                nextFlash = elapsed + 1.1 + Math.random() * 1.1;
                if (elapsed > 1.0) playSfx('thunder');
            }
            if (flashAlpha > 0.02) {
                ctx.fillStyle = `rgba(224, 242, 254, ${flashAlpha * fade})`;
                ctx.fillRect(0, 0, w, h);
                if (flashAlpha > 0.24) bolt(boltX);
                flashAlpha *= 0.86;
            }

            // Angled rain streaks
            ctx.strokeStyle = `rgba(224, 242, 254, ${0.55 * fade})`;
            ctx.lineWidth = 1.4;
            ctx.beginPath();
            drops.forEach((d) => {
                d.x -= d.speed * 0.28;
                d.y += d.speed;
                if (d.y > h) { d.y = -20; d.x = Math.random() * (w + 220); }
                ctx.moveTo(d.x, d.y);
                ctx.lineTo(d.x - d.len * 0.28, d.y + d.len);
            });
            ctx.stroke();

            if (elapsed < 6.0) {
                fxRaf = requestAnimationFrame(tick);
            } else {
                stopCanvasFx();
            }
        };
        fxRaf = requestAnimationFrame(tick);
    }

    function runRadarPingFx(color = '#0284C7', count = 3) {
        stopCanvasFx();
        const setup = prepFxCanvas();
        if (!setup) return;
        const { ctx, w, h } = setup;
        playSfx('radar_ping');

        const cx = w * 0.5;
        const cy = h * 0.5;
        const maxR = Math.hypot(w, h) * 0.45;
        const start = performance.now();

        const tick = (ts) => {
            const elapsed = (ts - start) / 1000;
            ctx.clearRect(0, 0, w, h);
            let active = false;
            for (let i = 0; i < count; i++) {
                const t = (elapsed - i * 0.42) / 1.7;
                if (t > 0 && t < 1) {
                    active = true;
                    const r = t * maxR;
                    ctx.beginPath();
                    ctx.arc(cx, cy, r, 0, Math.PI * 2);
                    ctx.strokeStyle = color;
                    ctx.globalAlpha = (1 - t) * 0.72;
                    ctx.lineWidth = 3.5 * (1 - t * 0.5);
                    ctx.stroke();
                }
            }
            ctx.globalAlpha = 1;
            if (active || elapsed < 1.2) {
                fxRaf = requestAnimationFrame(tick);
            } else {
                stopCanvasFx();
            }
        };
        fxRaf = requestAnimationFrame(tick);
    }

    function runEarthquakeFx() {
        const mapEl = document.getElementById('liveFloodMap');
        runRadarPingFx('#DC2626', 4);
        playSfx('thunder');
        if (!mapEl) return;
        mapEl.classList.remove('vibe-shake');
        void mapEl.offsetWidth;
        mapEl.classList.add('vibe-shake');
        setTimeout(() => mapEl.classList.remove('vibe-shake'), 2400);
    }

    function setMapVibe(vibe) {
        document.body.classList.remove('vibe-night', 'vibe-retro');
        activeVibe = '';
        if (vibe === 'vibe_night') {
            document.body.classList.add('vibe-night');
            activeVibe = 'night';
            showHud('Night-Ops Radar Mode');
        } else if (vibe === 'vibe_retro') {
            document.body.classList.add('vibe-retro');
            activeVibe = 'retro';
            showHud('Retro Meteorologist Mode');
        } else {
            hideHud();
        }
    }

    function clearAllFx() {
        stopCinematic();
        clearRoute();
        stopCanvasFx();
        window.BanjirFun?.clearAll?.();
        setMapVibe('vibe_normal');
        try { window.speechSynthesis?.cancel(); } catch {}
        hideHud();
    }

    fxHudClearBtn?.addEventListener('click', clearAllFx);

    function triggerFunEffect(effect) {
        if (effect === 'confetti') runConfettiFx();
        else if (effect === 'storm_fx') runStormFx();
        else if (effect === 'earthquake') runEarthquakeFx();
        else if (effect === 'radar_ping') runRadarPingFx('#0284C7', 3);
        else if (effect === 'vibe_night' || effect === 'vibe_retro' || effect === 'vibe_normal') setMapVibe(effect);
        else if (effect === 'clear_fx') clearAllFx();
    }

    window.BanjirPowers = {
        showHudText: showHud,
        unlockAudio,
        playVideo,
        controlVideo,
        runCinematic,
        drawRoute,
        clearRoute,
        speakAndSfx,
        triggerFunEffect,
        clearAllFx,
    };
})();
