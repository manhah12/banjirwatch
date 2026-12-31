<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$errors = [];
$email = '';
$rawNext = $_GET['next'] ?? $_POST['next'] ?? 'index.php';
$next = is_string($rawNext) ? $rawNext : 'index.php';
if (!preg_match('/^[a-zA-Z0-9_\-\/\.\?\=&%#]+$/', $next) || str_starts_with($next, '//')) {
    $next = 'index.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $csrf = $_POST['csrf_token'] ?? '';

    if (!verify_csrf($csrf)) {
        $errors['form'] = 'Your session token expired. Please try again.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($password === '') {
        $errors['password'] = 'Enter your password.';
    }

    if (empty($errors)) {
        try {
            $pdo = get_db();
            $stmt = $pdo->prepare('SELECT id, full_name, email, password_hash, role, district FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                login_user($user);
                set_flash('success', 'Welcome back, ' . $user['full_name'] . '.');
                $dest = ($user['role'] === 'admin' && $next === 'index.php') ? 'admin.php' : $next;
                header('Location: ' . $dest);
                exit;
            } else {
                $errors['form'] = 'Invalid email or password.';
            }
        } catch (Throwable $e) {
            $errors['form'] = 'Unable to sign in right now due to a database error. Please try again.';
        }
    }
}

$pageTitle = 'Sign In';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="surface-card p-4 p-md-5 reveal-up">
                <h1 class="h3 fw-bold mb-1">Sign in to BanjirWatch</h1>
                <p class="text-muted small mb-4">Report flood conditions or request community relief aid.</p>

                <?php if (!empty($errors['form'])): ?>
                    <div class="alert alert-danger py-2 small border-0"><?= e($errors['form']) ?></div>
                <?php endif; ?>

                <form method="POST" action="login.php" class="needs-validation" data-validate="login" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="next" value="<?= e($next) ?>">

                    <div class="mb-3">
                        <label for="email" class="form-label small fw-semibold">Email address</label>
                        <input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                               id="email" name="email" value="<?= e($email) ?>" placeholder="you@banjirwatch.my" required>
                        <div class="invalid-feedback"><?= e($errors['email'] ?? 'Enter a valid email address.') ?></div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label small fw-semibold">Password</label>
                        <input type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                               id="password" name="password" placeholder="Enter password" required>
                        <div class="invalid-feedback"><?= e($errors['password'] ?? 'Enter your password.') ?></div>
                    </div>

                    <button type="submit" class="btn btn-civic w-100 py-2 fw-semibold">Sign In</button>
                </form>

                <div class="demo-box mt-4 p-3 rounded-3">
                    <div class="small fw-semibold mb-2 text-muted">Demo Accounts (click to fill)</div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary demo-fill-btn"
                                data-email="admin@banjirwatch.my" data-pass="password">
                            <i class="bi bi-shield-lock me-1"></i>Admin Coordinator
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary demo-fill-btn"
                                data-email="aisyah@banjirwatch.my" data-pass="password">
                            <i class="bi bi-person me-1"></i>Member (Aisyah)
                        </button>
                    </div>
                </div>

                <p class="text-center text-muted small mt-4 mb-0">
                    New volunteer or resident? <a href="register.php" class="fw-semibold text-civic">Create an account</a>
                </p>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
