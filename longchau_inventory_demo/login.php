<?php
require_once 'config.php';

// Nếu đã đăng nhập, chuyển hướng thẳng đến trang chủ
if (is_logged_in()) {
    redirect('index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    
    if (empty($username) || empty($password)) {
        $error = 'Vui lòng điền đầy đủ tên đăng nhập và mật khẩu!';
    } else {
        try {
            // Chuẩn bị truy vấn PDO để lấy thông tin admin
            $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = :username LIMIT 1");
            $stmt->execute(['username' => $username]);
            $admin = $stmt->fetch();
            
            // So sánh mật khẩu bằng hàm MD5 (đúng định dạng trong SQL)
            if ($admin && md5($password) === $admin['password']) {
                // Đăng nhập thành công, lưu session
                $_SESSION['admin'] = [
                    'admin_id'  => $admin['admin_id'],
                    'username'  => $admin['username'],
                    'full_name' => $admin['full_name'],
                    'email'     => $admin['email'],
                    'phone'     => $admin['phone']
                ];
                
                set_flash_message('success', 'Đăng nhập thành công! Chào mừng trở lại, ' . $admin['full_name']);
                redirect('index.php');
            } else {
                $error = 'Tên đăng nhập hoặc mật khẩu không chính xác!';
            }
        } catch (PDOException $e) {
            $error = 'Lỗi hệ thống: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập | Hệ thống Quản lý Tồn kho Long Châu</title>
    <!-- Google Fonts Montserrat & Be Vietnam Pro -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@700;800&family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/custom.css?v=1.2" rel="stylesheet">
    
    <style>
        body {
            font-family: 'Be Vietnam Pro', sans-serif;
            background: linear-gradient(135deg, #f0f5ff 0%, #cce0ff 100%);
            margin: 0;
            padding: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .main-login-card {
            width: 100%;
            max-width: 1050px;
            min-height: 620px;
            background-color: #ffffff;
            border-radius: 28px !important;
            border: none !important;
            box-shadow: 0 30px 80px rgba(12, 28, 56, 0.15) !important;
            overflow: hidden;
            position: relative;
        }
        .left-panel {
            background-color: #ffffff;
            position: relative;
            z-index: 1;
        }
        .right-panel {
            background-color: #1250b5;
            position: relative;
            z-index: 2;
        }
        .illustration-wrapper {
            background: transparent;
            width: 100%;
            max-width: 500px;
            margin: 1.5rem auto;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-title-light {
            font-family: 'Montserrat', sans-serif;
            font-weight: 800;
            letter-spacing: 0.5px;
            font-size: 2rem;
            color: #ffffff;
        }
        .form-label-light {
            color: #ffffff;
            font-size: 0.85rem;
            font-weight: 500;
            margin-left: 8px;
            margin-bottom: 5px;
            display: block;
            opacity: 0.95;
        }
        .form-control-custom {
            background-color: #ffffff !important;
            border: 1px solid #dee2e6 !important;
            color: #1250b5 !important;
            border-radius: 30px !important;
            padding: 12px 22px !important;
            font-size: 0.95rem;
            transition: all 0.25s ease-in-out;
        }
        .form-control-custom::placeholder {
            color: #a0aec0 !important;
        }
        .form-control-custom:focus {
            border-color: #00b4d8 !important;
            box-shadow: 0 0 0 3px rgba(0, 180, 216, 0.25) !important;
            background-color: #ffffff !important;
        }
        .btn-rounded-brand {
            background: linear-gradient(90deg, #f28f00, #e07b00) !important;
            border: none !important;
            color: #ffffff !important;
            border-radius: 30px !important;
            padding: 12px 20px !important;
            font-weight: 600 !important;
            transition: all 0.25s ease-in-out !important;
            box-shadow: 0 4px 15px rgba(242, 143, 0, 0.3) !important;
        }
        .btn-rounded-brand:hover {
            background: linear-gradient(90deg, #ff9f1a, #f28f00) !important;
            transform: translateY(-1px) !important;
            box-shadow: 0 6px 20px rgba(242, 143, 0, 0.45) !important;
        }
        .btn-rounded-brand:active {
            transform: translateY(0) !important;
        }
        @media (max-width: 991.98px) {
            body {
                padding: 15px;
            }
            .main-login-card {
                max-width: 480px;
                min-height: auto;
                border-radius: 20px !important;
            }
            .left-panel {
                padding: 2.5rem !important;
                align-items: center;
                text-align: center;
            }
            .right-panel {
                padding: 2.5rem !important;
                border-top: 1px solid rgba(255, 255, 255, 0.1);
            }
            .illustration-wrapper {
                max-height: 280px;
                margin: 1.5rem auto;
            }
        }
    </style>
</head>
<body>

    <div class="container py-5 d-flex justify-content-center align-items-center min-vh-100">
        <div class="main-login-card card">
            <div class="row g-0 h-100">
                
                <!-- CỘT TRÁI (White Panel with Logo and Large Floating Vector Character) -->
                <div class="col-lg-6 col-12 d-flex flex-column justify-content-between p-4 p-md-5 left-panel">
                    <!-- Logo FPT Long Châu -->
                    <div class="d-flex align-items-center mb-4">
                        <img src="assets/images/logo.png?v=1.1" alt="FPT Long Châu" style="max-height: 42px; object-fit: contain; filter: contrast(1.1) brightness(1.02); mix-blend-mode: multiply;">
                    </div>
                    
                    <!-- Nhân vật kho dược phẩm được hiển thị to không nền -->
                    <div class="illustration-wrapper my-auto text-center">
                        <img src="assets/images/login_banner.png" alt="Long Châu Warehouse Worker" class="img-fluid" style="max-height: 350px; max-width: 90%; object-fit: contain; width: auto; mix-blend-mode: multiply;">
                    </div>
                    
                    <!-- Thông tin bản quyền chân trang -->
                    <div class="copyright text-muted mt-auto" style="font-size: 0.72rem; line-height: 1.4;">
                        Bản quyền &copy; <?php echo date('Y'); ?> FPT Long Châu <br>
                        <span style="opacity: 0.7;">Hệ thống Quản lý Tồn kho Nội bộ</span>
                    </div>
                </div>
                
                <!-- CỘT PHẢI (Vibrant Blue Panel with Curved Separation & Form) -->
                <div class="col-lg-6 col-12 d-flex flex-column justify-content-between p-4 p-md-5 right-panel">
                    <!-- Đường cong tách cột mượt mà bằng SVG (Chỉ hiển thị trên màn hình lớn) -->
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" style="position: absolute; top: 0; left: -100px; height: 100%; width: 102px; fill: #1250b5; z-index: 0; pointer-events: none;" class="d-none d-lg-block">
                        <path d="M 100 0 C 30 20, 0 60, 100 100 Z"></path>
                    </svg>

                    <!-- Trang trí các vùng sáng nền ở góc -->
                    <div class="position-absolute top-0 start-0 w-100 h-100 overflow-hidden" style="pointer-events: none; z-index: 0;">
                        <div class="position-absolute rounded-circle" style="background: rgba(0, 180, 216, 0.08); width: 350px; height: 350px; top: -100px; right: -100px; filter: blur(60px);"></div>
                        <div class="position-absolute rounded-circle" style="background: rgba(242, 143, 0, 0.06); width: 250px; height: 250px; bottom: -50px; right: -50px; filter: blur(50px);"></div>
                    </div>

                    <!-- Nội dung Form Đăng Nhập (Đặt lên trên cùng của Z-Index) -->
                    <div class="d-flex flex-column justify-content-between h-100 w-100 relative" style="z-index: 1;">
                        <div class="my-auto py-4">
                            <h2 class="login-title-light text-white mb-2">Đăng nhập</h2>
                            <p class="text-white-50 mb-4" style="font-size: 0.9rem;">Hệ thống quản lý tồn kho & kiểm định QC</p>
                            
                            <?php if (!empty($error)): ?>
                                <div class="alert alert-danger border-0 bg-danger bg-opacity-10 text-danger mb-4 rounded-4 d-flex align-items-center gap-2" role="alert" style="font-size: 0.88rem;">
                                    <div><?php echo sanitize($error); ?></div>
                                </div>
                            <?php endif; ?>

                            <form action="login.php" method="POST">
                                <div class="mb-3.5">
                                    <label for="username" class="form-label-light">Tên đăng nhập</label>
                                    <input type="text" class="form-control form-control-custom" id="username" name="username" placeholder="Nhập tên đăng nhập" required autofocus>
                                </div>
                                
                                <div class="mb-4">
                                    <label for="password" class="form-label-light">Mật khẩu</label>
                                    <input type="password" class="form-control form-control-custom" id="password" name="password" placeholder="Nhập mật khẩu" required>
                                </div>

                                <div class="mb-4 d-flex justify-content-between align-items-center">
                                    <div class="form-check">
                                        <input class="form-check-input border-light" type="checkbox" id="rememberMe" style="background-color: transparent;">
                                        <label class="form-check-label text-white-50" style="font-size: 0.85rem;" for="rememberMe">
                                            Ghi nhớ đăng nhập
                                        </label>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-rounded-brand w-100 py-2.5">
                                    Đăng nhập hệ thống
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
