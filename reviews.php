<?php
declare(strict_types=1);
require_once __DIR__ . '/log_helper.php';

function reviews_file_path(): string {
    $dir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    return $dir . DIRECTORY_SEPARATOR . 'reviews.json';
}

function default_reviews_payload(): array {
    $now = date('Y-m-d H:i:s');
    return [
        'rating' => 4.8,
        'total_reviews' => 243,
        'justdial_ratings' => 263,
        'source' => 'Google & Justdial Verified Summary',
        'last_updated' => $now,
        'synced_month' => '',
        'next_auto_update' => date('Y-m-t'),
        'reviews' => [
            [
                'id' => 'rev1',
                'author' => 'Verified Justdial Member',
                'rating' => 5,
                'source' => 'Justdial',
                'time_desc' => 'Verified Rating',
                'text' => 'Supportive and attentive trainers who pay equal attention to all trainees without partiality. Great atmosphere for both beginners and serious lifters.',
            ],
            [
                'id' => 'rev2',
                'author' => 'Smriti Nagar Member',
                'rating' => 5,
                'source' => 'Google',
                'time_desc' => '4.8★ Google Summary',
                'text' => 'Well-equipped unisex gym in Smriti Nagar with modern strength machines, cardio setup, and air conditioning. Best place on Junwani Road.',
            ],
            [
                'id' => 'rev3',
                'author' => 'Bhilai Fitness Enthusiast',
                'rating' => 5,
                'source' => 'Community',
                'time_desc' => 'YouTube & Floor Feedback',
                'text' => 'K11 certified coaches, CrossFit battle ropes, rowing machine, and boxing sessions keep workouts challenging and fun.',
            ],
            [
                'id' => 'rev4',
                'author' => 'Local Directory Member',
                'rating' => 5,
                'source' => 'Justdial',
                'time_desc' => 'Verified Rating',
                'text' => 'Clean, hygienic, and motivating environment. Trainers help you with proper form and structured workout splits.',
            ],
            [
                'id' => 'rev5',
                'author' => 'Morning & Evening Trainee',
                'rating' => 5,
                'source' => 'Google',
                'time_desc' => 'Verified Feedback',
                'text' => 'Great variety of functional and hybrid training drills. Note that peak evening hours can be lively, while mornings are quieter.',
            ],
            [
                'id' => 'rev6',
                'author' => 'Long-Term Member',
                'rating' => 5,
                'source' => 'Google & Justdial',
                'time_desc' => 'Est. 2015',
                'text' => 'Operating since 2015 with consistent coaching quality and a welcoming community for weight loss and strength goals.',
            ],
        ],
    ];
}

function fetch_google_places_reviews(string $placeId, string $apiKey, ?string &$errOut = null): ?array {
    $url = 'https://maps.googleapis.com/maps/api/place/details/json?place_id=' . rawurlencode($placeId)
        . '&fields=name,rating,user_ratings_total,reviews&reviews_sort=newest&key=' . rawurlencode($apiKey);
    $raw = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $res = curl_exec($ch);
        if (is_string($res)) $raw = $res;
        else $errOut = 'cURL error: ' . curl_error($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 6]]);
        $res = @file_get_contents($url, false, $ctx);
        if (is_string($res)) $raw = $res;
        else $errOut = 'HTTP request to Google Places API failed.';
    }
    if ($raw === '') return null;
    $json = json_decode($raw, true);
    if (!is_array($json) || ($json['status'] ?? '') !== 'OK' || empty($json['result'])) {
        $errOut = 'Google Places API status: ' . ($json['status'] ?? 'Unknown') . (!empty($json['error_message']) ? ' (' . $json['error_message'] . ')' : '');
        return null;
    }
    $res = $json['result'];
    $mapped = [];
    foreach (($res['reviews'] ?? []) as $idx => $rv) {
        $txt = trim((string) ($rv['text'] ?? ''));
        if ($txt === '') continue;
        $mapped[] = [
            'id' => 'goog_' . ($rv['time'] ?? $idx),
            'author' => trim((string) ($rv['author_name'] ?? 'Google Reviewer')),
            'rating' => max(1, min(5, (int) ($rv['rating'] ?? 5))),
            'source' => 'Google',
            'time_desc' => trim((string) ($rv['relative_time_description'] ?? 'Recent')),
            'text' => $txt,
        ];
    }
    if (!$mapped) {
        $errOut = 'Google Places returned 0 text reviews for this Place ID.';
        return null;
    }
    return [
        'rating' => (float) ($res['rating'] ?? 4.8),
        'total_reviews' => (int) ($res['user_ratings_total'] ?? count($mapped)),
        'reviews' => $mapped,
    ];
}

function load_reviews_data(): array {
    $file = reviews_file_path();
    if (!file_exists($file)) {
        $def = default_reviews_payload();
        @file_put_contents($file, json_encode($def, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $def;
    }
    $saved = json_decode(@file_get_contents($file) ?: '', true);
    return array_merge(default_reviews_payload(), is_array($saved) ? $saved : []);
}

function save_reviews_data(array $data): void {
    @file_put_contents(reviews_file_path(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function reviews_sync_if_due(array $profile, bool $force = false, ?string &$syncErr = null): array {
    $data = load_reviews_data();
    $today = date('Y-m-d');
    $lastDay = date('Y-m-t');
    $curMonth = date('Y-m');
    $prevMonth = date('Y-m', strtotime('first day of last month'));
    $syncedMonth = (string) ($data['synced_month'] ?? '');

    $placeId = trim((string) ($profile['google_place_id'] ?? ''));
    $apiKey = trim((string) ($profile['google_places_api_key'] ?? ''));
    $isDue = $force
        || ($today === $lastDay && $syncedMonth !== $curMonth)
        || ($syncedMonth !== '' && $syncedMonth < $prevMonth);

    if ($isDue && $placeId !== '' && $apiKey !== '') {
        $fetched = fetch_google_places_reviews($placeId, $apiKey, $syncErr);
        if ($fetched) {
            $data['rating'] = $fetched['rating'];
            $data['total_reviews'] = $fetched['total_reviews'];
            $data['source'] = 'Google Reviews (Live)';
            $data['reviews'] = $fetched['reviews'];
            $data['last_updated'] = date('Y-m-d H:i:s');
            $data['synced_month'] = $curMonth;
            $syncedMonth = $curMonth;
            $data['next_auto_update'] = ($today === $lastDay)
                ? date('Y-m-t', strtotime('first day of next month'))
                : $lastDay;
            save_reviews_data($data);
            log_event($force ? 'Admin' : 'System', 'Sync Google Reviews', 'Updated ' . count($fetched['reviews']) . ' reviews (' . $fetched['rating'] . '★ / ' . $fetched['total_reviews'] . ' total)');
            return $data;
        }
    } elseif ($force) {
        $syncErr = 'Enter both Google Place ID and Google Places API Key in Admin Profile first.';
    }

    $data['next_auto_update'] = ($today === $lastDay && $syncedMonth === $curMonth)
        ? date('Y-m-t', strtotime('first day of next month'))
        : $lastDay;
    return $data;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $savedProfile = null;
    $pdo = db();
    if ($pdo) {
        try {
            $row = $pdo->query('SELECT data_json FROM site_profile WHERE id = 1')->fetch();
            if ($row && !empty($row['data_json'])) {
                $savedProfile = json_decode((string) $row['data_json'], true);
            }
        } catch (Throwable $e) {}
    }
    if (!is_array($savedProfile)) {
        $pFile = __DIR__ . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'profile.json';
        $savedProfile = json_decode(@file_get_contents($pFile) ?: '', true);
    }
    $profile = is_array($savedProfile) ? $savedProfile : [];
    $out = reviews_sync_if_due($profile, false);
    $out['google_configured'] = trim((string) ($profile['google_place_id'] ?? '')) !== ''
        && trim((string) ($profile['google_places_api_key'] ?? '')) !== '';
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}
