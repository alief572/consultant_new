<?php
// Uji Activity Log tahap 4A-3 (Master Produk, Aktifitas, Kategori; tabel MyISAM) lewat controller asli.
// Membuat database sementara dari struktur database lokal, tanpa menyalin data, lalu menghapusnya.
// Jalankan: php tests/ActivityLog4A3Test.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
error_reporting(E_ERROR | E_PARSE);
$sumber = 'uji_log_produk_' . getmypid();

function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function site_url($uri = '') { return 'http://localhost/' . ltrim($uri, '/'); }
function html_escape($teks) { return htmlspecialchars($teks, ENT_QUOTES); }
function has_permission($izin) { return true; }
function H_activity_record($teks) {}
function &get_instance() { return $GLOBALS['CI']; }
function cek($kondisi, $pesan) { if (!$kondisi) { throw new RuntimeException($pesan); } }

class Diam
{
    public function __call($nama, $arg) { return $nama === 'run' ? true : ($nama === 'userdata' ? 'uji' : null); }
}
class FakeAuth
{
    public function user_id() { return '7'; }
    public function user_name() { return 'uji'; }
    public function has_permission($izin) { return true; }
    public function restrict($izin) {}
}
class FakeInput
{
    public function post($key = null) { return $key === null ? $_POST : ($_POST[$key] ?? null); }
    public function get($key = null) { return $key === null ? $_GET : ($_GET[$key] ?? null); }
    public function is_ajax_request() { return true; }
    public function ip_address() { return '127.0.0.1'; }
}
class FakeRouter
{
    public $method = '';
    public function fetch_method() { return $this->method; }
}
#[\AllowDynamicProperties]
class Admin_Controller
{
    public function query_error($pesan) { return json_encode(['status' => 0, 'pesan' => $pesan]); }
    public function query_success($pesan, $params = []) { return json_encode(['status' => 1, 'pesan' => $pesan]); }
    public function input_error() { return json_encode(['status' => 0]); }
    public function clean_tag_input($teks) { return strip_tags($teks); }
}
#[\AllowDynamicProperties]
class CI_Model
{
    public function __get($key) { return get_instance()->$key; }
}

require APPPATH . 'config/development/database.php';
$cfg = $db['default'];
$admin = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password']);
$admin->query("SET SESSION lock_wait_timeout=5");
register_shutdown_function(function () use ($admin, $sumber) { $admin->query("DROP DATABASE IF EXISTS `$sumber`"); });
cek($admin->query("CREATE DATABASE `$sumber`"), $admin->error);
foreach (['kons_master_konsultasi_header', 'kons_master_konsultasi_detail', 'kons_master_aktifitas', 'kons_master_check_point',
    'kons_kategori_paket', 'kons_master_paket', 'users', 'activity_logs'] as $t) {
    cek($admin->query("CREATE TABLE `$sumber`.`$t` LIKE `db_consultant_new`.`$t`"), $admin->error);
}

require BASEPATH . 'database/DB.php';
$cfg = ['database' => $sumber, 'db_debug' => false, 'stricton' => false] + $cfg;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->db->query("SET SESSION sql_mode=''");
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
$CI->router = new FakeRouter();
$CI->session = $CI->load = $CI->template = $CI->output = $CI->form_validation = new Diam();

require APPPATH . 'helpers/activity_log_helper.php';
foreach (['master_konsultasi/controllers/Master_konsultasi', 'master_aktifitas/controllers/Master_aktifitas',
    'master_kategori/controllers/master_kategori', 'activity_log/models/Activity_log_model'] as $file) {
    require_once APPPATH . "modules/$file.php";
}

$kirim = function ($kelas, $method, array $post = [], array $get = [], array $arg = []) use ($CI) {
    $_POST = $post;
    $_GET = $get;
    $CI->router->method = $method;
    $objek = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
    foreach (get_object_vars($CI) as $nama => $nilai) { $objek->$nama = $nilai; }
    ob_start();
    try {
        $objek->$method(...$arg);
    } finally {
        $isi = ob_get_clean();
        while ($CI->db->trans_active()) { $CI->db->trans_rollback(); }
    }
    return json_decode($isi, true);
};
$logs = function ($t, $id = null) use ($CI) {
    if ($id !== null) { $CI->db->where('ref_id', $id); }
    return $CI->db->order_by('id')->get_where('activity_logs', ['ref_table' => $t])->result_array();
};
$akhir = function ($t, $id) use ($logs) { $semua = $logs($t, $id); cek($semua, "tidak ada log $t $id"); return end($semua); };
$detail = function (array $log) {
    $hasil = [];
    foreach ((new Activity_log_model())->get_detail($log['id'])['perubahan'] as $p) { $hasil[$p['label']] = [$p['lama'], $p['baru']]; }
    return $hasil;
};
$sama = function ($nyata, $harus, $pesan = '') { cek($nyata === $harus, $pesan . ' seharusnya ' . json_encode($harus) . ', hasil ' . json_encode($nyata)); };
$gagalkan = function (callable $jalan) use ($admin, $sumber, $CI) {
    $potret = function () use ($CI) {
        $hasil = [];
        foreach (['kons_master_konsultasi_header', 'kons_master_konsultasi_detail', 'kons_master_aktifitas', 'kons_master_check_point', 'kons_kategori_paket', 'activity_logs'] as $t) {
            $hasil[$t] = $CI->db->get($t)->result_array();
        }
        return $hasil;
    };
    $sebelum = $potret();
    $admin->select_db($sumber);
    cek($admin->query("CREATE TRIGGER gagal_log BEFORE INSERT ON activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='uji'"), $admin->error);
    try { $jalan(); } finally { $admin->query('DROP TRIGGER gagal_log'); }
    cek($potret() === $sebelum, 'data berubah walau log gagal');
};
$AK = 'kons_master_aktifitas';
$PR = 'kons_master_konsultasi_header';
$KT = 'kons_kategori_paket';

// ---------- Aktifitas ----------
$aktifitas = function (array $baris) {
    $post = [];
    foreach ($baris as [$id, $nama, $harga, $unik]) {
        $post['aktifitas_num'][] = $id;
        $post['nm_aktifitas'][] = $nama;
        $post['hrg_aktifitas'][] = $harga;
        $post['mandays'][] = '2';
        $post['bobot'][] = '1';
        $post['keterangan'][] = '';
        $post['aktifitas_unique_id'][] = $unik;
    }
    return $post;
};
$sama($kirim('Master_aktifitas', 'aktifitas_new', $aktifitas([['AK1', 'Gap', '1,000', ''], ['AK2', 'Training', '2,000', '']]))['status'], 1, 'aktifitas tambah');
$sama([count($logs($AK)), $akhir($AK, 'AK1')['action'], $akhir($AK, 'AK1')['ref_no'], $detail($akhir($AK, 'AK2'))['Harga']], [2, 'Tambah', 'Gap', ['', '2,000.00']], 'log tambah aktifitas');
$unik = $CI->db->get_where($AK, ['id_aktifitas' => 'AK1'])->row()->unique_id;

// ---------- Produk ----------
$produk = function ($nama, array $baris) {
    $post = ['konsultasi' => $nama];
    foreach ($baris as [$id, $nm, $harga]) {
        $post['id_aktifitas'][] = $id;
        $post['nm_aktifitas'][] = $nm;
        $post['hrg_aktifitas'][] = $harga;
        $post['bobot'][] = '1';
        $post['mandays'][] = '2';
    }
    return $post;
};
$sama($kirim('Master_konsultasi', 'konsultasi_new', $produk('Paket ISO', [['AK1', 'Gap', '1,000'], ['AK2', 'Training', '2,000']]))['status'], 1, 'produk tambah');
$kons = $CI->db->get($PR)->row()->id_konsultasi_h;
$d = $detail($akhir($PR, $kons));
$sama([$akhir($PR, $kons)['action'], $akhir($PR, $kons)['module'], $d['Nama produk'], $d['Aktifitas: Gap']],
    ['Tambah', 'Master Produk', ['', 'Paket ISO'], ['', 'Harga 1,000.00, bobot 1, mandays 2']], 'log tambah produk');

$sebelum = count($logs($PR));
$kirim('Master_konsultasi', 'konsultasi_edit', $produk('Paket ISO', [['AK1', 'Gap', '1,000'], ['AK2', 'Training', '2,000']]), [], [$kons]);
$sama(count($logs($PR)), $sebelum, 'produk tanpa perubahan');
$kirim('Master_konsultasi', 'konsultasi_edit', $produk('Paket ISO baru', [['AK1', 'Gap', '1,000'], ['AK2', 'Training', '2,500']]), [], [$kons]);
$d = $detail($akhir($PR, $kons));
$sama([count($d), $d['Nama produk'], $d['Aktifitas: Training'][1]], [2, ['Paket ISO', 'Paket ISO baru'], 'Harga 2,500.00, bobot 1, mandays 2'], 'log ubah produk');
echo "LOLOS  Produk: tambah, ubah, tanpa perubahan\n";

// Ubah aktifitas ikut tercatat harga di produk.
$sama($kirim('Master_aktifitas', 'aktifitas_edit', $aktifitas([['AK1', 'Gap Analysis', '1,500', $unik]]), [], ['AK1'])['status'], 1, 'aktifitas ubah');
$d = $detail($akhir($AK, 'AK1'));
$diProduk = array_values(array_filter(array_keys($d), function ($k) use ($kons) { return strpos($k, "Di produk $kons") === 0; }));
$sama([$d['Nama aktifitas'], $d['Harga'], count($diProduk)], [['Gap', 'Gap Analysis'], ['1,000.00', '1,500.00'], 1], 'log ubah aktifitas');

$CI->db->update($AK, ['keterangan' => 'Jangan hilang']);
$utuh = [];
foreach ($CI->db->get($AK)->result_array() as $baris) { $utuh[$baris['id_aktifitas']] = $baris; }
$sama($kirim('Master_aktifitas', 'aktifitas_check_point', ['check_point' => ['Dokumen'], 'id_chk_point' => [''], 'unik_id' => []],
    ['id_aktifitas' => 'AK1', 'nm_aktifitas' => 'Gap Analysis', 'hrg_aktifitas' => '1,500', 'bobot' => '1', 'mandays' => '2'])['status'], 1, 'check point');
$d = $detail($akhir($AK, 'AK1'));
$cp = $CI->db->get('kons_master_check_point')->row()->id_chk_point;
$sama($d["Check point #$cp"], ['', 'Dokumen'], 'log check point');
$sama($CI->db->get_where($AK, ['id_aktifitas' => 'AK1'])->row_array(), $utuh['AK1'], 'check point tidak boleh mengubah aktifitas');
$kirim('Master_konsultasi', 'aktifitas_check_point', ['check_point' => ['Daftar hadir'], 'id_chk_point' => [''], 'unik_id' => []],
    ['id_aktifitas' => 'AK2', 'nm_aktifitas' => 'Training', 'hrg_aktifitas' => '2,000', 'bobot' => '1', 'mandays' => '2', 'index_parent' => '0']);
$sama([$akhir($AK, 'AK2')['module'], $akhir($AK, 'AK2')['description']], ['Master Produk', 'Check point diubah'], 'check point dari produk');
$sama($CI->db->get_where($AK, ['id_aktifitas' => 'AK2'])->row_array(), $utuh['AK2'], 'check point dari produk tidak boleh mengubah aktifitas');
foreach (['aktifitas_delete_point', 'cpoint_delete_all'] as $fungsi) {
    $CI->db->insert('kons_master_check_point', ['id_aktifitas' => 'AK2', 'id_paket' => 0, 'nm_chk_point' => 'X', 'unique_id' => 'u']);
    $n = count($logs($AK, 'AK2'));
    $kirim('Master_aktifitas', $fungsi, [], [], ['AK2']);
    $sama([count($logs($AK, 'AK2')), $akhir($AK, 'AK2')['description']], [$n + 1, 'Check point dihapus'], $fungsi);
}
echo "LOLOS  Aktifitas: tambah, ubah, check point, hapus check point\n";

// ---------- Kategori ----------
$sama($kirim('Master_kategori', 'save_new_kategori', ['nm_kategori' => 'Sertifikasi'])['status'], 1, 'kategori tambah');
$kat = (string) $CI->db->get($KT)->row()->id_kategori_paket;
$sama([$akhir($KT, $kat)['action'], $akhir($KT, $kat)['ref_no'], $detail($akhir($KT, $kat))['Kategori paket']], ['Tambah', 'Sertifikasi', ['', 'Sertifikasi']], 'log tambah kategori');
$kirim('Master_kategori', 'save_edit_kategori', ['id' => $kat, 'nm_kategori' => 'Audit']);
$sama($detail($akhir($KT, $kat))['Kategori paket'], ['Sertifikasi', 'Audit'], 'log ubah kategori');
$kirim('Master_kategori', 'kategori_edit', ['nm_kategori' => 'Audit 2', 'nm_kategori_old' => 'Audit'], [], [$kat]);
$sama($detail($akhir($KT, $kat))['Kategori paket'], ['Audit', 'Audit 2'], 'kategori_edit');
$kirim('Master_kategori', 'kategori_new', ['nm_kategori' => 'Lama']);
$sama(count($logs($KT)), 4, 'kategori_new');
echo "LOLOS  Kategori: tambah dan ubah lewat dua jalur\n";

// ---------- Log gagal: tidak ada yang tertulis ----------
$gagalkan(function () use ($kirim, $aktifitas, $produk, $unik, $kons, $kat, $sama) {
    $sama($kirim('Master_aktifitas', 'aktifitas_new', $aktifitas([['AK9', 'Gagal', '1', '']]))['status'], 0, 'aktifitas_new');
    $sama($kirim('Master_aktifitas', 'aktifitas_edit', $aktifitas([['AK1', 'Gagal', '1', $unik]]), [], ['AK1'])['status'], 0, 'aktifitas_edit');
    $sama($kirim('Master_aktifitas', 'delete_aktifitas', ['id' => 'AK1'])['status'], 0, 'delete_aktifitas');
    $sama($kirim('Master_aktifitas', 'aktifitas_check_point', ['check_point' => ['G'], 'id_chk_point' => ['']], ['id_aktifitas' => 'AK1'])['status'], 0, 'check point aktifitas');
    $kirim('Master_aktifitas', 'aktifitas_delete', [], [], ['AK1']);
    $kirim('Master_aktifitas', 'aktifitas_delete_point', [], [], ['AK1']);
    $kirim('Master_konsultasi', 'aktifitas_check_point', ['check_point' => ['G'], 'id_chk_point' => ['']], ['id_aktifitas' => 'AK1', 'index_parent' => '0']);
    $sama($kirim('Master_konsultasi', 'konsultasi_new', $produk('Gagal', [['AK1', 'Gap', '1']]))['status'], 0, 'konsultasi_new');
    $sama($kirim('Master_konsultasi', 'konsultasi_edit', $produk('Gagal', [['AK1', 'Gap', '1']]), [], [$kons])['status'], 0, 'konsultasi_edit');
    $sama($kirim('Master_konsultasi', 'delete_konsultasi', ['id' => $kons])['status'], 0, 'delete_konsultasi');
    $kirim('Master_konsultasi', 'konsultasi_delete', [], [], [$kons]);
    $sama($kirim('Master_kategori', 'save_new_kategori', ['nm_kategori' => 'G'])['status'], 0, 'save_new_kategori');
    $sama($kirim('Master_kategori', 'save_edit_kategori', ['id' => $kat, 'nm_kategori' => 'G'])['status'], 0, 'save_edit_kategori');
    $sama($kirim('Master_kategori', 'delete_kategori', ['id' => $kat])['status'], 0, 'delete_kategori');
    $kirim('Master_kategori', 'kategori_new', ['nm_kategori' => 'G']);
    $kirim('Master_kategori', 'kategori_edit', ['nm_kategori' => 'G', 'nm_kategori_old' => 'Audit 2'], [], [$kat]);
});
echo "LOLOS  log gagal: 16 jalur simpan dan hapus tidak menulis apa pun\n";

// ---------- Hapus ----------
$sama($kirim('Master_kategori', 'delete_kategori', ['id' => $kat])['status'], 1, 'kategori hapus');
$sama([$akhir($KT, $kat)['action'], $detail($akhir($KT, $kat))['Kategori paket']], ['Hapus', ['Audit 2', '']], 'log hapus kategori');
$sama($kirim('Master_konsultasi', 'delete_konsultasi', ['id' => $kons])['status'], 1, 'produk hapus');
$sama([$akhir($PR, $kons)['action'], $detail($akhir($PR, $kons))['Nama produk']], ['Hapus', ['Paket ISO baru', '']], 'log hapus produk');
$sama($kirim('Master_aktifitas', 'delete_aktifitas', ['id' => 'AK1'])['status'], 1, 'aktifitas hapus');
$sama([$akhir($AK, 'AK1')['action'], $detail($akhir($AK, 'AK1'))['Nama aktifitas']], ['Hapus', ['Gap Analysis', '']], 'log hapus aktifitas');
$kirim('Master_aktifitas', 'aktifitas_delete', [], [], ['AK2']);
$sama($akhir($AK, 'AK2')['action'], 'Hapus', 'aktifitas_delete');

// Perilaku lama: rincian produk terhapus walau validasi gagal. Log harus tetap mencatatnya.
$kirim('Master_konsultasi', 'konsultasi_new', $produk('Paket dua', [['AK1', 'Gap', '10']]));
$dua = $CI->db->get_where($PR, ['nm_paket' => 'Paket dua'])->row()->id_konsultasi_h;
$sama($kirim('Master_konsultasi', 'konsultasi_edit', ['konsultasi' => 'Paket dua'], [], [$dua])['status'], 0, 'edit tanpa aktifitas');
$sama($detail($akhir($PR, $dua))['Aktifitas: Gap'][1], '', 'rincian hilang harus tercatat');
$kirim('Master_konsultasi', 'konsultasi_delete', [], [], [$dua]);
$sama($akhir($PR, $dua)['action'], 'Hapus', 'konsultasi_delete');
$sama($CI->db->where('data IS NULL', null, false)->count_all_results('activity_logs'), 0, 'baris log tanpa isi');
echo "LOLOS  hapus di tiga master, dan rincian hilang saat validasi gagal\n";
echo "5 dari 5 lolos\n";
