<?php
require_once 'config.php';
require_login();

$action = sanitize($_GET['action'] ?? 'list');
$id = intval($_GET['id'] ?? 0);

// Xử lý CẬP NHẬT TRẠNG THÁI lệnh chuyển kho
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update_status' && $id > 0) {
    $new_status = sanitize($_POST['status'] ?? '');
    $notes = sanitize($_POST['notes'] ?? '');

    $allowed_statuses = ['pending', 'in_transit', 'completed', 'cancelled'];
    if (!in_array($new_status, $allowed_statuses)) {
        set_flash_message('danger', 'Trạng thái cập nhật không hợp lệ!');
        redirect('transfers.php');
    }

    try {
        $stmt = $pdo->prepare("UPDATE transfer_orders SET status = ?, notes = ? WHERE transfer_id = ?");
        $stmt->execute([$new_status, $notes, $id]);
        set_flash_message('success', 'Cập nhật trạng thái lệnh chuyển kho thành công!');
    } catch (PDOException $e) {
        set_flash_message('danger', 'Lỗi khi cập nhật trạng thái: ' . $e->getMessage());
    }
    
    // Giữ nguyên trang hiện tại của người dùng
    $page = intval($_GET['page'] ?? 1);
    $status_filter = sanitize($_GET['status'] ?? '');
    $code_filter = sanitize($_GET['transfer_code'] ?? '');
    redirect("transfers.php?page=$page&status=$status_filter&transfer_code=$code_filter");
}

// Xử lý HỦY LỆNH CHUYỂN KHO (pending status)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'cancel_order' && $id > 0) {
    try {
        $pdo->beginTransaction();

        // 1. Khóa bảng lệnh chuyển kho để cập nhật
        $stmt = $pdo->prepare("SELECT status, transfer_code FROM transfer_orders WHERE transfer_id = ? FOR UPDATE");
        $stmt->execute([$id]);
        $order = $stmt->fetch();

        if (!$order) {
            throw new Exception("Không tìm thấy lệnh chuyển kho!");
        }
        if ($order['status'] !== 'pending') {
            throw new Exception("Lệnh chuyển kho không ở trạng thái Chờ xuất hàng, không thể hủy!");
        }

        // 2. Cập nhật trạng thái lệnh thành 'cancelled'
        $stmt = $pdo->prepare("UPDATE transfer_orders SET status = 'cancelled', notes = 'Người dùng hủy lệnh trực tiếp' WHERE transfer_id = ?");
        $stmt->execute([$id]);

        $pdo->commit();
        set_flash_message('success', "Đã hủy thành công lệnh chuyển kho " . $order['transfer_code'] . ".");
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash_message('danger', 'Lỗi khi hủy lệnh: ' . $e->getMessage());
    }

    // Giữ nguyên trang hiện tại của người dùng
    $page = intval($_GET['page'] ?? 1);
    $status_filter = sanitize($_GET['status'] ?? '');
    $code_filter = sanitize($_GET['transfer_code'] ?? '');
    redirect("transfers.php?page=$page&status=$status_filter&transfer_code=$code_filter");
}

// Xử lý HOÀN LỆNH CHUYỂN KHO (in_transit status)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'revert_order' && $id > 0) {
    try {
        $pdo->beginTransaction();

        // 1. Khóa bảng lệnh chuyển kho để cập nhật
        $stmt = $pdo->prepare("SELECT status, transfer_code, from_warehouse_id FROM transfer_orders WHERE transfer_id = ? FOR UPDATE");
        $stmt->execute([$id]);
        $order = $stmt->fetch();

        if (!$order) {
            throw new Exception("Không tìm thấy lệnh chuyển kho!");
        }
        if ($order['status'] !== 'in_transit') {
            throw new Exception("Lệnh chuyển kho không ở trạng thái Đang vận chuyển, không thể hoàn!");
        }

        $from_warehouse_id = $order['from_warehouse_id'];

        // 2. Lấy danh sách sản phẩm chuyển kho và khóa dòng
        $stmt = $pdo->prepare("SELECT * FROM transfer_items WHERE transfer_id = ? FOR UPDATE");
        $stmt->execute([$id]);
        $items = $stmt->fetchAll();

        // 3. Hoàn trả tồn kho về kho xuất phát
        foreach ($items as $item) {
            $product_id = $item['product_id'];
            $batch_id = $item['batch_id'];
            $from_bin_id = $item['from_bin_id'];
            $dispatched_qty = intval($item['dispatched_qty'] ?? 0);

            if ($dispatched_qty <= 0) {
                continue; // Chưa xuất hàng cho dòng này
            }

            // Kiểm tra xem dòng tồn kho của kho gửi tại kệ nguồn có tồn tại không
            $stock_stmt = $pdo->prepare("
                SELECT inventory_id 
                FROM warehouse_inventory 
                WHERE warehouse_id = ? AND product_id = ? AND batch_id = ? AND bin_id = ?
                FOR UPDATE
            ");
            $stock_stmt->execute([$from_warehouse_id, $product_id, $batch_id, $from_bin_id]);
            $inv_id = $stock_stmt->fetchColumn();

            if ($inv_id !== false) {
                // Cộng lại số lượng thực tế đã xuất
                $update_stock = $pdo->prepare("
                    UPDATE warehouse_inventory 
                    SET actual_quantity = actual_quantity + ? 
                    WHERE inventory_id = ?
                ");
                $update_stock->execute([$dispatched_qty, $inv_id]);
            } else {
                // Thêm mới nếu chưa có
                $insert_stock = $pdo->prepare("
                    INSERT INTO warehouse_inventory (warehouse_id, product_id, batch_id, bin_id, actual_quantity, safety_stock_level) 
                    VALUES (?, ?, ?, ?, ?, 0)
                ");
                $insert_stock->execute([$from_warehouse_id, $product_id, $batch_id, $from_bin_id, $dispatched_qty]);
            }
        }

        // 4. Cập nhật trạng thái lệnh thành 'cancelled'
        $stmt = $pdo->prepare("UPDATE transfer_orders SET status = 'cancelled', notes = 'Hoàn lệnh - Trả lại tồn kho gửi' WHERE transfer_id = ?");
        $stmt->execute([$id]);

        $pdo->commit();
        set_flash_message('success', "Đã hoàn trả tồn kho và cập nhật trạng thái lệnh chuyển kho " . $order['transfer_code'] . " thành Đã hủy (Cancelled).");
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash_message('danger', 'Lỗi khi hoàn lệnh: ' . $e->getMessage());
    }

    // Giữ nguyên trang hiện tại của người dùng
    $page = intval($_GET['page'] ?? 1);
    $status_filter = sanitize($_GET['status'] ?? '');
    $code_filter = sanitize($_GET['transfer_code'] ?? '');
    redirect("transfers.php?page=$page&status=$status_filter&transfer_code=$code_filter");
}

// Xử lý CẬP NHẬT PHÂN LOẠI LOSS trực tiếp từ modal chi tiết
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update_loss_type' && $id > 0) {
    $loss_id = intval($_POST['loss_id'] ?? 0);
    $new_loss_type = sanitize($_POST['loss_type'] ?? '');

    $allowed_loss_types = ['lost', 'damaged'];
    if ($loss_id <= 0 || !in_array($new_loss_type, $allowed_loss_types)) {
        set_flash_message('danger', 'Thông tin cập nhật phân loại loss không hợp lệ!');
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE inventory_losses SET loss_type = ? WHERE loss_id = ?");
            $stmt->execute([$new_loss_type, $loss_id]);
            set_flash_message('success', 'Cập nhật phân loại tổn thất thành công!');
        } catch (PDOException $e) {
            set_flash_message('danger', 'Lỗi khi cập nhật phân loại tổn thất: ' . $e->getMessage());
        }
    }
    
    // Giữ nguyên các tham số lọc và mở lại modal hiện tại
    $page = intval($_GET['page'] ?? 1);
    $status_filter = sanitize($_GET['status'] ?? '');
    $code_filter = sanitize($_GET['transfer_code'] ?? '');
    $open_modal = intval($_GET['open_modal'] ?? 0);
    redirect("transfers.php?page=$page&status=$status_filter&transfer_code=$code_filter&open_modal=$open_modal");
}

// Cấu hình Phân trang
$limit = 10;
$page = intval($_GET['page'] ?? 1);
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

// Bộ lọc tìm kiếm
$filter_status = sanitize($_GET['status'] ?? '');
$filter_code = sanitize($_GET['transfer_code'] ?? '');

$where_clauses = ["1=1"];
$params = [];

if (!empty($filter_status)) {
    $where_clauses[] = "to_ord.status = ?";
    $params[] = $filter_status;
}

if (!empty($filter_code)) {
    $where_clauses[] = "to_ord.transfer_code LIKE ?";
    $params[] = '%' . $filter_code . '%';
}

$where_sql = implode(" AND ", $where_clauses);

try {
    // 1. Đếm tổng số lệnh chuyển kho theo bộ lọc
    $count_query = "SELECT COUNT(*) FROM transfer_orders to_ord WHERE $where_sql";
    $stmt_count = $pdo->prepare($count_query);
    $stmt_count->execute($params);
    $total_records = $stmt_count->fetchColumn();
    $total_pages = ceil($total_records / $limit);
    if ($total_pages < 1) $total_pages = 1;
    if ($page > $total_pages) $page = $total_pages;
    $offset = ($page - 1) * $limit;

    // 2. Lấy danh sách lệnh chuyển kho phân trang
    $query = "
        SELECT to_ord.*, 
               w_from.warehouse_name AS from_warehouse, 
               w_to.warehouse_name AS to_warehouse,
               a.full_name AS creator
        FROM transfer_orders to_ord
        JOIN warehouses w_from ON to_ord.from_warehouse_id = w_from.warehouse_id
        JOIN warehouses w_to ON to_ord.to_warehouse_id = w_to.warehouse_id
        JOIN admins a ON to_ord.created_by = a.admin_id
        WHERE $where_sql
        ORDER BY to_ord.created_date DESC
        LIMIT $limit OFFSET $offset
    ";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $transfers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Gom danh sách transfer_id của trang hiện tại để lấy các mặt hàng trong 1 query duy nhất (Tối ưu N+1)
    $transfer_ids = array_column($transfers, 'transfer_id');
    $items_by_transfer = [];
    if (!empty($transfer_ids)) {
        $placeholders = implode(',', array_fill(0, count($transfer_ids), '?'));
        $stmt_items = $pdo->prepare("
            SELECT ti.*, 
                   p.product_name, p.unit,
                   pb.batch_number,
                   bin_from.zone_name AS from_bin_name,
                   bin_to.zone_name AS to_bin_name,
                   il.notes AS loss_notes,
                   il.loss_type,
                   il.loss_id
            FROM transfer_items ti
            JOIN products p ON ti.product_id = p.product_id
            JOIN product_batches pb ON ti.batch_id = pb.batch_id
            JOIN warehouse_bins bin_from ON ti.from_bin_id = bin_from.bin_id
            JOIN warehouse_bins bin_to ON ti.to_bin_id = bin_to.bin_id
            LEFT JOIN inventory_losses il ON ti.transfer_item_id = il.transfer_item_id
            WHERE ti.transfer_id IN ($placeholders)
        ");
        $stmt_items->execute($transfer_ids);
        $all_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
        foreach ($all_items as $item) {
            $items_by_transfer[$item['transfer_id']][] = $item;
        }
    }

} catch (PDOException $e) {
    die("Lỗi truy vấn dữ liệu: " . $e->getMessage());
}

include 'header.php';
?>

<style>
    .modern-card {
        background-color: #ffffff;
        border-radius: 16px !important;
        border: 1px solid #eef1f6;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03) !important;
    }
    .btn-create {
        background: linear-gradient(135deg, #1e3a5f 0%, #0f1e36 100%) !important;
        color: #ffffff !important;
        border: 1px solid #1e3a5f !important;
        border-radius: 20px !important;
        padding: 8px 24px !important;
        font-weight: 700 !important;
        transition: all 0.25s ease !important;
        box-shadow: 0 4px 12px rgba(30, 58, 95, 0.18) !important;
    }
    .btn-create:hover {
        transform: translateY(-2px) !important;
        box-shadow: 0 6px 18px rgba(30, 58, 95, 0.3) !important;
        color: #ffffff !important;
    }
    .custom-filter-input {
        border: 1px solid #cbd5e1 !important;
        border-radius: 20px !important;
        background-color: #f8fafc !important;
        height: 42px !important;
        font-size: 0.92rem !important;
        transition: all 0.2s ease !important;
    }
    .custom-filter-input:focus {
        border-color: #1e3a5f !important;
        box-shadow: 0 0 0 3px rgba(30, 58, 95, 0.15) !important;
        background-color: #ffffff !important;
    }
    .btn-search {
        background-color: #1e3a5f !important;
        color: #ffffff !important;
        border: 1px solid #1e3a5f !important;
        border-radius: 20px !important;
        font-weight: 600 !important;
        height: 42px !important;
        padding: 0 24px !important;
        transition: all 0.2s ease !important;
    }
    .btn-search:hover {
        background-color: #152c47 !important;
        color: #ffffff !important;
    }
    .btn-reset {
        border: 1px solid #cbd5e1 !important;
        background-color: #ffffff !important;
        color: #475569 !important;
        border-radius: 20px !important;
        font-weight: 600 !important;
        height: 42px !important;
        padding: 0 20px !important;
    }
    .btn-reset:hover {
        background-color: #f8fafc !important;
        color: #1e293b !important;
    }
    .table-transfers th {
        border-bottom: 2px solid #eef1f6;
        padding: 14px 12px;
        font-weight: 600;
        text-transform: uppercase;
        font-size: 0.8rem;
        color: #475569;
        background-color: #f8fafc;
    }
    .table-transfers td {
        padding: 14px 12px;
        border-bottom: 1px solid #f1f3f7;
    }
    .table-clean-modal th {
        border-bottom: 2px solid #eef1f6;
        padding: 12px 10px;
        font-weight: 600;
        text-transform: uppercase;
        font-size: 0.78rem;
        color: #64748b;
    }
    .table-clean-modal td {
        padding: 12px 10px;
        border-bottom: 1px solid #f1f3f7;
    }
    .btn-action-icon {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px !important;
        transition: all 0.2s ease;
    }
    .btn-action-icon:hover {
        transform: translateY(-1px);
    }
    .btn-modal-save {
        background-color: #1e3a5f !important;
        color: #ffffff !important;
        border: 1px solid #1e3a5f !important;
        border-radius: 20px !important;
        font-weight: 600 !important;
        padding: 8px 24px !important;
    }
    .btn-modal-save:hover {
        background-color: #152c47 !important;
        color: #ffffff !important;
    }
    .btn-modal-close {
        background-color: #ffffff !important;
        color: #475569 !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 20px !important;
        font-weight: 600 !important;
        padding: 8px 24px !important;
    }
    .page-link-custom {
        color: #1e3a5f !important;
        border-radius: 8px !important;
        border: 1px solid #eef1f6 !important;
        margin: 0 2px;
        font-weight: 600;
        transition: all 0.2s ease;
    }
    .page-link-custom:hover {
        background-color: #f1f5f9 !important;
    }
    .page-item.active .page-link-custom {
        background-color: #1e3a5f !important;
        border-color: #1e3a5f !important;
        color: #ffffff !important;
    }
</style>

<div class="row mb-4 align-items-center">
    <div class="col-md-8 col-12">
        <h3 class="fw-bold text-dark mb-1">
            <i class="fa-solid fa-list-check me-2 text-primary"></i>
            Quản lý lệnh chuyển kho
        </h3>
        <p class="text-muted mb-0" style="font-size: 0.92rem;">
            💡 Quản lý việc luân chuyển hàng hóa giữa các kho hàng thuộc hệ thống FPT Long Châu.
        </p>
    </div>
    <div class="col-md-4 col-12 text-md-end mt-3 mt-md-0">
        <a href="logistics.php?tab=transfer" class="btn btn-create fw-bold">
            <i class="fa-solid fa-plus me-1"></i> Tạo lệnh mới
        </a>
    </div>
</div>

<!-- BỘ LỌC TÌM KIẾM -->
<div class="card border-0 modern-card mb-4">
    <div class="card-body p-4">
        <form method="GET" action="transfers.php" class="row g-3 align-items-end">
            <div class="col-md-4 col-12">
                <label for="transfer_code" class="form-label fw-bold text-dark mb-1" style="font-size: 0.9rem;">Mã lệnh chuyển:</label>
                <input type="text" class="form-control custom-filter-input" id="transfer_code" name="transfer_code" value="<?php echo htmlspecialchars($filter_code); ?>" placeholder="Ví dụ: TF-...">
            </div>
            <div class="col-md-4 col-12">
                <label for="status" class="form-label fw-bold text-dark mb-1" style="font-size: 0.9rem;">Trạng thái:</label>
                <select class="form-select custom-filter-input" id="status" name="status">
                    <option value="">-- Tất cả trạng thái --</option>
                    <option value="pending" <?php echo $filter_status === 'pending' ? 'selected' : ''; ?>>Chờ xuất hàng (Pending)</option>
                    <option value="in_transit" <?php echo $filter_status === 'in_transit' ? 'selected' : ''; ?>>Đang vận chuyển (In Transit)</option>
                    <option value="completed" <?php echo $filter_status === 'completed' ? 'selected' : ''; ?>>Đã hoàn thành (Completed)</option>
                    <option value="cancelled" <?php echo $filter_status === 'cancelled' ? 'selected' : ''; ?>>Đã hủy (Cancelled)</option>
                </select>
            </div>
            <div class="col-md-4 col-12 d-flex gap-2 justify-content-md-end mt-3 mt-md-0">
                <a href="transfers.php" class="btn btn-reset d-inline-flex align-items-center justify-content-center flex-grow-1 flex-md-grow-0">
                    <i class="fa-solid fa-rotate-left me-1"></i> Đặt lại
                </a>
                <button type="submit" class="btn btn-search d-inline-flex align-items-center justify-content-center flex-grow-1 flex-md-grow-0">
                    <i class="fa-solid fa-magnifying-glass me-1"></i> Tìm kiếm
                </button>
            </div>
        </form>
    </div>
</div>

<!-- BẢNG DANH SÁCH -->
<div class="card border-0 modern-card mb-4">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-transfers align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 140px;">Mã lệnh</th>
                        <th>Kho xuất phát</th>
                        <th>Kho tiếp nhận</th>
                        <th>Ngày tạo</th>
                        <th>Trạng thái</th>
                        <th style="width: 160px;" class="text-center">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($transfers)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                <i class="fa-regular fa-folder-open d-block fs-2 mb-3 text-secondary"></i>
                                Không tìm thấy lệnh chuyển kho nào phù hợp.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($transfers as $tf): ?>
                            <?php 
                            $tf_id = $tf['transfer_id'];
                            // Xác định màu sắc badge trạng thái
                            $badge_class = 'bg-secondary';
                            $status_text = 'Đã hủy';
                            if ($tf['status'] === 'pending') {
                                $badge_class = 'bg-warning text-dark';
                                $status_text = 'Chờ xuất';
                            } elseif ($tf['status'] === 'in_transit') {
                                $badge_class = 'bg-primary text-white';
                                $status_text = 'Đang vận chuyển';
                            } elseif ($tf['status'] === 'completed') {
                                $badge_class = 'bg-success text-white';
                                $status_text = 'Đã hoàn thành';
                            }
                            ?>
                            <tr>
                                <td>
                                    <strong class="text-primary font-monospace" style="font-size: 0.95rem;">
                                        <?php echo sanitize($tf['transfer_code']); ?>
                                    </strong>
                                </td>
                                <td>
                                    <span class="fw-semibold text-dark"><?php echo sanitize($tf['from_warehouse']); ?></span>
                                </td>
                                <td>
                                    <span class="fw-semibold text-dark"><?php echo sanitize($tf['to_warehouse']); ?></span>
                                </td>
                                <td class="text-muted" style="font-size: 0.88rem;">
                                    <?php echo format_datetime($tf['created_date']); ?>
                                    <div style="font-size: 0.76rem;" class="text-secondary mt-0.5">Bởi: <?php echo sanitize($tf['creator']); ?></div>
                                </td>
                                <td>
                                    <span class="badge <?php echo $badge_class; ?> px-2.5 py-1.5 fw-bold" style="font-size: 0.78rem;">
                                        <?php echo $status_text; ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="d-inline-flex gap-1">
                                        <!-- Xem chi tiết (👁️) -->
                                        <button class="btn btn-sm btn-light border btn-action-icon text-primary" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#viewTransferModal<?php echo $tf_id; ?>" 
                                                title="Xem chi tiết">
                                            <i class="fa-solid fa-eye" style="font-size: 0.85rem;"></i>
                                        </button>
                                        
                                        <!-- Cập nhật trạng thái (✏️) -->
                                        <button class="btn btn-sm btn-light border btn-action-icon text-warning" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#updateStatusModal<?php echo $tf_id; ?>" 
                                                title="Cập nhật trạng thái">
                                            <i class="fa-solid fa-pen-to-square" style="font-size: 0.85rem;"></i>
                                        </button>

                                        <!-- Xử lý xuất kho (🚚) -->
                                        <?php if ($tf['status'] === 'pending'): ?>
                                            <a href="transfer_out.php?id=<?php echo $tf_id; ?>" 
                                               class="btn btn-sm btn-light border btn-action-icon text-success" 
                                               title="Xử lý xuất kho">
                                                <i class="fa-solid fa-truck" style="font-size: 0.85rem;"></i>
                                            </a>
                                        <?php else: ?>
                                            <button class="btn btn-sm btn-light border btn-action-icon text-muted" disabled title="Lệnh không ở trạng thái chờ xuất">
                                                <i class="fa-solid fa-truck" style="font-size: 0.85rem; opacity: 0.4;"></i>
                                            </button>
                                        <?php endif; ?>

                                        <!-- Hủy lệnh (❌) hoặc Hoàn lệnh (↩️) -->
                                        <?php if ($tf['status'] === 'pending'): ?>
                                            <button class="btn btn-sm btn-light border btn-action-icon text-danger btn-cancel-transfer"
                                                    data-id="<?php echo $tf_id; ?>"
                                                    data-code="<?php echo htmlspecialchars($tf['transfer_code']); ?>"
                                                    title="Hủy lệnh">
                                                <i class="fa-solid fa-xmark" style="font-size: 0.85rem;"></i>
                                            </button>
                                        <?php elseif ($tf['status'] === 'in_transit'): ?>
                                            <button class="btn btn-sm btn-light border btn-action-icon btn-revert-transfer"
                                                    data-id="<?php echo $tf_id; ?>"
                                                    data-code="<?php echo htmlspecialchars($tf['transfer_code']); ?>"
                                                    style="color: #fd7e14 !important;"
                                                    title="Hoàn lệnh">
                                                <i class="fa-solid fa-rotate-left" style="font-size: 0.85rem;"></i>
                                            </button>
                                        <?php endif; ?>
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

<!-- THANH PHÂN TRANG -->
<?php if ($total_pages > 1): ?>
    <nav class="d-flex justify-content-center">
        <ul class="pagination">
            <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                <a class="page-link page-link-custom" href="transfers.php?page=<?php echo $page - 1; ?>&status=<?php echo $filter_status; ?>&transfer_code=<?php echo $filter_code; ?>" aria-label="Previous">
                    <span aria-hidden="true">&laquo;</span>
                </a>
            </li>
            
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <li class="page-item <?php echo ($page == $i) ? 'active' : ''; ?>">
                    <a class="page-link page-link-custom" href="transfers.php?page=<?php echo $i; ?>&status=<?php echo $filter_status; ?>&transfer_code=<?php echo $filter_code; ?>">
                        <?php echo $i; ?>
                    </a>
                </li>
            <?php endfor; ?>
            
            <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                <a class="page-link page-link-custom" href="transfers.php?page=<?php echo $page + 1; ?>&status=<?php echo $filter_status; ?>&transfer_code=<?php echo $filter_code; ?>" aria-label="Next">
                    <span aria-hidden="true">&raquo;</span>
                </a>
            </li>
        </ul>
    </nav>
<?php endif; ?>

<!-- ==================== MODALS HỆ THỐNG ==================== -->
<?php foreach ($transfers as $tf): ?>
    <?php 
    $tf_id = $tf['transfer_id'];
    $items = $items_by_transfer[$tf_id] ?? [];
    ?>

    <!-- 1. MODAL XEM CHI TIẾT LỆNH CHUYỂN -->
    <div class="modal fade" id="viewTransferModal<?php echo $tf_id; ?>" tabindex="-1" aria-labelledby="viewTransferModalLabel<?php echo $tf_id; ?>" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <div class="modal-header bg-light" style="border-top-left-radius: 16px; border-top-right-radius: 16px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="viewTransferModalLabel<?php echo $tf_id; ?>" style="color: #1e3a5f;">
                        <i class="fa-solid fa-circle-info me-2 text-primary"></i>
                        Chi tiết lệnh chuyển kho <?php echo sanitize($tf['transfer_code']); ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <!-- Thông tin tóm tắt -->
                    <div class="row mb-3 bg-light rounded-3 p-3 g-2 mx-0" style="font-size: 0.9rem;">
                        <div class="col-md-6 col-12">
                            <span class="text-muted">Tuyến chuyển: </span>
                            <span class="fw-semibold text-dark"><?php echo sanitize($tf['from_warehouse']); ?></span>
                            <i class="fa-solid fa-arrow-right mx-1 text-muted" style="font-size: 0.8rem;"></i>
                            <span class="fw-semibold text-dark"><?php echo sanitize($tf['to_warehouse']); ?></span>
                        </div>
                        <div class="col-md-6 col-12 text-md-end">
                            <span class="text-muted">Người lập: </span>
                            <strong class="text-dark"><?php echo sanitize($tf['creator']); ?></strong>
                        </div>
                        <div class="col-md-6 col-12">
                            <span class="text-muted">Ngày tạo: </span>
                            <span class="text-secondary"><?php echo format_datetime($tf['created_date']); ?></span>
                        </div>
                        <div class="col-md-6 col-12 text-md-end">
                            <span class="text-muted">Trạng thái: </span>
                            <?php 
                            if ($tf['status'] === 'pending') echo '<span class="badge bg-warning text-dark px-2 py-0.5 fw-bold">Chờ xuất</span>';
                            elseif ($tf['status'] === 'in_transit') echo '<span class="badge bg-primary px-2 py-0.5 fw-bold">Đang vận chuyển</span>';
                            elseif ($tf['status'] === 'completed') echo '<span class="badge bg-success px-2 py-0.5 fw-bold">Đã hoàn thành</span>';
                            else echo '<span class="badge bg-secondary px-2 py-0.5 fw-bold">Đã hủy</span>';
                            ?>
                        </div>
                        <?php if (!empty($tf['notes'])): ?>
                            <div class="col-12 mt-2 pt-2 border-top">
                                <span class="text-muted fw-bold d-block mb-0.5">Ghi chú quản lý:</span>
                                <div class="p-2 border rounded bg-white text-dark fst-italic" style="font-size: 0.85rem;">
                                    <?php echo nl2br(sanitize($tf['notes'])); ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Bảng chi tiết sản phẩm -->
                    <h6 class="fw-bold text-dark mb-2"><i class="fa-solid fa-boxes-stacked text-primary me-1"></i> Danh sách sản phẩm</h6>
                    <?php if (empty($items)): ?>
                        <div class="text-center py-3 text-muted border rounded-3 bg-light">
                            Lệnh chuyển kho này không có sản phẩm nào.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover table-clean-modal align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Sản phẩm / Số lô</th>
                                        <th>Vị trí ô kệ (Đi -> Đến)</th>
                                        <th class="text-end" style="width: 80px;">Yêu cầu</th>
                                        <th class="text-end" style="width: 80px;">Thực xuất</th>
                                        <th class="text-end" style="width: 80px;">Thực nhận</th>
                                        <th class="text-end" style="width: 100px;">Hao hụt</th>
                                        <th class="text-center" style="width: 130px;">Phân loại Loss</th>
                                        <th class="text-center" style="width: 80px;">QC</th>
                                        <th>Ghi chú Loss</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($items as $item): ?>
                                        <?php 
                                        $loss_qty = 0;
                                        if ($item['dispatched_qty'] !== null && $item['received_qty'] !== null) {
                                            $loss_qty = $item['dispatched_qty'] - $item['received_qty'];
                                        }
                                        ?>
                                        <tr>
                                            <td>
                                                <strong class="text-dark"><?php echo sanitize($item['product_name']); ?></strong>
                                                <div class="text-muted" style="font-size: 0.72rem; margin-top: 1px;">Lô: <?php echo sanitize($item['batch_number']); ?></div>
                                            </td>
                                            <td>
                                                <div style="font-size: 0.8rem;" class="d-flex align-items-center gap-1 text-secondary">
                                                    <span class="badge bg-light text-secondary border px-1.5 py-0.5"><?php echo sanitize($item['from_bin_name']); ?></span>
                                                    <i class="fa-solid fa-angle-right" style="font-size: 0.7rem;"></i>
                                                    <span class="badge bg-light text-secondary border px-1.5 py-0.5"><?php echo sanitize($item['to_bin_name']); ?></span>
                                                </div>
                                            </td>
                                            <td class="text-end fw-bold text-secondary"><?php echo number_format($item['requested_qty']) . ' ' . sanitize($item['unit']); ?></td>
                                            <td class="text-end fw-bold text-dark">
                                                <?php echo ($item['dispatched_qty'] !== null) ? number_format($item['dispatched_qty']) : '-'; ?>
                                            </td>
                                            <td class="text-end fw-bold text-success">
                                                <?php echo ($item['received_qty'] !== null) ? number_format($item['received_qty']) : '-'; ?>
                                            </td>
                                            <td class="text-end">
                                                <?php if ($loss_qty > 0): ?>
                                                    <span class="text-danger fw-bold" style="font-size: 0.85rem;">
                                                        <i class="fa-solid fa-triangle-exclamation me-1"></i><?php echo number_format($loss_qty); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <?php if ($loss_qty > 0): ?>
                                                    <?php if (!empty($item['loss_id'])): ?>
                                                        <!-- Form inline cập nhật loss_type trực tiếp -->
                                                        <form action="transfers.php?action=update_loss_type&id=<?php echo $tf_id; ?>&page=<?php echo $page; ?>&status=<?php echo $filter_status; ?>&transfer_code=<?php echo $filter_code; ?>&open_modal=<?php echo $tf_id; ?>" method="POST" class="d-inline">
                                                            <input type="hidden" name="loss_id" value="<?php echo $item['loss_id']; ?>">
                                                            <select name="loss_type" class="form-select form-select-sm fw-semibold border-primary text-center" style="font-size: 0.76rem; padding: 2px 24px 2px 8px; height: 30px; border-radius: 12px; width: 155px; margin: 0 auto;" onchange="this.form.submit()">
                                                                <option value="lost" <?php echo $item['loss_type'] === 'lost' ? 'selected' : ''; ?>>Hư hỏng vận chuyển</option>
                                                                <option value="damaged" <?php echo $item['loss_type'] === 'damaged' ? 'selected' : ''; ?>>Hư hỏng kiểm định</option>
                                                            </select>
                                                        </form>
                                                    <?php else: ?>
                                                        <!-- Chỉ hiển thị badge tĩnh nếu thiếu ID -->
                                                        <?php if ($item['loss_type'] === 'lost'): ?>
                                                            <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 px-2 py-0.5" style="font-size: 0.72rem; color: #b45309 !important;">Hư hỏng vận chuyển</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2 py-0.5" style="font-size: 0.72rem;">Hư hỏng kiểm định</span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <?php 
                                                if ($item['qc_status'] === 'passed') {
                                                    echo '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-0.5" style="font-size: 0.72rem;">Đạt</span>';
                                                } elseif ($item['qc_status'] === 'failed') {
                                                    echo '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2 py-0.5" style="font-size: 0.72rem;">Không đạt</span>';
                                                } else {
                                                    echo '<span class="text-muted" style="font-size: 0.8rem;">-</span>';
                                                }
                                                ?>
                                            </td>
                                            <td class="text-secondary fst-italic" style="font-size: 0.8rem;">
                                                <?php echo !empty($item['loss_notes']) ? sanitize($item['loss_notes']) : '-'; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    
                                    <!-- Dòng tổng kết hao hụt -->
                                    <?php 
                                    $total_loss = 0;
                                    foreach ($items as $item) {
                                        if ($item['dispatched_qty'] !== null && $item['received_qty'] !== null) {
                                            $loss = $item['dispatched_qty'] - $item['received_qty'];
                                            if ($loss > 0) {
                                                $total_loss += $loss;
                                            }
                                        }
                                    }
                                    ?>
                                    <tr class="bg-light">
                                        <td colspan="9" class="text-end fw-bold text-danger py-2.5" style="font-size: 0.92rem;">
                                            📦 Tổng hao hụt: <?php echo number_format($total_loss); ?> sản phẩm
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 16px; border-bottom-right-radius: 16px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. MODAL CẬP NHẬT TRẠNG THÁI (✏️) -->
    <div class="modal fade" id="updateStatusModal<?php echo $tf_id; ?>" tabindex="-1" aria-labelledby="updateStatusModalLabel<?php echo $tf_id; ?>" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <form action="transfers.php?action=update_status&id=<?php echo $tf_id; ?>&page=<?php echo $page; ?>&status=<?php echo $filter_status; ?>&transfer_code=<?php echo $filter_code; ?>" method="POST">
                    <div class="modal-header bg-light" style="border-top-left-radius: 16px; border-top-right-radius: 16px; border-bottom: 1px solid #eef1f6;">
                        <h5 class="modal-title fw-bold" id="updateStatusModalLabel<?php echo $tf_id; ?>" style="color: #1e3a5f;">
                            <i class="fa-solid fa-pen-to-square me-2 text-primary"></i>
                            Cập nhật trạng thái lệnh
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <span class="text-muted d-block" style="font-size: 0.88rem;">Mã lệnh chuyển:</span>
                            <strong class="text-primary font-monospace fs-5"><?php echo sanitize($tf['transfer_code']); ?></strong>
                        </div>
                        <div class="mb-3">
                            <span class="text-muted d-block" style="font-size: 0.88rem;">Tuyến vận chuyển:</span>
                            <div class="d-flex align-items-center gap-1.5 mt-1">
                                <span class="badge bg-light text-dark border px-2 py-1"><?php echo sanitize($tf['from_warehouse']); ?></span>
                                <i class="fa-solid fa-arrow-right text-muted" style="font-size: 0.75rem;"></i>
                                <span class="badge bg-light text-dark border px-2 py-1"><?php echo sanitize($tf['to_warehouse']); ?></span>
                            </div>
                        </div>
                        
                        <!-- Radio buttons chọn trạng thái mới -->
                        <div class="mb-3">
                            <label class="form-label fw-bold text-dark">Trạng thái mới <span class="text-danger">*</span></label>
                            <div class="d-flex flex-column gap-2 border rounded-3 p-3 bg-light bg-opacity-50">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="status" id="status_pending_<?php echo $tf_id; ?>" value="pending" <?php echo $tf['status'] === 'pending' ? 'checked' : ''; ?>>
                                    <label class="form-check-label fw-semibold text-warning-dark" for="status_pending_<?php echo $tf_id; ?>">
                                        🟡 Chờ xuất hàng (Pending)
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="status" id="status_transit_<?php echo $tf_id; ?>" value="in_transit" <?php echo $tf['status'] === 'in_transit' ? 'checked' : ''; ?>>
                                    <label class="form-check-label fw-semibold text-primary" for="status_transit_<?php echo $tf_id; ?>">
                                        🔵 Đang vận chuyển (In Transit)
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="status" id="status_completed_<?php echo $tf_id; ?>" value="completed" <?php echo $tf['status'] === 'completed' ? 'checked' : ''; ?>>
                                    <label class="form-check-label fw-semibold text-success" for="status_completed_<?php echo $tf_id; ?>">
                                        🟢 Đã hoàn thành (Completed)
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="status" id="status_cancelled_<?php echo $tf_id; ?>" value="cancelled" <?php echo $tf['status'] === 'cancelled' ? 'checked' : ''; ?>>
                                    <label class="form-check-label fw-semibold text-secondary" for="status_cancelled_<?php echo $tf_id; ?>">
                                        ⚫ Đã hủy (Cancelled)
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Ghi chú cập nhật -->
                        <div class="mb-1">
                            <label for="notes_<?php echo $tf_id; ?>" class="form-label fw-bold text-dark">Lý do / Ghi chú</label>
                            <textarea class="form-control" id="notes_<?php echo $tf_id; ?>" name="notes" rows="3" placeholder="Nhập lý do thay đổi trạng thái hoặc ghi chú vận hành..."><?php echo htmlspecialchars($tf['notes'] ?? ''); ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light" style="border-bottom-left-radius: 16px; border-bottom-right-radius: 16px; border-top: 1px solid #eef1f6;">
                        <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-modal-save">
                            <i class="fa-solid fa-floppy-disk me-1"></i> Cập nhật
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php if (isset($_GET['open_modal']) && intval($_GET['open_modal']) > 0): ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var modalId = "#viewTransferModal" + <?php echo intval($_GET['open_modal']); ?>;
    var el = document.querySelector(modalId);
    if (el) {
        var myModal = new bootstrap.Modal(el);
        myModal.show();
    }
});
</script>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    // Lấy các tham số từ URL hiện tại để chuyển tiếp
    const urlParams = new URLSearchParams(window.location.search);
    const page = urlParams.get('page') || '1';
    const status = urlParams.get('status') || '';
    const code = urlParams.get('transfer_code') || '';

    // Xử lý click nút Hủy Lệnh
    document.querySelectorAll(".btn-cancel-transfer").forEach(btn => {
        btn.addEventListener("click", function(e) {
            e.preventDefault();
            const transferId = this.getAttribute("data-id");
            const transferCode = this.getAttribute("data-code");

            Swal.fire({
                title: 'Hủy lệnh chuyển kho?',
                text: `Bạn có chắc chắn muốn hủy lệnh chuyển ${transferCode}? Hành động này không thể hoàn tác.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Có, hủy lệnh!',
                cancelButtonText: 'Hủy bỏ'
            }).then((result) => {
                if (result.isConfirmed) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = `transfers.php?action=cancel_order&id=${transferId}&page=${page}&status=${encodeURIComponent(status)}&transfer_code=${encodeURIComponent(code)}`;
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        });
    });

    // Xử lý click nút Hoàn Lệnh
    document.querySelectorAll(".btn-revert-transfer").forEach(btn => {
        btn.addEventListener("click", function(e) {
            e.preventDefault();
            const transferId = this.getAttribute("data-id");
            const transferCode = this.getAttribute("data-code");

            Swal.fire({
                title: 'Hoàn lệnh chuyển kho?',
                text: 'Hoàn lệnh sẽ trả lại toàn bộ số lượng đã xuất (dispatched_qty) về kho gửi. Bạn có chắc chắn muốn thực hiện?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#fd7e14',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Có, hoàn lệnh!',
                cancelButtonText: 'Hủy bỏ'
            }).then((result) => {
                if (result.isConfirmed) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = `transfers.php?action=revert_order&id=${transferId}&page=${page}&status=${encodeURIComponent(status)}&transfer_code=${encodeURIComponent(code)}`;
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        });
    });
});
</script>

<?php
include 'footer.php';
?>
