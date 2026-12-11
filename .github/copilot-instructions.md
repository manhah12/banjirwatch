# GitHub Copilot Instructions — BanjirWatch (BCI2323)

Before proposing or applying code edits, follow all architectural rules and constraints in `AGENTS.md` at the repository root.

Key reminders for Visual Studio / VS Code edits:
- Keep all PHP database access on PDO prepared statements (`includes/db.php`) and escape HTML output via `e()` (`includes/auth.php`).
- Keep `deepseek_api_key` and `gemini_api_key` strictly in `config.local.php` (never expose keys in JavaScript).
- Never add `position: relative` or `transition: transform` on MapLibre marker elements (`.maplibregl-marker`, `.my-city-marker`, `.radar-pin`, `.user-here-pin`, `.ai-pin`), and never use bare Bootstrap `.alert` on badges/dots (use `.sev-alert` / `.dot-alert`).
- Never add `backdrop-filter: blur(...)` over the WebGL map canvas or re-add tight `maxBounds` (which breaks 3D orbit rotation).
- After edits, run the VS Code task **Sync to XAMPP (Deploy)** (`Ctrl+Shift+B`) or `sync_to_xampp.bat` to update `http://localhost/banjirwatch/`.
