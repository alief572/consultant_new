<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Activity_log extends Admin_Controller
{
    protected $viewPermission = 'Activity_Log.View';

    public function __construct()
    {
        parent::__construct();

        $this->load->model('activity_log/activity_log_model');
    }

    public function index()
    {
        $this->auth->restrict($this->viewPermission);

        $ref_table = (string) $this->input->get('ref_table');
        $ref_id = (string) $this->input->get('ref_id');
        $ada_ref = $ref_table !== '' && $ref_id !== '';

        $this->template->set('pilihan', $this->activity_log_model->get_pilihan_filter());
        $this->template->set('ref', $ada_ref ? [
            'ref_table' => $ref_table,
            'ref_id' => $ref_id,
            'nama' => $this->activity_log_model->get_nama_ref($ref_table, $ref_id)
        ] : null);
        $this->template->page_icon('fa fa-history');
        $this->template->title('Activity Log');
        $this->template->render('index');
    }

    public function get_data()
    {
        if (!$this->boleh_lihat()) {
            return;
        }

        $filter = [];
        foreach (['ref_table', 'ref_id', 'modul', 'aksi', 'pengguna', 'dari', 'sampai', 'cari'] as $key) {
            $nilai = $this->input->post($key);
            $filter[$key] = is_string($nilai) ? trim($nilai) : '';
        }

        $length = min(max((int) $this->input->post('length'), 1), 100);
        $start = max((int) $this->input->post('start'), 0);
        $hasil = $this->activity_log_model->get_daftar($filter, $length, $start);

        $this->kirim_json([
            'draw' => (int) $this->input->post('draw'),
            'recordsTotal' => $hasil['total'],
            'recordsFiltered' => $hasil['total'],
            'data' => $hasil['data']
        ]);
    }

    public function detail($id = 0)
    {
        if (!$this->boleh_lihat()) {
            return;
        }

        $log = $this->activity_log_model->get_detail((int) $id);
        if ($log === null) {
            $this->kirim_json(['pesan' => 'Catatan tidak ditemukan.'], 404);
            return;
        }

        $this->kirim_json($log);
    }

    private function boleh_lihat()
    {
        if ($this->auth->has_permission($this->viewPermission)) {
            return true;
        }

        $this->kirim_json(['pesan' => 'Anda tidak punya akses ke Activity Log.'], 403);
        return false;
    }

    private function kirim_json($data, $status = 200)
    {
        $this->output
            ->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
