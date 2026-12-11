# AGENTS.md — AI Coding Agent & Teammate Engineering Guide

Read this file before editing any code in **BanjirWatch** (BCI2323 Web Development · UMPSA · UN SDG 13 & SDG 11).

---

## 1. Stack & Local Runtime Paths
- **Stack:** PHP 8+ (PDO prepared statements), MySQL (`banjirwatch`), HTML5, Bootstrap 5.3 + external `assets/css/style.css`, Vanilla ES6 JS + MapLibre GL JS 4.7.1, plus a 2-file Java Servlet on XAMPP Tomcat (`FloodServlet.java` + `web.xml`).
- **XAMPP Deployment:**
  - Apache Web Root: `C:\xampp\htdocs\banjirwatch` → `http://localhost/banjirwatch/`
  - Tomcat Servlet: `C:\xampp\tomcat\webapps\banjirwatch-servlet` → `http://localhost:8080/banjirwatch-servlet/flood`
  - **IMPORTANT:** If you edit files in a cloned/extracted folder outside `C:\xampp\htdocs\banjirwatch`, ALWAYS run `sync_to_xampp.bat` (or VS Code task **`Sync to XAMPP (Deploy)`**) after edits so Apache serves your changes.
  - Asset cache-busting (`?v=filemtime(...)`) is automatic in `includes/header.php` and `includes/footer.php`.

---

## 2. Project Map

### Pages (PHP)
- `index.php` — Full-viewport bright Ocean-Blue 3D Malaysia Flood Map + compact bottom dock + DeepSeek AI bar + scalable floating YouTube/MP4 player + Negeri Zoom News card + `"You are here"` location card.
- `reports.php` — Verified Community Ground Reports page with live AJAX search, district/severity/road filter, and sort (`api/reports.php`).
- `report_detail.php` — Single report view + community relief request submission + Edit/Delete (owner/admin).
- `report_form.php` — Create/Edit flood report form (client + server validation, supports AI query prefill).
- `report_delete.php` — POST-only secure report deletion (triggered via Bootstrap confirmation modal).
- `my_activity.php` — Logged-in user's submitted flood reports & relief requests.
- `about.php` — UN SDG 13 & SDG 11 mission page.
- `admin.php` — Admin coordinator dashboard (KPI cards, verify/delete reports, manage relief requests, live Java Servlet status badge).
- `login.php` / `register.php` / `logout.php` — Session-based auth (`password_hash` / `password_verify`, 2 roles: `admin`, `user`).

### Backend APIs (`api/`)
- `api/ai.php` — DeepSeek server-side tool-calling controller (`investigate_location`, `play_youtube_video`, `control_video`, `search_web`, `cinematic_flythrough`, `map_distance_route`, `speak_and_sfx`, `fun_map_action`, `nuke_easter_egg`, `simulate_flood_rise`, `drop_map_pins`, `generate_ai_image`, `check_river_alerts`, `scan_malaysia_floods`, `control_map`, `search_reports`, `open_report`, `navigate_page`).
- `api/flood_intel.php` — 4-tier strict Malaysia-land-only geocoder (Google Maps URL / `lat,lng` + Gazetteer + Esri ArcGIS MYS + Open-Meteo + Nominatim), Open-Meteo weather/12h rain/pressure/marine/GloFAS, official MetMalaysia forecasts & land warnings (`api.data.gov.my`), JPS district river gauge, Google News RSS, and MySQL reports.
- `api/rivers.php` — Live official Malaysia JPS / Public Infobanjir river gauges (`api.data.gov.my/flood-warning`).
- `api/atmosphere.php` — 19 Malaysian land weather stations grid (sea points excluded from rain counts).
- `api/flood_zones.php` — Active MySQL Critical/Warning/Watch reports mapped to translucent red street-level banjir inundation polygons.
- `api/state_news.php` — Negeri-specific live Google News Malaysia banjir RSS (cached 5 min per state).
- `api/address_suggest.php` — Live Malaysian street/address autocomplete (Google Maps URL + Esri ArcGIS MYS + Photon + Gazetteer, strips `No./Lot` prefixes).
- `api/geolocate.php` — Opt-in IP geolocation (`ipwho.is` + fallback) for `"You are here"`.
- `api/youtube.php` + `api/yt_stream.php` — Keyless YouTube search + HTTP 206 byte-range native MP4 streaming via `yt-dlp` (with automatic seamless fallback to YouTube HD Embed).
- `api/web_search.php` — Gemini `gemini-2.5-flash` Google Search Grounding (`tools: [{ google_search: {} }]`) with automatic keyless DuckDuckGo + Google News + Wikipedia fallback.
- `api/reports.php` — AJAX search/filter/sort endpoint for `reports.php`.
- `api/servlet_bridge.php` — Calls XAMPP Tomcat Java Servlet (`FloodServlet`), falls back cleanly to PHP if Tomcat is off.

### Modular CSS (`assets/css/`)
- `assets/css/base.css` — `:root` color tokens, typography, body layout, shared helpers.
- `assets/css/header.css` — Universal sticky header + map-page edge-to-edge floating Island header (`0 px` nav shift).
- `assets/css/pages.css` — Ground Reports split-media cards, `my_activity.php` cards, admin KPIs, status pills, buttons, footer.
- `assets/css/map.css` — Full-viewport map shell, telemetry strip, toolbar, bottom dock, town pills, negeri news card, location picker.
- `assets/css/powers.css` — Scalable YouTube/MP4 floating player, route pill, Nuke easter egg, Flood Sim, AI pins, AI Image Studio.

### Modular Frontend JS (`assets/js/`)
- `assets/js/validation.js` — Client-side form validation.
- `assets/js/functions.js` — Shared `BanjirCore` helpers, delete confirmation modal, `reports.php` AJAX search/filter/sort, admin Java Servlet badge.
- `assets/js/location.js` — `"You are here"` pulsing blue pin, GPS/IP opt-in card, Malaysian street autocomplete, 3.5 km proximity halo.
- `assets/js/dossier.js` — Bottom dock live weather/telemetry chips, 12h rainfall chart, MetMalaysia advisory cards, news rail.
- `assets/js/map.js` — MapLibre GL 3D map, RainViewer Doppler radar, JPS river alerts, red banjir flood zones, town-label hover pop-outs, negeri zoom news, `3D Orbit` left-drag camera mode.
- `assets/js/ai_powers.js` — Scalable/draggable floating YouTube/MP4 player, 3D drone tours, geodesic route arc drawer, Web Speech TTS + Web Audio SFX, map FX canvas.
- `assets/js/ai_fun.js` — Nuke explosion easter egg, rising flood simulator, AI emoji pins, Pollinations.ai FLUX image generator.
- `assets/js/ai.js` — DeepSeek command bar + `Ctrl+Shift+K` API key shortcut modal (`api/save_keys.php`).

---

## 3. Critical Rules (DO NOT BREAK!)
1. **Visual Theme:** Keep the bright **Ocean-Blue & Sky-White** daylight meteorological aesthetic (`#9ECAE8` ocean, `#1B6CA8` Malaysia states, `#0284C7` flat blue logo with no glow). NEVER switch to dark mode, matrix green, or corner chatbot popups.
2. **Header Alignment:** `index.php` (`body.map-page`) uses the edge-to-edge floating Island header (`top: 10px; left: 12px; right: 12px; min-height: 56px`); all non-map pages use the full-width Universal sticky header (`min-height: 77px; padding-inline: 27px`) so logo & nav links stay at exact `0 px` shift across pages.
3. **MapLibre DOM Marker Traps:**
   - NEVER set `position: relative` or `transition: transform` on `.maplibregl-marker`, `.my-city-marker`, `.radar-pin`, `.user-here-pin`, or `.ai-pin` (breaks MapLibre positioning and makes labels drift into the sea on drag).
   - Keep `subpixelPositioning: true` on all `new maplibregl.Marker(...)`.
4. **Bootstrap `.alert` Class Clash:** NEVER use bare class `.alert` on small dots/badges (Bootstrap applies `1rem` padding). Use `.dot-alert` / `.sev-alert`.
5. **Map Performance:** NEVER re-enable `terrain` DEM FBO draping, NEVER mount multiple visible RainViewer layers at startup, NEVER add `backdrop-filter: blur(...)` over the WebGL canvas, and NEVER re-add synthetic wind/cloud canvas animations.
6. **Map UX Rules:**
   - Do NOT re-add normal (`NORMAL`) blue JPS river dots — only show elevated/flooding (`ALERT`/`WARNING`/`DANGER`) gauges and active flood spots.
   - Hover pop-outs belong on **town name labels above dots**, NOT on the tiny dots themselves.
   - Live Zoom News (`#zoomNewsCard`) MUST stay hidden when zoomed out (`z < 8.4`) or over open sea, and dynamically load the exact Malaysian *negeri* currently centered in the viewport.
   - Do NOT re-add tight MapLibre `maxBounds` (it locks 3D rotation); keep `minZoom: 5.75` + soft `drag` center clamp.
   - Plain left-click on empty ground must NOT hijack the camera or open weather sheets.
7. **Security & Secrets:** Keep `deepseek_api_key` and `gemini_api_key` strictly inside `config.local.php` (gitignored, server-side PHP only — never expose in client JS). Always use PDO prepared statements and `e()` HTML escaping.

---

## 4. Verification Commands (Windows PowerShell 5.1)
```powershell
# Lint all PHP files
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }

# Lint all JS files
Get-ChildItem assets\js\*.js | ForEach-Object { node --check $_.FullName }

# Sync workspace to XAMPP
.\sync_to_xampp.bat
```

## 5. BCI2323 Rubric Checklist (Preserve All!)
- Multi-page responsive UI (Bootstrap 5 + external CSS)
- Client-side (`validation.js`) + server-side validation + PDO prepared statements
- Authentication with 2 roles (`admin`, `user`) + protected pages (`require_login`, `require_admin`)
- Full CRUD (`report_form.php`, `report_detail.php`, `report_delete.php` with confirmation modal, `my_activity.php`, `admin.php`)
- Search, Filter, and Sort (`reports.php` + `api/reports.php`)
- 2+ live external APIs (DeepSeek, Open-Meteo, MetMalaysia, JPS Infobanjir, RainViewer, Google News, Esri ArcGIS, Gemini Search, YouTube, Pollinations)
- Java Servlet extra mark (`servlet/WEB-INF/classes/FloodServlet.java` + `servlet/prebuilt/banjirwatch-servlet`)
