<?php
// Uji wajib ganti password, masa berlaku 3 bulan, dan aturan isi password lewat controller asli.
// Struktur tabel disalin dari database lokal tanpa data ke database sementara, lalu dihapus.
// Jalankan: php tests/PasswordExpiryTest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
error_reporting(E_ERROR | E_PARSE);
date_default_timezone_set('Asia/Bangkok');

function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function config_item($item) { return 'UTF-8'; }
function lang($kunci) { return $kunci; }
function site_url($uri = '') { return 'http://localhost/' . $uri; }
function base_url($uri = '') { return 'http://localhost/' . $uri; }
function form_open($uri = '') { return '<form method="post" action="' . site_url($uri) . '">'; }
function form_close() { return '</form>'; }
function tgl_indo($tanggal) { return "[$tanggal]"; }
function validation_errors() { return implode(' ', get_instance()->form_validation->error_array()); }
function redirect($uri = '') { throw new DomainException($uri); }
function html_escape($teks) { return empty($teks) ? $teks : htmlspecialchars($teks, ENT_QUOTES, 'UTF-8'); }
function &get_instance() { return $GLOBALS['CI']; }
function cek($kondisi, $pesan) { if (!$kondisi) { throw new RuntimeException($pesan); } }

#[\AllowDynamicProperties]
class Wadah {}
class FakeAuth
{
    public $login = true;
    public function user_id() { return 7; }
    public function is_login() { return $this->login; }
    public function restrict($izin) {}
    public function userdata() { return get_instance()->db->get_where('users', ['id_user' => 7])->row(); }
}
class FakeInput
{
    public $method = 'post';
    public function post($key = null) { return $key === null ? $_POST : ($_POST[$key] ?? null); }
    public function method() { return $this->method; }
    public function ip_address() { return '127.0.0.1'; }
    public function is_ajax_request() { return false; }
}
class FakeSession
{
    public $data = [];
    public function userdata($k) { return $this->data[$k] ?? null; }
    public function set_userdata($k, $v) { $this->data[$k] = $v; }
    public function set_flashdata($k, $v) {}
}
class FakeTemplate
{
    public $view = null;
    public $data = [];
    public $pesan = [];
    public function render($view, $data = []) { $this->view = $view; $this->data = $data; }
    public function set_message($pesan, $jenis = 'info') { $this->pesan[] = $pesan; }
    public function __call($nama, $arg) { return $this; }
}
class FakeLang
{
    public function load($berkas) {}
    public function line($kunci) { return $kunci; }
}
#[\AllowDynamicProperties]
class CI_Model { public function __get($key) { return get_instance()->$key; } }
class BF_Model extends CI_Model
{
    public function find($id) { return get_instance()->db->get_where('users', ['id_user' => $id])->row() ?: false; }
    public function update($id, $data) { return get_instance()->db->update('users', $data, ['id_user' => $id]); }
    public function insert($data) { return get_instance()->db->insert('users', $data) ? get_instance()->db->insert_id() : false; }
}
#[\AllowDynamicProperties]
class Front_Controller {}
#[\AllowDynamicProperties]
class Base_Controller
{
    protected $autoload = [];
    public function __construct() { foreach (get_object_vars(get_instance()) as $nama => $nilai) { $this->$nama = $nilai; } }
}

require APPPATH . 'config/development/database.php';
$cfg = $db['default'];
cek($cfg['hostname'] === 'localhost', 'Test hanya boleh dijalankan ke database lokal');
require APPPATH . 'config/constants.php';
$uji = 'uji_password_' . getmypid();
$admin = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password']);
register_shutdown_function(function () use ($admin, $uji) { $admin->query("DROP DATABASE IF EXISTS `$uji`"); });
$admin->query("CREATE DATABASE `$uji`");
foreach (['users', 'activity_logs'] as $t) { $admin->query("CREATE TABLE `$uji`.`$t` LIKE `{$cfg['database']}`.`$t`"); }

require BASEPATH . 'database/DB.php';
$CI = new Wadah();
$CI->db = DB(['database' => $uji, 'db_debug' => false] + $cfg, true);
$CI->db->query("SET SESSION sql_mode=''");
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
$CI->session = new FakeSession();
$CI->template = new FakeTemplate();
$CI->lang = new FakeLang();
$CI->load = new FakeTemplate();
$CI->identitas_model = new FakeTemplate();
$CI->groups_model = new class { public function find_by($where) { return false; } };

require APPPATH . 'helpers/activity_log_helper.php';
require BASEPATH . 'libraries/Form_validation.php';
require APPPATH . 'libraries/MY_Form_validation.php';
require APPPATH . 'modules/users/models/Users_model.php';
require APPPATH . 'core/Admin_Controller.php';
require APPPATH . 'modules/users/controllers/Users.php';
require APPPATH . 'modules/users/controllers/Setting.php';
$CI->users_model = (new ReflectionClass('Users_model'))->newInstanceWithoutConstructor();

class HalamanBiasa extends Admin_Controller {}

const LAMA = 'Lama#2026';
const BARU = 'Baru#2027';
$CI->db->insert('users', ['id_user' => 7, 'username' => 'uji', 'email' => 'uji@contoh.test', 'password' => password_hash(LAMA, PASSWORD_BCRYPT), 'st_aktif' => 1, 'deleted' => 0]);

$validasi = function () use ($CI) {
    $v = (new ReflectionClass('MY_Form_validation'))->newInstanceWithoutConstructor();
    $v->CI = $CI;
    return $CI->form_validation = $v;
};
$jalankan = function ($kelas, $method, array $post = [], array $arg = []) use ($CI, $validasi) {
    $validasi();
    $objek = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
    foreach (get_object_vars($CI) as $nama => $nilai) { $objek->$nama = $nilai; }
    $_POST = $post;
    $CI->input->method = $post ? 'post' : 'get';
    $CI->template->view = null;
    $CI->template->data = $CI->template->pesan = [];
    try {
        return (new ReflectionMethod($kelas, $method))->invoke($objek, ...$arg);
    } catch (DomainException $e) {
        return 'redirect ' . $e->getMessage();
    }
};
$atur = function (array $data = []) use ($CI) {
    $CI->auth->login = true;
    $CI->session->data = [];
    $CI->db->update('users', $data + ['password' => password_hash(LAMA, PASSWORD_BCRYPT), 'password_changed_at' => null, 'ga_secret' => null], ['id_user' => 7]);
};
$akun = function ($id = 7) use ($CI) { return $CI->db->get_where('users', ['id_user' => $id])->row(); };
$isian = function ($lama, $baru, $ulang = null) { return ['lama' => $lama, 'baru' => $baru, 'ulang' => $ulang ?? $baru]; };
// Tanggal yang batas 3 bulannya jatuh tepat $selisih hari dari hari ini.
$berakhir = function ($selisih) {
    for ($mundur = 80; $mundur < 100; $mundur++) {
        $mulai = strtotime("-$mundur days");
        if (date('Y-m-d', strtotime('+3 months', $mulai)) === date('Y-m-d', strtotime("$selisih days"))) { return date('Y-m-d 23:59:59', $mulai); }
    }
    return null;
};
$halaman = function () use ($validasi) {
    $validasi();
    try { new HalamanBiasa(); return 'tampil'; } catch (DomainException $e) { return 'redirect ' . $e->getMessage(); }
};

$tests = [];
$tests['aturan isi password'] = function () use ($validasi) {
    $v = $validasi();
    foreach (['Abcde1!', 'abcdef1!', 'ABCDEF1!', 'Abcdefg!', 'Abcdefg1', 'Abcdef 1', 'Abcdefé1', '', 'Aa1!' . str_repeat('x', 69), "Abcdef1\xff"] as $p) {
        cek($v->password_kuat($p) === false, 'diterima: ' . $p);
    }
    foreach (['Abcdef1!', 'Abc def1_', 'Aa1!' . str_repeat('x', 68)] as $p) { cek($v->password_kuat($p) === true, 'ditolak: ' . $p); }
};
$tests['masa berlaku dihitung per tanggal'] = function () use ($CI, $berakhir) {
    $lewat = function ($t) use ($CI) { return $CI->users_model->password_kedaluwarsa((object) ['password_changed_at' => $t]); };
    cek($lewat(null), 'kosong dianggap berlaku');
    cek(!$lewat(date('Y-m-d H:i:s')), 'baru diganti dianggap lewat');
    cek(!$lewat(date('Y-m-d 00:00:00', strtotime('-85 days'))), '85 hari dianggap lewat');
    cek($lewat(date('Y-m-d 23:59:59', strtotime('-95 days'))), '95 hari dianggap berlaku');
    // Di akhir bulan tertentu tidak ada tanggal mulai yang jatuh tepat di batasnya.
    if ($hariIni = $berakhir(0)) { cek(!$lewat($hariIni), 'hari terakhir dianggap lewat'); }
    if ($kemarin = $berakhir(-1)) { cek($lewat($kemarin), 'sehari setelah batas dianggap berlaku'); }
};
$tests['semua halaman mengarahkan user yang wajib ganti'] = function () use ($CI, $atur, $halaman) {
    $atur();
    cek($halaman() === 'redirect users/ganti_password', 'tanggal kosong lolos');
    $atur(['password_changed_at' => '2020-01-01 00:00:00']);
    cek($halaman() === 'redirect users/ganti_password', 'password lama lolos');
    $atur(['password_changed_at' => date('Y-m-d H:i:s')]);
    cek($halaman() === 'tampil', 'password berlaku ditahan');
    $atur(['ga_secret' => 'RAHASIA']);
    cek($halaman() === 'redirect users/verify_2fa', 'OTP harus didahulukan');
};
$tests['halaman ganti password butuh login, OTP, dan masa berlaku yang habis'] = function () use ($CI, $atur, $jalankan, $isian, $akun) {
    $atur();
    $CI->auth->login = false;
    cek($jalankan('Users', 'ganti_password', $isian(LAMA, BARU)) === 'redirect login', 'tanpa login');
    $atur(['ga_secret' => 'RAHASIA']);
    cek($jalankan('Users', 'ganti_password', $isian(LAMA, BARU)) === 'redirect users/verify_2fa', 'tanpa OTP');
    cek(password_verify(LAMA, $akun()->password), 'password berubah tanpa OTP');
    $CI->session->data['2fa_verified'] = true;
    $jalankan('Users', 'ganti_password');
    cek($CI->template->view === 'ganti_password', 'form tidak tampil setelah OTP');
    $atur(['password_changed_at' => date('Y-m-d H:i:s')]);
    cek($jalankan('Users', 'ganti_password', $isian(LAMA, BARU)) === 'redirect dashboard', 'password masih berlaku');
    cek(password_verify(LAMA, $akun()->password), 'password berlaku ikut berubah');
};
$tests['isian salah tidak mengubah password'] = function () use ($CI, $atur, $jalankan, $isian, $akun) {
    $atur();
    $sebelum = $CI->db->count_all('activity_logs');
    $kasus = [
        [$isian('salah', BARU), ['lama']],
        [$isian(LAMA, LAMA), ['baru']],
        [$isian(LAMA, BARU, 'Beda#2027'), ['ulang']],
        [$isian(LAMA, 'lemah'), ['baru']],
        [$isian(LAMA, ''), ['baru']],
        [$isian(LAMA, [BARU]), ['baru']],
        [['lama' => LAMA], ['baru']],
        [$isian('salah', 'lemah', 'lain'), ['lama', 'baru', 'ulang']],
    ];
    foreach ($kasus as $i => [$post, $harap]) {
        $jalankan('Users', 'ganti_password', $post);
        cek($CI->template->view === 'ganti_password', "kasus $i tidak kembali ke form");
        cek(array_keys($CI->template->data['salah']) === $harap, "kasus $i: " . json_encode($CI->template->data['salah']));
        cek(password_verify(LAMA, $akun()->password) && !$akun()->password_changed_at, "kasus $i mengubah password");
    }
    cek($CI->db->count_all('activity_logs') == $sebelum, 'log tercatat');
};
$tests['ganti password sah tersimpan, tercatat, dan membuka halaman'] = function () use ($CI, $atur, $jalankan, $isian, $akun, $halaman) {
    $atur();
    $sebelum = $CI->db->count_all('activity_logs');
    cek($jalankan('Users', 'ganti_password', $isian(LAMA, BARU)) === 'redirect dashboard', json_encode($CI->template->data));
    cek(password_verify(BARU, $akun()->password), 'password belum berubah');
    cek(substr($akun()->password_changed_at, 0, 10) === date('Y-m-d'), 'tanggal belum terisi');
    cek($CI->db->count_all('activity_logs') == $sebelum + 1, 'jumlah log');
    $log = json_encode($CI->db->order_by('id', 'DESC')->limit(1)->get('activity_logs')->row_array());
    cek(strpos($log, 'diganti') !== false, 'keterangan log');
    foreach ([LAMA, BARU, '$2y$'] as $rahasia) { cek(strpos($log, $rahasia) === false, 'password masuk log'); }
    cek($halaman() === 'tampil', 'halaman masih ditahan');
};
$tests['password batal tersimpan bila log gagal'] = function () use ($CI, $atur, $jalankan, $isian, $akun) {
    $atur();
    $CI->db->query('RENAME TABLE activity_logs TO activity_logs_x');
    try { $jalankan('Users', 'ganti_password', $isian(LAMA, BARU)); } finally { $CI->db->query('RENAME TABLE activity_logs_x TO activity_logs'); }
    cek(isset($CI->template->data['salah']['simpan']), 'pesan gagal tidak tampil');
    cek(password_verify(LAMA, $akun()->password) && !$akun()->password_changed_at, 'password tersimpan tanpa log');
};
$tests['tampilan form menjelaskan alasan dan tidak memuat password'] = function () use ($akun, $atur) {
    $tampil = function ($user, $salah) { ob_start(); include APPPATH . 'modules/users/views/ganti_password.php'; return ob_get_clean(); };
    $atur();
    cek(strpos($tampil($akun(), []), 'Aturan password sudah diperbarui') !== false, 'alasan pertama kali');
    $atur(['password_changed_at' => '2026-09-28 10:00:00']);
    $isi = $tampil($akun(), ['lama' => '<script>x</script>']);
    cek(strpos($isi, '[2026-09-28]') !== false, 'tanggal terakhir');
    cek(strpos($isi, '<script>x') === false && substr_count($isi, 'aria-invalid="true"') === 1, 'pesan salah');
    cek(strpos($isi, '$2y$') === false, 'hash tampil');
};
$tests['form Users memakai aturan yang sama'] = function () use ($CI, $atur, $jalankan, $akun) {
    $data = ['username' => 'uji', 'email' => 'uji@contoh.test', 'nm_lengkap' => 'Uji', 'alamat' => 'A', 'kota' => 'B', 'hp' => '0', 'st_aktif' => '1'];
    $tanggal = '2026-12-01 08:00:00';
    $atur(['password_changed_at' => $tanggal]);
    foreach (['lemah' => 'belum memenuhi', '0' => 'belum memenuhi', LAMA => 'harus berbeda'] as $p => $alasan) {
        $p = (string) $p;
        cek($jalankan('Setting', 'save_user', $data + ['password' => $p, 're-password' => $p], ['update', 7]) === false, "diterima: $p");
        cek(strpos(implode(' ', $CI->template->pesan), $alasan) !== false, "alasan $p: " . json_encode($CI->template->pesan));
        cek(password_verify(LAMA, $akun()->password) && $akun()->password_changed_at === $tanggal, "berubah: $p");
    }
    cek($jalankan('Setting', 'save_user', $data + ['password' => '', 're-password' => ''], ['update', 7]) === true, 'edit tanpa password: ' . json_encode($CI->template->pesan));
    cek(password_verify(LAMA, $akun()->password) && $akun()->password_changed_at === $tanggal, 'masa berlaku berubah tanpa password');
    cek($jalankan('Setting', 'save_user', $data + ['password' => BARU, 're-password' => BARU], ['update', 7]) === true, 'ganti oleh admin: ' . json_encode($CI->template->pesan));
    cek(password_verify(BARU, $akun()->password) && substr($akun()->password_changed_at, 0, 10) === date('Y-m-d'), 'password admin tidak berlaku');

    $baru = ['username' => 'uji2', 'email' => 'uji2@contoh.test'] + $data;
    cek($jalankan('Setting', 'save_user', $baru + ['password' => 'lemah', 're-password' => 'lemah'], ['insert']) === false, 'user baru dengan password lemah');
    cek($jalankan('Setting', 'save_user', $baru + ['password' => BARU, 're-password' => BARU], ['insert']) === true, 'user baru: ' . json_encode($CI->template->pesan));
    $user = $CI->db->get_where('users', ['username' => 'uji2'])->row();
    cek(!$CI->users_model->password_kedaluwarsa($user), 'user baru langsung wajib ganti');
};

$gagal = 0;
foreach ($tests as $nama => $test) {
    try { $test(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: " . get_class($e) . " {$e->getMessage()} @{$e->getFile()}:{$e->getLine()}\n"; }
}
echo count($tests) - $gagal . ' dari ' . count($tests) . " lolos\n";
exit($gagal ? 1 : 0);
