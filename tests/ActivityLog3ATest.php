<?php
// Uji Activity Log tahap 3A (penawaran) lewat controller asli.
// Membuat dua database sementara dari struktur database lokal, tanpa menyalin data, lalu menghapusnya.
// Jalankan: php tests/ActivityLog3ATest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
$sumber = 'uji_log_penawaran_' . getmypid();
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
    public function user_id() { return 7; }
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
$rincian = ['aktifitas', 'akomodasi', 'others', 'lab', 'subcont_tenaga_ahli', 'subcont_perusahaan'];
$tabel = ['kons_tr_penawaran', 'kons_tr_penawaran_history', 'kons_tr_penawaran_non_konsultasi', 'kons_tr_detail_penawaran_non_konsultasi',
    'customer', 'users', 'kons_tr_company', 'kons_master_aktifitas', 'kons_master_biaya', 'kons_master_lab', 'kons_master_tenaga_ahli',
    'kons_master_subcont_perusahaan', 'kons_master_konsultasi_header', 'kons_master_paket', 'activity_logs'];
foreach ($rincian as $b) { array_push($tabel, "kons_tr_penawaran_$b", "kons_tr_penawaran_{$b}_history"); }
cek($admin->query("CREATE DATABASE `$sumber`"), $admin->error);
foreach ($tabel as $t) { cek($admin->query("CREATE TABLE `$sumber`.`$t` LIKE `db_consultant_new`.`$t`"), $admin->error); }

class UploadPalsu
{
    public function initialize($config) {}
    public function do_upload($field) { return true; }
    public function data($kunci = null) { $d = ['file_name' => 'berkas.pdf']; return $kunci ? $d[$kunci] : $d; }
    public function display_errors() { return ''; }
}
/** Database HR palsu: setiap pencarian mengembalikan satu nama. */
class HrPalsu
{
    public function get_where($t, $where) { return new class { public function row() { return (object) ['name' => 'Nama HR']; } }; }
}
function generateNoPenawaran($kode, $tipe) { static $n = 0; return 'PNW-' . ++$n; }
function generateNoPenawaranNon() { static $n = 0; return 'NON-' . ++$n; }

require BASEPATH . 'database/DB.php';
$cfg = ['database' => $sumber, 'db_debug' => false, 'stricton' => false] + $cfg;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->db->query("SET SESSION sql_mode=''");
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
$CI->session = $CI->load = $CI->template = new Diam();
$CI->output = new Diam();
$CI->upload = new UploadPalsu();
$CI->dbhr = new HrPalsu();
$CI->Penawaran_model = new class {
    private $n = 0;
    public function __call($nama, $arg) { return $nama === 'generate_history_id' ? 'H-' . ++$this->n : null; }
};

require APPPATH . 'helpers/activity_log_helper.php';
foreach (['penawaran/controllers/Penawaran', 'approval_penawaran/controllers/Approval_penawaran', 'activity_log/models/Activity_log_model'] as $file) {
    require_once APPPATH . "modules/$file.php";
}

$kirim = function ($kelas, $method, array $post) use ($CI) {
    $CI->input->post = $post;
    $_FILES = ['upload_proposal' => ['name' => 'a.pdf']];
    $objek = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
    foreach (get_object_vars($CI) as $nama => $nilai) {
        property_exists($objek, $nama) ? (new ReflectionProperty($objek, $nama))->setValue($objek, $nilai) : $objek->$nama = $nilai;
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

$isi('customer', ['id_customer' => 'C1', 'nm_customer' => 'PT Uji']);
$isi('kons_tr_company', ['id' => 1, 'nm_company' => 'STM Uji']);
$isi('users', ['id_user' => 7, 'username' => 'uji', 'nm_lengkap' => 'Marketing Uji', 'employee_id' => 'EMP1']);
$isi('kons_master_aktifitas', ['id_aktifitas' => 'ACT1', 'nm_aktifitas' => 'Gap Analysis']);
$isi('kons_master_biaya', ['id' => 3, 'nm_biaya' => 'Hotel']);
$isi('kons_master_lab', ['id' => 4, 'isu_lingkungan' => 'Air limbah']);
$isi('kons_master_tenaga_ahli', ['id' => 5, 'nm_biaya' => 'Ahli K3']);
$isi('kons_master_subcont_perusahaan', ['id' => 6, 'nm_biaya' => 'PT Sub']);
$isi('kons_master_paket', ['id_paket' => 9, 'nm_paket' => 'Paket ISO']);
$isi('kons_master_konsultasi_header', ['id_konsultasi_h' => 'KH1', 'id_paket' => 0, 'nm_paket' => 'Paket ISO']);

$form = function ($mandays, $hotel, array $tambah = []) {
    $baris = function ($kunci, $id, $qty) {
        return ["id_$kunci" => $id, "qty_$kunci" => $qty, "harga_$kunci" => '500,000', "total_$kunci" => $qty * 500000,
            "harga_{$kunci}_budget" => 0, "total_{$kunci}_budget" => 0, "total_budget_$kunci" => 0, "keterangan_$kunci" => ''];
    };
    return $tambah + ['tgl_quotation' => '2026-01-05', 'customer' => 'C1', 'marketing' => 'EMP1', 'pic' => 'Budi', 'address' => 'Jalan Uji',
        'consultation_package' => 'KH1', 'grand_total' => 1000, 'divisi' => 1, 'nm_divisi' => 'Divisi Uji', 'company' => 1, 'nm_company' => 'STM',
        'persen_disc' => 0, 'nilai_disc' => 0, 'ttl_total_mandays' => $mandays, 'ttl_mandays_subcont' => 0, 'ttl_mandays_tandem' => 0, 'ttl_mandays_rate' => 100,
        'employee_code' => 'X', 'sts_cust' => 0, 'check_info_awal_sales' => 1, 'informasi_awal_sales' => 'Rina',
        'dt_act' => [['nm_aktifitas' => 'ACT1', 'mandays' => $mandays, 'mandays_rate' => '1,000', 'harga_aktifitas' => $mandays * 1000,
            'mandays_subcont' => 0, 'mandays_rate_subcont' => 0, 'mandays_tandem' => 0, 'mandays_rate_tandem' => 0]],
        'dt_ako' => [$baris('akomodasi', 3, $hotel)], 'dt_oth' => [$baris('others', 3, 1)], 'dt_lab' => [$baris('lab', 4, 1)],
        'dt_subcont_tenaga_ahli' => [$baris('subcont_tenaga_ahli', 5, 1)], 'dt_subcont_perusahaan' => [$baris('subcont_perusahaan', 6, 1)]];
};
$non = function ($total, array $tambah = []) {
    return $tambah + ['customer' => 'C1', 'divisi' => 1, 'company' => 1, 'pic_penawaran' => 1, 'informasi_awal_medsos' => 1, 'medsos_informasi_awal' => 'IG',
        'tgl_penawaran' => '2026-01-05', 'pic' => 'Budi', 'address' => 'Jalan', 'keterangan_penawaran' => 'Uji', 'biaya_kirim' => '0', 'subtotal' => $total,
        'disc_persen' => '0', 'disc_nominal' => '0', 'persen_ppn' => 0, 'ppn' => 0, 'grand_total' => $total,
        'detail' => [['item' => 'Buku', 'qty' => 2, 'harga' => '50,000', 'total' => '100,000']], 'dt' => [['nm_item' => 'Buku', 'qty' => 2, 'harga' => '50,000', 'total' => '100,000']]];
};

$tests = [];
$tests['tambah penawaran: semua rincian bernama'] = function () use ($kirim, $form, $log, $sama) {
    $sama($kirim('Penawaran', 'save_penawaran', $form(3, 2))['status'], 1);
    $r = $log('PNW-1');
    $sama([$r['module'], $r['action'], $r['ref_table']], ['Penawaran', 'Tambah', 'kons_tr_penawaran']);
    $d = $r['isi']['detail_changes'];
    foreach (['Company' => 'STM Uji', 'Divisi' => 'Divisi Uji', 'Customer' => 'PT Uji', 'Marketing' => 'Marketing Uji', 'Paket konsultasi' => 'Paket ISO',
        'Aktifitas: Gap Analysis' => '3 mandays x 1,000.00, harga 3,000.00', 'Akomodasi: Hotel' => '2 x 500,000.00 = 1,000,000.00',
        'Others: Hotel' => '1 x 500,000.00 = 500,000.00', 'Lab: Air limbah' => '1 x 500,000.00 = 500,000.00',
        'Subcont Tenaga Ahli: Ahli K3' => '1 x 500,000.00 = 500,000.00', 'Subcont Perusahaan: PT Sub' => '1 x 500,000.00 = 500,000.00'] as $label => $nilai) {
        $sama($d[$label]['new'] ?? null, $nilai, $label);
    }
    cek(!isset($r['isi']['new']['id_customer']), 'ID customer ikut tampil');
};
$tests['revisi hanya mencatat yang berubah'] = function () use ($kirim, $form, $log, $detail, $sama) {
    $sama($kirim('Penawaran', 'update_penawaran', $form(5, 2, ['id_penawaran' => 'PNW-1', 'revisi' => 0]))['status'], 1);
    $r = $log('PNW-1');
    $sama([$r['action'], $r['description']], ['Ubah', 'Penawaran direvisi']);
    $sama(array_keys($r['isi']['detail_changes']), ['Aktifitas: Gap Analysis']);
    $d = $detail('PNW-1');
    $sama($d['Revisi'], ['0', '1']);
};
$tests['approve, tolak, deal dengan istilah layar'] = function () use ($kirim, $aksi, $detail, $sama) {
    $sama($kirim('Approval_penawaran', 'reject_penawaran', ['id_penawaran' => 'PNW-1', 'reject_reason' => 'Terlalu mahal'])['status'], 1);
    $d = $detail('PNW-1');
    $sama([$d['Status penawaran'], $d['Alasan ditolak'][1]], [['Waiting Approval', 'Rejected'], 'Terlalu mahal']);
    $sama($kirim('Approval_penawaran', 'approve_penawaran', ['id_penawaran' => 'PNW-1'])['status'], 1);
    $sama($detail('PNW-1')['Status penawaran'], ['Rejected', 'Approved']);
    $sama($kirim('Penawaran', 'deal_penawaran', ['id_penawaran' => 'PNW-1'])['status'], 1);
    $sama($detail('PNW-1')['Deal'][1], 'Ya');
    $sama($aksi('PNW-1'), ['Tambah', 'Ubah', 'Tolak', 'Setujui', 'Setujui']);
};
$tests['non konsultasi: tambah, ubah, tolak, setujui, deal, hapus'] = function () use ($kirim, $non, $aksi, $log, $detail, $sama) {
    $kirim('Penawaran', 'save_penawaran_non_konsultasi', $non(100000));
    $sama($aksi('NON-1'), ['Tambah']);
    $sama($log('NON-1')['isi']['detail_changes']['Item: Buku']['new'] ?? null, '2 x 50,000.00 = 100,000.00');
    $kirim('Penawaran', 'update_penawaran_non_konsultasi', $non(120000, ['id_penawaran' => 'NON-1']));
    $sama($log('NON-1')['isi']['new']['grand_total'] + 0.0, 120000.0);
    $kirim('Approval_penawaran', 'reject_penawaran_non_kons', ['id_penawaran' => 'NON-1', 'reject_reason' => 'Revisi harga']);
    $sama($detail('NON-1')['Status penawaran'], ['Waiting Approval', 'Rejected']);
    $kirim('Approval_penawaran', 'approve_penawaran_non_kons', ['id_penawaran' => 'NON-1']);
    $sama($detail('NON-1')['Status penawaran'], ['Rejected', 'Approved']);
    $kirim('Penawaran', 'deal_penawaran_non_kons', ['id_penawaran' => 'NON-1']);
    $kirim('Penawaran', 'del_penawaran_non_kons', ['id_penawaran' => 'NON-1']);
    $sama($aksi('NON-1'), ['Tambah', 'Ubah', 'Tolak', 'Setujui', 'Setujui', 'Hapus']);
};
$tests['log gagal membatalkan semua aksi'] = function () use ($kirim, $form, $non, $satu, $gagalkan, $sama, $CI) {
    $jumlah = function ($t) use ($CI) { return (int) $CI->db->count_all($t); };
    $kirim('Penawaran', 'save_penawaran_non_konsultasi', $non(100000));
    $awal = [$jumlah('kons_tr_penawaran'), $jumlah('kons_tr_penawaran_non_konsultasi'), $jumlah('kons_tr_penawaran_akomodasi')];
    $gagalkan(function () use ($kirim, $form, $non) {
        $kirim('Penawaran', 'save_penawaran', $form(1, 1));
        $kirim('Penawaran', 'update_penawaran', $form(9, 9, ['id_penawaran' => 'PNW-1', 'revisi' => 1]));
        $kirim('Penawaran', 'del_penawaran', ['id_penawaran' => 'PNW-1']);
        $kirim('Penawaran', 'save_penawaran_non_konsultasi', $non(5));
        $kirim('Penawaran', 'update_penawaran_non_konsultasi', $non(999, ['id_penawaran' => 'NON-2']));
        $kirim('Approval_penawaran', 'reject_penawaran', ['id_penawaran' => 'PNW-1', 'reject_reason' => 'x']);
        $kirim('Approval_penawaran', 'approve_penawaran_non_kons', ['id_penawaran' => 'NON-2']);
        $kirim('Penawaran', 'deal_penawaran_non_kons', ['id_penawaran' => 'NON-2']);
        $kirim('Penawaran', 'del_penawaran_non_kons', ['id_penawaran' => 'NON-2']);
    });
    $sama([$jumlah('kons_tr_penawaran'), $jumlah('kons_tr_penawaran_non_konsultasi'), $jumlah('kons_tr_penawaran_akomodasi')], $awal, 'jumlah baris berubah');
    $h = $satu('kons_tr_penawaran', ['id_quotation' => 'PNW-1']);
    $sama([(string) $h['sts_quot'], (string) $h['revisi']], ['2', '1']);
    $n = $satu('kons_tr_penawaran_non_konsultasi', ['id_penawaran' => 'NON-2']);
    $sama([(string) $n['sts_quot'], (string) $n['sts_deal'], $n['deleted_date'], (float) $n['grand_total']], ['0', '0', null, 100000.0]);
};
$tests['hapus penawaran menyimpan isi lengkap, tombol Riwayat'] = function () use ($kirim, $log, $sama, $satu) {
    $sama($kirim('Penawaran', 'del_penawaran', ['id_penawaran' => 'PNW-1'])['status'], 1);
    $r = $log('PNW-1');
    $sama([$r['action'], $r['isi']['detail_changes']['Akomodasi: Hotel']['old']], ['Hapus', '2 x 500,000.00 = 1,000,000.00']);
    cek(!$satu('kons_tr_penawaran', ['id_quotation' => 'PNW-1']), 'penawaran belum terhapus');
    cek(strpos(log_butir_riwayat('kons_tr_penawaran', 'PNW-1'), 'ref_id=PNW-1') !== false, 'alamat riwayat salah');
};

$gagal = 0;
foreach ($tests as $nama => $uji) {
    try { $uji(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: {$e->getMessage()} ({$e->getLine()})\n"; }
}
echo count($tests) - $gagal . ' dari ' . count($tests) . " lolos\n";
exit($gagal ? 1 : 0);
