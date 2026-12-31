<?php
require_once 'config.php';
require_login();

// Thu thập các bộ lọc
$filter_warehouse = intval($_GET['warehouse_id'] ?? 0);
$filter_category = intval($_GET['category_id'] ?? 0);
$filter_low_stock = intval($_GET['low_stock'] ?? 0);
$filter_expiring = intval($_GET['expiring'] ?? 0);
$filter_start_date = $_GET['start_date'] ?? '';
$filter_end_date = $_GET['end_date'] ?? '';

// ==================== TRUY VẤN DỮ LIỆU BÁO CÁO TỒN KHO ====================
$query_inv = "
    SELECT 
        wi.inventory_id,
        wi.actual_quantity,
        wi.safety_stock_level,
        w.warehouse_name,
        p.product_name,
        p.unit,
        p.price,
        pb.batch_number,
        pb.expiry_date,
        wb.zone_name,
        c.category_name,
        DATEDIFF(pb.expiry_date, CURRENT_DATE) as days_left
    FROM warehouse_inventory wi
    JOIN warehouses w ON wi.warehouse_id = w.warehouse_id
    JOIN products p ON wi.product_id = p.product_id
    JOIN product_batches pb ON wi.batch_id = pb.batch_id
    JOIN warehouse_bins wb ON wi.bin_id = wb.bin_id
    LEFT JOIN categories c ON p.category_id = c.category_id
    WHERE 1=1
";
$params_inv = [];

if ($filter_warehouse > 0) {
    $query_inv .= " AND wi.warehouse_id = ?";
    $params_inv[] = $filter_warehouse;
}

if ($filter_category > 0) {
    $query_inv .= " AND p.category_id = ?";
    $params_inv[] = $filter_category;
}

if ($filter_low_stock === 1) {
    $query_inv .= " AND wi.actual_quantity <= wi.safety_stock_level";
}

if ($filter_expiring === 1) {
    $query_inv .= " AND pb.expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL 6 MONTH)";
}

$query_inv .= " ORDER BY w.warehouse_name ASC, p.product_name ASC, pb.expiry_date ASC";

try {
    $stmt_inv = $pdo->prepare($query_inv);
    $stmt_inv->execute($params_inv);
    $report_data = $stmt_inv->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi truy vấn tồn kho: " . $e->getMessage());
}


// ==================== XÂY DỰNG WHERE CHO LỆNH CHUYỂN KHO & LOSS ====================
$where_tf = ["1=1"];
$params_tf = [];

if ($filter_warehouse > 0) {
    $where_tf[] = "(to_ord.from_warehouse_id = ? OR to_ord.to_warehouse_id = ?)";
    $params_tf[] = $filter_warehouse;
    $params_tf[] = $filter_warehouse;
}

if (!empty($filter_start_date)) {
    $where_tf[] = "DATE(to_ord.created_date) >= ?";
    $params_tf[] = $filter_start_date;
}

if (!empty($filter_end_date)) {
    $where_tf[] = "DATE(to_ord.created_date) <= ?";
    $params_tf[] = $filter_end_date;
}

$where_tf_sql = implode(" AND ", $where_tf);


// ==================== TRUY VẤN THỐNG KÊ 5 CARD ĐẦU TRANG ====================
$total_transfers = 0;
$completed_transfers = 0;
$in_transit_transfers = 0;
$pending_transfers = 0;
$total_loss_qty = 0;

try {
    // 1. Thống kê lệnh chuyển
    $stat_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'in_transit' THEN 1 ELSE 0 END) as in_transit,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending
        FROM transfer_orders to_ord
        WHERE $where_tf_sql
    ");
    $stat_stmt->execute($params_tf);
    $stats = $stat_stmt->fetch(PDO::FETCH_ASSOC);
    
    $total_transfers = intval($stats['total'] ?? 0);
    $completed_transfers = intval($stats['completed'] ?? 0);
    $in_transit_transfers = intval($stats['in_transit'] ?? 0);
    $pending_transfers = intval($stats['pending'] ?? 0);
    
    // 2. Thống kê tổng số lượng hao hụt
    $loss_stat_stmt = $pdo->prepare("
        SELECT SUM(il.lost_quantity) as total_lost
        FROM inventory_losses il
        JOIN transfer_items ti ON il.transfer_item_id = ti.transfer_item_id
        JOIN transfer_orders to_ord ON ti.transfer_id = to_ord.transfer_id
        WHERE $where_tf_sql
    ");
    $loss_stat_stmt->execute($params_tf);
    $total_loss_qty = intval($loss_stat_stmt->fetchColumn() ?? 0);
} catch (PDOException $e) {
    die("Lỗi lấy dữ liệu thống kê đầu trang: " . $e->getMessage());
}


// ==================== TRUY VẤN DỮ LIỆU VẼ BIỂU ĐỒ ====================
// --- BIỂU ĐỒ 1: SỐ LƯỢNG LỆNH CHUYỂN THEO THÁNG ---
$chart_tf_months = [];
$chart_tf_counts = [];
try {
    $stmt = $pdo->prepare("
        SELECT DATE_FORMAT(to_ord.created_date, '%m/%Y') as month, COUNT(*) as count 
        FROM transfer_orders to_ord 
        WHERE $where_tf_sql 
        GROUP BY DATE_FORMAT(to_ord.created_date, '%m/%Y') 
        ORDER BY MIN(to_ord.created_date) ASC
    ");
    $stmt->execute($params_tf);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $chart_tf_months[] = $row['month'];
        $chart_tf_counts[] = intval($row['count']);
    }
} catch (PDOException $e) {
}

// --- BIỂU ĐỒ 2: TỶ LỆ LỆNH CHUYỂN THEO TRẠNG THÁI ---
$chart_tf_statuses = ['pending' => 0, 'in_transit' => 0, 'completed' => 0, 'cancelled' => 0];
try {
    $stmt = $pdo->prepare("
        SELECT status, COUNT(*) as count 
        FROM transfer_orders to_ord 
        WHERE $where_tf_sql 
        GROUP BY status
    ");
    $stmt->execute($params_tf);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if (isset($chart_tf_statuses[$row['status']])) {
            $chart_tf_statuses[$row['status']] = intval($row['count']);
        }
    }
} catch (PDOException $e) {
}

// --- BIỂU ĐỒ 3: HÀNG THÁNG HAO HỤT (LOSS) ---
$chart_loss_months = [];
$chart_loss_qtys = [];
try {
    $stmt = $pdo->prepare("
        SELECT DATE_FORMAT(to_ord.created_date, '%m/%Y') as month, SUM(il.lost_quantity) as total_lost 
        FROM inventory_losses il
        JOIN transfer_items ti ON il.transfer_item_id = ti.transfer_item_id
        JOIN transfer_orders to_ord ON ti.transfer_id = to_ord.transfer_id
        WHERE $where_tf_sql 
        GROUP BY DATE_FORMAT(to_ord.created_date, '%m/%Y') 
        ORDER BY MIN(to_ord.created_date) ASC
    ");
    $stmt->execute($params_tf);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $chart_loss_months[] = $row['month'];
        $chart_loss_qtys[] = intval($row['total_lost']);
    }
} catch (PDOException $e) {
}

// --- BIỂU ĐỒ 4: TỶ LỆ LOSS THEO PHÂN LOẠI ---
$chart_loss_types = ['damaged' => 0, 'shortage' => 0];
try {
    $stmt = $pdo->prepare("
        SELECT il.loss_type, SUM(il.lost_quantity) as total_lost 
        FROM inventory_losses il
        JOIN transfer_items ti ON il.transfer_item_id = ti.transfer_item_id
        JOIN transfer_orders to_ord ON ti.transfer_id = to_ord.transfer_id
        WHERE $where_tf_sql 
        GROUP BY il.loss_type
    ");
    $stmt->execute($params_tf);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $l_type = $row['loss_type'];
        if ($l_type === 'lost' || $l_type === 'shortage') {
            $chart_loss_types['shortage'] += intval($row['total_lost']);
        } else {
            $chart_loss_types['damaged'] += intval($row['total_lost']);
        }
    }
} catch (PDOException $e) {
}


// ==================== TRUY VẤN BẢNG DANH SÁCH LỆNH CHUYỂN KHO ====================
$transfers_report = [];
try {
    $tf_query = "
        SELECT 
            to_ord.*,
            w_from.warehouse_name AS from_warehouse,
            w_to.warehouse_name AS to_warehouse,
            COUNT(ti.transfer_item_id) AS total_items,
            COALESCE(SUM(ti.requested_qty), 0) AS total_qty
        FROM transfer_orders to_ord
        JOIN warehouses w_from ON to_ord.from_warehouse_id = w_from.warehouse_id
        JOIN warehouses w_to ON to_ord.to_warehouse_id = w_to.warehouse_id
        LEFT JOIN transfer_items ti ON to_ord.transfer_id = ti.transfer_id
        WHERE $where_tf_sql
        GROUP BY to_ord.transfer_id
        ORDER BY to_ord.created_date DESC
    ";
    $stmt_tf_rep = $pdo->prepare($tf_query);
    $stmt_tf_rep->execute($params_tf);
    $transfers_report = $stmt_tf_rep->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi lấy danh sách lệnh chuyển báo cáo: " . $e->getMessage());
}


// ==================== TRUY VẤN BẢNG TỔN THẤT HAO HỤT (LOSS) ====================
$losses_report = [];
try {
    $loss_query = "
        SELECT 
            il.*,
            to_ord.transfer_code,
            p.product_name,
            pb.batch_number
        FROM inventory_losses il
        JOIN transfer_items ti ON il.transfer_item_id = ti.transfer_item_id
        JOIN transfer_orders to_ord ON ti.transfer_id = to_ord.transfer_id
        JOIN products p ON ti.product_id = p.product_id
        JOIN product_batches pb ON il.batch_id = pb.batch_id
        WHERE $where_tf_sql
        ORDER BY to_ord.created_date DESC
    ";
    $stmt_loss_rep = $pdo->prepare($loss_query);
    $stmt_loss_rep->execute($params_tf);
    $losses_report = $stmt_loss_rep->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi lấy danh sách tổn thất báo cáo: " . $e->getMessage());
}


// ==================== XỬ LÝ XUẤT FILE EXCEL (CSV) TỔNG HỢP CẢ 3 BẢNG ====================
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    // Làm sạch bộ nhớ đệm
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    // Cài đặt Headers tải file CSV
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bao_cao_tong_hop_longchau_' . date('Ymd_His') . '.csv"');
    
    // In Byte Order Mark (BOM) để Microsoft Excel hiển thị đúng Tiếng Việt UTF-8
    echo "\xEF\xBB\xBF";
    
    $output = fopen('php://output', 'w');
    
    // --- PHẦN TIÊU ĐỀ BÁO CÁO ---
    fputcsv($output, ['BÁO CÁO TỔNG HỢP LOGISTICS & TỒN KHO - FPT LONG CHÂU']);
    fputcsv($output, ['Ngày lập báo cáo:', date('d/m/Y H:i:s')]);
    
    // Xuất thông tin bộ lọc nếu có
    $filter_desc = [];
    if ($filter_warehouse > 0) {
        $wh_name = $pdo->query("SELECT warehouse_name FROM warehouses WHERE warehouse_id = " . $filter_warehouse)->fetchColumn();
        $filter_desc[] = "Kho: " . $wh_name;
    }
    if (!empty($filter_start_date) || !empty($filter_end_date)) {
        $filter_desc[] = "Thời gian: từ " . ($filter_start_date ?: 'đầu') . " đến " . ($filter_end_date ?: 'nay');
    }
    if (!empty($filter_desc)) {
        fputcsv($output, ['Bộ lọc áp dụng:', implode(' | ', $filter_desc)]);
    }
    fputcsv($output, []);
    
    // --- PHẦN THỐNG KÊ CHUNG ---
    fputcsv($output, ['I. SỐ LIỆU THỐNG KÊ CHUNG']);
    fputcsv($output, ['Chỉ số thống kê', 'Giá trị']);
    fputcsv($output, ['Tổng số lệnh chuyển kho', $total_transfers]);
    fputcsv($output, ['Số lệnh hoàn thành', $completed_transfers]);
    fputcsv($output, ['Số lệnh đang vận chuyển', $in_transit_transfers]);
    fputcsv($output, ['Số lệnh chờ xử lý', $pending_transfers]);
    fputcsv($output, ['Tổng số lượng sản phẩm hao hụt (Loss)', $total_loss_qty]);
    fputcsv($output, []);
    
    // --- BẢNG 1: DANH SÁCH LỆNH CHUYỂN KHO ---
    fputcsv($output, ['II. DANH SÁCH LỆNH CHUYỂN KHO']);
    fputcsv($output, ['STT', 'Mã lệnh chuyển', 'Kho gửi (Từ)', 'Kho nhận (Đến)', 'Ngày tạo', 'Số lượng mặt hàng', 'Tổng số sản phẩm', 'Trạng thái']);
    
    $stt_tf = 1;
    foreach ($transfers_report as $tf_row) {
        $status_text = '';
        if ($tf_row['status'] === 'pending') $status_text = 'Chờ xuất';
        elseif ($tf_row['status'] === 'in_transit') $status_text = 'Đang vận chuyển';
        elseif ($tf_row['status'] === 'completed') $status_text = 'Đã hoàn thành';
        else $status_text = 'Đã hủy';
        
        fputcsv($output, [
            $stt_tf++,
            $tf_row['transfer_code'],
            $tf_row['from_warehouse'],
            $tf_row['to_warehouse'],
            format_datetime($tf_row['created_date']),
            $tf_row['total_items'],
            $tf_row['total_qty'],
            $status_text
        ]);
    }
    fputcsv($output, []);
    
    // --- BẢNG 2: DANH SÁCH TỒN KHO CHI TIẾT ---
    fputcsv($output, ['III. BÁO CÁO TỒN KHO CHI TIẾT']);
    fputcsv($output, [
        'STT', 
        'Tên dược phẩm', 
        'Danh mục', 
        'Số lô', 
        'Hạn sử dụng', 
        'Kho hàng', 
        'Vị trí kệ', 
        'Đơn vị tính', 
        'Đơn giá (VNĐ)', 
        'Tồn thực tế', 
        'Mức an toàn', 
        'Trạng thái cảnh báo'
    ]);
    
    $stt_inv = 1;
    foreach ($report_data as $row) {
        $warning_text = 'Bình thường';
        if ($row['actual_quantity'] <= $row['safety_stock_level']) {
            $warning_text = 'Tồn kho thấp';
        }
        
        $days = $row['days_left'];
        if ($days < 0) {
            $warning_text = 'Đã hết hạn';
        } elseif ($days <= 180) {
            $warning_text = 'Sắp hết hạn';
        }

        fputcsv($output, [
            $stt_inv++,
            $row['product_name'],
            $row['category_name'] ?: 'Chưa phân loại',
            $row['batch_number'],
            format_date($row['expiry_date']),
            $row['warehouse_name'],
            $row['zone_name'],
            $row['unit'],
            floatval($row['price']),
            intval($row['actual_quantity']),
            intval($row['safety_stock_level']),
            $warning_text
        ]);
    }
    fputcsv($output, []);
    
    // --- BẢNG 3: DANH SÁCH TỒN THẤT HAO HỤT (LOSS) ---
    fputcsv($output, ['IV. DANH SÁCH TỔN THẤT HAO HỤT (LOSS)']);
    fputcsv($output, ['STT', 'Mã lệnh chuyển', 'Tên dược phẩm', 'Số lô', 'Số lượng loss', 'Loại tổn thất', 'Ghi chú lý do']);
    
    $stt_loss = 1;
    foreach ($losses_report as $loss_row) {
        $loss_type_text = $loss_row['loss_type'] === 'lost' ? 'Hư hỏng vận chuyển' : 'Hư hỏng kiểm định';
        fputcsv($output, [
            $stt_loss++,
            $loss_row['transfer_code'],
            $loss_row['product_name'],
            $loss_row['batch_number'],
            $loss_row['lost_quantity'],
            $loss_type_text,
            $loss_row['notes']
        ]);
    }
    
    fclose($output);
    exit;
}

// LẤY DỮ LIỆU BỘ LỌC DROPDOWN
try {
    $warehouses = $pdo->query("SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name ASC")->fetchAll();
    $categories = $pdo->query("SELECT category_id, category_name FROM categories WHERE status = 'active' ORDER BY category_name ASC")->fetchAll();
} catch (PDOException $e) {
    die("Lỗi dữ liệu bộ lọc: " . $e->getMessage());
}

include 'header.php';

$export_params = $_GET;
$export_params['export'] = 'csv';
$export_url = 'reports.php?' . http_build_query($export_params);
?>

<div class="row mb-4">
    <div class="col-12">
        <h2 class="fw-bold text-dark"><i class="bi bi-file-earmark-bar-graph me-2 text-primary"></i>Báo Cáo Thống Kê Tổng Hợp</h2>
        <p class="text-muted mb-0">Xem, lọc chi tiết dữ liệu tồn kho, các lệnh luân chuyển và các tổn thất hao hụt trong hệ thống.</p>
    </div>
</div>

<!-- 5 CARD THỐNG KÊ ĐẦU TRANG -->
<div class="row row-cols-1 row-cols-sm-2 row-cols-md-5 g-3 mb-4">
    <!-- Card 1: Tổng lệnh chuyển -->
    <div class="col">
        <div class="card border-0 shadow-sm p-3 bg-white h-100" style="border-radius: 12px; border-left: 4px solid #1e3a5f !important;">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted d-block mb-1 fw-semibold" style="font-size: 0.82rem;">Tổng lệnh chuyển</span>
                    <h3 class="fw-bold text-dark mb-0"><?php echo number_format($total_transfers); ?></h3>
                </div>
                <div class="p-2 bg-light rounded-circle text-secondary">
                    <i class="bi bi-receipt fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <!-- Card 2: Lệnh hoàn thành -->
    <div class="col">
        <div class="card border-0 shadow-sm p-3 bg-white h-100" style="border-radius: 12px; border-left: 4px solid #198754 !important;">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted d-block mb-1 fw-semibold" style="font-size: 0.82rem;">Lệnh hoàn thành</span>
                    <h3 class="fw-bold text-success mb-0"><?php echo number_format($completed_transfers); ?></h3>
                </div>
                <div class="p-2 bg-success bg-opacity-10 rounded-circle text-success">
                    <i class="bi bi-check-circle fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <!-- Card 3: Lệnh đang vận chuyển -->
    <div class="col">
        <div class="card border-0 shadow-sm p-3 bg-white h-100" style="border-radius: 12px; border-left: 4px solid #0d6efd !important;">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted d-block mb-1 fw-semibold" style="font-size: 0.82rem;">Đang vận chuyển</span>
                    <h3 class="fw-bold text-primary mb-0"><?php echo number_format($in_transit_transfers); ?></h3>
                </div>
                <div class="p-2 bg-primary bg-opacity-10 rounded-circle text-primary">
                    <i class="bi bi-truck fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <!-- Card 4: Lệnh chờ xử lý -->
    <div class="col">
        <div class="card border-0 shadow-sm p-3 bg-white h-100" style="border-radius: 12px; border-left: 4px solid #ffc107 !important;">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted d-block mb-1 fw-semibold" style="font-size: 0.82rem;">Lệnh chờ xử lý</span>
                    <h3 class="fw-bold mb-0" style="color: #b45309;"><?php echo number_format($pending_transfers); ?></h3>
                </div>
                <div class="p-2 bg-warning bg-opacity-10 rounded-circle text-warning">
                    <i class="bi bi-clock-history fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <!-- Card 5: Tổng hao hụt -->
    <div class="col">
        <div class="card border-0 shadow-sm p-3 bg-white h-100" style="border-radius: 12px; border-left: 4px solid #dc3545 !important;">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted d-block mb-1 fw-semibold" style="font-size: 0.82rem;">Tổng hao hụt</span>
                    <h3 class="fw-bold text-danger mb-0">
                        <?php echo number_format($total_loss_qty); ?> 
                        <small style="font-size: 0.72rem; font-weight: normal; color: #6c757d;">SP</small>
                    </h3>
                </div>
                <div class="p-2 bg-danger bg-opacity-10 rounded-circle text-danger">
                    <i class="bi bi-exclamation-octagon fs-4"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Form Lọc báo cáo nâng cao (có bộ lọc thời gian) -->
<div class="card mb-4 shadow-sm border-0" style="border-radius: 12px;">
    <div class="card-header bg-white py-3 border-bottom">
        <span class="fw-bold text-dark"><i class="bi bi-funnel me-1 text-primary"></i>Bộ lọc báo cáo tổng hợp</span>
    </div>
    <div class="card-body">
        <form action="reports.php" method="GET" class="row g-3">
            <div class="col-md-3 col-sm-6 col-12">
                <label for="warehouse_id" class="form-label fw-semibold text-muted mb-1" style="font-size: 0.88rem;">Kho hàng / Nhà thuốc</label>
                <select class="form-select bg-light border-0" id="warehouse_id" name="warehouse_id" style="border-radius: 8px; height: 38px;">
                    <option value="">-- Tất cả kho hàng --</option>
                    <?php foreach ($warehouses as $wh): ?>
                        <option value="<?php echo $wh['warehouse_id']; ?>" <?php echo ($filter_warehouse == $wh['warehouse_id']) ? 'selected' : ''; ?>>
                            <?php echo sanitize($wh['warehouse_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3 col-sm-6 col-12">
                <label for="category_id" class="form-label fw-semibold text-muted mb-1" style="font-size: 0.88rem;">Danh mục sản phẩm</label>
                <select class="form-select bg-light border-0" id="category_id" name="category_id" style="border-radius: 8px; height: 38px;">
                    <option value="">-- Tất cả danh mục --</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo $cat['category_id']; ?>" <?php echo ($filter_category == $cat['category_id']) ? 'selected' : ''; ?>>
                            <?php echo sanitize($cat['category_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3 col-sm-6 col-12">
                <label for="start_date" class="form-label fw-semibold text-muted mb-1" style="font-size: 0.88rem;">Từ ngày</label>
                <input type="date" class="form-control bg-light border-0" id="start_date" name="start_date" value="<?php echo htmlspecialchars($filter_start_date); ?>" style="border-radius: 8px; height: 38px;">
            </div>

            <div class="col-md-3 col-sm-6 col-12">
                <label for="end_date" class="form-label fw-semibold text-muted mb-1" style="font-size: 0.88rem;">Đến ngày</label>
                <input type="date" class="form-control bg-light border-0" id="end_date" name="end_date" value="<?php echo htmlspecialchars($filter_end_date); ?>" style="border-radius: 8px; height: 38px;">
            </div>

            <div class="col-md-4 col-sm-6 col-12 d-flex align-items-center mt-3">
                <div class="form-check">
                    <input class="form-check-input border-primary" type="checkbox" id="low_stock" name="low_stock" value="1" 
                           <?php echo ($filter_low_stock === 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label fw-semibold text-muted" for="low_stock" style="font-size: 0.9rem;">
                        Chỉ sản phẩm tồn kho thấp
                    </label>
                </div>
            </div>

            <div class="col-md-4 col-sm-6 col-12 d-flex align-items-center mt-3">
                <div class="form-check">
                    <input class="form-check-input border-primary" type="checkbox" id="expiring" name="expiring" value="1" 
                           <?php echo ($filter_expiring === 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label fw-semibold text-muted" for="expiring" style="font-size: 0.9rem;">
                        Chỉ lô sắp hết hạn (< 6 tháng)
                    </label>
                </div>
            </div>

            <div class="col-md-4 col-12 text-end mt-3">
                <?php if ($filter_warehouse > 0 || $filter_category > 0 || $filter_low_stock === 1 || $filter_expiring === 1 || !empty($filter_start_date) || !empty($filter_end_date)): ?>
                    <a href="reports.php" class="btn btn-light border-secondary px-3 py-1.5 fw-semibold me-2" style="border-radius: 20px; font-size: 0.9rem;">Xóa bộ lọc</a>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary px-4 py-1.5 fw-semibold me-2" style="border-radius: 20px; font-size: 0.9rem;">
                    <i class="bi bi-funnel me-1"></i> Lọc dữ liệu
                </button>
                <a href="<?php echo $export_url; ?>" class="btn btn-success px-4 py-1.5 fw-semibold" style="border-radius: 20px; font-size: 0.9rem;">
                    <i class="bi bi-file-earmark-excel me-1"></i> Xuất Excel
                </a>
            </div>
        </form>
    </div>
</div>

<!-- ==================== PHẦN 4 BIỂU ĐỒ THỐNG KÊ (2 HÀNG) ==================== -->
<!-- HÀNG 1: 2 BIỂU ĐỒ LỆNH CHUYỂN -->
<div class="row g-4 mb-4">
    <div class="col-lg-7 col-12">
        <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px; min-height: 380px;">
            <h6 class="fw-bold text-dark mb-3"><i class="bi bi-bar-chart-line text-primary me-1"></i> Số lượng lệnh chuyển theo tháng</h6>
            <div style="position: relative; height: 300px; width: 100%;">
                <canvas id="chartTransferMonth"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-5 col-12">
        <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px; min-height: 380px;">
            <h6 class="fw-bold text-dark mb-3"><i class="bi bi-pie-chart text-primary me-1"></i> Tỷ lệ lệnh chuyển theo trạng thái</h6>
            <div style="position: relative; height: 300px; width: 100%; display: flex; justify-content: center; align-items: center;">
                <canvas id="chartTransferStatus" style="max-height: 280px; max-width: 280px;"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- HÀNG 2: 2 BIỂU ĐỒ TỔN THẤT HAO HỤT (LOSS) -->
<div class="row g-4 mb-4">
    <div class="col-lg-7 col-12">
        <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px; min-height: 380px;">
            <h6 class="fw-bold text-dark mb-3"><i class="bi bi-bar-chart-steps text-danger me-1"></i> Tổn thất hao hụt theo tháng (Loss)</h6>
            <div style="position: relative; height: 300px; width: 100%;">
                <canvas id="chartLossMonth"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-5 col-12">
        <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px; min-height: 380px;">
            <h6 class="fw-bold text-dark mb-3"><i class="bi bi-pie-chart-fill text-danger me-1"></i> Tỷ lệ Loss theo loại</h6>
            <div style="position: relative; height: 300px; width: 100%; display: flex; justify-content: center; align-items: center;">
                <canvas id="chartLossType" style="max-height: 280px; max-width: 280px;"></canvas>
            </div>
        </div>
    </div>
</div>


<!-- BẢNG 1: DANH SÁCH LỆNH CHUYỂN KHO -->
<div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
    <div class="card-header bg-white py-3 border-bottom">
        <span class="fw-bold text-dark"><i class="bi bi-arrow-left-right me-2 text-primary"></i>Danh sách lệnh chuyển kho</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped mb-0 align-middle">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 60px;">STT</th>
                        <th>Mã lệnh</th>
                        <th>Tuyến chuyển (Từ → Đến)</th>
                        <th>Ngày tạo</th>
                        <th class="text-center">Số lượng sản phẩm</th>
                        <th class="text-center" style="width: 150px;">Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($transfers_report)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">Không có lệnh chuyển kho nào phù hợp.</td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $stt_tf = 1;
                        foreach ($transfers_report as $tf_row): 
                        ?>
                            <tr>
                                <td class="text-center fw-semibold text-muted"><?php echo $stt_tf++; ?></td>
                                <td class="fw-bold text-primary font-monospace"><?php echo sanitize($tf_row['transfer_code']); ?></td>
                                <td>
                                    <span class="fw-semibold text-dark"><?php echo sanitize($tf_row['from_warehouse']); ?></span>
                                    <i class="bi bi-arrow-right mx-1.5 text-muted" style="font-size: 0.85rem;"></i>
                                    <span class="fw-semibold text-dark"><?php echo sanitize($tf_row['to_warehouse']); ?></span>
                                </td>
                                <td><span class="text-secondary"><?php echo format_datetime($tf_row['created_date']); ?></span></td>
                                <td class="text-center">
                                    <span class="fw-semibold text-dark"><?php echo number_format($tf_row['total_items']); ?> mặt hàng</span>
                                    <small class="text-muted d-block">(Tổng: <?php echo number_format($tf_row['total_qty']); ?> sản phẩm)</small>
                                </td>
                                <td class="text-center">
                                    <?php 
                                    if ($tf_row['status'] === 'pending') echo '<span class="badge bg-warning text-dark px-2.5 py-1.5 fw-bold rounded-pill">Chờ xuất</span>';
                                    elseif ($tf_row['status'] === 'in_transit') echo '<span class="badge bg-primary px-2.5 py-1.5 fw-bold rounded-pill">Đang vận chuyển</span>';
                                    elseif ($tf_row['status'] === 'completed') echo '<span class="badge bg-success px-2.5 py-1.5 fw-bold rounded-pill">Đã hoàn thành</span>';
                                    else echo '<span class="badge bg-secondary px-2.5 py-1.5 fw-bold rounded-pill">Đã hủy</span>';
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- BẢNG 2: BÁO CÁO TỒN KHO CHI TIẾT -->
<div class="card border-0 shadow-sm" style="border-radius: 12px;">
    <div class="card-header bg-white py-3 border-bottom">
        <span class="fw-bold text-dark"><i class="bi bi-box-seam me-2 text-primary"></i>Danh sách sản phẩm tồn kho thực tế</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped mb-0 align-middle">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 60px;">STT</th>
                        <th>Dược phẩm / Nhóm</th>
                        <th>Số lô / Hạn dùng</th>
                        <th>Kho lưu trữ</th>
                        <th>Vị trí kệ</th>
                        <th class="text-end">Giá bán</th>
                        <th class="text-center">Thực tế / An toàn</th>
                        <th class="text-center" style="width: 140px;">Cảnh báo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report_data)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">Không có dữ liệu tồn kho nào khớp với bộ lọc.</td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $stt_inv = 1;
                        foreach ($report_data as $row): 
                            // Phân tích cảnh báo tồn kho và hạn dùng
                            $badges = [];
                            $is_low = $row['actual_quantity'] <= $row['safety_stock_level'];
                            $days = $row['days_left'];
                            
                            if ($is_low) {
                                $badges[] = '<span class="badge bg-danger">Tồn thấp</span>';
                            }
                            
                            if ($days < 0) {
                                $badges[] = '<span class="badge bg-danger">Đã hết hạn</span>';
                            } elseif ($days <= 180) {
                                $badges[] = '<span class="badge bg-warning text-dark">Sắp hết hạn</span>';
                            }

                            if (empty($badges)) {
                                $badges[] = '<span class="badge bg-success" style="background-color: #198754 !important;">Bình thường</span>';
                            }
                        ?>
                            <tr>
                                <td class="text-center fw-semibold text-muted"><?php echo $stt_inv++; ?></td>
                                <td>
                                    <strong class="text-dark d-block"><?php echo sanitize($row['product_name']); ?></strong>
                                    <span class="text-muted" style="font-size: 0.75rem;">Nhóm: <?php echo sanitize($row['category_name'] ?: 'Chưa phân loại'); ?></span>
                                </td>
                                <td>
                                    <div class="fw-semibold text-primary">Lô: <?php echo sanitize($row['batch_number']); ?></div>
                                    <small class="text-muted">HSD: <?php echo format_date($row['expiry_date']); ?></small>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?php echo sanitize($row['warehouse_name']); ?></span></td>
                                <td><small class="text-muted fw-semibold"><?php echo sanitize($row['zone_name']); ?></small></td>
                                <td class="text-end fw-bold text-dark"><?php echo format_price($row['price']); ?></td>
                                <td class="text-center">
                                    <strong class="<?php echo $is_low ? 'text-danger' : 'text-success'; ?> fs-5"><?php echo number_format($row['actual_quantity']); ?></strong>
                                    <span class="text-muted">/ <?php echo number_format($row['safety_stock_level']); ?></span>
                                    <small class="text-muted d-block"><?php echo sanitize($row['unit']); ?></small>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex flex-column gap-1 align-items-center">
                                        <?php echo implode('', $badges); ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- BẢNG 3: BẢNG TỔN THẤT (LOSS) -->
<div class="card border-0 shadow-sm mt-4" style="border-radius: 12px;">
    <div class="card-header bg-white py-3 border-bottom">
        <span class="fw-bold text-dark"><i class="bi bi-exclamation-octagon me-2 text-danger"></i>Danh sách tổn thất hao hụt (Loss)</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped mb-0 align-middle">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 60px;">STT</th>
                        <th>Mã lệnh chuyển</th>
                        <th>Dược phẩm</th>
                        <th>Số lô</th>
                        <th class="text-center" style="width: 140px;">Số lượng loss</th>
                        <th class="text-center" style="width: 160px;">Loại tổn thất</th>
                        <th>Ghi chú lý do</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($losses_report)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Không có bản ghi nhận tổn thất hao hụt nào.</td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $stt_loss = 1;
                        foreach ($losses_report as $loss_row): 
                        ?>
                            <tr>
                                <td class="text-center fw-semibold text-muted"><?php echo $stt_loss++; ?></td>
                                <td class="fw-bold text-primary font-monospace"><?php echo sanitize($loss_row['transfer_code']); ?></td>
                                <td class="fw-semibold text-dark"><?php echo sanitize($loss_row['product_name']); ?></td>
                                <td><span class="badge bg-light text-dark border">Lô: <?php echo sanitize($loss_row['batch_number']); ?></span></td>
                                <td class="text-center fw-bold text-danger fs-5"><?php echo number_format($loss_row['lost_quantity']); ?></td>
                                <td class="text-center">
                                    <?php if ($loss_row['loss_type'] === 'lost'): ?>
                                        <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 px-2.5 py-1.5 fw-bold rounded-pill" style="color: #b45309 !important;">Hư hỏng vận chuyển</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2.5 py-1.5 fw-bold rounded-pill">Hư hỏng kiểm định</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted fst-italic"><?php echo sanitize($loss_row['notes']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ==================== RENDER BIỂU ĐỒ BẰNG JS ==================== -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Biểu đồ cột lệnh chuyển theo tháng
    const tfMonths = <?php echo json_encode($chart_tf_months); ?>;
    const tfCounts = <?php echo json_encode($chart_tf_counts); ?>;
    
    new Chart(document.getElementById('chartTransferMonth'), {
        type: 'bar',
        data: {
            labels: tfMonths.length ? tfMonths : ['Chưa có dữ liệu'],
            datasets: [{
                label: 'Số lượng lệnh',
                data: tfCounts.length ? tfCounts : [0],
                backgroundColor: '#1e3a5f',
                borderRadius: 6,
                maxBarThickness: 45
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { stepSize: 1 }
                }
            }
        }
    });

    // 2. Biểu đồ tròn trạng thái lệnh chuyển
    const tfStatuses = <?php echo json_encode($chart_tf_statuses); ?>;
    new Chart(document.getElementById('chartTransferStatus'), {
        type: 'pie',
        data: {
            labels: ['Chờ xuất', 'Đang vận chuyển', 'Đã hoàn thành', 'Đã hủy'],
            datasets: [{
                data: [
                    tfStatuses.pending || 0,
                    tfStatuses.in_transit || 0,
                    tfStatuses.completed || 0,
                    tfStatuses.cancelled || 0
                ],
                backgroundColor: ['#ffc107', '#0d6efd', '#198754', '#6c757d']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });

    // 3. Biểu đồ cột tổn thất theo tháng
    const lossMonths = <?php echo json_encode($chart_loss_months); ?>;
    const lossQtys = <?php echo json_encode($chart_loss_qtys); ?>;
    new Chart(document.getElementById('chartLossMonth'), {
        type: 'bar',
        data: {
            labels: lossMonths.length ? lossMonths : ['Chưa có dữ liệu'],
            datasets: [{
                label: 'Số lượng sản phẩm hao hụt',
                data: lossQtys.length ? lossQtys : [0],
                backgroundColor: '#dc3545',
                borderRadius: 6,
                maxBarThickness: 45
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { stepSize: 1 }
                }
            }
        }
    });

    // 4. Biểu đồ tròn phân loại hao hụt
    const lossTypes = <?php echo json_encode($chart_loss_types); ?>;
    new Chart(document.getElementById('chartLossType'), {
        type: 'pie',
        data: {
            labels: ['Hư hỏng kiểm định', 'Hư hỏng vận chuyển'],
            datasets: [{
                data: [
                    lossTypes.damaged || 0,
                    lossTypes.shortage || 0
                ],
                backgroundColor: ['#dc3545', '#ffc107']
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
});
</script>

<?php
include 'footer.php';
?>
