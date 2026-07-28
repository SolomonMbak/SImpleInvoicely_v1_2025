<?php
declare(strict_types=1);

// public/invoices/share.php
require_once __DIR__ . '/../../app/Core/bootstrap.php';

$pdo = db();

function si_fmt_money(float $amount): string
{
    return number_format($amount, 2);
}

function si_e(string $v): string
{
    return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

$token = trim((string)($_GET['t'] ?? ''));

// token should be 64 hex chars (bin2hex(random_bytes(32)))
if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
    http_response_code(404);
    $invoice = null;
} else {
    $stmt = $pdo->prepare(
        'SELECT
            i.*,
            c.name      AS client_name,
            c.email     AS client_email,
            c.phone     AS client_phone,
            c.address   AS client_address,
            co.name     AS company_name,
            co.country  AS company_country,
            co.address  AS company_address,
            co.phone    AS company_phone,
            co.email    AS company_email,
            co.logo_path AS company_logo,
            cur.symbol  AS currency_symbol
         FROM invoices i
         JOIN users u           ON u.id = i.user_id
         LEFT JOIN companies co ON co.id = i.company_id
         LEFT JOIN clients  c   ON c.id = i.client_id
         LEFT JOIN currencies cur ON cur.code = i.base_currency_code
         WHERE i.public_token = :t
         LIMIT 1'
    );
    $stmt->execute([':t' => $token]);
    $invoice = $stmt->fetch() ?: null;

    if (!$invoice) {
        http_response_code(404);
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>
      <?php if ($invoice): ?>
        Invoice <?= si_e((string)$invoice['invoice_number']) ?>
      <?php else: ?>
        Invoice not found
      <?php endif; ?>
    </title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">

    <style>
      body { background-color: #f7f7f9; }
      .si-invoice-wrap { max-width: 920px; margin: 2rem auto; }
      @media print {
        .no-print { display: none !important; }
        body { background: #fff !important; }
        .card { box-shadow: none !important; border: 0 !important; }
        .si-invoice-wrap { margin: 0 !important; max-width: none !important; }
      }
    </style>
  </head>
  <body>

    <?php if (!$invoice): ?>
      <div class="container py-5 text-center">
        <h1 class="h4 mb-2">Invoice not found</h1>
        <p class="text-muted mb-0">This link is invalid or the invoice may have been revoked.</p>
      </div>
    <?php else: ?>

      <?php
        // Load items
        $itemStmt = $pdo->prepare(
            'SELECT description, quantity, unit_price, line_total
             FROM invoice_items
             WHERE invoice_id = :iid
             ORDER BY id ASC'
        );
        $itemStmt->execute([':iid' => (int)$invoice['id']]);
        $items = $itemStmt->fetchAll() ?: [];

        $symbol = trim((string)($invoice['currency_symbol'] ?? ''));
        $code   = trim((string)($invoice['base_currency_code'] ?? ''));
        $moneyPrefix = $symbol !== '' ? $symbol : ($code !== '' ? ($code . ' ') : '');

        $subtotal   = (float)($invoice['base_subtotal'] ?? 0);
        $taxTotal   = (float)($invoice['base_tax_total'] ?? 0);
        $discTotal  = (float)($invoice['base_discount_total'] ?? 0);
        $grandTotal = (float)($invoice['base_total'] ?? 0);

        // Payments list + receipts (public)
        $paymentsOk = true;
        $payments   = [];
        $paid       = 0.0;

        try {
            $payStmt = $pdo->prepare(
                'SELECT p.id,
                        p.amount,
                        p.method,
                        p.reference,
                        p.payment_date,
                        p.notes,
                        r.public_token AS receipt_token,
                        r.receipt_number
                 FROM payments p
                 LEFT JOIN receipts r ON r.payment_id = p.id
                 WHERE p.invoice_id = :iid
                   AND p.user_id = :uid
                   AND (p.company_id = :cid OR p.company_id IS NULL)
                 ORDER BY p.payment_date DESC, p.id DESC'
            );
            $payStmt->execute([
                ':iid' => (int)$invoice['id'],
                ':uid' => (int)$invoice['user_id'],
                ':cid' => (int)($invoice['company_id'] ?? 0),
            ]);
            $payments = $payStmt->fetchAll() ?: [];

            foreach ($payments as $p) {
                $paid += (float)($p['amount'] ?? 0);
            }
        } catch (Throwable $e) {
            $paymentsOk = false;
            $paid = (float)($invoice['amount_paid'] ?? 0);
        }

        $balance = $grandTotal - $paid;
        if ($balance < 0) $balance = 0.0;

        // Badge status derived from real paid amount (keeps public view accurate)
        $status = strtolower(trim((string)($invoice['status'] ?? 'unpaid')));
        if ($status === '' || $status === 'draft') $status = 'unpaid';

        if ($paid >= ($grandTotal - 0.0001)) {
            $status = 'paid';
        } elseif ($paid > 0) {
            $status = 'partial';
        }

        $badge  = 'secondary'; // unpaid
        if ($status === 'paid') $badge = 'success';
        elseif ($status === 'partial') $badge = 'warning text-dark';
        elseif ($status === 'sent') $badge = 'info text-dark';
        elseif ($status === 'void') $badge = 'dark';


        $companyName = (string)($invoice['company_name'] ?? '');
        if ($companyName === '') $companyName = 'Invoice';

        $logoPath = trim((string)($invoice['company_logo'] ?? ''));
        $logoUrl = '';
        if ($logoPath !== '' && defined('BASE_URL')) {
            $logoUrl = rtrim((string)BASE_URL, '/') . '/' . ltrim($logoPath, '/');
        }

        $receiptBaseShareUrl = rtrim((string)BASE_URL, '/') . '/receipts/share.php?t=';
      ?>

      <div class="container si-invoice-wrap">
        <div class="card shadow-sm">
          <div class="card-body p-4">

            <div class="d-flex justify-content-between align-items-start mb-4">
              <div class="d-flex align-items-start">
                <?php if ($logoUrl): ?>
                  <img
                    src="<?= si_e($logoUrl) ?>"
                    alt="Company logo"
                    style="max-height:60px;max-width:140px;object-fit:contain;margin-right:1rem;border:1px solid #eee;padding:4px;background:#fff;"
                  >
                <?php endif; ?>
                <div>
                  <h1 class="h5 mb-1"><?= si_e($companyName) ?></h1>
                  <div class="small text-muted">
                    <?= si_e((string)($invoice['company_address'] ?? '')) ?><br>
                    <?= si_e((string)($invoice['company_country'] ?? '')) ?><br>
                    <?php if (!empty($invoice['company_email'])): ?>
                      Email: <?= si_e((string)$invoice['company_email']) ?><br>
                    <?php endif; ?>
                    <?php if (!empty($invoice['company_phone'])): ?>
                      Phone: <?= si_e((string)$invoice['company_phone']) ?>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

              <div class="text-end">
                <div class="d-flex align-items-center justify-content-end gap-2 mb-1">
                  <h2 class="h4 mb-0">Invoice</h2>
                  <span class="badge bg-<?= si_e($badge) ?>"><?= si_e(ucfirst($status)) ?></span>
                </div>
                <div class="small text-muted">
                  Invoice # <strong><?= si_e((string)$invoice['invoice_number']) ?></strong><br>
                  Date: <?= si_e((string)($invoice['invoice_date'] ?? '')) ?><br>
                  <?php if (!empty($invoice['due_date'])): ?>
                    Due: <?= si_e((string)$invoice['due_date']) ?><br>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <div class="row mb-4">
              <div class="col-md-6">
                <h6 class="text-uppercase small text-muted">Bill to</h6>
                <div class="fw-semibold">
                  <?= si_e((string)($invoice['client_name'] ?? 'Client')) ?>
                </div>
                <div class="small text-muted">
                  <?php if (!empty($invoice['client_address'])): ?>
                    <?= nl2br(si_e((string)$invoice['client_address'])) ?><br>
                  <?php endif; ?>
                  <?php if (!empty($invoice['client_email'])): ?>
                    Email: <?= si_e((string)$invoice['client_email']) ?><br>
                  <?php endif; ?>
                  <?php if (!empty($invoice['client_phone'])): ?>
                    Phone: <?= si_e((string)$invoice['client_phone']) ?>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <div class="table-responsive mb-4">
              <table class="table table-sm table-bordered align-middle">
                <thead class="table-light">
                  <tr>
                    <th>Description of Services</th>
                    <th class="text-end" style="width: 110px;">Qty</th>
                    <th class="text-end" style="width: 160px;">Unit price</th>
                    <th class="text-end" style="width: 170px;">Line total</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($items)): ?>
                    <tr>
                      <td colspan="4" class="text-center text-muted">No line items found.</td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($items as $it): ?>
                      <tr>
                        <td><?= nl2br(si_e((string)$it['description'])) ?></td>
                        <td class="text-end"><?= si_fmt_money((float)$it['quantity']) ?></td>
                        <td class="text-end"><?= si_e($moneyPrefix) ?><?= si_fmt_money((float)$it['unit_price']) ?></td>
                        <td class="text-end"><?= si_e($moneyPrefix) ?><?= si_fmt_money((float)$it['line_total']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

            <div class="row justify-content-end mb-4">
              <div class="col-md-5">
                <table class="table table-sm mb-0">
                  <tr>
                    <th>Subtotal</th>
                    <td class="text-end"><?= si_e($moneyPrefix) ?><?= si_fmt_money($subtotal) ?></td>
                  </tr>
                  <tr>
                    <th>Discount</th>
                    <td class="text-end"><?= si_e($moneyPrefix) ?><?= si_fmt_money($discTotal) ?></td>
                  </tr>
                  <tr>
                    <th>Tax</th>
                    <td class="text-end"><?= si_e($moneyPrefix) ?><?= si_fmt_money($taxTotal) ?></td>
                  </tr>
                  <tr class="table-light">
                    <th>Total</th>
                    <td class="text-end fw-semibold"><?= si_e($moneyPrefix) ?><?= si_fmt_money($grandTotal) ?></td>
                  </tr>
                  <tr>
                    <th>Paid</th>
                    <td class="text-end"><?= si_e($moneyPrefix) ?><?= si_fmt_money($paid) ?></td>
                  </tr>
                  <tr>
                    <th>Balance due</th>
                    <td class="text-end fw-semibold"><?= si_e($moneyPrefix) ?><?= si_fmt_money($balance) ?></td>
                  </tr>
                </table>

                <?php if (!empty($invoice['display_currency_code']) && !empty($invoice['display_total'])): ?>
                  <div class="small text-muted mt-2">
                    Approx. <?= si_e((string)$invoice['display_currency_code']) ?>
                    <?= si_fmt_money((float)$invoice['display_total']) ?>
                    (rate <?= si_e((string)$invoice['display_rate']) ?>)
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <!-- NEW: Payment summary printed (date beside amount) -->
            <hr class="my-4">
            <h6 class="text-uppercase small text-muted mb-2">Payment summary</h6>

            <?php if (!$paymentsOk): ?>
              <div class="text-muted">Payments are temporarily unavailable.</div>
            <?php elseif (empty($payments)): ?>
              <div class="text-muted">No payments recorded yet.</div>
            <?php else: ?>
              <div class="table-responsive">
                <table class="table table-sm align-middle">
                  <thead class="table-light">
                    <tr>
                      <th style="width: 24%;">Date</th>
                      <th>Details</th>
                      <th style="width: 26%;">Receipt</th>
                      <th class="text-end" style="width: 18%;">Amount</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($payments as $p): ?>
                      <?php
                        $m = trim((string)($p['method'] ?? ''));
                        $r = trim((string)($p['reference'] ?? ''));
                        $n = trim((string)($p['notes'] ?? ''));

                        $receiptToken = trim((string)($p['receipt_token'] ?? ''));
                        $receiptNum   = trim((string)($p['receipt_number'] ?? ''));
                        $receiptShareUrl = $receiptToken !== '' ? ($receiptBaseShareUrl . urlencode($receiptToken)) : '';
                      ?>
                      <tr>
                        <td><?= si_e((string)($p['payment_date'] ?? '')) ?></td>
                        <td class="text-muted">
                          <?php if ($m !== ''): ?><span class="me-2"><strong><?= si_e($m) ?></strong></span><?php endif; ?>
                          <?php if ($r !== ''): ?><span class="me-2">Ref: <?= si_e($r) ?></span><?php endif; ?>
                          <?php if ($n !== ''): ?><span><?= si_e($n) ?></span><?php endif; ?>
                        </td>

                        <td>
                          <?php if ($receiptShareUrl): ?>
                            <a href="<?= si_e($receiptShareUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                              View<?= $receiptNum !== '' ? ' (' . si_e($receiptNum) . ')' : '' ?>
                            </a>
                          <?php else: ?>
                            <span class="text-muted">—</span>
                          <?php endif; ?>
                        </td>

                        <td class="text-end"><?= si_e($moneyPrefix) ?><?= si_fmt_money((float)($p['amount'] ?? 0)) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                  <tfoot class="table-light">
                    <tr>
                      <th colspan="3" class="text-end">Total paid</th>
                      <th class="text-end"><?= si_e($moneyPrefix) ?><?= si_fmt_money($paid) ?></th>
                    </tr>
                  </tfoot>
                </table>
              </div>
            <?php endif; ?>

            <?php if (!empty($invoice['notes'])): ?>
              <div class="mb-3">
                <h6 class="small text-uppercase text-muted mb-1">Notes</h6>
                <p class="small mb-0"><?= nl2br(si_e((string)$invoice['notes'])) ?></p>
              </div>
            <?php endif; ?>

            <?php if (!empty($invoice['terms'])): ?>
              <div class="mb-0">
                <h6 class="small text-uppercase text-muted mb-1">Terms</h6>
                <p class="small mb-0"><?= nl2br(si_e((string)$invoice['terms'])) ?></p>
              </div>
            <?php endif; ?>

          </div>
        </div>

        <div class="no-print text-end mt-3 mb-4 d-flex gap-2 justify-content-end flex-wrap">
          <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Print / Save as PDF
          </button>
          <button class="btn btn-outline-primary btn-sm" type="button" id="copy-link-btn" data-link="<?= si_e(rtrim((string)BASE_URL, '/') . '/invoices/share.php?t=' . urlencode($token)) ?>">
            <i class="bi bi-link-45deg me-1"></i>Copy link
          </button>
        </div>
      </div>

    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
      (function () {
        const btn = document.getElementById('copy-link-btn');
        if (!btn) return;

        btn.addEventListener('click', function () {
          const link = btn.getAttribute('data-link');
          if (!link) return;

          navigator.clipboard.writeText(link).then(function () {
            btn.classList.remove('btn-outline-primary');
            btn.classList.add('btn-primary');
            btn.innerHTML = '<i class="bi bi-check me-1"></i>Copied';
            setTimeout(function () {
              btn.classList.remove('btn-primary');
              btn.classList.add('btn-outline-primary');
              btn.innerHTML = '<i class="bi bi-link-45deg me-1"></i>Copy link';
            }, 1500);
          }).catch(function () {
            alert('Could not copy link. You can copy it manually: ' + link);
          });
        });
      })();
    </script>
  </body>
</html>
