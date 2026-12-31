<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

$user = current_user();
$userId = (int)$user['id'];
$errors = [];
$account = null;

try {
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT id, full_name, email, role, phone, district, created_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $account = $stmt->fetch();
} catch (Throwable $e) {
    set_flash('danger', 'Unable to load your account profile right now. Please try again.');
    header('Location: index.php');
    exit;
}

if (!$account) {
    header('Location: logout.php');
    exit;
}

$old = [
    'full_name' => (string)$account['full_name'],
    'email'     => (string)$account['email'],
    'phone'     => (string)($account['phone'] ?? ''),
    'district'  => (string)($account['district'] ?? 'Kuantan'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'update_profile';

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors['form'] = 'Your session token expired. Please try again.';
    } elseif ($action === 'delete_account') {
        try {
            if ($account['role'] === 'admin') {
                $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
                if ($adminCount <= 1) {
                    set_flash('danger', 'Cannot delete the only administrator account. Assign another administrator first.');
                    header('Location: profile.php');
                    exit;
                }
            }
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
            }
            session_destroy();
            session_start();
            set_flash('info', 'Your account and associated records have been deleted.');
            header('Location: index.php');
            exit;
        } catch (Throwable $e) {
            $errors['form'] = 'Failed to delete your account right now. Please try again.';
        }
    } else {
        $old['full_name'] = trim((string)($_POST['full_name'] ?? ''));
        $old['email']     = trim((string)($_POST['email'] ?? ''));
        $old['phone']     = trim((string)($_POST['phone'] ?? ''));
        $old['district']  = trim((string)($_POST['district'] ?? ''));
        $newPass          = (string)($_POST['new_password'] ?? '');
        $confirmPass      = (string)($_POST['confirm_password'] ?? '');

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
        if ($newPass !== '' && strlen($newPass) < 6) {
            $errors['new_password'] = 'New password must be at least 6 characters.';
        }
        if ($newPass !== $confirmPass) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            try {
                $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $dup->execute([$old['email'], $userId]);
                if ($dup->fetch()) {
                    $errors['email'] = 'Another account already uses this email address.';
                } else {
                    if ($newPass !== '') {
                        $upd = $pdo->prepare(
                            'UPDATE users SET full_name = ?, email = ?, phone = ?, district = ?, password_hash = ? WHERE id = ?'
                        );
                        $upd->execute([
                            $old['full_name'],
                            $old['email'],
                            $old['phone'] !== '' ? $old['phone'] : null,
                            $old['district'],
                            password_hash($newPass, PASSWORD_DEFAULT),
                            $userId,
                        ]);
                    } else {
                        $upd = $pdo->prepare(
                            'UPDATE users SET full_name = ?, email = ?, phone = ?, district = ? WHERE id = ?'
                        );
                        $upd->execute([
                            $old['full_name'],
                            $old['email'],
                            $old['phone'] !== '' ? $old['phone'] : null,
                            $old['district'],
                            $userId,
                        ]);
                    }
                    login_user([
                        'id'        => $userId,
                        'full_name' => $old['full_name'],
                        'email'     => $old['email'],
                        'role'      => $account['role'],
                        'district'  => $old['district'],
                    ]);
                    set_flash('success', 'Profile updated successfully.');
                    header('Location: profile.php');
                    exit;
                }
            } catch (Throwable $e) {
                $errors['form'] = 'Could not update profile due to a database error. Please try again.';
            }
        }
    }
}

$pageTitle = 'My Profile';
require_once __DIR__ . '/includes/header.php';
?>

<section class="container py-4 py-lg-5">
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <a href="my_activity.php" class="back-link"><i class="bi bi-arrow-left me-1"></i>Back to My Activity</a>
                <span class="badge rounded-pill text-bg-light border">Role: <?= e(ucfirst($account['role'])) ?></span>
            </div>

            <div class="surface-card p-4 p-md-5 mb-4 reveal-up">
                <div class="d-flex align-items-center gap-3 pb-3 mb-4 border-bottom">
                    <span class="avatar-dot avatar-lg"><?= e(utf8_initial($old['full_name'], 'U')) ?></span>
                    <div>
                        <h1 class="h4 fw-bold mb-0"><?= e($old['full_name']) ?></h1>
                        <div class="small text-muted">Member since <?= e(date('d M Y', strtotime((string)$account['created_at']))) ?></div>
                    </div>
                </div>

                <?php if (!empty($errors['form'])): ?>
                    <div class="alert alert-danger py-2 small border-0"><?= e($errors['form']) ?></div>
                <?php endif; ?>

                <form method="POST" action="profile.php" class="needs-validation" data-validate="profile" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="mb-3">
                        <label for="full_name" class="form-label small fw-semibold">Full Name</label>
                        <input type="text" class="form-control <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>"
                               id="full_name" name="full_name" value="<?= e($old['full_name']) ?>"
                               minlength="2" maxlength="100" required>
                        <div class="invalid-feedback"><?= e($errors['full_name'] ?? 'Enter your full name (2–100 chars).') ?></div>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label small fw-semibold">Email Address</label>
                        <input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                               id="email" name="email" value="<?= e($old['email']) ?>" maxlength="150" required>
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
                            <label for="district" class="form-label small fw-semibold">Home District / Town</label>
                            <input type="text" class="form-control <?= isset($errors['district']) ? 'is-invalid' : '' ?>"
                                   id="district" name="district" value="<?= e($old['district']) ?>" maxlength="80" list="profileDistrictList" required>
                            <datalist id="profileDistrictList">
                                <?php foreach (array_keys(MONITORED_DISTRICTS) as $d): ?>
                                    <option value="<?= e($d) ?>">
                                <?php endforeach; ?>
                            </datalist>
                            <div class="invalid-feedback"><?= e($errors['district'] ?? 'Enter your district or town.') ?></div>
                        </div>
                    </div>

                    <hr class="my-4">
                    <div class="small fw-semibold text-muted mb-2">Change Password <span class="fw-normal">(leave blank to keep current password)</span></div>
                    <div class="row g-3 mb-4">
                        <div class="col-sm-6">
                            <label for="new_password" class="form-label small fw-semibold">New Password</label>
                            <input type="password" class="form-control <?= isset($errors['new_password']) ? 'is-invalid' : '' ?>"
                                   id="new_password" name="new_password" minlength="6" placeholder="Min 6 characters">
                            <div class="invalid-feedback"><?= e($errors['new_password'] ?? 'Min 6 characters.') ?></div>
                        </div>
                        <div class="col-sm-6">
                            <label for="confirm_password" class="form-label small fw-semibold">Confirm New Password</label>
                            <input type="password" class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                                   id="confirm_password" name="confirm_password" minlength="6" placeholder="Re-enter password">
                            <div class="invalid-feedback"><?= e($errors['confirm_password'] ?? 'Passwords must match.') ?></div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="my_activity.php" class="btn btn-light border px-4">Cancel</a>
                        <button type="submit" class="btn btn-civic px-4 fw-semibold">Save Profile</button>
                    </div>
                </form>
            </div>

            <div class="surface-card p-4 border-danger-subtle">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <h2 class="h6 fw-bold text-danger mb-1">Delete Account</h2>
                        <p class="small text-muted mb-0">Permanently remove your BanjirWatch account, flood reports, and relief requests.</p>
                    </div>
                    <form method="POST" action="profile.php" data-confirm-delete="Permanently delete your account and all your submitted reports and relief requests?">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete_account">
                        <button type="submit" class="btn btn-sm btn-outline-danger px-3">
                            <i class="bi bi-trash3 me-1"></i>Delete Account
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
