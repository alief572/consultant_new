<?php
// Uji Activity Log. Membuat database sementara lalu menghapusnya; database aplikasi tidak disentuh.
// Jalankan: php tests/ActivityLogTest.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');

function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function site_url($uri = '') { return 'http://localhost/' . ltrim($uri, '/'); }
function has_permission($izin) { return get_instance()->auth->has_permission($izin); }
function &get_instance() { return $GLOBALS['CI']; }

class FakeAuth
{
    public $id = 7;
    public $boleh = true;
    public function user_id() { return $this->id; }
    public function has_permission($izin) { return $this->boleh; }
    public function restrict($izin) { if (!$this->boleh) { throw new RuntimeException('ditolak'); } }
}

class FakeInput
{
    public $post = [];
    public function post($key = null) { return $key === null ? $this->post : ($this->post[$key] ?? null); }
    public function get($key) { return null; }
    public function ip_address() { return '127.0.0.1'; }
}

class FakeOutput
{
    public $status = 200;
    public $isi = '';
    public function set_status_header($status) { $this->status = $status; return $this; }
    public function set_content_type($type) { return $this; }
    public function set_output($isi) { $this->isi = $isi; return $this; }
}

#[\AllowDynamicProperties]
class CI_Model
{
    public function __get($key) { return get_instance()->$key; }
}

#[\AllowDynamicProperties]
class Admin_Controller
{
    public function __construct() { foreach (get_object_vars(get_instance()) as $k => $v) { $this->$k = $v; } }
}

function buat($kelas, array $isi = [])
{
    $objek = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
    foreach ($isi + get_object_vars(get_instance()) as $nama => $nilai) {
        $p = property_exists($objek, $nama) ? new ReflectionProperty($objek, $nama) : null;
        $p ? $p->setValue($objek, $nilai) : $objek->$nama = $nilai;
    }
    return $objek;
}

function cek($kondisi, $pesan)
{
    if (!$kondisi) { throw new RuntimeException($pesan); }
}

require APPPATH . 'config/development/database.php';
$cfg = $db['default'];
$nama_uji = 'uji_activity_log_' . getmypid();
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
$CI->output = new FakeOutput();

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
$jalankan("CREATE TABLE coa_master (no_perkiraan VARCHAR(20), nama VARCHAR(100)); INSERT INTO coa_master VALUES ('1-01','COA Satu'),('1-02','COA Dua'); INSERT INTO users (id_user, username, nm_lengkap) VALUES (7,'uji','Pengguna Uji')");
$sql_modul = file_get_contents(APPPATH . 'modules/activity_log/sql/activity_log.sql');
$jalankan($sql_modul);
$jalankan($sql_modul);

require APPPATH . 'helpers/activity_log_helper.php';
foreach (['master_biaya/controllers/Master_biaya', 'master_subcont_perusahaan/controllers/Master_subcont_perusahaan', 'master_tenaga_ahli/controllers/Master_tenaga_ahli', 'activity_log/controllers/Activity_log', 'activity_log/models/Activity_log_model'] as $file) {
    require APPPATH . "modules/$file.php";
}
$CI->activity_log_model = new Activity_log_model();

function kirim($kelas, $method, array $post, array $arg = [])
{
    $CI = get_instance();
    $CI->input->post = $post;
    $CI->output->status = 200;
    $objek = buat($kelas, $kelas === 'Activity_log' ? [] : ['gl' => $CI->db]);
    ob_start();
    $objek->$method(...$arg);
    $langsung = ob_get_clean();
    return json_decode($langsung !== '' ? $langsung : $CI->output->isi, true);
}

$biaya = function ($id = '', $nama = 'Hotel', $coa = '1-01') {
    return ['id' => $id, 'nm_biaya' => $nama, 'tipe_biaya' => '1', 'coa' => $coa];
};
$daftar = function (array $f = []) { return kirim('Activity_log', 'get_data', $f + ['draw' => 1, 'start' => 0, 'length' => 10]); };
$jumlah = function ($tabel) use ($CI) { return (int) $CI->db->count_all($tabel); };

$tests = [];
$tests['SQL dijalankan dua kali tanpa duplikat'] = function () use ($CI) {
    $menu = $CI->db->get_where('menus', ['link' => 'activity_log'])->result();
    $izin = $CI->db->get_where('permissions', ['nm_permission' => 'Activity_Log.View'])->result();
    cek(count($menu) === 1 && count($izin) === 1, 'duplikat');
    cek($menu[0]->permission_id == $izin[0]->id_permission && $izin[0]->id_menu == $menu[0]->id, 'menu dan izin tidak terhubung');
};
$tests['perbandingan nilai'] = function () {
    cek(log_same('0', '0.00') && log_same(null, '') && log_same('1500.50', '1500.5') && log_same('-0.00', 0), 'harus sama');
    cek(!log_same('007', '7') && !log_same(null, '0') && !log_same('12345678901234567.01', '12345678901234567.02'), 'harus beda');
};
$tests['rahasia tidak tersimpan'] = function () {
    $teks = json_encode(log_normalize(['old' => ['password' => 'RAHASIA1', 'ga_secret' => 'A'], 'new' => ['password' => 'RAHASIA2', 'ga_secret' => 'B']]));
    cek(strpos($teks, 'RAHASIA') === false && substr_count($teks, '[disembunyikan]') === 4, $teks);
};
$tests['tambah biaya tercatat'] = function () use ($CI, $biaya) {
    cek(kirim('Master_biaya', 'save_biaya', $biaya())['status'] === 1, 'gagal simpan');
    $log = $CI->db->get('activity_logs')->row();
    $id = $CI->db->get('kons_master_biaya')->row()->id;
    cek($log->action === 'Tambah' && $log->ref_id === (string) $id && $log->created_by == 7, 'isi log salah');
};
$tests['ubah hanya menyimpan field yang berubah, pembuat tetap'] = function () use ($CI, $biaya) {
    $CI->db->update('kons_master_biaya', ['input_by' => '3'], ['id' => 1]);
    cek(kirim('Master_biaya', 'save_biaya', $biaya('1', 'Hotel', '1-02'))['status'] === 1, 'gagal ubah');
    $data = json_decode($CI->db->order_by('id', 'desc')->get('activity_logs')->row()->data, true);
    cek($data === ['old' => ['no_coa' => '1-01', 'nm_coa' => 'COA Satu'], 'new' => ['no_coa' => '1-02', 'nm_coa' => 'COA Dua']], json_encode($data));
    $row = $CI->db->get_where('kons_master_biaya', ['id' => 1])->row();
    cek($row->input_by === '3' && $row->updated_by === '7', 'pembuat tertimpa');
};
$tests['simpan tanpa perubahan tidak dicatat'] = function () use ($jumlah, $biaya) {
    $awal = $jumlah('activity_logs');
    cek(kirim('Master_biaya', 'save_biaya', $biaya('1', 'Hotel', '1-02'))['status'] === 1 && $jumlah('activity_logs') === $awal, 'tercatat');
};
$tests['data tidak ada ditolak'] = function () use ($biaya) {
    cek(kirim('Master_biaya', 'save_biaya', $biaya('999'))['status'] === 0, 'ubah lolos');
    cek(kirim('Master_biaya', 'del_biaya', ['id' => '999'])['status'] === 0, 'hapus lolos');
};
$tests['log gagal membatalkan perubahan'] = function () use ($CI, $jumlah, $biaya) {
    $awal = $jumlah('kons_master_biaya');
    $CI->db->query('RENAME TABLE activity_logs TO activity_logs_x');
    try {
        $tambah = kirim('Master_biaya', 'save_biaya', $biaya('', 'Batal'));
        $ubah = kirim('Master_biaya', 'save_biaya', $biaya('1', 'Berubah'));
        $hapus = kirim('Master_biaya', 'del_biaya', ['id' => '1']);
    } finally {
        $CI->db->query('RENAME TABLE activity_logs_x TO activity_logs');
    }
    $row = $CI->db->get_where('kons_master_biaya', ['id' => 1])->row();
    cek($tambah['status'] === 0 && $ubah['status'] === 0 && $hapus['status'] === 0, 'status harus gagal');
    cek($jumlah('kons_master_biaya') === $awal && $row->nm_biaya === 'Hotel' && $row->deleted_by === null, 'data tidak dibatalkan');
};
$tests['hapus menyimpan isi terakhir'] = function () use ($CI) {
    cek(kirim('Master_biaya', 'del_biaya', ['id' => '1'])['status'] === 1, 'gagal hapus');
    $data = json_decode($CI->db->order_by('id', 'desc')->get('activity_logs')->row()->data, true);
    cek(!isset($data['new']) && array_keys($data['old']) === ['nm_biaya', 'tipe_biaya', 'no_coa', 'nm_coa'], json_encode($data));
};
$tests['dua master lain tidak menimpa pembuat'] = function () use ($CI, $biaya) {
    foreach (['Master_subcont_perusahaan', 'Master_tenaga_ahli'] as $kelas) {
        $tabel = 'kons_' . strtolower($kelas);
        $CI->db->insert($tabel, ['nm_biaya' => 'A', 'tipe_biaya' => '1', 'input_by' => '3']);
        kirim($kelas, 'save_biaya', $biaya((string) $CI->db->insert_id(), 'B'));
        $row = $CI->db->get($tabel)->row();
        cek($row->nm_biaya === 'B' && $row->input_by === '3' && $row->updated_by === '7', $kelas);
    }
};
$tests['daftar, filter, dan paginasi'] = function () use ($CI, $daftar) {
    $CI->auth->id = null;
    write_log('SPK Penawaran', 'Ubah', 'Catatan sistem 100%', ['old' => ['x' => '1'], 'new' => ['x' => '2']], 'spk', '001/STM/MKT-SPK/XII/26', '001/STM/MKT-SPK/XII/26');
    $CI->auth->id = 7;
    $semua = $daftar();
    cek($semua['recordsTotal'] === 6 && $semua['data'][0]['pengguna'] === 'Sistem', 'daftar');
    cek($daftar(['length' => 2, 'start' => 2])['data'][0]['aksi'] === 'Ubah' && count($daftar(['length' => 2])['data']) === 2, 'paginasi');
    cek($daftar(['length' => -1])['recordsTotal'] === 6 && count($daftar(['length' => -1])['data']) === 1, 'batas length');
    cek($daftar(['pengguna' => 'sistem'])['recordsTotal'] === 1 && $daftar(['pengguna' => '7'])['recordsTotal'] === 5, 'pengguna');
    cek($daftar(['ref_table' => 'spk', 'ref_id' => '001/STM/MKT-SPK/XII/26'])['recordsTotal'] === 1, 'riwayat ID bergaris miring');
    cek($daftar(['modul' => 'Master Biaya', 'aksi' => 'Hapus'])['recordsTotal'] === 1, 'modul dan aksi');
    cek($daftar(['cari' => '100%'])['recordsTotal'] === 1 && $daftar(['cari' => "' OR 1=1"])['recordsTotal'] === 0, 'cari');
    $hari = date('Y-m-d');
    cek($daftar(['dari' => $hari, 'sampai' => $hari])['recordsTotal'] === 6, 'hari ini');
    cek($daftar(['sampai' => date('Y-m-d', strtotime('-1 day'))])['recordsTotal'] === 0, 'kemarin');
};
$tests['istilah layar dan detail'] = function () use ($daftar) {
    $log = $daftar(['aksi' => 'Tambah'])['data'][0];
    cek($log['perubahan'][1] === ['label' => 'Tipe biaya', 'lama' => '', 'baru' => 'Akomodasi'], json_encode($log));
    cek(kirim('Activity_log', 'detail', [], [$log['id']])['ref_no'] === 'Hotel', 'detail');
    kirim('Activity_log', 'detail', [], [99999]);
    cek(get_instance()->output->status === 404, '404');
};
$tests['tanpa izin ditolak server'] = function () use ($CI, $daftar) {
    $CI->auth->boleh = false;
    try {
        cek(!isset($daftar()['data']) && $CI->output->status === 403, 'daftar terbuka');
        cek(!isset(kirim('Activity_log', 'detail', [], [1])['perubahan']) && $CI->output->status === 403, 'detail terbuka');
        $ditolak = false;
        try { buat('Activity_log')->index(); } catch (RuntimeException $x) { $ditolak = $x->getMessage() === 'ditolak'; }
        cek($ditolak, 'halaman terbuka');
    } finally {
        $CI->auth->boleh = true;
    }
};

$gagal = 0;
foreach ($tests as $nama => $test) {
    try { $test(); echo "LOLOS  $nama\n"; } catch (Throwable $e) { $gagal++; echo "GAGAL  $nama: {$e->getMessage()} @{$e->getLine()}\n"; }
}
if (getenv('AL_UI')) { require getenv('AL_UI'); }
exit($gagal ? 1 : 0);
