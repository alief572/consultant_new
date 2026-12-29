<?php
// Uji perbaikan keamanan modul Employees lewat controller, model, dan view asli.
// Struktur tabel HR disalin dari database lokal tanpa data ke database sementara, lalu dihapus.
// Jalankan: php tests/EmployeesSecurityTest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
define('MODUL', APPPATH . 'modules/employees/');
error_reporting(E_ERROR | E_PARSE);

class Ditolak extends RuntimeException {}
class TidakAda extends RuntimeException {}
function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function show_404() { throw new TidakAda('404'); }
function history($teks) {}
function has_permission($izin) { return true; }
function base_url($uri = '') { return 'http://localhost/' . $uri; }
function site_url($uri = '') { return 'http://localhost/' . $uri; }
function Dekripsi($teks) { return $teks; }
function html_escape($teks) { return is_array($teks) ? array_map('html_escape', $teks) : (empty($teks) ? $teks : htmlspecialchars($teks, ENT_QUOTES, 'UTF-8')); }
function &get_instance() { return $GLOBALS['CI']; }
function cek($kondisi, $pesan) { if (!$kondisi) { throw new RuntimeException($pesan); } }

#[\AllowDynamicProperties]
class Wadah {}
class FakeAuth
{
    public $izin = [];
    public function restrict($izin) { if (!in_array($izin, $this->izin, true)) { throw new Ditolak($izin); } }
}
class FakeInput
{
    public $post = [];
    public function post($key = null) { return $key === null ? $this->post : ($this->post[$key] ?? null); }
}
class FakeLoad
{
    public $hr;
    public $model = [];
    public function database() { return $this->hr; }
    public function model($nama) { $this->model[] = $nama; }
}
class FakeTemplate
{
    public function render($view, $data = []) { extract($data); include MODUL . "views/$view.php"; }
}
// Koneksi utama membaca tabel HR dengan awalan hr_sentral; di sini diarahkan ke database sementara.
class DbUtama
{
    private $db;
    public function __construct($db) { $this->db = $db; }
    public function __call($nama, $arg)
    {
        if (is_string($arg[0] ?? null)) { $arg[0] = preg_replace('/^hr_sentral\./', '', $arg[0]); }
        return $this->db->$nama(...$arg);
    }
}
#[\AllowDynamicProperties]
class CI_Model { public function __construct() {} public function __get($key) { return get_instance()->$key; } }
class BF_Model extends CI_Model {}
#[\AllowDynamicProperties]
class Admin_Controller { public function __construct() {} public function __get($key) { return get_instance()->$key; } }

require APPPATH . 'config/development/database.php';
$cfg = $db['dbhr'];
cek($cfg['hostname'] === 'localhost', 'Test hanya boleh dijalankan ke database lokal');
$uji = 'uji_employees_' . getmypid();
$admin = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password']);
register_shutdown_function(function () use ($admin, $uji) { $admin->query("DROP DATABASE IF EXISTS `$uji`"); });
$admin->query("CREATE DATABASE `$uji`");
foreach (['employees', 'companies', 'divisions', 'divisions_head', 'departments', 'titles', 'positions', 'marital_status',
    'fingerprint_data', 'contracts', 'family', 'family_category', 'educational', 'education_level'] as $t) {
    $admin->query("CREATE TABLE `$uji`.`$t` LIKE `{$cfg['database']}`.`$t`");
}

require BASEPATH . 'database/DB.php';
require BASEPATH . 'helpers/form_helper.php';
$hr = DB(['database' => $uji, 'db_debug' => false, 'stricton' => false] + $cfg, true);
$hr->query("SET SESSION sql_mode=''");
$CI = new Wadah();
$CI->db = new DbUtama($hr);
$CI->load = new FakeLoad();
$CI->load->hr = $hr;
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
$CI->template = new FakeTemplate();

require MODUL . 'models/Master_model.php';
require MODUL . 'models/Employees_model.php';
require MODUL . 'controllers/Employees.php';
$CI->master_model = new Master_model();
$CI->employees_model = new Employees_model();

$jahat = '"><script>alert(1)</script>';
$isi = function ($tabel, array $data) use ($hr) { cek($hr->insert($tabel, $data), "$tabel: " . json_encode($hr->error())); };
$karyawan = ['nik' => '1', 'hometown' => 'Kota', 'nationality' => 'WNI', 'division_id' => 'DIV1', 'division_head' => 'DH1'];
$isi('employees', ['id' => 'UJI1', 'name' => $jahat, 'company_id' => 'COM003', 'flag_active' => 'Y'] + $karyawan);
$isi('employees', ['id' => 'UJI2', 'name' => 'Lain', 'company_id' => 'COM005', 'flag_active' => 'Y'] + $karyawan);
$isi('employees', ['id' => 'UJI3', 'name' => 'Nonaktif', 'company_id' => 'COM003', 'flag_active' => 'N'] + $karyawan);
$isi('companies', ['id' => 'COM003', 'name' => "PT$jahat"]);
$isi('divisions', ['id' => 'DIV1', 'name' => "DIV$jahat"]);
$isi('divisions_head', ['id' => 'DH1', 'name' => "KEPALA$jahat"]);
$isi('family_category', ['kode' => 'K1', 'category' => "ANAK$jahat"]);
$isi('family', ['id' => 'F1', 'employee_id' => 'UJI1', 'name' => 'Keluarga Uji', 'category' => 'K1']);
$isi('family', ['id' => 'F2', 'employee_id' => 'UJI2', 'name' => 'Keluarga Lain', 'category' => 'K1']);

$jalankan = function ($method, array $arg = [], array $post = []) use ($CI) {
    $CI->auth->izin = ['Master_Employee.View'];
    $CI->input->post = $post;
    $objek = new Employees();
    ob_start();
    try { $objek->$method(...$arg); return ob_get_contents(); } finally { ob_end_clean(); }
};
$daftar = function ($cari) use ($jalankan) {
    $hasil = json_decode($jalankan('get_data_employees', [], ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => $cari]]), true);
    return [array_column($hasil['data'], 'id'), $hasil['recordsTotal'], $hasil['recordsFiltered'], $hasil['data']];
};

$tests = [];
$tests['tanpa izin modul ditolak sebelum model dimuat'] = function () use ($CI) {
    $CI->auth->izin = [];
    $CI->load->model = [];
    try { new Employees(); cek(false, 'tanpa izin lolos'); } catch (Ditolak $e) { cek($e->getMessage() === 'Master_Employee.View', 'izin'); }
    cek($CI->load->model === [], 'model sudah dimuat');
};
$tests['hanya halaman baca yang bisa dibuka lewat URL'] = function () {
    $publik = [];
    foreach ((new ReflectionClass('Employees'))->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
        if ($m->name[0] !== '_') { $publik[] = $m->name; }
    }
    sort($publik);
    cek($publik === ['get_data_employees', 'index', 'view'], implode(',', $publik));
};
$tests['detail karyawan aktif COM003 tampil beserta keluarganya'] = function () use ($jalankan) {
    $html = $jalankan('view', ['UJI1']);
    cek(strpos($html, 'value="UJI1"') !== false && strpos($html, 'Keluarga Uji') !== false, 'data tidak tampil');
    cek(strpos($html, 'Keluarga Lain') === false, 'keluarga karyawan lain tampil');
};
$tests['detail di luar daftar menghasilkan 404'] = function () use ($jalankan) {
    foreach (['perusahaan lain' => ['UJI2'], 'nonaktif' => ['UJI3'], 'tidak ada' => ['UJI9'], 'ID kosong' => [], 'ID nol' => ['0']] as $nama => $arg) {
        try { $jalankan('view', $arg); cek(false, "$nama lolos"); } catch (TidakAda $e) {}
    }
};
$tests['daftar hanya berisi karyawan aktif COM003'] = function () use ($daftar) {
    foreach (['', 'UJI', 'Kota'] as $cari) {
        cek(array_slice($daftar($cari), 0, 3) === [['UJI1'], 1, 1], "cari '$cari'");
    }
    cek($daftar('Lain')[0] === [], 'pencarian menembus filter');
};
$tests['detail menampilkan data sebagai teks'] = function () use ($jalankan, $jahat) {
    $html = $jalankan('view', ['UJI1']);
    cek(strpos($html, '<script>alert') === false, 'script lolos');
    foreach (['', 'PT', 'DIV', 'KEPALA', 'ANAK'] as $awal) {
        cek(strpos($html, $awal . htmlspecialchars($jahat, ENT_QUOTES)) !== false, "data '$awal' tidak tampil");
    }
};
$tests['kolom daftar dirender sebagai teks'] = function () {
    $sumber = file_get_contents(MODUL . 'views/index.php');
    cek(preg_match('/targets: \[([\d, ]+)\],\s+render: \$\.fn\.dataTable\.render\.text\(\)/', $sumber, $m) === 1, 'render teks');
    cek(array_map('intval', explode(',', $m[1])) === range(1, 10), 'kolom');
};

$gagal = 0;
foreach ($tests as $nama => $test) {
    try { $test(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: " . get_class($e) . " {$e->getMessage()} @{$e->getLine()}\n"; }
}
echo count($tests) - $gagal . ' dari ' . count($tests) . " lolos\n";
exit($gagal ? 1 : 0);
