<?php
require_once 'config.php';
require_login(); // Tất cả các trang nhúng header đều yêu cầu đăng nhập

// Xác định trang hiện tại để gán active cho sidebar
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hệ thống Quản lý Tồn kho Long Châu</title>
    <!-- Google Fonts Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/custom.css?v=1.2">
</head>
<body>

    <!-- Sidebar -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Content Layout -->
    <div class="main-container">
        
        <!-- Header Navbar -->
        <header class="header-navbar">
            <div class="d-flex align-items-center">
                <!-- Nút toggle sidebar trên di động -->
                <button class="btn btn-link text-white d-lg-none me-3 p-0" id="sidebarToggle">
                    <i class="bi bi-list fs-3"></i>
                </button>
                <div class="d-none d-md-flex align-items-center gap-2">
                    <span class="badge bg-light text-dark fw-semibold px-3 py-2">
                        <i class="bi bi-clock-history me-1 text-primary"></i> 
                        <?php echo date('d/m/Y'); ?>
                    </span>
                    <span class="text-white-50">|</span>
                    <small class="text-white-50">Hệ thống phân phối dược phẩm Long Châu</small>
                </div>
            </div>
            
            <div class="d-flex align-items-center gap-3">
                <div class="text-end d-none d-sm-block">
                    <div class="fw-semibold user-name"><?php echo sanitize($_SESSION['admin']['full_name'] ?? 'Quản trị viên'); ?></div>
                    <small class="text-white-50" style="font-size: 0.75rem;">Vai trò: Administrator</small>
                </div>
                <div class="avatar bg-white text-primary rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 40px; height: 40px; font-size: 1.1rem;">
                    <?php 
                    $name_parts = explode(' ', $_SESSION['admin']['full_name'] ?? 'Ad');
                    $last_part = end($name_parts);
                    echo mb_substr($last_part, 0, 1, 'UTF-8');
                    ?>
                </div>
                <a href="logout.php" class="btn btn-logout d-flex align-items-center gap-1">
                    <i class="bi bi-box-arrow-right"></i>
                    <span class="d-none d-md-inline">Đăng xuất</span>
                </a>
            </div>
        </header>

        <!-- Content Wrapper -->
        <main class="content-wrapper">
            <div class="container-fluid">
                <!-- Flash message alert -->
                <?php echo get_flash_message(); ?>
