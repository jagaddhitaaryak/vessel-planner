<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

/**
 * =========================================================================
 * FUNGSI DIPERBARUI:
 * Sekarang membaca format YYYY-MM-DD (Tahun, Bulan, Tanggal)
 * =========================================================================
 */
function formatKojaDate($dateStr) {
    if (empty(trim($dateStr))) return "";
    // Website KOJA sekarang menggunakan YYYY-MM-DD,
    // jadi kita hanya perlu mengambil bagian tanggalnya saja.
    $parts = explode(' ', $dateStr);
    
    // Cek jika formatnya benar YYYY-MM-DD
    if (preg_match("/^\d{4}-\d{2}-\d{2}$/", $parts[0])) {
        return $parts[0];
    }
    
    // Fallback jika formatnya DD/MM/YYYY
    $dateParts = explode('/', $parts[0]);
    if (count($dateParts) === 3) {
        return "{$dateParts[2]}-{$dateParts[1]}-{$dateParts[0]}";
    }
    
    return ""; // Format tidak dikenal
}

$url = 'https://www.tpkkoja.co.id/vessel-schedule/';
$data = [];
$error_message = null;

try {
    $options = ['http' => ['header' => "User-Agent: Mozilla/5.0\r\n"]];
    $context = stream_context_create($options);
    $html = @file_get_contents($url, false, $context);
    
    if ($html === false) {
        throw new Exception("Tidak bisa mengambil data dari TPK KOJA.");
    }

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    @$doc->loadHTML($html);
    libxml_clear_errors();
    $xpath = new DOMXPath($doc);

    // Cari tabel berdasarkan header-nya
    $table = $xpath->query("//table[.//th[contains(text(), 'VESSEL NAME')]]")->item(0);

    if (!$table) {
        throw new Exception("Tidak bisa menemukan tabel jadwal KOJA. Struktur website mungkin berubah.");
    }

    $rows = $xpath->query('.//tr', $table);
    $headerMap = [];

    foreach ($rows as $index => $row) {
        if ($index === 0) {
            $headers = $xpath->query('.//th', $row);
            foreach ($headers as $cellIndex => $cell) {
                $headerText = trim($cell->textContent);
                
                if ($headerText === 'VESSEL NAME') $headerMap['vesselName'] = $cellIndex;
                if ($headerText === 'VESSEL') $headerMap['voyage'] = $cellIndex; // Sesuai permintaan Anda
                if ($headerText === 'ETA') $headerMap['eta'] = $cellIndex;
                if ($headerText === 'ETD') $headerMap['etd'] = $cellIndex;
                if ($headerText === 'OPENSTACK') $headerMap['openStack'] = $cellIndex;
                if ($headerText === 'CLOSING TIME') $headerMap['closing'] = $cellIndex;
            }
        } else {
            $cells = $xpath->query('.//td', $row);
            
            if (!isset($headerMap['vesselName']) || $cells->length < count($headerMap)) {
                continue;
            }

            $vesselName = trim($cells->item($headerMap['vesselName'])->textContent);
            if (empty($vesselName)) continue;

            $voyageValue = isset($headerMap['voyage']) ? trim($cells->item($headerMap['voyage'])->textContent) : '';

            $item = [
                'vesselName' => $vesselName,
                'voyIn'      => $voyageValue,
                'voyOut'     => $voyageValue, // Diisi dengan data yang sama dengan voyIn
                'eta'        => isset($headerMap['eta']) ? formatKojaDate(trim($cells->item($headerMap['eta'])->textContent)) : '',
                'etd'        => isset($headerMap['etd']) ? formatKojaDate(trim($cells->item($headerMap['etd'])->textContent)) : '',
                'closing'    => isset($headerMap['closing']) ? formatKojaDate(trim($cells->item($headerMap['closing'])->textContent)) : '',
                'openStack'  => isset($headerMap['openStack']) ? formatKojaDate(trim($cells->item($headerMap['openStack'])->textContent)) : '',
                'ata'        => '', // Sesuai permintaan Anda, dikosongkan
                'atd'        => '', // Sesuai permintaan Anda, dikosongkan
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