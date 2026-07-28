<?php
declare(strict_types=1);

// public/invoices/create.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';
require_login();

require_once BASE_PATH . '/partials/navbar.php';
require_once BASE_PATH . '/partials/footer.php';

$pdo  = db();
$user = current_user();

// Navbar highlight
$activeNav = 'invoices';

// Get active company from session
$activeCompanyId = $_SESSION['active_company_id'] ?? null;
if (!$activeCompanyId) {
    set_flash('company_error', 'Please choose an active company first.');
    redirect('companies/index.php');
}

// Load active company (and its default currency)
$coStmt = $pdo->prepare(
    'SELECT id, name, default_currency_code
     FROM companies
     WHERE id = :cid AND user_id = :uid
     LIMIT 1'
);
$coStmt->execute([
    ':cid' => (int)$activeCompanyId,
    ':uid' => (int)$user['id'],
]);
$activeCompany = $coStmt->fetch();

if (!$activeCompany) {
    unset($_SESSION['active_company_id']);
    set_flash('company_error', 'Active company not found. Please select again.');
    redirect('companies/index.php');
}

// Fetch this company's clients
$clientStmt = $pdo->prepare(
    'SELECT id, name
     FROM clients
     WHERE user_id = :uid
       AND company_id = :cid
     ORDER BY name'
);
$clientStmt->execute([
    ':uid' => (int)$user['id'],
    ':cid' => (int)$activeCompanyId,
]);
$clients = $clientStmt->fetchAll() ?: [];

if (empty($clients)) {
    set_flash('client_error', 'You need at least one client before creating invoices.');
    redirect('clients/index.php');
}

// Fetch currencies
$curStmt = $pdo->query(
    'SELECT code, name, symbol FROM currencies WHERE is_active = 1 ORDER BY name'
);
$currencies = $curStmt->fetchAll() ?: [];

/**
 * Safe decimal rounding for money.
 */
function money_round(float $n): float
{
    return round($n, 2);
}

$errors = [];

$clientId     = '';
$invoiceDate  = date('Y-m-d');
$dueDate      = '';
$currencyCode = $activeCompany['default_currency_code']
    ?? ($user['default_currency_code'] ?? 'USD');

$dispCurrency = '';
$dispRate     = '';
$notes        = '';
$terms        = '';

// Tax + Discount (sticky defaults)
$taxEnabled     = '0';      // '1' or '0'
$taxRate        = '';       // percent e.g. 7.5
$discountType   = 'none';   // none|percent|amount
$discountValue  = '';       // numeric

if (is_post()) {
    if (!csrf_verify()) {
        $errors[] = 'Security check failed. Please try again.';
    }

    $clientId     = (int)($_POST['client_id'] ?? 0);
    $invoiceDate  = trim((string)($_POST['invoice_date'] ?? ''));
    $dueDate      = trim((string)($_POST['due_date'] ?? ''));
    $currencyCode = strtoupper(trim((string)($_POST['base_currency_code'] ?? '')));
    $dispCurrency = strtoupper(trim((string)($_POST['display_currency_code'] ?? '')));
    $dispRate     = trim((string)($_POST['display_rate'] ?? ''));
    $notes        = trim((string)($_POST['notes'] ?? ''));
    $terms        = trim((string)($_POST['terms'] ?? ''));

    // Tax + Discount inputs
    $taxEnabled    = isset($_POST['tax_enabled']) ? '1' : '0';
    $taxRate       = trim((string)($_POST['tax_rate'] ?? ''));
    $discountType  = trim((string)($_POST['discount_type'] ?? 'none'));
    $discountValue = trim((string)($_POST['discount_value'] ?? ''));

    // Line items arrays
    $descArr    = $_POST['item_description'] ?? [];
    $waybillArr = $_POST['item_waybill'] ?? [];
    $qtyArr     = $_POST['item_quantity'] ?? [];
    $priceArr   = $_POST['item_price'] ?? [];

    if ($clientId <= 0) {
        $errors[] = 'Please choose a client.';
    }

    // Ensure client belongs to this user AND active company
    if ($clientId > 0) {
        $stmt = $pdo->prepare(
            'SELECT id FROM clients
             WHERE id = :cid
               AND user_id = :uid
               AND company_id = :coid
             LIMIT 1'
        );
        $stmt->execute([
            ':cid'  => (int)$clientId,
            ':uid'  => (int)$user['id'],
            ':coid' => (int)$activeCompanyId,
        ]);
        if (!$stmt->fetch()) {
            $errors[] = 'Invalid client selected for this company.';
        }
    }

    if ($invoiceDate === '') {
        $errors[] = 'Invoice date is required.';
    }

    if ($currencyCode === '') {
        $errors[] = 'Invoice currency is required.';
    } else {
        $stmt = $pdo->prepare('SELECT code FROM currencies WHERE code = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$currencyCode]);
        if (!$stmt->fetch()) {
            $errors[] = 'Invalid invoice currency.';
        }
    }

    // Optional display currency
    $useDisplay = false;
    if ($dispCurrency !== '' || $dispRate !== '') {
        $useDisplay = true;

        if ($dispCurrency === '') {
            $errors[] = 'If you want to show a converted total, choose a display currency.';
        } else {
            $stmt = $pdo->prepare('SELECT code FROM currencies WHERE code = ? AND is_active = 1 LIMIT 1');
            $stmt->execute([$dispCurrency]);
            if (!$stmt->fetch()) {
                $errors[] = 'Invalid display currency.';
            }
        }

        if ($dispRate === '' || !is_numeric($dispRate) || (float)$dispRate <= 0) {
            $errors[] = 'Please enter a valid positive conversion rate.';
        }
    }

    // Line items
    $items    = [];
    $subtotal = 0.0;

    if (is_array($descArr)) {
        foreach ($descArr as $idx => $desc) {
            $desc    = trim((string)$desc);
            $waybill = is_array($waybillArr) && array_key_exists($idx, $waybillArr)
                ? trim((string)$waybillArr[$idx])
                : '';

            $qty   = isset($qtyArr[$idx]) ? (float)$qtyArr[$idx] : 0;
            $price = isset($priceArr[$idx]) ? (float)$priceArr[$idx] : 0;

            if ($desc === '' && $qty == 0 && $price == 0 && $waybill === '') {
                continue;
            }

            if ($desc === '') {
                $errors[] = 'Each line item must have a Description of Services.';
                break;
            }
            if ($qty <= 0) {
                $errors[] = 'Item quantities must be greater than zero.';
                break;
            }
            if ($price < 0) {
                $errors[] = 'Item prices cannot be negative.';
                break;
            }
            if ($waybill !== '' && mb_strlen($waybill) > 120) {
                $errors[] = 'Waybill / Item Ref cannot exceed 120 characters.';
                break;
            }

            $lineTotal = $qty * $price;
            $subtotal += $lineTotal;

            $items[] = [
                'description' => $desc,
                'waybill'     => ($waybill !== '' ? $waybill : null),
                'quantity'    => $qty,
                'unit_price'  => $price,
                'line_total'  => $lineTotal,
            ];
        }
    }

    if (empty($items)) {
        $errors[] = 'Add at least one line item.';
    }

    // Validate Discount
    $discountTotal = 0.0;
    $discountTypeNorm = in_array($discountType, ['none', 'percent', 'amount'], true) ? $discountType : 'none';

    if ($discountTypeNorm !== 'none') {
        if ($discountValue === '' || !is_numeric($discountValue)) {
            $errors[] = 'Please enter a valid discount value.';
        } else {
            $dv = (float)$discountValue;
            if ($dv < 0) {
                $errors[] = 'Discount cannot be negative.';
            } else {
                if ($discountTypeNorm === 'percent') {
                    if ($dv > 100) {
                        $errors[] = 'Discount percentage cannot exceed 100%.';
                    } else {
                        $discountTotal = $subtotal * ($dv / 100.0);
                    }
                } elseif ($discountTypeNorm === 'amount') {
                    $discountTotal = $dv;
                }
            }
        }
    }

    // Cap discount to subtotal
    if ($discountTotal > $subtotal) {
        $discountTotal = $subtotal;
    }

    // Validate Tax
    $taxTotal = 0.0;
    $taxRateNum = 0.0;

    if ($taxEnabled === '1') {
        if ($taxRate === '' || !is_numeric($taxRate)) {
            $errors[] = 'Please enter a valid tax rate (e.g., 7.5).';
        } else {
            $taxRateNum = (float)$taxRate;
            if ($taxRateNum < 0) {
                $errors[] = 'Tax rate cannot be negative.';
            } else {
                // Tax applies AFTER discount
                $taxableBase = max($subtotal - $discountTotal, 0.0);
                $taxTotal = $taxableBase * ($taxRateNum / 100.0);
            }
        }
    }

    // Final totals (rounded)
    $subtotal      = money_round($subtotal);
    $discountTotal = money_round($discountTotal);
    $taxTotal      = money_round($taxTotal);

    $grandTotal = money_round(max(($subtotal - $discountTotal) + $taxTotal, 0.0));

    $dispTotal = null;
    if ($useDisplay && empty($errors)) {
        $dispTotal = money_round($grandTotal * (float)$dispRate);
    }

    if (empty($errors)) {

        // Small retry loop in case of a rare duplicate invoice_number race
        $maxAttempts = 2;
        $attempt = 0;

        while ($attempt < $maxAttempts) {
            $attempt++;

            $pdo->beginTransaction();
            try {
                // --- Company-scoped invoice numbering (multi-tenant safe) ---
                $stmt = $pdo->prepare(
                    'SELECT next_invoice_number
                     FROM companies
                     WHERE id = :cid AND user_id = :uid
                     FOR UPDATE'
                );
                $stmt->execute([
                    ':cid' => (int)$activeCompanyId,
                    ':uid' => (int)$user['id'],
                ]);
                $row = $stmt->fetch();
                if (!$row) {
                    throw new RuntimeException('Company not found for numbering.');
                }

                $nextNumber = (int)($row['next_invoice_number'] ?? 1);

                // Invoice number format (per company): INV-<companyId>-00001
                $invoiceNumber = sprintf('INV-%d-%05d', (int)$activeCompanyId, $nextNumber);

                // Increment company counter
                $stmt = $pdo->prepare(
                    'UPDATE companies
                     SET next_invoice_number = :n, updated_at = NOW()
                     WHERE id = :cid AND user_id = :uid
                     LIMIT 1'
                );
                $stmt->execute([
                    ':n'   => $nextNumber + 1,
                    ':cid' => (int)$activeCompanyId,
                    ':uid' => (int)$user['id'],
                ]);

                // Public token
                $publicToken = bin2hex(random_bytes(32));

                // Persist discount/tax metadata (your DB has these columns)
                $dbTaxRate       = ($taxEnabled === '1') ? $taxRateNum : null;
                $dbDiscountType  = ($discountTypeNorm !== 'none') ? $discountTypeNorm : null;
                $dbDiscountValue = ($discountTypeNorm !== 'none' && is_numeric($discountValue)) ? (float)$discountValue : null;

                // Insert invoice
                $stmt = $pdo->prepare(
                    'INSERT INTO invoices
                     (user_id, company_id, client_id, invoice_number,
                      base_currency_code, base_subtotal, base_tax_total,
                      base_discount_total, base_total,
                      tax_rate, discount_type, discount_value,
                      display_currency_code, display_rate, display_total,
                      amount_paid, status,
                      invoice_date, due_date,
                      notes, terms, public_token,
                      created_at, updated_at)
                     VALUES
                     (:user_id, :company_id, :client_id, :invoice_number,
                      :base_currency_code, :base_subtotal, :base_tax_total,
                      :base_discount_total, :base_total,
                      :tax_rate, :discount_type, :discount_value,
                      :display_currency_code, :display_rate, :display_total,
                      0.00, :status,
                      :invoice_date, :due_date,
                      :notes, :terms, :public_token,
                      NOW(), NOW())'
                );

                $stmt->execute([
                    ':user_id'               => (int)$user['id'],
                    ':company_id'            => (int)$activeCompanyId,
                    ':client_id'             => (int)$clientId,
                    ':invoice_number'        => $invoiceNumber,
                    ':base_currency_code'    => $currencyCode,
                    ':base_subtotal'         => $subtotal,
                    ':base_tax_total'        => $taxTotal,
                    ':base_discount_total'   => $discountTotal,
                    ':base_total'            => $grandTotal,

                    ':tax_rate'              => $dbTaxRate,
                    ':discount_type'         => $dbDiscountType,
                    ':discount_value'        => $dbDiscountValue,

                    ':display_currency_code' => $useDisplay ? $dispCurrency : null,
                    ':display_rate'          => $useDisplay ? (float)$dispRate : null,
                    ':display_total'         => $useDisplay ? $dispTotal : null,
                    ':status'                => 'Unpaid',
                    ':invoice_date'          => $invoiceDate,
                    ':due_date'              => $dueDate !== '' ? $dueDate : null,
                    ':notes'                 => $notes !== '' ? $notes : null,
                    ':terms'                 => $terms !== '' ? $terms : null,
                    ':public_token'          => $publicToken,
                ]);

                $invoiceId = (int)$pdo->lastInsertId();

                // Insert items (WITH waybill)
                $itemStmt = $pdo->prepare(
                    'INSERT INTO invoice_items
                     (invoice_id, description, waybill, quantity, unit_price, line_total)
                     VALUES (:invoice_id, :description, :waybill, :quantity, :unit_price, :line_total)'
                );

                foreach ($items as $it) {
                    $itemStmt->execute([
                        ':invoice_id' => $invoiceId,
                        ':description'=> $it['description'],
                        ':waybill'    => $it['waybill'],
                        ':quantity'   => $it['quantity'],
                        ':unit_price' => $it['unit_price'],
                        ':line_total' => $it['line_total'],
                    ]);
                }

                $pdo->commit();

                set_flash('invoice_success', 'Invoice created successfully.');
                redirect('invoices/view.php?t=' . urlencode($publicToken));
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();

                // Retry only if it's a duplicate-key on invoice numbering
                $msg = strtolower($e->getMessage());
                if ($attempt < $maxAttempts && (str_contains($msg, 'duplicate') || str_contains($msg, '1062'))) {
                    continue;
                }

                $errors[] = 'An error occurred while saving the invoice. Please try again.';
                break;
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>Create Invoice – Invoicing by GOJEMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css">
  </head>
  <body class="bg-light d-flex flex-column min-vh-100">

    <?php render_navbar($activeNav); ?>

    <main class="flex-grow-1">
      <div class="container py-4">
        <div class="row justify-content-center">
          <div class="col-lg-10">
            <div class="card shadow-sm">
              <div class="card-body">
                <h1 class="h4 mb-3">Create invoice</h1>

                <?php if (!empty($errors)): ?>
                  <div class="alert alert-danger">
                    <ul class="mb-0">
                      <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                      <?php endforeach; ?>
                    </ul>
                  </div>
                <?php endif; ?>

                <form method="post" novalidate id="invoice-form">
                  <?= csrf_input() ?>

                  <div class="row mb-3">
                    <div class="col-md-6">
                      <label for="client_id" class="form-label">Client</label>
                      <select id="client_id" name="client_id" class="form-select" required>
                        <option value="">Select a client…</option>
                        <?php foreach ($clients as $c): ?>
                          <option value="<?= (int)$c['id'] ?>" <?= (int)$clientId === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-md-3">
                      <label for="invoice_date" class="form-label">Invoice date</label>
                      <input type="date" class="form-control" id="invoice_date" name="invoice_date" required value="<?= e($invoiceDate) ?>">
                    </div>
                    <div class="col-md-3">
                      <label for="due_date" class="form-label">Due date (optional)</label>
                      <input type="date" class="form-control" id="due_date" name="due_date" value="<?= e($dueDate) ?>">
                    </div>
                  </div>

                  <div class="row mb-4">
                    <div class="col-md-4">
                      <label for="base_currency_code" class="form-label">Invoice currency</label>
                      <select id="base_currency_code" name="base_currency_code" class="form-select choices-currency" required>
                        <?php foreach ($currencies as $cur): ?>
                          <?php
                            $code  = (string)$cur['code'];
                            $label = (string)$cur['name'] . ' (' . (string)$cur['symbol'] . ' - ' . $code . ')';
                          ?>
                          <option value="<?= e($code) ?>" <?= strtoupper((string)$currencyCode) === $code ? 'selected' : '' ?>>
                            <?= e($label) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>

                    <div class="col-md-4">
                      <label for="display_currency_code" class="form-label">Show converted total in (optional)</label>
                      <select id="display_currency_code" name="display_currency_code" class="form-select choices-currency">
                        <option value="">— none —</option>
                        <?php foreach ($currencies as $cur): ?>
                          <?php
                            $code  = (string)$cur['code'];
                            $label = (string)$cur['name'] . ' (' . (string)$cur['symbol'] . ' - ' . $code . ')';
                          ?>
                          <option value="<?= e($code) ?>" <?= strtoupper((string)$dispCurrency) === $code ? 'selected' : '' ?>>
                            <?= e($label) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <div class="form-text">Use this if you want to show an approximate total in another currency.</div>
                    </div>

                    <div class="col-md-4">
                      <label for="display_rate" class="form-label">Conversion rate</label>
                      <input type="text" class="form-control" id="display_rate" name="display_rate" value="<?= e($dispRate) ?>" placeholder="e.g. 0.00065">
                      <div class="form-text">Rate from invoice currency → display currency.</div>
                    </div>
                  </div>

                  <!-- Discount + Tax -->
                  <div class="row mb-4">
                    <div class="col-md-6">
                      <h2 class="h6 mb-2">Discount (optional)</h2>
                      <div class="row g-2 align-items-end">
                        <div class="col-6">
                          <label for="discount_type" class="form-label">Type</label>
                          <select id="discount_type" name="discount_type" class="form-select">
                            <option value="none" <?= $discountType === 'none' ? 'selected' : '' ?>>— none —</option>
                            <option value="percent" <?= $discountType === 'percent' ? 'selected' : '' ?>>Percentage (%)</option>
                            <option value="amount" <?= $discountType === 'amount' ? 'selected' : '' ?>>Amount</option>
                          </select>
                        </div>
                        <div class="col-6">
                          <label for="discount_value" class="form-label">Value</label>
                          <input
                            type="number"
                            step="0.01"
                            min="0"
                            class="form-control"
                            id="discount_value"
                            name="discount_value"
                            value="<?= e($discountValue) ?>"
                            placeholder="e.g. 10 or 500"
                          >
                          <div class="form-text">If percent: 0–100. If amount: in invoice currency.</div>
                        </div>
                      </div>
                    </div>

                    <div class="col-md-6">
                      <h2 class="h6 mb-2">Tax (optional)</h2>
                      <div class="row g-2 align-items-end">
                        <div class="col-6">
                          <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="tax_enabled" name="tax_enabled" <?= $taxEnabled === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="tax_enabled">
                              Apply tax
                            </label>
                          </div>
                        </div>
                        <div class="col-6">
                          <label for="tax_rate" class="form-label">Tax rate (%)</label>
                          <input
                            type="number"
                            step="0.01"
                            min="0"
                            class="form-control"
                            id="tax_rate"
                            name="tax_rate"
                            value="<?= e($taxRate) ?>"
                            placeholder="e.g. 7.5"
                          >
                          <div class="form-text">Tax is calculated after discount.</div>
                        </div>
                      </div>
                    </div>
                  </div>

                  <h2 class="h6 mb-2">Line items</h2>
                  <div class="table-responsive mb-3">
                    <table class="table table-bordered align-middle" id="items-table">
                      <thead class="table-light">
                        <tr>
                          <th style="width: 38%;">Description of Services</th>
                          <th style="width: 17%;">Waybill / Item Ref (optional)</th>
                          <th style="width: 12%;">Qty</th>
                          <th style="width: 18%;">Unit price</th>
                          <th style="width: 15%;">Line total</th>
                          <th style="width: 5%;"></th>
                        </tr>
                      </thead>
                      <tbody></tbody>
                    </table>
                  </div>

                  <button type="button" class="btn btn-outline-secondary btn-sm mb-3" id="add-item-btn">+ Add item</button>

                  <div class="row justify-content-end mb-3">
                    <div class="col-md-5">
                      <table class="table table-sm">
                        <tr>
                          <th>Subtotal</th>
                          <td class="text-end" id="subtotal-display">0.00</td>
                        </tr>
                        <tr>
                          <th>Discount</th>
                          <td class="text-end" id="discount-display">0.00</td>
                        </tr>
                        <tr>
                          <th>Tax</th>
                          <td class="text-end" id="tax-display">0.00</td>
                        </tr>
                        <tr class="border-top">
                          <th class="pt-2">Total</th>
                          <td class="text-end pt-2 fw-semibold" id="total-display">0.00</td>
                        </tr>
                      </table>
                    </div>
                  </div>

                  <div class="mb-3">
                    <label for="notes" class="form-label">Notes (optional)</label>
                    <textarea class="form-control" id="notes" name="notes" rows="2"><?= e($notes) ?></textarea>
                  </div>

                  <div class="mb-4">
                    <label for="terms" class="form-label">Terms (optional)</label>
                    <textarea class="form-control" id="terms" name="terms" rows="3"><?= e($terms) ?></textarea>
                  </div>

                  <button type="submit" class="btn btn-primary">Save invoice</button>
                  <a href="<?= e(BASE_URL) ?>/invoices/index.php" class="btn btn-link">Cancel</a>
                </form>

              </div>
            </div>
          </div>
        </div>
      </div>
    </main>

    <?php render_footer(); ?>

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

    <script>
      (function () {
        const tbody = document.querySelector('#items-table tbody');
        const addBtn = document.getElementById('add-item-btn');

        const subtotalDisplay = document.getElementById('subtotal-display');
        const discountDisplay = document.getElementById('discount-display');
        const taxDisplay      = document.getElementById('tax-display');
        const totalDisplay    = document.getElementById('total-display');

        const discountTypeEl  = document.getElementById('discount_type');
        const discountValueEl = document.getElementById('discount_value');

        const taxEnabledEl    = document.getElementById('tax_enabled');
        const taxRateEl       = document.getElementById('tax_rate');

        function escapeHtml(str) {
          return String(str)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
        }

        function addRow(desc = '', waybill = '', qty = '1', price = '0') {
          const row = document.createElement('tr');
          row.innerHTML = `
            <td><input type="text" name="item_description[]" class="form-control" value="${escapeHtml(desc)}" required></td>
            <td><input type="text" name="item_waybill[]" class="form-control" maxlength="120" value="${escapeHtml(waybill)}" placeholder="Optional"></td>
            <td><input type="number" step="0.01" min="0" name="item_quantity[]" class="form-control text-end" value="${escapeHtml(qty)}"></td>
            <td><input type="number" step="0.01" min="0" name="item_price[]" class="form-control text-end" value="${escapeHtml(price)}"></td>
            <td class="text-end line-total">0.00</td>
            <td class="text-center">
              <button type="button" class="btn btn-sm btn-outline-danger remove-item-btn">&times;</button>
            </td>
          `;
          tbody.appendChild(row);
          updateTotals();
        }

        function toNum(v) {
          const n = parseFloat(v);
          return isFinite(n) ? n : 0;
        }

        function clamp(n, min, max) {
          return Math.min(Math.max(n, min), max);
        }

        function updateTotals() {
          let subtotal = 0;

          tbody.querySelectorAll('tr').forEach(function (row) {
            const qtyInput   = row.querySelector('input[name="item_quantity[]"]');
            const priceInput = row.querySelector('input[name="item_price[]"]');
            const lineCell   = row.querySelector('.line-total');

            const qty   = toNum(qtyInput.value);
            const price = toNum(priceInput.value);
            const line  = qty * price;

            subtotal += line;
            lineCell.textContent = line.toFixed(2);
          });

          // Discount
          let discount = 0;
          const dtype = (discountTypeEl.value || 'none').toLowerCase();
          const dval  = toNum(discountValueEl.value);

          if (dtype === 'percent') {
            discount = subtotal * (clamp(dval, 0, 100) / 100);
          } else if (dtype === 'amount') {
            discount = clamp(dval, 0, subtotal);
          }

          discount = clamp(discount, 0, subtotal);

          // Tax (after discount)
          let tax = 0;
          const taxEnabled = taxEnabledEl.checked;
          const taxRate = toNum(taxRateEl.value);

          if (taxEnabled && taxRate > 0) {
            const taxableBase = Math.max(subtotal - discount, 0);
            tax = taxableBase * (taxRate / 100);
          }

          const total = Math.max((subtotal - discount) + tax, 0);

          subtotalDisplay.textContent = subtotal.toFixed(2);
          discountDisplay.textContent = discount.toFixed(2);
          taxDisplay.textContent      = tax.toFixed(2);
          totalDisplay.textContent    = total.toFixed(2);
        }

        addBtn.addEventListener('click', function () { addRow(); });

        tbody.addEventListener('input', function (e) {
          if (e.target.matches('input[name="item_quantity[]"], input[name="item_price[]"]')) {
            updateTotals();
          }
        });

        tbody.addEventListener('click', function (e) {
          if (e.target.matches('.remove-item-btn')) {
            const row = e.target.closest('tr');
            if (row) {
              row.remove();
              if (!tbody.querySelector('tr')) addRow();
              updateTotals();
            }
          }
        });

        // Recalc on discount/tax changes
        [discountTypeEl, discountValueEl, taxEnabledEl, taxRateEl].forEach(el => {
          el.addEventListener('input', updateTotals);
          el.addEventListener('change', updateTotals);
        });

        // First row
        addRow();

        // Ensure sticky values also affect totals on load
        updateTotals();
      })();
    </script>
  </body>
</html>
