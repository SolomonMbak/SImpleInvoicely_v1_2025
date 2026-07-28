<?php
// app/partials/footer.php
declare(strict_types=1);

/**
 * Shared footer renderer for SimpleInvoicely
 *
 * Usage (after bootstrap.php):
 *   render_footer();
 */

if (!function_exists('render_footer')) {
    function render_footer(): void
    {
        ?>
        <footer class="py-4 bg-light border-top mt-4">
          <div class="container text-center small text-muted">
            &copy; <?= date('Y') ?> &middot; <a href="https://simpleinvoicely.com"><?= e(APP_NAME) ?></a>
            &middot;
            Created with <span class="text-danger">♥</span> by
            <a href="https://www.gojems.org" target="_blank" rel="noopener noreferrer">GOJEMS</a>
          </div>
        </footer>
        <?php
    }
}
