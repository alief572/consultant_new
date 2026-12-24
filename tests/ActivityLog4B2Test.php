<?php
// Uji Activity Log tahap 4B-2 (Permissions dan Menus) serta T-02 dan T-03, lewat controller asli.
// Model diganti tiruan yang menulis ke database sementara; struktur disalin dari database lokal tanpa data.
// Jalankan: php tests/ActivityLog4B2Test.php
if (PHP_SAPI !== 'cli') { exit(1); }

define('BASEPATH', dirname(__DIR__) . '/system/');
define('ENVIRONMENT', 'development');
define('APPPATH', dirname(__DIR__) . '/application/');
error_reporting(E_ERROR | E_PARSE);
$sumber = 'uji_log_menus_' . getmypid();

function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function simpan_aktifitas(...$a) { $GLOBALS['aktifitas'][] = $a; }
function site_url($uri = '') { return 'http://localhost/' . ltrim($uri, '/'); }
function &get_instance() { return $GLOBALS['CI']; }
function cek($kondisi, $pesan) { if (!$kondisi) { throw new RuntimeException($pesan); } }

class FakeAuth
{
    public $boleh = true;
    public function user_id() { return 7; }
    public function has_permission($izin) { return $this->boleh; }
    public function restrict($izin) { if (!$this->boleh) { throw new DomainException('ditolak ' . $izin); } }
}
class FakeInput
{
    public function post($key = null) { return $key === null ? $_POST : ($_POST[$key] ?? null); }
    public function ip_address() { return '127.0.0.1'; }
}
class FakeUri
{
    public $id = '';
    public function segment($n) { return $this->id; }
}
#[\AllowDynamicProperties]
class Admin_Controller {}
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
foreach (['menus', 'permissions', 'users', 'activity_logs'] as $t) {
    cek($admin->query("CREATE TABLE `$sumber`.`$t` LIKE `db_consultant_new`.`$t`"), $admin->error);
}

require BASEPATH . 'database/DB.php';
$cfg = ['database' => $sumber, 'db_debug' => false, 'stricton' => false] + $cfg;
$CI = new stdClass();
$CI->db = DB($cfg, true);
$CI->db->query("SET SESSION sql_mode=''");
$CI->auth = new FakeAuth();
$CI->input = new FakeInput();
$CI->uri = new FakeUri();

// Tiruan model, mengikuti perilaku BF_Model yang dipakai controller.
$model = function ($tabel, $kunci) {
    return new class($tabel, $kunci) {
        public function __construct(private $tabel, private $kunci) {}
        public function insert($d) { $db = get_instance()->db; return $db->insert($this->tabel, $d) ? $db->insert_id() : false; }
        public function update_batch($d, $k) { return get_instance()->db->update_batch($this->tabel, $d, $k) !== false; }
        public function delete($id) { $db = get_instance()->db; return $db->delete($this->tabel, [$this->kunci => $id]) ? $db->affected_rows() : false; }
    };
};
$CI->Permissions_model = $model('permissions', 'id_permission');
$CI->Menus_model = $model('menus', 'id');

require APPPATH . 'helpers/activity_log_helper.php';
require_once APPPATH . 'modules/permissions/controllers/Permissions.php';
require_once APPPATH . 'modules/menus/controllers/Menus.php';
require_once APPPATH . 'modules/activity_log/models/Activity_log_model.php';

$panggil = function ($kelas, $method, array $post = [], $id = '') use ($CI) {
    $_POST = $post;
    $CI->uri->id = $id;
    $objek = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
    foreach (get_object_vars($CI) as $nama => $nilai) { $objek->$nama = $nilai; }
    ob_start();
    try {
        $objek->$method();
        return json_decode(ob_get_contents(), true);
    } catch (DomainException $e) {
        return $e->getMessage();
    } finally {
        ob_end_clean();
        while ($CI->db->trans_active()) { $CI->db->trans_rollback(); }
    }
};
$sama = function ($nyata, $harus, $pesan = '') { cek($nyata === $harus, $pesan . ' seharusnya ' . json_encode($harus) . ', hasil ' . json_encode($nyata)); };
$akhir = function ($tabel, $id) use ($CI) {
    $row = $CI->db->where(['ref_table' => $tabel, 'ref_id' => (string) $id])->order_by('id', 'desc')->limit(1)->get('activity_logs')->row_array();
    cek($row, "log $tabel $id tidak ditemukan");
    return $row;
};
$detail = function (array $log) {
    $hasil = [];
    foreach ((new Activity_log_model())->get_detail($log['id'])['perubahan'] as $p) { $hasil[$p['label']] = [$p['lama'], $p['baru']]; }
    ksort($hasil);
    return $hasil;
};
$jumlah = function () use ($CI) { return (int) $CI->db->count_all('activity_logs'); };
$izin = function (array $where = []) use ($CI) {
    return $where ? $CI->db->order_by('id_permission')->get_where('permissions', $where)->result_array()
        : $CI->db->order_by('id_permission')->get('permissions')->result_array();
};

$formMenu = function (array $ubah = []) {
    return $ubah + ['type' => 'add', 'id' => '', 'title' => 'Menu Uji', 'link' => 'menu_uji', 'icon' => 'fa fa-x', 'target' => 'sametab',
        'group_menu' => '1', 'parent_id' => '0', 'status' => '1', 'order' => '9'];
};

// ---------- Permissions ----------
$sama($panggil('Permissions', 'save_data_permissions', ['type' => 'add', 'id_permission' => '', 'nm_permission' => 'Uji', 'ket' => 'View']), ['save' => 1 === 1], 'tambah izin');
$id = $izin()[0]['id_permission'];
$log = $akhir('permissions', $id);
$sama([$log['module'], $log['action'], $log['ref_no'], $detail($log)['Nama izin']],
    ['Permissions', 'Tambah', 'Uji.View', ['', 'Uji.View']], 'log tambah izin');
$sama($panggil('Permissions', 'save_data_permissions', ['type' => 'edit', 'id_permission' => $id, 'nm_permission' => 'Uji', 'ket' => 'Add']), ['save' => true], 'ubah izin');
$log = $akhir('permissions', $id);
$sama([$log['action'], $log['ref_no'], count($detail($log))], ['Ubah', 'Uji.Add', 2], 'log ubah izin');
$n = $jumlah();
$panggil('Permissions', 'save_data_permissions', ['type' => 'edit', 'id_permission' => $id, 'nm_permission' => 'Uji', 'ket' => 'Add']);
$sama($jumlah(), $n, 'simpan tanpa perubahan');
$sama($panggil('Permissions', 'hapus_Permissions', [], $id), ['delete' => 1, 'idx' => $id], 'hapus izin');
$log = $akhir('permissions', $id);
$sama([$log['action'], $log['ref_no'], $izin()], ['Hapus', 'Uji.Add', []], 'log hapus izin');
$n = $jumlah();
$sama($panggil('Permissions', 'hapus_Permissions', [], '999'), ['delete' => 0, 'idx' => '999'], 'hapus izin tidak ada');
$sama($jumlah(), $n, 'hapus izin tidak ada tercatat');
echo "LOLOS  tambah, ubah, hapus izin tercatat\n";

// ---------- T-02 ----------
$CI->auth->boleh = false;
$sama($panggil('Menus', 'save_data_Menus', $formMenu()), 'ditolak Menus.Add', 'tambah tanpa hak');
$sama($panggil('Menus', 'save_data_Menus', $formMenu(['type' => 'edit', 'id' => '1'])), 'ditolak Menus.Manage', 'ubah tanpa hak');
$sama([$izin(), $CI->db->count_all('menus')], [[], 0], 'tanpa hak ada data tersisip');
$CI->auth->boleh = true;
echo "LOLOS  tanpa hak akses tidak ada izin atau menu tersisip\n";

// ---------- Tambah dan ubah menu ----------
// Auto increment dibuat jauh dari MAX(id)+1, seperti setelah menu terakhir pernah dihapus.
$CI->db->query('ALTER TABLE menus AUTO_INCREMENT = 50');
$sama($panggil('Menus', 'save_data_Menus', $formMenu()), ['save' => true], 'tambah menu');
$menu = $CI->db->get('menus')->row_array();
$baru = $izin(['id_menu' => $menu['id']]);
$sama([$menu['id'], count($baru), $menu['permission_id'], $baru[0]['ket']], ['50', 4, $baru[0]['id_permission'], 'View'], 'id_menu dan permission_id');
$log = $akhir('menus', 50);
$d = $detail($log);
$sama([$log['module'], $log['action'], $log['ref_no'], $d['Izin: Menu_Uji.View'], $d['Izin: Menu_Uji.Delete'], $jumlah()],
    ['Menus', 'Tambah', 'Menu Uji', ['', 'Ada'], ['', 'Ada'], $n + 1], 'log tambah menu (satu catatan)');
$edit = $formMenu(['type' => 'edit', 'id' => '50', 'link' => 'menu_uji_baru', 'permission_id' => $menu['permission_id']]);
$sama($panggil('Menus', 'save_data_Menus', $edit), ['save' => true], 'ubah menu');
$log = $akhir('menus', 50);
$sama([$log['action'], count($detail($log))], ['Ubah', 1], 'log ubah menu');
echo "LOLOS  menu beserta empat izinnya tercatat, id_menu sesuai ID menu\n";

// ---------- Log gagal ----------
$potret = function () use ($CI, $izin) {
    return [$CI->db->get('menus')->result_array(), $izin(), $CI->db->count_all('activity_logs')];
};
$CI->db->insert('permissions', ['id_permission' => 900, 'nm_permission' => 'Lepas.View', 'ket' => 'View', 'nm_menu' => 'Lepas']);
$sebelum = $potret();
$admin->select_db($sumber);
cek($admin->query("CREATE TRIGGER gagal_log BEFORE INSERT ON activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='uji'"), $admin->error);
$sama($panggil('Permissions', 'save_data_permissions', ['type' => 'add', 'id_permission' => '', 'nm_permission' => 'Gagal', 'ket' => 'View']), ['save' => false], 'tambah izin saat log gagal');
$sama($panggil('Permissions', 'save_data_permissions', ['type' => 'edit', 'id_permission' => '900', 'nm_permission' => 'Gagal', 'ket' => 'View']), ['save' => false], 'ubah izin saat log gagal');
$sama($panggil('Permissions', 'hapus_Permissions', [], '900'), ['delete' => 0, 'idx' => '900'], 'hapus izin saat log gagal');
$sama($panggil('Menus', 'save_data_Menus', $formMenu(['title' => 'Gagal'])), ['save' => false], 'tambah menu saat log gagal');
$sama($panggil('Menus', 'save_data_Menus', ['title' => 'Gagal'] + $edit), ['save' => false], 'ubah menu saat log gagal');
$sama($panggil('Menus', 'hapus_Menus', [], '50'), ['delete' => 0, 'idx' => '50'], 'hapus menu saat log gagal');
$admin->query('DROP TRIGGER gagal_log');
$sama($potret(), $sebelum, 'data berubah walau log gagal');
cek(strpos($GLOBALS['aktifitas'][count($GLOBALS['aktifitas']) - 1][2], 'GAGAL') === 0, 'catatan aktifitas lama masih SUKSES');
echo "LOLOS  log gagal membatalkan semua aksi\n";

// ---------- T-03 dan hapus menu ----------
// Menu lain berjudul sama, serta izin menu lain yang id_menu-nya kebetulan menunjuk menu ini.
$CI->db->insert('permissions', ['id_permission' => 901, 'nm_permission' => 'Kembar.View', 'ket' => 'View', 'nm_menu' => 'Menu Uji', 'id_menu' => 12]);
$CI->db->insert('permissions', ['id_permission' => 902, 'nm_permission' => 'Nyasar.View', 'ket' => 'View', 'nm_menu' => 'Menu Nyasar', 'id_menu' => 50]);
$sama($panggil('Menus', 'hapus_Menus', [], '50'), ['delete' => 1, 'idx' => '50'], 'hapus menu');
$sama([array_column($izin(), 'id_permission'), $CI->db->count_all('menus')], [['900', '901', '902'], 0], 'izin menu lain ikut terhapus');
$log = $akhir('menus', 50);
$d = $detail($log);
$sama([$log['action'], $log['ref_no'], $d['Izin: Menu_Uji.Manage'], isset($d['Izin: Nyasar.View']), isset($d['Izin: Kembar.View'])],
    ['Hapus', 'Menu Uji', ['Ada', ''], false, false], 'log hapus menu');
$n = $jumlah();
$sama($panggil('Menus', 'hapus_Menus', [], '999'), ['delete' => 0, 'idx' => '999'], 'hapus menu tidak ada');
$sama($jumlah(), $n, 'hapus menu tidak ada tercatat');
echo "LOLOS  hapus menu hanya menghapus izin miliknya, dan tercatat lengkap\n";
echo "5 dari 5 lolos\n";
