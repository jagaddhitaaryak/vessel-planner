<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

/**
 * =========================================================================
 * FUNGSI DIPERBARUI:
 * Membaca format "20-11-2025 01:00:00" dan mengubahnya ke "2025-11-20"
 * =========================================================================
 */
function formatMalDate($dateStr) {
    if (empty(trim($dateStr))) return "";
    
    // Ambil bagian tanggal (misal: "20-11-2025" dari "20-11-2025 01:00:00")
    $parts = explode(' ', $dateStr);
    $datePart = $parts[0]; // Ini adalah DD-MM-YYYY
    
    // Pecah tanggalnya
    $dateParts = explode('-', $datePart);
    
    // Susun ulang dari DD-MM-YYYY ke YYYY-MM-DD
    if (count($dateParts) === 3) {
        // $dateParts[0] = DD
        // $dateParts[1] = MM
        // $dateParts[2] = YYYY
        return "{$dateParts[2]}-{$dateParts[1]}-{$dateParts[0]}";
    }
    
    // Fallback jika formatnya DD/MM/YYYY
    $dateParts = explode('/', $datePart);
    if (count($dateParts) === 3) {
        return "{$dateParts[2]}-{$dateParts[1]}-{$dateParts[0]}";
    }
    
    // Fallback jika formatnya sudah YYYY-MM-DD
    if (preg_match("/^\d{4}-\d{2}-\d{2}$/", $datePart)) {
        return $datePart;
    }
    
    return ""; // Format tidak dikenal
}

$url = 'https://malt300.com/Layanan/jadwalKapal';
$data = [];
$error_message = null;

try {
    $options = ['http' => ['header' => "User-Agent: Mozilla/5.0\r\n"]];
    $context = stream_context_create($options);
    $html = @file_get_contents($url, false, $context);
    
    if ($html === false) {
        throw new Exception("Tidak bisa mengambil data dari MAL.");
    }

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    @$doc->loadHTML($html);
    libxml_clear_errors();
    $xpath = new DOMXPath($doc);

    // Mencari 'Nama Kapal' (bukan 'NAMA KAPAL')
    $table = $xpath->query("//table[.//th[contains(text(), 'Nama Kapal')]]")->item(0);

    if (!$table) {
        throw new Exception("Tidak bisa menemukan tabel jadwal MAL. Struktur website mungkin berubah.");
    }

    $rows = $xpath->query('.//tr', $table);
    $headerMap = [];

    foreach ($rows as $index => $row) {
        if ($index === 0) {
            $headers = $xpath->query('.//th', $row);
            foreach ($headers as $cellIndex => $cell) {
                $headerText = trim($cell->textContent);
                
                // Menggunakan 'Title Case' sesuai dengan website MAL
                if ($headerText === 'Nama Kapal') $headerMap['vesselName'] = $cellIndex;
                if ($headerText === 'Voy Masuk') $headerMap['voyIn'] = $cellIndex;
                if ($headerText === 'Voy Keluar') $headerMap['voyOut'] = $cellIndex;
                if ($headerText === 'Tanggal Berangkat') $headerMap['etd'] = $cellIndex;
                if ($headerText === 'Open Stack') $headerMap['openStack'] = $cellIndex;
                if ($headerText === 'Tanggal Penutupan') $headerMap['closing'] = $cellIndex;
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
                'etd'        => isset($headerMap['etd']) ? formatMalDate(trim($cells->item($headerMap['etd'])->textContent)) : '',
                'closing'    => isset($headerMap['closing']) ? formatMalDate(trim($cells->item($headerMap['closing'])->textContent)) : '',
                'openStack'  => isset($headerMap['openStack']) ? formatMalDate(trim($cells->item($headerMap['openStack'])->textContent)) : '',
                'eta'        => '', // Sesuai permintaan Anda, dikosongkan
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