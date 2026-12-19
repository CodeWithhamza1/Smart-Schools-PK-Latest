<?php
// Offline, additive preparation only. Never deletes originals or changes database references.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASEPATH', dirname(__DIR__) . '/system/');
require dirname(__DIR__) . '/application/libraries/Upload_optimizer.php';
$args = getopt('', array('directory:', 'manifest:', 'profile:', 'limit:', 'write'));
if (empty($args['directory']) || empty($args['manifest'])) {
    fwrite(STDERR, "Usage: php tools/optimize_existing_uploads.php --directory=uploads/student_images --manifest=tmp/photo-manifest.jsonl [--profile=photo] [--limit=25] [--write]\n");
    exit(1);
}
$directory = realpath($args['directory']);
$uploads = realpath(dirname(__DIR__) . '/uploads');
if (!$directory || !$uploads || ($directory !== $uploads && strpos($directory, $uploads . DIRECTORY_SEPARATOR) !== 0)) {
    fwrite(STDERR, "The directory must be inside this checkout's uploads folder.\n"); exit(1);
}
$manifest = fopen($args['manifest'], 'x');
if (!$manifest) { fwrite(STDERR, "Choose a new writable manifest path; existing manifests are never overwritten.\n"); exit(1); }
$limit = isset($args['limit']) ? max(1, min(500, (int) $args['limit'])) : 25;
$optimizer = new Upload_optimizer();
$count = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
    if (!$file->isFile() || $file->isLink() || strpos($file->getBasename(), '-optimized-') !== false
        || !preg_match('/\.(?:jpe?g|png|gif|bmp|webp|pdf)$/i', $file->getFilename())) { continue; }
    $source = $file->getPathname();
    $row = array('original' => $source, 'original_bytes' => $file->getSize(), 'status' => 'inventory');
    if (isset($args['write'])) {
        $result = $optimizer->optimize($source, isset($args['profile']) && $args['profile'] === 'photo' ? 'photo' : 'content');
        $row['status'] = $result['reason'];
        if ($result['converted']) {
            $destination = $file->getPath() . DIRECTORY_SEPARATOR . pathinfo($file->getFilename(), PATHINFO_FILENAME)
                . '-optimized-' . substr(hash_file('sha256', $source), 0, 12) . '.' . $result['extension'];
            if (!file_exists($destination) && @rename($result['path'], $destination)) {
                $row['optimized'] = $destination;
                $row['optimized_bytes'] = filesize($destination);
                $row['database_references_updated'] = false;
            } else {
                @unlink($result['path']);
                $row['status'] = 'already_prepared_or_write_failed';
            }
        }
    }
    fwrite($manifest, json_encode($row, JSON_UNESCAPED_SLASHES) . PHP_EOL);
    if (++$count >= $limit) { break; }
}
fclose($manifest);
echo "$count files recorded. Originals and database references are unchanged.\n";
