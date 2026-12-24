<?php
// Uji Activity Log tahap 4B-3 (Laporan Kunjungan) lewat controller dan model asli.
// Struktur tabel disalin dari database lokal ke database sementara, tanpa data.
// Jalankan: php tests/ActivityLog4B3Test.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
error_reporting(E_ERROR | E_PARSE);
$sumber = 'uji_log_laporan_' . getmypid();

function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function has_permission($izin) { return true; }
function html_escape($teks) { return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8'); }
function base_url($uri = '') { return 'http://localhost/' . ltrim($uri, '/'); }
function site_url($uri = '') { return 'http://localhost/' . ltrim($uri, '/'); }
function &get_instance() { return $GLOBALS['CI']; }
function cek($kondisi, $pesan) { if (!$kondisi) { throw new RuntimeException($pesan); } }

class FakeAuth
{
    public function user_id() { return 7; }
    public function is_admin() { return true; }
    public function has_permission($izin) { return true; }
    public function restrict($izin) {}
}
class FakeInput
{
    public function post($key = null) { return $key === null ? $_POST : ($_POST[$key] ?? null); }
    public function ip_address() { return '127.0.0.1'; }
}
#[\AllowDynamicProperties]
class Admin_Controller {}
#[\AllowDynamicProperties]
class CI_Model
{
    public function __get($key) { return get_instance()->$key; }
}
class BF_Model extends CI_Model
{
    public function __construct() {}
}

require APPPATH . 'config/development/database.php';
$cfg = $db['default'];
$admin = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password']);
$admin->query("SET SESSION lock_wait_timeout=5");
register_shutdown_function(function () use ($admin, $sumber) { $admin->query("DROP DATABASE IF EXISTS `$sumber`"); });
cek($admin->query("CREATE DATABASE `$sumber`"), $admin->error);
$tabel = ['visit_report_headers', 'visit_report_activities', 'visit_report_action_plans', 'visit_report_improvements'];
foreach (array_merge($tabel, ['activity_logs', 'users']) as $t) {
    cek($admin->query("CREATE TABLE `$sumber`.`$t` LIKE `db_consultant_new`.`$t`"), $admin->error);
}

require BASEPATH . 'database/DB.php';
$cfg = ['database' => $sumber, 'db_debug' => false, 'stricton' => false] + $cfg;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->db->query("SET SESSION sql_mode=''");
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();

require APPPATH . 'helpers/activity_log_helper.php';
require_once APPPATH . 'modules/laporan_kunjungan/models/Laporan_kunjungan_model.php';
require_once APPPATH . 'modules/laporan_kunjungan/controllers/Laporan_kunjungan.php';
require_once APPPATH . 'modules/activity_log/models/Activity_log_model.php';
$CI->Laporan_kunjungan_model = new Laporan_kunjungan_model();

$panggil = function ($method, array $post = [], array $arg = []) use ($CI) {
    $_POST = $post;
    $objek = (new ReflectionClass('Laporan_kunjungan'))->newInstanceWithoutConstructor();
    foreach (get_object_vars($CI) as $nama => $nilai) { $objek->$nama = $nilai; }
    ob_start();
    $objek->$method(...$arg);
    $hasil = json_decode(ob_get_clean(), true);
    cek(!$CI->db->trans_active(), "$method meninggalkan transaksi terbuka");
    cek(is_array($hasil), "$method tidak membalas JSON");
    return $hasil;
};
$akhir = function () use ($CI) {
    $row = $CI->db->order_by('id', 'desc')->limit(1)->get('activity_logs')->row_array();
    cek($row, 'log tidak ditemukan');
    return $row;
};
$detail = function () use ($akhir) {
    $hasil = [];
    foreach ((new Activity_log_model())->get_detail($akhir()['id'])['perubahan'] as $p) { $hasil[$p['label']] = [$p['lama'], $p['baru']]; }
    return $hasil;
};
$jumlah = function () use ($CI) { return (int) $CI->db->count_all('activity_logs'); };
$sama = function ($nyata, $harus, $pesan = '') { cek($nyata === $harus, $pesan . ' seharusnya ' . json_encode($harus) . ', hasil ' . json_encode($nyata)); };
$potret = function () use ($CI, $tabel) {
    $isi = [];
    foreach (array_merge($tabel, ['activity_logs']) as $t) { $isi[$t] = $CI->db->order_by('id')->get($t)->result_array(); }
    return $isi;
};
$cekLog = function ($aksi, $keterangan, $id) use ($akhir, $sama) {
    $log = $akhir();
    $nomor = get_instance()->db->get_where('activity_logs', ['ref_id' => (string) $id])->row()->ref_no;
    $sama([$log['module'], $log['action'], $log['description'], $log['ref_table'], $log['ref_id'], $log['ref_no'], (string) $log['created_by']],
        ['Laporan Kunjungan', $aksi, $keterangan, 'visit_report_headers', (string) $id, $nomor, '7'], 'kepala log');
    cek(strpos((string) $nomor, 'VR') === 0, 'nomor laporan tidak ikut tercatat');
};

$form = function (array $ubah = []) {
    return $ubah + [
        'id_spk_penawaran' => 'SPK/UJI/1', 'company_name' => 'PT Contoh', 'project_name' => 'Project Uji', 'visit_date' => '2026-12-08',
        'start_time' => '2026-12-08 09:00:00', 'finish_time' => '', 'consultant_id' => '7', 'consultant_name' => 'Staf Uji', 'save_type' => 'draft',
        'activities' => [['activity_source' => 'custom', 'activity_name' => 'Gap Analysis', 'group_key' => 'a']],
        'action_plans' => [['group_key' => 'a', 'activity_index' => 0, 'description' => 'Lengkapi SOP', 'pic' => 'Budi', 'due_date' => '2026-12-15', 'status' => 'progress']],
        'improvements' => [['potensi_improvement' => 'Arsip digital', 'hasil_improvement' => '', 'status' => 'progress']],
    ];
};
$idBaris = function ($t, $header) use ($CI) { return (string) $CI->db->get_where($t, ['report_id' => $header])->row()->id; };

// ---------- Tambah ----------
$balas = $panggil('save', $form());
$sama($balas['status'], 1, 'simpan draf');
$id = $balas['header_id'];
$cekLog('Tambah', 'Laporan disimpan sebagai draf', $id);
$d = $detail();
$sama([$d['Perusahaan'], $d['Status'], $d['Kegiatan 1'], $d['Action plan 1'], $d['Improvement 1']],
    [['', 'PT Contoh'], ['', 'Draf'], ['', 'Gap Analysis'], ['', '[Gap Analysis] Lengkapi SOP, PIC Budi, 2026-12-15, progress'], ['', 'Arsip digital; hasil: ; progress']], 'isi log tambah');
echo "LOLOS  simpan draf tercatat sebagai Tambah\n";

// ---------- Ubah dan finalkan ----------
$n = $jumlah();
$sama($panggil('update', $form(['id' => $id]))['status'], 1, 'simpan ulang');
$sama($jumlah(), $n, 'simpan ulang tanpa perubahan tidak boleh menambah log');
$sama($panggil('update', $form(['id' => $id, 'company_name' => 'PT Contoh Baru']))['status'], 1, 'ubah');
$cekLog('Ubah', 'Laporan diubah', $id);
$sama($detail(), ['Perusahaan' => ['PT Contoh', 'PT Contoh Baru']], 'isi log ubah');
echo "LOLOS  ubah draf hanya mencatat yang berubah\n";

// ---------- Status (empat fungsi) ----------
$plan = $idBaris('visit_report_action_plans', $id);
$imp = $idBaris('visit_report_improvements', $id);

$sama($panggil('update_action_plan_status', ['id_plan' => $plan, 'status' => 'done'])['status'], 1, 'action plan done');
$cekLog('Ubah', 'Status action plan diubah', $id);
$sama($detail(), ['Action plan 1' => ['[Gap Analysis] Lengkapi SOP, PIC Budi, 2026-12-15, progress', '[Gap Analysis] Lengkapi SOP, PIC Budi, 2026-12-15, done']], 'log action plan done');
$n = $jumlah();
$sama($panggil('update_action_plan_status', ['id_plan' => $plan, 'status' => 'done'])['status'], 0, 'done dua kali tetap ditolak');
$sama($panggil('update_action_plan_status', ['id_plan' => '999999', 'status' => 'done'])['status'], 0, 'action plan tidak ada');
$sama($jumlah(), $n, 'penolakan tidak boleh dicatat');

$sama($panggil('toggle_action_plan_status', ['id' => $plan, 'status' => 'progress'])['status'], 1, 'toggle action plan');
$cekLog('Ubah', 'Status action plan diubah', $id);
$sama($detail()['Action plan 1'][1], '[Gap Analysis] Lengkapi SOP, PIC Budi, 2026-12-15, progress', 'log toggle action plan');

$sama($panggil('toggle_improvement_status', ['id' => $imp, 'status' => 'done'])['status'], 1, 'toggle improvement');
$cekLog('Ubah', 'Status improvement diubah', $id);
$sama($detail(), ['Improvement 1' => ['Arsip digital; hasil: ; progress', 'Arsip digital; hasil: ; done']], 'log toggle improvement');

$sama($panggil('update_improvement_hasil', ['id' => $imp, 'hasil_improvement' => 'Sudah dipakai'])['status'], 1, 'hasil improvement');
$cekLog('Ubah', 'Hasil improvement diubah', $id);
$sama($detail(), ['Improvement 1' => ['Arsip digital; hasil: ; done', 'Arsip digital; hasil: Sudah dipakai; done']], 'log hasil');
$n = $jumlah();
$sama($panggil('update_improvement_hasil', ['id' => $imp, 'hasil_improvement' => 'Sudah dipakai'])['status'], 1, 'hasil sama');
// Perilaku lama: baris yang tidak ada tetap dijawab berhasil.
$sama($panggil('toggle_improvement_status', ['id' => '999999', 'status' => 'done'])['status'], 1, 'improvement tidak ada');
$sama($jumlah(), $n, 'tanpa perubahan tidak boleh dicatat');
echo "LOLOS  empat fungsi status tercatat pada laporan induk\n";

// ---------- Log gagal ----------
$admin->select_db($sumber);
$gagalkan = function () use ($admin) {
    cek($admin->query("CREATE TRIGGER gagal_log BEFORE INSERT ON activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='uji'"), $admin->error);
};
$sebelum = $potret();
$gagalkan();
$aksi = [
    'save' => [$form(['save_type' => 'draft']), []],
    'update' => [$form(['id' => $id, 'company_name' => 'Gagal']), []],
    'delete' => [[], [$id]],
    'update_action_plan_status' => [['id_plan' => $plan, 'status' => 'done'], []],
    'toggle_action_plan_status' => [['id' => $plan, 'status' => 'done'], []],
    'toggle_improvement_status' => [['id' => $imp, 'status' => 'progress'], []],
    'update_improvement_hasil' => [['id' => $imp, 'hasil_improvement' => 'Gagal'], []],
];
foreach ($aksi as $method => list($post, $arg)) {
    $balas = $panggil($method, $post, $arg);
    cek($balas['status'] === 0 && !empty($balas['pesan']), "$method harus membalas status 0 dan pesan saat log gagal");
    $sama($potret(), $sebelum, "data berubah walau log $method gagal");
}
$admin->query('DROP TRIGGER gagal_log');
echo "LOLOS  log gagal membatalkan ketujuh aksi\n";

// ---------- Finalkan ----------
$final = $form(['id' => $id, 'save_type' => 'final', 'company_name' => 'PT Contoh Baru', 'finish_time' => '2026-12-08 11:00:00',
    'improvements' => [['potensi_improvement' => 'Arsip digital', 'hasil_improvement' => 'Sudah dipakai', 'status' => 'done']]]);
$sama($panggil('update', $final)['status'], 1, 'finalkan');
$cekLog('Ubah', 'Laporan difinalkan', $id);
$sama($detail(), ['Waktu selesai' => ['', '11:00:00'], 'Status' => ['Draf', 'Final']], 'log final');
$n = $jumlah();
$sama($panggil('delete', [], [$id])['status'], 0, 'laporan final tidak boleh dihapus');
$sama($jumlah(), $n, 'penolakan hapus tidak boleh dicatat');
$balas = $panggil('save', ['save_type' => 'final', 'finish_time' => '2026-12-08 11:00:00'] + $form());
$sama($balas['status'], 1, 'simpan langsung final');
$cekLog('Tambah', 'Laporan disimpan sebagai final', $balas['header_id']);
$sama($detail()['Status'], ['', 'Final'], 'status tambah final');
echo "LOLOS  final terlihat dari perubahan Status\n";

// ---------- Hapus ----------
$draf = $panggil('save', $form())['header_id'];
$sama($panggil('delete', [], [$draf])['status'], 1, 'hapus draf');
$cekLog('Hapus', 'Laporan dihapus', $draf);
$d = $detail();
$sama([$d['Perusahaan'], $d['Kegiatan 1'], $d['Action plan 1'][1], $d['Improvement 1'][1]], [['PT Contoh', ''], ['Gap Analysis', ''], '', ''], 'isi log hapus');
echo "LOLOS  hapus draf menyimpan isi lengkap\n";

// ---------- Tombol Riwayat ----------
$url = 'ref_table=visit_report_headers&amp;ref_id=' . $id;
$daftar = $panggil('get_data_visit_reports', ['draw' => 1, 'start' => 0, 'length' => 10]);
cek(strpos(implode('', array_column($daftar['data'], 'action')), $url . '"') !== false, 'tombol Riwayat tidak ada di daftar laporan');

$spk_info = (object) ['nm_customer' => 'PT Contoh', 'nm_project' => 'Project Uji', 'nm_paket' => '', 'waktu_to' => null];
$visit_list = $CI->db->get_where('visit_report_headers', ['id' => $id])->result();
ob_start();
include APPPATH . 'modules/laporan_kunjungan/views/view_spk.php';
cek(strpos(ob_get_clean(), $url . '"') !== false, 'tombol Riwayat tidak ada di View SPK');
echo "LOLOS  tombol Riwayat di daftar laporan dan View SPK\n";

echo "7 dari 7 lolos\n";
