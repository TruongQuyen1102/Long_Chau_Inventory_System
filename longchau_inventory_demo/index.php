<?php
require_once 'config.php';
require_login();

try {
    // 1. Khối thống kê hàng ngang (Card 1, 2, 3, 4)
    $total_products = $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
    $total_warehouses = $pdo->query("SELECT COUNT(*) FROM warehouses")->fetchColumn();
    $pending_transfers = $pdo->query("SELECT COUNT(*) FROM transfer_orders WHERE status IN ('pending', 'in_transit')")->fetchColumn();
    $low_stock_count = $pdo->query("SELECT COUNT(*) FROM warehouse_inventory WHERE actual_quantity < safety_stock_level")->fetchColumn();

    // 2. Cột trái: 5 Lệnh chuyển kho gần nhất (JOIN tên kho)
    $recent_transfers = $pdo->query("
        SELECT 
            to_ord.transfer_id,
            to_ord.transfer_code,
            to_ord.created_date,
            to_ord.status,
            w_from.warehouse_name AS from_warehouse,
            w_to.warehouse_name AS to_warehouse
        FROM transfer_orders to_ord
        JOIN warehouses w_from ON to_ord.from_warehouse_id = w_from.warehouse_id
        JOIN warehouses w_to ON to_ord.to_warehouse_id = w_to.warehouse_id
        ORDER BY to_ord.created_date DESC
        LIMIT 5
    ")->fetchAll();

    // 3. Lấy dữ liệu cảnh báo thiếu hụt (actual_quantity < safety_stock_level)
    $deficit_db = $pdo->query("
        SELECT 
            wi.warehouse_id,
            wi.product_id,
            wi.batch_id,
            (wi.safety_stock_level - wi.actual_quantity) AS deficit_qty,
            p.product_name,
            pb.batch_number,
            w.warehouse_name
        FROM warehouse_inventory wi
        JOIN products p ON wi.product_id = p.product_id
        JOIN warehouses w ON wi.warehouse_id = w.warehouse_id
        JOIN product_batches pb ON wi.batch_id = pb.batch_id
        WHERE wi.actual_quantity < wi.safety_stock_level
        ORDER BY deficit_qty DESC
        LIMIT 5
    ")->fetchAll();

    // 4. Lấy dữ liệu cảnh báo lô hàng sắp hết hạn trong vòng 3 tháng (90 ngày)
    $expiry_db = $pdo->query("
        SELECT 
            pb.batch_id,
            pb.batch_number,
            pb.manufacturing_date,
            pb.expiry_date,
            p.product_name,
            DATEDIFF(pb.expiry_date, CURRENT_DATE) as days_left
        FROM product_batches pb
        JOIN products p ON pb.product_id = p.product_id
        WHERE DATEDIFF(pb.expiry_date, CURRENT_DATE) <= 90
        ORDER BY pb.expiry_date ASC
        LIMIT 5
    ")->fetchAll();

} catch (PDOException $e) {
    die("Lỗi truy vấn cơ sở dữ liệu: " . $e->getMessage());
}

include 'header.php';
?>

<!-- Custom CSS cho Dashboard thoáng, bo tròn mềm mại và không vạch kẻ dọc -->
<style>
    .modern-card {
        background-color: #ffffff;
        border-radius: 20px !important;
        border: 1px solid #eef1f6;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04) !important;
        padding: 24px;
        transition: transform 0.2s ease;
    }
    
    /* Thiết kế KPI Card mới sáng tạo hơn */
    .stat-card {
        background-color: #ffffff;
        border-radius: 20px !important;
        border: 1px solid #eef1f6 !important;
        padding: 20px;
        position: relative;
        overflow: hidden;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03) !important;
        transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
    }
    .stat-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 6px;
        height: 100%;
    }
    
    /* Gắn dải màu gradient bên trái cho từng card */
    .kpi-blue::before { background: linear-gradient(to bottom, #0072ff, #00c6ff); }
    .kpi-green::before { background: linear-gradient(to bottom, #11998e, #38ef7d); }
    .kpi-orange::before { background: linear-gradient(to bottom, #f12711, #f5af19); }
    .kpi-red::before { background: linear-gradient(to bottom, #cb2d3e, #ef473a); }
    
    /* Hiệu ứng nổi và bóng đổ phát sáng (Glow Shadow) cùng tông màu */
    .kpi-blue:hover { transform: translateY(-5px); border-color: rgba(0, 114, 255, 0.25) !important; box-shadow: 0 10px 25px rgba(0, 114, 255, 0.12) !important; }
    .kpi-green:hover { transform: translateY(-5px); border-color: rgba(17, 153, 142, 0.25) !important; box-shadow: 0 10px 25px rgba(17, 153, 142, 0.12) !important; }
    .kpi-orange:hover { transform: translateY(-5px); border-color: rgba(245, 175, 25, 0.25) !important; box-shadow: 0 10px 25px rgba(245, 175, 25, 0.12) !important; }
    .kpi-red:hover { transform: translateY(-5px); border-color: rgba(239, 71, 58, 0.25) !important; box-shadow: 0 10px 25px rgba(239, 71, 58, 0.12) !important; }

    /* Style cho Wrapper Card của Cảnh báo */
    .warning-wrapper-card {
        background-color: #ffffff;
        border-radius: 20px !important;
        border: 1px solid #eef1f6 !important;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04) !important;
        padding: 24px;
        transition: transform 0.2s ease;
    }

    /* Thiết kế Warning List Item không dùng card */
    .warning-list-container {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .warning-list-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 14px 8px;
        margin: 0 -8px;
        border-bottom: 1px solid #f1f3f7;
        transition: all 0.2s ease;
        border-radius: 10px;
    }

    .warning-list-item:hover {
        background-color: #f8fafc;
        border-bottom-color: transparent;
    }

    .warning-list-item:last-child {
        border-bottom: none;
    }

    .warning-icon-circle {
        width: 44px;
        height: 44px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        flex-shrink: 0;
    }

    .warning-icon-circle.danger-icon {
        background-color: rgba(239, 68, 68, 0.08);
        color: #ef4444;
    }

    .warning-icon-circle.warning-icon {
        background-color: rgba(245, 175, 25, 0.08);
        color: #f5af19;
    }

    .warning-item-content {
        flex-grow: 1;
        margin-left: 14px;
        margin-right: 14px;
        min-width: 0;
    }

    .warning-item-title {
        font-weight: 600;
        color: #1e3a5f;
        font-size: 0.92rem;
        margin-bottom: 4px;
        display: block;
        text-overflow: ellipsis;
        white-space: nowrap;
        overflow: hidden;
    }

    .warning-item-meta {
        font-size: 0.8rem;
        color: #64748b;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px;
        line-height: 1.5;
    }

    .warning-item-action {
        flex-shrink: 0;
    }
    
    .text-warning-dark {
        color: #b45309 !important; /* Amber đậm */
    }
    .bg-warning-light {
        background-color: rgba(251, 191, 36, 0.1) !important;
    }
    .bg-danger-light {
        background-color: rgba(239, 68, 68, 0.08) !important;
    }

    /* Xóa viền dọc bảng */
    .table-clean th, .table-clean td {
        border-top: none;
        border-left: none;
        border-right: none;
        border-bottom: 1px solid #f1f3f7;
        padding: 16px 12px;
    }
    .table-clean tr:last-child td {
        border-bottom: none;
    }
    .table-clean thead th {
        border-bottom: 2px solid #eef1f6;
        font-weight: 600;
        text-transform: uppercase;
        font-size: 0.8rem;
        letter-spacing: 0.5px;
    }

    /* Nút kích thước siêu nhỏ (extra small) */
    .btn-xs {
        padding: 2px 8px;
        font-size: 0.72rem;
        border-radius: 12px;
    }
</style>

<div class="row mb-4 py-2">
    <div class="col-12">
        <h3 class="fw-bold text-dark mb-1">Bảng Điều Hành Tồn Kho</h3>
        <p class="text-muted" style="font-size: 0.9rem;">Hệ thống tối ưu hóa và kiểm soát luân chuyển dược phẩm FPT Long Châu.</p>
    </div>
</div>

<!-- 1. HÀNG 1: 4 CARD THỐNG KÊ (KPI Card sáng tạo mới) -->
<div class="row mb-4">
    <!-- Card 1: Tổng sản phẩm -->
    <div class="col-12 col-md-3 mb-3 mb-md-0">
        <div class="card stat-card kpi-blue border-0">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted fw-semibold" style="font-size: 0.75rem; letter-spacing: 0.5px; text-transform: uppercase;">Tổng sản phẩm</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0 fs-3"><?php echo number_format($total_products); ?></h3>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="background-color: rgba(13, 110, 253, 0.08); width: 48px; height: 48px;">
                    <i class="fa-solid fa-pills" style="color: #0d6efd; font-size: 1.2rem;"></i>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Card 2: Tổng kho -->
    <div class="col-12 col-md-3 mb-3 mb-md-0">
        <div class="card stat-card kpi-green border-0">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted fw-semibold" style="font-size: 0.75rem; letter-spacing: 0.5px; text-transform: uppercase;">Tổng kho</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0 fs-3"><?php echo number_format($total_warehouses); ?></h3>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="background-color: rgba(25, 135, 84, 0.08); width: 48px; height: 48px;">
                    <i class="fa-solid fa-building" style="color: #198754; font-size: 1.2rem;"></i>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Card 3: Lệnh chờ xử lý -->
    <div class="col-12 col-md-3 mb-3 mb-md-0">
        <div class="card stat-card kpi-orange border-0">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted fw-semibold" style="font-size: 0.75rem; letter-spacing: 0.5px; text-transform: uppercase;">Chờ xử lý</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0 fs-3"><?php echo number_format($pending_transfers); ?></h3>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="background-color: rgba(253, 126, 20, 0.08); width: 48px; height: 48px;">
                    <i class="fa-solid fa-clock" style="color: #fd7e14; font-size: 1.2rem;"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 4: Cảnh báo tồn thấp -->
    <div class="col-12 col-md-3 mb-3 mb-md-0">
        <div class="card stat-card kpi-red border-0">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted fw-semibold" style="font-size: 0.75rem; letter-spacing: 0.5px; text-transform: uppercase;">Cảnh báo tồn thấp</span>
                    <h3 class="fw-bold text-dark mt-2 mb-0 fs-3"><?php echo number_format($low_stock_count); ?></h3>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="background-color: rgba(220, 53, 69, 0.08); width: 48px; height: 48px;">
                    <i class="fa-solid fa-triangle-exclamation" style="color: #dc3545; font-size: 1.2rem;"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. HÀNG 2: HAI PHẦN CẢNH BÁO SONG SONG NHAU (50% / 50%) -->
<div class="row mb-4">
    <!-- Cột trái (50%) - CẢNH BÁO THIẾU HỤT -->
    <div class="col-12 col-lg-6 mb-4 mb-lg-0">
        <div class="card border-0 warning-wrapper-card h-100" style="border-top: 4px solid #ef4444 !important;">
            <div class="d-flex justify-content-between align-items-center mb-4 pb-2 border-bottom">
                <h5 class="fw-bold text-danger m-0"><i class="fa-solid fa-triangle-exclamation me-2"></i>🔴 CẢNH BÁO THIẾU HỤT TỒN KHO</h5>
                <span class="badge bg-danger text-white rounded-pill px-3 py-1.5" style="font-size: 0.8rem;"><?php echo count($deficit_db); ?> mặt hàng</span>
            </div>
            
            <?php if (empty($deficit_db)): ?>
                <div class="text-center text-muted py-5">
                    <i class="fa-solid fa-circle-check text-success fs-1 d-block mb-3"></i>
                    Đủ tồn kho an toàn cho mọi mặt hàng!
                </div>
            <?php else: ?>
                <div class="warning-list-container">
                    <?php foreach ($deficit_db as $def): ?>
                        <div class="warning-list-item">
                            <div class="d-flex align-items-center min-width-0 flex-grow-1">
                                <div class="warning-icon-circle danger-icon">
                                    <i class="fa-solid fa-triangle-exclamation"></i>
                                </div>
                                <div class="warning-item-content">
                                    <span class="warning-item-title" title="<?php echo sanitize($def['product_name']); ?>">
                                        <?php echo sanitize($def['product_name']); ?>
                                    </span>
                                    <div class="warning-item-meta">
                                        <span>Kho: <strong class="text-dark"><?php echo sanitize($def['warehouse_name']); ?></strong></span>
                                        <span class="text-muted">|</span>
                                        <span>Lô: <strong class="text-dark"><?php echo sanitize($def['batch_number']); ?></strong></span>
                                        <span class="text-muted">|</span>
                                        <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-10 px-2 py-0.5 rounded-pill fw-bold" style="font-size: 0.72rem;">
                                            Thiếu <?php echo number_format($def['deficit_qty']); ?> đv
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <div class="warning-item-action">
                                <a href="logistics.php?tab=transfer&to_warehouse_id=<?php echo $def['warehouse_id']; ?>&prefill_product_id=<?php echo $def['product_id']; ?>&prefill_batch_id=<?php echo $def['batch_id']; ?>&prefill_qty=<?php echo $def['deficit_qty']; ?>" class="btn btn-sm btn-outline-danger fw-semibold px-3 py-1" style="border-radius: 20px; font-size: 0.75rem; transition: all 0.2s;">
                                    Chuyển ngay
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Cột phải (50%) - CẢNH BÁO LÔ HẾT HẠN -->
    <div class="col-12 col-lg-6">
        <div class="card border-0 warning-wrapper-card h-100" style="border-top: 4px solid #f59e0b !important;">
            <div class="d-flex justify-content-between align-items-center mb-4 pb-2 border-bottom">
                <h5 class="fw-bold text-warning-dark m-0"><i class="fa-regular fa-clock me-2"></i>🟡 CẢNH BÁO HẾT HẠN</h5>
                <span class="badge bg-warning text-dark rounded-pill px-3 py-1.5" style="font-size: 0.8rem;"><?php echo count($expiry_db); ?> lô hàng</span>
            </div>
            
            <?php if (empty($expiry_db)): ?>
                <div class="text-center text-muted py-5">
                    <i class="fa-solid fa-calendar-check text-success fs-1 d-block mb-3"></i>
                    Không có lô hàng nào sắp hết hạn trong 3 tháng!
                </div>
            <?php else: ?>
                <div class="warning-list-container">
                    <?php foreach ($expiry_db as $exp): ?>
                        <?php
                        $mfg_time = !empty($exp['manufacturing_date']) ? strtotime($exp['manufacturing_date']) : (strtotime($exp['expiry_date']) - 365 * 24 * 3600);
                        $exp_time = strtotime($exp['expiry_date']);
                        $now_time = time();
                        $total_span = $exp_time - $mfg_time;
                        if ($total_span <= 0) {
                            $percent = 0;
                        } else {
                            $remaining = $exp_time - $now_time;
                            $percent = ($remaining / $total_span) * 100;
                            if ($percent < 0) $percent = 0;
                            if ($percent > 100) $percent = 100;
                        }
                        $days_left = intval($exp['days_left']);
                        
                        if ($days_left < 0) {
                            $days_text = 'Hết hạn';
                            $progress_color = 'bg-danger';
                            $percent = 0;
                            $badge_class = 'bg-danger text-white';
                        } elseif ($days_left < 30) {
                            $days_text = 'Còn ' . $days_left . ' ngày';
                            $progress_color = 'bg-danger';
                            $badge_class = 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-10';
                        } else {
                            $days_text = 'Còn ' . $days_left . ' ngày';
                            $progress_color = 'bg-warning';
                            $badge_class = 'bg-warning bg-opacity-15 text-warning-emphasis border border-warning border-opacity-15';
                        }
                        ?>
                        <div class="warning-list-item">
                            <div class="d-flex align-items-center min-width-0 flex-grow-1">
                                <div class="warning-icon-circle warning-icon">
                                    <i class="fa-regular fa-clock"></i>
                                </div>
                                <div class="warning-item-content">
                                    <span class="warning-item-title" title="<?php echo sanitize($exp['product_name']); ?>">
                                        <?php echo sanitize($exp['product_name']); ?>
                                    </span>
                                    <div class="warning-item-meta mb-1.5">
                                        <span>Lô: <strong class="text-dark"><?php echo sanitize($exp['batch_number']); ?></strong></span>
                                        <span class="text-muted">|</span>
                                        <span class="badge <?php echo $badge_class; ?> px-2 py-0.5 rounded-pill fw-bold" style="font-size: 0.72rem;">
                                            <?php echo $days_text; ?>
                                        </span>
                                    </div>
                                    <!-- Progress bar cho hạn sử dụng -->
                                    <div class="d-flex align-items-center gap-2 mt-1" style="max-width: 250px;">
                                        <div class="progress flex-grow-1" style="height: 4px; background-color: #f1f5f9; border-radius: 2px;">
                                            <div class="progress-bar <?php echo $progress_color; ?>" role="progressbar" style="width: <?php echo $percent; ?>%; border-radius: 2px;" aria-valuenow="<?php echo $percent; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                        <span class="text-muted" style="font-size: 0.72rem; font-weight: 500; min-width: 50px; text-align: right;">Hạn: <?php echo round($percent); ?>%</span>
                                    </div>
                                </div>
                            </div>
                            <div class="warning-item-action d-flex gap-2">
                                <a href="logistics.php?tab=batch&search_batch=<?php echo urlencode($exp['batch_number']); ?>" class="btn btn-sm btn-outline-warning text-warning-dark fw-semibold px-2.5 py-1" style="border-radius: 20px; font-size: 0.75rem; border-color: #fcd34d; transition: all 0.2s;" title="Gia hạn hoặc Nhập mới">
                                    Gia hạn
                                </a>
                                <a href="logistics.php?tab=batch&search_batch=<?php echo urlencode($exp['batch_number']); ?>" class="btn btn-sm btn-outline-secondary fw-semibold px-2.5 py-1" style="border-radius: 20px; font-size: 0.75rem; transition: all 0.2s;" title="Xem chi tiết lô">
                                    Xem
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- 3. HÀNG 3: BỐ CỤC BẢNG LỆNH CHUYỂN (100% chiều rộng) -->
<div class="row">
    <div class="col-12">
        <div class="card border-0 modern-card">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h5 class="fw-bold text-dark m-0"><i class="fa-solid fa-arrow-right-left text-primary me-2"></i>📦 Lệnh chuyển gần đây</h5>
                <div class="d-flex align-items-center gap-2">
                    <div class="input-group input-group-sm" style="max-width: 220px;">
                        <span class="input-group-text bg-light border-end-0" style="border-radius: 20px 0 0 20px;"><i class="fa-solid fa-magnifying-glass text-muted" style="font-size: 0.8rem;"></i></span>
                        <input type="text" id="tableSearch" class="form-control form-control-sm bg-light border-start-0" placeholder="Tìm theo mã lệnh..." style="border-radius: 0 20px 20px 0;">
                    </div>
                    <a href="transfers.php" class="btn btn-sm btn-outline-primary fw-bold px-3" style="font-size: 0.85rem; border-radius: 20px;">Xem tất cả</a>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="table table-clean align-middle mb-0">
                    <thead>
                        <tr class="text-muted">
                            <th>Mã lệnh</th>
                            <th>Tuyến vận chuyển</th>
                            <th>Trạng thái</th>
                            <th style="width: 130px;">Tiến trình</th>
                            <th class="text-center" style="width: 160px;">Hành động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recent_transfers)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">Chưa có lệnh chuyển kho nào được tạo.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recent_transfers as $tf): ?>
                                <?php 
                                $status_badge = '';
                                $progress_pct = 0;
                                $progress_color = 'bg-secondary';
                                $action_btn = '';
                                
                                if ($tf['status'] === 'pending') {
                                    $status_badge = '<span class="badge bg-warning text-dark fw-semibold px-2 py-1"><i class="fa-regular fa-clock me-1"></i>Chờ xuất</span>';
                                    $progress_pct = 15;
                                    $progress_color = 'bg-warning';
                                    $action_btn = '<a href="transfers.php?action=view&id=' . $tf['transfer_id'] . '" class="btn btn-xs btn-primary fw-bold py-1 px-2.5 me-1 text-uppercase" style="font-size: 0.7rem; border-radius: 4px;">Xử lý</a>';
                                } elseif ($tf['status'] === 'in_transit') {
                                    $status_badge = '<span class="badge bg-info text-dark fw-semibold px-2 py-1"><i class="fa-solid fa-truck me-1"></i>Đang đi</span>';
                                    $progress_pct = 50;
                                    $progress_color = 'bg-info';
                                    $action_btn = '<a href="logistics.php?tab=qc&action=process&id=' . $tf['transfer_id'] . '" class="btn btn-xs btn-primary fw-bold py-1 px-2.5 me-1 text-uppercase" style="font-size: 0.7rem; border-radius: 4px; background-color: #198754 !important; border-color: #198754 !important;">Xử lý</a>';
                                } elseif ($tf['status'] === 'completed') {
                                    $status_badge = '<span class="badge bg-success text-white fw-semibold px-2 py-1" style="background-color: #198754 !important;"><i class="fa-solid fa-check me-1"></i>Đã nhận</span>';
                                    $progress_pct = 100;
                                    $progress_color = 'bg-success';
                                    $action_btn = '';
                                } else {
                                    $status_badge = '<span class="badge bg-secondary text-white fw-semibold px-2 py-1">' . sanitize($tf['status']) . '</span>';
                                    $progress_pct = 0;
                                    $action_btn = '';
                                }
                                ?>
                                <tr class="transfer-row" style="font-size: 0.9rem;">
                                    <td><strong class="text-primary transfer-code"><?php echo sanitize($tf['transfer_code']); ?></strong></td>
                                    <td>
                                        <span class="fw-semibold text-dark from-warehouse"><?php echo sanitize($tf['from_warehouse']); ?></span>
                                        <i class="fa-solid fa-right-long text-muted mx-2" style="font-size: 0.8rem;"></i>
                                        <span class="fw-semibold text-dark to-warehouse"><?php echo sanitize($tf['to_warehouse']); ?></span>
                                    </td>
                                    <td><?php echo $status_badge; ?></td>
                                    <td>
                                        <div class="progress" style="height: 6px; border-radius: 3px; background-color: rgba(0,0,0,0.05);" title="Tiến trình: <?php echo $progress_pct; ?>%">
                                            <div class="progress-bar <?php echo $progress_color; ?>" role="progressbar" style="width: <?php echo $progress_pct; ?>%; border-radius: 3px;" aria-valuenow="<?php echo $progress_pct; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <?php echo $action_btn; ?>
                                        <a href="transfers.php?action=view&id=<?php echo $tf['transfer_id']; ?>" class="btn btn-xs btn-light border py-1 px-2 text-uppercase" style="font-size: 0.7rem; border-radius: 4px; color: #6c757d;">
                                            Chi tiết
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    // Client-side search for recent transfers table by order code
    const tableSearch = document.getElementById("tableSearch");
    if (tableSearch) {
        tableSearch.addEventListener("keyup", function() {
            const query = this.value.toLowerCase().trim();
            const rows = document.querySelectorAll(".transfer-row");
            rows.forEach(row => {
                const code = row.querySelector(".transfer-code").textContent.toLowerCase();
                if (code.includes(query)) {
                    row.style.display = "";
                } else {
                    row.style.display = "none";
                }
            });
        });
    }
});
</script>

<?php
include 'footer.php';
?>

