<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class MY_Upload extends CI_Upload
{
    public function do_upload($field = 'userfile')
    {
        if (is_array($this->allowed_types) && array_intersect(array('jpg', 'jpeg', 'png'), $this->allowed_types)) {
            $this->allowed_types[] = 'webp';
        }
        if (!parent::do_upload($field)) { return false; }
        require_once dirname(__DIR__) . '/helpers/upload_optimization_helper.php';
        require_once __DIR__ . '/Upload_optimizer.php';
        $source = $this->upload_path . $this->file_name;
        // Favicons remain in their original format for browser compatibility.
        if (stripos($field, 'fav') !== false || stripos($field, 'icon') !== false) { return true; }
        $profile = preg_match('~(?:student|staff|teacher)_images~', $this->upload_path) ? 'photo' : 'content';
        try {
            $optimizer = new Upload_optimizer(array(), 'school_upload_stage');
            $result = $optimizer->optimize($source, $profile);
            if ($result['converted']) {
                $name = pathinfo($this->file_name, PATHINFO_FILENAME) . '-' . bin2hex(random_bytes(6)) . '.' . $result['extension'];
                $destination = $this->upload_path . $name;
                if (@rename($result['path'], $destination)) {
                    // The original is the just-uploaded file, not a pre-existing referenced asset.
                    @unlink($source);
                    $this->file_name = $name;
                    $this->orig_name = $name;
                    $this->file_ext = '.' . $result['extension'];
                    $this->file_type = $result['mime'];
                    $this->file_size = round(filesize($destination) / 1024, 2);
                    $this->set_image_properties($destination);
                    if ($result['mime'] === 'image/webp') { $this->image_type = 'webp'; }
                } else { @unlink($result['path']); }
            }
        } catch (Throwable $error) {
            log_message('error', 'Upload optimization failed: ' . $error->getMessage());
        }
        school_upload_stage('saving');
        if ($this->file_type === 'image/webp') { $this->image_type = 'webp'; }
        return true;
    }

    public function is_image()
    {
        return $this->file_type === 'image/webp' || parent::is_image();
    }

    public function is_allowed_filetype($ignore_mime = false)
    {
        if (strtolower($this->file_ext) === '.webp') {
            $info = @getimagesize($this->file_temp);
            if (!$info || $info['mime'] !== 'image/webp') { return false; }
        }
        return parent::is_allowed_filetype($ignore_mime);
    }
}
