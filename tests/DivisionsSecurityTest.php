<?php
// Uji perbaikan keamanan modul Divisions lewat controller, model, dan view asli.
// Struktur tabel HR disalin dari database lokal tanpa data ke database sementara, lalu dihapus.
// Jalankan: php tests/DivisionsSecurityTest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
define('MODUL', APPPATH . 'modules/divisions/');
error_reporting(E_ERROR | E_PARSE);

class Ditolak extends RuntimeException {}
class TidakAda extends RuntimeException {}
function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function show_404() { throw new TidakAda('404'); }
function history($teks) {}
function base_url($uri = '') { return 'http://localhost/' . $uri; }
function site_url($uri = '') { return 'http://localhost/' . $uri; }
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
$uji = 'uji_divisions_' . getmypid();
$admin = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password']);
register_shutdown_function(function () use ($admin, $uji) { $admin->query("DROP DATABASE IF EXISTS `$uji`"); });
$admin->query("CREATE DATABASE `$uji`");
foreach (['companies', 'divisions'] as $t) {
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
require MODUL . 'models/Divisions_model.php';
require MODUL . 'controllers/Divisions.php';
$CI->master_model = new Master_model();
$CI->divisions_model = new divisions_model();

$jahat = '"><script>alert(1)</script>';
$isi = function ($tabel, array $data) use ($hr) { cek($hr->insert($tabel, $data), "$tabel: " . json_encode($hr->error())); };
$isi('companies', ['id' => 'C1', 'name' => "PT Satu$jahat"]);
$isi('companies', ['id' => 'C2', 'name' => 'PT Dua']);
$isi('divisions', ['id' => 'DIV001', 'name' => "Keuangan$jahat", 'company_id' => 'C1']);
$isi('divisions', ['id' => 'DIV002', 'name' => 'Pemasaran', 'company_id' => 'C2']);

$jalankan = function ($method, array $arg = [], array $post = []) use ($CI) {
    $CI->auth->izin = ['Master_Department.View'];
    $CI->input->post = $post;
    $objek = new Divisions();
    ob_start();
    try { $objek->$method(...$arg); return ob_get_contents(); } finally { ob_end_clean(); }
};

$tests = [];
$tests['tanpa izin modul ditolak sebelum model dimuat'] = function () use ($CI) {
    $CI->auth->izin = [];
    $CI->load->model = [];
    try { new Divisions(); cek(false, 'tanpa izin lolos'); } catch (Ditolak $e) { cek($e->getMessage() === 'Master_Department.View', 'izin'); }
    cek($CI->load->model === [], 'model sudah dimuat');
};
$tests['hanya halaman baca yang bisa dibuka lewat URL'] = function () {
    $publik = [];
    foreach ((new ReflectionClass('Divisions'))->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
        if ($m->name[0] !== '_') { $publik[] = $m->name; }
    }
    sort($publik);
    cek($publik === ['get_data_divisions', 'index', 'view'], implode(',', $publik));
};
$tests['detail menampilkan divisi yang diminta'] = function () use ($jalankan) {
    $html = $jalankan('view', ['DIV002']);
    cek(strpos($html, 'value="DIV002"') !== false && strpos($html, 'value="Pemasaran"') !== false, 'data tidak tampil');
    cek(preg_match('/value="C2" selected="selected">PT Dua</', $html) === 1, 'perusahaan tidak terpilih');
};
$tests['detail dengan ID kosong atau salah menghasilkan 404'] = function () use ($jalankan) {
    foreach (['ID kosong' => [], 'ID nol' => ['0'], 'tidak ada' => ['DIV999']] as $nama => $arg) {
        try { $jalankan('view', $arg); cek(false, "$nama lolos"); } catch (TidakAda $e) {}
    }
};
$tests['pencarian cukup cocok dengan salah satu kolom'] = function () use ($jalankan) {
    $peta = ['' => ['DIV001', 'DIV002'], 'DIV002' => ['DIV002'], 'keuangan' => ['DIV001'], 'PT Dua' => ['DIV002'], 'tidakada' => []];
    foreach ($peta as $cari => $harap) {
        $hasil = json_decode($jalankan('get_data_divisions', [], ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => $cari]]), true);
        $id = array_column($hasil['data'], 'id');
        sort($id);
        cek($id === $harap && $hasil['recordsFiltered'] === count($harap), "cari '$cari'");
    }
};
$tests['detail menampilkan data sebagai teks'] = function () use ($jalankan, $jahat) {
    $html = $jalankan('view', ['DIV001']);
    cek(strpos($html, '<script>alert') === false, 'script lolos');
    foreach (['Keuangan', 'PT Satu'] as $awal) {
        cek(strpos($html, $awal . htmlspecialchars($jahat, ENT_QUOTES)) !== false, "data '$awal' tidak tampil");
    }
};
$tests['kolom daftar dirender sebagai teks'] = function () {
    cek(preg_match('/targets: \[0, 1, 2\],\s+render: \$\.fn\.dataTable\.render\.text\(\)/', file_get_contents(MODUL . 'views/index.php')) === 1, 'render teks');
};

$gagal = 0;
foreach ($tests as $nama => $test) {
    try { $test(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: " . get_class($e) . " {$e->getMessage()} @{$e->getLine()}\n"; }
}
echo count($tests) - $gagal . ' dari ' . count($tests) . " lolos\n";
exit($gagal ? 1 : 0);
