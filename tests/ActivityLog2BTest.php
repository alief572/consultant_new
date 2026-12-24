<?php
// Uji Activity Log tahap 2B (expense report) lewat controller asli.
// Membuat dua database sementara dari struktur database lokal, tanpa menyalin data, lalu menghapusnya.
// Jalankan: php tests/ActivityLog2BTest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
$sumber = 'uji_log_expense_' . getmypid();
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
$akar = sys_get_temp_dir() . '/uji_log_expense_' . getmypid();
register_shutdown_function(function () use ($admin, $sumber, $luar, $akar) {
    foreach ([$sumber, $luar] as $nama) { $admin->query("DROP DATABASE IF EXISTS `$nama`"); }
    array_map('unlink', glob("$akar/*") ?: []);
    if (is_dir($akar)) { rmdir($akar); }
});
mkdir($akar);
$tabel = ['kons_tr_kasbon_project_header', 'kons_tr_kasbon_project_akomodasi', 'kons_tr_spk_budgeting_akomodasi', 'kons_master_biaya',
    'kons_tr_penawaran', 'kons_tr_company', 'kons_tr_expense_report_project_header', 'kons_tr_expense_report_project_detail',
    'kons_tr_expense_project_return', 'kons_tr_expense_project_return_history', 'kons_tr_bukti_penggunaan_expense', 'kons_tr_expense_report_bukti_pengembalian',
    'request_payment', 'payment_approve', 'users', 'activity_logs'];
foreach ([$sumber => ['db_consultant_new' => $tabel], $luar => ['db_sendigs_ss' => ['tr_jurnal', 'tr_expense', 'tr_expense_detail']]] as $tujuan => $asal) {
    cek($admin->query("CREATE DATABASE `$tujuan`"), $admin->error);
    foreach ($asal as $skema => $daftar) {
        foreach ($daftar as $t) { cek($admin->query("CREATE TABLE `$tujuan`.`$t` LIKE `$skema`.`$t`"), $admin->error); }
    }
}

/** Upload palsu: setiap berkas diterima dan diberi nama berurutan. */
class UploadPalsu
{
    private $n = 0;
    public function initialize($config) {}
    public function do_upload($field) { return true; }
    public function data() { return ['file_name' => 'nota' . ++$this->n . '.pdf']; }
}

require BASEPATH . 'database/DB.php';
$cfg = ['database' => $sumber, 'db_debug' => false, 'stricton' => false] + $cfg;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->otherdb = DB(['database' => $luar] + $cfg, true);
foreach ([$CI->db, $CI->otherdb] as $koneksi) { $koneksi->query("SET SESSION sql_mode=''"); }
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
$CI->session = $CI->load = $CI->template = new Diam();
$CI->upload = new UploadPalsu();

require APPPATH . 'helpers/activity_log_helper.php';
require APPPATH . 'libraries/Expense_project_settlement.php';
$CI->expense_project_settlement = new Expense_project_settlement(['ci' => $CI, 'finance' => $luar, 'gl' => $luar]);
foreach (['expense_report_project/controllers/Expense_report_project',
    'approval_expense_report_project/controllers/Approval_expense_report_project', 'activity_log/models/Activity_log_model'] as $file) {
    require_once APPPATH . "modules/$file.php";
}
$CI->Expense_report_project_model = new class {
    private $n = 0;
    public function __call($nama, $arg) { return 'ER-BARU-' . ++$this->n; }
};
$CI->Approval_expense_report_project_model = new class {
    public function __call($nama, $arg) { return 'JV-' . $arg[0]; }
};

$kirim = function ($kelas, $method, array $post, array $files = []) use ($CI) {
    $CI->input->post = $post;
    $_FILES = $files;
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
    $hasil = json_decode($isi, true);
    cek(is_array($hasil), "$kelas::$method menjawab: " . substr($isi, 0, 300));
    cek(!$terbuka, "$kelas::$method meninggalkan transaksi terbuka");
    cek((int) $hasil['status'] !== 0 || !empty($GLOBALS['boleh_gagal']), "$kelas::$method: " . ($hasil['pesan'] ?? $hasil['msg'] ?? ''));
    return (int) $hasil['status'];
};
$isi = function ($t, array $data) use ($CI) { cek($CI->db->insert($t, $data), $t . ': ' . $CI->db->error()['message']); };
$satu = function ($t, array $where) use ($CI) { return $CI->db->get_where($t, $where)->row_array(); };
$log = function ($id) use ($CI) {
    $row = $CI->db->where('ref_id', $id)->order_by('id', 'desc')->limit(1)->get('activity_logs')->row_array();
    cek($row, "log $id tidak ditemukan");
    return $row + ['isi' => json_decode($row['data'] ?? '[]', true)];
};
$aksi = function ($id) use ($CI) {
    return array_column($CI->db->order_by('id')->get_where('activity_logs', ['ref_id' => $id])->result_array(), 'action');
};
$sama = function ($nyata, $harus, $pesan = '') { cek($nyata === $harus, $pesan . ' seharusnya ' . json_encode($harus) . ', hasil ' . json_encode($nyata)); };
$gagalkan = function (callable $jalan) use ($admin, $sumber) {
    $admin->select_db($sumber);
    $admin->query("CREATE TRIGGER gagal_log BEFORE INSERT ON activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='uji'");
    $GLOBALS['boleh_gagal'] = true;
    try { return $jalan(); } finally { $GLOBALS['boleh_gagal'] = false; $admin->query('DROP TRIGGER gagal_log'); }
};

$isi('users', ['id_user' => 7, 'username' => 'uji', 'nm_lengkap' => 'Pengguna Uji']);
$isi('kons_tr_company', ['id' => 1]);
$isi('kons_tr_penawaran', ['id_quotation' => 'P', 'company' => 1]);
$isi('kons_master_biaya', ['id' => 3]);
$isi('kons_tr_spk_budgeting_akomodasi', ['id' => 50, 'id_spk_budgeting' => 'BUD', 'id_akomodasi' => 'A1', 'id_item' => 3, 'nm_item' => 'Hotel']);

$urut = 0;
// Satu pengajuan disetujui: item budget (kunci = ID baris budget 50) dan item tambahan (kunci = id_akomodasi).
$kasbon = function () use (&$urut, $isi) {
    $id = 'KS-' . ++$urut;
    $isi('kons_tr_kasbon_project_header', ['id' => $id, 'id_spk_budgeting' => 'BUD', 'id_spk_penawaran' => 'S', 'id_penawaran' => 'P', 'tipe' => 2,
        'deskripsi' => 'Uji', 'sts' => '1', 'metode_pembayaran' => '1', 'created_by' => 7]);
    $isi('kons_tr_kasbon_project_akomodasi', ['id_header' => $id, 'id_akomodasi' => 'A1', 'id_item' => 3, 'nm_item' => 'Hotel', 'qty_pengajuan' => 2, 'nominal_pengajuan' => 500]);
    $isi('kons_tr_kasbon_project_akomodasi', ['id_header' => $id, 'id_akomodasi' => 'X9', 'id_item' => 3, 'nm_item' => 'Parkir tambahan', 'custom_akomodasi' => 1,
        'qty_pengajuan' => 1, 'nominal_pengajuan' => 100]);
    return $id;
};
$form = function ($kasbon, $qty, array $tambah = []) {
    return $tambah + ['id_header' => $kasbon, 'keterangan_laporan' => 'Laporan uji', 'keterangan_kurang_bayar' => 'Sisa dikembalikan', 'detail_subcont' => [
        1 => ['id_detail_kasbon' => '50', 'qty_expense' => $qty, 'nominal_expense' => '500', 'keterangan' => ''],
        2 => ['id_detail_kasbon' => 'X9', 'qty_expense' => '1', 'nominal_expense' => '100', 'keterangan' => '']]];
};
$nota = function () {
    $berkas = ['name' => ['a.pdf'], 'type' => ['application/pdf'], 'tmp_name' => ['x'], 'error' => [0], 'size' => [10]];
    return ['bukti_penggunaan_1' => $berkas, 'bukti_penggunaan_2' => $berkas];
};
$expense = function ($versi, $sts_req = null) use (&$urut, $isi, $kasbon) {
    $k = $kasbon();
    $id = "ER-$k";
    $isi('kons_tr_expense_report_project_header', ['id' => $id, 'id_header' => $k, 'tipe' => 2, 'flow_version' => $versi, 'sts_req' => $sts_req,
        'total_expense_report' => 900, 'total_kasbon' => 1100, 'selisih' => 200, 'created_by' => 7, 'created_date' => '2026-01-05 10:00:00']);
    $isi('kons_tr_expense_report_project_detail', ['id_header_expense' => $id, 'id_header_kasbon' => $k, 'id_detail_kasbon' => '50', 'qty_expense' => 2, 'nominal_expense' => 450]);
    return [$id, $k];
};
$berkas = function ($nama) use ($akar) { file_put_contents("$akar/$nama", 'x'); return "$akar/$nama"; };
$jurnal = [['tgl_jurnal' => '2026-01-05', 'coa' => '1101', 'id_company' => 1, 'nm_company' => 'PT Uji', 'nm_coa' => 'Kas', 'debit' => 900, 'kredit' => 0],
    ['tgl_jurnal' => '2026-01-05', 'coa' => '1102', 'id_company' => 1, 'nm_company' => 'PT Uji', 'nm_coa' => 'Kasbon', 'debit' => 0, 'kredit' => 900]];

$tests = [];
$tests['tambah: nama item budget dan item tambahan'] = function () use ($kirim, $kasbon, $form, $nota, $log, $sama) {
    $sama($kirim('Expense_report_project', 'save_expense_report', $form($kasbon(), '2'), $nota()), 1);
    $r = $log('ER-BARU-1');
    $sama([$r['module'], $r['action'], $r['ref_table']], ['Expense Report Project', 'Tambah', 'kons_tr_expense_report_project_header']);
    $rinci = $r['isi']['detail_changes'];
    $sama($rinci['Item: Hotel']['new'], '2 x 500.00 = 1,000.00');
    $sama($rinci['Item: Parkir tambahan']['new'], '1 x 100.00 = 100.00');
    $sama($rinci['Pemohon']['new'], 'Pengguna Uji');
    cek(!empty($rinci['Bukti penggunaan']['new']), 'bukti tidak tercatat');
};
$tests['ubah hanya mencatat yang berubah'] = function () use ($kirim, $form, $satu, $log, $sama, $CI) {
    $k = $satu('kons_tr_expense_report_project_header', ['id' => 'ER-BARU-1'])['id_header'];
    $CI->db->update('kons_tr_expense_report_project_header', ['sts_req' => null], ['id' => 'ER-BARU-1']);
    $sama($kirim('Expense_report_project', 'update_expense_report_subcont', $form($k, '1', ['id_expense' => 'ER-BARU-1'])), 1);
    $r = $log('ER-BARU-1');
    $sama($r['action'], 'Ubah');
    $sama($r['isi']['detail_changes']['Item: Hotel'], ['old' => '2 x 500.00 = 1,000.00', 'new' => '1 x 500.00 = 500.00']);
    cek(!isset($r['isi']['detail_changes']['Item: Parkir tambahan']), 'item yang tidak berubah ikut tercatat');
};
$tests['ajukan: alur baru dan lama, masing-masing sekali'] = function () use ($kirim, $expense, $aksi, $satu, $sama) {
    list($a, $ka) = $expense(2);
    $sama($kirim('Expense_report_project', 'req_approval', ['id' => $ka]), 1);
    $sama($aksi($a), ['Ajukan']);
    list($b, $kb) = $expense(1);
    $sama($kirim('Expense_report_project', 'req_approval', ['id' => $kb]), 1);
    $sama($aksi($b), ['Ajukan']);
    list($c) = $expense(1);
    $sama($kirim('Expense_report_project', 'req_app', ['id_spk_budgeting' => 'BUD']), 1);
    $sama($aksi($c), ['Ajukan']);
};
$tests['tolak: alur baru dan lama tidak dobel'] = function () use ($kirim, $expense, $aksi, $log, $sama) {
    foreach ([2, 1] as $versi) {
        list($id, $k) = $expense($versi, 1);
        $sama($kirim('Approval_expense_report_project', 'reject_expense_report', ['id_header' => $k, 'reject_reason' => 'Nota kurang']), 1);
        $sama($aksi($id), ['Tolak']);
        $r = $log($id);
        $sama([$r['module'], $r['isi']['new']['reject_reason']], ['Appr Expense Report', 'Nota kurang']);
    }
};
$tests['setujui alur lama'] = function () use ($kirim, $expense, $jurnal, $aksi, $log, $sama) {
    list($id, $k) = $expense(1, 1);
    $sama($kirim('Approval_expense_report_project', 'approve_expense_report', ['id_header' => $k, 'jurnal' => $jurnal]), 1);
    $sama($aksi($id), ['Setujui']);
    $sama($log($id)['module'], 'Appr Expense Report');
};
$tests['hapus bukti: berkas dihapus sesudah tersimpan'] = function () use ($kirim, $expense, $berkas, $isi, $satu, $gagalkan, $log, $sama) {
    foreach ([2, 1] as $versi) {
        list($id) = $expense($versi);
        $path = $berkas("bukti$versi.pdf");
        $isi('kons_tr_bukti_penggunaan_expense', ['id' => 10 + $versi, 'id_header_expense' => $id, 'upload_file' => $path]);
        $sama($gagalkan(function () use ($kirim, $versi) { return $kirim('Expense_report_project', 'del_bukti_penggunaan', ['id' => 10 + $versi]); }), 0);
        cek(is_file($path) && $satu('kons_tr_bukti_penggunaan_expense', ['id' => 10 + $versi]), "bukti versi $versi hilang walau log gagal");
        $sama($kirim('Expense_report_project', 'del_bukti_penggunaan', ['id' => 10 + $versi]), 1);
        cek(!is_file($path), 'berkas tidak terhapus');
        $sama([$log($id)['action'], $log($id)['description']], ['Ubah', 'Bukti penggunaan dihapus']);
    }
    list($id) = $expense(1);
    $isi('kons_tr_expense_report_bukti_pengembalian', ['id' => 5, 'id_header_expense' => $id, 'document_link' => 'uploads/x/kembali.pdf']);
    $sama($kirim('Expense_report_project', 'del_bukti_pengembalian', ['id' => 5]), 1);
    $sama($log($id)['isi']['detail_changes']['Bukti pengembalian']['old'], 'kembali.pdf');
};
$tests['hapus laporan'] = function () use ($kirim, $expense, $berkas, $isi, $satu, $gagalkan, $log, $sama) {
    list($id, $k) = $expense(2);
    $path = $berkas('hapus.pdf');
    $isi('kons_tr_bukti_penggunaan_expense', ['id' => 30, 'id_header_expense' => $id, 'upload_file' => $path]);
    $sama($gagalkan(function () use ($kirim, $k) { return $kirim('Expense_report_project', 'del_expense', ['id' => $k]); }), 0);
    cek(is_file($path) && $satu('kons_tr_expense_report_project_header', ['id' => $id]), 'laporan atau berkas hilang walau log gagal');
    $sama($kirim('Expense_report_project', 'del_expense', ['id' => $k]), 1);
    cek(!is_file($path), 'berkas tidak terhapus');
    $sama([$log($id)['action'], $log($id)['isi']['detail_changes']['Item: Hotel']['old']], ['Hapus', '2 x 450.00 = 900.00']);
};
$tests['log gagal membatalkan simpan, ubah, ajukan, tolak, setujui'] = function () use ($kirim, $kasbon, $expense, $form, $nota, $jurnal, $satu, $gagalkan, $sama, $CI) {
    $jumlah = function ($t) use ($CI) { return (int) $CI->db->count_all($t); };
    $gagalkan(function () use ($kirim, $kasbon, $expense, $form, $nota, $jurnal, $satu, $sama, $jumlah, $CI) {
        $k = $kasbon();
        $awal = $jumlah('kons_tr_expense_report_project_header');
        $sama($kirim('Expense_report_project', 'save_expense_report', $form($k, '2'), $nota()), 0, 'simpan');
        $sama($jumlah('kons_tr_expense_report_project_header'), $awal);
        list($id, $k) = $expense(1);
        $lama = $form($k, '1', ['id_expense' => $id, 'id_spk_budgeting' => 'BUD', 'id_spk_penawaran' => 'S', 'id_penawaran' => 'P', 'tipe' => 2]);
        foreach ($lama['detail_subcont'] as &$baris) { $baris += ['qty_kasbon' => '2', 'nominal_kasbon' => '500']; }
        unset($baris);
        $sama($kirim('Expense_report_project', 'update_expense_report_subcont', $lama, $nota()), 0, 'ubah');
        $sama($satu('kons_tr_expense_report_project_detail', ['id_header_expense' => $id])['nominal_expense'] + 0, 450.0);
        $sama($kirim('Expense_report_project', 'req_approval', ['id' => $k]), 0, 'ajukan');
        $sama($satu('kons_tr_expense_report_project_header', ['id' => $id])['sts_req'], null);
        list($id, $k) = $expense(2, 1);
        $sama($kirim('Approval_expense_report_project', 'reject_expense_report', ['id_header' => $k, 'reject_reason' => 'x']), 0, 'tolak');
        $sama((string) $satu('kons_tr_expense_report_project_header', ['id' => $id])['sts_req'], '1');
        list($id, $k) = $expense(1, 1);
        $jurnalAwal = (int) $CI->otherdb->count_all('tr_jurnal');
        $sama($kirim('Approval_expense_report_project', 'approve_expense_report', ['id_header' => $k, 'jurnal' => $jurnal]), 0, 'setujui');
        $sama((int) $CI->otherdb->count_all('tr_jurnal'), $jurnalAwal, 'jurnal tertinggal');
    });
};
$gagal = 0;
foreach ($tests as $nama => $uji) {
    try {
        $uji();
        echo "LOLOS  $nama\n";
    } catch (Throwable $e) {
        $gagal++;
        echo "GAGAL  $nama: {$e->getMessage()}\n";
    }
}
echo count($tests) - $gagal . ' dari ' . count($tests) . " lolos\n";
exit($gagal ? 1 : 0);
