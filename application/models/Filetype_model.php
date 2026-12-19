<?php

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Filetype_model extends MY_Model
{

    public function __construct()
    {
        parent::__construct();

    }

    public function get($id = null)
    {
        $this->db->select()->from('filetypes');

        $query = $this->db->get();

        $row = $query->row();
        // Add WebP alongside enabled raster image types without changing saved policy.
        if ($row) {
            foreach (array('image', 'file') as $prefix) {
                $extension = $prefix . '_extension';
                $mime = $prefix . '_mime';
                if (isset($row->$extension, $row->$mime)
                    && preg_match('/(?:^|,)\s*(?:jpg|jpeg|png)\s*(?:,|$)/i', $row->$extension)) {
                    $row->$extension .= ',webp';
                    $row->$mime .= ',image/webp';
                }
            }
        }
        return $row;

    }

    public function add($data)
    {

        $q = $this->db->get('filetypes');

        if ($q->num_rows() > 0) {
            $row = $q->row();
            $this->db->where('id', $row->id);
            $this->db->update('filetypes', $data);
        } else {

            $this->db->insert('filetypes', $data);
        }
    }

}
