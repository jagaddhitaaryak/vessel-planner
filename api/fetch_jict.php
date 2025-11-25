<?php
// Set header agar browser tahu ini adalah file JSON
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // Izinkan domain manapun mengakses (untuk testing)

/**
 * Fungsi helper untuk mengubah format tanggal dari JICT (DD/MM/YYYY HH:MM)
 * menjadi format YYYY-MM-DD yang diterima oleh <input type="date">.
 */
function formatJictDate($dateStr) {
    if (empty(trim($dateStr))) {
        return ""; // Kembalikan string kosong jika tidak ada tanggal
    }
    
    // Pisahkan tanggal dan waktu
    $parts = explode(' ', $dateStr);
    $datePart = $parts[0];
    
    // Pisahkan tanggal
    $dateParts = explode('/', $datePart);
    
    if (count($dateParts) === 3) {
        // Susun ulang dari DD/MM/YYYY ke YYYY-MM-DD
        return "{$dateParts[2]}-{$dateParts[1]}-{$dateParts[0]}";
    }
    
    return ""; // Format tidak dikenal
}

$url = 'https://www.jict.co.id/vessel-schedule';
$data = [];
$error_message = null;

try {
    // Siapkan "Context" untuk meniru browser biasa.
    $options = [
        'http' => [
            'header' => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36\r\n"
        ]
    ];
    $context = stream_context_create($options);
    
    // Ambil HTML dari website JICT
    $html = @file_get_contents($url, false, $context);
    
    if ($html === false) {
        throw new Exception("Tidak bisa mengambil data dari JICT. Server mungkin down atau memblokir request.");
    }

    $doc = new DOMDocument();
    libxml_use_internal_errors(true); // Aktifkan penanganan error internal
    @$doc->loadHTML($html); // Gunakan @ untuk menekan warning dari HTML yang mungkin tidak valid
    libxml_clear_errors(); // Bersihkan error dari parser HTML
    
    $xpath = new DOMXPath($doc);

    // Query XPath untuk menemukan tabel yang berisi header "Vessel Name"
    $table = $xpath->query("//table[.//th[contains(text(), 'Vessel Name')]]")->item(0);

    if (!$table) {
        throw new Exception("Tidak bisa menemukan tabel jadwal di halaman JICT. Mungkin struktur website telah berubah.");
    }

    $rows = $xpath->query('.//tr', $table);
    $headerMap = [];

    foreach ($rows as $index => $row) {
        if ($index === 0) {
            // Ini adalah baris Header (TH)
            $headers = $xpath->query('.//th', $row);
            foreach ($headers as $cellIndex => $cell) {
                $headerText = trim($cell->textContent);
                // Buat pemetaan berdasarkan nama kolom di website JICT
                switch ($headerText) {
                    case 'Vessel Name': $headerMap['vesselName'] = $cellIndex; break;
                    case 'Voyage': $headerMap['voyage'] = $cellIndex; break;
                    case 'Arrival': $headerMap['eta'] = $cellIndex; break;
                    case 'Departure': $headerMap['etd'] = $cellIndex; break;
                    case 'Closing': $headerMap['closing'] = $cellIndex; break;
                    case 'Open Stack': $headerMap['openStack'] = $cellIndex; break;
                }
            }
        } else {
            // Ini adalah baris Data (TD)
            $cells = $xpath->query('.//td', $row);
            
            // Cek jika baris valid berdasarkan jumlah sel
            if (!isset($headerMap['vesselName']) || $cells->length < count($headerMap)) {
                continue; // Lewati baris yang tidak lengkap atau header tidak cocok
            }

            // Ambil data berdasarkan posisi kolom yang sudah kita petakan
            $vesselName = trim($cells->item($headerMap['vesselName'])->textContent);
            
            // Lewati jika tidak ada nama kapal (mungkin baris kosong)
            if (empty($vesselName)) {
                continue;
            }

            // === PERUBAHAN ADA DI SINI ===
            $voyageValue = isset($headerMap['voyage']) ? trim($cells->item($headerMap['voyage'])->textContent) : '';
            
            $item = [
                'vesselName' => $vesselName,
                'voyIn'      => $voyageValue,
                'voyOut'     => $voyageValue, // Diisi dengan data yang sama dengan voyIn
                'eta'        => isset($headerMap['eta']) ? formatJictDate(trim($cells->item($headerMap['eta'])->textContent)) : '',
                'etd'        => isset($headerMap['etd']) ? formatJictDate(trim($cells->item($headerMap['etd'])->textContent)) : '',
                'ata'        => '', // JICT tidak punya ATA
                'atd'        => '', // JICT tidak punya ATD
                'closing'    => isset($headerMap['closing']) ? formatJictDate(trim($cells->item($headerMap['closing'])->textContent)) : '',
                'openStack'  => isset($headerMap['openStack']) ? formatJictDate(trim($cells->item($headerMap['openStack'])->textContent)) : '',
            ];
            
            $data[] = $item;
        }
    }

} catch (Exception $e) {
    // Tangani error dan kirim sebagai JSON
    $error_message = $e->getMessage();
}

// Kirim hasilnya sebagai JSON
if ($error_message) {
    echo json_encode(['error' => $error_message, 'data' => []]); // Kirim JSON error yang valid
} else {
    echo json_encode($data); // Kirim data sukses
}

?>