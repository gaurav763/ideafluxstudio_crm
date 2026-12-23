<?php
/**
 * Public legal pages (terms, privacy, refunds, cancellation, contact).
 * api/index.php maps each of those URLs to this file; includes/legal.php holds the text.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

legal_render();
