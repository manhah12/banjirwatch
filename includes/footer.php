</main>

<?php if (empty($hideFooter)): ?>
<footer class="site-footer mt-5">
    <div class="container py-4">
        <div class="row align-items-center g-3">
            <div class="col-md-6">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="fw-bold">BanjirWatch</span>
                    <span class="sdg-tag">UN SDG 13 · Climate Action</span>
                </div>
                <p class="text-muted small mb-0">Live Malaysia flood alerts, weather telemetry, news &amp; community relief coordination.</p>
            </div>
            <div class="col-md-6 text-md-end">
                <div class="d-inline-flex flex-wrap gap-3 small">
                    <a href="index.php" class="footer-link">Live Map</a>
                    <a href="reports.php" class="footer-link">Ground Reports</a>
                    <a href="about.php" class="footer-link">SDG 13</a>
                    <?php if (is_admin()): ?>
                        <a href="admin.php" class="footer-link">Admin</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</footer>
<?php endif; ?>

<!-- Reusable Delete Confirmation Modal (Criteria A(d)(v)) -->
<div class="modal fade" id="confirmDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-body p-4 text-center">
                <div class="delete-icon-circle mx-auto mb-3">
                    <i class="bi bi-trash3"></i>
                </div>
                <h5 class="fw-bold mb-2">Confirm Deletion</h5>
                <p class="text-muted small mb-4" id="confirmDeleteMessage">Are you sure you want to delete this record? This cannot be undone.</p>
                <div class="d-flex gap-2 justify-content-center">
                    <button type="button" class="btn btn-light px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger px-3" id="confirmDeleteBtn">Delete</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- API Key Shortcut Modal (Press Ctrl+Shift+K anywhere or click the key icon) -->
<div class="modal fade" id="apiKeysModal" tabindex="-1" aria-labelledby="apiKeysModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:14px;">
            <div class="modal-header border-bottom py-3 px-4">
                <div class="d-flex align-items-center gap-2">
                    <span class="loc-perm-icon"><i class="bi bi-key-fill"></i></span>
                    <div>
                        <h6 class="modal-title fw-bold mb-0" id="apiKeysModalTitle">Insert Your Own API Keys</h6>
                        <div class="text-muted" style="font-size:11.5px;">Saved locally into gitignored <code>config.local.php</code> · Shortcut: <kbd>Ctrl</kbd>+<kbd>Shift</kbd>+<kbd>K</kbd></div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="apiKeysForm" autocomplete="off">
                <div class="modal-body px-4 py-3">
                    <div class="mb-3">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <label for="apiKeyDeepseekInput" class="form-label small fw-bold mb-0">DeepSeek API Key <span class="text-danger">*</span></label>
                            <span class="small mono text-muted" id="apiKeyDeepseekStatus">Checking...</span>
                        </div>
                        <input type="password" id="apiKeyDeepseekInput" class="form-control form-control-sm mono"
                               placeholder="Paste new sk-... key (leave blank to keep current)">
                        <div class="form-text" style="font-size:11px;">
                            Get a key at <a href="https://platform.deepseek.com/api_keys" target="_blank" rel="noopener">platform.deepseek.com/api_keys</a>
                        </div>
                    </div>

                    <div class="mb-2">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <label for="apiKeyGeminiInput" class="form-label small fw-bold mb-0">Gemini Search API Key <span class="text-muted fw-normal">(Optional)</span></label>
                            <span class="small mono text-muted" id="apiKeyGeminiStatus">Checking...</span>
                        </div>
                        <input type="password" id="apiKeyGeminiInput" class="form-control form-control-sm mono"
                               placeholder="Paste optional AIza... key for native Google Search Grounding">
                        <div class="form-text" style="font-size:11px;">
                            Free key at <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">aistudio.google.com/apikey</a> (keyless fallback web search works even if left blank).
                        </div>
                    </div>

                    <div id="apiKeysFeedback" class="small mt-2" hidden></div>
                </div>
                <div class="modal-footer border-top py-2 px-4 d-flex justify-content-between">
                    <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-civic btn-sm px-3 fw-semibold" id="apiKeysSaveBtn">
                        <i class="bi bi-check2-circle me-1"></i>Save API Keys
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($includeMap)): ?>
<script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js"></script>
<?php endif; ?>
<?php $assetV = static fn(string $p): string => $p . '?v=' . (@filemtime(__DIR__ . '/../' . $p) ?: time()); ?>
<script src="<?= e($assetV('assets/js/validation.js')) ?>"></script>
<script src="<?= e($assetV('assets/js/functions.js')) ?>"></script>
<?php if (!empty($includeMap)): ?>
<script src="<?= e($assetV('assets/js/location.js')) ?>"></script>
<script src="<?= e($assetV('assets/js/dossier.js')) ?>"></script>
<script src="<?= e($assetV('assets/js/map.js')) ?>"></script>
<script src="<?= e($assetV('assets/js/ai_powers.js')) ?>"></script>
<script src="<?= e($assetV('assets/js/ai_fun.js')) ?>"></script>
<?php endif; ?>
<script src="<?= e($assetV('assets/js/ai.js')) ?>"></script>
</body>
</html>
