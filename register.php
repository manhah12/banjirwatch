<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$errors = [];
$old = [
    'full_name' => '',
    'email'     => '',
    'phone'     => '',
    'district'  => 'Kuantan',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['full_name'] = trim((string)($_POST['full_name'] ?? ''));
    $old['email']     = trim((string)($_POST['email'] ?? ''));
    $old['phone']     = trim((string)($_POST['phone'] ?? ''));
    $old['district']  = trim((string)($_POST['district'] ?? 'Kuantan'));
    $password         = (string)($_POST['password'] ?? '');
    $confirm          = (string)($_POST['confirm_password'] ?? '');
    $csrf             = $_POST['csrf_token'] ?? '';

    if (!verify_csrf($csrf)) {
        $errors['form'] = 'Your session token expired. Please try again.';
    }
    if (mb_strlen($old['full_name']) < 2 || mb_strlen($old['full_name']) > 100) {
        $errors['full_name'] = 'Name must be between 2 and 100 characters.';
    }
    if ($old['email'] === '' || mb_strlen($old['email']) > 150 || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address (max 150 chars).';
    }
    if ($old['phone'] !== '' && !is_valid_phone($old['phone'])) {
        $errors['phone'] = 'Phone format is invalid (7–15 digits, e.g. 013-8845120).';
    }
    if ($old['district'] === '' || mb_strlen($old['district']) > 80) {
        $errors['district'] = 'Enter your district or town.';
    }
    if (strlen($password) < 6) {
        $errors['password'] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        try {
            $pdo = get_db();
            $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $dup->execute([$old['email']]);
            if ($dup->fetch()) {
                $errors['email'] = 'An account with this email already exists.';
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO users (full_name, email, password_hash, role, phone, district) VALUES (?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $old['full_name'],
                    $old['email'],
                    password_hash($password, PASSWORD_DEFAULT),
                    'user',
                    $old['phone'] !== '' ? $old['phone'] : null,
                    $old['district'],
                ]);
                login_user([
                    'id'        => (int)$pdo->lastInsertId(),
                    'full_name' => $old['full_name'],
                    'email'     => $old['email'],
                    'role'      => 'user',
                    'district'  => $old['district'],
                ]);
                set_flash('success', 'Account created! You can now submit flood reports or request aid.');
                header('Location: index.php');
                exit;
            }
        } catch (Throwable $e) {
            $errors['form'] = 'Registration failed due to a database error. Please try again.';
        }
    }
}

$pageTitle = 'Create Account';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="surface-card p-4 p-md-5 reveal-up">
                <h1 class="h3 fw-bold mb-1">Join BanjirWatch</h1>
                <p class="text-muted small mb-4">Help keep your neighbourhood informed during monsoon season.</p>

                <?php if (!empty($errors['form'])): ?>
                    <div class="alert alert-danger py-2 small border-0"><?= e($errors['form']) ?></div>
                <?php endif; ?>

                <form method="POST" action="register.php" class="needs-validation" data-validate="register" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="mb-3">
                        <label for="full_name" class="form-label small fw-semibold">Full Name</label>
                        <input type="text" class="form-control <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>"
                               id="full_name" name="full_name" value="<?= e($old['full_name']) ?>"
                               minlength="2" maxlength="100" placeholder="e.g. Aisyah Rahman" required>
                        <div class="invalid-feedback"><?= e($errors['full_name'] ?? 'Enter your full name.') ?></div>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label small fw-semibold">Email Address</label>
                        <input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                               id="email" name="email" value="<?= e($old['email']) ?>" maxlength="150" placeholder="you@example.com" required>
                        <div class="invalid-feedback"><?= e($errors['email'] ?? 'Enter a valid email address.') ?></div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label for="phone" class="form-label small fw-semibold">Phone <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text" class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>"
                                   id="phone" name="phone" value="<?= e($old['phone']) ?>" maxlength="20" placeholder="013-8845120">
                            <div class="invalid-feedback"><?= e($errors['phone'] ?? 'Invalid phone format.') ?></div>
                        </div>
                        <div class="col-sm-6">
                            <label for="district" class="form-label small fw-semibold">Your District / Town</label>
                            <input type="text" class="form-control <?= isset($errors['district']) ? 'is-invalid' : '' ?>"
                                   id="district" name="district" value="<?= e($old['district']) ?>"
                                   maxlength="80" list="districtList" placeholder="e.g. Kuantan" required>
                            <datalist id="districtList">
                                <?php foreach (array_keys(MONITORED_DISTRICTS) as $d): ?>
                                    <option value="<?= e($d) ?>">
                                <?php endforeach; ?>
                            </datalist>
                            <div class="invalid-feedback"><?= e($errors['district'] ?? 'Enter your town.') ?></div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-sm-6">
                            <label for="password" class="form-label small fw-semibold">Password</label>
                            <input type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                                   id="password" name="password" minlength="6" placeholder="Min 6 chars" required>
                            <div class="invalid-feedback"><?= e($errors['password'] ?? 'Min 6 characters.') ?></div>
                        </div>
                        <div class="col-sm-6">
                            <label for="confirm_password" class="form-label small fw-semibold">Confirm Password</label>
                            <input type="password" class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                                   id="confirm_password" name="confirm_password" minlength="6" placeholder="Re-enter" required>
                            <div class="invalid-feedback"><?= e($errors['confirm_password'] ?? 'Passwords must match.') ?></div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-civic w-100 py-2 fw-semibold">Create Account</button>
                </form>

                <p class="text-center text-muted small mt-4 mb-0">
                    Already registered? <a href="login.php" class="fw-semibold text-civic">Sign in</a>
                </p>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
