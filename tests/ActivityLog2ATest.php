<?php
// Uji Activity Log tahap 2A (pengajuan dan overbudget) lewat controller asli.
// Membuat dua database sementara dari struktur database lokal, tanpa menyalin data, lalu menghapusnya.
// Jalankan: php tests/ActivityLog2ATest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
$sumber = 'uji_log_dokumen_' . getmypid();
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
foreach (['kasbon_project/controllers/Kasbon_project', 'approval_kasbon_project/controllers/Approval_kasbon_project',
    'approval_kasbon_overbudget/controllers/Approval_kasbon_overbudget',
    'activity_log/models/Activity_log_model', 'all/models/All_model'] as $file) {
    require_once APPPATH . "modules/$file.php";
}
$CI->All_model = new All_model();
$CI->Kasbon_project_model = $CI->Jurnal_model = new class {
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
    return $hasil['status'] ?? (int) $hasil['save'];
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
$isi('users', ['id_user' => 7, 'username' => 'uji', 'nm_lengkap' => 'Pengguna Uji']);
$isi('users', ['id_user' => 8, 'username' => 'lain', 'nm_lengkap' => 'Pemohon Lain']);
$isi('users', ['id_user' => 48, 'username' => 'dir', 'nm_lengkap' => 'Direktur Uji']);
$isi('kons_tr_spk_budgeting_akomodasi', ['id' => 5, 'nm_item' => 'Hotel']);
$CI->otherdb->insert('ms_generate', ['tipe' => 'format_kasbon', 'info' => 'KS-YEAR-XXXX', 'info2' => 1, 'info3' => date('Y'), 'info4' => 4]);

$tests = [];
$tests['tambah pengajuan'] = function () use ($kirim, $form, $log, $sama) {
    $sama($kirim('Kasbon_project', 'save_kasbon_akomodasi', $form('', 'detail_akomodasi', 'x', ['Hotel' => [2, '1,500']])), 1);
    $r = $log();
    $sama([$r['module'], $r['action'], $r['ref_table']], ['Pengajuan', 'Tambah', 'kons_tr_kasbon_project_header']);
};
$tests['ubah pengajuan hanya mencatat yang berubah'] = function () use ($kirim, $kasbon, $form, $log, $sama) {
    $id = $kasbon(3);
    $sama($kirim('Kasbon_project', 'update_kasbon_others', ['request_by' => 8] + $form($id, 'detail_others', 'id_header', ['Hotel' => [1, 300], 'Makan' => [2.5, 100]])), 1);
    $r = $log($id);
    $sama($r['isi']['detail_changes'], [
        'Item: Tiket' => ['old' => '1 x 700.00 = 700.00', 'new' => null],
        'Pemohon' => ['old' => 'Pengguna Uji', 'new' => 'Pemohon Lain'],
        'Item: Makan' => ['old' => null, 'new' => '2.5 x 100.00 = 250.00']
    ]);
    $sama($r['isi']['old']['deskripsi'] . '>' . $r['isi']['new']['deskripsi'], 'Awal>Baru');
};
$tests['ubah akomodasi memakai nomor lama, bukan nomor baru'] = function () use ($kirim, $kasbon, $form, $log, $sama) {
    $id = $kasbon(2);
    $sama($kirim('Kasbon_project', 'update_kasbon_akomodasi', $form($id, 'dt', 'id_header', ['Hotel' => [1, 400]])), 1);
    $sama($log()['ref_id'], $id);
};
$tests['hapus pengajuan, enam jenis'] = function () use ($kirim, $kasbon, $log, $sama, $bagian) {
    foreach ($bagian as $tipe => $nama) {
        $id = $kasbon($tipe);
        $param = array_fill_keys(['id_kasbon_' . $nama, 'id_kasbon', 'id'], $id);
        $sama($kirim('Kasbon_project', 'del_kasbon_' . $nama, $param), 1, $nama);
        $r = $log($id);
        $sama([$r['action'], $r['isi']['detail_changes']['Item: Hotel']['old']], ['Hapus', '1 x 300.00 = 300.00'], $nama);
    }
};
$tests['pengajuan diajukan, disetujui, ditolak'] = function () use ($kirim, $kasbon, $log, $sama, $CI) {
    $id = $kasbon();
    $bud = $CI->db->get_where('kons_tr_kasbon_project_header', ['id' => $id])->row()->id_spk_budgeting;
    $sama($kirim('Kasbon_project', 'req_approval_kasbon', ['id_spk_budgeting' => $bud]), 1);
    $sama($log($id)['action'], 'Ajukan');
    $sama($kirim('Approval_kasbon_project', 'approve_kasbon', ['id_kasbon' => $id]), 1);
    $r = $log($id);
    $sama([$r['action'], $r['isi']['new']['sts'], $r['isi']['detail_changes']['Pengajuan pembayaran']['new']], ['Setujui', '1', 'Baru']);
    $id = $kasbon();
    $sama($kirim('Approval_kasbon_project', 'reject_kasbon', ['id_kasbon' => $id, 'reject_reason' => 'Nominal salah']), 1);
    $r = $log($id);
    $sama([$r['action'], $r['isi']['new']['reject_reason']], ['Tolak', 'Nominal salah']);
};
$tests['log gagal membatalkan data'] = function () use ($kirim, $kasbon, $form, $gagalkan, $sama, $CI) {
    $id = $kasbon(3);
    $sama($gagalkan(function () use ($kirim, $form, $id) { return $kirim('Kasbon_project', 'update_kasbon_others', $form($id, 'detail_others', 'id_header', ['Makan' => [1, 1]])); }), 0);
    $sama($gagalkan(function () use ($kirim, $id) { return $kirim('Approval_kasbon_project', 'reject_kasbon', ['id_kasbon' => $id, 'reject_reason' => 'X']); }), 0);
    $sama($gagalkan(function () use ($kirim, $id) { return $kirim('Approval_kasbon_project', 'approve_kasbon', ['id_kasbon' => $id]); }), 0);
    $h = $CI->db->get_where('kons_tr_kasbon_project_header', ['id' => $id])->row();
    $sama([$h->deskripsi, $h->sts, $h->sts_reject], ['Awal', null, null]);
    $sama($CI->db->where('id_header', $id)->count_all_results('kons_tr_kasbon_project_others'), 2);
    $sama($CI->db->where('no_doc', $id)->count_all_results('request_payment'), 0);
};
$tests['bukti penggunaan: file baru dihapus setelah tersimpan'] = function () use ($kirim, $kasbon, $isi, $log, $gagalkan, $sama, $CI) {
    chdir(sys_get_temp_dir());
    $file = 'uji_log_' . getmypid() . '.pdf';
    file_put_contents($file, 'x');
    $id = $kasbon();
    $isi('kons_tr_kasbon_project_bukti_penggunaan', ['id_header_kasbon' => $id, 'upload_file' => $file]);
    $post = ['id' => $CI->db->insert_id()];
    $sama($gagalkan(function () use ($kirim, $post) { return $kirim('Kasbon_project', 'del_bukti_penggunaan', $post); }), 0);
    cek(is_file($file), 'file hilang padahal penghapusan batal');
    $sama($kirim('Kasbon_project', 'del_bukti_penggunaan', $post), 1);
    clearstatcache();
    cek(!is_file($file), 'file tidak terhapus');
    $sama($log($id)['isi']['detail_changes'], ['Bukti penggunaan' => ['old' => $file, 'new' => '']]);
};
$tests['overbudget, enam jenis'] = function () use ($kirim, $ovb, $log, $sama, $bagian) {
    foreach ($bagian as $tipe => $nama) {
        foreach (['approve' => 'Setujui', 'reject' => 'Tolak'] as $method => $aksi) {
            $id = $ovb($tipe);
            $sama($kirim('Approval_kasbon_overbudget', $method, ['id' => $id, 'reject_reason' => 'Tidak perlu']), 1, $nama);
            $r = $log($id);
            $sama([$r['action'], $r['ref_table']], [$aksi, "kons_tr_kasbon_req_ovb_{$nama}_header"], $nama);
        }
        if ($nama !== 'subcont_perusahaan') {
            $id = $ovb($tipe);
            $sama($kirim('Kasbon_project', 'del_ovb_' . $nama, ['id_request_ovb' => $id]), 1, $nama);
            $sama($log($id)['isi']['detail_changes'], ['Item: Hotel' => ['old' => '2 x 150.00 = 300.00 (Harga naik)', 'new' => null]], $nama);
        }
    }
};
$tests['tolak juga memperbarui baris permintaan'] = function () use ($kirim, $kasbon, $isi, $sama, $CI) {
    $id = $kasbon();
    $isi('kons_tr_req_kasbon_project', ['id_spk_budgeting' => 'B', 'id_kasbon' => $id, 'sts' => 0]);
    $sama($kirim('Approval_kasbon_project', 'reject_kasbon', ['id_kasbon' => $id, 'reject_reason' => 'Salah']), 1);
    $sama($CI->db->get_where('kons_tr_req_kasbon_project', ['id_kasbon' => $id])->row()->sts, '2');
};
$superset = function ($nama) {
    return array_fill_keys(['id_detail', 'id_item', 'id_others', 'id_lab', 'id_subcont', 'id_aktifitas', 'qty_estimasi', 'price_unit_estimasi',
        'total_estimasi', 'total_budget_estimasi', 'total_budget', 'aktual_terpakai', 'sisa_budget', 'qty_terpakai', 'nominal_terpakai',
        'total_terpakai', 'qty_overbudget', 'nominal_overbudget', 'total_overbudget',
        'estimasi_qty', 'id', 'id_akomodasi', 'id_request_ovb', 'nm_pembuat', 'nominal_budget', 'price_unit_overbudget', 'price_unit_terpakai', 'qty_budget', 'sts', 'total_budget_overbudget', 'total_budget_tambahan', 'total_budget_terpakai', 'ttl_qty_tambahan'], '0')
        + ['nm_item' => $nama, 'nm_aktifitas' => $nama, 'qty_pengajuan' => '2', 'nominal_pengajuan' => '250', 'total_pengajuan' => '500',
            'qty_budget_tambahan' => '2', 'budget_tambahan' => '150', 'pengajuan_new_budget' => '300', 'reason' => 'Harga naik'];
};
$tests['simpan baru, lima jenis lainnya'] = function () use ($kirim, $form, $superset, $log, $sama, $bagian) {
    foreach ($bagian as $nama) {
        if ($nama === 'akomodasi') {
            continue;
        }
        $post = ["detail_$nama" => [$superset('Sewa')]] + $form('', 'x', 'y', []);
        $sama($kirim('Kasbon_project', "save_kasbon_$nama", $post), 1, $nama);
        $r = $log();
        $sama([$r['action'], $r['isi']['detail_changes']['Item: Sewa']['new'] ?? null], ['Tambah', '2 x 250.00 = 500.00'], $nama);
    }
};
$tests['ubah, empat jenis lainnya'] = function () use ($kirim, $kasbon, $form, $superset, $log, $sama, $bagian) {
    foreach ($bagian as $tipe => $nama) {
        if ($nama === 'akomodasi' || $nama === 'others') {
            continue;
        }
        $id = $kasbon($tipe);
        $kunci = $nama === 'subcont' ? 'id' : 'id_header';
        $post = ["detail_$nama" => [$superset('Sewa')]] + $form($id, 'x', $kunci, []);
        $sama($kirim('Kasbon_project', "update_kasbon_$nama", $post), 1, $nama);
        $r = $log($id);
        $sama([$r['action'], $r['isi']['detail_changes']['Item: Sewa']['new'] ?? null, $r['isi']['detail_changes']['Item: Hotel']['new'] ?? null],
            ['Ubah', '2 x 250.00 = 500.00', null], $nama);
    }
};
$tests['ajukan satu pengajuan'] = function () use ($kirim, $kasbon, $log, $sama) {
    $id = $kasbon();
    $sama($kirim('Kasbon_project', 'req_approve_kasbon', ['id' => $id]), 1);
    $sama([$log($id)['action'], $log($id)['isi']['new']['sts_req']], ['Ajukan', '1']);
};
$tests['overbudget diajukan (enam jenis) dan disetujui dari Pengajuan'] = function () use ($kirim, $superset, $ovb, $log, $sama, $bagian) {
    foreach ($bagian as $nama) {
        $post = ['id_spk_budgeting' => 'B', 'id_spk_penawaran' => 'S', 'id_penawaran' => 'P', "req_$nama" => [$superset('Sewa')]];
        $sama($kirim('Kasbon_project', "save_request_budget_$nama", $post), 1, $nama);
        $r = $log();
        $sama([$r['action'], $r['ref_table'], $r['isi']['detail_changes']['Item: Sewa']['new'] ?? null],
            ['Ajukan', "kons_tr_kasbon_req_ovb_{$nama}_header", '2 x 150.00 = 300.00 (Harga naik)'], $nama);
    }
    $id = $ovb(2);
    $sama($kirim('Kasbon_project', 'approval_req_ovb', ['id_request_ovb' => $id]), 1);
    $sama($log($id)['action'], 'Setujui');
};
$tests['istilah layar dan tombol Riwayat'] = function () use ($kasbon, $kirim, $log, $sama) {
    $id = $kasbon();
    $kirim('Approval_kasbon_project', 'reject_kasbon', ['id_kasbon' => $id, 'reject_reason' => 'Salah']);
    $detail = array_column((new Activity_log_model())->get_detail($log($id)['id'])['perubahan'], 'baru', 'label');
    $sama([$detail['Status penolakan'] ?? null, $detail['Alasan ditolak'] ?? null], ['Rejected', 'Salah']);
    cek(strpos(log_menu_riwayat('kons_tr_kasbon_project_header', $id), 'ref_id=' . urlencode($id)) !== false, 'alamat riwayat salah');
    $sama(log_redact('Item: Token listrik', '1 x 5'), '1 x 5');
};

$gagal = 0;
foreach ($tests as $nama => $uji) {
    try { $uji(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: {$e->getMessage()} ({$e->getLine()})\n"; }
}
echo count($tests) - $gagal . ' dari ' . count($tests) . " lolos\n";
exit($gagal ? 1 : 0);
