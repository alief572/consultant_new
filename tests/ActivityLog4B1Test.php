<?php
// Uji Activity Log tahap 4B-1 (Users) dan perbaikan password saat edit, lewat controller asli.
// Model pengguna diganti tiruan yang menulis ke database sementara; struktur disalin dari database lokal tanpa data.
// Jalankan: php tests/ActivityLog4B1Test.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
error_reporting(E_ERROR | E_PARSE);
$sumber = 'uji_log_users_' . getmypid();
define('DBHR', $sumber);

function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function has_permission($izin) { return true; }
function lang($kunci) { return $kunci; }
function history($teks = '') {}
function simpan_aktifitas(...$a) {}
function current_url() { return 'http://localhost/users/setting'; }
function site_url($uri = '') { return 'http://localhost/' . ltrim($uri, '/'); }
function redirect($uri = '') { throw new DomainException('redirect ' . $uri); }
function &get_instance() { return $GLOBALS['CI']; }
function cek($kondisi, $pesan) { if (!$kondisi) { throw new RuntimeException($pesan); } }

/** Library yang tidak diuji: semua panggilan diterima dan bisa dirangkai. */
class Diam
{
    public $pesan = [];
    public $userdata = [];
    public function set_message($teks, $jenis = '') { $this->pesan[] = [$jenis, $teks]; }
    public function run(...$a) { return true; }
    public function __call($nama, $arg) { return $nama === 'count_all' ? 0 : ($nama === 'find_all' ? [] : $this); }
}
class FakeAuth
{
    public function user_id() { return 7; }
    public function has_permission($izin) { return true; }
    public function restrict($izin) {}
    public function is_login() { return true; }
}
class FakeInput
{
    public function post($key = null) { return $key === null ? $_POST : ($_POST[$key] ?? null); }
    public function get($key = null) { return $_GET[$key] ?? null; }
    public function ip_address() { return '127.0.0.1'; }
}
#[\AllowDynamicProperties]
class Admin_Controller {}
#[\AllowDynamicProperties]
class Front_Controller {}
#[\AllowDynamicProperties]
class CI_Model
{
    public function __get($key) { return get_instance()->$key; }
}
class BF_Model extends CI_Model {}

require APPPATH . 'config/development/database.php';
$cfg = $db['default'];
$admin = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password']);
$admin->query("SET SESSION lock_wait_timeout=5");
register_shutdown_function(function () use ($admin, $sumber) { $admin->query("DROP DATABASE IF EXISTS `$sumber`"); });
cek($admin->query("CREATE DATABASE `$sumber`"), $admin->error);
foreach (['users', 'user_permissions', 'permissions', 'user_groups', 'activity_logs'] as $t) {
    cek($admin->query("CREATE TABLE `$sumber`.`$t` LIKE `db_consultant_new`.`$t`"), $admin->error);
}
foreach (['divisions', 'employees'] as $t) { cek($admin->query("CREATE TABLE `$sumber`.`$t` (id VARCHAR(20), name VARCHAR(100))"), $admin->error); }

require BASEPATH . 'database/DB.php';
$cfg = ['database' => $sumber, 'db_debug' => false, 'stricton' => false] + $cfg;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->db->query("SET SESSION sql_mode=''");
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
foreach (['session', 'load', 'template', 'form_validation', 'config', 'pagination', 'identitas_model'] as $nama) { $CI->$nama = new Diam(); }

// Tiruan model pengguna, mengikuti perilaku BF_Model yang dipakai controller (hapus = deleted 1).
require_once APPPATH . 'modules/users/models/Users_model.php';
$CI->users_model = new class extends Diam {
    public function simpan_2fa(...$a) { return (new ReflectionClass('Users_model'))->newInstanceWithoutConstructor()->simpan_2fa(...$a); }
    public $error = '';
    public function insert($data) { $db = get_instance()->db; return $db->insert('users', $data) ? $db->insert_id() : false; }
    public function update($id, $data) { return get_instance()->db->update('users', $data, ['id_user' => $id]); }
    public function delete($id) { return get_instance()->db->update('users', ['deleted' => 1], ['id_user' => $id]); }
};
$CI->groups_model = new class { public function find_by($w) { return (object) ['id_group' => 1]; } };
$CI->user_groups_model = new class { public function insert($d) { return get_instance()->db->insert('user_groups', $d); } };
$CI->user_permissions_model = new class {
    public function delete_where($w) { return get_instance()->db->delete('user_permissions', $w); }
    public function insert_batch($d) { return get_instance()->db->insert_batch('user_permissions', $d); }
};

require APPPATH . 'helpers/activity_log_helper.php';
require_once APPPATH . 'modules/users/controllers/Setting.php';
require_once APPPATH . 'modules/users/controllers/Users.php';
require_once APPPATH . 'modules/activity_log/models/Activity_log_model.php';
if (!class_exists('PHPGangsta_GoogleAuthenticator')) {
    class PHPGangsta_GoogleAuthenticator
    {
        public function createSecret() { return 'KUNCIRAHASIA2FA'; }
        public function getQRCodeGoogleUrl($a, $b) { return ''; }
    }
}

$buat = function ($kelas) use ($CI) {
    $objek = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
    foreach (get_object_vars($CI) as $nama => $nilai) { $objek->$nama = $nilai; }
    return $objek;
};
$panggil = function ($kelas, $method, array $post = [], array $arg = []) use ($buat, $CI) {
    $_POST = $post;
    $CI->template->pesan = [];
    $fungsi = new ReflectionMethod($kelas, $method);
    ob_start();
    try {
        return $fungsi->invokeArgs($buat($kelas), $arg);
    } catch (DomainException $e) {
        return $e->getMessage();
    } finally {
        ob_end_clean();
        while ($CI->db->trans_active()) { $CI->db->trans_rollback(); }
    }
};
$akhir = function ($id) use ($CI) {
    $row = $CI->db->where('ref_id', $id)->order_by('id', 'desc')->limit(1)->get('activity_logs')->row_array();
    cek($row, "log $id tidak ditemukan");
    return $row;
};
$detail = function (array $log) {
    $hasil = [];
    foreach ((new Activity_log_model())->get_detail($log['id'])['perubahan'] as $p) { $hasil[$p['label']] = [$p['lama'], $p['baru']]; }
    return $hasil;
};
$jumlah = function () use ($CI) { return (int) $CI->db->count_all('activity_logs'); };
$satu = function ($id) use ($CI) { return $CI->db->get_where('users', ['id_user' => $id])->row_array(); };
$sama = function ($nyata, $harus, $pesan = '') { cek($nyata === $harus, $pesan . ' seharusnya ' . json_encode($harus) . ', hasil ' . json_encode($nyata)); };

$CI->db->insert('divisions', ['id' => '3', 'name' => 'Konsultan']);
$CI->db->insert('employees', ['id' => 'E1', 'name' => 'Staf Uji']);
$CI->db->insert('permissions', ['id_permission' => 1, 'nm_permission' => 'Penawaran.View', 'ket' => 'View']);
$CI->db->insert('permissions', ['id_permission' => 2, 'nm_permission' => 'Penawaran.Add', 'ket' => 'Add']);

$form = function (array $ubah = []) {
    return $ubah + ['username' => 'uji.akun', 'password' => 'SandiUji-1', 're-password' => 'SandiUji-1', 'email' => 'uji@contoh.test', 'nm_lengkap' => 'Akun Uji',
        'alamat' => 'Jalan uji', 'kota' => 'Kota', 'hp' => '0800', 'st_aktif' => '1', 'kdcab' => '100', 'department_id' => '3', 'employee_id' => 'E1'];
};

// ---------- Tambah dan ubah ----------
$sama($panggil('Setting', 'save_user', $form(), ['insert']), true, 'tambah');
$id = (string) $CI->db->get('users')->row()->id_user;
$d = $detail($akhir($id));
$sama([$akhir($id)['module'], $akhir($id)['action'], $akhir($id)['ref_no'], $d['Kata sandi'], $d['Departemen'][1], $d['Karyawan'][1], $d['Status'][1], $d['Email'][1]],
    ['Users', 'Tambah', 'uji.akun', ['', 'diisi'], 'Konsultan', 'Staf Uji', 'Aktif', 'uji@contoh.test'], 'log tambah');
echo "LOLOS  tambah akun\n";

// T-01: edit tanpa mengisi password tidak mengubah password.
$hash = $satu($id)['password'];
$sama($panggil('Setting', 'save_user', $form(['password' => '', 're-password' => '', 'kota' => 'Kota baru']), ['update', $id]), true, 'ubah');
$sama($satu($id)['password'], $hash, 'password berubah padahal tidak diisi');
cek(password_verify('SandiUji-1', $satu($id)['password']), 'password lama tidak berlaku');
$d = $detail($akhir($id));
$sama([count($d), $d['Kota']], [1, ['Kota', 'Kota baru']], 'log ubah');
$n = $jumlah();
$panggil('Setting', 'save_user', $form(['password' => '', 'kota' => 'Kota baru']), ['update', $id]);
$sama($jumlah(), $n, 'simpan tanpa perubahan');
$panggil('Setting', 'save_user', $form(['password' => 'SandiUji-2', 're-password' => 'SandiUji-2', 'kota' => 'Kota baru']), ['update', $id]);
cek(password_verify('SandiUji-2', $satu($id)['password']), 'password baru tidak tersimpan');
$sama($detail($akhir($id)), ['Kata sandi' => ['', 'diganti']], 'log ganti password');
echo "LOLOS  edit tanpa password tidak mengubah password; ganti password tercatat\n";

// ---------- Hak akses ----------
$panggil('Setting', 'save_permission', ['id_permissions' => [1, 2]], [$id]);
$sama($detail($akhir($id)), ['Penawaran.Add' => ['', 'Diberikan'], 'Penawaran.View' => ['', 'Diberikan']], 'log beri izin');
$panggil('Setting', 'save_permission', ['id_permissions' => [1]], [$id]);
$sama($detail($akhir($id)), ['Penawaran.Add' => ['Diberikan', '']], 'log cabut izin');
echo "LOLOS  hak akses tercatat per izin\n";

// ---------- 2FA ----------
$CI->db->insert('users', ['id_user' => 7, 'username' => 'pelaku', 'password' => 'x', 'deleted' => 0]);
$panggil('Users', 'setup_2fa');
$sama([$satu(7)['ga_secret'], $detail($akhir(7))], ['KUNCIRAHASIA2FA', ['2FA' => ['Nonaktif', 'Diaktifkan']]], 'aktifkan 2FA');
$panggil('Users', 'reset_2fa');
$sama([$satu(7)['ga_secret'], $detail($akhir(7))], [null, ['2FA' => ['Aktif', 'Direset']]], 'reset 2FA');
echo "LOLOS  2FA diaktifkan dan direset tercatat\n";

// ---------- Log gagal ----------
$potret = function () use ($CI) {
    return [$CI->db->get('users')->result_array(), $CI->db->get('user_permissions')->result_array(), $CI->db->get('user_groups')->result_array(), $CI->db->count_all('activity_logs')];
};
$CI->db->update('users', ['ga_secret' => 'TETAP'], ['id_user' => 7]);
$sebelum = $potret();
$admin->select_db($sumber);
cek($admin->query("CREATE TRIGGER gagal_log BEFORE INSERT ON activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='uji'"), $admin->error);
$sama($panggil('Setting', 'save_user', $form(['username' => 'gagal']), ['insert']), false, 'tambah saat log gagal');
$sama($panggil('Setting', 'save_user', $form(['kota' => 'Gagal']), ['update', $id]), false, 'ubah saat log gagal');
$sama($panggil('Setting', 'save_permission', ['id_permissions' => [2]], [$id]), false, 'izin saat log gagal');
$panggil('Setting', 'index', ['delete' => 'Hapus', 'checked' => [$id]]);
$sama($panggil('Users', 'reset_2fa'), 'redirect dashboard', 'reset saat log gagal');
$panggil('Users', 'setup_2fa', ['x' => 1]);
$admin->query('DROP TRIGGER gagal_log');
$sama($potret(), $sebelum, 'data berubah walau log gagal');
echo "LOLOS  log gagal membatalkan semua aksi\n";

// ---------- Hapus ----------
$panggil('Setting', 'index', ['delete' => 'Hapus', 'checked' => [$id]]);
$sama([(string) $satu($id)['deleted'], $CI->template->pesan[0]], ['1', ['success', '1 users_del_success.']], 'hapus');
$d = $detail($akhir($id));
$sama([$akhir($id)['action'], $d['Username'], $d['Kota']], ['Hapus', ['uji.akun', ''], ['Kota baru', '']], 'log hapus');

$semua = json_encode($CI->db->get('activity_logs')->result_array());
foreach (['SandiUji', '$2y$', 'KUNCIRAHASIA', 'TETAP', 'ga_secret', '"password"'] as $rahasia) {
    cek(strpos($semua, $rahasia) === false, "log memuat $rahasia");
}
echo "LOLOS  hapus akun, dan tidak ada password, hash, atau kunci 2FA di log\n";
echo "6 dari 6 lolos\n";
