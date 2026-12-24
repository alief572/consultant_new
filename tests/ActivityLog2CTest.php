<?php
// Uji Activity Log tahap 2C (pembayaran) lewat controller asli.
// Membuat dua database sementara dari struktur database lokal, tanpa menyalin data, lalu menghapusnya.
// Jalankan: php tests/ActivityLog2CTest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
$sumber = 'uji_log_bayar_' . getmypid();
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
register_shutdown_function(function () use ($admin, $sumber, $luar) {
    foreach ([$sumber, $luar] as $nama) { $admin->query("DROP DATABASE IF EXISTS `$nama`"); }
});
$bagian = [1 => 'subcont', 'akomodasi', 'others', 'lab', 'subcont_tenaga_ahli', 'subcont_perusahaan'];
$tabel = ['kons_tr_kasbon_project_header', 'kons_tr_kasbon_project_bukti_penggunaan', 'kons_tr_req_kasbon_project',
    'kons_tr_expense_report_project_header', 'kons_tr_expense_report_project_detail', 'kons_tr_expense_project_return',
    'kons_tr_bukti_penggunaan_expense', 'kons_tr_expense_report_bukti_pengembalian', 'request_payment', 'payment_approve',
    'payment_approve_details', 'tr_pengembalian_expense', 'tr_expense', 'tr_expense_detail', 'jurnal', 'users', 'coa_master', 'activity_logs'];
foreach ($bagian as $b) {
    array_push($tabel, "kons_tr_kasbon_project_$b", "kons_tr_kasbon_req_ovb_{$b}_header", "kons_tr_kasbon_req_ovb_{$b}_detail",
        'kons_tr_spk_budgeting_' . ($b === 'subcont' ? 'aktifitas' : $b));
}
$salin = [$sumber => ['db_consultant_new' => $tabel],
    $luar => ['db_sendigs_ss' => ['ms_generate', 'tr_kasbon', 'tr_direct_payment'], 'db_sendigs_gl_ss' => ['japh', 'jurnal', 'pastibisa_tb_cabang', 'master_oto_jurnal_detail']]];
foreach ($salin as $tujuan => $asal) {
    cek($admin->query("CREATE DATABASE `$tujuan`"), $admin->error);
    foreach ($asal as $skema => $daftar) {
        foreach ($daftar as $t) { cek($admin->query("CREATE TABLE `$tujuan`.`$t` LIKE `$skema`.`$t`"), $admin->error); }
    }
}

require BASEPATH . 'database/DB.php';
$cfg = ['database' => $sumber, 'db_debug' => false, 'stricton' => false] + $cfg;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->otherdb = DB(['database' => $luar] + $cfg, true);
foreach ([$CI->db, $CI->otherdb] as $koneksi) { $koneksi->query("SET SESSION sql_mode=''"); }
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
$CI->session = $CI->load = $CI->upload = $CI->template = new Diam();

require APPPATH . 'helpers/activity_log_helper.php';
require APPPATH . 'libraries/Expense_project_settlement.php';
$CI->expense_project_settlement = new Expense_project_settlement(['ci' => $CI, 'finance' => $luar, 'gl' => $luar]);
foreach (['kasbon_project/controllers/Kasbon_project', 'approval_kasbon_project/controllers/Approval_kasbon_project',
    'approval_kasbon_overbudget/controllers/Approval_kasbon_overbudget', 'expense_report_project/controllers/Expense_report_project',
    'request_payment/controllers/Request_payment', 'approval_request_payment/controllers/Approval_request_payment',
    'activity_log/models/Activity_log_model', 'all/models/All_model'] as $file) {
    require_once APPPATH . "modules/$file.php";
}
$CI->All_model = new All_model();
$CI->Kasbon_project_model = $CI->Request_payment_model = $CI->Approval_request_payment_model = $CI->Jurnal_model = new class {
    private $n = 0;
    public function __call($nama, $arg) { return 'BARU-' . ++$this->n; }
};

$kirim = function ($kelas, $method, array $post) use ($CI) {
    $CI->input->post = $post;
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
    return $hasil['status'] ?? (int) ($hasil['hasil'] ?? $hasil['save']);
};
$isi = function ($t, array $data) use ($CI) { cek($CI->db->insert($t, $data), $t . ': ' . $CI->db->error()['message']); };
$log = function ($id = null) use ($CI) {
    if ($id !== null) { $CI->db->where('ref_id', $id); }
    $row = $CI->db->order_by('id', 'desc')->limit(1)->get('activity_logs')->row_array();
    cek($row, 'log tidak ditemukan');
    return $row + ['isi' => json_decode($row['data'] ?? '[]', true)];
};
$jumlah = function () use ($CI) { return (int) $CI->db->count_all('activity_logs'); };
$sama = function ($nyata, $harus, $pesan = '') { cek($nyata === $harus, $pesan . ' seharusnya ' . json_encode($harus) . ', hasil ' . json_encode($nyata)); };
$gagalkan = function (callable $aksi) use ($admin, $sumber) {
    $admin->select_db($sumber);
    $admin->query("CREATE TRIGGER gagal_log BEFORE INSERT ON activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='uji'");
    try { return $aksi(); } finally { $admin->query('DROP TRIGGER gagal_log'); }
};

$urut = 0;
$kasbon = function ($tipe = 2, array $ganti = []) use (&$urut, $isi, $bagian) {
    $id = sprintf('%04d/REQ/UJI', ++$urut);
    $isi('kons_tr_kasbon_project_header', $ganti + ['id' => $id, 'id_spk_budgeting' => "BUD-$urut", 'tipe' => $tipe, 'deskripsi' => 'Awal', 'tgl' => '2026-01-05',
        'grand_total' => 1000, 'metode_pembayaran' => '1', 'bank' => 'BCA', 'bank_number' => '1', 'bank_account' => 'Uji', 'created_by' => 7]);
    foreach (['Hotel' => 300, 'Tiket' => 700] as $nama => $harga) {
        $isi('kons_tr_kasbon_project_' . $bagian[$tipe], ['id_header' => $id, ($tipe === 1 ? 'nm_aktifitas' : 'nm_item') => $nama,
            'qty_pengajuan' => 1, 'nominal_pengajuan' => $harga, 'total_pengajuan' => $harga]);
    }
    return $id;
};
$form = function ($id, $kunci, $nomor, array $item) {
    $kosong = array_fill_keys(['id_akomodasi', 'id_others', 'id_item', 'qty_estimasi', 'price_unit_estimasi', 'total_estimasi', 'total_budget_estimasi',
        'budget_tambahan', 'qty_budget_tambahan', 'aktual_terpakai', 'sisa_budget', 'qty_terpakai', 'nominal_terpakai', 'total_terpakai',
        'qty_overbudget', 'nominal_overbudget', 'total_overbudget', 'custom_akomodasi', 'custom_others'], '0');
    $baris = [];
    foreach ($item as $nama => list($qty, $harga)) {
        $baris[] = ['nm_item' => $nama, 'qty_pengajuan' => $qty, 'nominal_pengajuan' => $harga, 'total_pengajuan' => $qty * str_replace(',', '', $harga)] + $kosong;
    }
    return [$nomor => $id, 'id_spk_budgeting' => 'B', 'id_spk_penawaran' => 'S', 'id_penawaran' => 'P', 'metode_pembayaran' => '1', 'deskripsi' => 'Baru',
        'tgl' => '2026-01-05', 'kasbon_bank' => 'BCA', 'kasbon_bank_number' => '1', 'kasbon_bank_account' => 'Uji', 'request_by' => 7, $kunci => $baris];
};
$ovb = function ($tipe = 2) use (&$urut, $isi, $bagian) {
    $id = 'OVB-' . ++$urut;
    $isi("kons_tr_kasbon_req_ovb_{$bagian[$tipe]}_header", ['id_request_ovb' => $id, 'id_spk_budgeting' => 'B', 'tipe' => $tipe, 'created_by' => 7]);
    $isi("kons_tr_kasbon_req_ovb_{$bagian[$tipe]}_detail", ['id_request_ovb' => $id, 'id_detail' => '9', ($tipe === 1 ? 'nm_aktifitas' : 'nm_item') => 'Hotel',
        'qty_budget_tambahan' => 2, 'budget_tambahan' => 150, 'reason' => 'Harga naik']);
    return $id;
};
$expense = function ($kasbon, $akhiran = '') use ($isi) {
    $id = "ER-$kasbon$akhiran";
    $isi('kons_tr_expense_report_project_header', ['id' => $id, 'id_header' => $kasbon, 'tipe' => 2, 'flow_version' => 1, 'total_expense_report' => 900, 'selisih' => 100, 'created_by' => 7]);
    $isi('kons_tr_expense_report_project_detail', ['id_header_expense' => $id, 'id_header_kasbon' => $kasbon, 'id_detail_kasbon' => 5, 'qty_expense' => 1.5, 'nominal_expense' => 600]);
    return $id;
};
$isi('users', ['id_user' => 7, 'username' => 'uji', 'nm_lengkap' => 'Pengguna Uji']);
$isi('users', ['id_user' => 8, 'username' => 'lain', 'nm_lengkap' => 'Pemohon Lain']);
$isi('users', ['id_user' => 48, 'username' => 'dir', 'nm_lengkap' => 'Direktur Uji']);
$isi('kons_tr_spk_budgeting_akomodasi', ['id' => 5, 'nm_item' => 'Hotel']);
$CI->otherdb->insert('ms_generate', ['tipe' => 'format_kasbon', 'info' => 'KS-YEAR-XXXX', 'info2' => 1, 'info3' => date('Y'), 'info4' => 4]);

$tests = [];
foreach (['Request_payment', 'Approval_request_payment'] as $kelas) {
    $tests["$kelas: Finance, Direktur, bayar"] = function () use ($kelas, $kirim, $kasbon, $isi, $log, $sama, $CI) {
        $id = $kasbon();
        $kirim('Approval_kasbon_project', 'approve_kasbon', ['id_kasbon' => $id]);
        $sama($kirim($kelas, 'save_approval_checker', ['id' => $id]), 1);
        $sama($log($id)['isi']['detail_changes'], ['Pengajuan pembayaran' => ['old' => 'Baru', 'new' => 'Disetujui Finance']]);
        $sama($kirim($kelas, 'save_approval', ['id' => $id]), 1);
        $sama($log($id)['isi']['detail_changes']['Pembayaran'], ['old' => '', 'new' => 'Unpaid, 1,000.00']);
        $bayar = $CI->db->get_where('payment_approve', ['no_doc' => $id])->row()->id;
        $satu = function ($nilai) { return [$nilai]; };
        $sama($kirim($kelas, 'save_payment', array_map($satu, ['keterangan' => 'Lunas', 'bank_nilai' => 1000, 'bank_admin' => 0, 'status' => $bayar,
            'no_doc' => $id, 'keperluan' => '', 'tipe' => 'kasbon', 'nama' => 'Uji', 'ids' => $id]) + ['bank_coa' => '1101']), 1);
        $r = $log($id);
        $sama([$r['module'], $r['action'], $r['isi']['detail_changes']['Pembayaran']['new']], ['Request Payment', 'Bayar', 'Paid, 1,000.00']);
    };
    $tests["$kelas: ajukan lalu tolak"] = function () use ($kelas, $kirim, $kasbon, $log, $sama) {
        $id = $kasbon(2, ['sts' => '1']);
        $sama($kirim($kelas, 'save_request', ['status' => ['a'], 'tipe_a' => 'kasbon', 'no_doc_a' => $id, 'tanggal_a' => '2026-01-05', 'jumlah_a' => 1000]), 1);
        $sama($log($id)['action'], 'Ajukan');
        $sama($kirim($kelas, 'reject_approval', ['id' => $id, 'tingkat_approval' => '1', 'reject_reason' => 'Rekening salah']), 1);
        $r = $log($id);
        $sama([$r['description'], $r['isi']['new']['reject_reason'], $r['isi']['detail_changes']['Pengajuan pembayaran']['new']], ['Pembayaran ditolak Finance', 'Rekening salah', '']);
    };
    $tests["$kelas: pengembalian expense"] = function () use ($kelas, $kirim, $isi, $log, $sama, $CI) {
        foreach (['approve' => 'Setujui', 'reject' => 'Tolak'] as $method => $aksi) {
            $isi('tr_pengembalian_expense', ['no_doc' => 'EXP-' . $kelas . $method]);
            $id = (string) $CI->db->insert_id();
            $sama($kirim($kelas, $method . '_pengembalian_expense', ['id' => $id]), 1);
            $r = $log($id);
            $sama([$r['action'], $r['ref_no']], [$aksi, 'EXP-' . $kelas . $method]);
        }
    };
    $tests["$kelas: log gagal, jurnal dan Sendigs tidak tersentuh"] = function () use ($kelas, $kirim, $kasbon, $isi, $gagalkan, $log, $sama, $CI) {
        $id = $kasbon();
        $kirim('Approval_kasbon_project', 'approve_kasbon', ['id_kasbon' => $id]);
        $sama($gagalkan(function () use ($kirim, $kelas, $id) { return $kirim($kelas, 'save_approval_checker', ['id' => $id]); }), 0);
        $sama($CI->otherdb->where('no_kasbon_consultant', $id)->count_all_results('tr_kasbon'), 0);
        $isi('jurnal', ['nomor' => 'BUK-' . strlen($kelas), 'no_perkiraan' => '1101', 'keterangan' => 'Lama', 'debet' => 500, 'kredit' => 0]);
        $baris = $CI->db->insert_id();
        $post = ['id' => [$baris], 'no_perkiraan' => ['1102'], 'keterangan' => ['Lama'], 'debet' => [500], 'kredit' => [0], 'tanggal' => '2026-01-05', 'tipe' => 'BUK', 'no_reff' => $id];
        $sama($gagalkan(function () use ($kirim, $kelas, $post) { return $kirim($kelas, 'jurnal_save', $post); }), 0);
        $sama([$CI->db->get_where('jurnal', ['id' => $baris])->row()->no_perkiraan, $CI->otherdb->where('no_reff', $id)->count_all_results('jurnal')], ['1101', 0]);
        $sama($kirim($kelas, 'jurnal_save', $post), 1);
        $r = $log('BUK-' . strlen($kelas));
        $sama([$r['module'], $r['isi']['detail_changes']], ['Payment Jurnal', ['Baris 1: no_perkiraan' => ['old' => '1101', 'new' => '1102']]]);
    };
}
// Pembayaran tertentu hanya punya baris payment_approve: tetap harus tercatat.
foreach (['Request_payment', 'Approval_request_payment'] as $kelas) {
    $tests["$kelas: bayar tanpa pengajuan, dan batal bila log gagal"] = function () use ($kelas, $kirim, $isi, $gagalkan, $log, $sama, $CI) {
        $id = 'TR-' . $kelas;
        $isi('payment_approve', ['id' => 'PAY-' . strlen($kelas), 'no_doc' => $id, 'tipe' => 'transportasi', 'status' => 1, 'jumlah' => 75000, 'created_on' => '2026-01-05 10:00:00']);
        $post = ['bank_coa' => '1101', 'status' => ['PAY-' . strlen($kelas)], 'keterangan' => ['Lunas'], 'bank_nilai' => [75000], 'bank_admin' => [0],
            'no_doc' => [$id], 'keperluan' => [''], 'tipe' => ['transportasi'], 'nama' => ['Uji'], 'ids' => [$id]];
        $jurnal = (int) $CI->db->count_all('jurnal');
        $sama($gagalkan(function () use ($kirim, $kelas, $post) { return $kirim($kelas, 'save_payment', $post); }), 0);
        $sama([(string) $CI->db->get_where('payment_approve', ['no_doc' => $id])->row()->status, (int) $CI->db->count_all('jurnal')], ['1', $jurnal], 'data berubah walau log gagal');
        $sama($kirim($kelas, 'save_payment', $post), 1);
        $r = $log($id);
        $sama([$r['action'], $r['ref_table'], $r['isi']['detail_changes']['Pembayaran']], ['Bayar', 'payment_approve', ['old' => 'Unpaid, 75,000.00', 'new' => 'Paid, 75,000.00']]);
    };
    $tests["$kelas: log gagal membatalkan ajukan, Direktur, tolak, pengembalian"] = function () use ($kelas, $kirim, $kasbon, $isi, $gagalkan, $sama, $CI) {
        $id = $kasbon(2, ['sts' => '1']);
        $sama($gagalkan(function () use ($kirim, $kelas, $id) {
            return $kirim($kelas, 'save_request', ['status' => ['a'], 'tipe_a' => 'kasbon', 'no_doc_a' => $id, 'tanggal_a' => '2026-01-05', 'jumlah_a' => 1000]);
        }), 0, 'ajukan');
        $sama($CI->db->where('no_doc', $id)->count_all_results('request_payment'), 0);
        $kirim($kelas, 'save_request', ['status' => ['a'], 'tipe_a' => 'kasbon', 'no_doc_a' => $id, 'tanggal_a' => '2026-01-05', 'jumlah_a' => 1000]);
        $sama($gagalkan(function () use ($kirim, $kelas, $id) { return $kirim($kelas, 'save_approval', ['id' => $id]); }), 0, 'Direktur');
        $sama($CI->db->where('no_doc', $id)->count_all_results('payment_approve'), 0);
        $sama($gagalkan(function () use ($kirim, $kelas, $id) { return $kirim($kelas, 'reject_approval', ['id' => $id, 'tingkat_approval' => '1', 'reject_reason' => 'x']); }), 0, 'tolak');
        $sama($CI->db->where('no_doc', $id)->count_all_results('request_payment'), 1);
        $isi('tr_pengembalian_expense', ['no_doc' => 'GAGAL-' . $kelas]);
        $baris = (string) $CI->db->insert_id();
        $sama($gagalkan(function () use ($kirim, $kelas, $baris) { return $kirim($kelas, 'approve_pengembalian_expense', ['id' => $baris]); }), 0, 'pengembalian');
        $sama($CI->db->get_where('tr_pengembalian_expense', ['id' => $baris])->row()->status, null);
    };
}
$tests['istilah layar'] = function () use ($kasbon, $kirim, $log, $sama) {
    $id = $kasbon(2, ['sts' => '1']);
    $kirim('Request_payment', 'save_request', ['status' => ['a'], 'tipe_a' => 'kasbon', 'no_doc_a' => $id, 'tanggal_a' => '2026-01-05', 'jumlah_a' => 1000]);
    $detail = array_column((new Activity_log_model())->get_detail($log($id)['id'])['perubahan'], 'baru', 'label');
    $sama($detail['Pengajuan pembayaran'] ?? null, 'Baru');
    cek(strpos(log_menu_riwayat('kons_tr_kasbon_project_header', $id), 'ref_id=' . urlencode($id)) !== false, 'alamat riwayat salah');
};

$gagal = 0;
foreach ($tests as $nama => $uji) {
    try { $uji(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: {$e->getMessage()} ({$e->getLine()})\n"; }
}
echo count($tests) - $gagal . ' dari ' . count($tests) . " lolos\n";
exit($gagal ? 1 : 0);
