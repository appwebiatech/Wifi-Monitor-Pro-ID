<?php
// data.php - VERSI FINAL KOMPLIT (PING + WIFI INFO + HISTORY)
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');
error_reporting(0);
date_default_timezone_set('Asia/Jakarta');

$history_file = 'history.json';

// --- FUNGSI 1: AMBIL INFO WIFI (SSID & PASSWORD) ---
function get_wifi_info() {
    $ssid = "Tidak Terdeteksi";
    $password = "********";
    
    // Khusus Windows
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        $output_ssid = [];
        exec("netsh wlan show interfaces", $output_ssid);
        foreach ($output_ssid as $line) {
            if (preg_match('/^\s*SSID\s*:\s*(.*)$/', $line, $matches)) {
                $ssid = trim($matches[1]);
                break;
            }
        }

        if ($ssid != "Tidak Terdeteksi") {
            $output_pass = [];
            exec("netsh wlan show profile name=\"$ssid\" key=clear", $output_pass);
            foreach ($output_pass as $line) {
                if (preg_match('/(Key Content|Konten Kunci)\s*:\s*(.*)$/', $line, $matches)) {
                    $password = trim($matches[2]);
                    break;
                }
            }
        }
    }
    return ["ssid" => $ssid, "password" => $password];
}

// --- FUNGSI 2: PING LATENCY ---
function get_ping($ip) {
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        $cmd = "ping -n 1 -w 30 $ip"; // Timeout cepat 30ms
    } else {
        $cmd = "ping -c 1 -W 1 $ip";
    }
    $output = [];
    exec($cmd, $output);
    $result = implode(" ", $output);
    if (preg_match('/time[=<]([\d\.]+)ms/i', $result, $matches)) {
        return round($matches[1]) . " ms";
    }
    return "-";
}

// --- 3. DETEKSI IP ROUTER ---
$local_ip = getHostByName(getHostName());
$router_ip = '192.168.1.1'; 
$network_prefix = "192.168.1";

exec('ipconfig', $output_ip);
foreach ($output_ip as $line) {
    if (preg_match('/Gateway.*:\s+([0-9.]+)/i', $line, $matches)) {
        if ($matches[1] != '0.0.0.0' && !empty($matches[1])) {
            $router_ip = $matches[1];
            $parts = explode('.', $router_ip);
            $network_prefix = $parts[0] . '.' . $parts[1] . '.' . $parts[2];
            break;
        }
    }
}

// --- 4. PING SWEEP (Agar Perangkat Terdeteksi) ---
if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
    // Scan 15 IP pertama saja biar cepat
    for ($i = 1; $i <= 15; $i++) {
        $target = "$network_prefix.$i";
        if ($target == $local_ip) continue;
        exec("ping -n 1 -w 10 $target");
    }
}

// --- 5. HISTORY MANAGEMENT ---
$database = [];
if (file_exists($history_file)) {
    $content = file_get_contents($history_file);
    if (!empty($content)) {
        $database = json_decode($content, true);
    }
}
if (!is_array($database)) $database = [];

// Reset status jadi offline dulu
foreach ($database as $mac => $val) {
    $database[$mac]['status'] = 'offline';
    $database[$mac]['ping'] = '-';
}

// --- 6. SCAN ARP ---
$output_arp = [];
exec('arp -a', $output_arp);
$now_time = date("H:i:s");

foreach ($output_arp as $baris) {
    $baris = trim(preg_replace('/\s+/', ' ', $baris));
    $kolom = explode(' ', $baris);

    if (count($kolom) >= 3) {
        $ip = $kolom[0];
        $mac = strtoupper($kolom[1]);
        $type = $kolom[2];

        if (filter_var($ip, FILTER_VALIDATE_IP) && $type === 'dynamic' && strpos($ip, $network_prefix) === 0) {
            
            $nama = "Perangkat User";
            
            if ($ip == $router_ip) {
                $nama = "ROUTER UTAMA";
            } else if (isset($database[$mac]['name']) && strpos($database[$mac]['name'], "Perangkat") === false) {
                $nama = $database[$mac]['name'];
            } else {
                // Cek hostname (timeout di-suppress)
                $host = @gethostbyaddr($ip);
                if ($host && $host !== $ip) $nama = $host;
            }

            // Update data perangkat
            $database[$mac] = [
                'name' => $nama,
                'ip' => $ip,
                'mac' => $mac,
                'status' => 'online',
                'last_seen' => $now_time,
                'ping' => get_ping($ip) // Ambil nilai ping
            ];
        }
    }
}

// Tambah Server Sendiri
$database['SERVER'] = [
    'name' => "Laptop Admin (Host)",
    'ip' => $local_ip,
    'mac' => 'THIS-DEVICE',
    'status' => 'online',
    'last_seen' => $now_time,
    'ping' => '0 ms'
];

// Simpan History
file_put_contents($history_file, json_encode($database));

// Urutkan data
$output_devices = array_values($database);
usort($output_devices, function($a, $b) {
    if ($a['status'] != $b['status']) return $a['status'] == 'online' ? -1 : 1;
    return 0;
});

// OUTPUT JSON LENGKAP
echo json_encode([
    "router_gateway" => $router_ip,
    "wifi_info" => get_wifi_info(), // PENTING: Ini yang bikin HTML tidak error
    "devices" => $output_devices
]);
?>