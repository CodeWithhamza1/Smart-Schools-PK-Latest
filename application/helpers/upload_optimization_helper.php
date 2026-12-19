<?php
defined('BASEPATH') OR exit('No direct script access allowed');

function school_upload_progress_directory()
{
    return sys_get_temp_dir() . '/school-upload-progress-' . substr(hash('sha256', realpath(dirname(__DIR__))), 0, 16);
}

function school_upload_stage($stage)
{
    $token = isset($_SERVER['HTTP_X_SCHOOL_UPLOAD_ID']) ? $_SERVER['HTTP_X_SCHOOL_UPLOAD_ID'] : '';
    if (!preg_match('/\A[a-f0-9]{32}\z/D', $token)) { return; }
    $directory = school_upload_progress_directory();
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) { return; }
    // Write atomically so polling never reads a partially written JSON document.
    $temp = @tempnam($directory, 'stage-');
    if ($temp) {
        if (@file_put_contents($temp, json_encode(array('stage' => $stage, 'updated' => time()))) !== false) {
            @rename($temp, $directory . '/' . $token . '.json');
        }
        if (is_file($temp)) { @unlink($temp); }
    }
    if (mt_rand(1, 100) === 1) {
        foreach (glob($directory . '/*') as $old) {
            if (is_file($old) && filemtime($old) < time() - 3600) { @unlink($old); }
        }
    }
}

/** Call only AFTER existing authorization and input validation, BEFORE deriving the saved filename. */
function school_prepare_upload(&$file, $profile = 'content')
{
    if (!is_array($file) || !isset($file['tmp_name'], $file['name']) || !empty($file['error'])
        || !is_uploaded_file($file['tmp_name'])) { return; }
    require_once dirname(__DIR__) . '/libraries/Upload_optimizer.php';
    $optimizer = new Upload_optimizer(array(), 'school_upload_stage');
    try {
        $result = $optimizer->optimize($file['tmp_name'], $profile);
        if ($result['converted']) {
            // PHP tracks the uploaded pathname, so an atomic replacement retains upload provenance.
            // On failure the original file is untouched and retains its original metadata.
            if (@rename($result['path'], $file['tmp_name'])) {
                $file['name'] = pathinfo($file['name'], PATHINFO_FILENAME) . '.' . $result['extension'];
                $file['type'] = $result['mime'];
                clearstatcache(true, $file['tmp_name']);
                $file['size'] = filesize($file['tmp_name']);
            } else {
                @unlink($result['path']);
                log_message('error', 'Could not replace temporary upload with optimized output.');
            }
        } elseif ($result['reason'] !== 'unsupported') {
            log_message('debug', 'Upload optimization: ' . $result['reason']);
        }
    } catch (Throwable $error) {
        log_message('error', 'Upload optimization failed: ' . $error->getMessage());
    }
    school_upload_stage('saving');
}
