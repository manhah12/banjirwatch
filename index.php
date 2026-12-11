<?php
require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Live Malaysia Flood Map';
$includeMap = true;
$hideFooter = true;
require_once __DIR__ . '/includes/header.php';
?>

<!-- FULL-VIEWPORT 3D MALAYSIA FLOOD MAP (100% unobstructed, compact bottom dock!) -->
<section class="fullscreen-map-shell">
    <!-- WebGL 3D MapLibre Canvas (3D Terrain DEM + Real RainViewer Live Radar + JPS Rivers + Red Banjir Zones + Satellite) -->
    <div id="liveFloodMap" class="malaysia-gl-canvas" aria-label="Interactive 3D Malaysia flood map"></div>

    <!-- National status: sleek single-row glass telemetry strip (matches top-right controls height, zero map overlap!) -->
    <aside class="nat-status" id="natStatus" aria-label="Malaysia flood status right now">
        <span class="nat-clock-pill" title="Malaysia Time (MYT)">
            <span class="nat-live"></span>
            <span class="mono" id="natClock">--:--</span>
        </span>
        <button type="button" class="nat-chip" data-nat="rivers" title="Fly to next river gauge above normal">
            <span class="nat-val mono" id="natRivers">--</span>
            <span class="nat-lbl">Rivers Alert</span>
        </button>
        <button type="button" class="nat-chip" data-nat="rain" title="Zoom to active raining areas">
            <span class="nat-val mono" id="natRain">--</span>
            <span class="nat-lbl">Raining</span>
        </button>
        <button type="button" class="nat-chip" data-nat="warnings" title="Open MetMalaysia warnings">
            <span class="nat-val mono" id="natWarnings">--</span>
            <span class="nat-lbl">Warnings</span>
        </button>
        <a class="nat-chip" href="reports.php?severity=Critical" title="Open critical ground reports">
            <span class="nat-val mono" id="natReports">--</span>
            <span class="nat-lbl">Critical</span>
        </a>
    </aside>

    <!-- Minimal Top-Right Floating Map Controls (never blocks Malaysia) -->
    <div class="map-top-controls">
        <button type="button" class="hud-ctrl-btn" id="mapOverviewBtn" title="Reset to full Malaysia">
            <i class="bi bi-globe-asia-australia me-1"></i>Malaysia
        </button>
        <button type="button" class="hud-ctrl-btn" id="mapZoomInBtn" title="Switch to 3D Orbit mode (Left-drag looks around · or hold Shift+Left-drag anytime)">
            <i class="bi bi-badge-3d me-1"></i>3D
        </button>
        <button type="button" class="hud-ctrl-btn active" id="mapRadarToggleBtn" title="Toggle real live RainViewer Doppler rain radar">
            <i class="bi bi-cloud-rain-heavy me-1"></i>Radar
        </button>
        <button type="button" class="hud-ctrl-btn" id="mapRadarPlayBtn" title="Animate past 1-hour Doppler storm movement">
            <i class="bi bi-play-fill" id="radarPlayIcon"></i><span class="mono ms-1" id="radarClockShort">Live</span>
        </button>
        <button type="button" class="hud-ctrl-btn active" id="mapRiversToggleBtn" title="Toggle 70+ official JPS Malaysia river water-level gauges">
            <i class="bi bi-water me-1"></i>Rivers
        </button>
        <button type="button" class="hud-ctrl-btn" id="mapLocateBtn" title="Set or edit your You Are Here marker">
            <i class="bi bi-geo-alt-fill me-1"></i><span id="mapLocateLabel">My Location</span>
        </button>
        <button type="button" class="hud-ctrl-btn" id="mapSatToggleBtn" title="Toggle Auto / Earth / Blue Map">
            <i class="bi bi-layers me-1"></i><span id="satToggleLabel">Auto</span>
        </button>
    </div>

    <!-- Zoom-In Local Banjir News Pop-Out Card (appears automatically when zoomed into a town!) -->
    <aside class="zoom-news-card" id="zoomNewsCard" hidden aria-label="Local flood news">
        <button type="button" class="zoom-news-close" id="zoomNewsCloseBtn" aria-label="Hide local news card">
            <i class="bi bi-x"></i>
        </button>
        <button type="button" class="zoom-news-body" id="zoomNewsOpenBtn">
            <img src="" alt="Local flood news" class="zoom-news-thumb" id="zoomNewsThumb">
            <div class="zoom-news-text">
                <div class="zoom-news-kicker">
                    <span class="zoom-news-dot"></span>
                    <span id="zoomNewsPlace">LOCAL NEWS</span>
                </div>
                <div class="zoom-news-headline" id="zoomNewsHeadline">Loading local banjir news...</div>
                <div class="zoom-news-meta" id="zoomNewsMeta">Click to view all headlines &amp; warnings</div>
            </div>
        </button>
    </aside>

    <!-- Prominent "Where Are You?" Permission & Manual Input Card (shows until user sets their "You are here" pin!) -->
    <div class="loc-perm-card" id="locPermCard" hidden role="dialog" aria-label="Set your location">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-1">
            <div class="d-flex align-items-center gap-2">
                <span class="loc-perm-icon"><i class="bi bi-geo-alt-fill"></i></span>
                <strong class="small">Set your "You are here" pin</strong>
            </div>
            <button type="button" class="sheet-close-btn" id="locPermDismissBtn" aria-label="Dismiss">
                <i class="bi bi-x-lg" style="font-size:11px;"></i>
            </button>
        </div>
        <p class="text-muted mb-2" style="font-size:11.5px;line-height:1.4;">
            Allow GPS/IP location to drop a blue <strong>You are here</strong> marker and check how close active banjir is to you.
        </p>
        <div class="d-flex gap-2 mb-2">
            <button type="button" class="btn btn-primary btn-sm flex-grow-1 fw-semibold" id="locPermAllowBtn" style="font-size:12px;">
                <i class="bi bi-crosshair me-1"></i>Allow GPS / IP Location
            </button>
            <button type="button" class="btn btn-light border btn-sm" id="locPermPickBtn" style="font-size:12px;" title="Click anywhere on Malaysia to drop your pin">
                Pick Map
            </button>
        </div>
        <form id="locPermManualForm" class="loc-ac-wrap mb-2" autocomplete="off">
            <div class="d-flex gap-1">
                <input type="text" id="locPermManualInput" class="form-control form-control-sm" placeholder="Or type street/town (e.g. Lorong BKP)..." required>
                <button type="submit" class="btn btn-civic btn-sm px-2">Set</button>
            </div>
            <div class="loc-suggest-list" id="locPermSuggestList" hidden role="listbox" aria-label="Address suggestions"></div>
        </form>
        <div class="d-flex flex-wrap gap-1" id="locQuickChips">
            <button type="button" class="loc-quick-chip" data-town="Kuantan">Kuantan</button>
            <button type="button" class="loc-quick-chip" data-town="UMPSA">UMPSA</button>
            <button type="button" class="loc-quick-chip" data-town="Kuala Lumpur">KL</button>
            <button type="button" class="loc-quick-chip" data-town="Shah Alam">Shah Alam</button>
            <button type="button" class="loc-quick-chip" data-town="Kota Bharu">Kota Bharu</button>
            <button type="button" class="loc-quick-chip" data-town="Penang">Penang</button>
        </div>
        <div class="small mt-1 text-muted" id="locPermFeedback" style="font-size:11px;" hidden></div>
    </div>

    <!-- Compact "Your Location" Editor Popover (opened via Locate button or clicking "You are here" pin) -->
    <div class="loc-editor-card" id="locEditorCard" hidden role="dialog" aria-label="Edit your location">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <div class="fw-bold small d-flex align-items-center gap-1">
                <i class="bi bi-geo-alt-fill text-civic"></i>Your Location
            </div>
            <button type="button" class="sheet-close-btn" id="locEditorCloseBtn" aria-label="Close">
                <i class="bi bi-x-lg" style="font-size:11px;"></i>
            </button>
        </div>
        <div class="loc-current-box mb-2" id="locCurrentStatus">Not set yet — allow IP/GPS or type your Malaysian town below.</div>
        <form id="locManualForm" class="loc-ac-wrap mb-2" autocomplete="off">
            <div class="d-flex gap-1">
                <input type="text" id="locManualInput" class="form-control form-control-sm" placeholder="Type street/town (e.g. Lorong BKP)..." required>
                <button type="submit" class="btn btn-civic btn-sm px-2" id="locManualBtn">Set</button>
            </div>
            <div class="loc-suggest-list" id="locManualSuggestList" hidden role="listbox" aria-label="Address suggestions"></div>
        </form>
        <div class="d-flex flex-wrap gap-1">
            <button type="button" class="reply-action-btn" id="locDetectAgainBtn"><i class="bi bi-crosshair"></i>Auto-Detect IP/GPS</button>
            <button type="button" class="reply-action-btn" id="locPickOnMapBtn"><i class="bi bi-cursor"></i>Pick on Map</button>
            <button type="button" class="reply-action-btn" id="locScanHereBtn" hidden><i class="bi bi-shield-check"></i>Check My Area</button>
        </div>
    </div>

    <!-- Pick-on-Map Helper Banner -->
    <div class="pick-map-banner" id="pickMapBanner" hidden>
        <i class="bi bi-cursor-fill me-1"></i>Click anywhere on Malaysian land to set your <strong>You are here</strong> pin
        <button type="button" class="btn btn-link btn-sm text-white p-0 ms-2 text-decoration-underline" id="pickMapCancelBtn">Cancel</button>
    </div>

    <!-- Interactive FX Overlay Canvas (confetti / storm lightning+rain / sonar ping — 0% CPU when idle!) -->
    <canvas id="mapFxCanvas" class="map-fx-canvas" hidden aria-hidden="true"></canvas>

    <!-- Active Tour / Route / Vibe Mode Floating HUD Pill -->
    <div class="map-fx-hud" id="mapFxHud" hidden>
        <span class="map-fx-dot"></span>
        <span id="mapFxHudText" class="fw-semibold">Active</span>
        <button type="button" class="map-fx-stop-btn" id="mapFxHudClearBtn">Stop / Clear</button>
    </div>

    <!-- Scalable & Draggable Floating YouTube / MP4 Video Player right in front of the map! -->
    <section class="map-video-dock" id="mapVideoDock" hidden aria-label="Floating YouTube and MP4 video player">
        <header class="video-dock-head" id="videoDragHandle" title="Drag to move anywhere over the map">
            <div class="video-title-row">
                <span class="video-mode-badge" id="videoModeBadge">MP4</span>
                <div class="video-title-wrap">
                    <div class="video-dock-title text-truncate" id="videoDockTitle">YouTube Video</div>
                    <div class="video-dock-sub text-truncate" id="videoDockSub">Loading stream...</div>
                </div>
            </div>
            <div class="video-dock-controls" id="videoSizeBtns">
                <button type="button" class="vid-ctrl-btn" id="vidModeToggleBtn" title="Switch between Native MP4 stream and YouTube HD player">YT HD</button>
                <button type="button" class="vid-ctrl-btn" data-vid-size="small" title="Small (340px)">S</button>
                <button type="button" class="vid-ctrl-btn active" data-vid-size="medium" title="Medium (500px)">M</button>
                <button type="button" class="vid-ctrl-btn" data-vid-size="large" title="Large (720px)">L</button>
                <button type="button" class="vid-ctrl-btn" data-vid-size="theater" title="Theater (Full Map Width)">Max</button>
                <button type="button" class="vid-ctrl-btn" id="vidMinBtn" title="Minimize (audio keeps playing)"><i class="bi bi-dash-lg"></i></button>
                <button type="button" class="vid-ctrl-btn vid-close" id="vidCloseBtn" title="Close video"><i class="bi bi-x-lg"></i></button>
            </div>
        </header>

        <div class="video-stage" id="videoStage">
            <video id="mapNativeVideo" class="video-media-el" controls playsinline hidden></video>
            <iframe id="mapYoutubeFrame" class="video-media-el" title="YouTube player"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                    allowfullscreen hidden></iframe>
            <div class="video-status-overlay" id="videoStatusOverlay" hidden>
                <span class="spinner-border spinner-border-sm text-light" role="status"></span>
                <span id="videoStatusText">Fetching MP4 stream with audio...</span>
            </div>
            <button type="button" class="video-unmute-pill" id="videoUnmutePill" hidden>
                <i class="bi bi-volume-up-fill me-1"></i>Tap to Unmute Audio
            </button>
        </div>

        <footer class="video-dock-foot" id="videoDockFoot">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="vid-foot-btn" id="vidAudioToggleBtn" title="Mute / Unmute audio">
                    <i class="bi bi-volume-up-fill" id="vidAudioIcon"></i><span>Audio</span>
                </button>
                <button type="button" class="vid-foot-btn" id="vidPlaylistToggleBtn" hidden>
                    <i class="bi bi-collection-play me-1"></i><span id="vidPlaylistCount">More</span>
                </button>
                <a href="#" target="_blank" rel="noopener" class="vid-foot-btn text-decoration-none" id="vidOpenYtLink" title="Open directly on YouTube">
                    <i class="bi bi-youtube text-danger"></i><span>YouTube</span>
                </a>
            </div>
            <span class="video-resize-hint text-muted d-none d-sm-inline">Drag corner to scale</span>
            <div class="video-resize-grip" id="videoResizeHandle" title="Drag corner to resize video">
                <i class="bi bi-arrows-angle-expand"></i>
            </div>
        </footer>

        <div class="video-playlist-drawer" id="videoPlaylistDrawer" hidden></div>
    </section>

    <!-- COMPACT BOTTOM DOCK (Takes <10% of screen; AI answer & News slide up cleanly on demand!) -->
    <div class="bottom-dock-wrap" id="liveDistrictPanel">

        <!-- Expandable Compact Sheet (HIDDEN by default; slides up when AI answers or user clicks News) -->
        <div class="dock-sheet" id="dockSheet" hidden>
            <div class="dock-sheet-head">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <span class="fw-bold small text-truncate" id="sheetTitle">Kuantan, Pahang</span>
                    <span class="status-pill status-watch" id="sheetRiskBadge">Scanning...</span>
                    <span class="mono small text-muted d-none d-sm-inline" id="radarTimeBadge">RainViewer Live</span>
                </div>
                <div class="d-flex align-items-center gap-1">
                    <button type="button" class="sheet-tab-btn active" id="sheetTabAi">Summary</button>
                    <button type="button" class="sheet-tab-btn" id="sheetTabNews">News &amp; Warnings</button>
                    <button type="button" class="sheet-close-btn" id="dockSheetCloseBtn" aria-label="Close panel">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
            </div>

            <!-- Sheet View A: Trimmed Clean AI Answer + Live Telemetry Chips + 12h Rain Chart + Action Buttons -->
            <div class="dock-sheet-body" id="sheetViewAi">
                <div class="d-flex flex-wrap gap-2 mb-2" id="liveTelemetryStrip"></div>
                <div id="hourlyRainChart" class="hourly-rain-chart mb-2" hidden></div>
                <div class="d-flex flex-wrap gap-1 mb-2" id="dossierActions"></div>
                <div id="dossierSummary" class="briefing-text">Loading Kuantan flood status...</div>
                <div id="interactiveActions" class="d-flex flex-wrap gap-1 mt-2" hidden></div>
            </div>

            <!-- Sheet View B: Live MetMalaysia Warnings & Banjir News -->
            <div class="dock-sheet-body" id="sheetViewNews" hidden>
                <div class="row g-3">
                    <div class="col-md-5">
                        <div class="small fw-bold text-uppercase text-muted mb-2" style="font-size:11px;letter-spacing:0.05em;">
                            <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>MetMalaysia Warnings
                        </div>
                        <div id="metWarningsList" class="d-flex flex-column gap-2 sheet-scroll">
                            <div class="small text-muted">Loading warnings...</div>
                        </div>
                    </div>
                    <div class="col-md-7">
                        <div class="small fw-bold text-uppercase text-muted mb-2" style="font-size:11px;letter-spacing:0.05em;">
                            <i class="bi bi-newspaper text-civic me-1"></i>Banjir News · <span id="liveNewsCityLabel">Kuantan</span>
                        </div>
                        <div id="liveNewsList" class="sheet-scroll">
                            <div class="small text-muted">Loading live banjir news...</div>
                        </div>
                    </div>
                </div>
                <div class="emergency-strip mt-2 pt-2 border-top d-flex flex-wrap align-items-center gap-2">
                    <span class="small fw-bold text-danger"><i class="bi bi-telephone-fill me-1"></i>Malaysia Flood Emergency:</span>
                    <span class="emerg-pill">MERS <strong>999</strong></span>
                    <span class="emerg-pill">NADMA <strong>03-8064 2400</strong></span>
                    <a href="https://publicinfobanjir.water.gov.my/" target="_blank" rel="noopener" class="emerg-pill text-decoration-none">JPS PublicInfoBanjir <i class="bi bi-box-arrow-up-right"></i></a>
                </div>
            </div>
        </div>

        <!-- Always-Visible Slim Bottom Control Bar -->
        <div class="bottom-dock-bar">
            <!-- Left: Compact Live Area Status Pill (click to expand summary) -->
            <button type="button" class="dock-status-pill" id="dockStatusToggle" title="Click for details">
                <span class="dock-dot" id="dockStatusDot"></span>
                <span class="dock-city fw-bold" id="liveDistrictHeading">Kuantan</span>
                <span class="status-pill status-watch" id="liveCityRisk">...</span>
                <span class="dock-metrics mono d-none d-lg-inline" id="dockMetricsText">--°C · -- mm</span>
            </button>

            <!-- Center: Integrated DeepSeek AI Bar (never takes over the screen!) -->
            <form id="aiCommandForm" class="dock-ai-form" autocomplete="off">
                <input type="text" id="aiCommandInput" class="form-control dock-ai-input"
                       placeholder='Ask AI: check Kuantan, play YouTube, search web, 3D tour...' maxlength="800" required>
                <button type="button" class="btn btn-light border dock-ai-btn" id="openApiKeysBtn" title="Insert your own DeepSeek / Gemini API key (Ctrl+Shift+K)" aria-label="API Keys">
                    <i class="bi bi-key-fill text-civic"></i>
                </button>
                <button type="submit" class="btn btn-civic dock-ai-btn" id="aiCommandBtn">
                    <i class="bi bi-send-fill"></i>
                </button>
            </form>

            <!-- Right: Quick News & Reports Page Links -->
            <div class="dock-right-actions">
                <button type="button" class="dock-icon-btn" id="dockNewsBtn" title="Live News & MetMalaysia Warnings">
                    <i class="bi bi-newspaper"></i>
                    <span class="d-none d-sm-inline">News</span>
                </button>
                <a href="reports.php" class="dock-icon-btn dock-reports-link" title="Open Verified Ground Reports Page">
                    <i class="bi bi-list-ul"></i>
                    <span class="d-none d-sm-inline">Reports</span>
                </a>
            </div>
        </div>
    </div>
</section>

<script>
window.BANJIR_DISTRICTS = <?= json_encode(MONITORED_DISTRICTS, JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
