<?php
require_once 'config.php';
require_login();

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash_message('danger', 'Mã lệnh chuyển kho không hợp lệ!');
    redirect('transfers.php');
}

// Lấy thông tin lệnh chuyển kho
try {
    $stmt = $pdo->prepare("
        SELECT to_ord.*, 
               w_from.warehouse_name AS from_warehouse_name, 
               w_to.warehouse_name AS to_warehouse_name,
               a.full_name AS creator_name
        FROM transfer_orders to_ord
        JOIN warehouses w_from ON to_ord.from_warehouse_id = w_from.warehouse_id
        JOIN warehouses w_to ON to_ord.to_warehouse_id = w_to.warehouse_id
        JOIN admins a ON to_ord.created_by = a.admin_id
        WHERE to_ord.transfer_id = ?
    ");
    $stmt->execute([$id]);
    $order = $stmt->fetch();

    if (!$order) {
        set_flash_message('danger', 'Không tìm thấy lệnh chuyển kho yêu cầu!');
        redirect('transfers.php');
    }

    if ($order['status'] !== 'pending') {
        set_flash_message('warning', 'Lệnh chuyển kho này không ở trạng thái Chờ xuất hàng!');
        redirect('transfers.php');
    }

    // Lấy danh sách sản phẩm chuyển kho
    $stmt = $pdo->prepare("
        SELECT ti.*, 
               p.product_name, p.unit,
               pb.batch_number,
               bin_from.zone_name AS from_bin_name,
               bin_to.zone_name AS to_bin_name
        FROM transfer_items ti
        JOIN products p ON ti.product_id = p.product_id
        JOIN product_batches pb ON ti.batch_id = pb.batch_id
        JOIN warehouse_bins bin_from ON ti.from_bin_id = bin_from.bin_id
        JOIN warehouse_bins bin_to ON ti.to_bin_id = bin_to.bin_id
        WHERE ti.transfer_id = ?
    ");
    $stmt->execute([$id]);
    $order_items = $stmt->fetchAll();

} catch (PDOException $e) {
    die("Lỗi kết nối dữ liệu: " . $e->getMessage());
}

// Xử lý xác nhận xuất kho (DISPATCH)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();

        // 1. Khóa bảng lệnh chuyển kho để cập nhật
        $stmt = $pdo->prepare("SELECT * FROM transfer_orders WHERE transfer_id = ? FOR UPDATE");
        $stmt->execute([$id]);
        $order_update = $stmt->fetch();

        if ($order_update['status'] !== 'pending') {
            throw new Exception("Lệnh chuyển kho này đã được xuất hoặc hoàn thành trước đó bởi thủ kho khác!");
        }

        // Nhận dữ liệu số lượng xuất thực tế từ form
        $dispatched_qtys = $_POST['dispatched_qty'] ?? [];

        foreach ($order_items as $item) {
            $item_id = $item['transfer_item_id'];
            $disp_qty = intval($dispatched_qtys[$item_id] ?? 0);

            if ($disp_qty <= 0) {
                throw new Exception("Số lượng xuất thực tế của sản phẩm '" . $item['product_name'] . "' phải lớn hơn 0!");
            }

            // Kiểm tra số lượng tồn hiện tại ở vị trí nguồn (from_warehouse_id, from_bin_id)
            $stock_stmt = $pdo->prepare("
                SELECT actual_quantity 
                FROM warehouse_inventory 
                WHERE warehouse_id = ? AND product_id = ? AND batch_id = ? AND bin_id = ?
                FOR UPDATE
            ");
            $stock_stmt->execute([
                $order['from_warehouse_id'],
                $item['product_id'],
                $item['batch_id'],
                $item['from_bin_id']
            ]);
            $current_stock = $stock_stmt->fetchColumn();

            if ($current_stock === false || $current_stock < $disp_qty) {
                throw new Exception("Không đủ hàng tồn! Vị trí nguồn của sản phẩm '" . $item['product_name'] . "' chỉ còn " . ($current_stock ?: 0) . " " . $item['unit'] . " trong ô kệ.");
            }

            // Trừ tồn kho nguồn
            $update_stock = $pdo->prepare("
                UPDATE warehouse_inventory 
                SET actual_quantity = actual_quantity - ? 
                WHERE warehouse_id = ? AND product_id = ? AND batch_id = ? AND bin_id = ?
            ");
            $update_stock->execute([
                $disp_qty,
                $order['from_warehouse_id'],
                $item['product_id'],
                $item['batch_id'],
                $item['from_bin_id']
            ]);

            // Cập nhật số lượng xuất trong bảng transfer_items
            $update_item = $pdo->prepare("
                UPDATE transfer_items 
                SET dispatched_qty = ? 
                WHERE transfer_item_id = ?
            ");
            $update_item->execute([$disp_qty, $item_id]);
        }

        // Cập nhật trạng thái lệnh chuyển thành 'in_transit'
        $update_order = $pdo->prepare("UPDATE transfer_orders SET status = 'in_transit' WHERE transfer_id = ?");
        $update_order->execute([$id]);

        $pdo->commit();
        set_flash_message('success', 'Xuất kho thành công! Đơn hàng chuyển sang trạng thái Đang vận chuyển.');
        redirect('transfers.php');

    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash_message('danger', 'Lỗi xuất kho: ' . $e->getMessage());
    }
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
    .badge-route {
        font-size: 0.88rem;
        padding: 6px 12px;
        border-radius: 20px;
    }
    .table-out th {
        border-bottom: 2px solid #eef1f6;
        padding: 14px 12px;
        font-weight: 600;
        text-transform: uppercase;
        font-size: 0.8rem;
        color: #475569;
        background-color: #f8fafc;
    }
    .table-out td {
        padding: 14px 12px;
        border-bottom: 1px solid #f1f3f7;
    }
    .btn-submit {
        background-color: #1e3a5f !important;
        color: #ffffff !important;
        border: 1px solid #1e3a5f !important;
        border-radius: 20px !important;
        font-weight: 600 !important;
        padding: 10px 28px !important;
        transition: all 0.2s ease !important;
        box-shadow: 0 4px 12px rgba(30, 58, 95, 0.15) !important;
    }
    .btn-submit:hover {
        background-color: #152c47 !important;
        transform: translateY(-1px);
        box-shadow: 0 6px 15px rgba(30, 58, 95, 0.25) !important;
    }
    .btn-cancel {
        border: 1px solid #cbd5e1 !important;
        background-color: #ffffff !important;
        color: #475569 !important;
        border-radius: 20px !important;
        font-weight: 600 !important;
        padding: 10px 24px !important;
        transition: all 0.2s ease !important;
    }
    .btn-cancel:hover {
        background-color: #f8fafc !important;
        color: #1e293b !important;
    }
</style>

<div class="row mb-4 align-items-center">
    <div class="col-12">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="transfers.php" class="text-decoration-none">📋 Quản lý lệnh chuyển</a></li>
                <li class="breadcrumb-item active" aria-current="page">🚚 Xử lý xuất kho</li>
            </ol>
        </nav>
        <h3 class="fw-bold text-dark mb-1">
            <i class="fa-solid fa-truck-ramp-box text-primary me-2"></i>
            Xác nhận xuất kho (Dispatch)
        </h3>
        <p class="text-muted mb-0">Xác nhận số lượng thực tế bốc xếp ra khỏi ô kệ nguồn để chuyển đi.</p>
    </div>
</div>

<div class="row">
    <!-- Tóm tắt lệnh chuyển -->
    <div class="col-lg-4 col-12 mb-4">
        <div class="card border-0 modern-card h-100">
            <div class="card-header bg-white py-3 border-0">
                <h5 class="fw-bold text-dark mb-0">
                    <i class="fa-solid fa-circle-info text-primary me-2"></i>
                    Thông tin lệnh chuyển
                </h5>
            </div>
            <div class="card-body pt-0">
                <ul class="list-group list-group-flush" style="font-size: 0.92rem;">
                    <li class="list-group-item px-0 py-2.5 d-flex justify-content-between">
                        <span class="text-muted">Mã lệnh:</span>
                        <strong class="text-primary"><?php echo sanitize($order['transfer_code']); ?></strong>
                    </li>
                    <li class="list-group-item px-0 py-2.5 d-flex justify-content-between">
                        <span class="text-muted">Trạng thái:</span>
                        <span class="badge bg-warning text-dark px-2.5 py-1 fw-bold">Chờ xuất hàng</span>
                    </li>
                    <li class="list-group-item px-0 py-2.5">
                        <div class="text-muted mb-1">Tuyến vận chuyển:</div>
                        <div class="d-flex align-items-center gap-2 mt-1">
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25"><?php echo sanitize($order['from_warehouse_name']); ?></span>
                            <i class="fa-solid fa-arrow-right text-muted" style="font-size: 0.8rem;"></i>
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><?php echo sanitize($order['to_warehouse_name']); ?></span>
                        </div>
                    </li>
                    <li class="list-group-item px-0 py-2.5 d-flex justify-content-between">
                        <span class="text-muted">Người lập lệnh:</span>
                        <strong class="text-dark"><?php echo sanitize($order['creator_name']); ?></strong>
                    </li>
                    <li class="list-group-item px-0 py-2.5 d-flex justify-content-between">
                        <span class="text-muted">Ngày lập:</span>
                        <span class="text-secondary"><?php echo format_datetime($order['created_date']); ?></span>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Danh sách sản phẩm thực xuất -->
    <div class="col-lg-8 col-12 mb-4">
        <div class="card border-0 modern-card h-100">
            <div class="card-header bg-white py-3 border-0">
                <h5 class="fw-bold text-dark mb-0">
                    <i class="fa-solid fa-capsules text-primary me-2"></i>
                    Danh sách sản phẩm xuất kho
                </h5>
            </div>
            <div class="card-body p-0">
                <form method="POST" id="dispatchForm">
                    <div class="table-responsive">
                        <table class="table table-hover table-out align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Sản phẩm / Số lô</th>
                                    <th>Kệ nguồn (Đi)</th>
                                    <th class="text-center" style="width: 120px;">Yêu cầu</th>
                                    <th class="text-center" style="width: 150px;">Thực xuất</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($order_items as $item): ?>
                                    <tr>
                                        <td>
                                            <strong class="text-dark"><?php echo sanitize($item['product_name']); ?></strong>
                                            <div class="text-muted" style="font-size: 0.76rem; margin-top: 2px;">
                                                Lô: <span class="badge bg-light text-primary border fw-semibold px-2 py-0.5"><?php echo sanitize($item['batch_number']); ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary bg-opacity-10 text-secondary border fw-medium px-2 py-1" style="font-size: 0.8rem;">
                                                <i class="fa-solid fa-location-dot me-1"></i>
                                                <?php echo sanitize($item['from_bin_name']); ?>
                                            </span>
                                        </td>
                                        <td class="text-center fw-bold text-secondary">
                                            <?php echo number_format($item['requested_qty']) . ' ' . sanitize($item['unit']); ?>
                                        </td>
                                        <td>
                                            <div class="input-group input-group-sm justify-content-center">
                                                <input type="number" 
                                                       class="form-control form-control-sm text-center fw-bold border-primary mx-auto rounded-3" 
                                                       name="dispatched_qty[<?php echo $item['transfer_item_id']; ?>]" 
                                                       value="<?php echo $item['requested_qty']; ?>" 
                                                       min="1" 
                                                       required 
                                                       style="max-width: 100px; height: 36px; font-size: 0.95rem;">
                                                <span class="input-group-text bg-light text-muted border-0 fw-semibold px-2" style="font-size: 0.82rem; height: 36px; border-radius: 0 8px 8px 0; border: 1px solid #cbd5e1 !important; border-left: none !important;">
                                                    <?php echo sanitize($item['unit']); ?>
                                                </span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="p-4 bg-light bg-opacity-50 border-top d-flex justify-content-end gap-3" style="border-bottom-left-radius: 16px; border-bottom-right-radius: 16px;">
                        <a href="transfers.php" class="btn btn-cancel">
                            <i class="fa-solid fa-xmark me-1"></i> Quay lại
                        </a>
                        <button type="submit" class="btn btn-submit" onclick="return confirm('Xác nhận xuất kho thực tế theo số lượng đã nhập? Số lượng tồn kho nguồn sẽ bị trừ tương ứng.');">
                            <i class="fa-solid fa-check me-1"></i> Xác nhận xuất kho
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
include 'footer.php';
?>
