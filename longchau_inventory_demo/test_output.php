<?php
// Mock session
session_start();
$_SESSION['admin'] = [
    'admin_id' => 1,
    'username' => 'admin',
    'full_name' => 'Quản trị viên'
];

ob_start();
include 'categories.php';
$output = ob_get_clean();

// Search for the pagination block in the HTML output
$start_pos = strpos($output, '<!-- Phân trang ở cuối bảng -->');
if ($start_pos !== false) {
    echo substr($output, $start_pos, 1500);
} else {
    echo "Pagination block not found!\n";
}
unlink(__FILE__); // Automatically delete this file after running
