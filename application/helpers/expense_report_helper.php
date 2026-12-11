<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Helper perhitungan qty efektif pada detail Expense Report project.
 *
 * Sejak 2026-08-06 total ER disimpan sebagai nominal x qty (qty pecahan sah).
 * ER yang dibuat sebelumnya menyimpan total dengan qty minimal 1. Tanggal tidak
 * bisa membedakan keduanya dengan andal, jadi aturan dideteksi dari
 * total_expense_report di header: bila cocok dengan SUM(nominal x qty) maka
 * qty asli dipakai, selain itu qty minimal 1.
 */

if (!function_exists('er_is_fractional_qty_rule')) {
    /**
     * True jika ER milik kasbon ini disimpan dengan aturan nominal x qty asli.
     *
     * @param string $id_header_kasbon kons_tr_expense_report_project_detail.id_header_kasbon
     */
    function er_is_fractional_qty_rule($id_header_kasbon)
    {
        static $cache = [];

        $key = (string) $id_header_kasbon;
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $CI = &get_instance();

        $detail = $CI->db->select('IFNULL(SUM(nominal_expense * qty_expense), 0) AS total', false)
            ->where('id_header_kasbon', $key)
            ->get('kons_tr_expense_report_project_detail')
            ->row();

        $header = $CI->db->select('IFNULL(SUM(total_expense_report), 0) AS total', false)
            ->where('id_header', $key)
            ->get('kons_tr_expense_report_project_header')
            ->row();

        $detail_total = $detail ? (float) $detail->total : 0.0;
        $header_total = $header ? (float) $header->total : 0.0;

        return $cache[$key] = (abs($detail_total - $header_total) < 1);
    }
}

if (!function_exists('er_effective_qty')) {
    /**
     * Qty yang dipakai untuk menghitung total baris ER.
     *
     * @param float|string $qty_expense
     * @param string       $id_header_kasbon
     * @return float
     */
    function er_effective_qty($qty_expense, $id_header_kasbon)
    {
        $qty = (float) $qty_expense;

        if (er_is_fractional_qty_rule($id_header_kasbon)) {
            return $qty;
        }

        return ($qty >= 1) ? $qty : 1.0;
    }
}
