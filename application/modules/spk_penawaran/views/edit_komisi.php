<?php
$spk = $list_spk_penawaran;
$e = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$komisi_rows = [
    'pemberi_informasi_1' => 'Pemberi Informasi 1',
    'pemberi_informasi_2' => 'Pemberi Informasi 2',
    'sales_1' => 'Sales 1',
    'sales_2' => 'Sales 2'
];
$komisi_labels = [];
foreach ($komisi_rows as $tipe => $label) {
    $komisi_labels['nm_' . $tipe . '_komisi'] = 'Nama ' . $label;
    $komisi_labels['persen_' . $tipe . '_komisi'] = '% ' . $label;
    $komisi_labels['nominal_' . $tipe . '_komisi'] = 'Nominal ' . $label;
}

$ttl_persen_komisi = 0;
$ttl_nominal_komisi = 0;
foreach (array_keys($komisi_rows) as $tipe) {
    $ttl_persen_komisi += (float) $spk->{'persen_' . $tipe . '_komisi'};
    $ttl_nominal_komisi += (float) $spk->{'nominal_' . $tipe . '_komisi'};
}
?>

<form action="" method="post" id="frm-komisi">
    <input type="hidden" name="id_spk_penawaran" value="<?= $e($spk->id_spk_penawaran) ?>">
    <input type="hidden" class="nilai_kontrak_bersih" value="<?= $e((float) $spk->nilai_kontrak_bersih) ?>">

    <div class="box">
        <div class="box-header">
            <h4 style="font-weight: 600;">Edit Komisi SPK</h4>
        </div>
        <div class="box-body">
            <div class="alert alert-info" style="margin-bottom: 15px;">
                Perubahan di halaman ini hanya mengubah data komisi. Status dan approval SPK tetap seperti sekarang.
            </div>
            <table class="table table-condensed">
                <tr>
                    <th style="width: 200px;">No. SPK</th>
                    <td><?= $e($spk->id_spk_penawaran) ?></td>
                </tr>
                <tr>
                    <th>Customer</th>
                    <td><?= $e($spk->nm_customer) ?></td>
                </tr>
                <tr>
                    <th>Nilai Kontrak Bersih</th>
                    <td>Rp <?= number_format((float) $spk->nilai_kontrak_bersih, 2) ?></td>
                </tr>
                <tr>
                    <th>Status SPK</th>
                    <td><?= $status_spk ?></td>
                </tr>
            </table>
        </div>
    </div>

    <div class="box">
        <div class="box-header">
            <h4 style="font-weight: 600;">Komisi</h4>
        </div>
        <div class="box-body">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th class="text-center">Komisi</th>
                        <th class="text-center">Nama</th>
                        <th class="text-center">Persentase Komisi</th>
                        <th class="text-center">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($komisi_rows as $tipe => $label) : ?>
                        <tr>
                            <td><?= $e($label) ?></td>
                            <td>
                                <input type="text" name="nm_<?= $tipe ?>_komisi" class="form-control form-control-sm" value="<?= $e($spk->{'nm_' . $tipe . '_komisi'}) ?>">
                            </td>
                            <td>
                                <input type="text" name="persentase_<?= $tipe ?>_komisi" class="form-control form-control-sm text-right" onchange="persen_komisi('<?= $tipe ?>')" value="<?= number_format((float) $spk->{'persen_' . $tipe . '_komisi'}, 2) ?>">
                            </td>
                            <td>
                                <input type="text" name="nominal_<?= $tipe ?>_komisi" class="form-control form-control-sm text-right" onchange="hitung_total_komisi()" value="<?= number_format((float) $spk->{'nominal_' . $tipe . '_komisi'}, 2) ?>">
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th></th>
                        <th></th>
                        <th class="text-right ttl_persen_komisi"><?= number_format($ttl_persen_komisi, 2) ?></th>
                        <th class="text-right ttl_nilai_komisi"><?= number_format($ttl_nominal_komisi, 2) ?></th>
                    </tr>
                </tfoot>
            </table>

            <div class="form-group">
                <label for="alasan">Alasan Perubahan <span class="text-red">*</span></label>
                <textarea name="alasan" id="alasan" class="form-control" rows="3" required></textarea>
            </div>

            <a href="<?= base_url('spk_penawaran') ?>" class="btn btn-default">Kembali</a>
            <button type="submit" class="btn btn-primary">Simpan Komisi</button>
        </div>
    </div>
</form>

<div class="box">
    <div class="box-header">
        <h4 style="font-weight: 600;">Riwayat Perubahan Komisi</h4>
    </div>
    <div class="box-body">
        <?php if (empty($list_komisi_log)) : ?>
            <p class="text-muted">Belum ada perubahan komisi.</p>
        <?php else : ?>
            <table class="table table-bordered table-condensed">
                <thead>
                    <tr>
                        <th style="width: 140px;">Waktu</th>
                        <th style="width: 160px;">User</th>
                        <th>Perubahan</th>
                        <th>Alasan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($list_komisi_log as $log) :
                        $lama = json_decode($log->data_lama, true) ?: [];
                        $baru = json_decode($log->data_baru, true) ?: [];
                    ?>
                        <tr>
                            <td><?= $e(date('d M Y H:i', strtotime($log->created_date))) ?></td>
                            <td><?= $e(!empty($log->nm_lengkap) ? $log->nm_lengkap : $log->created_by) ?></td>
                            <td>
                                <?php foreach ($komisi_fields as $field) :
                                    $v_lama = isset($lama[$field]) ? $lama[$field] : '';
                                    $v_baru = isset($baru[$field]) ? $baru[$field] : '';
                                    $is_nama = strpos($field, 'nm_') === 0;
                                    $berubah = $is_nama ? ((string) $v_lama !== (string) $v_baru) : (round((float) $v_lama, 2) != round((float) $v_baru, 2));
                                    if (!$berubah) {
                                        continue;
                                    }
                                    $fmt = function ($v) use ($is_nama) {
                                        return $is_nama ? ($v === '' || $v === null ? '-' : $v) : number_format((float) $v, 2);
                                    };
                                ?>
                                    <div><?= $e($komisi_labels[$field]) ?>: <?= $e($fmt($v_lama)) ?> &rarr; <strong><?= $e($fmt($v_baru)) ?></strong></div>
                                <?php endforeach; ?>
                            </td>
                            <td><?= nl2br($e($log->alasan)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<script>
    function get_num(nilai = null) {
        if (nilai !== '' && nilai !== null) {
            nilai = parseFloat(nilai.split(',').join(''));
            return isNaN(nilai) ? 0 : nilai;
        }
        return 0;
    }

    function number_format(number, decimals) {
        var n = isFinite(+number) ? +number : 0;
        return n.toLocaleString('en-US', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
        });
    }

    function persen_komisi(tipe) {
        var persentase = get_num($('input[name="persentase_' + tipe + '_komisi"]').val());
        var nilai_internal = get_num($('.nilai_kontrak_bersih').val());

        $('input[name="nominal_' + tipe + '_komisi"]').val(number_format(nilai_internal * persentase / 100, 2));
        hitung_total_komisi();
    }

    function hitung_total_komisi() {
        var ttl_persen = 0;
        var ttl_nominal = 0;
        ['pemberi_informasi_1', 'pemberi_informasi_2', 'sales_1', 'sales_2'].forEach(function(tipe) {
            ttl_persen += get_num($('input[name="persentase_' + tipe + '_komisi"]').val());
            ttl_nominal += get_num($('input[name="nominal_' + tipe + '_komisi"]').val());
        });

        $('.ttl_persen_komisi').html(number_format(ttl_persen, 2));
        $('.ttl_nilai_komisi').html(number_format(ttl_nominal, 2));
    }

    $(document).on('submit', '#frm-komisi', function(e) {
        e.preventDefault();

        if ($.trim($('#alasan').val()) === '') {
            Swal.fire({
                icon: 'warning',
                title: 'Warning !',
                text: 'Alasan perubahan wajib diisi !'
            });
            return false;
        }

        Swal.fire({
            icon: 'warning',
            title: 'Are you sure ?',
            text: 'Komisi SPK akan diperbarui. Status SPK tidak berubah.',
            showCancelButton: true
        }).then((next) => {
            if (!next.isConfirmed) {
                return;
            }

            $.ajax({
                type: 'POST',
                url: siteurl + active_controller + 'update_komisi',
                data: $('#frm-komisi').serialize(),
                cache: false,
                dataType: 'JSON',
                success: function(result) {
                    if (result.status == 1) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Success !',
                            text: result.msg,
                            allowOutsideClick: false,
                            showConfirmButton: false,
                            timer: 2000
                        }).then(() => {
                            window.location.href = siteurl + active_controller;
                        });
                    } else {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Failed !',
                            text: result.msg
                        });
                    }
                },
                error: function() {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error !',
                        text: 'Please try again later !'
                    });
                }
            });
        });
    });
</script>
