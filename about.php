<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'SDG 13 Mission';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-5">
    <div class="row align-items-center g-4 g-lg-5 mb-5">
        <div class="col-lg-6 reveal-up">
            <span class="eyebrow-pill mb-3">UN SDG 13 · Climate Action &amp; SDG 11</span>
            <h1 class="h2 fw-bold mb-3">Faster, clearer flood warnings for Malaysian communities</h1>
            <p class="text-secondary lh-lg mb-3">
                During Northeast Monsoon floods in Pahang, Terengganu, and Kelantan, residents rely on forwarded WhatsApp messages and paper shelter records — causing unverified rumours, stranded drivers, and delayed aid dispatch.
            </p>
            <p class="text-secondary lh-lg mb-0">
                <strong>BanjirWatch</strong> unifies official MetMalaysia warnings, live rainfall &amp; river discharge forecasts, real-time banjir news, and verified community ground reports in one platform.
            </p>
        </div>
        <div class="col-lg-6 reveal-up" style="--delay: 0.1s;">
            <div class="detail-photo-wrap">
                <img src="https://images.unsplash.com/photo-1664848191103-84147f4e3f88?auto=format&fit=crop&w=1200&q=80"
                     alt="Monsoon rising river water" class="detail-photo">
            </div>
        </div>
    </div>

    <div class="row g-4 mb-5">
        <div class="col-md-4 reveal-up">
            <div class="surface-card p-4 h-100">
                <div class="step-num mb-2">SDG 13.1</div>
                <h2 class="h5 fw-bold mb-2">Climate Resilience</h2>
                <p class="small text-muted mb-0">Combines real-time MetMalaysia alerts and GloFAS river discharge forecasts to strengthen early warning capacity.</p>
            </div>
        </div>
        <div class="col-md-4 reveal-up" style="--delay: 0.08s;">
            <div class="surface-card p-4 h-100">
                <div class="step-num mb-2">Target Users</div>
                <h2 class="h5 fw-bold mb-2">Residents &amp; NGOs</h2>
                <p class="small text-muted mb-0">Built for East Coast households, university commuters, volunteer boat teams, and PPS relief coordinators.</p>
            </div>
        </div>
        <div class="col-md-4 reveal-up" style="--delay: 0.16s;">
            <div class="surface-card p-4 h-100">
                <div class="step-num mb-2">Smart Search</div>
                <h2 class="h5 fw-bold mb-2">Instant Area Briefing</h2>
                <p class="small text-muted mb-0">Type naturally about any Malaysian town to pull live rain, river discharge, warnings, news, and ground reports on one screen.</p>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
