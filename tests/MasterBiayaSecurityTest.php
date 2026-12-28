<?php
// Uji hak akses dan validasi tiga master biaya. Membuat database sementara lalu menghapusnya.
// Jalankan: php tests/MasterBiayaSecurityTest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');

function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function site_url($uri = '') { return 'http://localhost/' . ltrim($uri, '/'); }
function has_permission($izin) { return false; }
function &get_instance() { return $GLOBALS['CI']; }

class Ditolak extends RuntimeException {}
class FakeAuth
{
    public $izin = [];
    public function user_id() { return 7; }
    public function restrict($izin) { if (!in_array($izin, $this->izin, true)) { throw new Ditolak($izin); } }
}
class FakeInput
{
    public $post = [];
    public function post($key = null) { return $key === null ? $this->post : ($this->post[$key] ?? null); }
    public function ip_address() { return '127.0.0.1'; }
}
#[\AllowDynamicProperties]
class CI_Model { public function __get($key) { return get_instance()->$key; } }
class BF_Model extends CI_Model {}
class Admin_Controller {}

function cek($kondisi, $pesan) { if (!$kondisi) { throw new RuntimeException($pesan); } }

require APPPATH . 'config/development/database.php';
$cfg = $db['default'];
$nama_uji = 'uji_master_biaya_' . getmypid();
$admin = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password']);
$admin->query("CREATE DATABASE `$nama_uji` CHARACTER SET utf8mb4");
register_shutdown_function(function () use ($admin, $nama_uji) { $admin->query("DROP DATABASE IF EXISTS `$nama_uji`"); });

require BASEPATH . 'database/DB.php';
$cfg['database'] = $nama_uji;
$cfg['db_debug'] = false;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();

$admin->select_db($nama_uji);
$jalankan = function ($sql) use ($admin) {
    $admin->multi_query($sql);
    do { if ($r = $admin->store_result()) { $r->free(); } } while ($admin->more_results() && $admin->next_result());
};
$skema = file_get_contents(dirname(__DIR__) . '/database/schema/db_consultant_new.sql');
foreach (['menus', 'permissions', 'users', 'kons_master_biaya', 'kons_master_subcont_perusahaan', 'kons_master_tenaga_ahli'] as $tabel) {
    cek(preg_match("/CREATE TABLE `$tabel` \(.*?\) ENGINE[^;]*;/s", $skema, $m), "skema $tabel tidak ditemukan");
    $jalankan($m[0]);
}
$jalankan("CREATE TABLE coa_master (no_perkiraan VARCHAR(20), nama VARCHAR(100)); INSERT INTO coa_master VALUES ('1-01','COA Satu')");
$jalankan(file_get_contents(APPPATH . 'modules/activity_log/sql/activity_log.sql'));
require APPPATH . 'helpers/activity_log_helper.php';

$master = [
    'Master_biaya' => 'Master_Biaya',
    'Master_tenaga_ahli' => 'Master_Tenaga_Ahli',
    'Master_subcont_perusahaan' => 'Master_Subcont_Perusahaan',
];
foreach ($master as $kelas => $izin) {
    require APPPATH . 'modules/' . strtolower($kelas) . "/controllers/$kelas.php";
}
require APPPATH . 'modules/master_biaya/models/Master_biaya_model.php';

function buat($kelas)
{
    $objek = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
    foreach (['db' => get_instance()->db, 'gl' => get_instance()->db, 'auth' => get_instance()->auth, 'input' => get_instance()->input] as $nama => $nilai) {
        if (property_exists($objek, $nama)) {
            (new ReflectionProperty($objek, $nama))->setValue($objek, $nilai);
        } elseif (!$objek instanceof CI_Model) {
            $objek->$nama = $nilai;
        }
    }
    return $objek;
}
function kirim($kelas, $method, array $post)
{
    get_instance()->input->post = $post;
    ob_start();
    try { @buat($kelas)->$method(); } finally { $isi = ob_get_clean(); }
    return json_decode($isi, true);
}
function ditolak($kelas, $method, array $post, $izin_diminta)
{
    try { kirim($kelas, $method, $post); } catch (Ditolak $e) { return $e->getMessage() === $izin_diminta; }
    return false;
}

$data = ['id' => '', 'nm_biaya' => 'Hotel & Transport (PP)', 'tipe_biaya' => '1', 'coa' => '1-01'];
$tests = [];
foreach ($master as $kelas => $izin) {
    $tabel = 'kons_' . strtolower($kelas);

    $tests["$kelas: tiap method meminta izin yang benar"] = function () use ($CI, $kelas, $izin, $data, $tabel) {
        $CI->auth->izin = [];
        $peta = ['index' => 'View', 'add' => 'Add', 'edit' => 'Manage', 'get_data_biaya' => 'View', 'del_biaya' => 'Delete'];
        if (method_exists($kelas, 'view')) { $peta['view'] = 'View'; }
        foreach ($peta as $method => $aksi) {
            cek(ditolak($kelas, $method, ['id' => '1'], "$izin.$aksi"), $method);
        }
        cek(ditolak($kelas, 'save_biaya', $data, "$izin.Add"), 'tambah');
        cek(ditolak($kelas, 'save_biaya', ['id' => '1'] + $data, "$izin.Manage"), 'ubah');
        cek((int) $CI->db->count_all($tabel) === 0, 'data berubah');
    };

    $tests["$kelas: input tidak valid ditolak"] = function () use ($CI, $kelas, $izin, $data, $tabel) {
        $CI->auth->izin = ["$izin.Add"];
        $buruk = [];
        foreach (['<script>x</script>', 'a>b', 'Do\'s', 'a"b', 'a\\b', "a\nb", "a\rb", '  ', ['x']] as $nama) {
            $buruk[] = ['nm_biaya' => $nama] + $data;
        }
        $buruk[] = ['coa' => '9-99'] + $data;
        if ($kelas === 'Master_biaya') { $buruk[] = ['tipe_biaya' => '3'] + $data; }
        foreach ($buruk as $post) {
            cek(kirim($kelas, 'save_biaya', $post)['status'] === 0, json_encode($post));
        }
        cek((int) $CI->db->count_all($tabel) === 0, 'data tersimpan');
    };

    $tests["$kelas: data valid tersimpan"] = function () use ($CI, $kelas, $izin, $data, $tabel) {
        $CI->auth->izin = ["$izin.Add"];
        cek(kirim($kelas, 'save_biaya', $data)['status'] === 1, 'gagal simpan');
        $row = $CI->db->get($tabel)->row();
        cek($row->nm_biaya === $data['nm_biaya'] && $row->nm_coa === 'COA Satu', 'isi salah');
    };
}

$tests['sorting kolom Tipe Biaya tidak error'] = function () use ($CI) {
    foreach (['asc', 'desc'] as $arah) {
        $hasil = kirim('Master_biaya_model', 'get_data_biaya', ['draw' => 1, 'start' => 0, 'length' => 10, 'order' => [['column' => 2, 'dir' => $arah]]]);
        cek(count($hasil['data']) === 1, "$arah: " . $CI->db->error()['message']);
    }
};

$gagal = 0;
foreach ($tests as $nama => $test) {
    try { $test(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: {$e->getMessage()} @{$e->getLine()}\n"; }
}
exit($gagal ? 1 : 0);
