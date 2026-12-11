# BanjirWatch — Live Malaysia Flood Monitor, News & Relief Hub (UN SDG 13 & SDG 11)

> **Note (`READMEEEE.txt`):**
> this is an ai slop website so expect some bugs
>
> please read all coding and debug
>
> please contribute

**Course:** BCI2323 Web Development (UMPSA)

BanjirWatch is a bright Ocean-Blue live flood-meteorology and community relief web platform built with **HTML5, CSS3 (Bootstrap 5 + external stylesheet), JavaScript (MapLibre GL JS 4.7.1), PHP 8 (PDO), MySQL**, a simple 2-file **Java Servlet** (extra mark), and an interactive **DeepSeek AI** command bar wired to real Malaysian flood/weather/news/media APIs.

---

## Insert Your Own API Keys (After Cloning from GitHub)

`config.local.php` is gitignored so no private API keys are committed to GitHub. You have **3 fast shortcuts** to insert your own **DeepSeek** (and optional **Gemini Search**) API key:

1. **In-Browser Shortcut:** Open `http://localhost/banjirwatch/`, press **`Ctrl + Shift + K`** (or click the **key icon** next to the AI bar), paste your key(s), and click **Save Keys**.
2. **1-Click Folder Shortcut:** Double-click **`set_api_key.bat`** in the repo folder and paste your key(s).
3. **VS Code Task:** `Terminal → Run Task → Set API Keys (DeepSeek / Gemini)`.

---

## 1-Click Teammate Setup (XAMPP + Windows)

1. Open **XAMPP Control Panel** (`C:\xampp\xampp-control.exe`) and click **Start** on **Apache**, **MySQL**, and **Tomcat**.
2. Double-click **`CLICK_ME.bat`** inside this folder.
   - Copies files to `C:\xampp\htdocs\banjirwatch`
   - Automatically imports `database/banjirwatch.sql` into MySQL
   - Automatically deploys the **pre-compiled Java Servlet** to `C:\xampp\tomcat\webapps\banjirwatch-servlet` (no JDK needed!)
   - Creates `config.local.php` if missing
   - Automatically opens **`http://localhost/banjirwatch/`** in your browser!
3. **Demo accounts:**
   - **Admin Coordinator:** `admin@banjirwatch.my` / `password`
   - **Resident / Member:** `aisyah@banjirwatch.my` / `password`

> **API Keys (`config.local.php`):** Keep `config.local.php` private (never commit to a public repo). If `deepseek_api_key` is placeholder, paste the team's DeepSeek key there. Optionally paste a free Google AI Studio key into `gemini_api_key` to upgrade web search from keyless fallback to native Gemini Google Search Grounding.

---

## Working in Visual Studio Code / Microsoft Visual Studio / AI Agents

- **VS Code:** Open **`banjirwatch.code-workspace`** (or open the folder).
  - Press **`Ctrl + Shift + B`** to run **`Sync to XAMPP (Deploy)`** after editing files.
  - Press **`F5`** to sync and launch `http://localhost/banjirwatch/` in Edge/Chrome.
  - Run **`Terminal → Run Task → Lint All PHP & JS Files`** to verify zero syntax errors.
- **Microsoft Visual Studio (2022):** Use **File → Open → Folder** on `banjirwatch`. Run `.\sync_to_xampp.bat` in the integrated terminal (or edit directly inside `C:\xampp\htdocs\banjirwatch`).
- **AI Coding Agents (Antigravity, Cursor, Claude Code, GitHub Copilot, Codex):**
  - Full project rules, file map, and DO-NOT-BREAK constraints are pre-configured in **`AGENTS.md`**, **`CLAUDE.md`**, and **`.github/copilot-instructions.md`** — your agent will read them automatically!

---

## Key Features & Live External APIs

- **Live Bright Ocean-Blue 3D Malaysia Map (`index.php` + modular `assets/js/map.js`, `location.js`, `dossier.js`, `functions.js` & `assets/css/base.css`, `header.css`, `map.css`, `pages.css`, `powers.css`):**
  - Real RainViewer NEXRAD Doppler rain radar (`▶` 1-hour playback) + auto cross-fade to ESRI World Imagery satellite on zoom.
  - Official **Malaysia JPS / Public Infobanjir** live river alerts (`api/rivers.php`) + active translucent red **Banjir Flood Zones** (`api/flood_zones.php`) with town-label hover pop-outs.
  - **Negeri-Aware Live News (`api/state_news.php`):** Automatically appears when zoomed into any specific Malaysian state and switches headlines as you move between states.
  - **`"You are here"` Pin (`api/geolocate.php` + `api/address_suggest.php`):** Opt-in IP/GPS or Malaysian street autocomplete (`Lorong BKP`, Google Maps URLs, etc.) showing live distance to nearest flood.
  - **`3D Orbit` Mode:** Click `3D` (or hold `Shift + Left-Drag`) for smooth 360° + 0°–82° 3D camera control.
- **Interactive DeepSeek AI (`api/ai.php` + `assets/js/ai_powers.js` + `assets/js/ai_fun.js`):**
  - Live flood/weather/MetMalaysia/JPS/news scan for any Malaysian town (`api/flood_intel.php`).
  - **Scalable YouTube MP4 & HD Floating Video Player** with audio (`api/youtube.php`, `api/yt_stream.php`; optional `pip install yt-dlp` for native MP4, YouTube HD works automatically without it).
  - **Live Web Search** (`api/web_search.php`, Gemini Search API + automatic keyless fallback).
  - **3D Drone Tours, Geodesic Route Distance Drawer, EN/BM Voice Announcer, Rising Flood Simulator, AI Map Pins, Pollinations.ai Image Generator**, and the secret **Nuke Explosion Easter Egg** (ask DeepSeek or press the Konami code `↑ ↑ ↓ ↓ ← → ← → B A`).
- **Full BCI2323 Rubric Compliance:**
  - Verified Ground Reports with AJAX Search / Filter / Sort (`reports.php`, `api/reports.php`), Full CRUD + Bootstrap Delete Confirmation Modal (`report_form.php`, `report_detail.php`, `report_delete.php`, `my_activity.php`), 2-role Session Auth (`login.php`, `register.php`), Admin Dashboard (`admin.php`), UN SDG 13 page (`about.php`), and 2-file Java Servlet (`servlet/WEB-INF/classes/FloodServlet.java` + `servlet/prebuilt/banjirwatch-servlet`).
