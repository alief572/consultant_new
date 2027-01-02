<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/* 
 * @author CokesHome
 * @copyright Copyright (c) 2015, CokesHome
 * 
 * This is model class for table "users"
 */

class Users_model extends BF_Model
{
    /**
     * @var string  User Table Name
     */
    protected $table_name = 'users';
    protected $key        = 'id_user';

    /**
     * @var string Field name to use for the created time column in the DB table
     * if $set_created is enabled.
     */
    protected $created_field = 'created_on';

    /**
     * @var string Field name to use for the modified time column in the DB
     * table if $set_modified is enabled.
     */
    protected $modified_field = 'modified_on';

    /**
     * @var bool Set the created time automatically on a new record (if true)
     */
    protected $set_created = TRUE;

    /**
     * @var bool Set the modified time automatically on editing a record (if true)
     */
    protected $set_modified = false;

    /**
     * @var bool Enable/Disable soft deletes.
     * If false, the delete() method will perform a delete of that row.
     * If true, the value in $deleted_field will be set to 1.
     */
    protected $soft_deletes = TRUE;

    /**
     * @var string The type of date/time field used for $created_field and $modified_field.
     * Valid values are 'int', 'datetime', 'date'.
     */
    protected $date_format = 'datetime';
    //--------------------------------------------------------------------

    /**
     * @var bool If true, will log user id in $created_by_field, $modified_by_field,
     * and $deleted_by_field.
     */
    protected $log_user = false;

    /**
     * Function construct used to load some library, do some actions, etc.
     */
    public function __construct()
    {
        parent::__construct();
    }

    /** Batas dihitung per tanggal: hari terakhir masih berlaku sampai tengah malam. */
    public function password_kedaluwarsa($user)
    {
        return empty($user->password_changed_at)
            || date('Y-m-d') > date('Y-m-d', strtotime('+3 months', strtotime($user->password_changed_at)));
    }

    /** Password tidak pernah masuk log, hanya keterangan diganti. */
    public function simpan_password($id_user, $password)
    {
        $this->db->trans_begin();
        $lama = $this->db->get_where('users', ['id_user' => $id_user])->row_array();
        $this->db->update('users', [
            'password'            => password_hash($password, PASSWORD_DEFAULT),
            'password_changed_at' => date('Y-m-d H:i:s')
        ], ['id_user' => $id_user]);
        $tercatat = $lama && write_log('Users', 'Ubah', 'Kata sandi diganti', ['detail_changes' => [
            'Kata sandi' => ['old' => '', 'new' => 'diganti']
        ]], 'users', $id_user, $lama['username']);

        if (!$tercatat || $this->db->trans_status() === false) {
            $this->db->trans_rollback();

            return false;
        }

        return $this->db->trans_commit();
    }

    /** Kunci 2FA tidak pernah masuk log, hanya keterangan diaktifkan atau direset. */
    public function simpan_2fa($id_user, $secret, $keterangan, $sesudah)
    {
        $this->db->trans_begin();
        $lama = $this->db->get_where('users', ['id_user' => $id_user])->row_array();
        $this->db->update('users', ['ga_secret' => $secret], ['id_user' => $id_user]);
        $tercatat = $lama && write_log('Users', 'Ubah', $keterangan, ['detail_changes' => [
            '2FA' => ['old' => $lama['ga_secret'] ? 'Aktif' : 'Nonaktif', 'new' => $sesudah]
        ]], 'users', $id_user, $lama['username']);

        if (!$tercatat || $this->db->trans_status() === false) {
            $this->db->trans_rollback();

            return false;
        }

        return $this->db->trans_commit();
    }
}
