<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Activity_log_model extends CI_Model
{
    const LABEL_DOKUMEN = [
        'id_spk_budgeting' => 'Nomor SPK budgeting',
        'id_spk_penawaran' => 'Nomor SPK',
        'id_penawaran' => 'Nomor penawaran',
        'tipe' => 'Tipe',
        'deskripsi' => 'Deskripsi',
        'bank' => 'Bank',
        'bank_number' => 'Nomor rekening',
        'bank_account' => 'Nama rekening',
        'sts' => 'Status approval',
        'sts_req' => 'Status pengajuan',
        'sts_req_payment' => 'Diajukan ke pembayaran',
        'sts_reject' => 'Status penolakan',
        'sts_reject_manage' => 'Penolakan Direktur',
        'reject_reason' => 'Alasan ditolak'
    ];

    const NILAI_DOKUMEN = [
        'tipe' => ['1' => 'Subcont', '2' => 'Akomodasi', '3' => 'Others', '4' => 'Lab', '5' => 'Subcont Tenaga Ahli', '6' => 'Subcont Perusahaan'],
        'sts' => ['1' => 'Approved', '2' => 'Rejected'],
        'sts_req' => ['1' => 'Waiting Approval'],
        'sts_req_payment' => ['1' => 'Ya'],
        'sts_reject' => ['1' => 'Rejected'],
        'sts_reject_manage' => ['1' => 'Rejected'],
        'metode_pembayaran' => ['1' => 'Kasbon', '2' => 'Direct Payment', '3' => 'PO'],
        'return_status' => [
            'waiting_return' => 'Menunggu Pengembalian',
            'waiting_verification' => 'Menunggu Verifikasi',
            'completed' => 'Selesai'
        ]
    ];

    const UANG = ['harga_aktifitas', 'harga_ssc', 'harga_lab', 'grand_total', 'total_expense_report', 'total_kasbon', 'selisih', 'return_amount', 'transfer_jumlah', 'jumlah', 'total', 'nilai_disc', 'nominal_disc', 'subtotal', 'biaya_kirim', 'mandays_rate',
        'biaya_konsultasi', 'nilai_ppn', 'nilai_kontrak', 'biaya_subcont', 'biaya_akomodasi', 'biaya_others', 'biaya_tandem', 'biaya_lab', 'biaya_subcont_tenaga_ahli', 'biaya_subcont_perusahaan', 'nilai_kontrak_bersih', 'nominal_pemberi_informasi_1_komisi', 'nominal_pemberi_informasi_2_komisi', 'nominal_sales_1_komisi', 'nominal_sales_2_komisi'];

    /** Istilah layar per tabel. Field yang tidak terdaftar tampil dengan nama kolomnya. */
    const LABEL = [
        'kons_master_biaya' => [
            'nm_biaya' => 'Nama biaya',
            'tipe_biaya' => 'Tipe biaya',
            'no_coa' => 'Nomor COA',
            'nm_coa' => 'Nama COA'
        ],
        'kons_master_lab' => [
            'isu_lingkungan' => 'Isu lingkungan',
            'peraturan' => 'Peraturan',
            'waktu' => 'Waktu (jam)',
            'harga_ssc' => 'Harga SSC',
            'harga_lab' => 'Harga lab',
            'no_coa' => 'Nomor COA',
            'nm_coa' => 'Nama COA'
        ],
        'customer' => ['nm_customer' => 'Nama customer', 'bidang_usaha' => 'Bidang usaha', 'produk_jual' => 'Produk dijual', 'kredibilitas' => 'Kredibilitas', 'alamat' => 'Alamat', 'country_code' => 'Negara', 'provinsi' => 'Provinsi', 'kota' => 'Kota', 'kode_pos' => 'Kode pos', 'telpon' => 'Telepon', 'fax' => 'Fax', 'npwp' => 'NPWP', 'alamat_npwp' => 'Alamat NPWP', 'ktp' => 'KTP', 'alamat_ktp' => 'Alamat KTP', 'id_marketing' => 'Marketing', 'referensi' => 'Referensi', 'website' => 'Website', 'diskon_toko' => 'Diskon toko', 'sts_aktif' => 'Status'],
        'users' => ['username' => 'Username', 'email' => 'Email', 'nm_lengkap' => 'Nama lengkap', 'alamat' => 'Alamat', 'kota' => 'Kota', 'hp' => 'HP', 'st_aktif' => 'Status', 'kdcab' => 'Cabang', 'department_id' => 'Departemen', 'employee_id' => 'Karyawan'],
        'permissions' => ['nm_permission' => 'Nama izin', 'ket' => 'Keterangan', 'nm_menu' => 'Menu'],
        'menus' => ['title' => 'Judul', 'link' => 'Alamat', 'icon' => 'Ikon', 'target' => 'Target', 'group_menu' => 'Grup menu', 'parent_id' => 'ID induk', 'permission_id' => 'ID izin', 'status' => 'Status', 'order' => 'Urutan'],
        'visit_report_headers' => ['id_spk_penawaran' => 'Nomor SPK', 'company_name' => 'Perusahaan', 'project_name' => 'Project', 'visit_date' => 'Tanggal kunjungan', 'start_time' => 'Waktu mulai', 'finish_time' => 'Waktu selesai', 'consultant_name' => 'Konsultan', 'status' => 'Status'],
        'kons_master_konsultasi_header' => ['nm_paket' => 'Nama produk'],
        'kons_master_aktifitas' => ['nm_aktifitas' => 'Nama aktifitas', 'harga_aktifitas' => 'Harga', 'bobot' => 'Bobot', 'mandays' => 'Mandays', 'keterangan' => 'Keterangan'],
        'kons_kategori_paket' => ['kategori_paket' => 'Kategori paket'],
        'kons_master_tenaga_ahli' => ['nm_biaya' => 'Nama tenaga ahli', 'no_coa' => 'Nomor COA', 'nm_coa' => 'Nama COA'],
        'kons_master_subcont_perusahaan' => ['nm_biaya' => 'Nama subcont perusahaan', 'no_coa' => 'Nomor COA', 'nm_coa' => 'Nama COA'],
        'kons_tr_kasbon_project_header' => self::LABEL_DOKUMEN + [
            'tgl' => 'Tanggal',
            'grand_total' => 'Total pengajuan',
            'dokument_link' => 'Dokumen',
            'metode_pembayaran' => 'Metode pembayaran'
        ],
        'kons_tr_expense_report_project_header' => self::LABEL_DOKUMEN + [
            'id_header' => 'Nomor pengajuan',
            'total_expense_report' => 'Total expense',
            'total_kasbon' => 'Total kasbon',
            'selisih' => 'Selisih',
            'document_link' => 'Dokumen',
            'keterangan_kurang_bayar' => 'Keterangan kurang bayar',
            'keterangan_laporan' => 'Keterangan laporan',
            'id_bank' => 'ID bank perusahaan',
            'nm_bank' => 'Bank perusahaan',
            'flow_version' => 'Versi alur',
            'return_status' => 'Status pengembalian',
            'return_amount' => 'Nominal pengembalian',
            'return_bank_id' => 'ID bank pengembalian',
            'return_transfer_date' => 'Tanggal transfer pengembalian',
            'return_rejection_reason' => 'Alasan bukti ditolak',
            'return_journal_reference' => 'Nomor jurnal pengembalian'
        ],
        'kons_tr_kasbon_req_ovb' => self::LABEL_DOKUMEN,
        'kons_tr_spk_budgeting' => ['id_spk_budgeting' => 'Nomor budgeting', 'nm_customer' => 'Customer', 'alamat' => 'Alamat', 'no_npwp' => 'NPWP', 'nm_pic' => 'PIC', 'jabatan_pic' => 'Jabatan PIC', 'kontak_pic' => 'Kontak PIC', 'nm_project_leader' => 'Project Leader', 'nm_konsultan_1' => 'Konsultan 1', 'nm_konsultan_2' => 'Konsultan 2', 'total_mandays' => 'Total mandays', 'mandays_internal' => 'Mandays internal', 'mandays_tandem' => 'Mandays tandem', 'mandays_subcont' => 'Mandays subcont', 'biaya_konsultasi' => 'Biaya konsultasi', 'biaya_tandem' => 'Biaya tandem', 'biaya_subcont' => 'Biaya subcont', 'biaya_akomodasi' => 'Biaya akomodasi', 'biaya_others' => 'Biaya others', 'biaya_lab' => 'Biaya lab', 'biaya_subcont_tenaga_ahli' => 'Biaya subcont tenaga ahli', 'biaya_subcont_perusahaan' => 'Biaya subcont perusahaan', 'nilai_kontrak_bersih' => 'Nilai kontrak bersih', 'mandays_rate' => 'Mandays rate', 'ppn' => 'PPN', 'persen_ppn' => 'PPN (%)', 'nilai_ppn' => 'Nilai PPN', 'grand_total' => 'Grand total', 'sts' => 'Status budgeting', 'reject_reason' => 'Alasan ditolak'],
        'kons_tr_spk_penawaran' => ['id_penawaran' => 'Nomor penawaran', 'nm_customer' => 'Customer', 'address' => 'Alamat', 'npwp_cust' => 'NPWP', 'nm_pic' => 'PIC', 'tipe_informasi_awal' => 'Sumber informasi awal', 'detail_informasi_awal' => 'Detail informasi awal', 'tipe_info_awal_eks' => 'Sumber informasi eksternal', 'detail_info_awal_eks' => 'Detail informasi eksternal', 'cp_info_awal_eks' => 'Kontak informasi eksternal', 'waktu_from' => 'Waktu mulai', 'waktu_to' => 'Waktu selesai', 'nm_sales' => 'Sales', 'upload_proposal' => 'Proposal', 'nm_divisi' => 'Divisi', 'nm_project_leader' => 'Project Leader', 'nm_konsultan_1' => 'Konsultan 1', 'nm_konsultan_2' => 'Konsultan 2', 'nilai_kontrak' => 'Nilai kontrak', 'biaya_subcont' => 'Biaya subcont', 'biaya_akomodasi' => 'Biaya akomodasi', 'biaya_others' => 'Biaya others', 'biaya_tandem' => 'Biaya tandem', 'biaya_lab' => 'Biaya lab', 'biaya_subcont_tenaga_ahli' => 'Biaya subcont tenaga ahli', 'biaya_subcont_perusahaan' => 'Biaya subcont perusahaan', 'nilai_kontrak_bersih' => 'Nilai kontrak bersih', 'mandays_rate' => 'Mandays rate', 'total_mandays' => 'Total mandays', 'mandays_subcont' => 'Mandays subcont', 'mandays_internal' => 'Mandays internal', 'isu_khusus' => 'Isu khusus', 'sts_spk' => 'Status SPK', 'reject_reason' => 'Alasan ditolak', 'sendigs_hold' => 'Hold Sendigs', 'nm_pemberi_informasi_1_komisi' => 'Komisi Pemberi Informasi 1: nama', 'persen_pemberi_informasi_1_komisi' => 'Komisi Pemberi Informasi 1: persen', 'nominal_pemberi_informasi_1_komisi' => 'Komisi Pemberi Informasi 1: nominal', 'nm_pemberi_informasi_2_komisi' => 'Komisi Pemberi Informasi 2: nama', 'persen_pemberi_informasi_2_komisi' => 'Komisi Pemberi Informasi 2: persen', 'nominal_pemberi_informasi_2_komisi' => 'Komisi Pemberi Informasi 2: nominal', 'nm_sales_1_komisi' => 'Komisi Sales 1: nama', 'persen_sales_1_komisi' => 'Komisi Sales 1: persen', 'nominal_sales_1_komisi' => 'Komisi Sales 1: nominal', 'nm_sales_2_komisi' => 'Komisi Sales 2: nama', 'persen_sales_2_komisi' => 'Komisi Sales 2: persen', 'nominal_sales_2_komisi' => 'Komisi Sales 2: nominal', 'approval_sales_sts' => 'Persetujuan Sales', 'reject_sales_sts' => 'Penolakan Sales', 'reject_sales_reason' => 'Alasan ditolak Sales', 'approval_konsultan_1_sts' => 'Persetujuan Konsultan 1', 'reject_konsultan_1_sts' => 'Penolakan Konsultan 1', 'reject_konsultan_1_reason' => 'Alasan ditolak Konsultan 1', 'approval_konsultan_2_sts' => 'Persetujuan Konsultan 2', 'reject_konsultan_2_sts' => 'Penolakan Konsultan 2', 'reject_konsultan_2_reason' => 'Alasan ditolak Konsultan 2', 'approval_project_leader_sts' => 'Persetujuan Project Leader', 'reject_project_leader_sts' => 'Penolakan Project Leader', 'reject_project_leader_reason' => 'Alasan ditolak Project Leader', 'approval_level2_sts' => 'Persetujuan Direktur', 'reject_level2_reason' => 'Alasan ditolak Direktur', 'approval_manager_sales' => 'Persetujuan Manager Sales', 'reject_manager_sales_sts' => 'Penolakan Manager Sales', 'reject_manager_sales_reason' => 'Alasan ditolak Manager Sales'],
        'kons_tr_penawaran' => [
            'tipe_penawaran' => 'Tipe penawaran', 'tgl_quotation' => 'Tanggal penawaran', 'nm_pic' => 'PIC', 'address' => 'Alamat',
            'nm_divisi' => 'Divisi', 'nm_company' => 'Company', 'upload_proposal' => 'Proposal', 'upload_tahapan' => 'Tahapan',
            'upload_po' => 'PO', 'grand_total' => 'Grand total', 'sts_cust' => 'Status customer', 'sts_quot' => 'Status penawaran',
            'sts_deal' => 'Deal', 'revisi' => 'Revisi', 'reject_reason' => 'Alasan ditolak', 'ppn' => 'Include PPN',
            'persen_disc' => 'Diskon (%)', 'nilai_disc' => 'Nilai diskon', 'tipe_informasi_awal' => 'Sumber informasi awal',
            'detail_informasi_awal' => 'Detail informasi awal', 'total_mandays' => 'Total mandays', 'mandays_subcont' => 'Mandays subcont',
            'mandays_tandem' => 'Mandays tandem', 'mandays_internal' => 'Mandays internal', 'mandays_rate' => 'Mandays rate',
            'id_spk_penawaran' => 'Nomor SPK'
        ],
        'kons_tr_penawaran_non_konsultasi' => [
            'tgl_quotation' => 'Tanggal penawaran', 'nm_customer' => 'Customer', 'pic' => 'PIC', 'nm_pic_penawaran' => 'PIC penawaran',
            'nm_divisi' => 'Divisi', 'nm_company' => 'Company', 'address' => 'Alamat', 'tipe_informasi_awal' => 'Sumber informasi awal',
            'detail_informasi_awal' => 'Detail informasi awal', 'keterangan_penawaran' => 'Keterangan', 'subtotal' => 'Subtotal',
            'ppn' => 'PPN', 'persen_ppn' => 'PPN (%)', 'grand_total' => 'Grand total', 'dokumen_pendukung' => 'Dokumen pendukung',
            'sts_quot' => 'Status penawaran', 'reject_reason' => 'Alasan ditolak', 'sts_deal' => 'Deal', 'biaya_kirim' => 'Biaya kirim',
            'nominal_disc' => 'Nilai diskon', 'persen_disc' => 'Diskon (%)', 'sts_close' => 'Status close'
        ],
        'tr_pengembalian_expense' => [
            'no_doc' => 'Nomor dokumen',
            'transfer_coa_bank' => 'COA bank',
            'transfer_tanggal' => 'Tanggal transfer',
            'transfer_jumlah' => 'Jumlah transfer',
            'status' => 'Status',
            'jalur_pettycash' => 'Jalur petty cash',
            'id_expense_pettycash' => 'Nomor expense petty cash'
        ],
        'jurnal' => [
            'nomor_jv' => 'Nomor JV',
            'total' => 'Total debet'
        ]
    ];

    /** Arti kode per tabel dan kolom. */
    const NILAI = [
        'kons_master_biaya' => [
            'tipe_biaya' => ['1' => 'Akomodasi', '2' => 'Others']
        ],
        'customer' => ['sts_aktif' => ['Y' => 'Aktif', 'N' => 'Non-aktif']],
        'users' => ['st_aktif' => ['1' => 'Aktif', '0' => 'Non-aktif']],
        'menus' => ['status' => ['1' => 'Aktif', '0' => 'Non-aktif']],
        'visit_report_headers' => ['status' => ['draft' => 'Draf', 'final' => 'Final']],
        'kons_tr_kasbon_project_header' => self::NILAI_DOKUMEN,
        'kons_tr_expense_report_project_header' => self::NILAI_DOKUMEN,
        'kons_tr_kasbon_req_ovb' => self::NILAI_DOKUMEN,
        'kons_tr_spk_penawaran' => ['approval_sales_sts' => ['1' => 'Disetujui'], 'reject_sales_sts' => ['1' => 'Ditolak'], 'approval_konsultan_1_sts' => ['1' => 'Disetujui'], 'reject_konsultan_1_sts' => ['1' => 'Ditolak'], 'approval_konsultan_2_sts' => ['1' => 'Disetujui'], 'reject_konsultan_2_sts' => ['1' => 'Ditolak'], 'approval_project_leader_sts' => ['1' => 'Disetujui'], 'reject_project_leader_sts' => ['1' => 'Ditolak'], 'approval_level2_sts' => ['1' => 'Disetujui'], 'approval_manager_sales' => ['1' => 'Disetujui'], 'reject_manager_sales_sts' => ['1' => 'Ditolak'], 'sts_spk' => ['0' => 'Waiting Approval', '1' => 'Approved']],
        'kons_tr_spk_budgeting' => ['sts' => ['0' => 'Waiting Approval', '1' => 'Approved', '2' => 'Rejected']],
        // Kode status kedua jenis penawaran berkebalikan, mengikuti tulisan di layar masing-masing.
        'kons_tr_penawaran' => [
            'sts_quot' => ['0' => 'Rejected', '1' => 'Waiting Approval', '2' => 'Approved'],
            'sts_deal' => ['1' => 'Ya'], 'ppn' => ['0' => 'Tidak', '1' => 'Ya']
        ],
        'kons_tr_penawaran_non_konsultasi' => [
            'sts_quot' => ['0' => 'Waiting Approval', '1' => 'Approved', '2' => 'Rejected'],
            'sts_deal' => ['0' => 'Tidak', '1' => 'Ya']
        ],
        'tr_pengembalian_expense' => [
            'status' => ['0' => 'Menunggu Approval', '1' => 'Approved', '2' => 'Rejected']
        ]
    ];

    public function get_daftar(array $filter, $limit, $offset)
    {
        $this->terapkan_filter($filter);
        $total = $this->db->count_all_results('activity_logs l');

        $this->terapkan_filter($filter);
        $rows = $this->db->select('l.*, u.nm_lengkap, u.username')
            ->join('users u', 'u.id_user = l.created_by', 'left')
            ->order_by('l.id', 'desc')
            ->limit($limit, $offset)
            ->get('activity_logs l')
            ->result_array();

        return ['total' => (int) $total, 'data' => array_map([$this, 'format'], $rows)];
    }

    public function get_detail($id)
    {
        $row = $this->db->select('l.*, u.nm_lengkap, u.username')
            ->join('users u', 'u.id_user = l.created_by', 'left')
            ->where('l.id', $id)
            ->get('activity_logs l')
            ->row_array();

        return $row ? $this->format($row) : null;
    }

    public function get_pilihan_filter()
    {
        $kolom = function ($nama) {
            $rows = $this->db->distinct()->select($nama)->order_by($nama)->get('activity_logs')->result_array();
            return array_column($rows, $nama);
        };

        $users = $this->db->distinct()->select('l.created_by, u.nm_lengkap, u.username')
            ->join('users u', 'u.id_user = l.created_by', 'left')
            ->order_by('u.nm_lengkap')
            ->get('activity_logs l')
            ->result_array();

        $pengguna = [];
        foreach ($users as $user) {
            $pengguna[$user['created_by'] ?? 'sistem'] = $this->nama_pengguna($user);
        }

        return ['modul' => $kolom('module'), 'aksi' => $kolom('action'), 'pengguna' => $pengguna];
    }

    public function get_nama_ref($ref_table, $ref_id)
    {
        $row = $this->db->select('ref_no')
            ->where(['ref_table' => $ref_table, 'ref_id' => $ref_id])
            ->order_by('id', 'desc')
            ->limit(1)
            ->get('activity_logs')
            ->row();

        return ($row && $row->ref_no !== null) ? $row->ref_no : $ref_id;
    }

    private function terapkan_filter(array $f)
    {
        if ($f['ref_table'] !== '' && $f['ref_id'] !== '') {
            $this->db->where('l.ref_table', $f['ref_table'])->where('l.ref_id', $f['ref_id']);
        }
        if ($f['modul'] !== '') {
            $this->db->where('l.module', $f['modul']);
        }
        if ($f['aksi'] !== '') {
            $this->db->where('l.action', $f['aksi']);
        }
        if ($f['pengguna'] === 'sistem') {
            $this->db->where('l.created_by IS NULL', null, false);
        } elseif ($f['pengguna'] !== '') {
            $this->db->where('l.created_by', (int) $f['pengguna']);
        }

        // Rentang tanpa fungsi pada kolom, supaya indeks created_date terpakai.
        $dari = DateTime::createFromFormat('!Y-m-d', $f['dari']);
        if ($dari) {
            $this->db->where('l.created_date >=', $dari->format('Y-m-d H:i:s'));
        }
        $sampai = DateTime::createFromFormat('!Y-m-d', $f['sampai']);
        if ($sampai) {
            $this->db->where('l.created_date <', $sampai->modify('+1 day')->format('Y-m-d H:i:s'));
        }

        if ($f['cari'] !== '') {
            $this->db->group_start()
                ->like('l.ref_no', $f['cari'])
                ->or_like('l.description', $f['cari'])
                ->group_end();
        }
    }

    private function format(array $row)
    {
        return [
            'id' => (int) $row['id'],
            'waktu' => date('d-m-Y H:i', strtotime($row['created_date'])),
            'pengguna' => $this->nama_pengguna($row),
            'modul' => $row['module'],
            'aksi' => $row['action'],
            'ref_no' => $row['ref_no'] ?? $row['ref_id'] ?? '',
            'keterangan' => $row['description'],
            'ip' => $row['ip_address'] ?? '',
            'perubahan' => $this->perubahan($row)
        ];
    }

    private function nama_pengguna(array $row)
    {
        if ($row['created_by'] === null) {
            return 'Sistem';
        }

        return $row['nm_lengkap'] ?: ($row['username'] ?: 'Akun #' . $row['created_by']);
    }

    private function perubahan(array $row)
    {
        $data = json_decode($row['data'] ?? '', true);
        if (!is_array($data)) {
            return [];
        }

        // Enam jenis overbudget punya tabel sendiri dengan kolom yang sama.
        $tabel = preg_replace('/^(kons_tr_kasbon_req_ovb)_\w+_header$/', '$1', (string) $row['ref_table']);
        $old = $data['old'] ?? [];
        $new = $data['new'] ?? [];
        $hasil = [];

        foreach (array_keys($old + $new) as $field) {
            $hasil[] = [
                'label' => self::LABEL[$tabel][$field] ?? $field,
                'lama' => $this->nilai($tabel, $field, $old[$field] ?? null),
                'baru' => $this->nilai($tabel, $field, $new[$field] ?? null)
            ];
        }

        foreach ($data['detail_changes'] ?? [] as $label => $ubah) {
            $hasil[] = [
                'label' => $label,
                'lama' => $this->nilai($tabel, $label, $ubah['old'] ?? null),
                'baru' => $this->nilai($tabel, $label, $ubah['new'] ?? null)
            ];
        }

        return $hasil;
    }

    private function nilai($tabel, $field, $nilai)
    {
        if (is_array($nilai)) {
            return json_encode($nilai, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $nilai = (string) $nilai;

        if (in_array($field, self::UANG, true) && is_numeric($nilai)) {
            return number_format((float) $nilai, 2);
        }

        return self::NILAI[$tabel][$field][$nilai] ?? $nilai;
    }
}
