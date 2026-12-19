<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Shared by the web application and API. No database migration is required.
$config['upload_optimization'] = array(
    'enabled' => true,
    'quality' => 80,
    'photo_max_dimension' => 800,
    'content_max_dimension' => 2000,
    'max_pixels' => 24000000,
    'max_image_bytes' => 20971520,
    // qpdf is lossless. Set an absolute executable path on hosts without PATH access.
    'qpdf' => getenv('SCHOOL_QPDF_BINARY') ?: 'qpdf',
    'pdf_min_bytes' => 262144,
    'pdf_max_bytes' => 52428800,
    'pdf_timeout_seconds' => 25,
    // Leave time for the controller to save the remaining files in a large batch.
    'request_budget_seconds' => 20,
);
