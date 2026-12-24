<?php
// Uji Activity Log tahap 3C (Project Budgeting) lewat controller asli.
// Membuat dua database sementara dari struktur database lokal, tanpa menyalin data, lalu menghapusnya.
// Jalankan: php tests/ActivityLog3CTest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
// Controller budgeting membaca banyak field opsional; peringatannya tidak boleh masuk ke balasan JSON.
error_reporting(E_ERROR | E_PARSE);
define('APPPATH', dirname(__DIR__) . '/application/');
$sumber = 'uji_log_budget_' . getmypid();
$luar = $sumber . '_luar';
define('DBSF', $luar);
define('DBACC', $luar);

function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function site_url($uri = '') { return 'http://localhost/' . ltrim($uri, '/'); }
function html_escape($teks) { return htmlspecialchars($teks, ENT_QUOTES); }
function has_permission($izin) { return true; }
function &get_instance() { return $GLOBALS['CI']; }
function cek($kondisi, $pesan) { if (!$kondisi) { throw new RuntimeException($pesan); } }

/** Pengganti library CodeIgniter yang tidak diuji di sini: semua panggilannya diterima. */
class Diam
{
    public $userdata = [];
    public function __call($nama, $arg) { return null; }
}
class FakeAuth
{
    public function user_id() { return '7'; }
    public function user_name() { return 'uji'; }
    public function is_admin() { return true; }
    public function has_permission($izin) { return true; }
    public function restrict($izin) {}
}
class FakeInput
{
    public $post = [];
    public function post($key = null) { return $key === null ? $this->post : ($this->post[$key] ?? null); }
    public function ip_address() { return '127.0.0.1'; }
}
#[\AllowDynamicProperties]
class CI_Model
{
    public function __construct() {}
    public function __get($key) { return get_instance()->$key; }
}
class BF_Model extends CI_Model {}
#[\AllowDynamicProperties]
class Admin_Controller {}

require APPPATH . 'config/development/database.php';
$cfg = $db['default'];
$admin = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password']);
$admin->query("SET SESSION sql_mode='', lock_wait_timeout=5");
register_shutdown_function(function () use ($admin, $sumber) { $admin->query("DROP DATABASE IF EXISTS `$sumber`"); });
$tabel = ['kons_tr_spk_penawaran', 'kons_tr_penawaran', 'kons_tr_spk_budgeting', 'kons_master_biaya', 'kons_master_lab',
    'kons_master_tenaga_ahli', 'kons_master_subcont_perusahaan', 'kons_master_paket', 'kons_master_konsultasi_header', 'users', 'activity_logs'];
foreach (['akomodasi', 'others', 'lab', 'subcont_tenaga_ahli', 'subcont_perusahaan', 'aktifitas'] as $b) { $tabel[] = "kons_tr_spk_budgeting_$b"; }
foreach (['akomodasi', 'others', 'lab', 'subcont_tenaga_ahli', 'subcont_perusahaan'] as $b) { $tabel[] = "kons_tr_penawaran_$b"; }
cek($admin->query("CREATE DATABASE `$sumber`"), $admin->error);
foreach ($tabel as $t) { cek($admin->query("CREATE TABLE `$sumber`.`$t` LIKE `db_consultant_new`.`$t`"), $admin->error); }

require BASEPATH . 'database/DB.php';
$cfg = ['database' => $sumber, 'db_debug' => false, 'stricton' => false] + $cfg;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->db->query("SET SESSION sql_mode=''");
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
$CI->session = $CI->load = $CI->template = $CI->output = $CI->upload = new Diam();

require APPPATH . 'helpers/activity_log_helper.php';
foreach (['project_budgeting/models/Project_budgeting_model', 'project_budgeting/controllers/Project_budgeting',
    'approval_project_budgeting/controllers/Approval_project_budgeting', 'activity_log/models/Activity_log_model'] as $file) {
    require_once APPPATH . "modules/$file.php";
}
$CI->Project_budgeting_model = new class extends Project_budgeting_model {
    private $n = 0;
    public function generate_id_spk_budgeting() { return 'BUDGET-' . ++$this->n; }
};

$kirim = function ($kelas, $method, array $post) use ($CI) {
    $CI->input->post = $post;
    $_FILES = [];
    $_POST = $post;
    $objek = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
    foreach (get_object_vars($CI) as $nama => $nilai) {
        property_exists($objek, $nama) ? (new ReflectionProperty($objek, $nama))->setValue($objek, $nilai) : $objek->$nama = $nilai;
    }
    if (property_exists($objek, 'editKomisiUsers')) {
        (new ReflectionProperty($objek, 'editKomisiUsers'))->setValue($objek, ['7']);
    }
    ob_start();
    try {
        $objek->$method();
    } finally {
        $isi = ob_get_clean();
        $terbuka = $CI->db->trans_active();
        while ($CI->db->trans_active()) { $CI->db->trans_rollback(); }
    }
    cek(!$terbuka, "$kelas::$method meninggalkan transaksi terbuka");
    $hasil = json_decode($isi, true);
    cek(is_array($hasil), "$kelas::$method menjawab: " . substr($isi, 0, 300));
    return $hasil;
};
$isi = function ($t, array $data) use ($CI) { cek($CI->db->insert($t, $data), $t . ': ' . $CI->db->error()['message']); };
$satu = function ($t, array $where) use ($CI) { return $CI->db->get_where($t, $where)->row_array(); };
$log = function ($id) use ($CI) {
    $row = $CI->db->where('ref_id', $id)->order_by('id', 'desc')->limit(1)->get('activity_logs')->row_array();
    cek($row, "log $id tidak ditemukan");
    return $row + ['isi' => json_decode($row['data'] ?? '[]', true)];
};
$aksi = function ($id) use ($CI) { return array_column($CI->db->order_by('id')->get_where('activity_logs', ['ref_id' => $id])->result_array(), 'action'); };
$sama = function ($nyata, $harus, $pesan = '') { cek($nyata === $harus, $pesan . ' seharusnya ' . json_encode($harus) . ', hasil ' . json_encode($nyata)); };
$gagalkan = function (callable $jalan) use ($admin, $sumber) {
    $admin->select_db($sumber);
    $admin->query("CREATE TRIGGER gagal_log BEFORE INSERT ON activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='uji'");
    try { return $jalan(); } finally { $admin->query('DROP TRIGGER gagal_log'); }
};
$detail = function ($id) use ($log) {
    $hasil = [];
    foreach ((new Activity_log_model())->get_detail($log($id)['id'])['perubahan'] as $p) { $hasil[$p['label']] = [$p['lama'], $p['baru']]; }
    return $hasil;
};

$isi('kons_master_biaya', ['id' => 3, 'nm_biaya' => 'Hotel']);
$isi('kons_master_lab', ['id' => 4, 'isu_lingkungan' => 'Air limbah']);
$isi('kons_master_tenaga_ahli', ['id' => 5, 'nm_biaya' => 'Ahli K3']);
$isi('kons_master_subcont_perusahaan', ['id' => 6, 'nm_biaya' => 'PT Sub']);
$isi('kons_master_konsultasi_header', ['id_konsultasi_h' => 'KH1', 'id_paket' => 0, 'nm_paket' => 'Paket ISO']);
$isi('kons_tr_penawaran', ['id_quotation' => 'PNW-1', 'ppn' => 0, 'grand_total' => 10000]);
$isi('kons_tr_spk_penawaran', ['id_spk_penawaran' => 'SPK-1', 'id_penawaran' => 'PNW-1', 'nm_customer' => 'PT Uji', 'id_project' => 'KH1', 'nm_project_leader' => 'Lead Uji', 'nilai_kontrak_bersih' => 9000]);
foreach (['akomodasi' => 3, 'others' => 3, 'lab' => 4, 'subcont_tenaga_ahli' => 5, 'subcont_perusahaan' => 6] as $b => $item) {
    $isi("kons_tr_penawaran_$b", ['id' => 10, 'id_penawaran' => 'PNW-1', 'id_item' => $item, 'nm_item' => $b === 'akomodasi' || $b === 'others' ? 'Hotel' : ($b === 'lab' ? 'Air limbah' : ($b === 'subcont_perusahaan' ? 'PT Sub' : 'Ahli K3')),
        'qty' => 1, 'price_unit' => 500] + ($b === 'akomodasi' ? ['total' => 500] : ['price_unit_budget' => 500, 'total_budget' => 500]));
}

$form = function ($hotel) {
    $post = ['id_spk_penawaran' => 'SPK-1', 'pic' => 'Budi', 'jabatan_pic' => '', 'kontak_pic' => '', 'summary_mandays' => 2, 'summary_mandays_internal' => 2,
        'summary_mandays_tandem' => 0, 'summary_biaya_act' => 100, 'summary_biaya_tandem' => 0];
    foreach (['akomodasi', 'others', 'lab', 'subcont_tenaga_ahli', 'subcont_perusahaan'] as $b) {
        $qty = $b === 'akomodasi' ? $hotel : 1;
        $post["summary_biaya_$b"] = $qty * 500;
        $post["summary_biaya_{$b}_after"] = 0;
        $post["summary_biaya_{$b}_result_value"] = 0;
        $post["ttl_total_{$b}_before"] = 0;
        $post["{$b}_final"] = [["id_$b" => 10, 'qty' => (string) $qty, 'price_unit' => '500', 'total' => (string) ($qty * 500)]];
    }
    return $post;
};
$budget = function () use ($satu) { return $satu('kons_tr_spk_budgeting', ['id_spk_penawaran' => 'SPK-1']); };

$tests = [];
$tests['simpan pertama: Tambah, rincian bernama'] = function () use ($kirim, $form, $log, $sama) {
    $sama($kirim('Project_budgeting', 'save_budgeting', $form(2))['status'], 1);
    $r = $log('SPK-1');
    $sama([$r['module'], $r['action'], $r['ref_table'], $r['ref_no']], ['Project Budgeting', 'Tambah', 'kons_tr_spk_budgeting', 'SPK-1']);
    $d = $r['isi']['detail_changes'];
    foreach (['Akomodasi: Hotel' => '2 x 500.00 = 1,000.00', 'Others: Hotel' => '1 x 500.00 = 500.00', 'Lab: Air limbah' => '1 x 500.00 = 500.00',
        'Subcont Tenaga Ahli: Ahli K3' => '1 x 500.00 = 500.00', 'Subcont Perusahaan: PT Sub' => '1 x 500.00 = 500.00', 'Paket konsultasi' => 'Paket ISO'] as $label => $nilai) {
        $sama($d[$label]['new'] ?? null, $nilai, $label);
    }
};
$tests['simpan ulang: ID baru, riwayat tetap satu, hanya yang berubah'] = function () use ($kirim, $form, $log, $aksi, $sama, $budget) {
    $sama($kirim('Project_budgeting', 'save_budgeting', $form(3))['status'], 1);
    $sama($budget()['id_spk_budgeting'], 'BUDGET-2');
    $r = $log('SPK-1');
    $sama([$r['action'], $r['isi']['new']['id_spk_budgeting']], ['Ubah', 'BUDGET-2']);
    $sama(array_keys($r['isi']['detail_changes']), ['Akomodasi: Hotel']);
    $sama($aksi('SPK-1'), ['Tambah', 'Ubah']);
};
$tests['tolak dan setujui memakai ID budgeting, tercatat di nomor SPK'] = function () use ($kirim, $log, $detail, $sama) {
    $sama($kirim('Approval_project_budgeting', 'reject_budget', ['id_spk_budgeting' => 'BUDGET-2', 'reject_reason' => 'Hotel mahal'])['status'], 1);
    $sama($log('SPK-1')['module'], 'Appr Project Budgeting');
    $d = $detail('SPK-1');
    $sama([$d['Status budgeting'][1], $d['Alasan ditolak'][1]], ['Rejected', 'Hotel mahal']);
    $sama($kirim('Approval_project_budgeting', 'approve_budget', ['id_spk_budgeting' => 'BUDGET-2'])['status'], 1);
    $sama($detail('SPK-1')['Status budgeting'], ['Rejected', 'Approved']);
};
$tests['log gagal membatalkan simpan, tolak, hapus'] = function () use ($kirim, $form, $gagalkan, $sama, $budget, $CI) {
    $gagalkan(function () use ($kirim, $form) {
        $kirim('Project_budgeting', 'save_budgeting', $form(9));
        $kirim('Approval_project_budgeting', 'reject_budget', ['id_spk_budgeting' => 'BUDGET-2', 'reject_reason' => 'x']);
        $kirim('Approval_project_budgeting', 'del_spk_budgeting', ['id' => 'BUDGET-2']);
    });
    $h = $budget();
    $sama([$h['id_spk_budgeting'], (string) $h['sts']], ['BUDGET-2', '1']);
    $sama($CI->db->get_where('kons_tr_spk_budgeting_akomodasi', ['id_spk_budgeting' => 'BUDGET-2'])->row()->qty_final + 0.0, 3.0);
};
$tests['hapus dari kedua modul menyimpan isi'] = function () use ($kirim, $form, $log, $sama, $budget, $CI) {
    $CI->db->update('kons_tr_spk_budgeting', ['sts' => null], ['id_spk_budgeting' => 'BUDGET-2']);
    $sama($kirim('Project_budgeting', 'del_spk_budgeting', ['id' => 'BUDGET-2'])['status'], 1);
    $r = $log('SPK-1');
    $sama([$r['action'], $r['module'], $r['isi']['detail_changes']['Akomodasi: Hotel']['old']], ['Hapus', 'Project Budgeting', '3 x 500.00 = 1,500.00']);
    cek(!$budget(), 'budgeting belum terhapus');
    $kirim('Project_budgeting', 'save_budgeting', $form(1));
    $id = $budget()['id_spk_budgeting'];
    $sama($kirim('Approval_project_budgeting', 'del_spk_budgeting', ['id' => $id])['status'], 1);
    $sama([$log('SPK-1')['action'], $log('SPK-1')['module']], ['Hapus', 'Appr Project Budgeting']);
    cek(strpos(log_tombol_riwayat('kons_tr_spk_budgeting', 'SPK-1'), 'ref_id=SPK-1') !== false, 'alamat riwayat salah');
};

$gagal = 0;
foreach ($tests as $nama => $uji) {
    try { $uji(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: {$e->getMessage()} (" . basename($e->getFile()) . ":{$e->getLine()})\n"; }
}
echo count($tests) - $gagal . ' dari ' . count($tests) . " lolos\n";
exit($gagal ? 1 : 0);
