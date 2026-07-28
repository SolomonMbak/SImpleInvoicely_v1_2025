<?php
// public/account.php
require_once __DIR__ . '/../app/Core/bootstrap.php';
require_login();

$pdo  = db();
$user = current_user();

$activeNav = 'account';

// Fetch currencies for dropdown
$curStmt = $pdo->query(
    'SELECT code, name, symbol
     FROM currencies
     WHERE is_active = 1
     ORDER BY name'
);
$currencies = $curStmt->fetchAll();

$errors  = [];
$success = get_flash('account_success');

// Initial form values from current user
$name       = $user['name'] ?? '';
$business   = $user['business_name'] ?? '';
$phone      = $user['phone'] ?? '';
$country    = $user['country'] ?? '';
$address    = $user['address'] ?? '';
$defaultCur = $user['default_currency_code'] ?? 'USD';
$logoPath   = $user['logo_path'] ?? null;

// Handle POST
if (is_post()) {
    if (!csrf_verify()) {
        $errors[] = 'Security check failed. Please try again.';
    } else {
        $name       = trim($_POST['name'] ?? '');
        $business   = trim($_POST['business_name'] ?? '');
        $phone      = trim($_POST['phone'] ?? '');
        $country    = trim($_POST['country'] ?? '');
        $address    = trim($_POST['address'] ?? '');
        $defaultCur = strtoupper(trim($_POST['default_currency_code'] ?? ''));
        $removeLogo = isset($_POST['remove_logo']) && $_POST['remove_logo'] === '1';

        if ($name === '') {
            $errors[] = 'Your full name is required.';
        }

        if ($defaultCur === '') {
            $errors[] = 'Default currency is required.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT code FROM currencies WHERE code = ? AND is_active = 1 LIMIT 1'
            );
            $stmt->execute([$defaultCur]);
            if (!$stmt->fetch()) {
                $errors[] = 'Invalid default currency selected.';
            }
        }

        // Handle logo upload
        $newLogoPath = $logoPath;

        if (!empty($_FILES['logo']['name']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['logo'];

            if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $errors[] = 'There was an error uploading your logo.';
            } else {
                // Validate size (max 2MB)
                if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
                    $errors[] = 'Logo file is too large. Maximum size is 2MB.';
                }

                // Validate extension + mime
                $allowedExt = ['jpg', 'jpeg', 'png'];
                $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
                if (!in_array($ext, $allowedExt, true)) {
                    $errors[] = 'Logo must be a JPG or PNG image.';
                }

                if (empty($errors)) {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime  = $finfo->file($file['tmp_name']);
                    $allowedMime = ['image/jpeg', 'image/png'];
                    if (!in_array($mime, $allowedMime, true)) {
                        $errors[] = 'Invalid logo file type.';
                    }
                }

                if (empty($errors)) {
                    $uploadDirFs = __DIR__ . '/uploads/logos';
                    if (!is_dir($uploadDirFs)) {
                        mkdir($uploadDirFs, 0755, true);
                    }

                    $safeName = 'user-' . (int)$user['id'] . '-logo-' . bin2hex(random_bytes(8)) . '.' . $ext;
                    $destFs   = $uploadDirFs . '/' . $safeName;
                    $destRel  = 'uploads/logos/' . $safeName;

                    if (!move_uploaded_file($file['tmp_name'], $destFs)) {
                        $errors[] = 'Could not save uploaded logo. Please try again.';
                    } else {
                        // Delete old logo file if it exists and is under uploads/logos
                        if ($logoPath && strpos($logoPath, 'uploads/logos/') === 0) {
                            $oldFs = __DIR__ . '/' . $logoPath;
                            if (is_file($oldFs)) {
                                @unlink($oldFs);
                            }
                        }
                        $newLogoPath = $destRel;
                    }
                }
            }
        } elseif ($removeLogo && $logoPath) {
            // Remove existing logo if requested
            if (strpos($logoPath, 'uploads/logos/') === 0) {
                $oldFs = __DIR__ . '/' . $logoPath;
                if (is_file($oldFs)) {
                    @unlink($oldFs);
                }
            }
            $newLogoPath = null;
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare(
                'UPDATE users
                 SET name = :name,
                     business_name = :business_name,
                     phone = :phone,
                     country = :country,
                     address = :address,
                     default_currency_code = :default_currency_code,
                     logo_path = :logo_path,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $stmt->execute([
                ':name'                  => $name,
                ':business_name'         => $business !== '' ? $business : null,
                ':phone'                 => $phone !== '' ? $phone : null,
                ':country'               => $country !== '' ? $country : null,
                ':address'               => $address !== '' ? $address : null,
                ':default_currency_code' => $defaultCur,
                ':logo_path'             => $newLogoPath,
                ':id'                    => $user['id'],
            ]);

            set_flash('account_success', 'Account details updated successfully.');
            unset($GLOBALS['current_user']);
            redirect('account.php');
        }
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Account settings – <?= e(APP_NAME ?? 'SimpleInvoicely') ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css">
  </head>

  <body class="bg-light d-flex flex-column min-vh-100">
    <?php
      require_once BASE_PATH . '/partials/navbar.php';
      render_navbar($activeNav);
    ?>

    <main class="flex-shrink-0">
      <div class="container py-4">
        <div class="row justify-content-center">
          <div class="col-lg-8 col-xl-7">
            <div class="card shadow-sm">
              <div class="card-body">
                <h1 class="h4 mb-3">Account settings</h1>
                <p class="text-muted small mb-4">
                  Update your personal details, business information, and default currency.
                </p>

                <?php if ($success): ?>
                  <div class="alert alert-success"><?= e($success) ?></div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                  <div class="alert alert-danger">
                    <ul class="mb-0">
                      <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                      <?php endforeach; ?>
                    </ul>
                  </div>
                <?php endif; ?>

                <form method="post" enctype="multipart/form-data" novalidate>
                  <?= csrf_input() ?>

                  <h2 class="h6 mb-3">Profile</h2>
                  <div class="mb-3">
                    <label for="name" class="form-label">Full name</label>
                    <input
                      type="text"
                      class="form-control"
                      id="name"
                      name="name"
                      required
                      value="<?= e($name) ?>"
                    >
                  </div>

                  <div class="mb-3">
                    <label class="form-label">Email (login)</label>
                    <input
                      type="email"
                      class="form-control"
                      value="<?= e($user['email'] ?? '') ?>"
                      disabled
                    >
                    <div class="form-text">
                      Email changes are not yet supported from this page.
                    </div>
                  </div>

                  <hr class="my-4">

                  <h2 class="h6 mb-3">Business details</h2>

                  <div class="mb-3">
                    <label for="business_name" class="form-label">Business / brand name</label>
                    <input
                      type="text"
                      class="form-control"
                      id="business_name"
                      name="business_name"
                      value="<?= e($business) ?>"
                      placeholder="e.g. Your Company Ltd"
                    >
                  </div>

                  <div class="mb-3">
                    <label for="phone" class="form-label">Phone</label>
                    <input
                      type="text"
                      class="form-control"
                      id="phone"
                      name="phone"
                      value="<?= e($phone) ?>"
                    >
                  </div>

                  <div class="mb-3">
                    <label for="country" class="form-label">Country</label>
                    <input
                      type="text"
                      class="form-control"
                      id="country"
                      name="country"
                      value="<?= e($country) ?>"
                      placeholder="e.g. Nigeria"
                    >
                  </div>

                  <div class="mb-3">
                    <label for="address" class="form-label">Business address</label>
                    <textarea
                      class="form-control"
                      id="address"
                      name="address"
                      rows="3"
                    ><?= e($address) ?></textarea>
                  </div>

                  <div class="mb-3">
                    <label for="default_currency_code" class="form-label">Default currency</label>
                    <select
                      id="default_currency_code"
                      name="default_currency_code"
                      class="form-select choices-currency"
                      required
                    >
                      <?php foreach ($currencies as $cur): ?>
                        <?php
                          $code  = $cur['code'];
                          $label = $cur['name'] . ' (' . $cur['symbol'] . ' - ' . $code . ')';
                        ?>
                        <option value="<?= e($code) ?>" <?= $defaultCur === $code ? 'selected' : '' ?>>
                          <?= e($label) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                    <div class="form-text">
                      New invoices will default to this currency (you can still change per invoice).
                    </div>
                  </div>

                  <hr class="my-4">

                  <h2 class="h6 mb-3">Logo</h2>

                  <?php if ($logoPath): ?>
                    <div class="mb-3">
                      <div class="mb-2">
                        <img
                          src="<?= e(BASE_URL . '/' . $logoPath) ?>"
                          alt="Current logo"
                          style="max-height: 80px; max-width: 100%; object-fit: contain; border: 1px solid #ddd; padding: 4px; background: #fff;"
                        >
                      </div>
                      <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" value="1" id="remove_logo" name="remove_logo">
                        <label class="form-check-label small" for="remove_logo">
                          Remove current logo
                        </label>
                      </div>
                    </div>
                  <?php endif; ?>

                  <div class="mb-3">
                    <label for="logo" class="form-label">Upload new logo</label>
                    <input
                      class="form-control"
                      type="file"
                      id="logo"
                      name="logo"
                      accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                    >
                    <div class="form-text">
                      JPG or PNG, max 2MB. This logo will appear on your invoices and receipts.
                    </div>
                  </div>

                  <div class="mt-4">
                    <button type="submit" class="btn btn-primary">
                      Save changes
                    </button>
                    <a href="<?= e(BASE_URL) ?>/dashboard.php" class="btn btn-link">
                      Cancel
                    </a>
                  </div>
                </form>
              </div>
            </div>

            <?php if (!empty($user['referral_source'])): ?>
              <p class="small text-muted mt-3">
                Referral: <?= e($user['referral_source']) ?>
              </p>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </main>

    <?php
      require_once BASE_PATH . '/partials/footer.php';
      render_footer();
    ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.choices-currency').forEach(function (el) {
          new Choices(el, {
            searchEnabled: true,
            shouldSort: false,
            itemSelectText: '',
            searchPlaceholderValue: 'Search currencies…'
          });
        });
      });
    </script>
  </body>
</html>
