<?php
// Uji Activity Log tahap 4A-1 dan 4A-2 (Lab, Tenaga Ahli, Subcont, Customer) lewat controller asli.
// Membuat database sementara dari struktur database lokal, tanpa menyalin data, lalu menghapusnya.
// Jalankan: php tests/ActivityLog4ATest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
$sumber = 'uji_log_master_' . getmypid();

function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function site_url($uri = '') { return 'http://localhost/' . ltrim($uri, '/'); }
function base_url($uri = '') { return 'http://localhost/' . ltrim($uri, '/'); }
function html_escape($teks) { return htmlspecialchars($teks, ENT_QUOTES); }
function has_permission($izin) { return true; }
function &get_instance() { return $GLOBALS['CI']; }
function cek($kondisi, $pesan) { if (!$kondisi) { throw new RuntimeException($pesan); } }
function history($teks = '') {}

class FakeAuth
{
    public function user_id() { return '7'; }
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
$admin->query("SET SESSION lock_wait_timeout=5");
register_shutdown_function(function () use ($admin, $sumber) { $admin->query("DROP DATABASE IF EXISTS `$sumber`"); });
cek($admin->query("CREATE DATABASE `$sumber`"), $admin->error);
foreach (['kons_master_lab', 'kons_master_tenaga_ahli', 'kons_master_subcont_perusahaan', 'users', 'activity_logs'] as $t) {
    cek($admin->query("CREATE TABLE `$sumber`.`$t` LIKE `db_consultant_new`.`$t`"), $admin->error);
}
cek($admin->query("CREATE TABLE `$sumber`.`coa_master` (no_perkiraan VARCHAR(20), nama VARCHAR(100))"), $admin->error);
cek($admin->query("INSERT INTO `$sumber`.`coa_master` VALUES ('1-01','COA Satu'), ('1-02','COA Dua')"), $admin->error);

require BASEPATH . 'database/DB.php';
$cfg = ['database' => $sumber, 'db_debug' => false, 'stricton' => false] + $cfg;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->db->query("SET SESSION sql_mode=''");
$CI->gl = $CI->db;
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();

require APPPATH . 'helpers/activity_log_helper.php';
foreach (['master_lab/models/Master_lab_model', 'master_lab/controllers/Master_lab', 'master_tenaga_ahli/models/Master_tenaga_ahli_model',
    'master_tenaga_ahli/controllers/Master_tenaga_ahli', 'master_subcont_perusahaan/controllers/Master_subcont_perusahaan',
    'activity_log/models/Activity_log_model'] as $file) {
    require_once APPPATH . "modules/$file.php";
}

$buat = function ($kelas) use ($CI) {
    $objek = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
    foreach (get_object_vars($CI) as $nama => $nilai) {
        property_exists($objek, $nama) ? (new ReflectionProperty($objek, $nama))->setValue($objek, $nilai) : $objek->$nama = $nilai;
    }
    return $objek;
};
$CI->Master_lab_model = $buat('Master_lab_model');
$CI->Master_tenaga_ahli_model = $buat('Master_tenaga_ahli_model');

$kirim = function ($kelas, $method, array $post) use ($CI, $buat) {
    $CI->input->post = $post;
    $objek = $buat($kelas);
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
$logs = function ($t) use ($CI) { return $CI->db->order_by('id')->get_where('activity_logs', ['ref_table' => $t])->result_array(); };
$detail = function (array $log) {
    $hasil = [];
    foreach ((new Activity_log_model())->get_detail($log['id'])['perubahan'] as $p) { $hasil[$p['label']] = [$p['lama'], $p['baru']]; }
    return $hasil;
};
$sama = function ($nyata, $harus, $pesan = '') { cek($nyata === $harus, $pesan . ' seharusnya ' . json_encode($harus) . ', hasil ' . json_encode($nyata)); };
$gagalkan = function (callable $jalan) use ($admin, $sumber) {
    $admin->select_db($sumber);
    cek($admin->query("CREATE TRIGGER gagal_log BEFORE INSERT ON activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='uji'"), $admin->error);
    try { return $jalan(); } finally { $admin->query('DROP TRIGGER gagal_log'); }
};

$modul = [
    'Master Lab' => [
        'kelas' => 'Master_lab', 'simpan' => 'save_lab', 'hapus' => 'del_lab', 'daftar' => 'get_data_lab', 'tabel' => 'kons_master_lab',
        'nama' => 'isu_lingkungan', 'label' => 'Isu lingkungan',
        'form' => function ($id, $nama, $coa) { return ['id' => $id, 'isu_lingkungan' => $nama, 'waktu' => '24', 'harga_ssc' => '1,200,000', 'harga_lab' => '900,000', 'peraturan' => 'PP 22', 'coa' => $coa]; },
    ],
    'Master Tenaga Ahli' => [
        'kelas' => 'Master_tenaga_ahli', 'simpan' => 'save_biaya', 'hapus' => 'del_biaya', 'daftar' => 'get_data_biaya', 'tabel' => 'kons_master_tenaga_ahli',
        'nama' => 'nm_biaya', 'label' => 'Nama tenaga ahli',
        'form' => function ($id, $nama, $coa) { return ['id' => $id, 'nm_biaya' => $nama, 'coa' => $coa]; },
    ],
    'Subcont Perusahaan' => [
        'kelas' => 'Master_subcont_perusahaan', 'simpan' => 'save_biaya', 'hapus' => 'del_biaya', 'daftar' => 'get_data_biaya', 'tabel' => 'kons_master_subcont_perusahaan',
        'nama' => 'nm_biaya', 'label' => 'Nama subcont perusahaan',
        'form' => function ($id, $nama, $coa) { return ['id' => $id, 'nm_biaya' => $nama, 'coa' => $coa]; },
    ],
];

$lolos = 0;
foreach ($modul as $nama_modul => $m) {
    $t = $m['tabel'];
    $baris = function ($id) use ($CI, $t) { return $CI->db->get_where($t, ['id' => $id])->row_array(); };

    $balas = $kirim($m['kelas'], $m['simpan'], $m['form']('', 'Contoh', '1-01'));
    $sama((int) $balas['status'], 1, "$nama_modul tambah");
    $id = (int) $CI->db->select_max('id')->get($t)->row()->id;
    $log = $logs($t);
    $sama([count($log), $log[0]['module'], $log[0]['action'], $log[0]['ref_id'], $log[0]['ref_no']], [1, $nama_modul, 'Tambah', (string) $id, 'Contoh'], "$nama_modul log tambah");
    $sama($detail($log[0])[$m['label']], ['', 'Contoh'], "$nama_modul nama");

    // Simpan tanpa perubahan tidak menambah catatan.
    $kirim($m['kelas'], $m['simpan'], $m['form']($id, 'Contoh', '1-01'));
    $sama(count($logs($t)), 1, "$nama_modul tanpa perubahan");

    $kirim($m['kelas'], $m['simpan'], $m['form']($id, 'Contoh baru', '1-02'));
    $log = $logs($t);
    $d = $detail($log[1]);
    $sama([$log[1]['action'], count($d)], ['Ubah', 3], "$nama_modul log ubah");
    $sama([$d[$m['label']], $d['Nomor COA'], $d['Nama COA']], [['Contoh', 'Contoh baru'], ['1-01', '1-02'], ['COA Satu', 'COA Dua']], "$nama_modul isi ubah");

    $gagalkan(function () use ($kirim, $m, $id, $baris, $CI, $t, $sama, $nama_modul) {
        $sebelum = [$baris($id), $CI->db->count_all($t)];
        foreach ([[$m['simpan'], $m['form']('', 'Gagal', '1-01')], [$m['simpan'], $m['form']($id, 'Gagal', '1-01')], [$m['hapus'], ['id' => $id]]] as [$method, $post]) {
            $sama((int) $kirim($m['kelas'], $method, $post)['status'], 0, "$nama_modul $method saat log gagal");
        }
        $sama([$baris($id), $CI->db->count_all($t)], $sebelum, "$nama_modul data berubah walau log gagal");
    });

    $sama((int) $kirim($m['kelas'], $m['hapus'], ['id' => $id])['status'], 1, "$nama_modul hapus");
    $log = $logs($t);
    $d = $detail($log[2]);
    $sama([$log[2]['action'], $log[2]['ref_no'], $d[$m['label']]], ['Hapus', 'Contoh baru', ['Contoh baru', '']], "$nama_modul log hapus");
    cek($baris($id)['deleted_by'] === '7' && !isset($d['tipe_biaya']), "$nama_modul soft delete");
    if ($t === 'kons_master_lab') {
        $sama([$d['Harga SSC'], $d['Harga lab']], [['1,200,000.00', ''], ['900,000.00', '']], 'harga lab');
    }

    $kirim($m['kelas'], $m['simpan'], $m['form']('', 'Aktif', '1-01'));
    $daftar = $kirim($m['kelas'], $m['daftar'], ['draw' => 1, 'start' => 0, 'length' => 10]);
    cek(strpos($daftar['data'][0]['option'], 'ref_table=' . $t . '&amp;ref_id=') !== false, "$nama_modul tombol Riwayat tidak ada");

    echo "LOLOS  $nama_modul: tambah, ubah, hapus, log gagal, Riwayat\n";
    $lolos++;
}
echo "$lolos dari " . count($modul) . " lolos\n";

// ---------- Master Customer ----------
foreach (['customer', 'customer_pic', 'customer_bidang_usaha', 'customer_referensi', 'customer_address_invoice', 'bidang_usaha', 'country', 'provinsi', 'kabupaten', 'employee'] as $t) {
    cek($admin->query("CREATE TABLE `$sumber`.`$t` LIKE `db_consultant_new`.`$t`"), $admin->error);
}
require_once APPPATH . 'modules/master_customer/controllers/Master_customer.php';
$CI->session = new stdClass();
$CI->session->userdata = [];
$CI->id_user = '7';
$CI->datetime = date('Y-m-d H:i:s');
$CI->db->insert('bidang_usaha', ['id_bidang_usaha' => 1, 'bidang_usaha' => 'Manufaktur']);
$CI->db->insert('employee', ['id' => 5, 'nm_karyawan' => 'Sales Uji']);

$form = function ($id, array $ubah = []) {
    return $ubah + ['id_customer' => $id, 'nm_customer' => 'PT Uji', 'email_pic' => 'pic@uji.test', 'hp' => '0800-1', 'nm_pic' => 'budi', 'divisi' => 'HSE',
        'bidang_usaha' => '1', 'produk_jual' => 'baja', 'kredibilitas' => 'A', 'alamat' => 'Jalan satu', 'country_code' => 'IDN', 'provinsi' => '0', 'kota' => '0',
        'kode_pos' => '1', 'telpon' => '021', 'fax' => '', 'npwp' => '00.000', 'alamat_npwp' => '', 'sts_aktif' => 'Y', 'id_marketing' => '5',
        'reference_by' => 'Web', 'reference_name' => 'ani', 'reference_phone' => '1', 'website' => '', 'diskon_toko' => '0'];
};

$sama($kirim('Master_customer', 'add', $form('', ['address_new' => ['Alamat tagih A']]))['status'], 1, 'customer tambah');
$id = $CI->db->get('customer')->row()->id_customer;
$log = $logs('customer');
$sama([count($log), $log[0]['module'], $log[0]['action'], $log[0]['ref_id'], $log[0]['ref_no']], [1, 'Master Customer', 'Tambah', $id, 'PT Uji'], 'customer log tambah');
$d = $detail($log[0]);
$alamat = 'Alamat tagihan #' . $CI->db->get('customer_address_invoice')->row()->id;
$sama([$d['Bidang usaha'][1], $d['Marketing'][1], $d['NPWP'][1], $d['PIC: nama'][1], $d['Referensi: nama'][1], $d[$alamat][1], $d['Status'][1]],
    ['Manufaktur', 'Sales Uji', '00.000', 'Budi', 'Ani', 'Alamat tagih A', 'Aktif'], 'customer isi tambah');

$alamatId = $CI->db->get('customer_address_invoice')->row()->id;
$lamaForm = ['invoice_address' => [['id' => $alamatId, 'address' => 'Alamat tagih A']]];
$sama($kirim('Master_customer', 'add', $form($id, $lamaForm))['status'], 1, 'customer simpan ulang');
$sama(count($logs('customer')), 1, 'simpan tanpa perubahan');

$sama($kirim('Master_customer', 'add', $form($id, ['hp' => '0800-2', 'alamat' => 'Jalan dua', 'invoice_address' => [['id' => $alamatId, 'address' => 'Alamat tagih B']]]))['status'], 1, 'customer ubah');
$log = $logs('customer');
$d = $detail($log[1]);
$sama([$log[1]['action'], count($d), $d['Alamat'], $d['PIC: HP'], $d[$alamat]],
    ['Ubah', 3, ['Jalan Satu', 'Jalan Dua'], ['08001', '08002'], ['Alamat tagih A', 'Alamat tagih B']], 'customer isi ubah');

$gagalkan(function () use ($kirim, $form, $id, $CI, $sama) {
    $potret = function () use ($CI) {
        return [$CI->db->get('customer')->result_array(), $CI->db->get('customer_pic')->result_array(), $CI->db->count_all('customer_referensi')];
    };
    $sebelum = $potret();
    $sama($kirim('Master_customer', 'add', $form('', ['nm_customer' => 'PT Gagal', 'email_pic' => 'g@uji.test']))['status'], 2, 'tambah saat log gagal');
    $sama($kirim('Master_customer', 'add', $form($id, ['alamat' => 'Gagal']))['status'], 2, 'ubah saat log gagal');
    $sama($kirim('Master_customer', 'delete', ['id' => $id])['status'], 0, 'hapus saat log gagal');
    $sama($potret(), $sebelum, 'customer berubah walau log gagal');
});

$sama($kirim('Master_customer', 'delete', ['id' => $id])['status'], 1, 'customer hapus');
$log = $logs('customer');
$d = $detail($log[2]);
$sama([$log[2]['action'], $log[2]['ref_no'], $d['Nama customer'], $d['PIC: nama']], ['Hapus', 'PT Uji', ['PT Uji', ''], ['Budi', '']], 'customer log hapus');
$sama($kirim('Master_customer', 'add', $form('', ['nm_customer' => 'PT Aktif']))['status'], 1, 'tambah kedua');
require_once APPPATH . 'modules/master_customer/models/Customer_model.php';
$CI->Customer_model = $buat('Customer_model');
$daftar = $kirim('Master_customer', 'get_data_customer', ['draw' => 1, 'start' => 0, 'length' => 10]);
cek(strpos($daftar['data'][0]['option'], 'ref_table=customer&amp;ref_id=') !== false, 'tombol Riwayat customer tidak ada');
echo "LOLOS  Master Customer: tambah, ubah, hapus, log gagal, Riwayat\n";
// Simpan satu customer tidak boleh menghapus alamat tagihan customer lain.
$sama($kirim('Master_customer', 'add', $form('', ['nm_customer' => 'PT Lain', 'email_pic' => 'l@uji.test', 'hp' => '2', 'address_new' => ['Alamat lain']]))['status'], 1, 'customer lain');
$sama($kirim('Master_customer', 'add', $form('', ['nm_customer' => 'PT Dua', 'email_pic' => 'd@uji.test', 'hp' => '3', 'address_new' => ['Simpan', 'Buang']]))['status'], 1, 'customer dua alamat');
$dua = $CI->db->get_where('customer', ['nm_customer' => 'PT Dua'])->row()->id_customer;
$punya = $CI->db->order_by('id')->get_where('customer_address_invoice', ['id_customer' => $dua])->result_array();
$sama($kirim('Master_customer', 'add', $form($dua, ['nm_customer' => 'PT Dua', 'invoice_address' => [['id' => $punya[0]['id'], 'address' => 'Simpan']]]))['status'], 1, 'buang satu alamat');
$aktif = array_column($CI->db->order_by('id')->get_where('customer_address_invoice', ['deleted_date' => null])->result_array(), 'invoice_address');
foreach (['Alamat lain', 'Simpan'] as $harus) { cek(in_array($harus, $aktif, true), "alamat '$harus' ikut terhapus"); }
cek(!in_array('Buang', $aktif, true), 'alamat yang dibuang masih aktif');
echo "LOLOS  alamat tagihan customer lain tidak ikut terhapus\n";
echo "4A-2 lolos\n";
