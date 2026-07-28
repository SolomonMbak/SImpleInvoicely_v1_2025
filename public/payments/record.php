<?php
declare(strict_types=1);

// public/payments/record.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_login();

require_once BASE_PATH . '/partials/navbar.php';
require_once BASE_PATH . '/partials/footer.php';

$pdo  = db();
$user = current_user();

$activeNav = 'invoices';

// Require active company
$activeCompanyId = $_SESSION['active_company_id'] ?? null;
if (!$activeCompanyId) {
    set_flash('company_error', 'Please choose a company first.');
    redirect('companies/index.php');
}

$errors = [];

// Accept either token or legacy id
$token = isset($_GET['t']) ? trim((string)$_GET['t']) : '';
$id    = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($token === '' && $id <= 0) {
    set_flash('invoice_error', 'Invoice not found.');
    redirect('invoices/index.php');
}

/* ---------- Load invoice (must belong to user + active company) ---------- */
if ($token !== '') {
    $invStmt = $pdo->prepare(
        'SELECT i.id, i.invoice_number, i.base_total, i.amount_paid, i.status, i.public_token, i.base_currency_code,
                c.name AS client_name
         FROM invoices i
         LEFT JOIN clients c ON c.id = i.client_id
         WHERE i.user_id = :uid
           AND i.company_id = :cid
           AND i.public_token = :t
         LIMIT 1'
    );
    $invStmt->execute([
        ':uid' => (int)$user['id'],
        ':cid' => (int)$activeCompanyId,
        ':t'   => $token,
    ]);
} else {
    $invStmt = $pdo->prepare(
        'SELECT i.id, i.invoice_number, i.base_total, i.amount_paid, i.status, i.public_token, i.base_currency_code,
                c.name AS client_name
         FROM invoices i
         LEFT JOIN clients c ON c.id = i.client_id
         WHERE i.user_id = :uid
           AND i.company_id = :cid
           AND i.id = :id
         LIMIT 1'
    );
    $invStmt->execute([
        ':uid' => (int)$user['id'],
        ':cid' => (int)$activeCompanyId,
        ':id'  => (int)$id,
    ]);
}

$inv = $invStmt->fetch();
if (!$inv) {
    set_flash('invoice_error', 'Invoice not found.');
    redirect('invoices/index.php');
}

/* ---------- Ensure invoice has a public token (so we always use ?t=...) ---------- */
$invoiceId  = (int)$inv['id'];
$invoiceTok = trim((string)($inv['public_token'] ?? ''));

if ($invoiceTok === '') {
    $invoiceTok = bin2hex(random_bytes(32));
    $updTok = $pdo->prepare(
        'UPDATE invoices
         SET public_token = :t, updated_at = NOW()
         WHERE id = :id AND user_id = :uid AND company_id = :cid
         LIMIT 1'
    );
    $updTok->execute([
        ':t'   => $invoiceTok,
        ':id'  => $invoiceId,
        ':uid' => (int)$user['id'],
        ':cid' => (int)$activeCompanyId,
    ]);
}

$viewUrlRel = 'invoices/view.php?t=' . urlencode($invoiceTok);
$viewUrlAbs = rtrim((string)BASE_URL, '/') . '/' . $viewUrlRel;

/* ---------- Money helpers ---------- */
function fmt2(float $n): string { return number_format($n, 2); }

/* ---------- Compute totals for display ---------- */
$currencyCode = strtoupper(trim((string)($inv['base_currency_code'] ?? 'USD')));
if ($currencyCode === '') $currencyCode = 'USD';

$baseTotal = (float)($inv['base_total'] ?? 0);

// Source-of-truth for paid (payments sum)
$alreadyPaid = 0.0;
try {
    $sumStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) AS s
         FROM payments
         WHERE invoice_id = :iid AND user_id = :uid AND company_id = :cid'
    );
    $sumStmt->execute([
        ':iid' => (int)$invoiceId,
        ':uid' => (int)$user['id'],
        ':cid' => (int)$activeCompanyId,
    ]);
    $alreadyPaid = (float)($sumStmt->fetch()['s'] ?? 0);
} catch (Throwable $e) {
    // fallback (display only)
    $alreadyPaid = (float)($inv['amount_paid'] ?? 0);
}

$outstanding = $baseTotal - $alreadyPaid;
if ($outstanding < 0) $outstanding = 0.0;

/* ---------- Form defaults ---------- */
$amount      = $_POST['amount'] ?? '';
$paymentDate = $_POST['payment_date'] ?? date('Y-m-d');
$method      = $_POST['method'] ?? 'cash';
$reference   = $_POST['reference'] ?? '';
$notes       = $_POST['notes'] ?? '';

if (is_post()) {
    if (!csrf_verify()) {
        $errors[] = 'Security check failed. Please try again.';
    }

    $amountVal = (float)str_replace(',', '', (string)$amount);
    if ($amountVal <= 0) {
        $errors[] = 'Payment amount must be greater than 0.';
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$paymentDate)) {
        $errors[] = 'Please provide a valid payment date.';
    }

    $method    = trim((string)$method);
    $reference = trim((string)$reference);
    $notes     = trim((string)$notes);

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Lock invoice row (prevents race on overpayment)
            $lockInv = $pdo->prepare(
                'SELECT id, base_total
                 FROM invoices
                 WHERE id = :id AND user_id = :uid AND company_id = :cid
                 FOR UPDATE'
            );
            $lockInv->execute([
                ':id'  => (int)$invoiceId,
                ':uid' => (int)$user['id'],
                ':cid' => (int)$activeCompanyId,
            ]);
            $locked = $lockInv->fetch();
            if (!$locked) {
                throw new RuntimeException('Invoice not found for payment lock.');
            }

            $lockedTotal = (float)($locked['base_total'] ?? 0);

            // Recompute paid inside transaction (source of truth)
            $sumStmt2 = $pdo->prepare(
                'SELECT COALESCE(SUM(amount),0) AS s
                 FROM payments
                 WHERE invoice_id = :iid AND user_id = :uid AND company_id = :cid'
            );
            $sumStmt2->execute([
                ':iid' => (int)$invoiceId,
                ':uid' => (int)$user['id'],
                ':cid' => (int)$activeCompanyId,
            ]);
            $paidBefore = (float)($sumStmt2->fetch()['s'] ?? 0);

            $txnOutstanding = $lockedTotal - $paidBefore;
            if ($txnOutstanding < 0) $txnOutstanding = 0.0;

            if ($amountVal > ($txnOutstanding + 0.0001)) {
                throw new RuntimeException('Payment exceeds the outstanding balance.');
            }

            // Insert payment
            $payStmt = $pdo->prepare(
                'INSERT INTO payments
                 (user_id, company_id, invoice_id, amount, currency_code, payment_date, method, reference, notes, created_at, updated_at)
                 VALUES
                 (:user_id, :company_id, :invoice_id, :amount, :currency_code, :payment_date, :method, :reference, :notes, NOW(), NOW())'
            );
            $payStmt->execute([
                ':user_id'       => (int)$user['id'],
                ':company_id'    => (int)$activeCompanyId,
                ':invoice_id'    => (int)$invoiceId,
                ':amount'        => $amountVal,
                ':currency_code' => $currencyCode,
                ':payment_date'  => $paymentDate,
                ':method'        => $method !== '' ? $method : null,
                ':reference'     => $reference !== '' ? $reference : null,
                ':notes'         => $notes !== '' ? $notes : null,
            ]);

            $paymentId = (int)$pdo->lastInsertId();

            // Recompute paid after insert
            $sumStmt3 = $pdo->prepare(
                'SELECT COALESCE(SUM(amount),0) AS s
                 FROM payments
                 WHERE invoice_id = :iid AND user_id = :uid AND company_id = :cid'
            );
            $sumStmt3->execute([
                ':iid' => (int)$invoiceId,
                ':uid' => (int)$user['id'],
                ':cid' => (int)$activeCompanyId,
            ]);
            $newPaid = (float)($sumStmt3->fetch()['s'] ?? 0);

            // Determine invoice status
            $newStatus = 'sent';
            if ($newPaid >= ($lockedTotal - 0.0001)) {
                $newStatus = 'paid';
            } elseif ($newPaid > 0) {
                $newStatus = 'partial';
            }

            // Update invoice amount_paid + status
            $updStmt = $pdo->prepare(
                'UPDATE invoices
                 SET amount_paid = :paid,
                     status = :status,
                     updated_at = NOW()
                 WHERE id = :id AND user_id = :uid AND company_id = :cid
                 LIMIT 1'
            );
            $updStmt->execute([
                ':paid'   => $newPaid,
                ':status' => $newStatus,
                ':id'     => (int)$invoiceId,
                ':uid'    => (int)$user['id'],
                ':cid'    => (int)$activeCompanyId,
            ]);

            /* ---------- AUTO-CREATE RECEIPT (one receipt per payment) ---------- */
            // Idempotent safety: if a receipt already exists for this payment_id, do nothing
            $rx = $pdo->prepare(
                'SELECT id
                 FROM receipts
                 WHERE payment_id = :pid AND user_id = :uid
                 LIMIT 1'
            );
            $rx->execute([
                ':pid' => (int)$paymentId,
                ':uid' => (int)$user['id'],
            ]);
            $existingReceipt = $rx->fetch();

            if (!$existingReceipt) {
                // Lock company row for receipt numbering
                $co = $pdo->prepare(
                    'SELECT next_receipt_number
                     FROM companies
                     WHERE id = :cid AND user_id = :uid
                     FOR UPDATE'
                );
                $co->execute([
                    ':cid' => (int)$activeCompanyId,
                    ':uid' => (int)$user['id'],
                ]);
                $coRow = $co->fetch();
                if (!$coRow) {
                    throw new RuntimeException('Company not found for receipt numbering.');
                }

                $nextReceipt = (int)($coRow['next_receipt_number'] ?? 1);

                // Receipt number format: RCT-<companyId>-00001
                $receiptNumber = sprintf('RCT-%d-%05d', (int)$activeCompanyId, $nextReceipt);

                // Increment company counter
                $coUpd = $pdo->prepare(
                    'UPDATE companies
                     SET next_receipt_number = :n, updated_at = NOW()
                     WHERE id = :cid AND user_id = :uid
                     LIMIT 1'
                );
                $coUpd->execute([
                    ':n'   => $nextReceipt + 1,
                    ':cid' => (int)$activeCompanyId,
                    ':uid' => (int)$user['id'],
                ]);

                $receiptToken = bin2hex(random_bytes(32));

                // Store receipt_date using payment_date (00:00:00)
                $receiptDateTime = $paymentDate . ' 00:00:00';

                $rIns = $pdo->prepare(
                    'INSERT INTO receipts
                     (user_id, company_id, invoice_id, payment_id, receipt_number, receipt_date, public_token, created_at, updated_at, notes)
                     VALUES
                     (:uid, :cid, :iid, :pid, :rno, :rdate, :tok, NOW(), NOW(), :notes)'
                );
                $rIns->execute([
                    ':uid'   => (int)$user['id'],
                    ':cid'   => (int)$activeCompanyId,
                    ':iid'   => (int)$invoiceId,
                    ':pid'   => (int)$paymentId,
                    ':rno'   => $receiptNumber,
                    ':rdate' => $receiptDateTime,
                    ':tok'   => $receiptToken,
                    ':notes' => ($notes !== '' ? $notes : null),
                ]);
            }

            $pdo->commit();

            set_flash('invoice_success', 'Payment recorded successfully (receipt generated).');
            redirect($viewUrlRel);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();

            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'exceeds the outstanding')) {
                $errors[] = 'Payment exceeds the outstanding balance.';
            } else {
                $errors[] = 'Could not record payment. Please try again.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Record payment – <?= e((string)$inv['invoice_number']) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
  </head>
  <body class="bg-light d-flex flex-column min-vh-100">
    <?php render_navbar($activeNav); ?>

    <main class="flex-grow-1">
      <div class="container py-4" style="max-width: 900px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <div>
            <h1 class="h5 mb-1">Record payment</h1>
            <div class="text-muted small">
              Invoice: <strong><?= e((string)$inv['invoice_number']) ?></strong>
              <?php if (!empty($inv['client_name'])): ?>
                • Client: <?= e((string)$inv['client_name']) ?>
              <?php endif; ?>
            </div>
          </div>
          <a class="btn btn-outline-secondary btn-sm" href="<?= e($viewUrlAbs) ?>">
            <i class="bi bi-arrow-left"></i> Back to invoice
          </a>
        </div>

        <!-- Balance summary -->
        <div class="card shadow-sm mb-3">
          <div class="card-body py-3">
            <div class="row g-2 small">
              <div class="col-md-4">
                <div class="text-muted">Invoice total</div>
                <div class="fw-semibold"><?= e($currencyCode) ?> <?= fmt2($baseTotal) ?></div>
              </div>
              <div class="col-md-4">
                <div class="text-muted">Already paid</div>
                <div class="fw-semibold"><?= e($currencyCode) ?> <?= fmt2($alreadyPaid) ?></div>
              </div>
              <div class="col-md-4">
                <div class="text-muted">Outstanding balance</div>
                <div class="fw-bold"><?= e($currencyCode) ?> <?= fmt2($outstanding) ?></div>
              </div>
            </div>
          </div>
        </div>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger">
            <ul class="mb-0">
              <?php foreach ($errors as $er): ?>
                <li><?= e($er) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <div class="card shadow-sm">
          <div class="card-body">
            <form method="post" novalidate>
              <?= csrf_input() ?>

              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label" for="amount">Amount (<?= e($currencyCode) ?>)</label>
                  <input type="number" step="0.01" min="0" class="form-control" id="amount" name="amount" value="<?= e((string)$amount) ?>" required>
                  <div class="form-text">
                    Max you can enter: <?= e($currencyCode) ?> <?= fmt2($outstanding) ?>
                  </div>
                </div>

                <div class="col-md-4">
                  <label class="form-label" for="payment_date">Payment date</label>
                  <input type="date" class="form-control" id="payment_date" name="payment_date" value="<?= e((string)$paymentDate) ?>" required>
                </div>

                <div class="col-md-4">
                  <label class="form-label" for="method">Method</label>
                  <select class="form-select" id="method" name="method">
                    <?php
                      $methods = ['cash'=>'Cash','transfer'=>'Transfer','card'=>'Card','pos'=>'POS','cheque'=>'Cheque','other'=>'Other'];
                      foreach ($methods as $k=>$lbl):
                    ?>
                      <option value="<?= e($k) ?>" <?= ((string)$method === (string)$k) ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-md-6">
                  <label class="form-label" for="reference">Reference (optional)</label>
                  <input type="text" class="form-control" id="reference" name="reference" value="<?= e((string)$reference) ?>" placeholder="Bank ref / Receipt no.">
                </div>

                <div class="col-md-6">
                  <label class="form-label" for="notes">Notes (optional)</label>
                  <input type="text" class="form-control" id="notes" name="notes" value="<?= e((string)$notes) ?>">
                </div>
              </div>

              <hr class="my-3">

              <button type="submit" class="btn btn-primary">
                <i class="bi bi-check2-circle"></i> Save payment
              </button>
              <a class="btn btn-link" href="<?= e($viewUrlAbs) ?>">Cancel</a>
            </form>
          </div>
        </div>
      </div>
    </main>

    <?php render_footer(); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  </body>
</html>
