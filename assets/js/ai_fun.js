/**
 * BanjirWatch DeepSeek Fun Lab (easter eggs + extra LLM-driven map powers)
 * 1. Nuke Easter Egg: mouse-picked ground zero, incoming missile, white flash, shockwave,
 *    rolling toroidal mushroom cloud (sprite particles), base surge, camera shake,
 *    full Web Audio sound design (air-raid siren, whistle, crack, boom, sub-bass, rumble),
 *    and NUKEMAP-style blast rings left on the map (Glasstone & Dolan scaling, approximate).
 *    Secret trigger: Konami code (Up Up Down Down Left Right Left Right B A).
 * 2. Flood Rise Simulator: animated rising-water inundation at any picked point.
 * 3. AI Map Pins: DeepSeek drops labeled custom pins on many places at once.
 * 4. AI Image Studio: free open-source Pollinations.ai image generation in a floating card.
 *
 * Purely fictional, client-side visual effects. Zero idle CPU when not running.
 */
(function () {
    'use strict';

    const esc = (s) => (window.BanjirApp ? window.BanjirApp.esc(s) : String(s ?? ''));
    const getMap = () => window.BanjirApp?.getMap?.() || null;
    const shell = document.querySelector('.fullscreen-map-shell');
    if (!shell) return;

    const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
    const lerp = (a, b, t) => a + (b - a) * t;
    const smooth = (e0, e1, x) => {
        const t = clamp((x - e0) / (e1 - e0), 0, 1);
        return t * t * (3 - 2 * t);
    };

    // =========================================================================
    // Shared: one-shot mouse target picker (crosshair reticle follows the cursor)
    // =========================================================================
    let pickReticle = null;
    let pickBanner = null;
    let pickMoveHandler = null;

    function endPicking() {
        window.__mapClickInterceptor = null;
        const m = getMap();
        if (m) m.getCanvas().style.cursor = '';
        if (pickMoveHandler) shell.removeEventListener('mousemove', pickMoveHandler);
        pickMoveHandler = null;
        pickReticle?.remove();
        pickBanner?.remove();
        pickReticle = null;
        pickBanner = null;
    }

    function startPicking({ label, sub, theme = 'nuke', onPick }) {
        const m = getMap();
        if (!m) return;
        endPicking();

        pickBanner = document.createElement('div');
        pickBanner.className = `fun-pick-banner theme-${theme}`;
        pickBanner.innerHTML = `
            <span class="fun-pick-icon">${theme === 'nuke' ? '&#9762;' : (theme === 'flood' ? '<i class="bi bi-water"></i>' : '<i class="bi bi-cursor-fill"></i>')}</span>
            <span><strong>${esc(label)}</strong>${sub ? ` <span class="fun-pick-sub">${esc(sub)}</span>` : ''}</span>
            <button type="button" class="fun-pick-cancel">Cancel</button>`;
        shell.appendChild(pickBanner);
        pickBanner.querySelector('.fun-pick-cancel').addEventListener('click', endPicking);

        pickReticle = document.createElement('div');
        pickReticle.className = `fun-reticle theme-${theme}`;
        pickReticle.innerHTML = `<span class="fun-reticle-ring"></span><span class="fun-reticle-tag">${theme === 'nuke' ? 'GROUND ZERO' : 'DROP HERE'}</span>`;
        pickReticle.hidden = true;
        shell.appendChild(pickReticle);

        pickMoveHandler = (ev) => {
            if (!pickReticle) return;
            const r = shell.getBoundingClientRect();
            pickReticle.hidden = false;
            pickReticle.style.transform = `translate(${ev.clientX - r.left}px, ${ev.clientY - r.top}px)`;
        };
        shell.addEventListener('mousemove', pickMoveHandler);

        m.getCanvas().style.cursor = 'crosshair';
        window.__mapClickInterceptor = (lngLat, stateName) => {
            endPicking();
            onPick(lngLat, stateName);
        };
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && window.__mapClickInterceptor) endPicking();
    });

    function pxPerKmAt(m, lngLat) {
        const p1 = m.project(lngLat);
        const dLng = 1 / (111.32 * Math.cos((lngLat.lat * Math.PI) / 180));
        const p2 = m.project([lngLat.lng + dLng, lngLat.lat]);
        return Math.max(0.0001, Math.hypot(p2.x - p1.x, p2.y - p1.y));
    }

    function circlePolygon(lng, lat, radiusKm, steps = 72) {
        const pts = [];
        const latDeg = radiusKm / 110.574;
        const lngDeg = radiusKm / (111.32 * Math.cos((lat * Math.PI) / 180));
        for (let i = 0; i <= steps; i++) {
            const a = (i / steps) * Math.PI * 2;
            pts.push([lng + Math.cos(a) * lngDeg, lat + Math.sin(a) * latDeg]);
        }
        return [pts];
    }

    // =========================================================================
    // Sound design (Web Audio, synthesized — no audio files)
    // =========================================================================
    function audio() {
        return window.BanjirPowers?.unlockAudio?.() || null;
    }

    function noiseBuffer(ctx, seconds, brown = false) {
        const len = Math.floor(ctx.sampleRate * seconds);
        const buf = ctx.createBuffer(2, len, ctx.sampleRate);
        for (let c = 0; c < 2; c++) {
            const d = buf.getChannelData(c);
            let last = 0;
            for (let i = 0; i < len; i++) {
                const w = Math.random() * 2 - 1;
                if (brown) {
                    last = (last + 0.02 * w) / 1.02;
                    d[i] = last * 3.5;
                } else {
                    d[i] = w;
                }
            }
        }
        return buf;
    }

    function masterChain(ctx, vol = 0.9) {
        const comp = ctx.createDynamicsCompressor();
        comp.threshold.value = -14;
        comp.knee.value = 18;
        comp.ratio.value = 6;
        comp.attack.value = 0.003;
        comp.release.value = 0.4;
        const out = ctx.createGain();
        out.gain.value = vol;
        comp.connect(out).connect(ctx.destination);
        return comp;
    }

    let sirenNodes = null;

    function playSiren(seconds = 3.2) {
        const ctx = audio();
        if (!ctx) return;
        stopSiren();
        const now = ctx.currentTime;
        const master = masterChain(ctx, 0.55);
        const gain = ctx.createGain();
        gain.gain.setValueAtTime(0.0001, now);
        gain.gain.linearRampToValueAtTime(0.16, now + 0.5);
        gain.gain.setValueAtTime(0.16, now + seconds - 0.6);
        gain.gain.linearRampToValueAtTime(0.0001, now + seconds);
        const lp = ctx.createBiquadFilter();
        lp.type = 'lowpass';
        lp.frequency.value = 2400;
        const oscs = [0, 6].map((det) => {
            const o = ctx.createOscillator();
            o.type = 'sawtooth';
            o.detune.value = det;
            // classic wailing air-raid sweep
            o.frequency.setValueAtTime(320, now);
            for (let t = 0; t < seconds; t += 1.6) {
                o.frequency.linearRampToValueAtTime(820, now + t + 0.8);
                o.frequency.linearRampToValueAtTime(380, now + t + 1.6);
            }
            o.connect(lp);
            o.start(now);
            o.stop(now + seconds + 0.05);
            return o;
        });
        lp.connect(gain).connect(master);
        sirenNodes = { oscs, gain };
    }

    function stopSiren() {
        if (!sirenNodes) return;
        try { sirenNodes.oscs.forEach((o) => o.stop()); } catch {}
        sirenNodes = null;
    }

    function playWhistle(seconds = 1.1) {
        const ctx = audio();
        if (!ctx) return;
        const now = ctx.currentTime;
        const master = masterChain(ctx, 0.6);
        const o = ctx.createOscillator();
        const g = ctx.createGain();
        o.type = 'sine';
        o.frequency.setValueAtTime(2600, now);
        o.frequency.exponentialRampToValueAtTime(420, now + seconds);
        g.gain.setValueAtTime(0.0001, now);
        g.gain.linearRampToValueAtTime(0.09, now + 0.15);
        g.gain.linearRampToValueAtTime(0.13, now + seconds * 0.9);
        g.gain.exponentialRampToValueAtTime(0.0001, now + seconds);
        o.connect(g).connect(master);
        o.start(now);
        o.stop(now + seconds + 0.05);
    }

    function playDetonation(scale = 1) {
        const ctx = audio();
        if (!ctx) return;
        const now = ctx.currentTime;
        const master = masterChain(ctx, 1.0);
        const big = clamp(scale, 0.5, 1.6);

        // 1. Initial supersonic crack
        const crack = ctx.createBufferSource();
        crack.buffer = noiseBuffer(ctx, 0.35);
        const hp = ctx.createBiquadFilter();
        hp.type = 'highpass';
        hp.frequency.value = 1400;
        const cg = ctx.createGain();
        cg.gain.setValueAtTime(0.9, now);
        cg.gain.exponentialRampToValueAtTime(0.001, now + 0.3);
        crack.connect(hp).connect(cg).connect(master);
        crack.start(now);

        // 2. Massive boom: noise through a closing lowpass
        const boom = ctx.createBufferSource();
        boom.buffer = noiseBuffer(ctx, 8);
        const lp = ctx.createBiquadFilter();
        lp.type = 'lowpass';
        lp.Q.value = 0.8;
        lp.frequency.setValueAtTime(1600, now);
        lp.frequency.exponentialRampToValueAtTime(70, now + 2.4);
        const bg = ctx.createGain();
        bg.gain.setValueAtTime(0.0001, now);
        bg.gain.linearRampToValueAtTime(1.0 * big, now + 0.04);
        bg.gain.exponentialRampToValueAtTime(0.001, now + 7.5);
        boom.connect(lp).connect(bg).connect(master);
        boom.start(now);

        // 3. Chest-thumping sub-bass drop
        const sub = ctx.createOscillator();
        sub.type = 'sine';
        sub.frequency.setValueAtTime(78, now);
        sub.frequency.exponentialRampToValueAtTime(22, now + 3.6);
        const sg = ctx.createGain();
        sg.gain.setValueAtTime(0.0001, now);
        sg.gain.linearRampToValueAtTime(0.85 * big, now + 0.05);
        sg.gain.exponentialRampToValueAtTime(0.001, now + 4.2);
        sub.connect(sg).connect(master);
        sub.start(now);
        sub.stop(now + 4.3);

        // 4. Shockwave whoosh arriving a beat later
        const wh = ctx.createBufferSource();
        wh.buffer = noiseBuffer(ctx, 2.2);
        const bp = ctx.createBiquadFilter();
        bp.type = 'bandpass';
        bp.Q.value = 0.9;
        bp.frequency.setValueAtTime(260, now + 0.7);
        bp.frequency.exponentialRampToValueAtTime(2200, now + 1.2);
        bp.frequency.exponentialRampToValueAtTime(180, now + 2.8);
        const wg = ctx.createGain();
        wg.gain.setValueAtTime(0.0001, now);
        wg.gain.setValueAtTime(0.0001, now + 0.7);
        wg.gain.linearRampToValueAtTime(0.55, now + 1.05);
        wg.gain.exponentialRampToValueAtTime(0.001, now + 2.9);
        wh.connect(bp).connect(wg).connect(master);
        wh.start(now);

        // 5. Long rolling thunder rumble with tremolo
        const rum = ctx.createBufferSource();
        rum.buffer = noiseBuffer(ctx, 11, true);
        const rlp = ctx.createBiquadFilter();
        rlp.type = 'lowpass';
        rlp.frequency.value = 110;
        const rg = ctx.createGain();
        rg.gain.setValueAtTime(0.0001, now);
        rg.gain.linearRampToValueAtTime(0.75 * big, now + 1.4);
        rg.gain.linearRampToValueAtTime(0.5 * big, now + 5);
        rg.gain.exponentialRampToValueAtTime(0.001, now + 10.5);
        const trem = ctx.createOscillator();
        const tremGain = ctx.createGain();
        trem.frequency.value = 2.3;
        tremGain.gain.value = 0.25;
        trem.connect(tremGain).connect(rg.gain);
        trem.start(now);
        trem.stop(now + 10.6);
        rum.connect(rlp).connect(rg).connect(master);
        rum.start(now);

        // 6. Debris crackle tail
        const deb = ctx.createBufferSource();
        deb.buffer = noiseBuffer(ctx, 4);
        const dhp = ctx.createBiquadFilter();
        dhp.type = 'bandpass';
        dhp.frequency.value = 3200;
        dhp.Q.value = 2.2;
        const dg = ctx.createGain();
        dg.gain.setValueAtTime(0.0001, now);
        dg.gain.setValueAtTime(0.0001, now + 1.6);
        dg.gain.linearRampToValueAtTime(0.06, now + 2.2);
        dg.gain.exponentialRampToValueAtTime(0.001, now + 5.8);
        deb.connect(dhp).connect(dg).connect(master);
        deb.start(now);
    }

    // =========================================================================
    // 1. NUKE EASTER EGG
    // =========================================================================
    const WEAPONS = {
        little_boy: { name: 'Little Boy', kt: 15 },
        w88:        { name: 'W88 Warhead', kt: 475 },
        b83:        { name: 'B83 Bomb', kt: 1200 },
        tsar_bomba: { name: 'Tsar Bomba', kt: 50000 },
    };

    // Approximate surface-burst effect radii in km (cube-root / Glasstone & Dolan style scaling — fun estimate only)
    function blastRadiiKm(kt) {
        const y = Math.max(0.1, kt);
        return {
            fireball: 0.065 * Math.pow(y, 0.4),
            heavy:    0.27 * Math.cbrt(y),       // ~20 psi
            moderate: 0.50 * Math.cbrt(y),       // ~5 psi
            thermal:  0.67 * Math.pow(y, 0.41),  // 3rd-degree burns
            light:    1.80 * Math.cbrt(y),       // ~1 psi, windows shatter
        };
    }

    const RING_STYLE = [
        { key: 'light',    label: 'Light blast (1 psi) · windows shatter', color: '#94A3B8', fill: 0.10 },
        { key: 'thermal',  label: 'Thermal radiation · 3rd-degree burns', color: '#F59E0B', fill: 0.14 },
        { key: 'moderate', label: 'Moderate blast (5 psi) · buildings collapse', color: '#EA580C', fill: 0.18 },
        { key: 'heavy',    label: 'Heavy blast (20 psi) · total destruction', color: '#DC2626', fill: 0.24 },
        { key: 'fireball', label: 'Fireball', color: '#FDE047', fill: 0.55 },
    ];

    // Pre-rendered soft puff sprites, hot (index 0) to cool smoke (last)
    const SPRITE_RAMP = [
        [255, 255, 245], [255, 246, 196], [255, 214, 120], [255, 168, 64],
        [250, 116, 34], [214, 72, 26], [158, 52, 30], [104, 44, 34],
        [86, 66, 58], [104, 92, 86], [128, 118, 110], [150, 142, 134],
    ];
    let spriteCache = null;

    function getSprites() {
        if (spriteCache) return spriteCache;
        spriteCache = SPRITE_RAMP.map(([r, g, b], i) => {
            const c = document.createElement('canvas');
            c.width = c.height = 96;
            const x = c.getContext('2d');
            const grd = x.createRadialGradient(48, 48, 2, 48, 48, 48);
            const a = i < 5 ? 0.95 : 0.78;
            grd.addColorStop(0, `rgba(${r},${g},${b},${a})`);
            grd.addColorStop(0.45, `rgba(${r},${g},${b},${a * 0.72})`);
            grd.addColorStop(1, `rgba(${r},${g},${b},0)`);
            x.fillStyle = grd;
            x.fillRect(0, 0, 96, 96);
            return c;
        });
        return spriteCache;
    }

    function spriteFor(temp) {
        const s = getSprites();
        const idx = clamp(Math.round((1 - clamp(temp, 0, 1)) * (s.length - 1)), 0, s.length - 1);
        return s[idx];
    }

    let nukeRun = null;
    let nukeMarker = null;
    let nukeCard = null;

    function clearNuke() {
        window.__suspendCameraAlign = false;
        if (nukeRun) {
            cancelAnimationFrame(nukeRun.raf);
            nukeRun.canvas.remove();
            nukeRun.flash.remove();
            nukeRun = null;
        }
        stopSiren();
        nukeMarker?.remove();
        nukeMarker = null;
        nukeCard?.remove();
        nukeCard = null;
        const m = getMap();
        if (!m) return;
        ['nuke-ring-fill', 'nuke-ring-line', 'nuke-fallout-fill'].forEach((id) => { if (m.getLayer(id)) m.removeLayer(id); });
        ['nuke-rings-src', 'nuke-fallout-src'].forEach((id) => { if (m.getSource(id)) m.removeSource(id); });
        document.getElementById('liveFloodMap')?.classList.remove('nuke-shake');
    }

    function addBlastRings(m, lngLat, radii, kt) {
        const features = RING_STYLE.map((rs) => ({
            type: 'Feature',
            geometry: { type: 'Polygon', coordinates: circlePolygon(lngLat.lng, lngLat.lat, radii[rs.key]) },
            properties: { color: rs.color, fill: rs.fill, r: radii[rs.key] },
        })).sort((a, b) => b.properties.r - a.properties.r);

        m.addSource('nuke-rings-src', { type: 'geojson', data: { type: 'FeatureCollection', features } });
        m.addLayer({
            id: 'nuke-ring-fill',
            type: 'fill',
            source: 'nuke-rings-src',
            paint: { 'fill-color': ['get', 'color'], 'fill-opacity': ['get', 'fill'] },
        });
        m.addLayer({
            id: 'nuke-ring-line',
            type: 'line',
            source: 'nuke-rings-src',
            paint: { 'line-color': ['get', 'color'], 'line-width': 1.8, 'line-opacity': 0.95 },
        });

        // Fallout plume drifting south-west with the Northeast Monsoon wind (December)
        const len = radii.light * 2.6;
        const wid = radii.light * 0.55;
        const bearing = (225 * Math.PI) / 180;
        const pts = [];
        for (let i = 0; i <= 64; i++) {
            const a = (i / 64) * Math.PI * 2;
            const along = (Math.cos(a) + 1) * 0.5 * len;
            const across = Math.sin(a) * wid * (0.35 + 0.65 * Math.sin(((Math.cos(a) + 1) / 2) * Math.PI));
            const dx = Math.sin(bearing) * along + Math.cos(bearing) * across;
            const dy = Math.cos(bearing) * along - Math.sin(bearing) * across;
            pts.push([
                lngLat.lng + dx / (111.32 * Math.cos((lngLat.lat * Math.PI) / 180)),
                lngLat.lat + dy / 110.574,
            ]);
        }
        m.addSource('nuke-fallout-src', { type: 'geojson', data: { type: 'Feature', geometry: { type: 'Polygon', coordinates: [pts] } } });
        m.addLayer({
            id: 'nuke-fallout-fill',
            type: 'fill',
            source: 'nuke-fallout-src',
            paint: { 'fill-color': '#A3E635', 'fill-opacity': 0.16, 'fill-outline-color': '#65A30D' },
        }, 'nuke-ring-fill');

        const gz = document.createElement('div');
        gz.className = 'nuke-gz-pin';
        gz.innerHTML = '&#9762;';
        nukeMarker = new maplibregl.Marker({ element: gz, subpixelPositioning: true }).setLngLat(lngLat).addTo(m);
    }

    function showNukeCard(weapon, kt, radii, placeName) {
        nukeCard?.remove();
        const fmt = (km) => (km < 1 ? `${Math.round(km * 1000)} m` : `${km.toFixed(km < 10 ? 2 : 1)} km`);
        const yieldTxt = kt >= 1000 ? `${(kt / 1000).toLocaleString()} Mt` : `${kt} kt`;
        nukeCard = document.createElement('div');
        nukeCard.className = 'nuke-report-card';
        nukeCard.innerHTML = `
            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                <div class="d-flex align-items-center gap-2">
                    <span class="nuke-card-icon">&#9762;</span>
                    <div>
                        <div class="fw-bold" style="font-size:13px;">${esc(weapon)} · ${esc(yieldTxt)}</div>
                        <div class="text-muted" style="font-size:11px;">Ground zero: ${esc(placeName)}</div>
                    </div>
                </div>
                <button type="button" class="sheet-close-btn" data-nuke-close aria-label="Clear"><i class="bi bi-x-lg" style="font-size:11px;"></i></button>
            </div>
            <div class="nuke-ring-list">
                ${RING_STYLE.slice().reverse().map((rs) => `
                    <div class="nuke-ring-row">
                        <span class="nuke-ring-swatch" style="background:${rs.color};"></span>
                        <span class="flex-grow-1">${esc(rs.label)}</span>
                        <strong class="mono">${fmt(radii[rs.key])}</strong>
                    </div>`).join('')}
                <div class="nuke-ring-row">
                    <span class="nuke-ring-swatch" style="background:#A3E635;"></span>
                    <span class="flex-grow-1">Fallout plume (NE monsoon wind)</span>
                    <strong class="mono">SW</strong>
                </div>
            </div>
            <div class="nuke-card-foot">Easter egg simulation · approximate scaling, not a real event</div>
            <div class="d-flex gap-1 mt-2">
                <button type="button" class="reply-action-btn" data-nuke-again><i class="bi bi-crosshair"></i>Drop another</button>
                <button type="button" class="reply-action-btn" data-nuke-close><i class="bi bi-arrow-counterclockwise"></i>Clear</button>
            </div>`;
        shell.appendChild(nukeCard);
        nukeCard.querySelectorAll('[data-nuke-close]').forEach((b) => b.addEventListener('click', () => {
            clearNuke();
            window.__resetToOverview?.(1100);
        }));
        nukeCard.querySelector('[data-nuke-again]')?.addEventListener('click', () => {
            launchNuke({ weapon: Object.keys(WEAPONS).find((k) => WEAPONS[k].name === weapon) || 'tsar_bomba', yield_kt: kt, pick: true });
        });
    }

    function detonate(lngLat, weaponKey, ktOverride, placeName) {
        const m = getMap();
        if (!m) return;
        clearNuke();
        window.BanjirPowers?.controlVideo?.('mute');

        const wDef = WEAPONS[weaponKey] || WEAPONS.tsar_bomba;
        const kt = Number(ktOverride) > 0 ? Number(ktOverride) : wDef.kt;
        const weaponName = Number(ktOverride) > 0 && !WEAPONS[weaponKey] ? 'Custom Warhead' : wDef.name;
        const radii = blastRadiiKm(kt);

        // Frame the camera so the largest ring fills the view, tilted for a dramatic ground-level look
        const w = shell.clientWidth || window.innerWidth;
        const h = shell.clientHeight || window.innerHeight;
        const targetPx = Math.min(w, h) * 0.42;
        const mpp = (radii.light * 1000) / targetPx;
        const zoom = clamp(Math.log2((78271.517 * Math.cos((lngLat.lat * Math.PI) / 180)) / mpp), 6.2, 14.2);

        window.__suspendCameraAlign = true;
        const run = {
            lngLat,
            kt,
            weaponName,
            radii,
            phase: 'incoming',
            t0: 0,
            raf: 0,
            zoom0: zoom,
            canvas: document.createElement('canvas'),
            flash: document.createElement('div'),
            particles: [],
            stem: [],
            surge: [],
        };
        nukeRun = run;
        run.canvas.className = 'nuke-canvas';
        run.flash.className = 'nuke-flash';
        shell.appendChild(run.canvas);
        shell.appendChild(run.flash);

        playSiren(3.0);
        const fly = window.__runMapFlyTo || ((o) => m.flyTo(o));
        fly({ center: lngLat, zoom, pitch: 52, bearing: -12, duration: 2200, essential: true });

        const dpr = Math.min(window.devicePixelRatio || 1, 1.75);
        const ctx = run.canvas.getContext('2d');
        const resize = () => {
            run.canvas.width = Math.round(w * dpr);
            run.canvas.height = Math.round(h * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        };
        resize();

        const startTs = performance.now();
        const INCOMING = 3.0;   // seconds of siren + missile before impact
        let detonated = false;

        const seedParticles = (S) => {
            // Toroidal cap (rolling vortex ring)
            for (let i = 0; i < 170; i++) {
                run.particles.push({
                    th: Math.random() * Math.PI * 2,
                    ph: Math.random() * Math.PI * 2,
                    rr: 0.25 + Math.random() * 0.35,
                    size: 0.32 + Math.random() * 0.38,
                    heat: 0.75 + Math.random() * 0.25,
                    jitter: Math.random(),
                });
            }
            // Rising stem column
            for (let i = 0; i < 70; i++) {
                run.stem.push({ y: Math.random(), x: (Math.random() - 0.5), size: 0.22 + Math.random() * 0.22, heat: Math.random() });
            }
            // Base surge dust ring
            for (let i = 0; i < 64; i++) {
                run.surge.push({ th: (i / 64) * Math.PI * 2 + Math.random() * 0.1, d: 0.85 + Math.random() * 0.3, size: 0.28 + Math.random() * 0.25 });
            }
            run.S = S;
        };

        const frame = (ts) => {
            if (nukeRun !== run) return;
            const tAll = (ts - startTs) / 1000;
            ctx.clearRect(0, 0, w, h);

            const gz = m.project(lngLat);
            const zoomScale = Math.pow(2, m.getZoom() - run.zoom0);

            // ---------- Phase A: incoming missile streak ----------
            if (tAll < INCOMING) {
                const k = smooth(1.6, INCOMING, tAll);
                if (tAll > 1.6) {
                    if (!run.whistled) { run.whistled = true; playWhistle(INCOMING - 1.6); }
                    const sx = gz.x + w * 0.55;
                    const sy = gz.y - h * 0.95;
                    const mx = lerp(sx, gz.x, k);
                    const my = lerp(sy, gz.y, k);
                    const grd = ctx.createLinearGradient(sx, sy, mx, my);
                    grd.addColorStop(0, 'rgba(255,255,255,0)');
                    grd.addColorStop(1, 'rgba(255,240,200,0.95)');
                    ctx.strokeStyle = grd;
                    ctx.lineWidth = 3;
                    ctx.beginPath();
                    ctx.moveTo(lerp(sx, mx, 0.55), lerp(sy, my, 0.55));
                    ctx.lineTo(mx, my);
                    ctx.stroke();
                    ctx.fillStyle = '#FFF7D6';
                    ctx.beginPath();
                    ctx.arc(mx, my, 3.5, 0, Math.PI * 2);
                    ctx.fill();
                }
                // pulsing target lock on ground zero
                const pulse = 0.5 + 0.5 * Math.sin(tAll * 10);
                ctx.strokeStyle = `rgba(220,38,38,${0.55 + pulse * 0.4})`;
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.arc(gz.x, gz.y, 16 + pulse * 6, 0, Math.PI * 2);
                ctx.stroke();
                ctx.beginPath();
                ctx.moveTo(gz.x - 30, gz.y); ctx.lineTo(gz.x - 10, gz.y);
                ctx.moveTo(gz.x + 10, gz.y); ctx.lineTo(gz.x + 30, gz.y);
                ctx.moveTo(gz.x, gz.y - 30); ctx.lineTo(gz.x, gz.y - 10);
                ctx.moveTo(gz.x, gz.y + 10); ctx.lineTo(gz.x, gz.y + 30);
                ctx.stroke();
                const cd = Math.ceil(INCOMING - tAll);
                ctx.font = '700 15px "JetBrains Mono", monospace';
                ctx.fillStyle = 'rgba(220,38,38,0.95)';
                ctx.textAlign = 'center';
                ctx.fillText(`IMPACT T-${cd}`, gz.x, gz.y - 40);
                run.raf = requestAnimationFrame(frame);
                return;
            }

            // ---------- Detonation ----------
            if (!detonated) {
                detonated = true;
                stopSiren();
                const ppk = pxPerKmAt(m, lngLat);
                const S = clamp(ppk * radii.thermal * 0.34, 70, Math.min(w, h) * 0.24);
                seedParticles(S);
                playDetonation(clamp(Math.log10(kt) / 3.5, 0.6, 1.5));
                run.flash.classList.add('is-on');
                setTimeout(() => run.flash.classList.remove('is-on'), 60);
                const mapEl = document.getElementById('liveFloodMap');
                mapEl?.classList.remove('nuke-shake');
                void mapEl?.offsetWidth;
                mapEl?.classList.add('nuke-shake');
                setTimeout(() => mapEl?.classList.remove('nuke-shake'), 2600);
                addBlastRings(m, lngLat, radii, kt);
                showNukeCard(weaponName, kt, radii, placeName);
            }

            const t = tAll - INCOMING;
            const S = run.S * zoomScale;
            const fade = 1 - smooth(13, 17, t);
            if (fade <= 0.001) {
                run.canvas.remove();
                run.flash.remove();
                nukeRun = null;
                window.__suspendCameraAlign = false;
                return;
            }

            // Ground glow
            const glowR = S * (1.4 + t * 0.15);
            const gg = ctx.createRadialGradient(gz.x, gz.y, 0, gz.x, gz.y, glowR);
            const glowA = (1 - smooth(0, 9, t)) * 0.75 * fade;
            gg.addColorStop(0, `rgba(255,200,110,${glowA})`);
            gg.addColorStop(0.4, `rgba(255,110,40,${glowA * 0.55})`);
            gg.addColorStop(1, 'rgba(255,80,20,0)');
            ctx.fillStyle = gg;
            ctx.beginPath();
            ctx.ellipse(gz.x, gz.y, glowR, glowR * 0.45, 0, 0, Math.PI * 2);
            ctx.fill();

            // Shockwave rings (ground ellipse + air dome)
            for (let i = 0; i < 2; i++) {
                const st = t - i * 0.35;
                if (st > 0 && st < 3.2) {
                    const r = S * 0.4 + st * S * 1.55;
                    const a = (1 - st / 3.2) * 0.75 * fade;
                    ctx.strokeStyle = `rgba(255,255,255,${a})`;
                    ctx.lineWidth = 3.5 - i;
                    ctx.beginPath();
                    ctx.ellipse(gz.x, gz.y, r, r * 0.42, 0, 0, Math.PI * 2);
                    ctx.stroke();
                }
            }
            if (t > 0.15 && t < 1.8) {
                // Wilson condensation dome
                const ct = (t - 0.15) / 1.65;
                const r = S * (0.8 + ct * 1.4);
                ctx.fillStyle = `rgba(240,248,255,${(1 - ct) * 0.28 * fade})`;
                ctx.beginPath();
                ctx.ellipse(gz.x, gz.y - r * 0.15, r, r * 0.62, 0, Math.PI, 0);
                ctx.fill();
            }

            // Cloud geometry over time
            const rise = smooth(0.25, 9, t);
            const capY = gz.y - S * (0.35 + rise * 2.35);
            const capR = S * (0.32 + smooth(0, 6, t) * 0.75);
            const coolBase = smooth(0.4, 6.5, t);

            // Base surge (dust ring rolling outward)
            ctx.globalCompositeOperation = 'source-over';
            const surgeR = S * (0.3 + (1 - Math.exp(-t * 0.55)) * 1.45);
            run.surge.forEach((p) => {
                const x = gz.x + Math.cos(p.th) * surgeR * p.d;
                const y = gz.y + Math.sin(p.th) * surgeR * p.d * 0.36;
                const size = S * p.size * (0.6 + rise * 0.8);
                ctx.globalAlpha = clamp(t * 1.5, 0, 0.75) * fade;
                ctx.drawImage(spriteFor(0.08), x - size, y - size * 0.7, size * 2, size * 1.4);
            });

            // Stem column
            run.stem.forEach((p) => {
                p.y = (p.y + 0.0045) % 1;
                const yy = lerp(gz.y, capY + capR * 0.25, p.y);
                const widthAt = lerp(S * 0.42, S * 0.16, Math.pow(p.y, 0.6)) * (0.6 + rise * 0.6);
                const x = gz.x + p.x * widthAt;
                const size = S * p.size * (0.55 + rise * 0.6);
                const temp = clamp((1 - coolBase) * (0.55 + p.y * 0.5) + (p.heat - 0.5) * 0.12, 0, 1);
                ctx.globalCompositeOperation = temp > 0.55 ? 'lighter' : 'source-over';
                ctx.globalAlpha = clamp(t * 2.2, 0, 0.92) * fade * smooth(0, 0.08, p.y);
                ctx.drawImage(spriteFor(temp), x - size, yy - size, size * 2, size * 2);
            });

            // Toroidal cap — sort back-to-front for depth
            const spin = t * 1.15;
            const ordered = run.particles.map((p) => {
                const th = p.th + t * 0.06;
                const ph = p.ph - spin;            // roll: up on the outside, in over the top
                const radial = capR * (1 + Math.cos(ph) * p.rr);
                const vert = Math.sin(ph) * capR * p.rr * 1.15;
                return {
                    p,
                    x: gz.x + Math.cos(th) * radial,
                    y: capY - vert + Math.sin(th) * radial * 0.3,
                    depth: Math.sin(th),
                    top: -Math.sin(ph),
                };
            }).sort((a, b) => a.depth - b.depth);

            ordered.forEach((o) => {
                const p = o.p;
                const size = S * p.size * (0.7 + rise * 0.9);
                const shade = 0.5 + o.depth * 0.25;
                const temp = clamp((1 - coolBase) * p.heat + (o.top > 0.4 ? 0.12 : 0) - (1 - shade) * 0.18, 0, 1);
                ctx.globalCompositeOperation = temp > 0.5 ? 'lighter' : 'source-over';
                ctx.globalAlpha = clamp(t * 3, 0, 0.95) * fade;
                ctx.drawImage(spriteFor(temp), o.x - size, o.y - size, size * 2, size * 2);
            });

            // White-hot fireball core (first seconds)
            if (t < 3.2) {
                const fr = S * (0.25 + (1 - Math.exp(-t * 6)) * 0.55);
                const fy = lerp(gz.y - fr * 0.4, capY, smooth(0.3, 3.2, t));
                const fa = (1 - smooth(0.6, 3.2, t)) * fade;
                ctx.globalCompositeOperation = 'lighter';
                const fg = ctx.createRadialGradient(gz.x, fy, 0, gz.x, fy, fr);
                fg.addColorStop(0, `rgba(255,255,255,${fa})`);
                fg.addColorStop(0.35, `rgba(255,236,160,${fa * 0.9})`);
                fg.addColorStop(0.7, `rgba(255,140,40,${fa * 0.6})`);
                fg.addColorStop(1, 'rgba(255,90,20,0)');
                ctx.fillStyle = fg;
                ctx.beginPath();
                ctx.arc(gz.x, fy, fr, 0, Math.PI * 2);
                ctx.fill();
            }

            ctx.globalCompositeOperation = 'source-over';
            ctx.globalAlpha = 1;
            run.raf = requestAnimationFrame(frame);
        };
        run.raf = requestAnimationFrame(frame);
    }

    function launchNuke(opts = {}) {
        if (!getMap()) return;
        const weapon = WEAPONS[opts.weapon] ? opts.weapon : 'tsar_bomba';
        const kt = Number(opts.yield_kt) > 0 ? Number(opts.yield_kt) : WEAPONS[weapon].kt;
        const yieldTxt = kt >= 1000 ? `${(kt / 1000).toLocaleString()} Mt` : `${kt} kt`;

        if (opts.target && Number.isFinite(Number(opts.target.lat)) && !opts.pick) {
            const ll = new maplibregl.LngLat(Number(opts.target.lng), Number(opts.target.lat));
            detonate(ll, weapon, opts.yield_kt, opts.target.name || 'Target');
            return;
        }

        audio();
        startPicking({
            label: `Click anywhere on the map to choose ground zero`,
            sub: `${WEAPONS[weapon].name} · ${yieldTxt} · Esc to cancel`,
            theme: 'nuke',
            onPick: (lngLat, stateName) => {
                const label = stateName ? `${stateName} (${lngLat.lat.toFixed(3)}°N, ${lngLat.lng.toFixed(3)}°E)` : `${lngLat.lat.toFixed(3)}°N, ${lngLat.lng.toFixed(3)}°E`;
                detonate(lngLat, weapon, opts.yield_kt, label);
            },
        });
    }

    // Secret Konami code easter egg: Up Up Down Down Left Right Left Right B A
    const KONAMI = ['ArrowUp', 'ArrowUp', 'ArrowDown', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'ArrowLeft', 'ArrowRight', 'b', 'a'];
    let konamiIdx = 0;
    document.addEventListener('keydown', (e) => {
        const tag = (e.target?.tagName || '').toLowerCase();
        if (tag === 'input' || tag === 'textarea') return;
        const key = e.key.length === 1 ? e.key.toLowerCase() : e.key;
        konamiIdx = key === KONAMI[konamiIdx] ? konamiIdx + 1 : (key === KONAMI[0] ? 1 : 0);
        if (konamiIdx === KONAMI.length) {
            konamiIdx = 0;
            launchNuke({ weapon: 'tsar_bomba', pick: true });
        }
    });

    // =========================================================================
    // 2. FLOOD RISE SIMULATOR (rising water at a picked point)
    // =========================================================================
    let floodSim = null;

    function clearFloodSim() {
        window.__suspendCameraAlign = false;
        const m = getMap();
        if (floodSim) {
            cancelAnimationFrame(floodSim.raf);
            floodSim.badge?.remove();
            floodSim = null;
        }
        if (!m) return;
        ['sim-flood-fill', 'sim-flood-line'].forEach((id) => { if (m.getLayer(id)) m.removeLayer(id); });
        if (m.getSource('sim-flood-src')) m.removeSource('sim-flood-src');
    }

    function organicRing(lng, lat, rKm, t, seed) {
        const pts = [];
        const latDeg = rKm / 110.574;
        const lngDeg = rKm / (111.32 * Math.cos((lat * Math.PI) / 180));
        for (let i = 0; i <= 72; i++) {
            const a = (i / 72) * Math.PI * 2;
            const lobe = 1 + 0.22 * Math.sin(a * 3 + seed) + 0.12 * Math.cos(a * 5 + seed * 2 + t * 0.6) + 0.06 * Math.sin(a * 9 + t);
            pts.push([lng + Math.cos(a) * lngDeg * lobe, lat + Math.sin(a) * latDeg * lobe]);
        }
        return [pts];
    }

    function runFloodSim(lngLat, depthM = 2, placeName = 'Selected area') {
        const m = getMap();
        if (!m) return;
        clearFloodSim();
        const depth = clamp(Number(depthM) || 2, 0.3, 10);
        const maxKm = 0.7 + depth * 0.85;
        const seed = Math.random() * 6;
        window.__suspendCameraAlign = true;
        const fly = window.__runMapFlyTo || ((o) => m.flyTo(o));
        fly({ center: lngLat, zoom: clamp(13.4 - depth * 0.28, 10.4, 13.6), pitch: 48, bearing: 8, duration: 1500, essential: true });

        m.addSource('sim-flood-src', { type: 'geojson', data: { type: 'Feature', geometry: { type: 'Polygon', coordinates: organicRing(lngLat.lng, lngLat.lat, 0.05, 0, seed) } } });
        m.addLayer({ id: 'sim-flood-fill', type: 'fill', source: 'sim-flood-src', paint: { 'fill-color': '#1D4ED8', 'fill-opacity': 0.38 } });
        m.addLayer({ id: 'sim-flood-line', type: 'line', source: 'sim-flood-src', paint: { 'line-color': '#93C5FD', 'line-width': 2.2, 'line-opacity': 0.95 } });

        const badgeEl = document.createElement('div');
        badgeEl.className = 'sim-flood-badge';
        const badge = new maplibregl.Marker({ element: badgeEl, subpixelPositioning: true }).setLngLat(lngLat).addTo(m);

        window.BanjirPowers?.speakAndSfx?.({ sfx: 'flood_siren' });
        const start = performance.now();
        const DUR = 7.5;
        floodSim = { raf: 0, badge };
        const tick = (ts) => {
            if (!floodSim) return;
            const t = (ts - start) / 1000;
            const k = smooth(0.6, DUR, t);
            const src = m.getSource('sim-flood-src');
            if (src) src.setData({ type: 'Feature', geometry: { type: 'Polygon', coordinates: organicRing(lngLat.lng, lngLat.lat, 0.05 + maxKm * k, t, seed) } });
            const lvl = depth * k;
            const tone = lvl >= 1.2 ? 'Impassable · evacuate to PPS' : (lvl >= 0.5 ? 'Cars stall · avoid roads' : 'Ankle-deep · caution');
            badgeEl.innerHTML = `<i class="bi bi-water"></i><strong class="mono">${lvl.toFixed(2)} m</strong><span>${esc(tone)}</span>`;
            if (m.getLayer('sim-flood-fill')) m.setPaintProperty('sim-flood-fill', 'fill-opacity', 0.25 + k * 0.22);
            if (t < DUR + 0.2) {
                floodSim.raf = requestAnimationFrame(tick);
            } else {
                window.__suspendCameraAlign = false;
                window.BanjirPowers?.showHudText?.(`Flood simulation · ${placeName} · ${depth.toFixed(1)} m · ~${maxKm.toFixed(1)} km spread`);
            }
        };
        floodSim.raf = requestAnimationFrame(tick);
    }

    function launchFloodSim(opts = {}) {
        const depth = Number(opts.depth_m) || 2;
        if (opts.target && Number.isFinite(Number(opts.target.lat)) && !opts.pick) {
            runFloodSim(new maplibregl.LngLat(Number(opts.target.lng), Number(opts.target.lat)), depth, opts.target.name || 'Target');
            return;
        }
        startPicking({
            label: 'Click a spot to simulate rising floodwater',
            sub: `${depth.toFixed(1)} m water level · Esc to cancel`,
            theme: 'flood',
            onPick: (lngLat, stateName) => runFloodSim(lngLat, depth, stateName || 'Selected area'),
        });
    }

    // =========================================================================
    // 3. AI MAP PINS (DeepSeek drops many labeled pins at once)
    // =========================================================================
    let aiPins = [];

    function clearAiPins() {
        aiPins.forEach((p) => p.remove());
        aiPins = [];
    }

    function dropAiPins(pins, title = '') {
        const m = getMap();
        if (!m || !Array.isArray(pins) || !pins.length) return;
        clearAiPins();
        const bounds = new maplibregl.LngLatBounds();
        pins.forEach((p, i) => {
            const lng = Number(p.lng), lat = Number(p.lat);
            if (!Number.isFinite(lng) || !Number.isFinite(lat)) return;
            const el = document.createElement('div');
            el.className = 'ai-pin';
            el.style.animationDelay = `${i * 90}ms`;
            el.innerHTML = `<span class="ai-pin-emoji">${esc(p.emoji || '📍')}</span><span class="ai-pin-label">${esc(p.label || p.name)}</span>`;
            el.title = p.note ? `${p.label || p.name}: ${p.note}` : (p.label || p.name);
            const popup = new maplibregl.Popup({ offset: 22, maxWidth: '260px' }).setHTML(
                `<strong>${esc(p.label || p.name)}</strong>${p.note ? `<div style="font-size:12px;color:#3F5B73;margin-top:2px;">${esc(p.note)}</div>` : ''}<div style="font-size:11px;color:#647F96;margin-top:3px;">${esc(p.resolved || '')}</div>`
            );
            const mk = new maplibregl.Marker({ element: el, anchor: 'bottom', subpixelPositioning: true })
                .setLngLat([lng, lat])
                .setPopup(popup)
                .addTo(m);
            aiPins.push(mk);
            bounds.extend([lng, lat]);
        });
        if (!aiPins.length) return;
        if (aiPins.length === 1) {
            (window.__runMapFlyTo || ((o) => m.flyTo(o)))({ center: bounds.getCenter(), zoom: 12.5, pitch: 0, bearing: 0, duration: 1300, essential: true });
        } else {
            m.fitBounds(bounds, { padding: { top: 150, bottom: 190, left: 90, right: 90 }, maxZoom: 12.5, pitch: 0, bearing: 0, duration: 1300 });
        }
        window.BanjirPowers?.showHudText?.(`${title || 'AI pins'} · ${aiPins.length} places`);
    }

    // =========================================================================
    // 4. AI IMAGE STUDIO (Pollinations.ai — free, open-source, no key)
    // =========================================================================
    let imageCard = null;

    function closeImageCard() {
        imageCard?.remove();
        imageCard = null;
    }

    function showAiImage(prompt, opts = {}) {
        closeImageCard();
        const clean = String(prompt || '').trim().slice(0, 400);
        if (!clean) return;
        const seed = Number(opts.seed) || Math.floor(Math.random() * 1e6);
        const wide = opts.aspect !== 'square';
        const wpx = wide ? 960 : 768;
        const hpx = wide ? 540 : 768;
        const url = `https://image.pollinations.ai/prompt/${encodeURIComponent(clean)}?width=${wpx}&height=${hpx}&seed=${seed}&nologo=true&model=flux`;

        imageCard = document.createElement('section');
        imageCard.className = 'ai-image-card';
        imageCard.innerHTML = `
            <header class="ai-image-head">
                <span class="video-mode-badge is-mp4">AI IMG</span>
                <div class="ai-image-title text-truncate" title="${esc(clean)}">${esc(clean)}</div>
                <button type="button" class="vid-ctrl-btn" data-img-redo title="New variation"><i class="bi bi-shuffle"></i></button>
                <button type="button" class="vid-ctrl-btn vid-close" data-img-close title="Close"><i class="bi bi-x-lg"></i></button>
            </header>
            <div class="ai-image-stage" style="aspect-ratio:${wpx} / ${hpx};">
                <div class="ai-image-loading"><span class="spinner-border spinner-border-sm"></span><span>Painting your image… (10–40s)</span></div>
                <img alt="${esc(clean)}" hidden>
            </div>
            <footer class="ai-image-foot">
                <span class="text-muted">Generated free with Pollinations.ai (FLUX)</span>
                <a href="${esc(url)}" target="_blank" rel="noopener" class="vid-foot-btn text-decoration-none"><i class="bi bi-box-arrow-up-right"></i><span>Open</span></a>
            </footer>`;
        shell.appendChild(imageCard);

        const img = imageCard.querySelector('img');
        const loading = imageCard.querySelector('.ai-image-loading');
        img.onload = () => { loading.remove(); img.hidden = false; };
        img.onerror = () => { loading.innerHTML = '<i class="bi bi-exclamation-triangle"></i><span>Image service is busy, try the shuffle button.</span>'; };
        img.src = url;

        imageCard.querySelector('[data-img-close]').addEventListener('click', closeImageCard);
        imageCard.querySelector('[data-img-redo]').addEventListener('click', () => showAiImage(clean, { ...opts, seed: 0 }));
    }

    window.BanjirFun = {
        launchNuke,
        clearNuke,
        launchFloodSim,
        clearFloodSim,
        dropAiPins,
        clearAiPins,
        showAiImage,
        closeImageCard,
        clearAll() {
            endPicking();
            clearNuke();
            clearFloodSim();
            clearAiPins();
            closeImageCard();
        },
    };
})();
