<?php
declare(strict_types=1);

/**
 * Front controller for SimpleInvoicely root.
 *
 * When someone visits:
 *   http://localhost/GOJEMS-invoicing/
 *
 * we immediately send them to the public web root:
 *   /public/index.php
 */

// If you ever move the public folder, only change this line:
$publicUrl = 'public/';

header('Location: ' . $publicUrl, true, 302);
exit;
