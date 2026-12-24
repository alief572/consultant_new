<?php
// Uji Activity Log tahap 3B (SPK) lewat controller asli.
// Membuat dua database sementara dari struktur database lokal, tanpa menyalin data, lalu menghapusnya.
// Jalankan: php tests/ActivityLog3BTest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
// Controller SPK membaca banyak field opsional; peringatannya tidak boleh masuk ke balasan JSON.
error_reporting(E_ERROR | E_PARSE);
define('APPPATH', dirname(__DIR__) . '/application/');
$sumber = 'uji_log_spk_' . getmypid();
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
$tabel = ['kons_tr_spk_penawaran', 'kons_tr_spk_penawaran_payment', 'kons_tr_spk_penawaran_subcont', 'kons_tr_spk_aktifitas',
    'kons_tr_spk_penawaran_history', 'kons_tr_spk_aktifitas_history', 'kons_tr_spk_penawaran_payment_history',
    'kons_tr_spk_penawaran_subcont_history', 'kons_tr_penawaran', 'kons_tr_penawaran_aktifitas',
    'kons_master_aktifitas', 'customer', 'users', 'kons_tr_company', 'kons_master_paket', 'kons_master_konsultasi_header', 'activity_logs'];
cek($admin->query("CREATE DATABASE `$sumber`"), $admin->error);
foreach ($tabel as $t) { cek($admin->query("CREATE TABLE `$sumber`.`$t` LIKE `db_consultant_new`.`$t`"), $admin->error); }
// Tabel log komisi dibuat dari skrip modulnya, karena belum dijalankan di database lokal.
preg_match('/CREATE TABLE IF NOT EXISTS `kons_tr_spk_komisi_log`.*?;/s', file_get_contents(APPPATH . 'modules/spk_penawaran/sql/edit_komisi.sql'), $skrip);
$admin->select_db($sumber);
cek($admin->query($skrip[0]), $admin->error);
// SPK non konsultasi tidak punya tabel di database lokal; pengganti ini hanya memuat kolom yang ditulis controller.
$admin->query("CREATE TABLE `$sumber`.kons_tr_spk_non_kons (id_spk_penawaran varchar(50), id_penawaran varchar(50), sts_spk varchar(2),
    isu_khusus text, input_by varchar(20), input_date datetime, deleted_by varchar(20), deleted_date datetime)");

// Controller membaca tabel karyawan lewat koneksi utama dengan nama database HR.
define('DBHR', $sumber);
$admin->query("CREATE TABLE `$sumber`.employees (id varchar(20), name varchar(100))");
foreach (["divisions", "companies", "departments"] as $t) { $admin->query("CREATE TABLE `$sumber`.$t (id varchar(20), name varchar(100), company_id varchar(20))"); }

require BASEPATH . 'database/DB.php';
$cfg = ['database' => $sumber, 'db_debug' => false, 'stricton' => false] + $cfg;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->db->query("SET SESSION sql_mode=''");
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
$CI->session = $CI->load = $CI->template = $CI->output = $CI->upload = new Diam();
$CI->dbhr = new class {
    public function __call($nama, $arg) { return $this; }
    public function row() { return (object) ['name' => 'Nama HR', 'nm_karyawan' => 'Nama HR']; }
    public function result() { return []; }
};

require APPPATH . 'helpers/activity_log_helper.php';
foreach (['spk_penawaran/models/Spk_penawaran_model', 'spk_penawaran/controllers/Spk_penawaran',
    'approval_spk_sales_konsultan/controllers/Approval_spk_sales_konsultan', 'approval_spk_project_leader/controllers/Approval_spk_project_leader',
    'approval_spk_manager_sales/controllers/Approval_spk_manager_sales', 'approval_spk_direktur/controllers/Approval_spk_direktur',
    'activity_log/models/Activity_log_model'] as $file) {
    require_once APPPATH . "modules/$file.php";
}
$CI->Spk_penawaran_model = new class extends Spk_penawaran_model {
    private $n = 0;
    public function __construct() { $this->dbhr = get_instance()->dbhr; }
    public function generate_id_spk_penawaran() { return 'SPK-' . ++$this->n; }
    public function generate_id_spk_penawaran_non_kons() { return 'SPKN-1'; }
    public function get_divisi($id = null) { return (object) ['nm_divisi' => 'Divisi Uji', 'name' => 'Divisi Uji', 'id' => 1]; }
    public function get_konsultasi($id = null) { return (object) ['id_konsultasi_h' => 'KH1', 'nm_paket' => 'Paket ISO', 'nm_konsultasi' => 'Paket ISO']; }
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

$isi('users', ['id_user' => 7, 'username' => 'uji', 'nm_lengkap' => 'Pengguna Uji', 'employee_id' => 'EMP1']);
$isi('customer', ['id_customer' => 'C1', 'nm_customer' => 'PT Uji']);
$isi('kons_tr_company', ['id' => 1, 'nm_company' => 'STM Uji']);
$isi('kons_master_paket', ['id_paket' => 9, 'nm_paket' => 'Paket ISO']);
$isi('kons_master_konsultasi_header', ['id_konsultasi_h' => 'KH1', 'id_paket' => 0, 'nm_paket' => 'Paket ISO']);
$isi('kons_master_aktifitas', ['id_aktifitas' => 'ACT1', 'nm_aktifitas' => 'Gap Analysis']);
$isi('kons_tr_penawaran', ['id_quotation' => 'PNW-1', 'id_customer' => 'C1', 'company' => 1, 'id_paket' => 'KH1', 'sts_quot' => 2, 'sts_deal' => 1]);
$isi('kons_tr_penawaran_aktifitas', ['id_penawaran' => 'PNW-1', 'id_aktifitas' => 'ACT1', 'mandays' => 2, 'mandays_rate' => 1000, 'harga_aktifitas' => 2000, 'total_aktifitas' => 2000]);

$form = function ($dp, array $tambah = []) {
    $post = [];
    foreach (['pemberi_informasi_1', 'pemberi_informasi_2', 'sales_1', 'sales_2'] as $k) {
        $post["nm_{$k}_komisi"] = '';
        $post["persentase_{$k}_komisi"] = '';
        $post["nominal_{$k}_komisi"] = '';
    }
    foreach (['biaya_akomodasi', 'biaya_lab', 'biaya_others', 'biaya_subcont_perusahaan', 'biaya_subcont_tenaga_ahli', 'biaya_tandem'] as $k) { $post[$k] = '0'; }
    return $tambah + $post + ['id_spk_penawaran' => '', 'id_quotation' => 'PNW-1', 'alamat' => 'Jalan', 'no_npwp' => '1', 'pic' => 'Budi', 'divisi' => '1',
        'project_leader' => 'EMP1', 'konsultan_1' => 'EMP1', 'konsultan_2' => '', 'informasi_awal_eksternal' => '', 'isu_khusus' => '', 'mandays_rate' => '1,000',
        'nilai_kontrak' => '10,000', 'nilai_kontrak_bersih' => '9,000', 'total_mandays' => '2', 'waktu_from' => '2026-01-05', 'waktu_to' => '2026-02-05',
        'tipe_informasi_awal' => 'Sales', 'detail_informasi_awal' => 'Rina', 'id_sales' => 'EMP1', 'sales' => 'EMP1',
        'pt' => [['term_payment' => 'DP', 'persen_payment' => (string) $dp, 'nominal_payment' => (string) ($dp * 100), 'desc_payment' => 'awal'],
            ['term_payment' => 'Pelunasan', 'persen_payment' => (string) (100 - $dp), 'nominal_payment' => (string) ((100 - $dp) * 100), 'desc_payment' => '']]];
};
$kosongkan = function () use ($CI) {
    $CI->db->update('kons_tr_spk_penawaran', ['id_sales' => 'EMP1', 'id_konsultan_1' => 'EMP1', 'id_konsultan_2' => ''], ['id_spk_penawaran' => 'SPK-1']);
};

$tests = [];
$tests['buat SPK: aktifitas dan termin'] = function () use ($kirim, $form, $log, $sama, $kosongkan) {
    $sama($kirim('Spk_penawaran', 'save_spk_penawaran', $form(50))['status'], 1);
    $kosongkan();
    $r = $log('SPK-1');
    $sama([$r['module'], $r['action'], $r['ref_table']], ['SPK', 'Tambah', 'kons_tr_spk_penawaran']);
    $d = $r['isi']['detail_changes'];
    $sama($d['Aktifitas: Gap Analysis']['new'] ?? null, '2.00 mandays x 1,000.00, harga 2,000.00');
    $sama($d['Termin: DP']['new'] ?? null, '50.00% = 5,000.00 (awal)');
    $sama([$d['Company']['new'] ?? null, $d['Paket konsultasi']['new'] ?? null], ['STM Uji', 'Paket ISO']);
    cek(!isset($r['isi']['new']['input_date']) && !isset($r['isi']['new']['id_sales']), 'kolom jejak atau ID ikut tampil');
};
$tests['setujui dengan dua peran menjadi satu catatan'] = function () use ($kirim, $aksi, $log, $detail, $sama) {
    $kirim('Approval_spk_sales_konsultan', 'approve_spk', ['id_spk_penawaran' => 'SPK-1', 'isu_khusus' => '']);
    $sama($log('SPK-1')['description'], 'Disetujui sebagai Sales, Konsultan 1');
    $d = $detail('SPK-1');
    $sama([$d['Persetujuan Sales'][1], $d['Persetujuan Konsultan 1'][1]], ['Disetujui', 'Disetujui']);
    $sama($aksi('SPK-1'), ['Tambah', 'Setujui']);
};
$tests['tolak Project Leader menampilkan persetujuan yang dikosongkan'] = function () use ($kirim, $log, $detail, $sama) {
    $kirim('Approval_spk_project_leader', 'reject_spk', ['id_spk_penawaran' => 'SPK-1', 'reject_reason' => 'Termin belum sesuai']);
    $sama($log('SPK-1')['module'], 'Appr SPK Project Leader');
    $d = $detail('SPK-1');
    $sama($d['Penolakan Project Leader'][1], 'Ditolak');
    $sama($d['Alasan ditolak Project Leader'][1], 'Termin belum sesuai');
    cek(isset($d['Persetujuan Sales']) && isset($d['Persetujuan Konsultan 1']), 'persetujuan yang dikosongkan tidak tampil');
};
$tests['revisi: hanya termin yang berubah'] = function () use ($kirim, $form, $log, $sama, $kosongkan) {
    $sama($kirim('Spk_penawaran', 'update_spk_penawaran', $form(30, ['id_spk_penawaran' => 'SPK-1']))['status'], 1);
    $kosongkan();
    $r = $log('SPK-1');
    $sama([$r['action'], $r['description']], ['Ubah', 'SPK direvisi']);
    $sama($r['isi']['detail_changes']['Termin: DP'], ['old' => '50.00% = 5,000.00 (awal)', 'new' => '30.00% = 3,000.00 (awal)']);
    cek(!isset($r['isi']['detail_changes']['Aktifitas: Gap Analysis']), 'aktifitas yang tidak berubah ikut tercatat');
};
$tests['Manager Sales dan Direktur'] = function () use ($kirim, $log, $detail, $sama) {
    $kirim('Approval_spk_manager_sales', 'approve_spk', ['id_spk_penawaran' => 'SPK-1', 'isu_khusus' => '']);
    $sama($log('SPK-1')['module'], 'Appr SPK Manager Sales');
    $kirim('Approval_spk_manager_sales', 'reject_spk', ['id_spk_penawaran' => 'SPK-1', 'reject_reason' => 'x']);
    $sama($log('SPK-1')['action'], 'Tolak');
    $kirim('Approval_spk_direktur', 'reject_spk', ['id_spk_penawaran' => 'SPK-1', 'reject_reason' => 'Nilai kontrak']);
    $sama($detail('SPK-1')['Alasan ditolak Direktur'][1], 'Nilai kontrak');
    $kirim('Approval_spk_direktur', 'approve_spk', ['id_spk_penawaran' => 'SPK-1', 'isu_khusus' => '']);
    $sama($detail('SPK-1')['Status SPK'][1], 'Approved');
};
$tests['komisi memuat alasan dan angka'] = function () use ($kirim, $form, $log, $detail, $sama) {
    $post = $form(30, ['id_spk_penawaran' => 'SPK-1', 'alasan' => 'Tambah sales', 'nm_sales_1_komisi' => 'Rina', 'persentase_sales_1_komisi' => '2', 'nominal_sales_1_komisi' => '200']);
    $sama($kirim('Spk_penawaran', 'update_komisi', $post)['status'], 1);
    $sama($log('SPK-1')['description'], 'Komisi diubah. Alasan: Tambah sales');
    $d = $detail('SPK-1');
    $sama([$d['Komisi Sales 1: nama'][1], $d['Komisi Sales 1: nominal'][1]], ['Rina', '200.00']);
};
$tests['log gagal membatalkan buat, komisi, setujui, hapus'] = function () use ($kirim, $form, $satu, $gagalkan, $sama, $CI) {
    $jumlah = function () use ($CI) { return [(int) $CI->db->count_all('kons_tr_spk_penawaran'), (int) $CI->db->count_all('kons_tr_spk_penawaran_payment'), (int) $CI->db->count_all('kons_tr_spk_komisi_log')]; };
    $awal = $jumlah();
    $CI->db->update('kons_tr_spk_penawaran', ['approval_project_leader_sts' => null], ['id_spk_penawaran' => 'SPK-1']);
    $gagalkan(function () use ($kirim, $form) {
        $kirim('Spk_penawaran', 'save_spk_penawaran', $form(10));
        $kirim('Spk_penawaran', 'update_komisi', $form(30, ['id_spk_penawaran' => 'SPK-1', 'alasan' => 'x', 'nm_sales_1_komisi' => 'Lain']));
        $kirim('Approval_spk_project_leader', 'approve_spk', ['id_spk_penawaran' => 'SPK-1', 'isu_khusus' => '']);
        $kirim('Spk_penawaran', 'del_spk', ['id_spk_penawaran' => 'SPK-1']);
    });
    $sama($jumlah(), $awal, 'jumlah baris berubah');
    $h = $satu('kons_tr_spk_penawaran', ['id_spk_penawaran' => 'SPK-1']);
    $sama([(string) $h['nm_sales_1_komisi'], (string) $h['approval_project_leader_sts']], ['Rina', '']);
};
$tests['hapus SPK menyimpan isi, dan SPK non konsultasi'] = function () use ($kirim, $log, $aksi, $sama, $satu) {
    $sama($kirim('Spk_penawaran', 'del_spk', ['id_spk_penawaran' => 'SPK-1'])['status'], 1);
    $r = $log('SPK-1');
    $sama([$r['action'], $r['isi']['detail_changes']['Termin: DP']['old']], ['Hapus', '30.00% = 3,000.00 (awal)']);
    cek(!$satu('kons_tr_spk_penawaran', ['id_spk_penawaran' => 'SPK-1']), 'SPK belum terhapus');
    $kirim('Spk_penawaran', 'del_spk_non_kons', ['id_spk_penawaran' => 'SPKN-1']);
    $sama($aksi('SPKN-1'), ['Hapus']);
    cek(strpos(log_butir_riwayat('kons_tr_spk_penawaran', 'SPK-1'), 'ref_id=SPK-1') !== false, 'alamat riwayat salah');
};

$gagal = 0;
foreach ($tests as $nama => $uji) {
    try { $uji(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: {$e->getMessage()} (" . basename($e->getFile()) . ":{$e->getLine()})\n"; }
}
echo count($tests) - $gagal . ' dari ' . count($tests) . " lolos\n";
exit($gagal ? 1 : 0);
