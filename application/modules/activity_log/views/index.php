<?php
$e = function ($nilai) {
    return htmlspecialchars((string) $nilai, ENT_QUOTES, 'UTF-8');
};
?>
<style>
    .al-intro { margin: 0 0 16px; color: #526072; max-width: 75ch; }
    .al-kartu { background: #fff; border: 1px solid #dbe2ea; border-radius: 12px; padding: 20px; }
    .al-saring { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; align-items: end; margin-bottom: 16px; }
    .al-saring label { margin: 0; font-size: 12px; font-weight: 600; color: #526072; }
    .al-saring .al-cari { grid-column: span 2; }
    .al-saring .form-control { height: 38px; margin-top: 4px; border: 1px solid #7b8a9c; border-radius: 6px; font-size: 14px; font-weight: 400; color: #1e293b; }
    .al-btn { min-height: 38px; padding: 0 14px; border: 1px solid #7b8a9c; border-radius: 6px; background: #fff; color: #1e293b; font-weight: 600; white-space: nowrap; cursor: pointer; }
    .al-btn:hover { background: #eef3f7; }
    .al-btn:active { background: #dde6ed; }
    .al-kartu :focus-visible, #al-detail :focus-visible { outline: 3px solid #b45309; outline-offset: 2px; }
    .al-lingkup { display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; padding: 10px 14px; margin-bottom: 16px; background: #e8f1f6; border-radius: 6px; }
    .al-pesan { color: #a32020; font-weight: 600; margin: 0 0 12px; }
    .al-pesan:empty { display: none; }
    table.al-tabel { width: 100% !important; border-collapse: collapse; }
    table.al-tabel thead th { background: #2f6f94; color: #fff; font-size: 13px; font-weight: 600; padding: 11px 12px; text-align: left; border: 0; }
    table.al-tabel tbody td { padding: 11px 12px; border-top: 1px solid #dbe2ea; vertical-align: top; text-align: left; overflow-wrap: break-word; }
    .al-tabel small { display: block; color: #526072; font-size: 12px; }
    .al-waktu { white-space: nowrap; }
    .al-aksi { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 12px; font-weight: 600; white-space: nowrap; background: #e8edf2; color: #33475b; }
    .al-aksi.plus, .al-baru { background: #e3f4e9; color: #17653a; }
    .al-aksi.minus, .al-lama { background: #fdeaea; color: #a32020; }
    .al-lama, .al-baru { padding: 0 4px; border-radius: 3px; overflow-wrap: anywhere; }
    #al-detail .modal-content { border-radius: 12px; overflow: hidden; }
    #al-detail .modal-header { background: #2f6f94; color: #fff; }
    #al-detail .modal-title { font-weight: 600; overflow-wrap: anywhere; }
    #al-detail dl { display: grid; grid-template-columns: 110px minmax(0, 1fr); gap: 6px 12px; }
    #al-detail dt { font-weight: 400; color: #526072; }
    #al-detail dd { margin: 0; overflow-wrap: anywhere; }

    @media (max-width: 900px) {
        .al-kartu { padding: 14px; }
        .al-saring { grid-template-columns: 1fr 1fr; }
        .al-saring .form-control, .al-btn { min-height: 44px; }
        #tabel-log thead { display: none; }
        #tabel-log, #tabel-log tbody { display: block; }
        #tabel-log tbody tr { display: block; border: 1px solid #dbe2ea; border-radius: 8px; padding: 8px 12px; margin-bottom: 12px; }
        #tabel-log tbody td { display: grid; grid-template-columns: 92px minmax(0, 1fr); gap: 8px; border: 0; padding: 5px 0; }
        #tabel-log tbody td::before { content: attr(data-label); color: #526072; font-size: 12px; }
        #tabel-log tbody td.dt-empty { display: block; }
        #tabel-log tbody td:first-child:not(.dt-empty) { display: none; }
    }
</style>

<p class="al-intro">Siapa mengubah data apa, kapan, dan isinya sebelum serta sesudah. Catatan tidak bisa diubah atau dihapus.</p>

<div class="al-kartu">
    <?php if ($ref) : ?>
        <div class="al-lingkup">
            <span>Riwayat <strong><?= $e($ref['nama']) ?></strong></span>
            <a href="<?= site_url('activity_log') ?>">Tampilkan semua catatan</a>
        </div>
    <?php endif; ?>

    <form class="al-saring" id="al-saring">
        <label class="al-cari">Cari nomor data atau keterangan
            <input type="search" name="cari" class="form-control" maxlength="100">
        </label>
        <label>Modul
            <select name="modul" class="form-control">
                <option value="">Semua modul</option>
                <?php foreach ($pilihan['modul'] as $modul) : ?>
                    <option value="<?= $e($modul) ?>"><?= $e($modul) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Aksi
            <select name="aksi" class="form-control">
                <option value="">Semua aksi</option>
                <?php foreach ($pilihan['aksi'] as $aksi) : ?>
                    <option value="<?= $e($aksi) ?>"><?= $e($aksi) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Pengguna
            <select name="pengguna" class="form-control">
                <option value="">Semua pengguna</option>
                <?php foreach ($pilihan['pengguna'] as $id => $nama) : ?>
                    <option value="<?= $e($id) ?>"><?= $e($nama) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Dari <input type="date" name="dari" class="form-control"></label>
        <label>Sampai <input type="date" name="sampai" class="form-control"></label>
        <button type="reset" class="al-btn">Hapus filter</button>
    </form>

    <p class="al-pesan" id="al-pesan" role="alert"></p>

    <table id="tabel-log" class="al-tabel">
        <thead>
            <tr>
                <th>No.</th>
                <th>Waktu</th>
                <th>Pengguna</th>
                <th>Modul</th>
                <th>Aksi</th>
                <th>Nomor data</th>
                <th>Perubahan</th>
                <th>Detail</th>
            </tr>
        </thead>
        <tbody></tbody>
    </table>
</div>

<div class="modal fade" id="al-detail" tabindex="-1" role="dialog" aria-labelledby="al-detail-judul">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="al-detail-judul" style="font-size: 17px;"></h2>
            </div>
            <div class="modal-body" id="al-detail-isi"></div>
            <div class="modal-footer">
                <button type="button" class="al-btn" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
    $(document).ready(function() {
        var urlLog = '<?= site_url('activity_log') ?>/';
        var ref = <?= json_encode($ref ?: new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
        var $form = $('#al-saring');
        var $pesan = $('#al-pesan');
        var judul = ['No.', 'Waktu', 'Pengguna', 'Modul', 'Aksi', 'Nomor data', 'Perubahan', 'Detail'];

        $.fn.dataTable.ext.errMode = 'none';

        function esc(nilai) {
            return $('<i>').text(nilai === null || nilai === undefined ? '' : nilai).html().replace(/"/g, '&quot;');
        }

        function isi(nilai, kelas, maks) {
            var teks = nilai === '' ? '(kosong)' : nilai;
            if (maks && teks.length > maks) {
                teks = teks.substring(0, maks) + '...';
            }
            return '<span class="' + kelas + '">' + esc(teks) + '</span>';
        }

        function badge(aksi) {
            var kelas = $.inArray(aksi, ['Tambah', 'Setujui', 'Bayar']) >= 0 ? 'plus' : ($.inArray(aksi, ['Hapus', 'Tolak']) >= 0 ? 'minus' : '');
            return '<span class="al-aksi ' + kelas + '">' + esc(aksi) + '</span>';
        }

        function ringkas(perubahan, tipe, row) {
            if (!perubahan.length) {
                return '<div>' + esc(row.keterangan) + '</div>';
            }
            var html = $.map(perubahan.slice(0, 2), function(p) {
                return '<div>' + esc(p.label) + ': ' + isi(p.lama, 'al-lama', 60) + ' &rarr; ' + isi(p.baru, 'al-baru', 60) + '</div>';
            }).join('');
            if (perubahan.length > 2) {
                html += '<small>' + (perubahan.length - 2) + ' field lain di Detail</small>';
            }
            return '<div>' + html + '</div>';
        }

        function teks(nilai) {
            return '<div>' + esc(nilai) + '</div>';
        }

        var tabel = $('#tabel-log').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            ordering: false,
            autoWidth: false,
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            language: {
                processing: 'Memuat catatan...',
                lengthMenu: 'Tampilkan _MENU_ catatan',
                info: '_START_ sampai _END_ dari _TOTAL_ catatan',
                infoEmpty: '0 catatan',
                emptyTable: 'Tidak ada catatan. Catatan muncul setelah data ditambah, diubah, atau dihapus. Jika filter terisi, coba hapus filternya.',
                paginate: { first: 'Awal', previous: 'Sebelumnya', next: 'Berikutnya', last: 'Akhir' }
            },
            ajax: {
                url: urlLog + 'get_data',
                type: 'POST',
                data: function(d) {
                    var kirim = { draw: d.draw, start: d.start, length: d.length, ref_table: ref.ref_table || '', ref_id: ref.ref_id || '' };
                    $.each($form.serializeArray(), function(i, f) {
                        kirim[f.name] = f.value;
                    });
                    return kirim;
                },
                error: function(xhr) {
                    $('#tabel-log_processing').hide();
                    if (xhr.statusText === 'abort') {
                        return;
                    }
                    $pesan.text(xhr.status === 403 ? 'Anda tidak punya akses ke Activity Log.' : 'Catatan gagal dimuat. ');
                    if (xhr.status !== 403) {
                        $('<button type="button" class="al-btn">Muat ulang</button>').on('click', muat).appendTo($pesan);
                    }
                }
            },
            columns: [
                { data: null, type: 'string', render: function(d, t, r, meta) { return teks(meta.settings._iDisplayStart + meta.row + 1); } },
                { data: 'waktu', className: 'al-waktu', render: function(w) { return '<div>' + esc(w.substring(0, 10)) + '<small>' + esc(w.substring(11)) + ' WIB</small></div>'; } },
                { data: 'pengguna', render: teks },
                { data: 'modul', render: teks },
                { data: 'aksi', render: function(a) { return '<div>' + badge(a) + '</div>'; } },
                { data: 'ref_no', render: teks },
                { data: 'perubahan', render: ringkas },
                { data: 'id', render: function(id, t, r) { return '<div><button type="button" class="al-btn al-lihat" data-id="' + id + '" aria-label="Detail ' + esc(r.aksi + ' ' + r.ref_no) + '">Detail</button></div>'; } }
            ],
            createdRow: function(tr) {
                $('td', tr).each(function(i) {
                    $(this).attr('data-label', judul[i]);
                });
            }
        });

        function muat() {
            var dari = $form.find('[name=dari]').val();
            var sampai = $form.find('[name=sampai]').val();
            if (dari && sampai && dari > sampai) {
                $pesan.text('Tanggal "Dari" harus sebelum atau sama dengan "Sampai".');
                return;
            }
            $pesan.empty();
            tabel.ajax.reload();
        }

        var jeda;
        $form.on('change', 'select, [type=date]', muat);
        $form.on('input', '[name=cari]', function() {
            clearTimeout(jeda);
            jeda = setTimeout(muat, 350);
        });
        $form.on('reset', function() {
            setTimeout(muat, 0);
        });
        $form.on('submit', function(e) {
            e.preventDefault();
            muat();
        });

        $('#tabel-log').on('click', '.al-lihat', function() {
            $('#al-detail-judul').text('Detail catatan');
            $('#al-detail-isi').text('Memuat detail...');
            $('#al-detail').modal('show');

            $.getJSON(urlLog + 'detail/' + $(this).data('id')).done(function(log) {
                var baris = $.map(log.perubahan, function(p) {
                    return '<tr><td>' + esc(p.label) + '</td><td>' + isi(p.lama, 'al-lama') + '</td><td>' + isi(p.baru, 'al-baru') + '</td></tr>';
                }).join('');

                $('#al-detail-judul').text(log.aksi + ' ' + log.ref_no);
                $('#al-detail-isi').html(
                    '<dl><dt>Waktu</dt><dd>' + esc(log.waktu) + ' WIB</dd><dt>Pengguna</dt><dd>' + esc(log.pengguna) +
                    '</dd><dt>Alamat IP</dt><dd>' + esc(log.ip) + '</dd><dt>Modul</dt><dd>' + esc(log.modul) +
                    '</dd><dt>Aksi</dt><dd>' + badge(log.aksi) + '</dd><dt>Keterangan</dt><dd>' + esc(log.keterangan) + '</dd></dl>' +
                    (baris ? '<table class="al-tabel"><thead><tr><th>Field</th><th>Sebelum</th><th>Sesudah</th></tr></thead><tbody>' + baris + '</tbody></table>' : '')
                );
            }).fail(function() {
                $('#al-detail-isi').text('Detail gagal dimuat. Tutup lalu coba lagi.');
            });
        });
    });
</script>
