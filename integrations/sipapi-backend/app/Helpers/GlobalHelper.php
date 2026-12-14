<?php

namespace App\Helpers;

use App\Models\ConnectionLastNumber;
use Carbon\Carbon;
use DateTime;

class GlobalHelper
{

    public static function parseNoConnection($noConnection)
    {
        $wilayah = substr($noConnection, 0, 1);
        $zona = substr($noConnection, 1, 1);
        $jalan = substr($noConnection, 2, 3);
        $cabangPelayanan = substr($noConnection, 7, 1);
        $noConnectionEnd = substr($noConnection, 8, 5);

        return [
            'wilayah' => $wilayah,
            'zona' => $zona,
            'jalan' => $jalan,
            'cabang_pelayanan' => $cabangPelayanan,
            'no_connection_end' => $noConnectionEnd,
        ];
    }

    public static function getYear()
    {
        // get list year from 2010 until now
        $year = date('Y');
        $listYear = [];
        for ($i = 2010; $i <= $year; $i++) {
            $listYear[] = $i;
        }
        return collect($listYear)->sortDesc()->toArray();
    }

    public static function convertDateFromDbToThreeLetterMonth($date)
    {
        // convert date from db with format YYYY-MM-DD to DD, Three Letter of the month, YYYY
        if ($date == 'null' || $date == null) {
            return null;
        }
        $date = date_create($date);
        $date = date_format($date, "d, M Y");
        return $date;
    }

    public static function convertDateFromDbToThreeLetterMonthWithTime($date)
    {
        // convert date from db with format YYYY-MM-DD to DD, Three Letter of the month, YYYY
        if ($date == 'null' || $date == null) {
            return null;
        }
        $date = date_create($date);
        $date = date_format($date, "d M Y, H:i:s");
        return $date;
    }


    public static function convertDateToDBFormatWithTime($date)
    {
        // convert date to db format YYYY-MM-DD
        if ($date == 'null' || $date == null) {
            return null;
        }
        $date = date_create($date);
        $date = date_format($date, "Y-m-d H:i:s");
        return $date;
    }

    /**
     * Convert date english three letter of month to db format
     * @param $date 31 Jan 2023
     *
     * @return string $dateFormatDb 2023-01-31
     */
    public static function convertDateToDBFormat($date)
    {
        // convert date to db format YYYY-MM-DD
        if ($date == 'null' || $date == null) {
            return null;
        }
        $date = date_create($date);
        $date = date_format($date, "Y-m-d");
        return $date;
    }

    /**
     * Convert date indo to db format
     * @param $date 1 Desember 2023
     *
     * @return string $dateFormatDb
     */
    public static function convertDateIndoToDBFormat($date)
    {
        if ($date === null || $date == 'null') {
            return null;
        }
        // Map Indonesian month names to English month names
        $monthTranslations = [
            'Januari' => 'January',
            'Februari' => 'February',
            'Maret' => 'March',
            'April' => 'April',
            'Mei' => 'May',
            'Juni' => 'June',
            'Juli' => 'July',
            'Agustus' => 'August',
            'September' => 'September',
            'Oktober' => 'October',
            'November' => 'November',
            'Desember' => 'December',
        ];

        // Extract day, month, and year from the input date
        $parts = explode(' ', $date);
        $day = $parts[0];
        $month = $monthTranslations[$parts[1]];
        $year = $parts[2];

        // Create a Carbon instance and format it to the database format (Y-m-d)
        $carbonDate = Carbon::parse("$day $month $year");
        $dateFormatDb = $carbonDate->format('Y-m-d');

        return $dateFormatDb;
    }

    /**
     * Convert date indo to db format
     * @param $date 1 Desember 2023 01:10:10
     *
     * @return string $dateFormatDb
     */
    public static function convertDateIndoWithTimeToDBFormat($date)
    {
        if ($date === null || $date == 'null') {
            return null;
        }
        // Map Indonesian month names to English month names
        $monthTranslations = [
            'Januari' => 'January',
            'Februari' => 'February',
            'Maret' => 'March',
            'April' => 'April',
            'Mei' => 'May',
            'Juni' => 'June',
            'Juli' => 'July',
            'Agustus' => 'August',
            'September' => 'September',
            'Oktober' => 'October',
            'November' => 'November',
            'Desember' => 'December',
        ];

        // Extract day, month, year hour, minutes and seconds from the input date
        $parts = explode(' ', $date);
        $day = $parts[0];
        $month = $monthTranslations[$parts[1]];
        $year = $parts[2];
        $time = $parts[3];


        // Create a Carbon instance and format it to the database format (Y-m-d H:i:s)
        $carbonDate = Carbon::parse("$day $month $year $time");
        $dateFormatDb = $carbonDate->format('Y-m-d H:i:s');

        return $dateFormatDb;
    }

    /**
     * Convert date indo only to db format
     * @param $date 1 Mei 2023
     *
     * @return string|null $dateFormatDb 2023-05-01
     */
    public static function convertDateIndoThreeLetterMonthToDBFormat($date): ?string
    {
        if ($date === null || $date == 'null') {
            return null;
        }
        // Extract day, month, year hour from the input date
        $parts = explode(' ', $date);
        if (count($parts) < 2) {
            return $date;
        }

        // Map Indonesian month names to English month names
        $monthTranslations = [
            'Jan' => 'January',
            'Feb' => 'February',
            'Mar' => 'March',
            'Apr' => 'April',
            'Mei' => 'May',
            'Jun' => 'June',
            'Jul' => 'July',
            'Agu' => 'August',
            'Sep' => 'September',
            'Okt' => 'October',
            'Nov' => 'November',
            'Des' => 'December',
        ];

        $day = $parts[0];
        $month = $monthTranslations[$parts[1]];
        $year = $parts[2];


        // Create a Carbon instance and format it to the database format (Y-m-d)
        $carbonDate = Carbon::parse("$day $month $year");
        return $carbonDate->format('Y-m-d');
    }

    /**
     * Convert date indo to db format
     * @param $date 1 Des 2023 01:10:10
     *
     * @return string $dateFormatDb
     */
    public static function convertDateIndoThreeLetterMonthWithTimeToDBFormat($date)
    {
        if ($date === null || $date == 'null') {
            return null;
        }
        // Map Indonesian month names to English month names
        $monthTranslations = [
            'Jan' => 'January',
            'Feb' => 'February',
            'Mar' => 'March',
            'Apr' => 'April',
            'Mei' => 'May',
            'Jun' => 'June',
            'Jul' => 'July',
            'Agu' => 'August',
            'Sep' => 'September',
            'Okt' => 'October',
            'Nov' => 'November',
            'Des' => 'December',
        ];

        // Extract day, month, year hour, minutes and seconds from the input date
        $parts = explode(' ', $date);
        $day = $parts[0];
        $month = $monthTranslations[$parts[1]];
        $year = $parts[2];
        $time = $parts[3];


        // Create a Carbon instance and format it to the database format (Y-m-d H:i:s)
        $carbonDate = Carbon::parse("$day $month $year $time");
        $dateFormatDb = $carbonDate->format('Y-m-d H:i:s');

        return $dateFormatDb;
    }

    public static function convertDateToLinkFormat($date)
    {
        // convert date from db with format YYYY-MM-DD to DD, Three Letter of the month, YYYY
        if ($date == 'null' || $date == null) {
            return null;
        }
        $date = date_create($date);
        $date = date_format($date, "d-m-Y,H:i:s");
        return $date;
    }

    /**
     * Get last number from no connection last number
     *
     * @return string last_number
     */
    public static function getLastNumber()
    {
        $lastNumber = \App\Models\Connection::select('no_connection', 'id')
            ->selectRaw('RIGHT(no_connection, 5) as last_number')
            ->orderByRaw('RIGHT(no_connection, 5) DESC')
            ->first();
        return $lastNumber->last_number ?? 0;
    }

    /**
     * Get Indonesia date format from English date format
     * @param string $date 2024-01-18
     *
     * @return string $indonesianDate 18 Januari 2024
     */
    public static function dateToIndo($date)
    {
        if ($date == 'null' || $date == null || $date == '' || $date == '-') {
            return '-';
        }
        $carbonDate = Carbon::parse($date);
        $indonesianDate = $carbonDate->isoFormat('DD MMMM YYYY', 'Do MMMM YYYY');

        return $indonesianDate;
    }

    /**
     * Get Indonesia date format three letter of month from English date format
     * @param string $date 2024-01-18
     *
     * @return string $indonesianDate 18 Jan 2024
     */
    public static function dateToIndoWithThreeLetterOfMonth($date)
    {
        if ($date == 'null' || $date == null || $date == '' || $date == '-') {
            return '-';
        }
        $carbonDate = Carbon::parse($date);
        $indonesianDate = $carbonDate->translatedFormat('d M Y');

        return $indonesianDate;
    }

    /**
     * Get Indonesia date format with day from English date format
     * @param string $date 2024-01-18
     *
     * @return string $indonesianDateWithDay Senin, 18 Januari 2024
     */
    public static function dateToIndoWithDay($date)
    {
        $carbonDate = Carbon::parse($date);
        $indonesianDateWithDay = $carbonDate->translatedFormat('l, d F Y');

        return $indonesianDateWithDay;
    }

    /**
     * Get Indonesia Month name from number
     * @param string $monthNumber 1
     *
     * @return string $monthName Januari
     */
    public static function getMonthName($monthNumber, $locale = 'en')
    {
        $monthName = Carbon::parse("2022-$monthNumber-01")->locale($locale)->translatedFormat('F');

        return $monthName;
    }

    /**
     * Format an existing month/year label using Indonesian month names.
     * Accepts numeric month values, English labels from getMonthName(), and
     * already localized Indonesian labels.
     */
    public static function monthYearToIndonesian($monthYear)
    {
        if ($monthYear === null || trim((string) $monthYear) === '') {
            return '-';
        }

        $value = trim((string) $monthYear);
        if (preg_match('/^(\d{1,2})\s+(\d{4})$/', $value, $matches)) {
            $month = (int) $matches[1];
            $year = $matches[2];
            if ($month < 1 || $month > 12) {
                return $value;
            }

            return Carbon::createFromDate((int) $year, $month, 1)->locale('id')->translatedFormat('F Y');
        }

        if (preg_match('/^(.+?)\s+(\d{4})$/u', $value, $matches)) {
            $months = [
                'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4,
                'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8,
                'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
                'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
                'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
                'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
            ];
            $month = $months[mb_strtolower($matches[1])] ?? null;
            if ($month !== null) {
                return Carbon::createFromDate((int) $matches[2], $month, 1)->locale('id')->translatedFormat('F Y');
            }
        }

        return $value;
    }



    public static function dateToIndoWithDayAndTime($date)
    {
        $carbonDate = Carbon::parse($date);
        $indonesianDateWithDay = $carbonDate->translatedFormat('l, d F Y, H:i:s');

        return $indonesianDateWithDay;
    }

    public static function dateToIndoWithThreeLetterMonth($date)
    {
        // if $date is null or empty return -
        if ($date == 'null' || $date == null || $date == '' || $date == '-') {
            return '-';
        }
        $carbonDate = Carbon::parse($date);
        $indonesianDateWithDay = $carbonDate->translatedFormat('d M Y, H:i:s');

        return $indonesianDateWithDay;
    }

    /**
     * Get Indonesia date format without second from English date format
     * @param string $date 2024-01-18 12:00:00
     *
     * @return string $indonesianDateWithDay 18 Jan 2024, 12:00
     */
    public static function dateToIndoWithThreeLetterMonthWioutSec($date)
    {
        // if $date is null or empty return -
        if ($date == 'null' || $date == null || $date == '' || $date == '-') {
            return '-';
        }
        $carbonDate = Carbon::parse($date);
        $indonesianDateWithDay = $carbonDate->translatedFormat('d M Y, H:i');

        return $indonesianDateWithDay;
    }

    public static function truncateText($text, $limit)
    {
        if (strlen($text) > $limit) {
            $text = substr($text, 0, $limit - 3) . '...';
        }
        return $text;
    }

    // convert number to number format
    public static function formatNumber($number)
    {
        return number_format($number, 0, ',', '.');
    }

    //initial nama
    public static function initialName($name, $length = 2)
    {
        $name = explode(' ', $name);
        $initial = '';
        foreach ($name as $key => $value) {
            if ($key < $length) {
                $initial .= strtoupper(substr($value, 0, 1));
            }
        }
        return $initial;
    }

    public static function historyTime(DateTime $time)
    {
        $now = new DateTime();
        $diff = $now->diff($time);

        if ($diff->d >= 1) {
            return self::dateToIndoWithThreeLetterMonth($time);
        } elseif ($diff->h >= 1) {
            return "{$diff->h} jam yang lalu";
        } elseif ($diff->i >= 1) {
            return "{$diff->i} menit yang lalu";
        } else {
            return "{$diff->s} detik yang lalu";
        }
    }

    /**
     * Convert micro time to human-readable format
     *
     * @param string $startTime
     * @param string $endTime
     *
     * @return string $timeString example 1 menit 30 detik
     */
    public static function microtimeToHuman($startTime, $endTime)
    {
        $timeInSeconds = $endTime - $startTime;
        $minutes = floor($timeInSeconds / 60);
        $seconds = $timeInSeconds % 60;
        $timeString = '';
        if ($minutes > 0) {
            $timeString .= $minutes . ' menit ';
        }
        $timeString .= $seconds . ' detik';
        return $timeString;
    }

    /**
     * Generate file name based on no_connection
     * string invoice . no_connection . date . random string
     *
     * @param string $noConnection
     *
     * @return string example invoice_1100222100001_2024_04_02_uuwJ2XSEWH
     */
    public static function getFileNameOfInvoice(string $noConnection): string
    {
        $date = now()->format('Y_m_d');
        return 'invoice_' . $noConnection . '_' . $date . '_' . str()->random(10);
    }

    /**
     * Generate a deterministic invoice filename based on no_kwitansi.
     *
     * @param string $noKwitansi
     * @param string $prefix e.g. 'invoice' or 'invoice_iplt'
     *
     * @return string example invoice_INV_2024_001.pdf
     */
    public static function getInvoiceFileName(string $noKwitansi, string $prefix = 'invoice'): string
    {
        $slug = preg_replace('/[^A-Za-z0-9_\-]/', '_', $noKwitansi);
        return $prefix . '_' . $slug . '.pdf';
    }

    /**
     * Generate file name based on uniqueId
     * string uniqueId . date . random string
     *
     * @param string $uniqueId
     *
     * @return string example 100222100001_2024_04_02_uuwJ2XSEWH
     */
    public static function getFileName(string $uniqueId): string
    {
        $date = now()->format('Y_m_d');
        return $uniqueId . '_' . $date . '_' . str()->random(10);
    }

    /**
     * Decrypt data to QRIS link
     *
     * @param string $data
     *
     * @return string URL link or null
     */
    public static function decryptQRIS($data)
    {
        $key = config('services.sipay.key');

        $ciphertext = $data;
        $c = base64_decode($ciphertext);
        $ivlen = openssl_cipher_iv_length($cipher = "AES-128-CBC");
        $iv = substr($c, 0, $ivlen);
        $hmac = substr($c, $ivlen, $sha2len = 32);
        $ciphertext_raw = substr($c, $ivlen + $sha2len);
        $original_plaintext = openssl_decrypt($ciphertext_raw, $cipher, $key, $options = OPENSSL_RAW_DATA, $iv);
        $calcmac = hash_hmac('sha256', $ciphertext_raw, $key, $as_binary = true);

        $hasil_decrypt = null;
        if (hash_equals($hmac, $calcmac)) // timing attack safe comparison
        {
            $hasil_decrypt = $original_plaintext;
        }

        return $hasil_decrypt;
    }

    /**
     * Get Periode Name based on Month and Year
     *
     * @param array $months
     * @param int $year
     * @param int $month
     *
     * @return string example JAN-2024 or FEB-2024
     */
    public static function getPeriodeName($months, $year, $month)
    {
        return strtoupper($months[$month]['short'] . '-' . $year . ' ');
    }

    /**
     * Get the billing period text based on the given items and count.
     *
     * @param object $firstItem   The first item containing year and month details.
     * @param object $lastItem    The last item containing year and month details.
     * @param int    $countItems  The total number of items in the collection.
     *
     * @return string The formatted billing period string.
     */
    public static function getPeriodeNumber($firstItem, $lastItem, $countItems)
    {
        // Determine the start period in the format "YYYY-MM"
        $startPeriod = "{$firstItem->year}-" . str_pad($firstItem->month, 2, '0', STR_PAD_LEFT);

        // Determine the end period if more than one item exists
        $endPeriod = ($countItems > 1)
            ? " sampai {$lastItem->year}-" . str_pad($lastItem->month, 2, '0', STR_PAD_LEFT)
            : '';

        // Choose prefix based on the number of items
        $prefix = ($countItems > 1) ? "Akumulasi Tagihan" : "Tagihan";

        // Combine the prefix, start period, and end period into the final output
        $period = "{$prefix} {$startPeriod}{$endPeriod}";
        return $period;
    }

    /**
     * Get the billing periods text based on the given items and count.
     *
     * @param object $firstItem   The first item containing year and month details.
     * @param object $lastItem    The last item containing year and month details.
     * @param int    $countItems  The total number of items in the collection.
     *
     * @return string The formatted billing period string with three letter month.
     */
    public static function getPeriodeNames($firstItem, $lastItem, $countItems)
    {
        $months = config('const.months');
        $startPeriod = GlobalHelper::getPeriodeName($months, $firstItem->year, $firstItem->month);
        $endPeriod = GlobalHelper::getPeriodeName($months, $lastItem->year, $lastItem->month);

        // Determine the end period if more than one item exists
        $endPeriod = ($countItems > 1)
            ? " sampai " . $endPeriod
            : '';

        // Choose prefix based on the number of items
        $prefix = ($countItems > 1) ? "Akumulasi Tagihan" : "Tagihan";

        // Combine the prefix, start period, and end period into the final output
        $period = "{$prefix} {$startPeriod}{$endPeriod}";
        return $period;
    }

    public static function generateComplaintNumber($id)
    {
        //6 digit
        return str_pad($id, 6, '0', STR_PAD_LEFT);
    }

    public static function statusInvoiceLabel($status)
    {
        return config('const.status_invoice_labels.' . (int) $status, '-');
    }

    public static function statusInvoiceColor($status)
    {
        return config('const.status_invoice_colors.' . (int) $status, 'secondary');
    }

    /**
     * Badge status invoice dengan label & warna dari config('const.status_invoice_*').
     */
    public static function statusInvoiceBadge($status, bool $light = false)
    {
        $color = self::statusInvoiceColor($status);
        $class = $light ? 'badge badge-light-' . $color : 'badge badge-' . $color;

        return '<span class="' . $class . '">' . e(self::statusInvoiceLabel($status)) . '</span>';
    }

    public static function xssChecker($file)
    {
        if (is_array($file)) {
            foreach ($file as $key => $dokumen) {
                if ($dokumen) {
                    $original_file_name = $dokumen->getClientOriginalName();
                    $filecontents = file_get_contents($dokumen);

                    if (preg_match("/JavaScript/", $filecontents)) {
                        return ([
                            'is_xss' => true,
                            'message' => 'Dokumen ' . $original_file_name . ' tidak valid!',
                        ]);
                    }
                }
            }
        } else {
            $original_file_name = $file->getClientOriginalName();
            $filecontents = file_get_contents($file);

            if (preg_match("/JavaScript/", $filecontents)) {
                return ([
                    'is_xss' => true,
                    'message' => 'Dokumen ' . $original_file_name . ' tidak valid!',
                ]);
            }
        }

        return ([
            'is_xss' => false,
            'message' => 'Dokumen ' . $original_file_name . ' valid!',
        ]);
    }
}
