<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** File-only processing. Never updates database records or deletes originals. */
class Upload_optimizer
{
    private $options;
    private $notify;
    private $deadline;

    public function __construct($options = array(), $notify = null)
    {
        if (!$options) {
            $config = array();
            require dirname(__DIR__) . '/config/upload_optimization.php';
            $options = $config['upload_optimization'];
        }
        $this->options = $options;
        $this->notify = $notify;
    }

    private function stage($stage)
    {
        if (is_callable($this->notify)) {
            call_user_func($this->notify, $stage);
        }
    }

    public function optimize($source, $profile = 'content')
    {
        $result = array('path' => $source, 'converted' => false, 'reason' => 'unsupported');
        if (empty($this->options['enabled']) || !is_file($source) || !is_readable($source)) {
            return $result;
        }
        if (PHP_SAPI !== 'cli' && microtime(true) - $_SERVER['REQUEST_TIME_FLOAT'] > $this->options['request_budget_seconds']) {
            $result['reason'] = 'request_time_budget';
            return $result;
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($source);
        if ($mime === 'application/pdf') {
            return $this->pdf($source, $result);
        }
        $decoders = array('image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng',
            'image/webp' => 'imagecreatefromwebp', 'image/bmp' => 'imagecreatefrombmp',
            'image/x-ms-bmp' => 'imagecreatefrombmp', 'image/gif' => 'imagecreatefromgif',
            'image/avif' => 'imagecreatefromavif');
        if (!isset($decoders[$mime]) || !function_exists($decoders[$mime]) || !function_exists('imagewebp')) {
            return $result;
        }
        if (filesize($source) > $this->options['max_image_bytes']) {
            $result['reason'] = 'image_byte_limit';
            return $result;
        }
        // Animated WebP and APNG must retain all frames.
        $head = file_get_contents($source, false, null, 0, 1048576);
        if (($mime === 'image/webp' && strlen($head) > 20 && substr($head, 12, 4) === 'VP8X' && (ord($head[20]) & 2))
            || ($mime === 'image/png' && strpos($head, 'acTL') !== false)
            || ($mime === 'image/gif' && (filesize($source) > strlen($head) || $this->animatedGif($head)))) {
            $result['reason'] = 'animated';
            return $result;
        }
        $info = @getimagesize($source);
        if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] > $this->options['max_pixels'] / $info[1]) {
            $result['reason'] = 'pixel_limit';
            return $result;
        }
        $needed = $info[0] * $info[1] * 12 + 16777216;
        $limit = $this->memoryBytes(ini_get('memory_limit'));
        if ($limit > 0 && memory_get_usage(true) + $needed > $limit) {
            $result['reason'] = 'memory_limit';
            return $result;
        }
        $this->stage('converting');
        $image = @$decoders[$mime]($source);
        if (!$image) {
            $result['reason'] = 'decode_failed';
            return $result;
        }
        $canvas = null;
        $output = null;
        try {
            if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $exif = @exif_read_data($source);
                $orientation = isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
                if (in_array($orientation, array(2, 4, 5, 7), true)) {
                    imageflip($image, IMG_FLIP_HORIZONTAL);
                }
                $angles = array(3 => 180, 4 => 180, 5 => 90, 6 => -90, 7 => -90, 8 => 90);
                if (isset($angles[$orientation])) {
                    $rotated = imagerotate($image, $angles[$orientation], 0);
                    if ($rotated) {
                        imagedestroy($image);
                        $image = $rotated;
                    }
                }
            }
            $this->stage('shrinking');
            $max = $this->options[$profile === 'photo' ? 'photo_max_dimension' : 'content_max_dimension'];
            $scale = min(1, $max / max(imagesx($image), imagesy($image)));
            $width = max(1, (int) round(imagesx($image) * $scale));
            $height = max(1, (int) round(imagesy($image) * $scale));
            $canvas = imagecreatetruecolor($width, $height);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
            imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
            $this->stage('compressing');
            $output = @tempnam(dirname($source), 'opt-');
            // imagewebp may report success without writing a valid file; inspect the result.
            if (!$output || !@imagewebp($canvas, $output, $this->options['quality'])) {
                $result['reason'] = 'encode_failed';
                return $result;
            }
            clearstatcache(true, $output);
            $check = @getimagesize($output);
            if (!filesize($output) || !$check || $check['mime'] !== 'image/webp') {
                $result['reason'] = 'invalid_output';
                return $result;
            }
            // Avoid recompressing a WebP which is already smaller at the desired dimensions.
            if ($mime === 'image/webp' && $scale === 1 && filesize($output) >= filesize($source)) {
                $result['reason'] = 'already_optimized';
                return $result;
            }
            $result = array('path' => $output, 'converted' => true, 'extension' => 'webp',
                'mime' => 'image/webp', 'before' => filesize($source), 'after' => filesize($output), 'reason' => 'optimized');
            $output = null; // Caller owns the verified output.
            return $result;
        } finally {
            imagedestroy($image);
            if ($canvas) { imagedestroy($canvas); }
            if ($output && is_file($output)) { unlink($output); }
        }
    }

    private function memoryBytes($value)
    {
        $value = trim($value);
        $number = (float) $value;
        switch (strtolower(substr($value, -1))) {
            case 'g': $number *= 1024;
            case 'm': $number *= 1024;
            case 'k': $number *= 1024;
        }
        return $number;
    }

    private function animatedGif($data)
    {
        if (strlen($data) < 13) { return true; }
        $position = 13 + ((ord($data[10]) & 128) ? 3 * (1 << ((ord($data[10]) & 7) + 1)) : 0);
        $frames = 0;
        $length = strlen($data);
        while ($position < $length) {
            $marker = ord($data[$position++]);
            if ($marker === 59) { return $frames !== 1; }
            if ($marker === 44) {
                if (++$frames > 1 || $position + 9 > $length) { return true; }
                $packed = ord($data[$position + 8]);
                $position += 9 + (($packed & 128) ? 3 * (1 << (($packed & 7) + 1)) : 0) + 1;
            } elseif ($marker === 33) {
                $position++; // extension type, followed by sub-blocks
            } else { return true; }
            do {
                if ($position >= $length) { return true; }
                $block = ord($data[$position++]);
                $position += $block;
            } while ($block);
        }
        return true;
    }

    private function pdf($source, $result)
    {
        $size = filesize($source);
        if ($size < $this->options['pdf_min_bytes'] || $size > $this->options['pdf_max_bytes']) {
            $result['reason'] = 'pdf_size_limit';
            return $result;
        }
        // Lossless object/stream optimization only. Do not rewrite signed documents.
        $handle = @fopen($source, 'rb');
        if (!$handle) { $result['reason'] = 'unreadable_pdf'; return $result; }
        $tail = '';
        while (!feof($handle)) {
            $chunk = $tail . fread($handle, 65536);
            if (strpos($chunk, '/ByteRange') !== false || strpos($chunk, '/Encrypt') !== false) {
                fclose($handle);
                $result['reason'] = 'protected_pdf';
                return $result;
            }
            $tail = substr($chunk, -32);
        }
        fclose($handle);
        $this->stage('compressing');
        if (!function_exists('proc_open') || empty($this->options['qpdf'])) {
            $result['reason'] = 'pdf_tool_unavailable';
            return $result;
        }
        $this->deadline = microtime(true) + $this->options['pdf_timeout_seconds'];
        if (PHP_SAPI !== 'cli') {
            $this->deadline = min($this->deadline, $_SERVER['REQUEST_TIME_FLOAT'] + $this->options['request_budget_seconds']);
        }
        $metadata = '';
        if (!$this->run(array($this->options['qpdf'], '--json', '--json-key=acroform', '--json-key=encrypt', $source), $metadata)) {
            $result['reason'] = 'pdf_metadata_or_tool_unavailable';
            return $result;
        }
        $metadata = json_decode($metadata, true);
        // Parse PDF objects with qpdf as well as checking raw bytes: signatures may live in object streams.
        if (!isset($metadata['acroform']['hasacroform'], $metadata['encrypt']['encrypted'])
            || $metadata['acroform']['hasacroform'] || $metadata['encrypt']['encrypted']) {
            $result['reason'] = 'protected_pdf';
            return $result;
        }
        $output = @tempnam(dirname($source), 'pdf-');
        if (!$output) { return $result; }
        try {
            $binary = $this->options['qpdf'];
            $ok = $this->run(array($binary, '--object-streams=generate', '--stream-data=compress',
                '--recompress-flate', '--compression-level=9', $source, $output));
            clearstatcache(true, $output);
            if (!$ok || !is_file($output) || filesize($output) < 8 || filesize($output) >= $size
                || file_get_contents($output, false, null, 0, 5) !== '%PDF-'
                || !$this->run(array($binary, '--check', $output))) {
                $result['reason'] = 'pdf_unchanged_or_tool_unavailable';
                return $result;
            }
            $result = array('path' => $output, 'converted' => true, 'extension' => 'pdf', 'mime' => 'application/pdf',
                'before' => $size, 'after' => filesize($output), 'reason' => 'optimized');
            $output = null;
            return $result;
        } finally {
            if ($output && is_file($output)) { unlink($output); }
        }
    }

    private function run($args, &$captured = null)
    {
        // Arguments originate from configuration and server temporary paths, never upload names.
        $command = (PHP_OS_FAMILY === 'Windows' ? '' : 'exec ') . implode(' ', array_map('escapeshellarg', $args));
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $pipes = array();
        $output = @tempnam(sys_get_temp_dir(), 'qpdf-');
        if (!$output) { return false; }
        $process = @proc_open($command, array(0 => array('file', $null, 'r'),
            1 => array('file', $output, 'w'), 2 => array('file', $null, 'w')), $pipes, null, null, array('bypass_shell' => true));
        if (!is_resource($process)) { unlink($output); return false; }
        $deadline = $this->deadline;
        do {
            $status = proc_get_status($process);
            if (!$status['running']) {
                proc_close($process);
                clearstatcache(true, $output);
                $valid = filesize($output) <= 1048576;
                $captured = $valid ? file_get_contents($output) : '';
                unlink($output);
                return $status['exitcode'] === 0 && $valid;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);
        proc_terminate($process);
        proc_close($process);
        @unlink($output);
        return false;
    }
}
