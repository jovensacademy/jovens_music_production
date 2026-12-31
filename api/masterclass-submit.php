<?php
/**
 * POST /api/masterclass-submit.php
 * Validates, persists to masterclass_registrations, triggers Google Sheets sync.
 * JSON for fetch/XHR requests; 303 redirect to the thank-you page for plain form posts.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once BASE_PATH . '/includes/submission.php';

process_public_submission('masterclass');
