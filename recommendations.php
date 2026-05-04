<?php
session_start();
include 'db_connect.php';

/* =========================
   Helpers - Safe
========================= */
if (!function_exists('h')) {
    function h($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('table_exists')) {
    function table_exists(mysqli $conn, string $table): bool
    {
        try {
            $table = $conn->real_escape_string($table);
            $result = $conn->query("SHOW TABLES LIKE '{$table}'");
            return $result && $result->num_rows > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('table_exists_and_readable')) {
    function table_exists_and_readable(mysqli $conn, string $table): bool
    {
        try {
            if (!table_exists($conn, $table)) {
                return false;
            }
            $table = $conn->real_escape_string($table);
            $result = $conn->query("SELECT 1 FROM `{$table}` LIMIT 1");
            return $result !== false;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('column_exists')) {
    function column_exists(mysqli $conn, string $table, string $column): bool
    {
        try {
            if (!table_exists($conn, $table)) {
                return false;
            }
            $table  = $conn->real_escape_string($table);
            $column = $conn->real_escape_string($column);
            $result = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
            return $result && $result->num_rows > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('first_existing_column')) {
    function first_existing_column(mysqli $conn, string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (column_exists($conn, $table, $column)) {
                return $column;
            }
        }
        return null;
    }
}

if (!function_exists('ensure_ratings_table_structure')) {
    function ensure_ratings_table_structure(mysqli $conn): bool
    {
        try {
            if (!table_exists($conn, 'ratings')) {
                $sql = "CREATE TABLE ratings (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    booking_id INT UNSIGNED NOT NULL,
                    ride_id INT UNSIGNED DEFAULT NULL,
                    rater_id INT UNSIGNED NOT NULL,
                    rated_user_id INT UNSIGNED NOT NULL,
                    rater_role VARCHAR(20) NOT NULL,
                    rating INT NOT NULL,
                    comment TEXT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_rating_booking_id (booking_id),
                    INDEX idx_rating_ride_id (ride_id),
                    INDEX idx_rating_rater_id (rater_id),
                    INDEX idx_rating_rated_user_id (rated_user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

                return (bool)$conn->query($sql);
            }

            if (!table_exists_and_readable($conn, 'ratings')) {
                return false;
            }

            $alterQueries = [];

            if (!column_exists($conn, 'ratings', 'booking_id')) {
                $alterQueries[] = "ALTER TABLE ratings ADD COLUMN booking_id INT UNSIGNED NOT NULL AFTER id";
            }
            if (!column_exists($conn, 'ratings', 'ride_id')) {
                $alterQueries[] = "ALTER TABLE ratings ADD COLUMN ride_id INT UNSIGNED DEFAULT NULL AFTER booking_id";
            }
            if (!column_exists($conn, 'ratings', 'rater_id')) {
                $alterQueries[] = "ALTER TABLE ratings ADD COLUMN rater_id INT UNSIGNED NOT NULL AFTER ride_id";
            }
            if (!column_exists($conn, 'ratings', 'rated_user_id')) {
                $alterQueries[] = "ALTER TABLE ratings ADD COLUMN rated_user_id INT UNSIGNED NOT NULL AFTER rater_id";
            }
            if (!column_exists($conn, 'ratings', 'rater_role')) {
                $alterQueries[] = "ALTER TABLE ratings ADD COLUMN rater_role VARCHAR(20) NOT NULL AFTER rated_user_id";
            }
            if (!column_exists($conn, 'ratings', 'rating')) {
                $alterQueries[] = "ALTER TABLE ratings ADD COLUMN rating INT NOT NULL AFTER rater_role";
            }
            if (!column_exists($conn, 'ratings', 'comment')) {
                $alterQueries[] = "ALTER TABLE ratings ADD COLUMN comment TEXT NULL AFTER rating";
            }
            if (!column_exists($conn, 'ratings', 'created_at')) {
                $alterQueries[] = "ALTER TABLE ratings ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER comment";
            }

            foreach ($alterQueries as $sql) {
                if (!$conn->query($sql)) {
                    return false;
                }
            }

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('normalize_text')) {
    function normalize_text(?string $text): string
    {
        $text = trim((string)$text);
        if ($text === '') {
            return '';
        }

        $map = [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا',
            'ى' => 'ي', 'ة' => 'ه',
            'ؤ' => 'و', 'ئ' => 'ي',
        ];

        $text = strtr($text, $map);
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^\p{Arabic}\p{L}\p{N}\s]/u', ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);

        return trim((string)$text);
    }
}

if (!function_exists('tokenize_text')) {
    function tokenize_text(?string $text): array
    {
        $text = normalize_text($text);
        if ($text === '') {
            return [];
        }

        $tokens = preg_split('/\s+/u', $text) ?: [];
        $stopWords = ['حي', 'منطقه', 'منطقة', 'شارع', 'طريق', 'الى', 'الي', 'ال', 'في', 'عند'];

        $filtered = [];
        foreach ($tokens as $token) {
            $token = trim($token);
            if ($token === '' || in_array($token, $stopWords, true)) {
                continue;
            }
            $filtered[] = $token;
        }

        return array_values(array_unique($filtered));
    }
}

if (!function_exists('parse_time_to_minutes')) {
    function parse_time_to_minutes(?string $time): ?int
    {
        $time = trim((string)$time);
        if ($time === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2})\:(\d{2})$/', $time, $m)) {
            $h = (int)$m[1];
            $i = (int)$m[2];
            if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59) {
                return ($h * 60) + $i;
            }
        }

        $ts = strtotime($time);
        if ($ts !== false) {
            return ((int)date('H', $ts) * 60) + (int)date('i', $ts);
        }

        return null;
    }
}

if (!function_exists('minutes_to_hhmm')) {
    function minutes_to_hhmm(?int $minutes): string
    {
        if ($minutes === null) {
            return '';
        }
        $hours = floor($minutes / 60);
        $mins  = $minutes % 60;
        return sprintf('%02d:%02d', $hours, $mins);
    }
}

if (!function_exists('clamp')) {
    function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}

if (!function_exists('top_frequency_key')) {
    function top_frequency_key(array $items): string
    {
        if (empty($items)) {
            return '';
        }
        arsort($items);
        return (string)array_key_first($items);
    }
}

if (!function_exists('match_text_points')) {
    function match_text_points(?string $candidate, ?string $preferred, int $maxPoints): array
    {
        $candidateNorm = normalize_text($candidate);
        $preferredNorm = normalize_text($preferred);

        if ($preferredNorm === '' || $candidateNorm === '') {
            return [0, 'لا يوجد تفضيل كافٍ للمقارنة'];
        }

        if ($candidateNorm === $preferredNorm) {
            return [$maxPoints, 'تطابق كامل'];
        }

        if (
            mb_strpos($candidateNorm, $preferredNorm) !== false ||
            mb_strpos($preferredNorm, $candidateNorm) !== false
        ) {
            return [(int)round($maxPoints * 0.82), 'تطابق جزئي قوي'];
        }

        $a = tokenize_text($candidateNorm);
        $b = tokenize_text($preferredNorm);

        if (!$a || !$b) {
            return [0, 'لا يوجد تشابه واضح'];
        }

        $common = array_intersect($a, $b);
        $ratio  = count($common) / max(count($a), count($b));

        if ($ratio >= 0.75) {
            return [(int)round($maxPoints * 0.72), 'تشابه مرتفع'];
        }
        if ($ratio >= 0.50) {
            return [(int)round($maxPoints * 0.56), 'تشابه متوسط'];
        }
        if ($ratio > 0) {
            return [(int)round($maxPoints * 0.32), 'تشابه محدود'];
        }

        return [0, 'لا يوجد تشابه واضح'];
    }
}

if (!function_exists('time_points')) {
    function time_points(?string $rideTime, ?string $preferredTime, int $maxPoints = 20): array
    {
        $rideMin = parse_time_to_minutes($rideTime);
        $prefMin = parse_time_to_minutes($preferredTime);

        if ($rideMin === null || $prefMin === null) {
            return [0, 'لا يوجد وقت كافٍ للمقارنة'];
        }

        $diff = abs($rideMin - $prefMin);

        if ($diff <= 15) return [$maxPoints, "فارق {$diff} دقيقة فقط"];
        if ($diff <= 30) return [(int)round($maxPoints * 0.80), "قريب جدًا بفارق {$diff} دقيقة"];
        if ($diff <= 60) return [(int)round($maxPoints * 0.60), "قريب بفارق {$diff} دقيقة"];
        if ($diff <= 90) return [(int)round($maxPoints * 0.40), "مقبول بفارق {$diff} دقيقة"];
        if ($diff <= 120) return [(int)round($maxPoints * 0.20), "بعيد نسبيًا بفارق {$diff} دقيقة"];

        return [0, "الوقت مختلف بفارق {$diff} دقيقة"];
    }
}

if (!function_exists('rating_points')) {
    function rating_points(float $avgRating, int $countRatings, int $maxPoints = 10): array
    {
        if ($avgRating <= 0 || $countRatings <= 0) {
            return [0, 'لا توجد تقييمات كافية'];
        }

        $confidence = min(1, $countRatings / 5);
        $raw = (($avgRating / 5) * $maxPoints) * (0.6 + (0.4 * $confidence));
        $score = (int)round(clamp($raw, 0, $maxPoints));

        return [$score, 'تقييم ' . number_format($avgRating, 1) . '/5 من ' . $countRatings . ' تقييم'];
    }
}

if (!function_exists('seat_fresh_points')) {
    function seat_fresh_points(?int $seats, ?string $createdAt, int $maxPoints = 10): array
    {
        $score = 0;
        $reasons = [];

        if ($seats !== null) {
            if ($seats >= 3) {
                $score += 6;
                $reasons[] = 'مقاعد متاحة جيدة';
            } elseif ($seats === 2) {
                $score += 4;
                $reasons[] = 'مقعدان متاحان';
            } elseif ($seats === 1) {
                $score += 2;
                $reasons[] = 'مقعد واحد متاح';
            } else {
                $reasons[] = 'لا توجد مقاعد كافية';
            }
        } else {
            $score += 4;
            $reasons[] = 'الرحلة متاحة';
        }

        if (!empty($createdAt)) {
            $createdTs = strtotime($createdAt);
            if ($createdTs !== false) {
                $days = (time() - $createdTs) / 86400;
                if ($days <= 1) {
                    $score += 4;
                    $reasons[] = 'منشورة حديثًا';
                } elseif ($days <= 3) {
                    $score += 3;
                    $reasons[] = 'حديثة نسبيًا';
                } elseif ($days <= 7) {
                    $score += 2;
                    $reasons[] = 'ليست قديمة';
                }
            }
        } else {
            $score += 2;
        }

        $score = (int)clamp($score, 0, $maxPoints);
        return [$score, implode(' + ', $reasons)];
    }
}

if (!function_exists('score_label')) {
    function score_label(int $score): string
    {
        if ($score >= 85) return 'مطابقة ممتازة';
        if ($score >= 70) return 'مطابقة قوية';
        if ($score >= 55) return 'مطابقة جيدة';
        if ($score >= 40) return 'مطابقة متوسطة';
        return 'مطابقة ضعيفة';
    }
}

if (!function_exists('ride_has_expired_for_passenger')) {
    function ride_has_expired_for_passenger(?string $date, ?string $time, int $grace_minutes = 30): bool
    {
        $date = trim((string)$date);
        if ($date === '') {
            return false;
        }

        $time = trim((string)$time);

        try {
            if ($time !== '') {
                $rideDatetime = new DateTime($date . ' ' . $time);
                $grace_minutes = max(0, (int)$grace_minutes);

                if ($grace_minutes > 0) {
                    $rideDatetime->modify('+' . $grace_minutes . ' minutes');
                }
            } else {
                $rideDatetime = new DateTime($date . ' 23:59:59');
            }

            $now = new DateTime();
            return $rideDatetime < $now;
        } catch (Throwable $e) {
            return false;
        }
    }
}

/* =========================
   Auth / Session
========================= */
$user_id   = (int)($_SESSION['user_id'] ?? 0);
$full_name = $_SESSION['full_name'] ?? 'المستخدمة';
$role      = $_SESSION['role'] ?? 'passenger';
$is_driver = ($role === 'driver');
$is_passenger = !$is_driver;

/* =========================
   Hide expired rides after grace period
========================= */
$trip_visibility_grace_minutes = 30;

if ($user_id <= 0) {
    header("Location: login.php");
    exit;
}

/* =========================
   Setup / Table checks
========================= */
$error = '';
$notice = '';
$ratings_notice = '';

$ratings_structure_ok = ensure_ratings_table_structure($conn);

$rides_table_ready    = table_exists_and_readable($conn, 'rides');
$bookings_table_ready = table_exists_and_readable($conn, 'bookings');
$users_table_ready    = table_exists_and_readable($conn, 'users');
$ratings_table_ready  = table_exists_and_readable($conn, 'ratings');

if (!$rides_table_ready) {
    $error = 'جدول rides غير موجود أو غير قابل للقراءة.';
}

if (!$ratings_structure_ok || !$ratings_table_ready) {
    $ratings_notice = 'نظام التقييم غير جاهز بالكامل، وسيتم تجاهل عامل التقييم لبعض الرحلات.';
}

$users_name_column = $users_table_ready
    ? first_existing_column($conn, 'users', ['full_name', 'name', 'username'])
    : null;

$rides_id_col      = $rides_table_ready ? first_existing_column($conn, 'rides', ['id']) : null;
$rides_driver_col  = $rides_table_ready ? first_existing_column($conn, 'rides', ['driver_id', 'user_id']) : null;
$rides_from_col    = $rides_table_ready ? first_existing_column($conn, 'rides', ['from_location', 'pickup_location', 'from_area', 'origin', 'start_location']) : null;
$rides_to_col      = $rides_table_ready ? first_existing_column($conn, 'rides', ['to_location', 'destination', 'destination_location', 'to_area']) : null;
$rides_date_col    = $rides_table_ready ? first_existing_column($conn, 'rides', ['departure_date', 'ride_date', 'date']) : null;
$rides_time_col    = $rides_table_ready ? first_existing_column($conn, 'rides', ['departure_time', 'ride_time', 'time']) : null;
$rides_status_col  = $rides_table_ready ? first_existing_column($conn, 'rides', ['status']) : null;
$rides_seats_col   = $rides_table_ready ? first_existing_column($conn, 'rides', ['available_seats', 'seats_available', 'seats']) : null;
$rides_price_col   = $rides_table_ready ? first_existing_column($conn, 'rides', ['price_per_seat', 'price']) : null;
$rides_created_col = $rides_table_ready ? first_existing_column($conn, 'rides', ['created_at', 'created_on']) : null;

$bookings_id_col        = $bookings_table_ready ? first_existing_column($conn, 'bookings', ['id']) : null;
$bookings_ride_col      = $bookings_table_ready ? first_existing_column($conn, 'bookings', ['ride_id']) : null;
$bookings_passenger_col = $bookings_table_ready ? first_existing_column($conn, 'bookings', ['passenger_id', 'user_id', 'student_id', 'rider_id']) : null;
$bookings_status_col    = $bookings_table_ready ? first_existing_column($conn, 'bookings', ['status']) : null;
$bookings_created_col   = $bookings_table_ready ? first_existing_column($conn, 'bookings', ['created_at', 'booking_date', 'id']) : null;

$ratings_rated_user_col = $ratings_table_ready ? first_existing_column($conn, 'ratings', ['rated_user_id']) : null;
$ratings_rating_col     = $ratings_table_ready ? first_existing_column($conn, 'ratings', ['rating']) : null;

foreach ([
    'id' => $rides_id_col,
    'driver' => $rides_driver_col,
    'from' => $rides_from_col,
    'to' => $rides_to_col,
    'date' => $rides_date_col,
    'time' => $rides_time_col
] as $key => $value) {
    if ($error === '' && empty($value)) {
        $error = 'جدول rides لا يحتوي على الأعمدة الأساسية المطلوبة لنظام التوصية.';
        break;
    }
}

/* =========================
   Preference Source
========================= */
$manual_from = trim((string)($_GET['from_area'] ?? ''));
$manual_to   = trim((string)($_GET['to_area'] ?? ''));
$manual_time = trim((string)($_GET['preferred_time'] ?? ''));

$historyFromCounts = [];
$historyToCounts   = [];
$historyTimeCounts = [];
$historyRowsCount  = 0;

if (
    $error === '' &&
    $bookings_table_ready &&
    $bookings_ride_col &&
    $bookings_passenger_col
) {
    try {
        $historyOrder = $bookings_created_col
            ? "b.`{$bookings_created_col}` DESC"
            : "b.`{$bookings_id_col}` DESC";

        $historyWhere = "b.`{$bookings_passenger_col}` = " . (int)$user_id;

        if ($bookings_status_col) {
            $historyWhere .= " AND LOWER(COALESCE(b.`{$bookings_status_col}`, '')) NOT IN ('rejected','cancelled','canceled')";
        }

        $sqlHistory = "
            SELECT
                r.`{$rides_from_col}` AS from_location,
                r.`{$rides_to_col}` AS to_location,
                r.`{$rides_time_col}` AS departure_time
            FROM `bookings` b
            INNER JOIN `rides` r ON r.`{$rides_id_col}` = b.`{$bookings_ride_col}`
            WHERE {$historyWhere}
            ORDER BY {$historyOrder}
            LIMIT 20
        ";

        $historyRes = $conn->query($sqlHistory);
        if ($historyRes) {
            while ($row = $historyRes->fetch_assoc()) {
                $historyRowsCount++;

                $fromKey = normalize_text($row['from_location'] ?? '');
                $toKey   = normalize_text($row['to_location'] ?? '');
                $mins    = parse_time_to_minutes($row['departure_time'] ?? '');

                if ($fromKey !== '') {
                    $historyFromCounts[$fromKey] = ($historyFromCounts[$fromKey] ?? 0) + 1;
                }
                if ($toKey !== '') {
                    $historyToCounts[$toKey] = ($historyToCounts[$toKey] ?? 0) + 1;
                }
                if ($mins !== null) {
                    $bucket = (int)(round($mins / 30) * 30);
                    $historyTimeCounts[$bucket] = ($historyTimeCounts[$bucket] ?? 0) + 1;
                }
            }
            $historyRes->free();
        }
    } catch (Throwable $e) {
        $notice = 'تعذر قراءة سجل الحجوزات السابقة، لكن الصفحة ستعمل بالتفضيل اليدوي.';
    }
}

$preferred_from = $manual_from !== '' ? $manual_from : top_frequency_key($historyFromCounts);
$preferred_to   = $manual_to !== '' ? $manual_to : top_frequency_key($historyToCounts);

$preferred_time = '';
if ($manual_time !== '') {
    $preferred_time = $manual_time;
} elseif (!empty($historyTimeCounts)) {
    arsort($historyTimeCounts);
    $topBucket = (int)array_key_first($historyTimeCounts);
    $preferred_time = minutes_to_hhmm($topBucket);
}

$preference_ready = ($preferred_from !== '' || $preferred_to !== '' || $preferred_time !== '');

/* =========================
   Load candidate rides
========================= */
$recommendations = [];
$total_candidates = 0;
$high_matches = 0;

if ($error === '') {
    try {
        $select = [
            "r.`{$rides_id_col}` AS ride_id",
            "r.`{$rides_driver_col}` AS driver_id",
            "r.`{$rides_from_col}` AS from_location",
            "r.`{$rides_to_col}` AS to_location",
            "r.`{$rides_date_col}` AS departure_date",
            "r.`{$rides_time_col}` AS departure_time"
        ];

        if ($rides_status_col) {
            $select[] = "r.`{$rides_status_col}` AS ride_status";
        } else {
            $select[] = "'active' AS ride_status";
        }

        if ($rides_seats_col) {
            $select[] = "r.`{$rides_seats_col}` AS available_seats";
        } else {
            $select[] = "NULL AS available_seats";
        }

        if ($rides_price_col) {
            $select[] = "r.`{$rides_price_col}` AS price_per_seat";
        } else {
            $select[] = "NULL AS price_per_seat";
        }

        if ($rides_created_col) {
            $select[] = "r.`{$rides_created_col}` AS created_at";
        } else {
            $select[] = "NULL AS created_at";
        }

        $joinUsers = '';
        if ($users_table_ready && $users_name_column) {
            $joinUsers = "LEFT JOIN `users` u ON u.id = r.`{$rides_driver_col}`";
            $select[]  = "u.`{$users_name_column}` AS driver_name";
        } else {
            $select[] = "'السائقة' AS driver_name";
        }

        $where = [];
        $where[] = "r.`{$rides_driver_col}` <> " . (int)$user_id;

        if ($is_passenger) {
            if ($rides_time_col) {
                $where[] = "DATE_ADD(TIMESTAMP(r.`{$rides_date_col}`, r.`{$rides_time_col}`), INTERVAL {$trip_visibility_grace_minutes} MINUTE) >= NOW()";
            } else {
                $where[] = "r.`{$rides_date_col}` >= CURDATE()";
            }
        } else {
            $where[] = "r.`{$rides_date_col}` >= CURDATE()";
        }

        if ($rides_status_col) {
            $where[] = "LOWER(COALESCE(r.`{$rides_status_col}`, '')) NOT IN ('cancelled','canceled','completed','deleted')";
        }

        if ($rides_seats_col) {
            $where[] = "COALESCE(r.`{$rides_seats_col}`, 0) > 0";
        }

        if ($bookings_table_ready && $bookings_ride_col && $bookings_passenger_col) {
            $subWhere = "`{$bookings_passenger_col}` = " . (int)$user_id;

            if ($bookings_status_col) {
                $subWhere .= " AND LOWER(COALESCE(`{$bookings_status_col}`, '')) NOT IN ('rejected','cancelled','canceled')";
            }

            $where[] = "r.`{$rides_id_col}` NOT IN (
                SELECT `{$bookings_ride_col}`
                FROM `bookings`
                WHERE {$subWhere}
            )";
        }

        $sqlRides = "
            SELECT
                " . implode(",\n                ", $select) . "
            FROM `rides` r
            {$joinUsers}
            WHERE " . implode(' AND ', $where) . "
            ORDER BY r.`{$rides_date_col}` ASC, r.`{$rides_time_col}` ASC
            LIMIT 150
        ";

        $resRides = $conn->query($sqlRides);
        $rawRides = [];

        if ($resRides) {
            while ($row = $resRides->fetch_assoc()) {
                if (
                    $is_passenger &&
                    ride_has_expired_for_passenger(
                        $row['departure_date'] ?? '',
                        $row['departure_time'] ?? '',
                        $trip_visibility_grace_minutes
                    )
                ) {
                    continue;
                }

                $rawRides[] = $row;
            }
            $resRides->free();
        }

        $total_candidates = count($rawRides);

        $driverRatings = [];
        $driverIds = [];

        foreach ($rawRides as $ride) {
            $driverId = (int)($ride['driver_id'] ?? 0);
            if ($driverId > 0) {
                $driverIds[$driverId] = $driverId;
            }
        }

        if (
            !empty($driverIds) &&
            $ratings_table_ready &&
            $ratings_rated_user_col &&
            $ratings_rating_col
        ) {
            try {
                $ids = implode(',', array_map('intval', array_values($driverIds)));
                $sqlRatings = "
                    SELECT
                        `{$ratings_rated_user_col}` AS rated_user_id,
                        AVG(`{$ratings_rating_col}`) AS avg_rating,
                        COUNT(*) AS total_ratings
                    FROM `ratings`
                    WHERE `{$ratings_rated_user_col}` IN ({$ids})
                    GROUP BY `{$ratings_rated_user_col}`
                ";

                $resRatings = $conn->query($sqlRatings);
                if ($resRatings) {
                    while ($rr = $resRatings->fetch_assoc()) {
                        $driverRatings[(int)$rr['rated_user_id']] = [
                            'avg'   => (float)$rr['avg_rating'],
                            'count' => (int)$rr['total_ratings'],
                        ];
                    }
                    $resRatings->free();
                }
            } catch (Throwable $e) {
                $ratings_notice = 'تعذر قراءة تقييمات بعض السائقات، لذلك بعض الدرجات قد لا تشمل عامل التقييم.';
            }
        }

        foreach ($rawRides as $ride) {
            $driverId = (int)($ride['driver_id'] ?? 0);

            list($fromScore, $fromReasonRaw) = match_text_points($ride['from_location'] ?? '', $preferred_from, 35);
            list($toScore, $toReasonRaw)     = match_text_points($ride['to_location'] ?? '', $preferred_to, 25);
            list($timeScore, $timeReasonRaw) = time_points($ride['departure_time'] ?? '', $preferred_time, 20);

            $avgRating   = isset($driverRatings[$driverId]) ? (float)$driverRatings[$driverId]['avg'] : 0.0;
            $countRating = isset($driverRatings[$driverId]) ? (int)$driverRatings[$driverId]['count'] : 0;
            list($ratingScore, $ratingReasonRaw) = rating_points($avgRating, $countRating, 10);

            $seatsValue = isset($ride['available_seats']) ? (int)$ride['available_seats'] : null;
            list($seatScore, $seatReasonRaw) = seat_fresh_points($seatsValue, $ride['created_at'] ?? null, 10);

            $totalScore = (int)clamp($fromScore + $toScore + $timeScore + $ratingScore + $seatScore, 0, 100);

            if ($totalScore >= 70) {
                $high_matches++;
            }

            $reasons = [
                'منطقة الانطلاق: ' . $fromReasonRaw . " ({$fromScore}/35)",
                'الوجهة: ' . $toReasonRaw . " ({$toScore}/25)",
                'وقت الرحلة: ' . $timeReasonRaw . " ({$timeScore}/20)",
                'تقييم السائقة: ' . $ratingReasonRaw . " ({$ratingScore}/10)",
                'التوفر وحداثة الرحلة: ' . $seatReasonRaw . " ({$seatScore}/10)",
            ];

            $recommendations[] = [
                'ride_id'         => (int)$ride['ride_id'],
                'driver_id'       => $driverId,
                'driver_name'     => $ride['driver_name'] ?? 'السائقة',
                'from_location'   => $ride['from_location'] ?? '',
                'to_location'     => $ride['to_location'] ?? '',
                'departure_date'  => $ride['departure_date'] ?? '',
                'departure_time'  => $ride['departure_time'] ?? '',
                'ride_status'     => $ride['ride_status'] ?? 'active',
                'available_seats' => $ride['available_seats'],
                'price_per_seat'  => $ride['price_per_seat'],
                'avg_rating'      => $avgRating,
                'rating_count'    => $countRating,
                'score'           => $totalScore,
                'label'           => score_label($totalScore),
                'reasons'         => $reasons,
            ];
        }

        usort($recommendations, function ($a, $b) {
            if ($a['score'] === $b['score']) {
                $aTime = strtotime(($a['departure_date'] ?? '') . ' ' . ($a['departure_time'] ?? ''));
                $bTime = strtotime(($b['departure_date'] ?? '') . ' ' . ($b['departure_time'] ?? ''));
                return $aTime <=> $bTime;
            }
            return $b['score'] <=> $a['score'];
        });

        $recommendations = array_slice($recommendations, 0, 20);

        if ($historyRowsCount === 0 && $manual_from === '' && $manual_to === '' && $manual_time === '') {
            $notice = 'لا يوجد سجل حجوزات كافٍ لبناء تفضيل تلقائي. أدخلي الحي والوجهة والوقت يدويًا لتحسين النتائج.';
        }

    } catch (Throwable $e) {
        $error = 'حدث خطأ أثناء تحميل الرحلات المقترحة: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التوصيات | دربنا واحد</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap">
    <style>
        :root{
            --pink:#ec4899;
            --pink2:#f472b6;
            --purple:#8b5cf6;
            --purple2:#7c3aed;
            --text:#374151;
            --muted:#7b8190;
            --line:rgba(236,72,153,.10);
            --glass:rgba(255,255,255,.78);
            --glass-strong:rgba(255,255,255,.86);
            --shadow:0 12px 32px rgba(236,72,153,.08);
            --shadow-soft:0 8px 24px rgba(31,41,55,.05);
        }

        *{box-sizing:border-box}
        html,body{margin:0;padding:0}

        body{
            font-family:"Cairo",sans-serif;
            min-height:100vh;
            color:var(--text);
            background:
                radial-gradient(circle at top left, rgba(244,114,182,.16), transparent 28%),
                radial-gradient(circle at top right, rgba(196,181,253,.18), transparent 30%),
                linear-gradient(180deg,#fffafb 0%, #fffefe 100%);
        }

        a{text-decoration:none}
        button,input,select,textarea{font-family:"Cairo",sans-serif}

        .container{
            width:min(1220px,94%);
            margin:0 auto;
        }

        .page-container{
            width:min(1080px,100%);
            margin:0 auto;
        }

        .topbar{
            position:sticky;
            top:0;
            z-index:50;
            backdrop-filter:blur(12px);
            -webkit-backdrop-filter:blur(12px);
            background:rgba(255,255,255,.52);
            border-bottom:1px solid rgba(236,72,153,.08);
        }

        .topbar-inner{
            min-height:78px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:16px;
            flex-wrap:wrap;
            padding:14px 0;
        }

        .brand-mark{
            width:48px;
            height:48px;
            border-radius:16px;
            display:flex;
            align-items:center;
            justify-content:center;
            background:linear-gradient(135deg,#fce7f3 0%,#ede9fe 100%);
            box-shadow:var(--shadow-soft);
            overflow:hidden;
            flex-shrink:0;
        }

        .brand-mark img{
            width:60px;
            height:60px;
            display:block;
            border-radius:12px;
        }

        .nav-links{
            display:flex;
            align-items:center;
            gap:10px;
            flex-wrap:wrap;
        }

        .nav-link{
            padding:10px 16px;
            border-radius:999px;
            color:#667085;
            font-size:14px;
            font-weight:700;
            background:rgba(255,255,255,.56);
            border:1px solid rgba(236,72,153,.08);
            transition:all .22s ease;
        }

        .nav-link:hover,
        .nav-link.active{
            color:#fff;
            background:linear-gradient(90deg,#8b5cf6 0%,#d946ef 50%,#ec4899 100%);
            border-color:transparent;
            box-shadow:0 10px 22px rgba(217,70,239,.18);
            transform:translateY(-2px);
        }

        .page{
            padding:22px 0 34px;
        }

        .hero-card,
        .section-card,
        .filter-card,
        .ride-card,
        .empty-state{
            position:relative;
            border-radius:24px;
            background:linear-gradient(180deg, rgba(255,255,255,.72) 0%, rgba(255,247,252,.86) 100%);
            border:1px solid rgba(255,255,255,.65);
            box-shadow:var(--shadow);
            backdrop-filter:blur(14px);
            -webkit-backdrop-filter:blur(14px);
            overflow:hidden;
        }

        .hero-card::before,
        .section-card::before,
        .filter-card::before,
        .ride-card::before,
        .empty-state::before{
            content:"";
            position:absolute;
            top:0;
            right:18px;
            left:18px;
            height:4px;
            border-radius:999px;
            background:linear-gradient(90deg,#ff4db8,#d946ef,#8b5cf6);
        }

        .hero-card{
            padding:22px 24px;
            margin-bottom:18px;
        }

        .hero-grid{
            display:grid;
            grid-template-columns:1.2fr .9fr;
            gap:18px;
            align-items:center;
        }

        .hero-badge{
            display:inline-flex;
            align-items:center;
            gap:8px;
            padding:6px 12px;
            border-radius:999px;
            background:linear-gradient(180deg, rgba(253,242,248,.96), rgba(245,243,255,.96));
            border:1px solid #f2d7e8;
            color:#c026d3;
            font-size:12px;
            font-weight:700;
            margin-bottom:10px;
        }

        .hero-title{
            margin:0;
            font-size:24px;
            line-height:1.35;
            font-weight:700;
            color:#374151;
        }

        .hero-text{
            margin:8px 0 0;
            font-size:13px;
            font-weight:500;
            line-height:1.75;
            color:#7b8190;
        }

        .hero-actions{
            margin-top:16px;
            display:flex;
            gap:10px;
            flex-wrap:wrap;
        }

        .hero-pills{
            margin-top:14px;
            display:grid;
            grid-template-columns:repeat(4, minmax(0,1fr));
            gap:10px;
        }

        .hero-pill{
            padding:10px 14px;
            border-radius:16px;
            background:rgba(255,255,255,.72);
            border:1px solid rgba(236,72,153,.10);
            box-shadow:var(--shadow-soft);
            text-align:center;
        }

        .hero-pill .value{
            font-size:17px;
            margin-bottom:4px;
            font-weight:800;
            color:#7c3aed;
            line-height:1;
        }

        .hero-pill .label{
            font-size:12px;
            font-weight:600;
            color:#7b8190;
        }

        .layout{
            display:grid;
            grid-template-columns:minmax(0,1fr) 300px;
            gap:16px;
            align-items:start;
        }

        .section-card,
        .filter-card{
            padding:20px 18px;
        }

        .section-head{
            display:flex;
            align-items:flex-end;
            justify-content:space-between;
            gap:12px;
            flex-wrap:wrap;
            margin-bottom:14px;
        }

        .section-title{
            margin:0;
            font-size:22px;
            font-weight:700;
            color:#374151;
            line-height:1.3;
        }

        .section-subtitle{
            margin:4px 0 0;
            color:#8b95a7;
            font-size:13px;
            font-weight:500;
            line-height:1.8;
        }

        .form-grid,
        .filters{
            display:grid;
            gap:12px;
        }

        .field{
            display:grid;
            gap:6px;
        }

        .field label{
            font-size:12px;
            font-weight:700;
            color:#7b8190;
        }

        .field input,
        .field select{
            width:100%;
            min-height:44px;
            border:1px solid rgba(236,72,153,.10);
            border-radius:14px;
            padding:10px 14px;
            background:rgba(255,255,255,.92);
            color:#374151;
            font-size:13px;
            font-weight:600;
            outline:none;
            transition:.2s ease;
        }

        .field input:focus,
        .field select:focus{
            border-color:rgba(139,92,246,.35);
            box-shadow:0 0 0 4px rgba(139,92,246,.08);
        }

        .actions{
            display:flex;
            gap:10px;
            flex-wrap:wrap;
            margin-top:4px;
        }

        .btn,
        .btn-outline,
        .btn-soft{
            min-height:42px;
            border:none;
            border-radius:16px;
            padding:0 18px;
            font-size:13px;
            font-weight:800;
            cursor:pointer;
            transition:all .22s ease;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            white-space:nowrap;
        }

        .btn{
            color:#fff;
            background:linear-gradient(90deg,#ec4899 0%, #d946ef 100%);
            box-shadow:0 12px 24px rgba(236,72,153,.18);
        }

        .btn:hover,
        .btn-outline:hover,
        .btn-soft:hover{
            transform:translateY(-2px);
        }

        .btn-outline{
            color:#7c3aed;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(167,139,250,.26);
        }

        .btn-soft{
            color:#7c3aed;
            background:linear-gradient(180deg,#faf5ff 0%, #fff 100%);
            border:1px solid rgba(167,139,250,.26);
        }

        .results-head{
            margin:0 0 14px;
            display:flex;
            align-items:flex-end;
            justify-content:space-between;
            gap:12px;
            flex-wrap:wrap;
        }

        .cards{
            display:grid;
            gap:14px;
        }

        .ride-card{
            padding:18px 18px 16px;
        }

        .ride-head{
            display:flex;
            align-items:flex-start;
            justify-content:space-between;
            gap:12px;
            flex-wrap:wrap;
            margin-bottom:14px;
        }

        .route-line{
            flex:1;
        }

        .route-title{
            margin:0;
            font-size:22px;
            font-weight:700;
            color:#374151;
            line-height:1.45;
        }

        .route-subtitle{
            margin:4px 0 0;
            color:#8b95a7;
            font-size:13px;
            font-weight:500;
            line-height:1.8;
        }

        .route-meta{
            display:flex;
            flex-wrap:wrap;
            gap:8px;
            margin-top:10px;
        }

        .meta-chip{
            display:inline-flex;
            align-items:center;
            gap:6px;
            padding:7px 12px;
            border-radius:999px;
            background:linear-gradient(180deg, rgba(253,242,248,.96), rgba(245,243,255,.96));
            border:1px solid #f2d7e8;
            color:#7c3aed;
            font-size:11px;
            font-weight:700;
        }

        .score-badge{
            min-width:86px;
            padding:10px 14px;
            border-radius:16px;
            display:flex;
            flex-direction:column;
            align-items:center;
            justify-content:center;
            background:linear-gradient(135deg,#8b5cf6 0%,#d946ef 50%,#ec4899 100%);
            color:#fff;
            box-shadow:0 10px 20px rgba(217,70,239,.18);
            text-align:center;
            gap:4px;
        }

        .score-badge .num{
            font-size:18px;
            font-weight:800;
            line-height:1;
        }

        .score-badge .txt{
            font-size:11px;
            font-weight:700;
            line-height:1.4;
        }

        .ride-grid{
            display:grid;
            grid-template-columns:repeat(2, minmax(0,1fr));
            gap:12px;
        }

        .info-box{
            grid-column:1 / -1;
            padding:14px;
            border-radius:18px;
            background:rgba(255,255,255,.78);
            border:1px solid rgba(236,72,153,.08);
        }

        .sub-heading{
            margin:0 0 10px;
            font-size:14px;
            font-weight:700;
            color:#7c3aed;
        }

        .info-grid{
            display:grid;
            grid-template-columns:repeat(2, minmax(0,1fr));
            gap:10px;
        }

        .kv{
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:10px;
            padding:10px 12px;
            min-height:52px;
            border-radius:14px;
            background:rgba(255,255,255,.86);
            border:1px solid rgba(236,72,153,.08);
        }

        .k{
            color:#7b8190;
            font-size:13px;
            font-weight:600;
        }

        .v{
            color:#374151;
            font-size:13px;
            font-weight:700;
            text-align:left;
            line-height:1.8;
        }

        .ride-actions{
            display:flex;
            gap:10px;
            flex-wrap:wrap;
            margin-top:14px;
        }

        .alerts{
            margin:16px 0 0;
            display:grid;
            gap:10px;
        }

        .alert{
            padding:14px 16px;
            border-radius:16px;
            font-size:13px;
            font-weight:700;
        }

        .alert.success{
            background:#ecfdf5;
            color:#065f46;
            border:1px solid #a7f3d0;
        }

        .alert.error{
            background:#fff1f2;
            color:#9f1239;
            border:1px solid #fecdd3;
        }

        .alert.warning{
            background:#fffbeb;
            color:#92400e;
            border:1px solid #fcd34d;
        }

        .empty-state{
            padding:30px 20px;
            text-align:center;
        }

        .empty-state .icon{
            font-size:34px;
            line-height:1;
        }

        .empty-state h3{
            margin:14px 0 8px;
            font-size:21px;
            font-weight:700;
            color:#374151;
        }

        .empty-state p{
            margin:0;
            font-size:13px;
            font-weight:500;
            color:#7b8190;
            line-height:1.9;
        }

        @media (max-width:1100px){
            .hero-grid,
            .layout{
                grid-template-columns:1fr;
            }

            .hero-pills{
                grid-template-columns:repeat(2,minmax(0,1fr));
            }

            .info-grid{
                grid-template-columns:repeat(2,minmax(0,1fr));
            }
        }

        @media (max-width:700px){
            .topbar-inner,
            .nav-links{
                justify-content:center;
            }

            .page{
                padding:22px 0 40px;
            }

            .hero-card,
            .section-card,
            .filter-card,
            .ride-card,
            .empty-state{
                border-radius:22px;
            }

            .hero-card,
            .section-card,
            .filter-card,
            .ride-card{
                padding:18px 16px;
            }

            .hero-title,
            .section-title{
                font-size:22px;
            }

            .hero-pills,
            .info-grid{
                grid-template-columns:1fr;
            }

            .ride-grid{
                grid-template-columns:1fr;
            }

            .actions,
            .hero-actions,
            .ride-actions{
                flex-direction:column;
            }

            .btn,
            .btn-outline,
            .btn-soft{
                width:100%;
            }

            .score-badge{
                width:100%;
                min-width:unset;
            }

            .route-title{
                font-size:19px;
            }
        }
    </style>
</head>
<body>

<div class="topbar">
    <div class="container topbar-inner">
        <div class="brand-mark">
            <img src="images/logo.png" alt="شعار الشركة">
        </div>

        <nav class="nav-links">
            <a class="nav-link" href="dashboard.php">الرئيسية</a>

            <?php if ($is_driver): ?>
                <a class="nav-link" href="add_ride.php">إضافة رحلة</a>
                <a class="nav-link" href="my_rides.php">رحلاتي</a>
                <a class="nav-link" href="my_bookings.php">حجوزاتي</a>
            <?php else: ?>
                <a class="nav-link" href="search_rides.php">استعراض الرحلات</a>
                <a class="nav-link" href="my_bookings.php">حجوزاتي</a>
            <?php endif; ?>

            <a class="nav-link active" href="recommendations.php">التوصيات</a>
            <a class="nav-link" href="messages.php">الدردشة</a>
            <a class="nav-link" href="logout.php">تسجيل الخروج</a>
        </nav>
    </div>
</div>

<div class="page">
    <div class="container">
        <div class="page-container">

            <section class="hero-card">
                <div class="hero-grid">
                    <div>
                        <div class="hero-badge">نظام توصية ذكي</div>
                        <h1 class="hero-title">أهلًا <?php echo h($full_name); ?> 👋</h1>
                        <p class="hero-text">
                            هنا تظهر لك أفضل الرحلات المقترحة بناءً على التفضيلات السابقة أو المدخلة يدويًا،
                            ويتم ترتيب النتائج بدرجة من 100 حسب الانطلاق والوجهة والوقت وتقييم السائقة وتوفر المقاعد.
                        </p>

                        <div class="hero-actions">
                            <a class="btn" href="recommendations.php">تحديث الصفحة</a>
                            <a class="btn-outline" href="search_rides.php">استعراض كل الرحلات</a>
                        </div>
                    </div>

                    <div class="hero-pills">
                        <div class="hero-pill">
                            <div class="value"><?php echo (int)$total_candidates; ?></div>
                            <div class="label">الرحلات المفحوصة</div>
                        </div>
                        <div class="hero-pill">
                            <div class="value"><?php echo (int)$high_matches; ?></div>
                            <div class="label">مطابقات قوية</div>
                        </div>
                        <div class="hero-pill">
                            <div class="value"><?php echo (int)$historyRowsCount; ?></div>
                            <div class="label">حجوزات سابقة</div>
                        </div>
                        <div class="hero-pill">
                            <div class="value"><?php echo $preference_ready ? 'نعم' : 'لا'; ?></div>
                            <div class="label">جاهزية التفضيل</div>
                        </div>
                    </div>
                </div>

                <?php if ($error !== '' || $notice !== '' || $ratings_notice !== ''): ?>
                    <div class="alerts">
                        <?php if ($error !== ''): ?>
                            <div class="alert error"><?php echo h($error); ?></div>
                        <?php endif; ?>

                        <?php if ($notice !== ''): ?>
                            <div class="alert warning"><?php echo h($notice); ?></div>
                        <?php endif; ?>

                        <?php if ($ratings_notice !== ''): ?>
                            <div class="alert warning"><?php echo h($ratings_notice); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <div class="layout">
                <main>
                    <div class="results-head">
                        <div>
                            <h2 class="section-title">الرحلات المقترحة</h2>
                            <p class="section-subtitle">مرتبة من الأعلى إلى الأقل حسب درجة التوصية النهائية</p>
                        </div>
                    </div>

                    <?php if ($error === '' && empty($recommendations)): ?>
                        <div class="empty-state">
                            <div class="icon">🧭</div>
                            <h3>لا توجد رحلات مناسبة حاليًا</h3>
                            <p>جرّبي تغيير الحي أو الوجهة أو الوقت، أو انتظري حتى تتم إضافة رحلات جديدة.</p>
                            <div class="actions" style="justify-content:center; margin-top:14px;">
                                <a class="btn" href="search_rides.php">استعراض كل الرحلات</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="cards">
                            <?php foreach ($recommendations as $ride): ?>
                                <div class="ride-card">
                                    <div class="ride-head">
                                        <div class="route-line">
                                            <h3 class="route-title">
                                                <?php echo h($ride['from_location']); ?>
                                                ←
                                                <?php echo h($ride['to_location']); ?>
                                            </h3>

                                            <p class="route-subtitle">السائقة: <?php echo h($ride['driver_name']); ?></p>

                                            <div class="route-meta">
                                                <span class="meta-chip">📅 <?php echo h($ride['departure_date']); ?></span>
                                                <span class="meta-chip">🕒 <?php echo h($ride['departure_time']); ?></span>
                                                <span class="meta-chip">👩‍✈️ <?php echo h($ride['driver_name']); ?></span>
                                            </div>
                                        </div>

                                        <div class="score-badge">
                                            <span class="num"><?php echo (int)$ride['score']; ?></span>
                                            <span class="txt"><?php echo h($ride['label']); ?></span>
                                        </div>
                                    </div>

                                    <div class="info-box">
                                        <h4 class="sub-heading">معلومات الرحلة</h4>

                                        <div class="info-grid">
                                            <div class="kv">
                                                <div class="k">رقم الرحلة</div>
                                                <div class="v"><?php echo (int)$ride['ride_id']; ?></div>
                                            </div>

                                            <div class="kv">
                                                <div class="k">اسم السائقة</div>
                                                <div class="v"><?php echo h($ride['driver_name']); ?></div>
                                            </div>

                                            <div class="kv">
                                                <div class="k">المقاعد المتاحة</div>
                                                <div class="v">
                                                    <?php echo $ride['available_seats'] !== null ? (int)$ride['available_seats'] : '—'; ?>
                                                </div>
                                            </div>

                                            <div class="kv">
                                                <div class="k">السعر لكل مقعد</div>
                                                <div class="v">
                                                    <?php echo $ride['price_per_seat'] !== null && $ride['price_per_seat'] !== '' ? h($ride['price_per_seat']) . ' ر.س' : '—'; ?>
                                                </div>
                                            </div>

                                            <div class="kv">
                                                <div class="k">التقييم</div>
                                                <div class="v">
                                                    <?php
                                                    echo $ride['rating_count'] > 0
                                                        ? h(number_format((float)$ride['avg_rating'], 1) . ' / 5')
                                                        : 'بدون تقييمات';
                                                    ?>
                                                </div>
                                            </div>

                                            <div class="kv">
                                                <div class="k">عدد التقييمات</div>
                                                <div class="v"><?php echo (int)$ride['rating_count']; ?></div>
                                            </div>
                                        </div>

                                        <div class="ride-actions">
                                            <a class="btn-outline" href="messages.php?user_id=<?php echo (int)$ride['driver_id']; ?>&ride_id=<?php echo (int)$ride['ride_id']; ?>">
                                                مراسلة السائقة
                                            </a>
                                            <a class="btn-soft" href="search_rides.php">
                                                استعراض الرحلات
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </main>

                <aside class="filter-card">
                    <h2 class="section-title">تخصيص التوصيات</h2>
                    <p class="section-subtitle">
                        إذا لم يكن السجل كافيًا، أدخلي الحي والوجهة والوقت يدويًا لتحسين ترتيب النتائج.
                    </p>

                    <form method="get" class="form-grid">
                        <div class="field">
                            <label for="from_area">حي الانطلاق</label>
                            <input
                                id="from_area"
                                name="from_area"
                                type="text"
                                placeholder="مثال: النرجس"
                                value="<?php echo h($manual_from !== '' ? $manual_from : $preferred_from); ?>"
                            >
                        </div>

                        <div class="field">
                            <label for="to_area">الوجهة</label>
                            <input
                                id="to_area"
                                name="to_area"
                                type="text"
                                placeholder="مثال: بوابة الجامعة"
                                value="<?php echo h($manual_to !== '' ? $manual_to : $preferred_to); ?>"
                            >
                        </div>

                        <div class="field">
                            <label for="preferred_time">الوقت المناسب</label>
                            <input
                                id="preferred_time"
                                name="preferred_time"
                                type="time"
                                value="<?php echo h($manual_time !== '' ? $manual_time : $preferred_time); ?>"
                            >
                        </div>

                        <div class="actions">
                            <button class="btn" type="submit">تحديث التوصيات</button>
                            <a class="btn-outline" href="recommendations.php">إعادة تعيين</a>
                        </div>
                    </form>
                </aside>
            </div>

        </div>
    </div>
</div>

</body>
</html>
