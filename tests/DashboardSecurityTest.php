<?php
// Uji perbaikan keamanan dashboard dan 2FA lewat controller asli.
// Struktur tabel disalin dari database lokal tanpa data ke database sementara, lalu dihapus.
// Jalankan: php tests/DashboardSecurityTest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
error_reporting(E_ERROR | E_PARSE);

function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function lang($kunci) { return $kunci; }
function base_url($uri = '') { return 'http://localhost/' . $uri; }
function redirect($uri = '') { throw new DomainException($uri); }
function html_escape($teks) { return empty($teks) ? $teks : htmlspecialchars($teks, ENT_QUOTES, 'UTF-8'); }
function &get_instance() { return $GLOBALS['CI']; }
function cek($kondisi, $pesan) { if (!$kondisi) { throw new RuntimeException($pesan); } }

#[\AllowDynamicProperties]
class Wadah {}
class Ditolak extends RuntimeException {}
class FakeAuth
{
    public $izin = [];
    public $login = true;
    public function user_id() { return 7; }
    public function is_login() { return $this->login; }
    public function restrict($izin) { if (!in_array($izin, $this->izin, true)) { throw new Ditolak($izin); } }
}
class FakeInput
{
    public $post = [];
    public $method = 'post';
    public function post($key = null) { return $key === null ? $this->post : ($this->post[$key] ?? null); }
    public function method() { return $this->method; }
    public function ip_address() { return '127.0.0.1'; }
}
class FakeSession
{
    public $data = [];
    public function set_userdata($k, $v) { $this->data[$k] = $v; }
    public function set_flashdata($k, $v) {}
}
class FakeTemplate
{
    public $view = null;
    public function render($view, $data = []) { $this->view = $view; }
    public function __call($nama, $arg) { return $this; }
}
#[\AllowDynamicProperties]
class CI_Model { public function __get($key) { return get_instance()->$key; } }
class BF_Model extends CI_Model
{
    public function find($id) { return get_instance()->db->get_where('users', ['id_user' => $id])->row() ?: false; }
}
#[\AllowDynamicProperties]
class Admin_Controller {}
#[\AllowDynamicProperties]
class Front_Controller {}

require APPPATH . 'config/development/database.php';
$cfg = $db['default'];
cek($cfg['hostname'] === 'localhost', 'Test hanya boleh dijalankan ke database lokal');
$uji = 'uji_dashboard_' . getmypid();
$admin = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password']);
register_shutdown_function(function () use ($admin, $uji) { $admin->query("DROP DATABASE IF EXISTS `$uji`"); });
$admin->query("CREATE DATABASE `$uji`");
foreach (['users', 'activity_logs', 'tr_purchase_order', 'new_supplier', 'dt_trans_po', 'tr_checked_incoming_detail', 'warehouse_adjustment',
    'warehouse_adjustment_detail', 'tr_invoice_po', 'tr_top_po', 'tr_incoming_check', 'tr_incoming_check_detail', 'new_inventory_4', 'accessories'] as $t) {
    $admin->query("CREATE TABLE `$uji`.`$t` LIKE `{$cfg['database']}`.`$t`");
}

require BASEPATH . 'database/DB.php';
$CI = new Wadah();
$CI->db = DB(['database' => $uji, 'db_debug' => false] + $cfg, true);
$CI->db->query("SET SESSION sql_mode=''");
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
$CI->session = new FakeSession();
$CI->template = new FakeTemplate();
$CI->identitas_model = new FakeTemplate();

require APPPATH . 'helpers/activity_log_helper.php';
require APPPATH . 'libraries/PHPGangsta_GoogleAuthenticator.php';
require APPPATH . 'modules/users/models/Users_model.php';
require APPPATH . 'modules/users/libraries/Auth.php';
require APPPATH . 'modules/users/controllers/Users.php';
require APPPATH . 'modules/users/controllers/Setting.php';
require APPPATH . 'modules/dashboard/controllers/Dashboard.php';
require APPPATH . 'modules/dashboard_ppic/controllers/Dashboard_ppic.php';
$CI->users_model = (new ReflectionClass('Users_model'))->newInstanceWithoutConstructor();

$jalankan = function ($kelas, $method, array $post = [], array $arg = []) use ($CI) {
    $objek = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
    foreach (get_object_vars($CI) as $nama => $nilai) { $objek->$nama = $nilai; }
    $CI->input->post = $post;
    $CI->template->view = null;
    ob_start();
    try {
        $objek->$method(...$arg);
        return ob_get_contents();
    } catch (DomainException $e) {
        return 'redirect ' . $e->getMessage();
    } finally {
        ob_end_clean();
    }
};
$tampilkan = function ($berkas, array $data) use ($CI) {
    return (function () use ($berkas, $data) {
        extract($data);
        ob_start();
        try { include APPPATH . "modules/dashboard/views/$berkas.php"; return ob_get_contents(); } finally { ob_end_clean(); }
    })->call($CI);
};
$ga = new PHPGangsta_GoogleAuthenticator();
$kunci = $ga->createSecret();
$CI->db->insert('users', ['id_user' => 7, 'username' => 'uji', 'password' => password_hash('SandiUji', PASSWORD_BCRYPT), 'st_aktif' => 1, 'deleted' => 0]);
$atur = function ($data) use ($CI) { $CI->db->update('users', $data, ['id_user' => 7]); };
$rahasia = function () use ($CI) { return $CI->db->get_where('users', ['id_user' => 7])->row()->ga_secret; };
$jahat = '"><script>alert(1)</script>';

$tests = [];
$tests['method pengubah 2FA tidak bisa dibuka lewat URL'] = function () {
    foreach (['setup_2fa', 'reset_2fa'] as $m) { cek(!(new ReflectionMethod('Users', $m))->isPublic(), $m); }
};
$tests['reset 2FA butuh password dan OTP yang benar'] = function () use ($CI, $jalankan, $atur, $rahasia, $ga, $kunci) {
    $atur(['ga_secret' => $kunci]);
    $otp = $ga->getCode($kunci);
    $salah = substr($otp, 0, 5) . (($otp[5] + 1) % 10);
    while ($ga->verifyCode($kunci, $salah, 3)) { $salah = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT); }
    foreach ([['password' => 'salah', 'otp' => $otp], ['password' => 'SandiUji', 'otp' => $salah], ['password' => 'SandiUji'], ['username' => 'uji'], ['password' => ['x'], 'otp' => ['x']]] as $post) {
        cek($jalankan('Users', 'confirm_reset_2fa', $post) === 'redirect users/confirm_reset_2fa', json_encode($post));
        cek($rahasia() === $kunci, 'kunci berubah: ' . json_encode($post));
    }
    $jalankan('Users', 'confirm_reset_2fa');
    cek($rahasia() === $kunci && $CI->template->view === 'confirm_reset_2fa', 'GET mengubah kunci');
    cek($jalankan('Users', 'confirm_reset_2fa', ['password' => 'SandiUji', 'otp' => $otp]) === 'redirect dashboard', 'reset sah');
    cek($rahasia() === null, 'kunci belum terhapus');
};
$tests['aktivasi 2FA butuh password dan ditolak bila sudah aktif'] = function () use ($CI, $jalankan, $atur, $rahasia) {
    $atur(['ga_secret' => null]);
    $jalankan('Users', 'confirm_setup_2fa', ['password' => 'salah']);
    cek($rahasia() === null, 'aktif dengan password salah');
    $jalankan('Users', 'confirm_setup_2fa', ['password' => 'SandiUji']);
    $pertama = $rahasia();
    cek($pertama && $CI->template->view === 'setup_2fa', 'aktivasi sah');
    cek($jalankan('Users', 'confirm_setup_2fa', ['password' => 'SandiUji']) === 'redirect dashboard', 'aktivasi ulang');
    cek($rahasia() === $pertama, 'kunci aktif tertimpa');
};
$tests['halaman 2FA mengarahkan ke login bila belum login'] = function () use ($CI, $jalankan) {
    $CI->auth->login = false;
    try {
        foreach (['confirm_reset_2fa', 'confirm_setup_2fa', 'verify_2fa', 'check_otp'] as $m) {
            cek($jalankan('Users', $m) === 'redirect login', $m);
        }
    } finally { $CI->auth->login = true; }
};
$tests['reset oleh admin butuh izin, POST, dan akun yang ada'] = function () use ($CI, $jalankan, $atur, $rahasia, $kunci) {
    $atur(['ga_secret' => $kunci]);
    $CI->auth->izin = [];
    try { $jalankan('Setting', 'reset_2fa', [], [7]); cek(false, 'tanpa izin lolos'); } catch (Ditolak $e) { cek($e->getMessage() === 'Users.Manage', 'izin'); }
    $CI->auth->izin = ['Users.Manage'];
    $CI->input->method = 'get';
    cek($jalankan('Setting', 'reset_2fa', [], [7]) === 'redirect users/setting', 'GET');
    $CI->input->method = 'post';
    cek($jalankan('Setting', 'reset_2fa', [], [99]) === 'redirect users/setting', 'ID tidak ada');
    $atur(['deleted' => 1]);
    cek($jalankan('Setting', 'reset_2fa', [], [7]) === 'redirect users/setting', 'akun terhapus');
    $atur(['deleted' => 0]);
    cek($rahasia() === $kunci, 'kunci berubah');
    $sebelum = $CI->db->count_all('activity_logs');
    cek($jalankan('Setting', 'reset_2fa', [], [7]) === 'redirect users/setting/edit/7', 'reset sah');
    cek($rahasia() === null && $CI->db->count_all('activity_logs') == $sebelum + 1, 'kunci atau log');
};
$tests['session akun nonaktif, terhapus, atau hilang tidak berlaku'] = function () use ($CI, $atur) {
    $login = function ($session) use ($CI) {
        $auth = (new ReflectionClass('Auth'))->newInstanceWithoutConstructor();
        (new ReflectionProperty('Auth', 'ci'))->setValue($auth, $CI);
        (new ReflectionProperty('Auth', 'user'))->setValue($auth, $session);
        return $auth->is_login();
    };
    cek($login(['id_user' => 7]) === true, 'akun aktif ditolak');
    cek($login(null) === false, 'tanpa session');
    cek($login(['id_user' => 99]) === false, 'akun tidak ada');
    $atur(['st_aktif' => 0]); cek($login(['id_user' => 7]) === false, 'akun nonaktif');
    $atur(['st_aktif' => 1, 'deleted' => 1]); cek($login(['id_user' => 7]) === false, 'akun terhapus');
    $atur(['deleted' => 0]);
};
$tests['tiap halaman dashboard meminta izinnya'] = function () use ($CI, $jalankan) {
    $CI->auth->izin = [];
    $peta = ['purchase' => 'Dashboard_Purchase', 'list_approval_pr' => 'Dashboard_Purchase', 'list_po_release' => 'Dashboard_Purchase',
        'monitoring_po' => 'Monitoring_PO', 'search_monitoring_po' => 'Monitoring_PO', 'detail_incoming' => 'Monitoring_PO', 'view_invoice_po' => 'Monitoring_PO',
        'monitoring_produksi' => 'Monitoring_Produksi'];
    foreach ($peta as $m => $izin) {
        try { $jalankan('Dashboard', $m); cek(false, "$m lolos"); } catch (Ditolak $e) { cek($e->getMessage() === "$izin.View", $m); }
    }
    try { $jalankan('Dashboard_ppic', 'index'); cek(false, 'ppic lolos'); } catch (Ditolak $e) { cek($e->getMessage() === 'Monitoring_PPIC.View', 'ppic'); }
    // Method publik baru wajib didaftarkan di sini; hanya index yang boleh tanpa izin.
    $publik = array_map(fn($m) => $m->name, (new ReflectionClass('Dashboard'))->getMethods(ReflectionMethod::IS_PUBLIC));
    cek(!array_diff($publik, array_keys($peta), ['__construct', 'index']), 'method tanpa pemetaan izin');
};
$tests['tabel monitoring PO menampilkan data sebagai teks'] = function () use ($CI, $jalankan, $jahat) {
    $CI->auth->izin = ['Monitoring_PO.View'];
    $CI->db->insert('new_supplier', ['kode_supplier' => 'S1', 'nama' => $jahat]);
    $CI->db->insert('tr_purchase_order', ['no_po' => 'P1', 'no_surat' => 'PO/1', 'id_suplier' => 'S1', 'tanggal' => '2026-01-01', 'matauang' => 'IDR']);
    $CI->db->insert('dt_trans_po', ['no_po' => 'P1', 'namamaterial' => $jahat, 'qty' => 1, 'hargasatuan' => 1]);
    $CI->db->insert('dt_trans_po', ['no_po' => 'P1', 'namamaterial' => $jahat, 'qty' => 1, 'hargasatuan' => 1]);
    $hasil = json_decode($jalankan('Dashboard', 'search_monitoring_po', array_fill_keys(['no_po', 'supplier', 'curr', 'tgl_before', 'tgl_after'], '')), true)['hasil'];
    cek(strpos($hasil, '<script') === false, 'script lolos');
    cek(substr_count($hasil, htmlspecialchars($jahat, ENT_QUOTES)) === 3, 'data tidak tampil');
};
$tests['detail invoice menampilkan data sebagai teks'] = function () use ($tampilkan, $jahat) {
    $kolom = ['id', 'nm_supplier', 'invoice_date', 'invoice_date_real', 'invoice_no', 'curr', 'bank', 'no_faktur_pajak', 'no_bank', 'tanggal_faktur_pajak', 'nm_acc_bank', 'no_po', 'notes'];
    $invoice = array_fill_keys($kolom, $jahat) + ['link_doc' => ''] + array_fill_keys(['persen_dp', 'total_pembelian', 'kurs', 'value_dp', 'nilai_disc', 'nilai_ppn', 'total_invoice', 'req_payment_po'], 0);
    foreach (['view', 'view_pro', 'view_ret', 'view_inc'] as $v) {
        $isi = $tampilkan($v, ['data_invoice' => $invoice, 'nilai_ppn' => 0, 'nilai_disc' => 0, 'nilai_top' => 0, 'no_incoming' => [$jahat]]);
        cek(strpos($isi, '<script>alert') === false, "$v: script lolos");
        cek(strpos($isi, htmlspecialchars($jahat, ENT_QUOTES)) !== false, "$v: data tidak tampil");
    }
};
$tests['nomor incoming pada invoice tidak bisa menyisipkan SQL'] = function () use ($tampilkan) {
    $isi = $tampilkan('view_inc', ['data_invoice' => ['link_doc' => ''], 'no_incoming' => ["x' UNION ALL SELECT 1,1,1,username,CONCAT('BOCOR',password) FROM users -- "]]);
    cek(strpos($isi, '$2y$') === false, 'hash password bocor');
    cek(strpos($isi, 'Detail Incoming') !== false, 'halaman tidak tampil');
};

$gagal = 0;
foreach ($tests as $nama => $test) {
    try { $test(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: " . get_class($e) . " {$e->getMessage()} @{$e->getLine()}\n"; }
}
echo count($tests) - $gagal . ' dari ' . count($tests) . " lolos\n";
exit($gagal ? 1 : 0);
