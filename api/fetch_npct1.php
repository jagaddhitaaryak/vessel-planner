<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

/**
 * =========================================================================
 * FUNGSI DIPERBARUI:
 * Sekarang membaca format YYYY-MM-DD (Tahun, Bulan, Tanggal)
 * =========================================================================
 */
function formatNpciDate($dateStr) {
    if (empty(trim($dateStr))) return "";

    // Website NPCT1 sekarang menggunakan YYYY-MM-DD,
    // jadi kita hanya perlu mengambil bagian tanggalnya saja.
    $parts = explode(' ', $dateStr);
    
    // Cek jika formatnya benar YYYY-MM-DD
    if (preg_match("/^\d{4}-\d{2}-\d{2}$/", $parts[0])) {
        return $parts[0];
    }
    
    // Fallback jika formatnya 'd M Y' (misal: 17 Nov 2025)
    if (count($parts) >= 3) {
        $day = $parts[0];
        $monthStr = $parts[1];
        $year = $parts[2];
        $months = [
            'Jan' => '01', 'Feb' => '02', 'Mar' => '03', 'Apr' => '04', 
            'May' => '05', 'Jun' => '06', 'Jul' => '07', 'Aug' => '08', 
            'Sep' => '09', 'Oct' => '10', 'Nov' => '11', 'Dec' => '12'
        ];
        if (isset($months[$monthStr])) {
            $month = $months[$monthStr];
            $day = str_pad($day, 2, '0', STR_PAD_LEFT);
            return "{$year}-{$month}-{$day}";
        }
    }

    return ""; // Format tidak dikenal
}

$url = 'https://www.npct1.co.id/vessel-schedule';
$data = [];
$error_message = null;

try {
    $options = ['http' => ['header' => "User-Agent: Mozilla/5.0\r\n"]];
    $context = stream_context_create($options);
    $html = @file_get_contents($url, false, $context);
    
    if ($html === false) {
        throw new Exception("Tidak bisa mengambil data dari NPCT1.");
    }

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    @$doc->loadHTML($html);
    libxml_clear_errors();
    $xpath = new DOMXPath($doc);

    // Cari tabel berdasarkan headernya
    $table = $xpath->query("//table[.//th[contains(text(), 'VOY_IN')]]")->item(0);

    if (!$table) {
        throw new Exception("Tidak bisa menemukan tabel jadwal NPCT1. Struktur website mungkin berubah.");
    }

    $rows = $xpath->query('.//tr', $table);
    $headerMap = [];

    foreach ($rows as $index => $row) {
        if ($index === 0) {
            $headers = $xpath->query('.//th', $row);
            foreach ($headers as $cellIndex => $cell) {
                $headerText = trim($cell->textContent);
                // Mapping sesuai permintaan Anda
                if ($headerText === 'VESSEL') $headerMap['vesselName'] = $cellIndex;
                if ($headerText === 'VOY_IN') $headerMap['voyIn'] = $cellIndex;
                if ($headerText === 'VOY_OUT') $headerMap['voyOut'] = $cellIndex;
                if ($headerText === 'ETA') $headerMap['eta'] = $cellIndex;
                if ($headerText === 'ETD') $headerMap['etd'] = $cellIndex;
                if ($headerText === 'ATA') $headerMap['ata'] = $cellIndex;
                if ($headerText === 'ATD') $headerMap['atd'] = $cellIndex;
                if ($headerText === 'OPEN STACKING') $headerMap['openStack'] = $cellIndex;
                if ($headerText === 'CLOSING DOCUMENT') $headerMap['closing'] = $cellIndex;
            }
        } else {
            $cells = $xpath->query('.//td', $row);
            
            if (!isset($headerMap['vesselName']) || $cells->length < count($headerMap)) {
                continue;
            }

            $vesselName = trim($cells->item($headerMap['vesselName'])->textContent);
            if (empty($vesselName)) continue;

            $voyIn = isset($headerMap['voyIn']) ? trim($cells->item($headerMap['voyIn'])->textContent) : '';
            $voyOut = isset($headerMap['voyOut']) ? trim($cells->item($headerMap['voyOut'])->textContent) : '';

            $item = [
                'vesselName' => $vesselName,
                'voyIn'      => $voyIn,
                'voyOut'     => $voyOut,
                'eta'        => isset($headerMap['eta']) ? formatNpciDate(trim($cells->item($headerMap['eta'])->textContent)) : '',
                'etd'        => isset($headerMap['etd']) ? formatNpciDate(trim($cells->item($headerMap['etd'])->textContent)) : '',
                'ata'        => isset($headerMap['ata']) ? formatNpciDate(trim($cells->item($headerMap['ata'])->textContent)) : '',
                'atd'        => isset($headerMap['atd']) ? formatNpciDate(trim($cells->item($headerMap['atd'])->textContent)) : '',
                'closing'    => isset($headerMap['closing']) ? formatNpciDate(trim($cells->item($headerMap['closing'])->textContent)) : '',
                'openStack'  => isset($headerMap['openStack']) ? formatNpciDate(trim($cells->item($headerMap['openStack'])->textContent)) : '',
            ];
            
            $data[] = $item;
        }
    }

} catch (Exception $e) {
    $error_message = $e->getMessage();
}

if ($error_message) {
    echo json_encode(['error' => $error_message, 'data' => []]);
} else {
    echo json_encode($data);
}
?>