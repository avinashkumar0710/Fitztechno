<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function default_site_profile(): array {
    return [
        'gym_name' => 'Fitz Techno Gym',
        'owner_name' => 'Coach Shyam',
        'phone' => '7389977223',
        'phone_display' => '+91 73899 77223',
        'whatsapp' => '917389977223',
        'email' => '',
        'address' => '1st Floor, Sangam Complex (Above Sangam Sweets), Shop 201 & 202, Junwani Rd, Near Smriti Nagar Police Station, Bhilai, CG 490020',
        'short_address' => '1st Floor, Sangam Complex, Smriti Nagar, Bhilai',
        'morning_hours' => 'Opens 6:00 AM',
        'evening_hours' => '4:00 PM – 10:00 PM',
        'plus_code' => '6889+73 Bhilai, Chhattisgarh',
        'instagram' => 'https://www.instagram.com/fitztechnogym/',
        'youtube' => 'https://www.youtube.com/@fitztechnogym6702',
    ];
}

$saved = null;
$pdo = db();
if ($pdo) {
    try {
        $row = $pdo->query('SELECT data_json FROM site_profile WHERE id = 1')->fetch();
        if ($row && !empty($row['data_json'])) {
            $saved = json_decode((string) $row['data_json'], true);
        }
    } catch (Throwable $e) {
        // fallback to JSON
    }
}

if (!is_array($saved)) {
    $dir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $file = $dir . DIRECTORY_SEPARATOR . 'profile.json';
    if (!file_exists($file)) {
        @file_put_contents($file, json_encode(default_site_profile(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    $saved = json_decode(@file_get_contents($file) ?: '', true);
}

$profile = array_merge(default_site_profile(), is_array($saved) ? $saved : []);
unset($profile['pass_hash'], $profile['google_places_api_key'], $profile['google_place_id']);

echo json_encode($profile, JSON_UNESCAPED_UNICODE);
