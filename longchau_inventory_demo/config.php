<?php
// Bật hiển thị lỗi để tiện debug
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Khởi tạo session nếu chưa khởi tạo
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cấu hình kết nối Database
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'longchau_inventory');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    die("Lỗi kết nối cơ sở dữ liệu: " . $e->getMessage());
}

// Thiết lập timezone Việt Nam
date_default_timezone_set('Asia/Ho_Chi_Minh');

// --- CÁC HÀM TIỆN ÍCH DÙNG CHUNG ---

/**
 * Làm sạch dữ liệu đầu vào chống XSS
 */
function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Chuyển hướng trang
 */
function redirect($url) {
    header("Location: " . $url);
    exit;
}

/**
 * Kiểm tra đã đăng nhập chưa
 */
function is_logged_in() {
    return isset($_SESSION['admin']);
}

/**
 * Yêu cầu đăng nhập, nếu chưa thì đẩy về login.php
 */
function require_login() {
    if (!is_logged_in()) {
        redirect('login.php');
    }
}

/**
 * Đặt thông báo flash (chỉ tồn tại trong lượt request tiếp theo)
 */
function set_flash_message($type, $message) {
    $_SESSION['flash_message'] = [
        'type' => $type, // success, danger, warning, info
        'text' => $message
    ];
}

/**
 * Lấy và hiển thị thông báo flash
 */
function get_flash_message() {
    if (isset($_SESSION['flash_message'])) {
        $flash = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        
        $class = 'success';
        if ($flash['type'] === 'danger' || $flash['type'] === 'error') $class = 'danger';
        elseif ($flash['type'] === 'warning') $class = 'warning';
        elseif ($flash['type'] === 'info') $class = 'info';
        
        return '<div class="alert alert-' . $class . ' alert-dismissible fade show" role="alert">
                    ' . $flash['text'] . '
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>';
    }
    return '';
}

/**
 * Định dạng tiền tệ
 */
function format_price($price) {
    return number_format($price, 0, ',', '.') . ' đ';
}

/**
 * Thống kê định dạng ngày hiển thị
 */
function format_date($date_str) {
    if (!$date_str) return '-';
    return date('d/m/Y', strtotime($date_str));
}

/**
 * Định dạng ngày giờ hiển thị
 */
function format_datetime($datetime_str) {
    if (!$datetime_str) return '-';
    return date('H:i d/m/Y', strtotime($datetime_str));
}
?>
