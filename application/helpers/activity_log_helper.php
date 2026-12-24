<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Pencatatan Activity Log (specs/docs/fr-nfr-activity-log.md).
 *
 * Panggil write_log() sebelum trans_commit(), supaya data dan catatannya
 * tersimpan atau batal bersama.
 */

if (!function_exists('write_log')) {
    /**
     * @param string      $module      Nama modul seperti di layar, mis. "Master Biaya"
     * @param string      $action      Tambah, Ubah, Hapus, Ajukan, Setujui, Tolak, Revisi, Bayar
     * @param string      $description Keterangan singkat
     * @param array|null  $data        ['old' => [...], 'new' => [...], 'detail_changes' => ['Label' => ['old' => , 'new' => ]]]
     * @param string|null $ref_table   Tabel asal
     * @param string|null $ref_id      Kunci utama data
     * @param string|null $ref_no      Nomor atau nama yang dikenal pengguna
     *
     * @return bool false bila catatan gagal disimpan
     */
    function write_log($module, $action, $description, $data = null, $ref_table = null, $ref_id = null, $ref_no = null)
    {
        $CI = &get_instance();

        if (is_array($data)) {
            $data = log_normalize($data);

            if ($action === 'Ubah' && empty($data)) {
                return true;
            }
        }

        $user_id = $CI->auth->user_id();
        $json = empty($data) ? null : json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($json === false) {
            return false;
        }

        return (bool) $CI->db->insert('activity_logs', [
            'module'       => $module,
            'action'       => $action,
            'description'  => mb_substr((string) $description, 0, 255),
            'ref_table'    => $ref_table,
            'ref_id'       => $ref_id === null ? null : (string) $ref_id,
            'ref_no'       => $ref_no === null ? null : mb_substr((string) $ref_no, 0, 100),
            'data'         => $json,
            'created_by'   => $user_id ? (int) $user_id : null,
            'created_date' => date('Y-m-d H:i:s'),
            'ip_address'   => $CI->input->ip_address()
        ]);
    }
}

if (!function_exists('log_normalize')) {
    /** Sisakan field yang berubah, buang kolom jejak, dan sembunyikan nilai rahasia. */
    function log_normalize(array $data)
    {
        $abaikan = [
            'id', 'input_by', 'input_date', 'created_by', 'created_date', 'created_on', 'created_at',
            'updated_by', 'updated_date', 'updated_at', 'modified_by', 'modified_on',
            'deleted_by', 'deleted_date', 'deleted_at',
            'approved_by', 'approved_date', 'approved_on', 'rejected_by', 'rejected_date'
        ];

        $old = isset($data['old']) ? (array) $data['old'] : [];
        $new = isset($data['new']) ? (array) $data['new'] : [];
        $hasil = [];

        // Pada Ubah, kolom yang tidak dikirim form tidak ikut berubah.
        $fields = ($old && $new) ? array_keys($new) : array_keys($old + $new);

        foreach ($fields as $field) {
            $lama = $old[$field] ?? null;
            $baru = $new[$field] ?? null;

            if (in_array(strtolower((string) $field), $abaikan, true) || log_same($lama, $baru)) {
                continue;
            }

            if ($old) {
                $hasil['old'][$field] = log_redact($field, $lama);
            }
            if ($new) {
                $hasil['new'][$field] = log_redact($field, $baru);
            }
        }

        foreach ($data['detail_changes'] ?? [] as $label => $ubah) {
            $lama = $ubah['old'] ?? null;
            $baru = $ubah['new'] ?? null;

            if (!log_same($lama, $baru)) {
                $hasil['detail_changes'][$label] = [
                    'old' => log_redact($label, $lama),
                    'new' => log_redact($label, $baru)
                ];
            }
        }

        return $hasil;
    }
}

if (!function_exists('log_same')) {
    /** NULL sama dengan teks kosong, dan 0 sama dengan 0.00. Kode seperti 007 tetap dibaca sebagai teks. */
    function log_same($a, $b)
    {
        $rapikan = function ($nilai) {
            if (is_array($nilai) || is_object($nilai)) {
                return json_encode($nilai);
            }

            $nilai = (string) $nilai;
            if (preg_match('/^(-?)(0|[1-9]\d*)\.(\d+)$/', $nilai, $m)) {
                $desimal = rtrim($m[3], '0');
                $nilai = $m[1] . $m[2] . ($desimal === '' ? '' : '.' . $desimal);
            }

            return $nilai === '-0' ? '0' : $nilai;
        };

        return $rapikan($a) === $rapikan($b);
    }
}

if (!function_exists('log_redact')) {
    function log_redact($field, $nilai)
    {
        // Hanya nama kolom. Nama item seperti "Item: Token listrik" tetap tampil.
        return preg_match('/^\w*(password|secret|token)\w*$/i', (string) $field) ? '[disembunyikan]' : $nilai;
    }
}

if (!function_exists('log_perubahan')) {
    /**
     * Catat selisih antara keadaan sebelum ($lama dari log_snapshot) dan keadaan sekarang.
     * Bila insert log gagal, trans_status() menjadi false sehingga pemanggil melakukan rollback.
     */
    function log_perubahan($module, $action, $description, $jenis, $id, $lama = null, array $tambahan = [])
    {
        $baru = $action === 'Hapus' ? null : log_snapshot($jenis, $id);
        $acuan = $baru ?: $lama;

        if (!$acuan) {
            return true;
        }

        $rinci_lama = $lama['rinci'] ?? [];
        $rinci_baru = $baru['rinci'] ?? [];
        $ubah = [];
        foreach (array_keys($rinci_lama + $rinci_baru) as $label) {
            $ubah[$label] = ['old' => $rinci_lama[$label] ?? null, 'new' => $rinci_baru[$label] ?? null];
        }
        $ubah += $tambahan;

        return write_log($module, $action, $description, [
            'old' => $lama['isi'] ?? [],
            'new' => $baru['isi'] ?? [],
            'detail_changes' => $ubah
        ], $acuan['tabel'], $id, $acuan['nomor']);
    }
}

if (!function_exists('log_awal')) {
    /**
     * Cara "log dulu" untuk tabel MyISAM yang tidak bisa dibatalkan (LOG4-NFR-02):
     * baris log disisipkan sebelum data ditulis, lalu dilengkapi log_selesai().
     * Panggil di luar transaksi, supaya baris ini tidak ikut batal saat datanya tetap tertulis.
     *
     * @return int|false ID baris log, atau false. Bila false, data jangan ditulis.
     */
    function log_awal($module, $action, $description, $ref_table, $ref_id = null, $ref_no = null)
    {
        return write_log($module, $action, $description, null, $ref_table, $ref_id, $ref_no) ? (int) get_instance()->db->insert_id() : false;
    }
}

if (!function_exists('log_selesai')) {
    /**
     * Lengkapi baris dari log_awal() dengan selisih sebelum dan sesudah. Baris dibuang bila data ternyata tidak berubah.
     *
     * @param int        $log_id
     * @param array|null $lama   log_snapshot() sebelum ditulis
     * @param array|null $baru   log_snapshot() sesudah ditulis
     * @param mixed      $ref_id diisi bila ID baru diketahui sesudah insert
     */
    function log_selesai($log_id, $lama, $baru, $ref_id = null)
    {
        $db = get_instance()->db;
        $rinci_lama = $lama['rinci'] ?? [];
        $rinci_baru = $baru['rinci'] ?? [];
        $ubah = [];
        foreach (array_keys($rinci_lama + $rinci_baru) as $label) {
            $ubah[$label] = ['old' => $rinci_lama[$label] ?? null, 'new' => $rinci_baru[$label] ?? null];
        }
        $data = log_normalize(['old' => $lama['isi'] ?? [], 'new' => $baru['isi'] ?? [], 'detail_changes' => $ubah]);

        if (empty($data)) {
            return $db->delete('activity_logs', ['id' => $log_id]);
        }

        $isi = ['data' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)];
        if ($ref_id !== null) {
            $isi['ref_id'] = (string) $ref_id;
        }
        $nomor = $baru['nomor'] ?? ($lama['nomor'] ?? null);
        if ($nomor !== null) {
            $isi['ref_no'] = mb_substr((string) $nomor, 0, 100);
        }

        return $db->update('activity_logs', $isi, ['id' => $log_id]);
    }
}

if (!function_exists('log_panggilan_langsung')) {
    /** Fungsi hapus yang juga dipanggil dari dalam controller hanya dicatat bila dibuka lewat alamatnya sendiri. */
    function log_panggilan_langsung($fungsi)
    {
        $router = get_instance()->router ?? null;

        return $router !== null && strcasecmp($router->fetch_method(), $fungsi) === 0;
    }
}

if (!function_exists('log_snapshot')) {
    /**
     * Isi satu dokumen beserta rinciannya, atau null bila tidak ada.
     *
     * @param string $jenis kasbon, overbudget, expense, request_payment, pengembalian, penawaran, penawaran_non, spk, customer, produk, aktifitas, aktifitas_pakai, kategori, user, user_akses, izin, menu, laporan, atau budgeting (id = nomor SPK)
     *
     * @return array|null ['tabel' => , 'nomor' => , 'isi' => header, 'rinci' => ['Item: Hotel' => '2 x 500,000.00 = 1,000,000.00']]
     */
    function log_snapshot($jenis, $id)
    {
        $db = get_instance()->db;
        $id = (string) $id;
        $bagian = [1 => 'subcont', 'akomodasi', 'others', 'lab', 'subcont_tenaga_ahli', 'subcont_perusahaan'];
        $baris = function ($tabel, $where) use ($db) {
            return $db->get_where($tabel, $where)->row_array();
        };
        $semua = function ($tabel, $where) use ($db) {
            return $db->order_by('id')->get_where($tabel, $where)->result_array();
        };
        $rinci = [];

        switch ($jenis) {
            case 'kasbon':
                $tabel = 'kons_tr_kasbon_project_header';
                $isi = $baris($tabel, ['id' => $id]);
                if (!$isi) {
                    return null;
                }
                if (isset($bagian[$isi['tipe']])) {
                    foreach ($semua('kons_tr_kasbon_project_' . $bagian[$isi['tipe']], ['id_header' => $id]) as $item) {
                        log_item($rinci, $item['nm_item'] ?? $item['nm_aktifitas'] ?? '', $item['qty_pengajuan'], $item['nominal_pengajuan']);
                    }
                }
                $rinci['Bukti penggunaan'] = log_berkas($semua('kons_tr_kasbon_project_bukti_penggunaan', ['id_header_kasbon' => $id]), 'upload_file');
                $rinci += log_status_bayar($id);
                break;

            case 'expense':
                $tabel = 'kons_tr_expense_report_project_header';
                $isi = $baris($tabel, ['id' => $id]);
                if (!$isi) {
                    return null;
                }
                $nama = log_nama_item_kasbon($isi['id_header']);
                foreach ($semua('kons_tr_expense_report_project_detail', ['id_header_expense' => $id]) as $item) {
                    log_item($rinci, $nama[$item['id_detail_kasbon']] ?? 'Rincian ' . $item['id_detail_kasbon'],
                        $item['qty_expense'], $item['nominal_expense'], $item['keterangan']);
                }
                $rinci['Bukti penggunaan'] = log_berkas($semua('kons_tr_bukti_penggunaan_expense', ['id_header_expense' => $id]), 'upload_file');
                $rinci['Bukti pengembalian'] = log_berkas($semua('kons_tr_expense_report_bukti_pengembalian', ['id_header_expense' => $id]), 'document_link');

                $kembali = $db->get_where('kons_tr_expense_project_return', ['expense_id' => $id])->row_array();
                if ($kembali) {
                    $isi += [
                        'return_status' => $kembali['status'],
                        'return_amount' => $kembali['amount'],
                        'return_bank_id' => $kembali['bank_id'],
                        'return_transfer_date' => $kembali['transfer_date'],
                        'return_rejection_reason' => $kembali['rejection_reason'],
                        'return_journal_reference' => $kembali['journal_reference']
                    ];
                }
                $rinci += log_status_bayar($id);
                break;

            case 'overbudget':
                foreach ($bagian as $suffix) {
                    $tabel = 'kons_tr_kasbon_req_ovb_' . $suffix . '_header';
                    $isi = $baris($tabel, ['id_request_ovb' => $id]);
                    if ($isi) {
                        break;
                    }
                }
                if (!$isi) {
                    return null;
                }
                foreach ($semua('kons_tr_kasbon_req_ovb_' . $suffix . '_detail', ['id_request_ovb' => $id]) as $item) {
                    log_item($rinci, $item['nm_item'] ?? $item['nm_aktifitas'] ?? '', $item['qty_budget_tambahan'], $item['budget_tambahan'], $item['reason']);
                }
                break;

            case 'request_payment':
                $tabel = 'request_payment';
                $isi = $baris($tabel, ['no_doc' => $id]);
                if (!$isi) {
                    // Pembayaran tertentu tidak punya baris pengajuan, hanya baris pembayaran.
                    $tabel = 'payment_approve';
                    $isi = $baris($tabel, ['no_doc' => $id]);
                }
                if (!$isi) {
                    return null;
                }
                // Status sudah tercakup di rincian, dengan istilah yang sama untuk semua dokumen.
                unset($isi['status'], $isi['app_checker'], $isi['app_checker_by'], $isi['app_checker_date'], $isi['pay_by'], $isi['pay_on']);
                $rinci = log_status_bayar($id);
                break;

            case 'pengembalian':
                $tabel = 'tr_pengembalian_expense';
                $isi = $baris($tabel, ['id' => $id]);
                if (!$isi) {
                    return null;
                }
                unset($isi['app_by'], $isi['app_date'], $isi['reject_by'], $isi['reject_date']);
                break;

            case 'penawaran':
                $tabel = 'kons_tr_penawaran';
                $isi = $baris($tabel, ['id_quotation' => $id]);
                if (!$isi) {
                    return null;
                }
                $rinci = log_rinci_penawaran($isi);
                $isi['detail_informasi_awal'] = log_nama_sumber($isi['tipe_informasi_awal'], $isi['detail_informasi_awal']);
                // Kolom ID sudah diganti nama di rincian; nama di header tidak diisi form.
                unset($isi['id_quotation'], $isi['id_customer'], $isi['id_marketing'], $isi['id_paket'], $isi['id_divisi'],
                    $isi['id_pic'], $isi['company'], $isi['nm_customer'], $isi['nm_marketing'], $isi['nm_paket'],
                    $isi['nm_divisi'], $isi['nm_company']);
                break;

            case 'penawaran_non':
                $tabel = 'kons_tr_penawaran_non_konsultasi';
                $isi = $baris($tabel, ['id_penawaran' => $id]);
                if (!$isi) {
                    return null;
                }
                foreach ($semua('kons_tr_detail_penawaran_non_konsultasi', ['id_header' => $id]) as $item) {
                    log_item($rinci, $item['nm_item'], $item['qty'], $item['harga']);
                }
                unset($isi['id_penawaran'], $isi['id_customer'], $isi['id_divisi'], $isi['id_company'], $isi['pic_penawaran']);
                break;

            case 'spk':
                $tabel = 'kons_tr_spk_penawaran';
                $isi = $baris($tabel, ['id_spk_penawaran' => $id]);
                if (!$isi) {
                    return null;
                }
                $angka = function ($nilai) {
                    return number_format((float) $nilai, 2);
                };
                $nama = function ($t, $where, $kolom, $cadangan) use ($baris) {
                    $row = $baris($t, $where);
                    return $row[$kolom] ?? (string) $cadangan;
                };
                // SPK tidak selalu menyimpan company; bila kosong, company penawarannya yang dipakai.
                $company = $isi['id_company'] ?: $nama('kons_tr_penawaran', ['id_quotation' => $isi['id_penawaran']], 'company', '');
                $rinci['Company'] = $isi['nm_company'] ?: $nama('kons_tr_company', ['id' => $company], 'nm_company', $company);
                $paket = $isi['nm_project'] ?: log_nama_paket($isi['id_project']);
                $rinci['Paket konsultasi'] = (string) $paket;

                $tambah = function ($label, $nilai) use (&$rinci) {
                    for ($n = 2, $kunci = $label; isset($rinci[$kunci]); $n++) {
                        $kunci = $label . ' (' . $n . ')';
                    }
                    $rinci[$kunci] = $nilai;
                };
                foreach ($semua('kons_tr_spk_aktifitas', ['id_spk_penawaran' => $id]) as $item) {
                    $tambah('Aktifitas: ' . $item['nm_aktifitas'], $angka($item['mandays']) . ' mandays x ' . $angka($item['mandays_rate']) . ', harga ' . $angka($item['harga_aktifitas']));
                }
                foreach ($semua('kons_tr_spk_penawaran_subcont', ['id_spk_penawaran' => $id]) as $item) {
                    $tambah('Subcont: ' . $item['nm_aktifitas'], $angka($item['mandays_subcont']) . ' mandays x ' . $angka($item['price_subcont']) . ' = ' . $angka($item['total_subcont']));
                }
                foreach ($semua('kons_tr_spk_penawaran_payment', ['id_spk_penawaran' => $id]) as $item) {
                    $ket = trim((string) $item['desc_payment']);
                    $tambah('Termin: ' . $item['term_payment'], $angka($item['persen_payment']) . '% = ' . $angka($item['nominal_payment']) . ($ket === '' ? '' : ' (' . $ket . ')'));
                }

                $isi['detail_informasi_awal'] = log_nama_sumber($isi['tipe_informasi_awal'], $isi['detail_informasi_awal']);
                // Kolom jejak (tanggal dan pelaku) sudah ada di catatan log; ID sudah diwakili namanya.
                foreach (array_keys($isi) as $kolom) {
                    if (preg_match('/(_date|_by)$/', $kolom)) {
                        unset($isi[$kolom]);
                    }
                }
                unset($isi['id_spk_penawaran'], $isi['id_customer'], $isi['id_sales'], $isi['id_project'], $isi['id_divisi'],
                    $isi['id_project_leader'], $isi['id_konsultan_1'], $isi['id_konsultan_2'], $isi['id_company'],
                    $isi['nm_company'], $isi['nm_project']);
                break;

            case 'budgeting':
                // Simpan ulang membuat ID budgeting baru, jadi dokumennya dikenali lewat nomor SPK.
                $tabel = 'kons_tr_spk_budgeting';
                $isi = $db->order_by('create_date', 'desc')->limit(1)->get_where($tabel, ['id_spk_penawaran' => $id])->row_array();
                if (!$isi) {
                    return null;
                }
                foreach ($semua('kons_tr_spk_budgeting_aktifitas', ['id_spk_budgeting' => $isi['id_spk_budgeting']]) as $item) {
                    log_item($rinci, $item['nm_aktifitas'], $item['mandays_final'], $item['mandays_rate_final'], '', 'Aktifitas');
                }
                $jenis = ['akomodasi' => 'Akomodasi', 'others' => 'Others', 'lab' => 'Lab',
                    'subcont_tenaga_ahli' => 'Subcont Tenaga Ahli', 'subcont_perusahaan' => 'Subcont Perusahaan'];
                foreach ($jenis as $suffix => $judul) {
                    foreach ($semua('kons_tr_spk_budgeting_' . $suffix, ['id_spk_budgeting' => $isi['id_spk_budgeting']]) as $item) {
                        log_item($rinci, $item['nm_item'], $item['qty_final'], $item['price_unit_final'], '', $judul);
                    }
                }
                $rinci['Paket konsultasi'] = (string) ($isi['nm_project'] ?: log_nama_paket($isi['id_project']));
                // Kolom _before, _after, dan _result hanya turunan hitungan form.
                foreach (array_keys($isi) as $kolom) {
                    if (preg_match('/(_date|_by|_before|_after|_result)$/', $kolom) || preg_match('/^id_(?!spk_budgeting)/', $kolom)) {
                        unset($isi[$kolom]);
                    }
                }
                unset($isi['nm_project']);
                break;

            // Akun: hanya kolom yang tampil di form. Password dan kunci 2FA tidak pernah dibaca ke log.
            case 'user':
                $isi = $baris('users', ['id_user' => $id, 'deleted' => 0]);
                if (!$isi) {
                    return null;
                }
                $nomor = $isi['username'];
                $isi = array_intersect_key($isi, array_flip(['username', 'email', 'nm_lengkap', 'alamat', 'kota', 'hp', 'st_aktif', 'kdcab', 'department_id', 'employee_id']));
                foreach (['department_id' => 'divisions', 'employee_id' => 'employees'] as $kolom => $tabelHr) {
                    if (!empty($isi[$kolom])) {
                        $row = $db->select('name')->get_where(DBHR . '.' . $tabelHr, ['id' => $isi[$kolom]])->row_array();
                        $isi[$kolom] = $row['name'] ?? $isi[$kolom];
                    }
                }
                return ['tabel' => 'users', 'nomor' => $nomor, 'isi' => $isi, 'rinci' => []];

            case 'user_akses':
                $user = $baris('users', ['id_user' => $id]);
                if (!$user) {
                    return null;
                }
                $izin = $db->select('p.id_permission, p.nm_permission')->from('user_permissions u')
                    ->join('permissions p', 'p.id_permission = u.id_permission', 'left')->where('u.id_user', $id)
                    ->order_by('p.nm_permission')->get()->result_array();
                foreach ($izin as $i) {
                    $rinci[$i['nm_permission'] ?: 'Izin #' . $i['id_permission']] = 'Diberikan';
                }
                return ['tabel' => 'users', 'nomor' => $user['username'], 'isi' => [], 'rinci' => $rinci];

            case 'izin':
                $isi = $baris('permissions', ['id_permission' => $id]);
                if (!$isi) {
                    return null;
                }
                return ['tabel' => 'permissions', 'nomor' => $isi['nm_permission'], 'isi' => array_intersect_key($isi, array_flip(['nm_permission', 'ket', 'nm_menu'])), 'rinci' => []];

            case 'menu':
                $isi = $baris('menus', ['id' => $id]);
                if (!$isi) {
                    return null;
                }
                foreach ($db->order_by('id_permission')->get_where('permissions', ['id_menu' => $id])->result_array() as $p) {
                    $rinci['Izin: ' . $p['nm_permission']] = 'Ada';
                }
                return ['tabel' => 'menus', 'nomor' => $isi['title'], 'isi' => array_intersect_key($isi, array_flip(['title', 'link', 'icon', 'target', 'group_menu', 'parent_id', 'permission_id', 'status', 'order'])), 'rinci' => $rinci];

            // id = kunci utama visit_report_headers. Rincian diberi nomor urut karena ID-nya berganti setiap disimpan ulang.
            case 'laporan':
                $isi = $baris('visit_report_headers', ['id' => $id]);
                if (!$isi) {
                    return null;
                }
                $n = 0;
                $kegiatan = [];
                foreach ($db->order_by('sort_order')->order_by('id')->get_where('visit_report_activities', ['report_id' => $id])->result_array() as $a) {
                    $rinci['Kegiatan ' . ++$n] = $a['activity_name'];
                    $kegiatan[$a['id']] = $a['activity_name'];
                }
                $n = 0;
                foreach ($semua('visit_report_action_plans', ['report_id' => $id]) as $a) {
                    $rinci['Action plan ' . ++$n] = '[' . ($kegiatan[$a['activity_id']] ?? '-') . '] ' . $a['description'] . ', PIC ' . $a['pic'] . ', ' . $a['due_date'] . ', ' . $a['status'];
                }
                $n = 0;
                foreach ($db->order_by('sort_order')->order_by('id')->get_where('visit_report_improvements', ['report_id' => $id])->result_array() as $a) {
                    $rinci['Improvement ' . ++$n] = $a['potensi_improvement'] . '; hasil: ' . $a['hasil_improvement'] . '; ' . $a['status'];
                }
                return [
                    'tabel' => 'visit_report_headers',
                    'nomor' => $isi['report_id'],
                    'isi' => array_intersect_key($isi, array_flip(['id_spk_penawaran', 'company_name', 'project_name', 'visit_date', 'start_time', 'finish_time', 'consultant_name', 'status'])),
                    'rinci' => $rinci
                ];

            // Data master MyISAM: yang sudah dihapus dianggap tidak ada.
            case 'produk':
                $isi = $baris('kons_master_konsultasi_header', ['id_konsultasi_h' => $id, 'deleted_by' => null]);
                if (!$isi) {
                    return null;
                }
                foreach ($db->order_by('tahapan')->get_where('kons_master_konsultasi_detail', ['id_konsultasi_h' => $id, 'deleted_by' => null])->result_array() as $d) {
                    $label = 'Aktifitas: ' . $d['nm_aktifitas'];
                    for ($n = 2; isset($rinci[$label]); $n++) {
                        $label = 'Aktifitas: ' . $d['nm_aktifitas'] . ' (' . $n . ')';
                    }
                    $rinci[$label] = 'Harga ' . number_format((float) $d['harga_aktifitas'], 2) . ', bobot ' . (float) $d['bobot'] . ', mandays ' . (float) $d['mandays'];
                }
                return ['tabel' => 'kons_master_konsultasi_header', 'nomor' => $isi['nm_paket'], 'isi' => ['nm_paket' => $isi['nm_paket']], 'rinci' => $rinci];

            case 'aktifitas':
            case 'aktifitas_pakai':
                $isi = $baris('kons_master_aktifitas', ['id_aktifitas' => $id, 'deleted_by' => null]);
                if (!$isi) {
                    return null;
                }
                foreach ($db->order_by('id_chk_point')->get_where('kons_master_check_point', ['id_aktifitas' => $id])->result_array() as $c) {
                    $rinci['Check point #' . $c['id_chk_point']] = $c['nm_chk_point'];
                }
                // Mengubah aktifitas ikut mengubah harga dan mandays di produk yang memakainya.
                if ($jenis === 'aktifitas_pakai') {
                    foreach ($db->order_by('id_konsultasi_d')->get_where('kons_master_konsultasi_detail', ['id_aktifitas' => $id, 'deleted_by' => null])->result_array() as $d) {
                        $rinci['Di produk ' . $d['id_konsultasi_h'] . ' #' . $d['id_konsultasi_d']] = 'Harga ' . number_format((float) $d['harga_aktifitas'], 2) . ', mandays ' . (float) $d['mandays'];
                    }
                }
                return [
                    'tabel' => 'kons_master_aktifitas',
                    'nomor' => $isi['nm_aktifitas'],
                    'isi' => array_intersect_key($isi, array_flip(['nm_aktifitas', 'harga_aktifitas', 'bobot', 'mandays', 'keterangan'])),
                    'rinci' => $rinci
                ];

            case 'kategori':
                $isi = $baris('kons_kategori_paket', ['id_kategori_paket' => $id, 'deleted_by' => null]);
                if (!$isi) {
                    return null;
                }
                return ['tabel' => 'kons_kategori_paket', 'nomor' => $isi['kategori_paket'], 'isi' => ['kategori_paket' => $isi['kategori_paket']], 'rinci' => []];

            case 'customer':
                $tabel = 'customer';
                $isi = $baris($tabel, ['id_customer' => $id]);
                if (!$isi) {
                    return null;
                }
                $nama = function ($t, array $where, $kolom) use ($baris) {
                    $row = $baris($t, $where);
                    return $row[$kolom] ?? '';
                };
                $pic = $baris('customer_pic', ['id_pic' => $isi['id_pic']]) ?: [];
                foreach (['nm_pic' => 'PIC: nama', 'divisi' => 'PIC: divisi', 'hp' => 'PIC: HP', 'email_pic' => 'PIC: email'] as $kolom => $label) {
                    $rinci[$label] = $pic[$kolom] ?? '';
                }
                // Setiap simpan menambah baris referensi; yang ditampilkan layar adalah yang terbaru.
                $ref = $db->order_by('id_reff', 'desc')->limit(1)->get_where('customer_referensi', ['id_customer' => $id])->row_array() ?: [];
                foreach (['reference_by' => 'Referensi: dari', 'reference_name' => 'Referensi: nama', 'reference_phone' => 'Referensi: telepon'] as $kolom => $label) {
                    $rinci[$label] = $ref[$kolom] ?? '';
                }
                foreach ($semua('customer_address_invoice', ['id_customer' => $id, 'deleted_date' => null]) as $a) {
                    $rinci['Alamat tagihan #' . $a['id']] = $a['invoice_address'];
                }
                // ID diganti nama seperti yang tampil di form.
                $isi['bidang_usaha'] = $nama('bidang_usaha', ['id_bidang_usaha' => $isi['bidang_usaha']], 'bidang_usaha');
                $isi['country_code'] = $nama('country', ['country_code' => $isi['country_code']], 'country_name') ?: $isi['country_code'];
                $isi['provinsi'] = $nama('provinsi', ['id_prov' => $isi['provinsi']], 'nama');
                $isi['kota'] = $nama('kabupaten', ['id_kab' => $isi['kota']], 'nama');
                $isi['id_marketing'] = $nama('employee', ['id' => $isi['id_marketing']], 'nm_karyawan') ?: $isi['id_marketing'];
                unset($isi['id_customer'], $isi['id_pic'], $isi['kdcab'], $isi['deleted'], $isi['total_poin'], $isi['coa_deffered']);
                break;

            default:
                throw new InvalidArgumentException('Jenis dokumen log tidak dikenal: ' . $jenis);
        }

        // Pemohon bisa diganti saat edit, sedangkan created_by diabaikan log_normalize().
        if ($jenis === 'kasbon' || $jenis === 'expense') {
            $user = $baris('users', ['id_user' => $isi['created_by']]);
            $rinci['Pemohon'] = $user['nm_lengkap'] ?? $isi['created_by'];
        }

        return [
            'tabel' => $tabel,
            'nomor' => $jenis === 'customer' ? $isi['nm_customer'] : ($isi['no_doc'] ?? $id),
            'isi' => $isi,
            'rinci' => $rinci
        ];
    }
}

if (!function_exists('log_nama_item_kasbon')) {
    /**
     * Nama item satu pengajuan, dengan kunci yang sama dengan id_detail_kasbon di Expense Report:
     * ID baris budget untuk item biasa, ID item pengajuan untuk item tambahan.
     * Aturannya mengikuti Expense_project_settlement::items().
     */
    function log_nama_item_kasbon($id_kasbon)
    {
        $db = get_instance()->db;
        $spek = [
            '1' => ['subcont', 'aktifitas', 'aktifitas'],
            '2' => ['akomodasi', 'akomodasi', 'akomodasi'],
            '3' => ['others', 'others', 'others'],
            '4' => ['lab', 'lab', 'lab'],
            '5' => ['subcont_tenaga_ahli', 'subcont', 'subcont_tenaga_ahli'],
            '6' => ['subcont_perusahaan', 'subcont', 'subcont_perusahaan']
        ];
        $kasbon = $db->get_where('kons_tr_kasbon_project_header', ['id' => $id_kasbon])->row_array();
        if (!$kasbon || !isset($spek[$kasbon['tipe']])) {
            return [];
        }

        list($suffix, $kunci, $budget) = $spek[$kasbon['tipe']];
        $nama = [];
        foreach ($db->get_where('kons_tr_kasbon_project_' . $suffix, ['id_header' => $id_kasbon])->result_array() as $item) {
            $id = $item['id_' . $kunci];
            if (empty($item['custom_' . $suffix])) {
                $baris = $db->get_where('kons_tr_spk_budgeting_' . $budget,
                    ['id_spk_budgeting' => $kasbon['id_spk_budgeting'], 'id_' . $kunci => $id])->row_array();
                $id = $baris['id'] ?? $id;
            }
            $nama[$id] = $item['nm_item'] ?? $item['nm_aktifitas'] ?? '';
        }

        return $nama;
    }
}

if (!function_exists('log_item')) {
    /** Tambah satu baris rincian. Nama yang sama diberi nomor supaya tidak saling menimpa. */
    function log_item(array &$rinci, $nama, $qty, $nominal, $keterangan = '', $kelompok = 'Item')
    {
        $label = $kelompok . ': ' . trim((string) $nama);
        $kunci = $label;
        for ($n = 2; isset($rinci[$kunci]); $n++) {
            $kunci = $label . ' (' . $n . ')';
        }

        $jumlah = rtrim(rtrim(number_format((float) $qty, 2), '0'), '.');
        $nilai = $jumlah . ' x ' . number_format((float) $nominal, 2) . ' = ' . number_format((float) $qty * (float) $nominal, 2);
        $keterangan = trim((string) $keterangan);

        $rinci[$kunci] = $keterangan === '' ? $nilai : $nilai . ' (' . $keterangan . ')';
    }
}

if (!function_exists('log_nama_paket')) {
    /** Nama paket disimpan di header konsultasi; master paket hanya cadangan. */
    function log_nama_paket($id)
    {
        if ($id === null || $id === '') {
            return '';
        }
        $db = get_instance()->db;
        $header = $db->get_where('kons_master_konsultasi_header', ['id_konsultasi_h' => $id])->row_array();
        if (!empty($header['nm_paket'])) {
            return $header['nm_paket'];
        }
        $paket = $header ? $db->get_where('kons_master_paket', ['id_paket' => $header['id_paket']])->row_array() : null;

        return $paket['nm_paket'] ?? $id;
    }
}

if (!function_exists('log_nama_sumber')) {
    /** Sumber informasi Sales dan Others menyimpan ID karyawan; namanya dari akun lokal bila ada. */
    function log_nama_sumber($tipe, $detail)
    {
        if (!in_array($tipe, ['Sales', 'Others'], true) || (string) $detail === '') {
            return $detail;
        }
        $user = get_instance()->db->get_where('users', ['employee_id' => $detail])->row_array();

        return $user['nm_lengkap'] ?? $detail;
    }
}

if (!function_exists('log_rinci_penawaran')) {
    /** Rincian penawaran konsultasi. Baris rincian hanya menyimpan ID master, jadi namanya dicari di sini. */
    function log_rinci_penawaran(array $header)
    {
        $db = get_instance()->db;
        $id = $header['id_quotation'];
        $nama = function ($tabel, $kunci, $nilai, $kolom) use ($db) {
            if ($nilai === null || $nilai === '') {
                return '';
            }
            $row = $db->get_where($tabel, [$kunci => $nilai])->row_array();
            return $row[$kolom] ?? $nilai;
        };
        $angka = function ($nilai) {
            return rtrim(rtrim(number_format((float) $nilai, 2), '0'), '.');
        };

        $paket = log_nama_paket($header['id_paket']);
        // Nama marketing diambil dari akun lokal; database HR ada di server lain, jadi
        // divisi tampil sebagai kode bila namanya tidak ikut tersimpan.
        $rinci = [
            'Company' => $nama('kons_tr_company', 'id', $header['company'], 'nm_company'),
            'Divisi' => $header['nm_divisi'] ?: (string) $header['id_divisi'],
            'Customer' => $nama('customer', 'id_customer', $header['id_customer'], 'nm_customer'),
            'Marketing' => $nama('users', 'employee_id', $header['id_marketing'], 'nm_lengkap'),
            'Paket konsultasi' => $paket
        ];

        foreach ($db->order_by('id')->get_where('kons_tr_penawaran_aktifitas', ['id_penawaran' => $id])->result_array() as $item) {
            $label = 'Aktifitas: ' . $nama('kons_master_aktifitas', 'id_aktifitas', $item['id_aktifitas'], 'nm_aktifitas');
            for ($n = 2, $kunci = $label; isset($rinci[$kunci]); $n++) {
                $kunci = $label . ' (' . $n . ')';
            }
            $nilai = $angka($item['mandays']) . ' mandays x ' . number_format((float) $item['mandays_rate'], 2) . ', harga ' . number_format((float) $item['harga_aktifitas'], 2);
            foreach (['tandem' => 'Tandem', 'subcont' => 'Subcont'] as $jenis => $judul) {
                if ((float) $item['mandays_' . $jenis] > 0) {
                    $nilai .= '; ' . $judul . ' ' . $angka($item['mandays_' . $jenis]) . ' x ' . number_format((float) $item['mandays_rate_' . $jenis], 2);
                }
            }
            $rinci[$kunci] = $nilai;
        }

        $jenis = [
            'akomodasi' => ['Akomodasi', 'kons_master_biaya', 'nm_biaya'],
            'others' => ['Others', 'kons_master_biaya', 'nm_biaya'],
            'lab' => ['Lab', 'kons_master_lab', 'isu_lingkungan'],
            'subcont_tenaga_ahli' => ['Subcont Tenaga Ahli', 'kons_master_tenaga_ahli', 'nm_biaya'],
            'subcont_perusahaan' => ['Subcont Perusahaan', 'kons_master_subcont_perusahaan', 'nm_biaya']
        ];
        foreach ($jenis as $suffix => list($judul, $master, $kolom)) {
            foreach ($db->order_by('id')->get_where('kons_tr_penawaran_' . $suffix, ['id_penawaran' => $id])->result_array() as $item) {
                $ket = (float) ($item['price_unit_budget'] ?? 0) > 0 ? 'budget ' . number_format((float) $item['price_unit_budget'], 2) : '';
                $ket = trim($ket . ($ket !== '' && trim((string) $item['keterangan']) !== '' ? ', ' : '') . $item['keterangan']);
                log_item($rinci, $nama($master, 'id', $item['id_item'], $kolom), $item['qty'], $item['price_unit'], $ket, $judul);
            }
        }

        return $rinci;
    }
}

if (!function_exists('log_berkas')) {
    function log_berkas(array $rows, $kolom)
    {
        return implode(', ', array_map('basename', array_filter(array_column($rows, $kolom))));
    }
}

if (!function_exists('log_status_bayar')) {
    /** Status pengajuan dan pembayaran satu dokumen. */
    function log_status_bayar($no_doc)
    {
        $db = get_instance()->db;
        $arti = ['0' => 'Baru', '1' => 'Disetujui', '2' => 'Selesai'];
        $minta = $db->get_where('request_payment', ['no_doc' => $no_doc])->row_array();
        $bayar = $db->order_by('created_on', 'desc')->limit(1)->get_where('payment_approve', ['no_doc' => $no_doc])->row_array();

        return [
            'Pengajuan pembayaran' => $minta
                ? ($minta['app_checker'] === '1' ? 'Disetujui Finance' : ($arti[$minta['status']] ?? $minta['status']))
                : '',
            'Pembayaran' => $bayar
                ? ((string) $bayar['status'] === '2' ? 'Paid' : 'Unpaid') . ', ' . number_format((float) ($bayar['bank_nilai'] ?: $bayar['jumlah']), 2)
                : ''
        ];
    }
}

if (!function_exists('log_jenis_dokumen')) {
    /** Request Payment memakai no_doc yang sama dengan dokumen asalnya. */
    function log_jenis_dokumen($no_doc)
    {
        $db = get_instance()->db;

        if ($db->get_where('kons_tr_kasbon_project_header', ['id' => $no_doc])->num_rows() > 0) {
            return 'kasbon';
        }
        if ($db->get_where('kons_tr_expense_report_project_header', ['id' => $no_doc])->num_rows() > 0) {
            return 'expense';
        }

        return 'request_payment';
    }
}

if (!function_exists('log_url_riwayat')) {
    /** Alamat riwayat satu data, atau kosong bila pengguna tidak punya izin. */
    function log_url_riwayat($ref_table, $ref_id)
    {
        // Dipanggil per baris daftar, sedangkan has_permission() selalu ke database.
        static $boleh = null;
        if ($boleh === null) {
            $boleh = (bool) get_instance()->auth->has_permission('Activity_Log.View');
        }
        if (!$boleh) {
            return '';
        }

        return site_url('activity_log') . '?' . http_build_query(['ref_table' => $ref_table, 'ref_id' => $ref_id]);
    }
}

if (!function_exists('log_menu_riwayat')) {
    /** Butir Riwayat untuk menu aksi (dropdown) pada daftar Pengajuan dan Expense Report. */
    function log_menu_riwayat($ref_table, $ref_id)
    {
        $url = log_url_riwayat($ref_table, $ref_id);
        if ($url === '') {
            return '';
        }

        return '
                <div class="col-12" style="margin-left: 0.5rem; padding-top: 0.5rem;">
                    <a href="' . html_escape($url) . '" class="btn btn-sm btn-default" style="color: #000000" aria-label="Riwayat ' . html_escape($ref_id) . '">
                        <div class="col-12 dropdown-item">
                        <b>
                            <i class="fa fa-history"></i>
                        </b>
                        </div>
                    </a>
                    <span style="font-weight: 500"> Riwayat </span>
                </div>
            ';
    }
}

if (!function_exists('log_butir_riwayat')) {
    /** Butir Riwayat untuk menu aksi berbentuk daftar <ul>. */
    function log_butir_riwayat($ref_table, $ref_id)
    {
        $url = log_url_riwayat($ref_table, $ref_id);

        return $url === '' ? '' : '<li><a href="' . html_escape($url) . '" style="display: block; padding: 5px 15px; color: #333; text-decoration: none;"><i class="fa fa-history"></i> Riwayat</a></li>';
    }
}

if (!function_exists('log_tombol_riwayat')) {
    /** Tombol Riwayat untuk daftar yang aksinya berupa tombol berjajar. */
    function log_tombol_riwayat($ref_table, $ref_id)
    {
        $url = log_url_riwayat($ref_table, $ref_id);

        return $url === '' ? '' : ' <a href="' . html_escape($url) . '" class="btn btn-sm btn-default" title="Riwayat"><i class="fa fa-history"></i> Riwayat</a>';
    }
}
