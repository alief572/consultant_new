<?php

/**
 * ------------------------------------------------------------------------
 * Class Name : Master Biaya
 * ------------------------------------------------------------------------
 *
 * @author     DandoRidwanto
 * @copyright  2018
 *
 * Last Update : Monday, 23 June 2018
 *
 */
// awd
class Master_biaya extends Admin_Controller
{
    protected $viewPermission     = 'Master_Biaya.View';
    protected $addPermission      = 'Master_Biaya.Add';
    protected $managePermission = 'Master_Biaya.Manage';
    protected $deletePermission = 'Master_Biaya.Delete';

    protected $gl;

    function __construct()
    {
        parent::__construct();
        $this->output->set_header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        $this->output->set_header("Cache-Control: no-store, no-cache, must-revalidate");
        $this->output->set_header("Cache-Control: post-check=0, pre-check=0", false);
        $this->output->set_header("Pragma: no-cache");

        $this->load->model(array('Master_biaya/Master_biaya_model'));
        $this->gl = $this->load->database('gl_sendigs', true);
    }

    public function index()
    {
        $this->auth->restrict($this->viewPermission);

        $get_biaya = $this->db->get_where('kons_master_biaya', ['deleted_by' => null])->result();

        $this->template->title('Master Biaya');
        $this->template->render('index');
    }

    public function add()
    {
        $this->auth->restrict($this->addPermission);
        $get_coa = $this->Master_biaya_model->get_coa_all();

        $this->template->set('data_biaya', null);
        $this->template->set('list_coa', $get_coa);
        $this->template->render('form');
    }

    public function edit()
    {
        $this->auth->restrict($this->managePermission);
        $id = $this->input->post('id');

        $get_biaya = $this->db->get_where('kons_master_biaya', ['id' => $id])->row();
        $get_coa = $this->Master_biaya_model->get_coa_all();

        $this->template->set('data_biaya', $get_biaya);
        $this->template->set('list_coa', $get_coa);
        $this->template->render('form');
    }

    public function save_biaya()
    {
        $post = $this->input->post();

        $this->auth->restrict(($post['id'] ?? '') == '' ? $this->addPermission : $this->managePermission);

        // Nama tampil tanpa escape di banyak view lain (termasuk string JS), jadi karakter ini ditolak di sumbernya.
        $nama = $post['nm_biaya'] ?? '';
        if (!is_string($nama) || trim($nama) === '' || preg_match('/[<>"\'\\\\\r\n]/', $nama)) {
            echo json_encode(['status' => 0, 'pesan' => 'Nama wajib diisi dan tidak boleh mengandung < > " \' \\ atau baris baru.']);
            return;
        }

        $get_coa = $this->gl->get_where('coa_master', ['no_perkiraan' => $post['coa']])->row();

        if (!$get_coa) {
            echo json_encode(['status' => 0, 'pesan' => 'COA tidak ditemukan.']);
            return;
        }

        if (!in_array($post['tipe_biaya'] ?? '', ['1', '2'], true)) {
            echo json_encode(['status' => 0, 'pesan' => 'Tipe biaya tidak valid.']);
            return;
        }

        $nm_coa = $get_coa->nama;

        $data = [
            'nm_biaya' => $post['nm_biaya'],
            'tipe_biaya' => $post['tipe_biaya'],
            'no_coa' => $post['coa'],
            'nm_coa' => $nm_coa
        ];

        $this->db->trans_begin();

        if ($post['id'] == '') {
            $this->db->insert('kons_master_biaya', $data + [
                'input_by' => $this->auth->user_id(),
                'input_date' => date('Y-m-d H:i:s')
            ]);
            $id = $this->db->insert_id();

            $tercatat = write_log('Master Biaya', 'Tambah', 'Biaya ditambahkan', ['new' => $data], 'kons_master_biaya', $id, $data['nm_biaya']);

            if (!$tercatat || $this->db->trans_status() === false) {
                $this->db->trans_rollback();

                $valid = 0;
                $pesan = 'Gagal menyimpan data, silakan coba lagi!';
            } else {
                $this->db->trans_commit();

                $valid = 1;
                $pesan = 'Data biaya berhasil disimpan.';
            }
        } else {
            $lama = $this->db->get_where('kons_master_biaya', ['id' => $post['id']])->row_array();

            $this->db->update('kons_master_biaya', $data + [
                'updated_by' => $this->auth->user_id(),
                'updated_date' => date('Y-m-d H:i:s')
            ], [
                'id' => $post['id']
            ]);

            $tercatat = $lama && write_log('Master Biaya', 'Ubah', 'Biaya diubah', ['old' => $lama, 'new' => $data], 'kons_master_biaya', $post['id'], $data['nm_biaya']);

            if (!$tercatat || $this->db->trans_status() === false) {
                $this->db->trans_rollback();

                $valid = 0;
                $pesan = 'Gagal memperbarui data, silakan coba lagi!';
            } else {
                $this->db->trans_commit();

                $valid = 1;
                $pesan = 'Data biaya berhasil diperbarui.';
            }
        }

        echo json_encode([
            'status' => $valid,
            'pesan' => $pesan
        ]);
    }

    public function get_data_biaya()
    {
        $this->auth->restrict($this->viewPermission);
        $this->Master_biaya_model->get_data_biaya();
    }

    public function del_biaya()
    {
        $this->auth->restrict($this->deletePermission);
        $id = $this->input->post('id');

        $this->db->trans_begin();

        $lama = $this->db->get_where('kons_master_biaya', ['id' => $id])->row_array();

        $this->db->update('kons_master_biaya', ['deleted_by' => $this->auth->user_id(), 'deleted_date' => date('Y-m-d H:i:s')], ['id' => $id]);

        $tercatat = $lama && write_log('Master Biaya', 'Hapus', 'Biaya dihapus', ['old' => $lama], 'kons_master_biaya', $id, $lama['nm_biaya']);

        if (!$tercatat || $this->db->trans_status() === false) {
            $this->db->trans_rollback();

            $valid = 0;
            $pesan = 'Gagal menghapus data, silakan coba lagi!';
        } else {
            $this->db->trans_commit();

            $valid = 1;
            $pesan = 'Data biaya berhasil dihapus.';
        }

        echo json_encode([
            'status' => $valid,
            'pesan' => $pesan
        ]);
    }
}
