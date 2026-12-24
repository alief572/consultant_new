<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/*
 * @author Harboens
 * @copyright Copyright (c) 2020
 *
 * This is controller for Pengajuan Rutin
 */

$status = array();
class Expense_report_project extends Admin_Controller
{
    //Permission
    protected $viewPermission     = 'Expense_Report_Project.View';
    protected $addPermission      = 'Expense_Report_Project.Add';
    protected $managePermission = 'Expense_Report_Project.Manage';
    protected $deletePermission = 'Expense_Report_Project.Delete';

    protected $accounting;
    protected $sendigs;

    public function __construct()
    {
        parent::__construct();
        $this->template->title('Expense Report Project');
        $this->template->page_icon('fa fa-cubes');
        $this->load->library('upload');
        $this->load->model(array('Expense_report_project/Expense_report_project_model'));
        date_default_timezone_set('Asia/Bangkok');

        $this->accounting = $this->load->database('gl_sendigs', true);
        $this->sendigs = $this->load->database('sendigs_finance', true);
        $this->load->library('expense_project_settlement');
    }

    // View Page Function

    public function pick_spk()
    {
        $this->auth->restrict($this->viewPermission);
        $this->template->title('Pilih SPK Proyek');
        $this->template->render('pick_spk');
    }

    public function index()
    {
        $this->auth->restrict($this->viewPermission);
        $isAdmin = $this->auth->is_admin();
        $this->template->set('returns', $this->expense_project_settlement->listing($this->auth->user_id(), $isAdmin));
        $this->template->set('reimbursements', $this->expense_project_settlement->monitoring($this->auth->user_id()));
        $this->template->title('Expense Report Project');
        $this->template->render('index');
    }

    public function add($id_spk_budgeting)
    {
        $id_spk_budgeting = urldecode($id_spk_budgeting);
        $id_spk_budgeting = str_replace('|', '/', $id_spk_budgeting);

        $this->db->select('a.*, b.nm_sales, b.waktu_from, b.waktu_to, c.nm_paket as nama_project');
        $this->db->from('kons_tr_spk_budgeting a');
        $this->db->join('kons_tr_spk_penawaran b', 'b.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join('kons_master_konsultasi_header c', 'c.id_konsultasi_h = a.id_project', 'left');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budgeting = $this->db->get()->row();

        $budget_subcont = 0;
        $this->db->select('a.mandays_subcont_final, a.mandays_rate_subcont_final');
        $this->db->from('kons_tr_spk_budgeting_aktifitas a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_subcont = $this->db->get()->result();

        foreach ($get_budget_subcont as $item) {
            $budget_subcont += ($item->mandays_rate_subcont_final * $item->mandays_subcont_final);
        }

        $this->db->select('SUM(b.budget_tambahan) as total_ovb_subcont');
        $this->db->from('kons_tr_kasbon_req_ovb_subcont_header a');
        $this->db->join('kons_tr_kasbon_req_ovb_subcont_detail b', 'b.id_request_ovb = a.id_request_ovb', 'left');
        $this->db->where('a.tipe', 1);
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_ovb_subcont = $this->db->get()->row();
        $budget_subcont += $get_budget_ovb_subcont->total_ovb_subcont;

        $this->db->select('SUM(a.total_final) as budget_akomodasi');
        $this->db->from('kons_tr_spk_budgeting_akomodasi a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_akomodasi = $this->db->get()->row();
        $budget_akomodasi = $get_budget_akomodasi->budget_akomodasi;

        $this->db->select('SUM(b.budget_tambahan) as total_ovb_akomodasi');
        $this->db->from('kons_tr_kasbon_req_ovb_akomodasi_header a');
        $this->db->join('kons_tr_kasbon_req_ovb_akomodasi_detail b', 'b.id_request_ovb = a.id_request_ovb', 'left');
        $this->db->where('a.tipe', 2);
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_ovb_akomodasi = $this->db->get()->row();
        $budget_akomodasi += $get_budget_ovb_akomodasi->total_ovb_akomodasi;

        $this->db->select('SUM(a.total_final) as budget_others');
        $this->db->from('kons_tr_spk_budgeting_others a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_others = $this->db->get()->row();
        $budget_others = $get_budget_others->budget_others;

        $this->db->select('SUM(b.budget_tambahan) as total_ovb_others');
        $this->db->from('kons_tr_kasbon_req_ovb_others_header a');
        $this->db->join('kons_tr_kasbon_req_ovb_others_detail b', 'b.id_request_ovb = a.id_request_ovb', 'left');
        $this->db->where('a.tipe', 3);
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_ovb_others = $this->db->get()->row();
        $budget_others += $get_budget_ovb_others->total_ovb_others;

        $this->db->select('SUM(a.total_final) as budget_lab');
        $this->db->from('kons_tr_spk_budgeting_lab a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_lab = $this->db->get()->row();
        $budget_lab = $get_budget_lab->budget_lab;

        $this->db->select('SUM(b.budget_tambahan) as total_ovb_lab');
        $this->db->from('kons_tr_kasbon_req_ovb_lab_header a');
        $this->db->join('kons_tr_kasbon_req_ovb_lab_detail b', 'b.id_request_ovb = a.id_request_ovb', 'left');
        $this->db->where('a.tipe', 4);
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_ovb_lab = $this->db->get()->row();
        $budget_lab += $get_budget_ovb_lab->total_ovb_lab;

        $this->db->select('SUM(a.total_final) as budget_subcont_tenaga_ahli');
        $this->db->from('kons_tr_spk_budgeting_subcont_tenaga_ahli a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_subcont_tenaga_ahli = $this->db->get()->row();
        $budget_subcont_tenaga_ahli = $get_budget_subcont_tenaga_ahli->budget_subcont_tenaga_ahli;

        $this->db->select('SUM(b.budget_tambahan) as total_ovb_subcont_tenaga_ahli');
        $this->db->from('kons_tr_kasbon_req_ovb_subcont_tenaga_ahli_header a');
        $this->db->join('kons_tr_kasbon_req_ovb_subcont_tenaga_ahli_detail b', 'b.id_request_ovb = a.id_request_ovb', 'left');
        $this->db->where('a.tipe', 5);
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_ovb_subcont_tenaga_ahli = $this->db->get()->row();
        $budget_subcont_tenaga_ahli += $get_budget_ovb_subcont_tenaga_ahli->total_ovb_subcont_tenaga_ahli;

        $this->db->select('SUM(a.total_final) as budget_subcont_perusahaan');
        $this->db->from('kons_tr_spk_budgeting_subcont_perusahaan a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_subcont_perusahaan = $this->db->get()->row();
        $budget_subcont_perusahaan = $get_budget_subcont_perusahaan->budget_subcont_perusahaan;

        $this->db->select('SUM(b.budget_tambahan) as total_ovb_subcont_perusahaan');
        $this->db->from('kons_tr_kasbon_req_ovb_subcont_perusahaan_header a');
        $this->db->join('kons_tr_kasbon_req_ovb_subcont_perusahaan_detail b', 'b.id_request_ovb = a.id_request_ovb', 'left');
        $this->db->where('a.tipe', 6);
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_ovb_subcont_perusahaan = $this->db->get()->row();
        $budget_subcont_perusahaan += $get_budget_ovb_subcont_perusahaan->total_ovb_subcont_perusahaan;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_subcont');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('b.deleted_at IS NULL');
        $this->db->where('a.tipe', 1);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_subcont = $this->db->get()->row();

        $nilai_kasbon_on_proses = $get_expense_subcont->ttl_expense_subcont;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_akomodasi');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('b.deleted_at IS NULL');
        $this->db->where('a.tipe', 2);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_akomodasi = $this->db->get()->row();

        $nilai_kasbon_on_proses_akomodasi = $get_expense_akomodasi->ttl_expense_akomodasi;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_others');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('b.deleted_at IS NULL');
        $this->db->where('a.tipe', 3);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_others = $this->db->get()->row();

        $nilai_kasbon_on_proses_others = $get_expense_others->ttl_expense_others;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_lab');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('b.deleted_at IS NULL');
        $this->db->where('a.tipe', 4);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_lab = $this->db->get()->row();

        $nilai_kasbon_on_proses_lab = $get_expense_lab->ttl_expense_lab;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_subcont_tenaga_ahli');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('b.deleted_at IS NULL');
        $this->db->where('a.tipe', 5);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_subcont_tenaga_ahli = $this->db->get()->row();

        $nilai_kasbon_on_proses_subcont_tenaga_ahli = $get_expense_subcont_tenaga_ahli->ttl_expense_subcont_tenaga_ahli;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_subcont_perusahaan');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('b.deleted_at IS NULL');
        $this->db->where('a.tipe', 6);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_subcont_perusahaan = $this->db->get()->row();

        $nilai_kasbon_on_proses_subcont_perusahaan = $get_expense_subcont_perusahaan->ttl_expense_subcont_perusahaan;

        $data = [
            'list_budgeting' => $get_budgeting,
            'budget_subcont' => $budget_subcont,
            'budget_akomodasi' => $budget_akomodasi,
            'budget_others' => $budget_others,
            'budget_lab' => $budget_lab,
            'budget_subcont_tenaga_ahli' => $budget_subcont_tenaga_ahli,
            'budget_subcont_perusahaan' => $budget_subcont_perusahaan,
            'nilai_kasbon_on_proses' => $nilai_kasbon_on_proses,
            'nilai_kasbon_on_proses_akomodasi' => $nilai_kasbon_on_proses_akomodasi,
            'nilai_kasbon_on_proses_others' => $nilai_kasbon_on_proses_others,
            'nilai_kasbon_on_proses_lab' => $nilai_kasbon_on_proses_lab,
            'nilai_kasbon_on_proses_subcont_tenaga_ahli' => $nilai_kasbon_on_proses_subcont_tenaga_ahli,
            'nilai_kasbon_on_proses_subcont_perusahaan' => $nilai_kasbon_on_proses_subcont_perusahaan
        ];

        $this->template->set($data);
        $this->template->render('add');
    }

    public function view($id_spk_budgeting)
    {
        $id_spk_budgeting = urldecode($id_spk_budgeting);
        $id_spk_budgeting = str_replace('|', '/', $id_spk_budgeting);

        $this->db->select('a.*, b.nm_sales, b.waktu_from, b.waktu_to');
        $this->db->from('kons_tr_spk_budgeting a');
        $this->db->join('kons_tr_spk_penawaran b', 'b.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budgeting = $this->db->get()->row();

        $budget_subcont = 0;
        $this->db->select('a.mandays_subcont_final, a.mandays_rate_subcont_final');
        $this->db->from('kons_tr_spk_budgeting_aktifitas a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_subcont = $this->db->get()->result();

        foreach ($get_budget_subcont as $item) {
            $budget_subcont += ($item->mandays_rate_subcont_final * $item->mandays_subcont_final);
        }

        $this->db->select('SUM(a.total_final) as budget_akomodasi');
        $this->db->from('kons_tr_spk_budgeting_akomodasi a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_akomodasi = $this->db->get()->row();
        $budget_akomodasi = $get_budget_akomodasi->budget_akomodasi;

        $this->db->select('SUM(b.budget_tambahan) as total_ovb_akomodasi');
        $this->db->from('kons_tr_kasbon_req_ovb_akomodasi_header a');
        $this->db->join('kons_tr_kasbon_req_ovb_akomodasi_detail b', 'b.id_request_ovb = a.id_request_ovb', 'left');
        $this->db->where('a.tipe', 2);
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_ovb_akomodasi = $this->db->get()->row();
        $budget_akomodasi += $get_budget_ovb_akomodasi->total_ovb_akomodasi;

        $this->db->select('SUM(a.total_final) as budget_others');
        $this->db->from('kons_tr_spk_budgeting_others a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_others = $this->db->get()->row();
        $budget_others = $get_budget_others->budget_others;

        $this->db->select('SUM(b.budget_tambahan) as total_ovb_others');
        $this->db->from('kons_tr_kasbon_req_ovb_others_header a');
        $this->db->join('kons_tr_kasbon_req_ovb_others_detail b', 'b.id_request_ovb = a.id_request_ovb', 'left');
        $this->db->where('a.tipe', 3);
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_ovb_others = $this->db->get()->row();
        $budget_others += $get_budget_ovb_others->total_ovb_others;

        $this->db->select('SUM(a.total_final) as budget_lab');
        $this->db->from('kons_tr_spk_budgeting_lab a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_lab = $this->db->get()->row();
        $budget_lab = $get_budget_lab->budget_lab;

        $this->db->select('SUM(b.budget_tambahan) as total_ovb_lab');
        $this->db->from('kons_tr_kasbon_req_ovb_lab_header a');
        $this->db->join('kons_tr_kasbon_req_ovb_lab_detail b', 'b.id_request_ovb = a.id_request_ovb', 'left');
        $this->db->where('a.tipe', 4);
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_ovb_lab = $this->db->get()->row();
        $budget_lab += $get_budget_ovb_lab->total_ovb_lab;

        $this->db->select('SUM(a.total_final) as budget_subcont_tenaga_ahli');
        $this->db->from('kons_tr_spk_budgeting_subcont_tenaga_ahli a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_subcont_tenaga_ahli = $this->db->get()->row();
        $budget_subcont_tenaga_ahli = $get_budget_subcont_tenaga_ahli->budget_subcont_tenaga_ahli;

        $this->db->select('SUM(b.budget_tambahan) as total_ovb_subcont_tenaga_ahli');
        $this->db->from('kons_tr_kasbon_req_ovb_subcont_tenaga_ahli_header a');
        $this->db->join('kons_tr_kasbon_req_ovb_subcont_tenaga_ahli_detail b', 'b.id_request_ovb = a.id_request_ovb', 'left');
        $this->db->where('a.tipe', 5);
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_budget_ovb_subcont_tenaga_ahli = $this->db->get()->row();
        $budget_subcont_tenaga_ahli += $get_budget_ovb_subcont_tenaga_ahli->total_ovb_subcont_tenaga_ahli;

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_subcont a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_kasbon_subcont = $this->db->get()->result();

        $nilai_kasbon_on_proses = 0;
        foreach ($get_kasbon_subcont as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses += $item->total_pengajuan;
            }
        }

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_akomodasi a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_kasbon_akomodasi = $this->db->get()->result();

        $nilai_kasbon_on_proses_akomodasi = 0;
        foreach ($get_kasbon_akomodasi as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses_akomodasi += $item->total_pengajuan;
            }
        }

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_others a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_kasbon_others = $this->db->get()->result();

        $nilai_kasbon_on_proses_others = 0;
        foreach ($get_kasbon_others as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses_others += $item->total_pengajuan;
            }
        }

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_lab a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_kasbon_lab = $this->db->get()->result();

        $nilai_kasbon_on_proses_lab = 0;
        foreach ($get_kasbon_lab as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses_lab += $item->total_pengajuan;
            }
        }

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_subcont_tenaga_ahli a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $get_kasbon_subcont_tenaga_ahli = $this->db->get()->result();

        $nilai_kasbon_on_proses_subcont_tenaga_ahli = 0;
        foreach ($get_kasbon_subcont_tenaga_ahli as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses_subcont_tenaga_ahli += $item->total_pengajuan;
            }
        }

        $data = [
            'list_budgeting' => $get_budgeting,
            'budget_subcont' => $budget_subcont,
            'budget_akomodasi' => $budget_akomodasi,
            'budget_others' => $budget_others,
            'budget_lab' => $budget_lab,
            'budget_subcont_tenaga_ahli' => $budget_subcont_tenaga_ahli,
            'nilai_kasbon_on_proses' => $nilai_kasbon_on_proses,
            'nilai_kasbon_on_proses_akomodasi' => $nilai_kasbon_on_proses_akomodasi,
            'nilai_kasbon_on_proses_others' => $nilai_kasbon_on_proses_others,
            'nilai_kasbon_on_proses_lab' => $nilai_kasbon_on_proses_lab,
            'nilai_kasbon_on_proses_subcont_tenaga_ahli' => $nilai_kasbon_on_proses_subcont_tenaga_ahli
        ];

        $this->template->set($data);
        $this->template->render('view');
    }

    // Hanya item yang diajukan di kasbon (atau sudah punya realisasi) yang ditampilkan.
    // "no" diurutkan ulang karena JavaScript di view me-loop 1..jumlah baris.
    private function filterItemDiajukan(array $items, array $expense = [])
    {
        $hasil = [];
        foreach ($items as $item) {
            $diajukan = $item['qty_kasbon'] > 0 && $item['nominal_kasbon'] > 0;
            $terpakai = ($expense[$item['id_detail_kasbon']]['qty_expense'] ?? 0) > 0;
            if ($diajukan || $terpakai) {
                $item['no'] = count($hasil) + 1;
                $hasil[] = $item;
            }
        }

        return $hasil;
    }

    public function add_expense_subcont($id_header)
    {
        $id_header = urldecode($id_header);
        $id_header = str_replace('|', '/', $id_header);

        $get_kasbon_header = $this->db->get_where('kons_tr_kasbon_project_header a', ['a.id' => $id_header])->row();
        $get_penawaran = $this->db->get_where('kons_tr_penawaran', ['id_quotation' => $get_kasbon_header->id_penawaran])->row();
        $get_company = $this->db->get_where('kons_tr_company', ['id' => $get_penawaran->company])->row();

        $this->db->select('a.*, b.nm_sales, b.waktu_from, b.waktu_to, c.nm_paket');
        $this->db->from('kons_tr_spk_budgeting a');
        $this->db->join('kons_tr_spk_penawaran b', 'b.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join('kons_master_konsultasi_header c', 'c.id_konsultasi_h = a.id_project', 'left');
        $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
        $get_spk_budgeting = $this->db->get()->row();

        $this->sendigs->select('a.id, a.rekening, a.nama, a.coa_bank, b.nama_bank');
        $this->sendigs->from('ms_bank a');
        $this->sendigs->join('list_bank b', 'b.id = a.bank');
        $this->sendigs->where('a.deleted', '0');
        $get_bank = $this->sendigs->get()->result();

        $id_company = (!empty($get_company)) ? $get_company->id : '';
        $nm_company = (!empty($get_company)) ? $get_company->nm_company : '';

        $datalist_item = [];

        if ($get_kasbon_header->tipe == 1) {

            $this->db->select('a.*');
            $this->db->from('kons_tr_spk_budgeting_aktifitas a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_aktifitas', 'asc');
            $get_list_subcont = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_subcont as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_aktifitas', $item->id_aktifitas);
                $this->db->where('a.custom_subcont', 0);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_aktifitas,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_ovb_subcont a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_subcont_custom = $this->db->get()->result();

            foreach ($get_list_subcont_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_aktifitas', $item->id);
                $this->db->where('a.custom_subcont', 1);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }
        }

        if ($get_kasbon_header->tipe == 2) {
            $this->db->select('a.*, b.nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_akomodasi a');
            $this->db->join('kons_master_biaya b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_akomodasi = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_akomodasi a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_akomodasi_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_akomodasi as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_akomodasi a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_akomodasi', $item->id_akomodasi);
                $this->db->where('a.custom_akomodasi', 0);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_akomodasi_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_akomodasi a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_akomodasi', $item->id);
                $this->db->where('a.custom_akomodasi', 1);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }
        }

        if ($get_kasbon_header->tipe == 3) {
            $this->db->select('a.*, b.nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_others a');
            $this->db->join('kons_master_biaya b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_others = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_others a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_others_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_others as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_others a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_others', $item->id_others);
                $this->db->where('a.custom_others', 0);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_others_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_others a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_others', $item->id);
                $this->db->where('a.custom_others', 1);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }
        }

        if ($get_kasbon_header->tipe == 4) {
            $this->db->select('a.*, b.isu_lingkungan as nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_lab a');
            $this->db->join('kons_master_lab b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_lab = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_lab a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_lab_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_lab as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_lab a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_lab', $item->id_lab);
                $this->db->where('a.custom_lab', 0);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_lab_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_lab a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_lab', $item->id);
                $this->db->where('a.custom_lab', 1);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }
        }

        if ($get_kasbon_header->tipe == 5) {
            $this->db->select('a.*, b.nm_biaya as nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_subcont_tenaga_ahli a');
            $this->db->join('kons_master_tenaga_ahli b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_subcont_tenaga_ahli = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_subcont_tenaga_ahli a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_subcont_tenaga_ahli_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_subcont_tenaga_ahli as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont_tenaga_ahli a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_subcont', $item->id_subcont);
                $this->db->where('a.custom_subcont_tenaga_ahli', 0);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_subcont_tenaga_ahli_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont_tenaga_ahli a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_subcont', $item->id);
                $this->db->where('a.custom_subcont_tenaga_ahli', 1);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }
        }

        if ($get_kasbon_header->tipe == 6) {
            $this->db->select('a.*, b.nm_biaya as nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_subcont_perusahaan a');
            $this->db->join('kons_master_subcont_perusahaan b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_subcont_perusahaan = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_subcont_perusahaan a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_subcont_perusahaan_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_subcont_perusahaan as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont_perusahaan a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_subcont', $item->id_subcont);
                $this->db->where('a.custom_subcont_perusahaan', 0);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_subcont_perusahaan_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont_perusahaan a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_subcont', $item->id);
                $this->db->where('a.custom_subcont_perusahaan', 1);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }
        }

        $this->sendigs->select('a.id, a.rekening, a.nama, a.coa_bank, b.nama_bank');
        $this->sendigs->from('ms_bank a');
        $this->sendigs->join('list_bank b', 'b.id = a.bank', 'left');
        $this->sendigs->where('a.deleted', '0');
        $get_bank_acc = $this->sendigs->get()->result();

        $list_jurnal_pph21 = $this->Expense_report_project_model->list_jurnal_pph21($id_header);

        $data = [
            'datalist_item' => $this->filterItemDiajukan($datalist_item),
            'id_spk_budgeting' => $get_kasbon_header->id_spk_budgeting,
            'id_header' => $id_header,
            'id_spk_penawaran' => $get_kasbon_header->id_spk_penawaran,
            'id_penawaran' => $get_kasbon_header->id_penawaran,
            'tipe' => $get_kasbon_header->tipe,
            'data_bank' => $get_bank,
            'list_bank' => $get_bank_acc,
            'list_jurnal_pph21' => $list_jurnal_pph21,
            'list_budgeting' => $get_spk_budgeting,
            'preview_expense_id' => $this->Expense_report_project_model->preview_id_expense_report_header('format_expense')
        ];

        $this->template->set($data);
        $this->template->render('add_expense_subcont');
    }

    public function edit_expense_subcont($id_header)
    {
        $id_header = urldecode($id_header);
        $id_header = str_replace('|', '/', $id_header);

        $this->db->select('a.*');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->where('a.id_header', $id_header);
        $get_header = $this->db->get()->row();

        if ($get_header && $this->expense_project_settlement->isNew((array) $get_header)) {
            $this->auth->restrict($this->viewPermission);
            $allowManage = $this->auth->is_admin() || has_permission($this->managePermission);
            if (!$allowManage && (string) $get_header->created_by !== (string) $this->auth->user_id()) {
                show_error('Laporan tidak dapat diakses.', 403);
                return;
            }
            try {
                $this->expense_project_settlement->assertEditable((array) $get_header, $this->auth->user_id(), $allowManage);
            } catch (Throwable $error) {
                show_error(html_escape($error->getMessage()), 403);
                return;
            }
        }


        $this->db->select('a.*');
        $this->db->from('kons_tr_expense_report_bukti_pengembalian a');
        $this->db->where('a.id_header_expense', $get_header->id);
        $get_bukti_pengembalian = $this->db->get()->result();

        $this->db->select('a.*');
        $this->db->from('kons_tr_bukti_penggunaan_expense a');
        $this->db->where('a.id_header_expense', $get_header->id);
        $get_bukti_penggunaan = $this->db->get()->result();

        $list_bukti_penggunaan_by_detail = [];
        if (!empty($get_bukti_penggunaan)) {
            foreach ($get_bukti_penggunaan as $bp) {
                $list_bukti_penggunaan_by_detail[$bp->id_detail_kasbon][] = $bp;
            }
        }

        $this->sendigs->select('a.id, a.rekening, a.nama, a.coa_bank, b.nama_bank');
        $this->sendigs->from('ms_bank a');
        $this->sendigs->join('list_bank b', 'b.id = a.bank');
        $this->sendigs->where('a.deleted', '0');
        $get_bank = $this->sendigs->get()->result();

        $get_kasbon_header = $this->db->get_where('kons_tr_kasbon_project_header a', ['a.id' => $id_header])->row();

        $this->db->select('a.*, b.nm_sales, b.waktu_from, b.waktu_to, c.nm_paket');
        $this->db->from('kons_tr_spk_budgeting a');
        $this->db->join('kons_tr_spk_penawaran b', 'b.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join('kons_master_konsultasi_header c', 'c.id_konsultasi_h = a.id_project', 'left');
        $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
        $get_spk_budgeting = $this->db->get()->row();

        $datalist_item = [];
        $datalist_item_expense = [];

        if ($get_kasbon_header->tipe == 1) {
            $this->db->select('a.*');
            $this->db->from('kons_tr_spk_budgeting_aktifitas a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_aktifitas', 'asc');
            $get_list_subcont = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_subcont a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_subcont_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_subcont as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_aktifitas', $item->id_aktifitas);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_aktifitas,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_subcont_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_aktifitas', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        if ($get_kasbon_header->tipe == 2) {
            $this->db->select('a.*, b.nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_akomodasi a');
            $this->db->join('kons_master_biaya b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_akomodasi = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_akomodasi a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_akomodasi_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_akomodasi as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_akomodasi a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_akomodasi', $item->id_akomodasi);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_akomodasi_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_akomodasi a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_akomodasi', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        if ($get_kasbon_header->tipe == 3) {
            $this->db->select('a.*, b.nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_others a');
            $this->db->join('kons_master_biaya b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_others = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_others a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_others_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_others as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_others a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_others', $item->id_others);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_others_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_others a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_others', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        if ($get_kasbon_header->tipe == 4) {
            $this->db->select('a.*, b.isu_lingkungan as nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_lab a');
            $this->db->join('kons_master_lab b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_lab = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_lab a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_lab_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_lab as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_lab a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_lab', $item->id_lab);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_lab_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_lab a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_lab', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        if ($get_kasbon_header->tipe == 5) {
            $this->db->select('a.*, b.nm_biaya as nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_subcont_tenaga_ahli a');
            $this->db->join('kons_master_tenaga_ahli b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_subcont_tenaga_ahli = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_subcont_tenaga_ahli a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_subcont_tenaga_ahli_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_subcont_tenaga_ahli as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont_tenaga_ahli a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_subcont', $item->id_subcont);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_subcont_tenaga_ahli_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont_tenaga_ahli a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_subcont', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        if ($get_kasbon_header->tipe == 6) {
            $this->db->select('a.*, b.nm_biaya as nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_subcont_perusahaan a');
            $this->db->join('kons_master_subcont_perusahaan b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_subcont_perusahaan = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_subcont_perusahaan a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_subcont_perusahaan_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_subcont_perusahaan as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont_perusahaan a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_subcont', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        $list_jurnal_pph21 = $this->Expense_report_project_model->list_jurnal_pph21($id_header);

        $data = [
            'header' => $get_header,
            'list_bukti_pengembalian' => $get_bukti_pengembalian,
            'list_bukti_penggunaan' => $get_bukti_penggunaan,
            'list_bukti_penggunaan_by_detail' => $list_bukti_penggunaan_by_detail,
            'datalist_item' => $this->filterItemDiajukan($datalist_item, $datalist_item_expense),
            'datalist_item_expense' => $datalist_item_expense,
            'id_spk_budgeting' => $get_kasbon_header->id_spk_budgeting,
            'id_header' => $id_header,
            'id_spk_penawaran' => $get_kasbon_header->id_spk_penawaran,
            'id_penawaran' => $get_kasbon_header->id_penawaran,
            'tipe' => $get_kasbon_header->tipe,
            'list_bank' => $get_bank,
            'list_jurnal_pph21' => $list_jurnal_pph21,
            'list_budgeting' => $get_spk_budgeting
        ];

        $this->template->set($data);
        $this->template->render('edit_expense_subcont');
    }

    public function view_expense_subcont($id_header)
    {
        $id_header = urldecode($id_header);
        $id_header = str_replace('|', '/', $id_header);

        $this->db->select('a.*');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->where('a.id_header', $id_header);
        $get_header = $this->db->get()->row();

        if ($get_header && $this->expense_project_settlement->isNew((array) $get_header)) {
            if (!$this->canReadNewReport((array) $get_header)) {
                show_error('Laporan tidak dapat diakses.', 403);
                return;
            }
        }


        $this->db->select('a.*');
        $this->db->from('kons_tr_expense_report_bukti_pengembalian a');
        $this->db->where('a.id_header_expense', $get_header->id);
        $get_bukti_pengembalian = $this->db->get()->result();

        $this->db->select('a.*');
        $this->db->from('kons_tr_bukti_penggunaan_expense a');
        $this->db->where('a.id_header_expense', $get_header->id);
        $get_bukti_penggunaan = $this->db->get()->result();

        $list_bukti_penggunaan_by_detail = [];
        if (!empty($get_bukti_penggunaan)) {
            foreach ($get_bukti_penggunaan as $bp) {
                $list_bukti_penggunaan_by_detail[$bp->id_detail_kasbon][] = $bp;
            }
        }

        $get_kasbon_header = $this->db->get_where('kons_tr_kasbon_project_header a', ['a.id' => $id_header])->row();

        $this->db->select('a.*, b.nm_sales, b.waktu_from, b.waktu_to, c.nm_paket');
        $this->db->from('kons_tr_spk_budgeting a');
        $this->db->join('kons_tr_spk_penawaran b', 'b.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join('kons_master_konsultasi_header c', 'c.id_konsultasi_h = a.id_project', 'left');
        $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
        $get_spk_budgeting = $this->db->get()->row();

        $datalist_item = [];
        $datalist_item_expense = [];

        if ($get_kasbon_header->tipe == 1) {
            $this->db->select('a.*');
            $this->db->from('kons_tr_spk_budgeting_aktifitas a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_aktifitas', 'asc');
            $get_list_subcont = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_subcont a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_subcont_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_subcont as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_aktifitas', $item->id_aktifitas);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_aktifitas,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_subcont_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_aktifitas', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        if ($get_kasbon_header->tipe == 2) {
            $this->db->select('a.*, b.nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_akomodasi a');
            $this->db->join('kons_master_biaya b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_akomodasi = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_akomodasi a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_akomodasi_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_akomodasi as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_akomodasi a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_akomodasi', $item->id_akomodasi);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_akomodasi_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_akomodasi a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_akomodasi', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        if ($get_kasbon_header->tipe == 3) {
            $this->db->select('a.*, b.nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_others a');
            $this->db->join('kons_master_biaya b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_others = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_others a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_others_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_others as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_others a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_others', $item->id_others);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_others_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_others a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_others', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        if ($get_kasbon_header->tipe == 4) {
            $this->db->select('a.*, b.isu_lingkungan as nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_lab a');
            $this->db->join('kons_master_lab b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_lab = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_lab a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_lab_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_lab as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_lab a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_lab', $item->id_lab);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_lab_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_lab a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_lab', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        if ($get_kasbon_header->tipe == 5) {
            $this->db->select('a.*, b.nm_biaya as nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_subcont_tenaga_ahli a');
            $this->db->join('kons_master_tenaga_ahli b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_subcont_tenaga_ahli = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_subcont_tenaga_ahli a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_subcont_tenaga_ahli_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_subcont_tenaga_ahli as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont_tenaga_ahli a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_subcont', $item->id_subcont);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_biaya,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            foreach ($get_list_subcont_tenaga_ahli_custom as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont_tenaga_ahli a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_subcont', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        if ($get_kasbon_header->tipe == 6) {
            $this->db->select('a.*, b.nm_biaya as nm_biaya');
            $this->db->from('kons_tr_spk_budgeting_subcont_perusahaan a');
            $this->db->join('kons_master_subcont_perusahaan b', 'b.id = a.id_item', 'left');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $this->db->order_by('a.id_item', 'asc');
            $get_list_subcont_perusahaan = $this->db->get()->result();

            $this->db->select('a.*');
            $this->db->from('kons_tr_kasbon_custom_subcont_perusahaan a');
            $this->db->where('a.id_spk_budgeting', $get_kasbon_header->id_spk_budgeting);
            $get_list_subcont_perusahaan_custom = $this->db->get()->result();

            $no = 0;
            foreach ($get_list_subcont_perusahaan as $item) {
                $no++;

                $qty_kasbon = 0;
                $nominal_kasbon = 0;
                $total_kasbon = 0;

                $this->db->select('a.*');
                $this->db->from('kons_tr_kasbon_project_subcont_perusahaan a');
                $this->db->where('a.id_header', $id_header);
                $this->db->where('a.id_subcont', $item->id);
                $get_kasbon = $this->db->get()->row();
                if (!empty($get_kasbon)) {
                    $qty_kasbon = $get_kasbon->qty_pengajuan;
                    $nominal_kasbon = $get_kasbon->nominal_pengajuan;
                    $total_kasbon = $get_kasbon->total_pengajuan;
                }

                $datalist_item[] = [
                    'no' => $no,
                    'id_detail_kasbon' => $item->id,
                    'nm_item' => $item->nm_item,
                    'qty_kasbon' => $qty_kasbon,
                    'nominal_kasbon' => $nominal_kasbon,
                    'total_kasbon' => $total_kasbon
                ];
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_detail a');
            $this->db->where('a.id_header_kasbon', $id_header);
            $get_expense_detail = $this->db->get()->result();

            $no = 1;
            foreach ($get_expense_detail as $item) {
                $qty_expense = er_effective_qty($item->qty_expense, $item->id_header_kasbon);
                $datalist_item_expense[$item->id_detail_kasbon] = [
                    'id' => $item->id,
                    'id_detail_kasbon' => $item->id_detail_kasbon,
                    'tipe' => $item->tipe,
                    'qty_expense' => $item->qty_expense,
                    'nominal_expense' => $item->nominal_expense,
                    'keterangan' => $item->keterangan,
                    'total_expense' => ($qty_expense * $item->nominal_expense)
                ];
            }
        }

        $this->sendigs->select('a.id, a.rekening, a.nama, a.coa_bank, b.nama_bank');
        $this->sendigs->from('ms_bank a');
        $this->sendigs->join('list_bank b', 'b.id = a.bank', 'left');
        $this->sendigs->where('a.deleted', '0');
        $get_bank_acc = $this->sendigs->get()->result();

        $list_jurnal_pph21 = $this->Expense_report_project_model->list_jurnal_pph21($id_header);

        $data = [
            'header' => $get_header,
            'list_bukti_pengembalian' => $get_bukti_pengembalian,
            'list_bukti_penggunaan' => $get_bukti_penggunaan,
            'list_bukti_penggunaan_by_detail' => $list_bukti_penggunaan_by_detail,
            'datalist_item' => $this->filterItemDiajukan($datalist_item, $datalist_item_expense),
            'datalist_item_expense' => $datalist_item_expense,
            'id_spk_budgeting' => $get_kasbon_header->id_spk_budgeting,
            'id_header' => $id_header,
            'id_spk_penawaran' => $get_kasbon_header->id_spk_penawaran,
            'id_penawaran' => $get_kasbon_header->id_penawaran,
            'tipe' => $get_kasbon_header->tipe,
            'list_bank' => $get_bank_acc,
            'list_jurnal_pph21' => $list_jurnal_pph21,
            'list_budgeting' => $get_spk_budgeting
        ];

        $this->template->set($data);
        $this->template->render('view_expense_subcont');
    }


    // End Page Function    

    // Get Data Function    

    public function get_data_spk()
    {
        $draw = $this->input->post('draw');
        $start = $this->input->post('start');
        $length = $this->input->post('length');
        $search = $this->input->post('search');


        $this->db->select('a.*, b.nm_sales, b.waktu_from, b.waktu_to, c.nm_paket as nama_project');
        $this->db->from('kons_tr_spk_budgeting a');
        $this->db->join('kons_tr_spk_penawaran b', 'b.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join('kons_master_konsultasi_header c', 'c.id_konsultasi_h = a.id_project', 'left');
        $this->db->join('kons_tr_kasbon_project_header d', 'd.id_spk_budgeting = a.id_spk_budgeting');
        $this->db->where('d.metode_pembayaran', '1');
        $this->db->join('users e', 'e.id_user = d.created_by', 'left');
        $this->db->where('d.sts', 1);
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id_spk_penawaran', $search['value'], 'both');
            $this->db->or_like('a.nm_customer', $search['value'], 'both');
            $this->db->or_like('c.nm_paket', $search['value'], 'both');
            $this->db->or_like('e.nm_lengkap', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->group_by('a.id_spk_penawaran');
        $this->db->order_by('a.create_date', 'desc');
        $this->db->limit($length, $start);

        $get_data = $this->db->get();

        $this->db->select('a.*, b.nm_sales, c.nm_paket as nama_project');
        $this->db->from('kons_tr_spk_budgeting a');
        $this->db->join('kons_tr_spk_penawaran b', 'b.id_spk_penawaran = a.id_spk_penawaran', 'left');
        $this->db->join('kons_master_konsultasi_header c', 'c.id_konsultasi_h = a.id_project', 'left');
        $this->db->join('kons_tr_kasbon_project_header d', 'd.id_spk_budgeting = a.id_spk_budgeting');
        $this->db->where('d.metode_pembayaran', '1');
        $this->db->join('users e', 'e.id_user = d.created_by', 'left');
        $this->db->where('d.sts', 1);
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id_spk_penawaran', $search['value'], 'both');
            $this->db->or_like('a.nm_customer', $search['value'], 'both');
            $this->db->or_like('c.nm_paket', $search['value'], 'both');
            $this->db->or_like('e.nm_lengkap', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->group_by('a.id_spk_penawaran');
        $this->db->order_by('a.create_date', 'desc');

        $get_data_all = $this->db->get();

        $hasil = [];

        $no = (0 + $start);
        foreach ($get_data->result() as $item) {

            $valid_show = 1;

            $count_ttl_kasbon_subcont = $this->db->select('SUM(a.total_pengajuan) as val')->get_where('kons_tr_kasbon_project_subcont a', array('a.id_spk_budgeting' => $item->id_spk_budgeting, 'a.sts' => 1))->row();

            $count_ttl_kasbon_akomodasi = $this->db->select('SUM(a.total_pengajuan) as val')->get_where('kons_tr_kasbon_project_akomodasi a', array('a.id_spk_budgeting' => $item->id_spk_budgeting, 'a.sts' => 1))->row();

            $count_ttl_kasbon_others = $this->db->select('SUM(a.total_pengajuan) as val')->get_where('kons_tr_kasbon_project_others a', array('a.id_spk_budgeting' => $item->id_spk_budgeting, 'a.sts' => 1))->row();

            $count_ttl_kasbon_lab = $this->db->select('SUM(a.total_pengajuan) as val')->get_where('kons_tr_kasbon_project_lab a', array('a.id_spk_budgeting' => $item->id_spk_budgeting, 'a.sts' => 1))->row();

            $count_ttl_kasbon_subcont_tenaga_ahli = $this->db->select('SUM(a.total_pengajuan) as val')->get_where('kons_tr_kasbon_project_subcont_tenaga_ahli a', array('a.id_spk_budgeting' => $item->id_spk_budgeting, 'a.sts' => 1))->row();

            $ttl_kasbon = ($count_ttl_kasbon_subcont->val + $count_ttl_kasbon_akomodasi->val + $count_ttl_kasbon_others->val + $count_ttl_kasbon_lab->val + $count_ttl_kasbon_subcont_tenaga_ahli->val);

            $ttl_expense = 0;

            $get_kasbon = $this->db->get_where('kons_tr_kasbon_project_header', array('id_spk_budgeting' => $item->id_spk_budgeting, 'metode_pembayaran' => '1'))->result();
            foreach ($get_kasbon as $item_kas) {
                $get_expense = $this->db->get_where('kons_tr_expense_report_project_header', array('id_header' => $item_kas->id, 'sts' => 1))->result();
                foreach ($get_expense as $item_exp) {
                    $ttl_expense += $item_exp->total_expense_report;
                }
            }

            if (($ttl_kasbon - $ttl_expense) <= 0 && $item->sts !== 1) {
                $valid_show = 0;
            }

            $this->db->select('a.*');
            $this->db->from('kons_tr_expense_report_project_header a');
            $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header', 'left');
            $this->db->where('b.metode_pembayaran', '1');
            $this->db->where('b.id_spk_budgeting', $item->id_spk_budgeting);
            $this->db->where('a.sts', 1);
            $this->db->group_by('a.id');
            $check_expense = $this->db->get()->result();

            if (count($check_expense) > 0) {
                $option = '<a href="' . base_url('expense_report_project/view/' . urlencode(str_replace('/', '|', $item->id_spk_budgeting))) . '" class="btn btn-sm btn-info" title="View Expense Report"><i class="fa fa-eye"></i></a>';
            }

            $this->db->select('a.id');
            $this->db->from('kons_tr_expense_report_project_header a');
            $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header', 'left');
            $this->db->where('b.metode_pembayaran', '1');
            $this->db->where('b.id_spk_budgeting', $item->id_spk_budgeting);
            $this->db->where('a.sts', null);
            $this->db->where('a.sts_req', null);
            $this->db->where('a.flow_version <>', 2);
            $this->db->where('b.id IS NOT NULL');
            $check_expense_draft = $this->db->get()->num_rows();

            $count_kasbon = $this->db->get_where('kons_tr_kasbon_project_header', array('id_spk_budgeting' => $item->id_spk_budgeting, 'sts' => 1, 'metode_pembayaran' => '1'))->num_rows();

            $this->db->select('a.id as val');
            $this->db->from('kons_tr_expense_report_project_header a');
            $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
            $this->db->where('b.metode_pembayaran', '1');
            $this->db->where('b.id_spk_budgeting', $item->id_spk_budgeting);
            $this->db->where('a.sts', 1);
            $count_expense = $this->db->get()->num_rows();

            if ($count_kasbon > $count_expense) {
                $valid_show = 1;
            } else {
                $valid_show = 0;
            }

            $option = '<a href="' . base_url('expense_report_project/add/' . urlencode(str_replace('/', '|', $item->id_spk_budgeting))) . '" class="btn btn-sm btn-primary" title="Add Expense Report"><i class="fa fa-arrow-up"></i></a>';

            if ($check_expense_draft > 0) {
                $option .= ' ' . '<button type="button" class="btn btn-sm btn-warning req_app" data-id_spk_budgeting="' . $item->id_spk_budgeting . '" title="Request Approval"><i class="fa fa-arrow-up"></i></button>';
            } else {
                $this->db->select('a.*');
                $this->db->from('kons_tr_expense_report_project_header a');
                $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header', 'left');
                $this->db->where('b.metode_pembayaran', '1');
                $this->db->where('b.id_spk_budgeting', $item->id_spk_budgeting);
                $check_expense = $this->db->get()->result();

                if ($valid_show < 1) {
                    $option = '<a href="' . base_url('expense_report_project/view/' . urlencode(str_replace('/', '|', $item->id_spk_budgeting))) . '" class="btn btn-sm btn-info" title="View Expense Report"><i class="fa fa-eye"></i></a>';
                } else {
                    $option = '<a href="' . base_url('expense_report_project/add/' . urlencode(str_replace('/', '|', $item->id_spk_budgeting))) . '" class="btn btn-sm btn-primary" title="Add Expense Report"><i class="fa fa-arrow-up"></i></a>';
                }
            }



            $this->db->select('a.nm_lengkap');
            $this->db->from('users a');
            $this->db->join('kons_tr_kasbon_project_header b', 'b.created_by = a.id_user');
            $this->db->where('b.id_spk_penawaran', $item->id_spk_penawaran);
            $this->db->group_by('b.created_by');
            $get_pic_kasbon = $this->db->get()->result();

            $pic_kasbon = [];
            foreach ($get_pic_kasbon as $item_pic_kasbon) :
                $pic_kasbon[] = ucfirst($item_pic_kasbon->nm_lengkap);
            endforeach;

            $new_kasbon = $this->db->query(
                'SELECT COUNT(*) AS total FROM kons_tr_kasbon_project_header k WHERE k.id_spk_budgeting = ? AND k.sts = 1 AND k.metode_pembayaran = ? AND k.deleted_at IS NULL'
                . ' AND NOT EXISTS (SELECT 1 FROM kons_tr_expense_report_project_header h WHERE h.id_header = k.id)',
                [$item->id_spk_budgeting, '1']
            )->row()->total;

            $pick = '<a href="' . base_url('expense_report_project/add/' . urlencode(str_replace('/', '|', $item->id_spk_budgeting))) . '" class="mkb b-blue b-sm">Pilih SPK</a>';
            if ($check_expense_draft > 0) {
                $pick .= ' ' . '<button type="button" class="mkb b-amber b-sm req_app" data-id_spk_budgeting="' . html_escape($item->id_spk_budgeting) . '" title="Request Approval"><i class="fa fa-arrow-up"></i></button>';
            }

            $no++;
            $hasil[] = [
                'no' => $no,
                'id_spk_penawaran' => $item->id_spk_penawaran,
                'nm_customer' => $item->nm_customer,
                'pic_kasbon' => implode(', ', $pic_kasbon),
                'nm_project' => $item->nama_project,
                'project_leader' => ucfirst((string) ($item->nm_project_leader ?? '')),
                'sales' => ucfirst((string) ($item->nm_sales ?? '')),
                'periode' => trim((string) ($item->waktu_from ?? '') . ' - ' . (string) ($item->waktu_to ?? ''), ' -'),
                'kasbon_baru' => (int) $new_kasbon,
                'pick' => $pick,
                'option' => $option
            ];
        }

        echo json_encode([
            'draw' => intval($draw),
            'recordsTotal' => $get_data_all->num_rows(),
            'recordsFiltered' => $get_data_all->num_rows(),
            'data' => $hasil
        ]);
    }

    private function applyExpenseListFilters($search)
    {
        $this->db->from('kons_tr_expense_report_project_header h');
        $this->db->join('kons_tr_kasbon_project_header k', 'k.id = h.id_header');
        $this->db->join('users u', 'u.id_user = h.created_by', 'left');
        $this->db->join('users ua', 'ua.id_user = h.approved_by', 'left');
        $this->db->join('users ur', 'ur.id_user = h.rejected_by', 'left');
        $this->db->join('kons_tr_expense_project_return r', 'r.expense_id = h.id', 'left');
        $this->db->where('k.metode_pembayaran', '1');
        $this->db->where('k.deleted_at IS NULL');
        if (!empty($search['value'])) {
            $this->db->group_start();
            $this->db->like('h.id', $search['value'], 'both');
            $this->db->or_like('h.id_header', $search['value'], 'both');
            $this->db->or_like('k.id_spk_penawaran', $search['value'], 'both');
            $this->db->or_like('u.nm_lengkap', $search['value'], 'both');
            $this->db->or_like('h.keterangan_laporan', $search['value'], 'both');
            $this->db->or_like('k.deskripsi', $search['value'], 'both');
            $this->db->group_end();
        }
    }

    public function get_data_expense()
    {
        $this->auth->restrict($this->viewPermission);

        $draw = $this->input->post('draw');
        $start = (int) $this->input->post('start');
        $length = (int) $this->input->post('length');
        $search = $this->input->post('search');
        if ($length < 1) {
            $length = 10;
        }

        $this->db->select('h.*, k.id_spk_penawaran AS spk_no, k.deskripsi AS kasbon_deskripsi, u.nm_lengkap AS pemohon, ua.nm_lengkap AS approver, ur.nm_lengkap AS rejector, r.status AS return_status');
        $this->applyExpenseListFilters($search);
        $this->db->order_by('h.id', 'desc');
        $this->db->limit($length, $start);
        $rows = $this->db->get()->result();

        $this->db->select('h.id');
        $this->applyExpenseListFilters($search);
        $total = $this->db->get()->num_rows();

        $hasil = [];
        $no = $start;
        foreach ($rows as $item) {
            $no++;
            $status = Expense_project_flow::reportStatus((array) $item);
            $status_map = ['Approved' => ['Disetujui', 'bd-ok'], 'Selesai' => ['Disetujui', 'bd-ok'], 'Menunggu Approval' => ['Menunggu Approval', 'bd-wait'],
                'Ditolak' => ['Ditolak', 'bd-rej'], 'Draft' => ['Draft', 'bd-draft'], 'Menunggu Pengembalian' => ['Menunggu Pengembalian', 'bd-pend'],
                'Menunggu Verifikasi' => ['Menunggu Verifikasi', 'bd-ver'], 'New' => ['New', 'bd-new']];
            $status_view = $status_map[$status['label']] ?? [$status['label'], 'bd-draft'];
            $is_approved = (string) $item->sts === '1';
            $is_rejected = !$is_approved && $item->sts_req === null && !empty($item->reject_reason);

            $keterangan = html_escape(!empty($item->keterangan_laporan) ? $item->keterangan_laporan : $item->kasbon_deskripsi);
            if ($is_rejected) {
                $keterangan .= '<br><span style="color:#d9444b;font-size:11px">Ditolak' . (!empty($item->rejector) ? ' ' . html_escape($item->rejector) : '') . ': ' . html_escape($item->reject_reason) . '</span>';
            }
            if ($is_approved && (float) $item->selisih < 0) {
                $keterangan .= '<br><span style="color:#6b7a83;font-size:11px">Hutang expense Rp ' . number_format(abs($item->selisih)) . ' masuk Request Payment</span>';
            }

            $kasbon_url = urlencode(str_replace('/', '|', $item->id_header));
            // Tombol cetak disembunyikan sampai format print tersedia
            $aksi = '<div style="display:flex;gap:6px;">';
            if ($item->sts === null && $item->sts_req === null) {
                $aksi .= '<a href="' . base_url('expense_report_project/edit_expense_subcont/' . $kasbon_url) . '" class="mkb b-amber b-sm" title="' . ($is_rejected ? 'Revisi' : 'Edit') . '"><i class="fa fa-undo"></i> ' . ($is_rejected ? 'Revisi' : 'Edit') . '</a>';
            } else {
                $aksi .= '<a href="' . base_url('expense_report_project/view_expense_subcont/' . $kasbon_url) . '" class="mkb b-blue b-sm" title="Lihat" aria-label="Lihat"><i class="fa fa-eye"></i></a>';
            }
            $riwayat = log_url_riwayat('kons_tr_expense_report_project_header', $item->id);
            if ($riwayat !== '') {
                $aksi .= '<a href="' . html_escape($riwayat) . '" class="mkb b-out b-sm" title="Riwayat" aria-label="Riwayat ' . html_escape($item->id) . '"><i class="fa fa-history"></i></a>';
            }
            $aksi .= '</div>';

            $approval_name = $is_approved ? ($item->approver ?? '-') : ($is_rejected ? ($item->rejector ?? '-') : '-');
            $approval_date = $is_approved ? $item->approved_date : ($is_rejected ? $item->rejected_date : null);

            $hasil[] = [
                'no' => $no,
                'no_expense' => '<b>' . html_escape($item->id) . '</b>',
                'tanggal' => date('d F Y', strtotime($item->created_date)),
                'spk' => html_escape($item->spk_no),
                'no_kasbon' => '<span class="pill"><i class="fa fa-tag"></i> ' . html_escape($item->id_header) . '</span>',
                'pemohon' => html_escape($item->pemohon),
                'total' => number_format($item->total_expense_report, 2),
                'approval' => html_escape($approval_name),
                'approval_date' => $approval_date ? date('d F Y H:i', strtotime($approval_date)) : '-',
                'keterangan' => $keterangan,
                'status' => '<span class="bd ' . $status_view[1] . '">' . html_escape($status_view[0]) . '</span>',
                'aksi' => $aksi
            ];
        }

        echo json_encode([
            'draw' => intval($draw),
            'recordsTotal' => $total,
            'recordsFiltered' => $total,
            'data' => $hasil
        ]);
    }

    public function get_data_kasbon_subcont()
    {
        $draw = $this->input->post('draw');
        $start = $this->input->post('start');
        $length = $this->input->post('length');
        $search = $this->input->post('search');
        $id_spk_budgeting = $this->input->post('id_spk_budgeting');
        $view = $this->input->post('view');

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 1);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $this->db->limit($length, $start);
        $get_kasbon_subcont = $this->db->get();

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 1);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $get_kasbon_subcont_all = $this->db->get();

        $nilai_kasbon_on_proses = 0;
        foreach ($get_kasbon_subcont_all->result() as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses += $item->grand_total;
            }
        }

        $hasil = [];

        $no = 1;
        foreach ($get_kasbon_subcont->result() as $item) {
            $check_expense = $this->db->select('a.*, r.status AS return_status')->from('kons_tr_expense_report_project_header a')
                ->join('kons_tr_expense_project_return r', 'r.expense_id = a.id', 'left')
                ->where('a.id_header', $item->id)->get();

            $reportStatus = Expense_project_flow::kasbonStatus($check_expense->num_rows() > 0 ? (array) $check_expense->row() : []);
            $sts = '<span class="bd ' . $reportStatus['style'] . '">' . html_escape($reportStatus['label']) . '</span>';

            $option = '
                <div class="btn-group">
                    <button
                        type="button"
                        class="btn btn-sm btn-accent text-primary dropdown-toggle"
                        title="Actions"
                        data-toggle="dropdown"
                        id="dropdownMenu' . $no . '"
                        aria-expanded="false">
                        <i class="fa fa-cogs"></i> <span class="caret"></span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-right">
            ';

            if ($check_expense->num_rows() > 0) {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/view_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-info" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-eye"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Lihat Expense (' . html_escape($check_expense->row()->id) . ') </span>
                    </div>
                ';

                if ($check_expense->row()->sts_req == null && $check_expense->row()->sts == null) {
                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="' . base_url('expense_report_project/edit_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-warning" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-pencil"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> ' . (!empty($check_expense->row()->reject_reason) ? 'Revisi Expense Report' : 'Edit') . ' </span>
                        </div>
                    ';

                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="javascript:void();" class="btn btn-sm btn-danger del_expense" data-id_kasbon="' . $item->id . '" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-trash"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> Delete </span>
                        </div>
                    ';
                }
            } else {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/add_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-success" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-plus"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Buat Expense Report </span>
                    </div>
                ';
            }


            if ($item->sts !== '1' && $item->sts_req !== '1') {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="javascript:void(0);" class="btn btn-sm btn-danger del_kasbon_subcont" style="color: #000000" data-id="' . $item->id . '">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-trash"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Delete </span>
                    </div>
                ';

                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('kasbon_project/edit_kasbon_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-warning" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-pencil"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Edit </span>
                    </div>
                ';
            }



            if ($check_expense->num_rows() > 0) {
                $option .= log_menu_riwayat('kons_tr_expense_report_project_header', $check_expense->row()->id);
            }
            $option .= '</div>';

            if ($view == 'view') {
                $option = '';
            }

            $hasil[] = [
                'no' => $no,
                'req_number' => $item->id,
                'no_expense' => ($check_expense->num_rows() > 0) ? html_escape($check_expense->row()->id) : '-',
                'nm_aktifitas' => $item->deskripsi,
                'date' => date('d F Y', strtotime($item->tgl)),
                'total' => number_format($item->grand_total, 2),
                'status' => $sts,
                'option' => $option
            ];

            $no++;
        }

        echo json_encode([
            'draw' => intval($draw),
            'recordsTotal' => $get_kasbon_subcont_all->num_rows(),
            'recordsFiltered' => $get_kasbon_subcont_all->num_rows(),
            'data' => $hasil
        ]);
    }

    public function get_data_kasbon_akomodasi()
    {
        $draw = $this->input->post('draw');
        $start = $this->input->post('start');
        $length = $this->input->post('length');
        $search = $this->input->post('search');
        $id_spk_budgeting = $this->input->post('id_spk_budgeting');
        $view = $this->input->post('view');

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 2);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $this->db->limit($length, $start);
        $get_kasbon_akomodasi = $this->db->get();

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 2);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $get_kasbon_akomodasi_all = $this->db->get();

        $nilai_kasbon_on_proses = 0;
        foreach ($get_kasbon_akomodasi_all->result() as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses += $item->grand_total;
            }
        }

        $hasil = [];

        $no = 1;
        foreach ($get_kasbon_akomodasi->result() as $item) {
            $check_expense = $this->db->select('a.*, r.status AS return_status')->from('kons_tr_expense_report_project_header a')
                ->join('kons_tr_expense_project_return r', 'r.expense_id = a.id', 'left')
                ->where('a.id_header', $item->id)->get();

            $reportStatus = Expense_project_flow::kasbonStatus($check_expense->num_rows() > 0 ? (array) $check_expense->row() : []);
            $sts = '<span class="bd ' . $reportStatus['style'] . '">' . html_escape($reportStatus['label']) . '</span>';

            $option = '
                <div class="btn-group">
                    <button
                        type="button"
                        class="btn btn-sm btn-accent text-primary dropdown-toggle"
                        title="Actions"
                        data-toggle="dropdown"
                        id="dropdownMenu' . $no . '"
                        aria-expanded="false">
                        <i class="fa fa-cogs"></i> <span class="caret"></span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-right">
            ';

            if ($check_expense->num_rows() > 0) {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/view_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-info" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-eye"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Lihat Expense (' . html_escape($check_expense->row()->id) . ') </span>
                    </div>
                ';

                if ($check_expense->row()->sts_req == null && $check_expense->row()->sts == null) {
                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="' . base_url('expense_report_project/edit_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-warning" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-pencil"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> ' . (!empty($check_expense->row()->reject_reason) ? 'Revisi Expense Report' : 'Edit') . ' </span>
                        </div>
                    ';

                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="javascript:void();" class="btn btn-sm btn-danger del_expense" data-id_kasbon="' . $item->id . '" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-trash"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> Delete </span>
                        </div>
                    ';
                }
            } else {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/add_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-success" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-plus"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Buat Expense Report </span>
                    </div>
                ';
            }

            if ($check_expense->num_rows() > 0) {
                $option .= log_menu_riwayat('kons_tr_expense_report_project_header', $check_expense->row()->id);
            }
            $option .= '</div>';

            if ($view == 'view') {
                $option = '';
            }

            $hasil[] = [
                'no' => $no,
                'req_number' => $item->id,
                'no_expense' => ($check_expense->num_rows() > 0) ? html_escape($check_expense->row()->id) : '-',
                'nm_biaya' => $item->deskripsi,
                'date' => date('d F Y', strtotime($item->tgl)),
                'total' => number_format($item->grand_total, 2),
                'status' => $sts,
                'option' => $option
            ];

            $no++;
        }

        echo json_encode([
            'draw' => intval($draw),
            'recordsTotal' => $get_kasbon_akomodasi_all->num_rows(),
            'recordsFiltered' => $get_kasbon_akomodasi_all->num_rows(),
            'data' => $hasil
        ]);
    }

    public function get_data_kasbon_others()
    {
        $draw = $this->input->post('draw');
        $start = $this->input->post('start');
        $length = $this->input->post('length');
        $search = $this->input->post('search');
        $id_spk_budgeting = $this->input->post('id_spk_budgeting');
        $view = $this->input->post('view');

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 3);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $this->db->limit($length, $start);
        $get_kasbon_others = $this->db->get();

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 3);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $get_kasbon_others_all = $this->db->get();

        $nilai_kasbon_on_proses = 0;
        foreach ($get_kasbon_others_all->result() as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses += $item->grand_total;
            }
        }

        $hasil = [];

        $no = 1;
        foreach ($get_kasbon_others->result() as $item) {
            $check_expense = $this->db->select('a.*, r.status AS return_status')->from('kons_tr_expense_report_project_header a')
                ->join('kons_tr_expense_project_return r', 'r.expense_id = a.id', 'left')
                ->where('a.id_header', $item->id)->get();

            $reportStatus = Expense_project_flow::kasbonStatus($check_expense->num_rows() > 0 ? (array) $check_expense->row() : []);
            $sts = '<span class="bd ' . $reportStatus['style'] . '">' . html_escape($reportStatus['label']) . '</span>';

            $option = '
                <div class="btn-group">
                    <button
                        type="button"
                        class="btn btn-sm btn-accent text-primary dropdown-toggle"
                        title="Actions"
                        data-toggle="dropdown"
                        id="dropdownMenu' . $no . '"
                        aria-expanded="false">
                        <i class="fa fa-cogs"></i> <span class="caret"></span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-right">
            ';

            if ($check_expense->num_rows() > 0) {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/view_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-info" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-eye"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Lihat Expense (' . html_escape($check_expense->row()->id) . ') </span>
                    </div>
                ';

                if ($check_expense->row()->sts_req == null && $check_expense->row()->sts == null) {
                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="' . base_url('expense_report_project/edit_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-warning" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-pencil"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> ' . (!empty($check_expense->row()->reject_reason) ? 'Revisi Expense Report' : 'Edit') . ' </span>
                        </div>
                    ';

                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="javascript:void();" class="btn btn-sm btn-danger del_expense" data-id_kasbon="' . $item->id . '" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-trash"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> Delete </span>
                        </div>
                    ';
                }
            } else {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/add_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-success" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-plus"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Buat Expense Report </span>
                    </div>
                ';
            }




            if ($check_expense->num_rows() > 0) {
                $option .= log_menu_riwayat('kons_tr_expense_report_project_header', $check_expense->row()->id);
            }
            $option .= '</div>';

            if ($view == 'view') {
                $option = '';
            }

            $hasil[] = [
                'no' => $no,
                'req_number' => $item->id,
                'no_expense' => ($check_expense->num_rows() > 0) ? html_escape($check_expense->row()->id) : '-',
                'nm_biaya' => $item->deskripsi,
                'date' => date('d F Y', strtotime($item->created_date)),
                'total' => number_format($item->grand_total, 2),
                'status' => $sts,
                'option' => $option
            ];

            $no++;
        }

        echo json_encode([
            'draw' => intval($draw),
            'recordsTotal' => $get_kasbon_others_all->num_rows(),
            'recordsFiltered' => $get_kasbon_others_all->num_rows(),
            'data' => $hasil
        ]);
    }

    public function get_data_kasbon_lab()
    {
        $draw = $this->input->post('draw');
        $start = $this->input->post('start');
        $length = $this->input->post('length');
        $search = $this->input->post('search');
        $id_spk_budgeting = $this->input->post('id_spk_budgeting');
        $view = $this->input->post('view');

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 4);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $this->db->limit($length, $start);
        $get_kasbon_lab = $this->db->get();

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 4);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $get_kasbon_lab_all = $this->db->get();

        $nilai_kasbon_on_proses = 0;
        foreach ($get_kasbon_lab_all->result() as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses += $item->grand_total;
            }
        }

        $hasil = [];

        $no = 1;
        foreach ($get_kasbon_lab->result() as $item) {
            $check_expense = $this->db->select('a.*, r.status AS return_status')->from('kons_tr_expense_report_project_header a')
                ->join('kons_tr_expense_project_return r', 'r.expense_id = a.id', 'left')
                ->where('a.id_header', $item->id)->get();

            $reportStatus = Expense_project_flow::kasbonStatus($check_expense->num_rows() > 0 ? (array) $check_expense->row() : []);
            $sts = '<span class="bd ' . $reportStatus['style'] . '">' . html_escape($reportStatus['label']) . '</span>';

            $option = '
                <div class="btn-group">
                    <button
                        type="button"
                        class="btn btn-sm btn-accent text-primary dropdown-toggle"
                        title="Actions"
                        data-toggle="dropdown"
                        id="dropdownMenu' . $no . '"
                        aria-expanded="false">
                        <i class="fa fa-cogs"></i> <span class="caret"></span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-right">
            ';

            if ($check_expense->num_rows() > 0) {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/view_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-info" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-eye"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Lihat Expense (' . html_escape($check_expense->row()->id) . ') </span>
                    </div>
                ';

                if ($check_expense->row()->sts_req == null && $check_expense->row()->sts == null) {
                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="' . base_url('expense_report_project/edit_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-warning" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-pencil"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> ' . (!empty($check_expense->row()->reject_reason) ? 'Revisi Expense Report' : 'Edit') . ' </span>
                        </div>
                    ';

                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="javascript:void();" class="btn btn-sm btn-danger del_expense" data-id_kasbon="' . $item->id . '" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-trash"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> Delete </span>
                        </div>
                    ';
                }
            } else {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/add_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-success" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-plus"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Buat Expense Report </span>
                    </div>
                ';
            }




            if ($check_expense->num_rows() > 0) {
                $option .= log_menu_riwayat('kons_tr_expense_report_project_header', $check_expense->row()->id);
            }
            $option .= '</div>';

            if ($view == 'view') {
                $option = '';
            }

            $hasil[] = [
                'no' => $no,
                'req_number' => $item->id,
                'no_expense' => ($check_expense->num_rows() > 0) ? html_escape($check_expense->row()->id) : '-',
                'nm_biaya' => $item->deskripsi,
                'date' => date('d F Y', strtotime($item->created_date)),
                'total' => number_format($item->grand_total, 2),
                'status' => $sts,
                'option' => $option
            ];

            $no++;
        }

        echo json_encode([
            'draw' => intval($draw),
            'recordsTotal' => $get_kasbon_lab_all->num_rows(),
            'recordsFiltered' => $get_kasbon_lab_all->num_rows(),
            'data' => $hasil
        ]);
    }

    public function get_data_kasbon_subcont_tenaga_ahli()
    {
        $draw = $this->input->post('draw');
        $start = $this->input->post('start');
        $length = $this->input->post('length');
        $search = $this->input->post('search');
        $id_spk_budgeting = $this->input->post('id_spk_budgeting');
        $view = $this->input->post('view');

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 5);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $this->db->limit($length, $start);
        $get_kasbon_subcont_tenaga_ahli = $this->db->get();

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 5);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $get_kasbon_subcont_tenaga_ahli_all = $this->db->get();

        $nilai_kasbon_on_proses = 0;
        foreach ($get_kasbon_subcont_tenaga_ahli_all->result() as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses += $item->grand_total;
            }
        }

        $hasil = [];

        $no = 1;
        foreach ($get_kasbon_subcont_tenaga_ahli->result() as $item) {
            $check_expense = $this->db->select('a.*, r.status AS return_status')->from('kons_tr_expense_report_project_header a')
                ->join('kons_tr_expense_project_return r', 'r.expense_id = a.id', 'left')
                ->where('a.id_header', $item->id)->get();

            $reportStatus = Expense_project_flow::kasbonStatus($check_expense->num_rows() > 0 ? (array) $check_expense->row() : []);
            $sts = '<span class="bd ' . $reportStatus['style'] . '">' . html_escape($reportStatus['label']) . '</span>';

            $option = '
                <div class="btn-group">
                    <button
                        type="button"
                        class="btn btn-sm btn-accent text-primary dropdown-toggle"
                        title="Actions"
                        data-toggle="dropdown"
                        id="dropdownMenu' . $no . '"
                        aria-expanded="false">
                        <i class="fa fa-cogs"></i> <span class="caret"></span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-right">
            ';

            if ($check_expense->num_rows() > 0) {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/view_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-info" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-eye"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Lihat Expense (' . html_escape($check_expense->row()->id) . ') </span>
                    </div>
                ';

                if ($check_expense->row()->sts_req == null && $check_expense->row()->sts == null) {
                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="' . base_url('expense_report_project/edit_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-warning" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-pencil"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> ' . (!empty($check_expense->row()->reject_reason) ? 'Revisi Expense Report' : 'Edit') . ' </span>
                        </div>
                    ';

                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="javascript:void();" class="btn btn-sm btn-danger del_expense" data-id_kasbon="' . $item->id . '" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-trash"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> Delete </span>
                        </div>
                    ';
                }
            } else {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/add_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-success" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-plus"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Buat Expense Report </span>
                    </div>
                ';
            }




            if ($check_expense->num_rows() > 0) {
                $option .= log_menu_riwayat('kons_tr_expense_report_project_header', $check_expense->row()->id);
            }
            $option .= '</div>';

            if ($view == 'view') {
                $option = '';
            }

            $hasil[] = [
                'no' => $no,
                'req_number' => $item->id,
                'no_expense' => ($check_expense->num_rows() > 0) ? html_escape($check_expense->row()->id) : '-',
                'nm_biaya' => $item->deskripsi,
                'date' => date('d F Y', strtotime($item->created_date)),
                'total' => number_format($item->grand_total, 2),
                'status' => $sts,
                'option' => $option
            ];

            $no++;
        }

        echo json_encode([
            'draw' => intval($draw),
            'recordsTotal' => $get_kasbon_subcont_tenaga_ahli_all->num_rows(),
            'recordsFiltered' => $get_kasbon_subcont_tenaga_ahli_all->num_rows(),
            'data' => $hasil
        ]);
    }

    public function get_data_kasbon_subcont_perusahaan()
    {
        $draw = $this->input->post('draw');
        $start = $this->input->post('start');
        $length = $this->input->post('length');
        $search = $this->input->post('search');
        $id_spk_budgeting = $this->input->post('id_spk_budgeting');
        $view = $this->input->post('view');

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 6);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $this->db->limit($length, $start);
        $get_kasbon_subcont_perusahaan = $this->db->get();

        $this->db->select('a.*');
        $this->db->from('kons_tr_kasbon_project_header a');
        $this->db->where('a.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.deleted_at IS NULL');
        $this->db->where('a.tipe', 6);
        $this->db->where('a.metode_pembayaran', '1');
        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('a.id', $search['value'], 'both');
            $this->db->or_like('a.deskripsi', $search['value'], 'both');
            $this->db->or_like('a.tgl', $search['value'], 'both');
            $this->db->or_like('a.grand_total', $search['value'], 'both');
            $this->db->group_end();
        }
        $this->db->order_by('a.created_by', 'desc');
        $get_kasbon_subcont_perusahaan_all = $this->db->get();

        $nilai_kasbon_on_proses = 0;
        foreach ($get_kasbon_subcont_perusahaan_all->result() as $item) {
            if ($item->sts !== '1') {
                $nilai_kasbon_on_proses += $item->grand_total;
            }
        }

        $hasil = [];

        $no = 1;
        foreach ($get_kasbon_subcont_perusahaan->result() as $item) {
            $check_expense = $this->db->select('a.*, r.status AS return_status')->from('kons_tr_expense_report_project_header a')
                ->join('kons_tr_expense_project_return r', 'r.expense_id = a.id', 'left')
                ->where('a.id_header', $item->id)->get();

            $reportStatus = Expense_project_flow::kasbonStatus($check_expense->num_rows() > 0 ? (array) $check_expense->row() : []);
            $sts = '<span class="bd ' . $reportStatus['style'] . '">' . html_escape($reportStatus['label']) . '</span>';

            $option = '
                <div class="btn-group">
                    <button
                        type="button"
                        class="btn btn-sm btn-accent text-primary dropdown-toggle"
                        title="Actions"
                        data-toggle="dropdown"
                        id="dropdownMenu' . $no . '"
                        aria-expanded="false">
                        <i class="fa fa-cogs"></i> <span class="caret"></span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-right">
            ';

            if ($check_expense->num_rows() > 0) {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/view_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-info" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-eye"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Lihat Expense (' . html_escape($check_expense->row()->id) . ') </span>
                    </div>
                ';

                if ($check_expense->row()->sts_req == null && $check_expense->row()->sts == null) {
                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="' . base_url('expense_report_project/edit_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-warning" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-pencil"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> ' . (!empty($check_expense->row()->reject_reason) ? 'Revisi Expense Report' : 'Edit') . ' </span>
                        </div>
                    ';

                    $option .= '
                        <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                            <a href="javascript:void();" class="btn btn-sm btn-danger del_expense" data-id_kasbon="' . $item->id . '" style="color: #000000">
                                <div class="col-12 dropdown-item">
                                <b>
                                    <i class="fa fa-trash"></i>
                                </b>
                                </div>
                            </a>
                            <span style="font-weight: 500"> Delete </span>
                        </div>
                    ';
                }
            } else {
                $option .= '
                    <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                        <a href="' . base_url('expense_report_project/add_expense_subcont/' . urlencode(str_replace('/', '|', $item->id))) . '" class="btn btn-sm btn-success" style="color: #000000">
                            <div class="col-12 dropdown-item">
                            <b>
                                <i class="fa fa-plus"></i>
                            </b>
                            </div>
                        </a>
                        <span style="font-weight: 500"> Buat Expense Report </span>
                    </div>
                ';
            }




            if ($check_expense->num_rows() > 0) {
                $option .= log_menu_riwayat('kons_tr_expense_report_project_header', $check_expense->row()->id);
            }
            $option .= '</div>';

            if ($view == 'view') {
                $option = '';
            }

            $hasil[] = [
                'no' => $no,
                'req_number' => $item->id,
                'no_expense' => ($check_expense->num_rows() > 0) ? html_escape($check_expense->row()->id) : '-',
                'nm_biaya' => $item->deskripsi,
                'date' => date('d F Y', strtotime($item->created_date)),
                'total' => number_format($item->grand_total, 2),
                'status' => $sts,
                'option' => $option
            ];

            $no++;
        }

        echo json_encode([
            'draw' => intval($draw),
            'recordsTotal' => $get_kasbon_subcont_perusahaan_all->num_rows(),
            'recordsFiltered' => $get_kasbon_subcont_perusahaan_all->num_rows(),
            'data' => $hasil
        ]);
    }

    // End Data Function

    // Update Data Function

    private function validateEvidenceAndReason(array $post, $existingExpenseId = null, $requireReportNote = true)
    {
        if ($requireReportNote && trim((string) ($post['keterangan_laporan'] ?? '')) === '') {
            throw new RuntimeException('Keterangan Laporan wajib diisi.');
        }

        $ttlKasbon = 0;
        $ttlExpense = 0;

        // Tolak file nota dengan tipe/ukuran salah sebelum ada data yang ditulis
        foreach ($_FILES as $field => $upload) {
            if (strpos($field, 'bukti_penggunaan_') !== 0 || !is_array($upload['name'])) {
                continue;
            }
            foreach ($upload['name'] as $i => $name) {
                if ($name === '') {
                    continue;
                }
                if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'pdf', 'xls', 'xlsx'], true)) {
                    throw new RuntimeException('Format file ' . $name . ' tidak didukung. Gunakan JPG, PNG, PDF, atau Excel.');
                }
                if ((int) $upload['error'][$i] !== UPLOAD_ERR_OK || $upload['size'][$i] > 2048 * 1024) {
                    throw new RuntimeException('File ' . $name . ' gagal diunggah atau melebihi 2MB.');
                }
            }
        }

        foreach (($post['detail_subcont'] ?? []) as $no => $item) {
            $qtyKasbon = (float) str_replace(',', '', $item['qty_kasbon'] ?? 0);
            $nominalKasbon = (float) str_replace(',', '', $item['nominal_kasbon'] ?? 0);
            $qtyExpense = (float) str_replace(',', '', $item['qty_expense'] ?? 0);
            $nominalExpense = (float) str_replace(',', '', $item['nominal_expense'] ?? 0);

            $ttlKasbon += round($qtyKasbon * $nominalKasbon, 2);
            $ttlExpense += round($qtyExpense * $nominalExpense, 2);

            if ($qtyExpense <= 0 || $nominalExpense <= 0) {
                continue;
            }

            $hasUpload = false;
            $field = 'bukti_penggunaan_' . $no;
            if (isset($_FILES[$field]['name']) && is_array($_FILES[$field]['name'])) {
                foreach ($_FILES[$field]['name'] as $i => $name) {
                    if (!empty($name) && (int) ($_FILES[$field]['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                        $hasUpload = true;
                        break;
                    }
                }
            }

            $hasSaved = false;
            if ($existingExpenseId !== null) {
                $hasSaved = $this->db->where([
                    'id_header_expense' => $existingExpenseId,
                    'id_detail_kasbon' => $item['id_detail_kasbon'] ?? ''
                ])->count_all_results('kons_tr_bukti_penggunaan_expense') > 0;
            }

            if (!$hasUpload && !$hasSaved) {
                throw new RuntimeException('Bukti nota wajib diunggah untuk item nomor ' . $no . '.');
            }
        }

        if ($requireReportNote && $ttlExpense <= 0) {
            throw new RuntimeException('Total realisasi harus lebih dari 0.');
        }

        if (round($ttlKasbon * 100) !== round($ttlExpense * 100) && trim((string) ($post['keterangan_kurang_bayar'] ?? '')) === '') {
            throw new RuntimeException('Keterangan Kurang Bayar / Alasan Selisih wajib diisi karena terdapat selisih antara kasbon dan expense.');
        }
    }

    public function save_expense_report()
    {
        $post = $this->input->post();
        $this->auth->restrict($this->addPermission);
        $allowManage = $this->auth->is_admin() || has_permission($this->managePermission);
        try {
            list($post, $flowCalc) = $this->expense_project_settlement->prepareInput($post, $this->auth->user_id(), $allowManage);
        } catch (Throwable $error) {
            echo json_encode(['status' => 0, 'pesan' => $error->getMessage()]);
            return;
        }

        $this->db->trans_start();
        try {
            $this->expense_project_settlement->lockKasbon($post['id_header']);
            list($post, $flowCalc) = $this->expense_project_settlement->prepareInput($post, $this->auth->user_id(), $allowManage);
            $this->validateEvidenceAndReason($post);
        } catch (Throwable $error) {
            $this->db->trans_rollback();
            echo json_encode(['status' => 0, 'pesan' => $error->getMessage()]);
            return;
        }

        $id = $this->Expense_report_project_model->generate_id_expense_report_header('format_expense');

        $config['upload_path'] = './uploads/expense_report_project/'; //path folder
        $config['allowed_types'] = '*'; //type yang dapat diakses bisa anda sesuaikan
        $config['max_size'] = 100000000; // Maximum file size in kilobytes (2MB).
        $config['encrypt_name'] = TRUE; // Encrypt the uploaded file's name.
        $config['remove_spaces'] = TRUE; // Remove spaces from the file name.

        $this->load->library('upload', $config);
        $this->upload->initialize($config);

        $upload_po = '';

        // $files = $_FILES['kasbon_document'];
        // $file_count = count($files['name']);

        // $_FILES['kasbon_document']['name'] = $files['name'];
        // $_FILES['kasbon_document']['type'] = $files['type'];
        // $_FILES['kasbon_document']['tmp_name'] = $files['tmp_name'];
        // $_FILES['kasbon_document']['error'] = $files['error'];
        // $_FILES['kasbon_document']['size'] = $files['size'];

        // if ($this->upload->do_upload('kasbon_document')) {
        //     $data_upload_po = $this->upload->data();
        //     $upload_po = 'uploads/expense_report_project/' . $data_upload_po['file_name'];
        // }

        $data_bukti_penggunaan = [];
        $data_bukti_pengembalian = [];

        $files2 = ['name' => []];
        $file_count2 = count($files2['name']);

        $config2['upload_path'] = './uploads/bukti_pengembalian_expense_report/'; //path folder
        $config2['allowed_types'] = 'jpg|jpeg|png|pdf'; //type yang dapat diakses bisa anda sesuaikan
        $config2['max_size'] = 100000000; // Maximum file size in kilobytes (2MB).
        $config2['encrypt_name'] = TRUE; // Encrypt the uploaded file's name.
        $config2['remove_spaces'] = TRUE; // Remove spaces from the file name.

        // $this->load->library('upload', $config);
        $this->upload->initialize($config2);

        for ($i = 0; $i < $file_count2; $i++) {
            $_FILES['bukti_pengembalian']['name'] = $files2['name'][$i];
            $_FILES['bukti_pengembalian']['type'] = $files2['type'][$i];
            $_FILES['bukti_pengembalian']['tmp_name'] = $files2['tmp_name'][$i];
            $_FILES['bukti_pengembalian']['error'] = $files2['error'][$i];
            $_FILES['bukti_pengembalian']['size'] = $files2['size'][$i];

            // Reinitialize the upload class for each file
            if ($this->upload->do_upload('bukti_pengembalian')) {
                // Handle success (save file information or any other action)
                $data = $this->upload->data();

                $data_bukti_pengembalian[] = [
                    'id_header_expense' => $id,
                    'document_link' => 'uploads/bukti_pengembalian_expense_report/' . $data['file_name'],
                    'created_by' => $this->auth->user_id(),
                    'created_date' => date('Y-m-d H:i:s')
                ];
            }
        }

        $upload_dir = './uploads/bukti_penggunaan_expense/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $config3['upload_path'] = $upload_dir; //path folder
        $config3['allowed_types'] = 'jpg|jpeg|png|pdf|xls|xlsx'; //type yang dapat diakses bisa anda sesuaikan
        $config3['max_size'] = 2048; // KB (2MB)
        $config3['encrypt_name'] = TRUE; // Encrypt the uploaded file's name.
        $config3['remove_spaces'] = TRUE; // Remove spaces from the file name.

        $this->upload->initialize($config3);

        if (isset($post['detail_subcont'])) {
            foreach ($post['detail_subcont'] as $no => $item) {
                $id_detail_kasbon = $item['id_detail_kasbon'];
                $field_name = 'bukti_penggunaan_' . $no;
                if (isset($_FILES[$field_name]) && !empty($_FILES[$field_name]['name'])) {
                    $files3 = $_FILES[$field_name];
                    $file_count3 = is_array($files3['name']) ? count($files3['name']) : 0;
                    for ($i = 0; $i < $file_count3; $i++) {
                        if (!empty($files3['name'][$i])) {
                            $_FILES['temp_bukti']['name'] = $files3['name'][$i];
                            $_FILES['temp_bukti']['type'] = $files3['type'][$i];
                            $_FILES['temp_bukti']['tmp_name'] = $files3['tmp_name'][$i];
                            $_FILES['temp_bukti']['error'] = $files3['error'][$i];
                            $_FILES['temp_bukti']['size'] = $files3['size'][$i];

                            $this->upload->initialize($config3);
                            if ($this->upload->do_upload('temp_bukti')) {
                                $data2 = $this->upload->data();
                                $data_bukti_penggunaan[] = [
                                    'id_header_expense' => $id,
                                    'id_detail_kasbon' => $id_detail_kasbon,
                                    'upload_file' => 'uploads/bukti_penggunaan_expense/' . $data2['file_name'],
                                    'created_by' => $this->auth->user_id(),
                                    'created_date' => date('Y-m-d H:i:s')
                                ];
                            } else {
                                $this->db->trans_rollback();
                                echo json_encode(['status' => 0, 'pesan' => 'Upload nota ' . $files3['name'][$i] . ' gagal: ' . strip_tags($this->upload->display_errors())]);
                                return;
                            }
                        }
                    }
                }
            }
        }

        $data_insert_detail = [];

        $ttl_kasbon = 0;
        $ttl_expense_report = 0;

        if (isset($post['detail_subcont'])) {
            foreach ($post['detail_subcont'] as $item) {
                $qty_kasbon = str_replace(',', '', $item['qty_kasbon']);
                $nominal_kasbon = str_replace(',', '', $item['nominal_kasbon']);
                $total_kasbon = ($qty_kasbon * $nominal_kasbon);

                $qty_expense = str_replace(',', '', $item['qty_expense']);
                if ($qty_expense <= 0) {
                    $qty_expense = 0;
                }
                $nominal_expense = str_replace(',', '', $item['nominal_expense']);
                $total_expense = ($nominal_expense * $qty_expense);

                if ($qty_expense > 0 && $nominal_expense > 0) {
                    $data_insert_detail[] = [
                        'id_header_expense' => $id,
                        'id_header_kasbon' => $post['id_header'],
                        'id_spk_budgeting' => $post['id_spk_budgeting'],
                        'id_spk_penawaran' => $post['id_spk_penawaran'],
                        'id_penawaran' => $post['id_penawaran'],
                        'id_detail_kasbon' => $item['id_detail_kasbon'],
                        'tipe' => 1,
                        'qty_expense' => $qty_expense,
                        'nominal_expense' => $nominal_expense,
                        'keterangan' => $item['keterangan'],
                        'created_by' => $this->auth->user_id(),
                        'created_date' => date('Y-m-d H:i:s')
                    ];
                }

                $ttl_kasbon += ($total_kasbon);
                $ttl_expense_report += ($total_expense);
            }
        }

        // $data_insert_header = [
        //     'id' => $id,
        //     'id_header' => $post['id_header'],
        //     'total_expense_report' => $ttl_expense_report,
        //     'total_kasbon' => $ttl_kasbon,
        //     'selisih' => ($ttl_kasbon - $ttl_expense_report),
        //     'tipe' => $post['tipe'],
        //     'document_link' => $upload_po,
        //     'bank' => $post['kasbon_bank'],
        //     'bank_number' => $post['kasbon_bank_number'],
        //     'bank_account' => $post['kasbon_bank_account'],
        //     'created_by' => $this->auth->user_id(),
        //     'created_date' => date('Y-m-d H:i:s')
        // ];

        $ttl_kasbon = $flowCalc['advance'] / 100;
        $ttl_expense_report = $flowCalc['actual'] / 100;
        $selisih = ($ttl_kasbon - $ttl_expense_report);
        // if(($ttl_kasbon - $ttl_expense_report) <= 0) {
        //     $selisih = ($ttl_expense_report - $ttl_kasbon);
        // }

        $data_insert_header = [
            'id' => $id,
            'flow_version' => 2,
            'id_header' => $post['id_header'],
            'total_expense_report' => $ttl_expense_report,
            'total_kasbon' => $ttl_kasbon,
            'selisih' => $selisih,
            'tipe' => $post['tipe'],
            'document_link' => $upload_po,
            'id_bank' => $post['bank'],
            'keterangan_kurang_bayar' => $post['keterangan_kurang_bayar'] ?? '',
            'keterangan_laporan' => trim((string) ($post['keterangan_laporan'] ?? '')),
            'sts_req' => 1,
            'created_by' => $this->auth->user_id(),
            'created_date' => date('Y-m-d H:i:s')
        ];

        $insert_header = $this->db->insert('kons_tr_expense_report_project_header', $data_insert_header);
        if (!$insert_header) {
            $this->db->trans_rollback();

            print_r('error insert header : ' . $this->db->error($insert_header));
            exit;
        }

        $insert_detail = empty($data_insert_detail) ? true : $this->db->insert_batch('kons_tr_expense_report_project_detail', $data_insert_detail);
        if (!$insert_detail) {
            $this->db->trans_rollback();

            print_r('error insert detail :' . $this->db->error($insert_detail));
            exit;
        }

        if (!empty($data_bukti_pengembalian)) {
            $insert_bukti_pengembalian = $this->db->insert_batch('kons_tr_expense_report_bukti_pengembalian', $data_bukti_pengembalian);
            if (!$insert_bukti_pengembalian) {
                $this->db->trans_rollback();

                print_r('error insert bukti pengembalian : ' . $this->db->error($insert_bukti_pengembalian));
                exit;
            }
        }

        // print_r($data_bukti_penggunaan);
        // exit;

        if (!empty($data_bukti_penggunaan)) {
            $insert_bukti_penggunaan = $this->db->insert_batch('kons_tr_bukti_penggunaan_expense', $data_bukti_penggunaan);
            if (!$insert_bukti_penggunaan) {
                $this->db->trans_rollback();

                print_r('error insert bukti penggunaan : ' . $this->db->last_query());
                exit;
            }
        }

        log_perubahan('Expense Report Project', 'Tambah', 'Expense report dibuat dan diajukan', 'expense', $id);

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();

            $valid = 0;
            $pesan = 'Please try again later !';
        } else {
            $this->db->trans_commit();

            $valid = 1;
            $pesan = 'Laporan tersimpan dan masuk antrian Appr Expense Report.';
        }

        echo json_encode([
            'status' => $valid,
            'pesan' => $pesan
        ]);
    }

    public function update_expense_report_subcont()
    {
        $post = $this->input->post();

        $this->db->trans_start();

        $id = $post['id_expense'];
        $log_lama = log_snapshot('expense', $id);
        $stored = $this->expense_project_settlement->header($id, true);
        $newFlow = $this->expense_project_settlement->isNew($stored);
        if ($newFlow) {
            $this->auth->restrict($this->managePermission);
            $allowManage = $this->auth->is_admin() || has_permission($this->managePermission);
            try {
                $this->expense_project_settlement->assertEditable($stored, $this->auth->user_id(), $allowManage);
                $post['id_header'] = $stored['id_header'];
                list($post, $flowCalc) = $this->expense_project_settlement->prepareInput($post, $this->auth->user_id(), $allowManage);
            } catch (Throwable $error) {
                $this->db->trans_rollback();
                echo json_encode(['status' => 0, 'pesan' => $error->getMessage()]);
                return;
            }
        }

        try {
            $this->validateEvidenceAndReason($post, $id, $newFlow);
        } catch (Throwable $error) {
            $this->db->trans_rollback();
            echo json_encode(['status' => 0, 'pesan' => $error->getMessage()]);
            return;
        }

        $config['upload_path'] = './uploads/expense_report_project/'; //path folder
        $config['allowed_types'] = 'jpg|jpeg|png|pdf'; //type yang dapat diakses bisa anda sesuaikan
        $config['max_size'] = 100000000; // Maximum file size in kilobytes (2MB).
        $config['encrypt_name'] = TRUE; // Encrypt the uploaded file's name.
        $config['remove_spaces'] = TRUE; // Remove spaces from the file name.

        $this->load->library('upload', $config);
        $this->upload->initialize($config);

        $upload_po = '';

        $data_bukti_penggunaan = [];
        $data_bukti_pengembalian = [];

        $files2 = $newFlow ? ['name' => []] : ($_FILES['bukti_pengembalian'] ?? ['name' => []]);
        $file_count2 = count($files2['name']);

        $config2['upload_path'] = './uploads/bukti_pengembalian_expense_report/'; //path folder
        $config2['allowed_types'] = 'jpg|jpeg|png|pdf'; //type yang dapat diakses bisa anda sesuaikan
        $config2['max_size'] = 100000000; // Maximum file size in kilobytes (2MB).
        $config2['encrypt_name'] = TRUE; // Encrypt the uploaded file's name.
        $config2['remove_spaces'] = TRUE; // Remove spaces from the file name.

        // $this->load->library('upload', $config);
        $this->upload->initialize($config2);

        for ($i = 0; $i < $file_count2; $i++) {
            $_FILES['bukti_pengembalian']['name'] = $files2['name'][$i];
            $_FILES['bukti_pengembalian']['type'] = $files2['type'][$i];
            $_FILES['bukti_pengembalian']['tmp_name'] = $files2['tmp_name'][$i];
            $_FILES['bukti_pengembalian']['error'] = $files2['error'][$i];
            $_FILES['bukti_pengembalian']['size'] = $files2['size'][$i];

            // Reinitialize the upload class for each file
            if ($this->upload->do_upload('bukti_pengembalian')) {
                // Handle success (save file information or any other action)
                $data = $this->upload->data();

                $data_bukti_pengembalian[] = [
                    'id_header_expense' => $id,
                    'document_link' => 'uploads/bukti_pengembalian_expense_report/' . $data['file_name'],
                    'created_by' => $this->auth->user_id(),
                    'created_date' => date('Y-m-d H:i:s')
                ];
            }
        }

        $upload_dir = './uploads/bukti_penggunaan_expense/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $confi3['upload_path'] = $upload_dir; //path folder
        $confi3['allowed_types'] = 'jpg|jpeg|png|pdf|xls|xlsx'; //type yang dapat diakses bisa anda sesuaikan
        $confi3['max_size'] = 2048; // KB (2MB)
        $confi3['encrypt_name'] = TRUE; // Encrypt the uploaded file's name.
        $confi3['remove_spaces'] = TRUE; // Remove spaces from the file name.

        $this->load->library('upload', $confi3);
        $this->upload->initialize($confi3);

        if (isset($post['detail_subcont'])) {
            foreach ($post['detail_subcont'] as $no => $item) {
                $id_detail_kasbon = $item['id_detail_kasbon'];
                $field_name = 'bukti_penggunaan_' . $no;
                if (isset($_FILES[$field_name]) && !empty($_FILES[$field_name]['name'])) {
                    $files3 = $_FILES[$field_name];
                    $file_count3 = is_array($files3['name']) ? count($files3['name']) : 0;
                    for ($i = 0; $i < $file_count3; $i++) {
                        if (!empty($files3['name'][$i])) {
                            $_FILES['temp_bukti']['name'] = $files3['name'][$i];
                            $_FILES['temp_bukti']['type'] = $files3['type'][$i];
                            $_FILES['temp_bukti']['tmp_name'] = $files3['tmp_name'][$i];
                            $_FILES['temp_bukti']['error'] = $files3['error'][$i];
                            $_FILES['temp_bukti']['size'] = $files3['size'][$i];

                            $this->upload->initialize($confi3);
                            if ($this->upload->do_upload('temp_bukti')) {
                                $data = $this->upload->data();
                                $data_bukti_penggunaan[] = [
                                    'id_header_expense' => $id,
                                    'id_detail_kasbon' => $id_detail_kasbon,
                                    'upload_file' => 'uploads/bukti_penggunaan_expense/' . $data['file_name'],
                                    'created_by' => $this->auth->user_id(),
                                    'created_date' => date('Y-m-d H:i:s')
                                ];
                            } else {
                                $this->db->trans_rollback();
                                echo json_encode(['status' => 0, 'pesan' => 'Upload nota ' . $files3['name'][$i] . ' gagal: ' . strip_tags($this->upload->display_errors())]);
                                return;
                            }
                        }
                    }
                }
            }
        }

        $data_insert_detail = [];

        $ttl_kasbon = 0;
        $ttl_expense_report = 0;

        if (isset($post['detail_subcont'])) {
            foreach ($post['detail_subcont'] as $item) {
                $qty_kasbon = str_replace(',', '', $item['qty_kasbon']);
                $nominal_kasbon = str_replace(',', '', $item['nominal_kasbon']);

                $qty_expense = str_replace(',', '', $item['qty_expense']) ?: 0;
                $nominal_expense = str_replace(',', '', $item['nominal_expense']) ?: 0;

                if ($qty_expense > 0 && $nominal_expense > 0) {
                    $data_insert_detail[] = [
                        'id_header_expense' => $id,
                        'id_header_kasbon' => $post['id_header'],
                        'id_spk_budgeting' => $post['id_spk_budgeting'],
                        'id_spk_penawaran' => $post['id_spk_penawaran'],
                        'id_penawaran' => $post['id_penawaran'],
                        'id_detail_kasbon' => $item['id_detail_kasbon'],
                        'tipe' => $post['tipe'],
                        'qty_expense' => $qty_expense,
                        'nominal_expense' => $nominal_expense,
                        'keterangan' => $item['keterangan'],
                        'created_by' => $this->auth->user_id(),
                        'created_date' => date('Y-m-d H:i:s')
                    ];
                }

                $ttl_kasbon += ($qty_kasbon * $nominal_kasbon);
                $ttl_expense_report += ($qty_expense * $nominal_expense);
            }
        }

        if (!empty($data_insert_detail)) {
            $this->db->delete('kons_tr_expense_report_project_detail', ['id_header_expense' => $post['id_expense']]);
        }
        // if (!empty($data_bukti_pengembalian)) {
        //     $this->db->delete('kons_tr_expense_report_bukti_pengembalian', ['id_header_expense' => $post['id_expense']]);
        // }

        $data_insert_header = [
            'total_expense_report' => $ttl_expense_report,
            'total_kasbon' => $ttl_kasbon,
            'selisih' => ($ttl_kasbon - $ttl_expense_report),
            'tipe' => $post['tipe'],
            'document_link' => $upload_po,
            'updated_by' => $this->auth->user_id(),
            'updated_date' => date('Y-m-d H:i:s')
        ];
        if (empty($upload_po)) {
            // $data_insert_header = [
            //     'total_expense_report' => $ttl_expense_report,
            //     'total_kasbon' => $ttl_kasbon,
            //     'selisih' => ($ttl_kasbon - $ttl_expense_report),
            //     'tipe' => $post['tipe'],
            //     'bank' => $post['kasbon_bank'],
            //     'bank_number' => $post['kasbon_bank_number'],
            //     'bank_account' => $post['kasbon_bank_account'],
            //     'updated_by' => $this->auth->user_id(),
            //     'updated_date' => date('Y-m-d H:i:s')
            // ];

            $data_insert_header = [
                'total_expense_report' => $ttl_expense_report,
                'total_kasbon' => $ttl_kasbon,
                'selisih' => ($ttl_kasbon - $ttl_expense_report),
                'tipe' => $post['tipe'],
                'keterangan_kurang_bayar' => $post['keterangan_kurang_bayar'],
                'updated_by' => $this->auth->user_id(),
                'updated_date' => date('Y-m-d H:i:s')
            ];
        }

        if ($newFlow) {
            $data_insert_header['total_kasbon'] = Expense_project_flow::amount($flowCalc['advance']);
            $data_insert_header['total_expense_report'] = Expense_project_flow::amount($flowCalc['actual']);
            $data_insert_header['selisih'] = ($flowCalc['advance'] - $flowCalc['actual']) / 100;
            $data_insert_header['keterangan_laporan'] = trim((string) ($post['keterangan_laporan'] ?? ''));
            $data_insert_header['sts_req'] = 1;
            $data_insert_header['reject_reason'] = '';
            $this->db->delete('kons_tr_expense_report_project_detail', ['id_header_expense' => $id]);
        }
        $update_header = $this->db->update('kons_tr_expense_report_project_header', $data_insert_header, ['id' => $post['id_expense']]);
        if (!$update_header) {
            $this->db->trans_rollback();

            print_r('error update header : ' . $this->db->error($update_header));
            exit;
        }

        if (!empty($data_insert_detail)) {
            $insert_detail = $this->db->insert_batch('kons_tr_expense_report_project_detail', $data_insert_detail);
            if (!$insert_detail) {
                $this->db->trans_rollback();

                print_r('error insert detail :' . $this->db->error($insert_detail));
                exit;
            }
        }

        if (!empty($data_bukti_pengembalian)) {
            $insert_bukti_pengembalian = $this->db->insert_batch('kons_tr_expense_report_bukti_pengembalian', $data_bukti_pengembalian);
            if (!$insert_bukti_pengembalian) {
                $this->db->trans_rollback();

                print_r('error insert bukti pengembalian : ' . $this->db->error($insert_bukti_pengembalian));
                exit;
            }
        }

        if (!empty($data_bukti_penggunaan)) {
            $insert_bukti_penggunaan = $this->db->insert_batch('kons_tr_bukti_penggunaan_expense', $data_bukti_penggunaan);
            if (!$insert_bukti_penggunaan) {
                $this->db->trans_rollback();

                print_r('error insert bukti penggunaan : ' . $this->db->error($insert_bukti_penggunaan));
                exit;
            }
        }

        log_perubahan('Expense Report Project', 'Ubah', 'Expense report diubah', 'expense', $id, $log_lama);

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();

            $valid = 0;
            $pesan = 'Please try again later !';
        } else {
            $this->db->trans_commit();

            $valid = 1;
            $pesan = $newFlow ? 'Laporan tersimpan dan masuk antrian Appr Expense Report.' : 'Expense data has been updated !';
        }

        echo json_encode([
            'status' => $valid,
            'pesan' => $pesan
        ]);
    }

    public function req_approval()
    {
        $id = $this->input->post('id');
        $header = $this->db->get_where('kons_tr_expense_report_project_header', ['id_header' => $id])->row_array();
        if ($header && $this->expense_project_settlement->isNew($header)) {
            $this->auth->restrict($this->managePermission);
            $allowManage = $this->auth->is_admin() || has_permission($this->managePermission);
            try {
                $this->expense_project_settlement->requestApproval($header['id'], $this->auth->user_id(), $allowManage);
                echo json_encode(['status' => 1, 'pesan' => 'Laporan diajukan untuk approval.']);
            } catch (Throwable $error) {
                echo json_encode(['status' => 0, 'pesan' => $error->getMessage()]);
            }
            return;
        }

        $this->db->trans_begin();

        $log_lama = [];
        foreach ($this->db->select('id')->get_where('kons_tr_expense_report_project_header', ['id_header' => $id])->result() as $expense) {
            $log_lama[$expense->id] = log_snapshot('expense', $expense->id);
        }

        $update_req_approval = $this->db->update('kons_tr_expense_report_project_header', ['sts_req' => 1], ['id_header' => $id]);
        if (!$update_req_approval) {
            $this->db->trans_rollback();

            print_r($this->db->error($update_req_approval));
            exit;
        }

        foreach ($log_lama as $id_expense => $lama) {
            log_perubahan('Expense Report Project', 'Ajukan', 'Diajukan untuk approval', 'expense', $id_expense, $lama);
        }

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();

            $valid = 0;
            $pesan = 'Please try again later !';
        } else {
            $this->db->trans_commit();

            $valid = 1;
            $pesan = 'Data status has been moved to requested approval !';
        }

        echo json_encode([
            'status' => $valid,
            'pesan' => $pesan
        ]);
    }

    public function req_app()
    {
        $id_spk_budgeting = $this->input->post('id_spk_budgeting');

        $this->db->trans_begin();

        $data_update = array();
        $log_lama = [];

        $this->db->select('a.id');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->where('a.sts', null);
        $this->db->where('a.flow_version <>', 2);
        $get_data_exp = $this->db->get()->result();

        foreach ($get_data_exp as $item) {
            $header = $this->expense_project_settlement->header($item->id, true);
            $allowManage = $this->auth->is_admin() || has_permission($this->managePermission);
            if ($this->expense_project_settlement->isNew($header)
                && (!$allowManage && (string) $header['created_by'] !== (string) $this->auth->user_id())) {
                continue;
            }
            $log_lama[$item->id] = log_snapshot('expense', $item->id);
            $data_update[] = [
                'id' => $item->id,
                'sts_req' => 1
            ];
        }

        if (!empty($data_update)) {
            $update_sts = $this->db->update_batch('kons_tr_expense_report_project_header', $data_update, 'id');
            if (!$update_sts) {
                $this->db->trans_rollback();

                print_r($this->db->last_query());
                exit;
            }
        }

        foreach ($log_lama as $id_expense => $lama) {
            log_perubahan('Expense Report Project', 'Ajukan', 'Diajukan untuk approval', 'expense', $id_expense, $lama);
        }

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();

            $valid = 0;
            $msg = 'Please try again later !';
        } else {
            $this->db->trans_commit();

            $valid = 1;
            $msg = 'Data has been changed to Request Approval !';
        }

        echo json_encode([
            'status' => $valid,
            'pesan' => $msg
        ]);
    }

    public function del_expense()
    {
        $id = $this->input->post('id');

        $this->db->trans_begin();

        $log_lama = [];
        foreach ($this->db->select('id')->get_where('kons_tr_expense_report_project_header', ['id_header' => $id])->result() as $expense) {
            $log_lama[$expense->id] = log_snapshot('expense', $expense->id);
        }

        $get_expense = $this->db->get_where('kons_tr_expense_report_project_header', array('id_header' => $id))->row();
        $berkas = [];

        if (!empty($get_expense)) {
            if ($this->expense_project_settlement->isNew((array) $get_expense)) {
                $this->auth->restrict($this->deletePermission);
                $allowManage = $this->auth->is_admin() || has_permission($this->managePermission);
                try {
                    $locked = $this->expense_project_settlement->header($get_expense->id, true);
                    $this->expense_project_settlement->assertEditable($locked, $this->auth->user_id(), $allowManage);
                } catch (Throwable $error) {
                    $this->db->trans_rollback();
                    echo json_encode(['status' => 0, 'pesan' => $error->getMessage()]);
                    return;
                }
            }
            $get_files = $this->db->get_where('kons_tr_bukti_penggunaan_expense', ['id_header_expense' => $get_expense->id])->result();
            foreach ($get_files as $f) {
                $berkas[] = $f->upload_file;
            }

            $get_files_kembali = $this->db->get_where('kons_tr_expense_report_bukti_pengembalian', ['id_header_expense' => $get_expense->id])->result();
            foreach ($get_files_kembali as $fk) {
                $berkas[] = $fk->upload_file ?? null;
            }

            $this->db->delete('kons_tr_bukti_penggunaan_expense', array('id_header_expense' => $get_expense->id));
            $this->db->delete('kons_tr_expense_report_bukti_pengembalian', array('id_header_expense' => $get_expense->id));
        }

        $this->db->delete('kons_tr_expense_report_project_header', array('id_header' => $id));
        $this->db->delete('kons_tr_expense_report_project_detail', array('id_header_kasbon' => $id));

        foreach ($log_lama as $id_expense => $lama) {
            log_perubahan('Expense Report Project', 'Hapus', 'Expense report dihapus', 'expense', $id_expense, $lama);
        }

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();

            $valid = 0;
            $pesan = 'Gagal menghapus data expense!';
        } else {
            $this->db->trans_commit();

            foreach (array_filter($berkas) as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }

            $valid = 1;
            $pesan = 'Data expense berhasil dihapus!';
        }

        echo json_encode([
            'status' => $valid,
            'pesan' => $pesan
        ]);
    }

    public function hitung_all_budget_on_process()
    {
        $id_spk_budgeting = $this->input->post('id_spk_budgeting');

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_subcont');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('a.tipe', 1);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_subcont = $this->db->get()->row();

        $nilai_kasbon_on_proses = $get_expense_subcont->ttl_expense_subcont;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_akomodasi');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('a.tipe', 2);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_akomodasi = $this->db->get()->row();

        $nilai_kasbon_on_proses_akomodasi = $get_expense_akomodasi->ttl_expense_akomodasi;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_others');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('a.tipe', 3);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_others = $this->db->get()->row();

        $nilai_kasbon_on_proses_others = $get_expense_others->ttl_expense_others;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_lab');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('a.tipe', 4);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_lab = $this->db->get()->row();

        $nilai_kasbon_on_proses_lab = $get_expense_lab->ttl_expense_lab;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_subcont_tenaga_ahli');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('a.tipe', 5);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_subcont_tenaga_ahli = $this->db->get()->row();

        $nilai_kasbon_on_proses_subcont_tenaga_ahli = $get_expense_subcont_tenaga_ahli->ttl_expense_subcont_tenaga_ahli;

        $this->db->select('SUM(a.total_expense_report) as ttl_expense_subcont_perusahaan');
        $this->db->from('kons_tr_expense_report_project_header a');
        $this->db->join('kons_tr_kasbon_project_header b', 'b.id = a.id_header');
        $this->db->where('b.metode_pembayaran', '1');
        $this->db->where('a.tipe', 6);
        $this->db->where('b.id_spk_budgeting', $id_spk_budgeting);
        $this->db->group_start();
        $this->db->where('a.sts', null);
        $this->db->or_where('a.sts <>', 1);
        $this->db->group_end();
        $get_expense_subcont_perusahaan = $this->db->get()->row();

        $nilai_kasbon_on_proses_subcont_perusahaan = $get_expense_subcont_perusahaan->ttl_expense_subcont_perusahaan;

        echo json_encode([
            'nilai_budget_subcont' => $nilai_kasbon_on_proses,
            'nilai_budget_akomodasi' => $nilai_kasbon_on_proses_akomodasi,
            'nilai_budget_others' => $nilai_kasbon_on_proses_others,
            'nilai_budget_lab' => $nilai_kasbon_on_proses_lab,
            'nilai_budget_subcont_tenaga_ahli' => $nilai_kasbon_on_proses_subcont_tenaga_ahli,
            'nilai_budget_subcont_perusahaan' => $nilai_kasbon_on_proses_subcont_perusahaan
        ]);
    }

    public function del_bukti_penggunaan()
    {
        $id = $this->input->post('id');
        $get_file = $this->db->get_where('kons_tr_bukti_penggunaan_expense', ['id' => $id])->row();
        if (!empty($get_file)) {
            $header = $this->expense_project_settlement->header($get_file->id_header_expense);
            if ($this->expense_project_settlement->isNew($header)) {
                $this->auth->restrict($this->managePermission);
                $allowManage = $this->auth->is_admin() || has_permission($this->managePermission);
                $this->db->trans_begin();
                try {
                    $header = $this->expense_project_settlement->header($header['id'], true);
                    $this->expense_project_settlement->assertEditable($header, $this->auth->user_id(), $allowManage);
                    $log_lama = log_snapshot('expense', $get_file->id_header_expense);
                    $this->db->delete('kons_tr_bukti_penggunaan_expense', ['id' => $id]);
                    log_perubahan('Expense Report Project', 'Ubah', 'Bukti penggunaan dihapus', 'expense', $get_file->id_header_expense, $log_lama);
                    if (!$this->db->trans_status()) {
                        throw new RuntimeException('Bukti gagal dihapus.');
                    }
                    $this->db->trans_commit();
                    if ($get_file->upload_file && is_file($get_file->upload_file)) {
                        unlink($get_file->upload_file);
                    }
                    echo json_encode(['status' => 1, 'pesan' => 'Bukti penggunaan dihapus.']);
                } catch (Throwable $error) {
                    $this->db->trans_rollback();
                    echo json_encode(['status' => 0, 'pesan' => $error->getMessage()]);
                }
                return;
            }
            $this->db->trans_begin();
            $log_lama = log_snapshot('expense', $get_file->id_header_expense);
            $this->db->delete('kons_tr_bukti_penggunaan_expense', ['id' => $id]);
            log_perubahan('Expense Report Project', 'Ubah', 'Bukti penggunaan dihapus', 'expense', $get_file->id_header_expense, $log_lama);
            $berhasil = $this->db->trans_status();
            $berhasil ? $this->db->trans_commit() : $this->db->trans_rollback();
            if ($berhasil && !empty($get_file->upload_file) && file_exists($get_file->upload_file)) {
                unlink($get_file->upload_file);
            }
            echo json_encode($berhasil
                ? ['status' => 1, 'pesan' => 'File bukti penggunaan berhasil dihapus']
                : ['status' => 0, 'pesan' => 'Bukti gagal dihapus.']);
        } else {
            echo json_encode(['status' => 0, 'pesan' => 'File bukti penggunaan tidak ditemukan']);
        }
    }

    public function del_bukti_pengembalian()
    {
        $id = $this->input->post('id');

        $this->db->trans_begin();

        $bukti = $this->db->get_where('kons_tr_expense_report_bukti_pengembalian', ['id' => $id])->row();
        $log_lama = $bukti ? log_snapshot('expense', $bukti->id_header_expense) : null;

        $del_bukti_penggunaan = $this->db->delete('kons_tr_expense_report_bukti_pengembalian', array('id' => $id));

        if ($bukti) {
            log_perubahan('Expense Report Project', 'Ubah', 'Bukti pengembalian dihapus', 'expense', $bukti->id_header_expense, $log_lama);
        }

        if ($this->db->trans_status() === false) {
            $this->db->trans_rollback();

            $valid = 0;
        } else {
            $this->db->trans_commit();

            $valid = 1;
        }

        echo json_encode([
            'status' => $valid
        ]);
    }

    public function set_jurnal_expense()
    {
        $post = $this->input->post();
        $header = $this->db->get_where('kons_tr_expense_report_project_header', ['id_header' => $post['id_header']])->row_array();
        if (!$header || $this->expense_project_settlement->isNew($header)) {
            try {
                if ($header && !$this->canReadNewReport($header)) {
                    throw new RuntimeException('Laporan tidak dapat diakses.');
                }
                $details = null;
                if (!empty($post['arr_total_expense'])) {
                    $validDetails = [];
                    foreach ($post['arr_total_expense'] as $id => $amount) {
                        if ($id !== 'undefined' && $id !== '' && $id !== null) {
                            $validDetails[] = ['id_detail_kasbon' => $id, 'qty_expense' => '1', 'nominal_expense' => $amount];
                        }
                    }
                    if (!empty($validDetails)) {
                        $details = $validDetails;
                    }
                }
                if (!$header) {
                    $this->auth->restrict($this->viewPermission);
                    $allowManage = $this->auth->is_admin() || has_permission($this->managePermission);
                    $this->expense_project_settlement->prepareInput(['id_header' => $post['id_header'], 'detail_subcont' => ($details ?? [])], $this->auth->user_id(), $allowManage);
                }
                $rows = $this->expense_project_settlement->preview($post['id_header'], $details);
                $previewExpenseId = $header['id'] ?? ($post['id_expense'] ?? '');
                if (empty($previewExpenseId)) {
                    $previewExpenseId = $this->Expense_report_project_model->preview_id_expense_report_header('format_expense');
                }
                echo json_encode($this->expense_project_settlement->previewResponse($rows, $previewExpenseId, $post['id_header']));
            } catch (Throwable $error) {
                echo json_encode(['hasil' => '<tr><td colspan="7">' . html_escape($error->getMessage()) . '</td></tr>', 'ttl_debit' => 0, 'ttl_kredit' => 0]);
            }
            return;
        }
        $this->Expense_report_project_model->set_jurnal_expense();
    }

    private function canReadNewReport(array $header)
    {
        if ($this->auth->is_admin() || has_permission($this->managePermission)) {
            return true;
        }
        if ((string) $header['created_by'] === (string) $this->auth->user_id()) {
            return has_permission($this->viewPermission);
        }
        return has_permission('Approval_Expense_Report_Project.View')
            || has_permission('Request_Payment.View') || has_permission('Expense_Project_Return.Verify');
    }

    private function settlementToken()
    {
        $token = $this->session->userdata('expense_settlement_token');
        if (!$token) {
            $token = bin2hex(random_bytes(32));
            $this->session->set_userdata('expense_settlement_token', $token);
        }
        return $token;
    }

    private function checkSettlementToken()
    {
        if ($this->input->method() !== 'post' || !hash_equals($this->settlementToken(), (string) $this->input->post('settlement_token'))) {
            throw new RuntimeException('Sesi form tidak valid. Muat ulang halaman.');
        }
    }

    public function verification()
    {
        $this->auth->restrict('Expense_Project_Return.Verify');
        $this->template->set('returns', $this->expense_project_settlement->listing($this->auth->user_id(), true));
        $this->template->set('finance', true);
        $this->template->title('Verifikasi Pengembalian Kasbon');
        $this->template->render('return_list');
    }

    public function return_detail()
    {
        $isAdmin = $this->auth->is_admin();
        $finance = $this->input->get('finance') === '1';
        $this->auth->restrict($finance && !$isAdmin ? 'Expense_Project_Return.Verify' : $this->viewPermission);
        try {
            $data = $this->expense_project_settlement->returnDetail($this->input->get('id'), $this->auth->user_id(), $finance, $isAdmin);
            $data['banks'] = $this->expense_project_settlement->banks();
            $detailKasbon = $this->db->get_where('kons_tr_kasbon_project_header', ['id' => $data['header']['id_header']])->row();
            $data['spk_no'] = $detailKasbon->id_spk_penawaran ?? '-';
            $detailCompany = $detailKasbon ? $this->db->query('SELECT c.nm_company FROM kons_tr_penawaran p JOIN kons_tr_company c ON c.id = p.company WHERE p.id_quotation = ? LIMIT 1', [$detailKasbon->id_penawaran])->row() : null;
            $data['company_name'] = $detailCompany->nm_company ?? '-';
            $detailUser = $this->db->get_where('users', ['id_user' => $data['header']['created_by']])->row();
            $data['requester'] = $detailUser->nm_lengkap ?? '-';
            $data['finance'] = $finance;
            $data['settlement_token'] = $this->settlementToken();
            $this->template->set($data);
            $this->template->title('Pengembalian Kasbon');
            $this->template->render('return_detail');
        } catch (Throwable $error) {
            show_error(html_escape($error->getMessage()), 403);
        }
    }

    public function submit_return()
    {
        $this->auth->restrict($this->managePermission);
        $file = null;
        try {
            $this->checkSettlementToken();
            $id = $this->input->post('expense_id');
            $isAdmin = $this->auth->is_admin();
            $detail = $this->expense_project_settlement->returnDetail($id, $this->auth->user_id(), false, $isAdmin);
            if ($detail['return']['status'] !== 'waiting_return') {
                throw new RuntimeException('Pengembalian tidak dapat diajukan.');
            }
            $directory = FCPATH . 'uploads/expense_returns/';
            if (!is_dir($directory) && !mkdir($directory, 0750, true)) {
                throw new RuntimeException('Folder bukti tidak tersedia.');
            }
            $this->upload->initialize(['upload_path' => $directory, 'allowed_types' => 'jpg|jpeg|png|pdf',
                'max_size' => 2048, 'encrypt_name' => true, 'detect_mime' => true]);
            if (!$this->upload->do_upload('return_proof')) {
                throw new RuntimeException(strip_tags($this->upload->display_errors()));
            }
            $uploaded = $this->upload->data();
            $file = $uploaded['file_name'];
            $this->expense_project_settlement->submitReturn($id, $this->auth->user_id(), $this->input->post('bank_id'),
                $this->input->post('transfer_date'), $this->input->post('amount'), $file, $isAdmin);
            echo json_encode(['status' => 1, 'pesan' => 'Bukti dikirim. Menunggu verifikasi Finance.']);
        } catch (Throwable $error) {
            if ($file) {
                unlink(FCPATH . 'uploads/expense_returns/' . basename($file));
            }
            echo json_encode(['status' => 0, 'pesan' => $error->getMessage()]);
        }
    }

    public function verify_return()
    {
        $allowAdmin = $this->auth->is_admin();
        if (!$allowAdmin) {
            $this->auth->restrict('Expense_Project_Return.Verify');
        }
        try {
            $this->checkSettlementToken();
            $decision = $this->input->post('decision');
            if (!in_array($decision, ['approve', 'reject'], true)) {
                throw new RuntimeException('Keputusan tidak valid.');
            }
            $this->expense_project_settlement->verifyReturn($this->input->post('expense_id'), $this->auth->user_id(),
                $decision === 'approve', (string) $this->input->post('note'), (array) $this->input->post('checks'), $allowAdmin);
            echo json_encode(['status' => 1, 'pesan' => $decision === 'approve' ? 'Pengembalian terverifikasi dan jurnal disimpan.' : 'Bukti ditolak. User diminta mengunggah ulang.']);
        } catch (Throwable $error) {
            echo json_encode(['status' => 0, 'pesan' => $error->getMessage()]);
        }
    }

    public function return_file($historyId)
    {
        $entry = $this->db->get_where('kons_tr_expense_project_return_history', ['id' => $historyId, 'action' => 'submit'])->row_array();
        if (!$entry) {
            show_404();
            return;
        }
        try {
            $isAdmin = $this->auth->is_admin();
            $finance = has_permission('Expense_Project_Return.Verify') || $isAdmin;
            if (!$finance) {
                $this->auth->restrict($this->viewPermission);
            }
            $this->expense_project_settlement->returnDetail($entry['expense_id'], $this->auth->user_id(), $finance, $isAdmin);
            $path = FCPATH . 'uploads/expense_returns/' . basename($entry['file_path']);
            if (!is_file($path)) {
                $path = APPPATH . 'private/expense_returns/' . basename($entry['file_path']); // file lama sebelum dipindah
            }
            if (!is_file($path)) {
                show_404();
                return;
            }
            $this->load->helper('download');
            force_download(basename($path), file_get_contents($path));
        } catch (Throwable $error) {
            show_error('Bukti tidak dapat diakses.', 403);
        }
    }

    // End Update Data Function
}
