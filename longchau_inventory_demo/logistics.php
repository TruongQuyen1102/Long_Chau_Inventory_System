<?php
require_once 'config.php';
require_login();

$action = sanitize($_GET['action'] ?? 'list');
$id = intval($_GET['id'] ?? 0);

// Xác định tab đang active (batch = quản lý lô hàng, transfer = tạo lệnh chuyển, qc = nhập kho QC)
$active_tab = sanitize($_GET['tab'] ?? 'batch');
if (!in_array($active_tab, ['batch', 'transfer', 'qc'])) {
    $active_tab = 'batch';
}

// ==================== XỬ LÝ HÀNH ĐỘNG GET (XÓA) ====================

// 1. Xóa lô hàng (Tab 1)
if ($active_tab === 'batch' && $action === 'delete' && $id > 0) {
    try {
        // Kiểm tra lô hàng có trong kho không
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_inventory WHERE batch_id = ?");
        $stmt->execute([$id]);
        $has_inventory = $stmt->fetchColumn() > 0;

        // Kiểm tra lô hàng có trong lệnh chuyển kho không
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM transfer_items WHERE batch_id = ?");
        $stmt->execute([$id]);
        $has_transfers = $stmt->fetchColumn() > 0;

        // Kiểm tra lô hàng có trong báo cáo thất thoát không
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM inventory_losses WHERE batch_id = ?");
        $stmt->execute([$id]);
        $has_losses = $stmt->fetchColumn() > 0;

        if ($has_inventory) {
            set_flash_message('danger', 'Không thể xóa lô hàng này vì vẫn còn hàng tồn thực tế trong kho!');
        } elseif ($has_transfers) {
            set_flash_message('danger', 'Không thể xóa lô hàng này vì đã có dữ liệu chuyển kho liên quan!');
        } elseif ($has_losses) {
            set_flash_message('danger', 'Không thể xóa lô hàng này vì lô hàng đã được ghi nhận hư hỏng/thất thoát!');
        } else {
            // Xóa lô hàng
            $stmt = $pdo->prepare("DELETE FROM product_batches WHERE batch_id = ?");
            $stmt->execute([$id]);
            set_flash_message('success', 'Xóa lô hàng thành công!');
        }
    } catch (PDOException $e) {
        set_flash_message('danger', 'Lỗi khi xóa lô hàng: ' . $e->getMessage());
    }
    redirect('logistics.php?tab=batch');
}


// ==================== XỬ LÝ HÀNH ĐỘNG POST ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action_post = sanitize($_POST['action_post'] ?? '');

    // 1. Thêm lô hàng mới (Tab 1)
    if ($action_post === 'add_batch') {
        $product_id = intval($_POST['product_id'] ?? 0);
        $batch_number = trim($_POST['batch_number'] ?? '');
        $manufacturing_date = !empty($_POST['manufacturing_date']) ? $_POST['manufacturing_date'] : null;
        $expiry_date = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
        $status = trim($_POST['status'] ?? 'available');

        if ($product_id <= 0 || empty($batch_number) || empty($expiry_date)) {
            set_flash_message('danger', 'Vui lòng chọn Sản phẩm, điền Số lô và Ngày hết hạn!');
        } elseif ($manufacturing_date && $expiry_date && strtotime($expiry_date) <= strtotime($manufacturing_date)) {
            set_flash_message('danger', 'Ngày hết hạn phải lớn hơn ngày sản xuất!');
        } else {
            try {
                // Kiểm tra trùng số lô trên cùng sản phẩm
                $dup_stmt = $pdo->prepare("SELECT COUNT(*) FROM product_batches WHERE product_id = ? AND batch_number = ?");
                $dup_stmt->execute([$product_id, $batch_number]);
                $is_duplicate = $dup_stmt->fetchColumn() > 0;

                if ($is_duplicate) {
                    set_flash_message('danger', 'Số lô này đã tồn tại đối với sản phẩm đã chọn!');
                } else {
                    $stmt = $pdo->prepare("INSERT INTO product_batches (product_id, batch_number, manufacturing_date, expiry_date, status) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$product_id, $batch_number, $manufacturing_date, $expiry_date, $status]);
                    set_flash_message('success', 'Thêm lô hàng mới thành công!');
                }
            } catch (PDOException $e) {
                set_flash_message('danger', 'Lỗi khi lưu dữ liệu lô: ' . $e->getMessage());
            }
        }
        redirect('logistics.php?tab=batch');
    }

    // 2. Sửa lô hàng (Tab 1)
    if ($action_post === 'edit_batch') {
        $batch_id = intval($_POST['batch_id'] ?? 0);
        $product_id = intval($_POST['product_id'] ?? 0);
        $batch_number = trim($_POST['batch_number'] ?? '');
        $manufacturing_date = !empty($_POST['manufacturing_date']) ? $_POST['manufacturing_date'] : null;
        $expiry_date = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
        $status = trim($_POST['status'] ?? 'available');

        if ($batch_id <= 0 || $product_id <= 0 || empty($batch_number) || empty($expiry_date)) {
            set_flash_message('danger', 'Vui lòng cung cấp đầy đủ thông tin sửa!');
        } elseif ($manufacturing_date && $expiry_date && strtotime($expiry_date) <= strtotime($manufacturing_date)) {
            set_flash_message('danger', 'Ngày hết hạn phải lớn hơn ngày sản xuất!');
        } else {
            try {
                // Kiểm tra trùng số lô trên cùng sản phẩm (trừ chính nó)
                $dup_stmt = $pdo->prepare("SELECT COUNT(*) FROM product_batches WHERE product_id = ? AND batch_number = ? AND batch_id != ?");
                $dup_stmt->execute([$product_id, $batch_number, $batch_id]);
                $is_duplicate = $dup_stmt->fetchColumn() > 0;

                if ($is_duplicate) {
                    set_flash_message('danger', 'Số lô này đã tồn tại đối với sản phẩm đã chọn!');
                } else {
                    $stmt = $pdo->prepare("UPDATE product_batches SET product_id = ?, batch_number = ?, manufacturing_date = ?, expiry_date = ?, status = ? WHERE batch_id = ?");
                    $stmt->execute([$product_id, $batch_number, $manufacturing_date, $expiry_date, $status, $batch_id]);
                    set_flash_message('success', 'Cập nhật thông tin lô hàng thành công!');
                }
            } catch (PDOException $e) {
                set_flash_message('danger', 'Lỗi khi sửa dữ liệu lô: ' . $e->getMessage());
            }
        }
        redirect('logistics.php?tab=batch');
    }

    // 3. Tạo lệnh chuyển kho mới (Tab 2)
    if ($action_post === 'create_transfer') {
        $from_warehouse_id = intval($_POST['from_warehouse_id'] ?? 0);
        $to_warehouse_id = intval($_POST['to_warehouse_id'] ?? 0);
        
        $product_ids = $_POST['product_id'] ?? [];
        $batch_ids = $_POST['batch_id'] ?? [];
        $from_bin_ids = $_POST['from_bin_id'] ?? [];
        $to_bin_ids = $_POST['to_bin_id'] ?? [];
        $requested_qtys = $_POST['requested_qty'] ?? [];

        if ($from_warehouse_id <= 0 || $to_warehouse_id <= 0) {
            set_flash_message('danger', 'Vui lòng chọn Kho xuất phát và Kho tiếp nhận!');
        } elseif ($from_warehouse_id === $to_warehouse_id) {
            set_flash_message('danger', 'Kho xuất phát và Kho tiếp nhận không được trùng nhau!');
        } elseif (empty($product_ids)) {
            set_flash_message('danger', 'Vui lòng thêm ít nhất một sản phẩm cần chuyển!');
        } else {
            try {
                $pdo->beginTransaction();

                // 1. Sinh mã chuyển kho duy nhất (TF-YYYYMMDD-XXXX)
                $date_str = date('Ymd');
                $random_suffix = sprintf('%04d', rand(1, 9999));
                $transfer_code = 'TF-' . $date_str . '-' . $random_suffix;

                // 2. Tạo đơn chuyển kho trong `transfer_orders` (status='pending')
                $stmt = $pdo->prepare("
                    INSERT INTO transfer_orders (transfer_code, from_warehouse_id, to_warehouse_id, created_by, status) 
                    VALUES (?, ?, ?, ?, 'pending')
                ");
                $stmt->execute([
                    $transfer_code, 
                    $from_warehouse_id, 
                    $to_warehouse_id, 
                    $_SESSION['admin']['admin_id']
                ]);
                $transfer_id = $pdo->lastInsertId();

                // 3. Thêm các dòng sản phẩm vào `transfer_items`
                $insert_item = $pdo->prepare("
                    INSERT INTO transfer_items (transfer_id, product_id, batch_id, from_bin_id, to_bin_id, requested_qty, dispatched_qty, received_qty, qc_status) 
                    VALUES (?, ?, ?, ?, ?, ?, 0, 0, 'pending')
                ");

                for ($i = 0; $i < count($product_ids); $i++) {
                    $p_id = intval($product_ids[$i]);
                    $b_id = intval($batch_ids[$i]);
                    $from_b_id = intval($from_bin_ids[$i]);
                    $to_b_id = intval($to_bin_ids[$i]);
                    $req_qty = intval($requested_qtys[$i]);

                    if ($p_id <= 0 || $b_id <= 0 || $from_b_id <= 0 || $to_b_id <= 0 || $req_qty <= 0) {
                        throw new Exception("Thông tin dòng sản phẩm thứ " . ($i + 1) . " không hợp lệ!");
                    }

                    // Kiểm tra xem vị trí nguồn có đủ hàng tồn để yêu cầu chuyển không
                    $check_stock = $pdo->prepare("
                        SELECT actual_quantity 
                        FROM warehouse_inventory 
                        WHERE warehouse_id = ? AND product_id = ? AND batch_id = ? AND bin_id = ?
                    ");
                    $check_stock->execute([$from_warehouse_id, $p_id, $b_id, $from_b_id]);
                    $available = $check_stock->fetchColumn();

                    if ($available === false || $available < $req_qty) {
                        throw new Exception("Số lượng sản phẩm yêu cầu chuyển tại dòng " . ($i + 1) . " vượt quá tồn kho khả dụng (" . ($available ?: 0) . " sản phẩm).");
                    }

                    $insert_item->execute([
                        $transfer_id,
                        $p_id,
                        $b_id,
                        $from_b_id,
                        $to_b_id,
                        $req_qty
                    ]);
                }

                $pdo->commit();
                set_flash_message('success', 'Tạo lệnh chuyển kho thành công! Mã lệnh: ' . $transfer_code);
                redirect('transfers.php?action=view&id=' . $transfer_id);

            } catch (Exception $e) {
                $pdo->rollBack();
                set_flash_message('danger', 'Lỗi tạo lệnh chuyển kho: ' . $e->getMessage());
                redirect('logistics.php?tab=transfer');
            }
        }
        redirect('logistics.php?tab=transfer');
    }

    // 4. Xác nhận nhập kho QC (Tab 3)
    if ($action_post === 'receive_qc') {
        $transfer_id = intval($_POST['transfer_id'] ?? 0);
        if ($transfer_id <= 0) {
            set_flash_message('danger', 'Lệnh chuyển kho không hợp lệ!');
            redirect('logistics.php?tab=qc');
        }

        try {
            $pdo->beginTransaction();

            // 1. Lấy thông tin chung lệnh chuyển kho
            $stmt = $pdo->prepare("SELECT * FROM transfer_orders WHERE transfer_id = ? FOR UPDATE");
            $stmt->execute([$transfer_id]);
            $order = $stmt->fetch();

            if (!$order) {
                throw new Exception("Không tìm thấy lệnh chuyển kho!");
            }
            if ($order['status'] !== 'in_transit') {
                throw new Exception("Lệnh chuyển kho này đang không ở trạng thái vận chuyển để có thể tiếp nhận!");
            }

            // 2. Lấy thông tin các items
            $stmt = $pdo->prepare("SELECT * FROM transfer_items WHERE transfer_id = ?");
            $stmt->execute([$transfer_id]);
            $items = $stmt->fetchAll();

            $received_qtys = $_POST['received_qty'] ?? [];
            $qc_statuses = $_POST['qc_status'] ?? [];
            $notes_array = $_POST['notes'] ?? [];

            foreach ($items as $item) {
                $item_id = $item['transfer_item_id'];
                $notes = sanitize($notes_array[$item_id] ?? '');
                $dispatched_qty = intval($item['dispatched_qty']);

                // Đọc số lượng thực nhận từ client, giới hạn từ 0 -> dispatched_qty
                $rec_qty = min($dispatched_qty, max(0, intval($received_qtys[$item_id] ?? $dispatched_qty)));

                // Xác định trạng thái QC từ user input
                $qc_status = sanitize($qc_statuses[$item_id] ?? '');
                if ($qc_status !== 'passed' && $qc_status !== 'failed') {
                    throw new Exception("Vui lòng chọn kết quả QC cho tất cả sản phẩm!");
                }

                // Tăng tồn kho nhận cho số lượng thực nhận > 0
                if ($rec_qty > 0) {
                    // Kiểm tra xem đã có bản ghi tồn kho tương tự ở kho đích chưa
                    $inv_stmt = $pdo->prepare("
                        SELECT inventory_id 
                        FROM warehouse_inventory 
                        WHERE warehouse_id = ? AND product_id = ? AND batch_id = ? AND bin_id = ?
                    ");
                    $inv_stmt->execute([
                        $order['to_warehouse_id'],
                        $item['product_id'],
                        $item['batch_id'],
                        $item['to_bin_id']
                    ]);
                    $inventory_id = $inv_stmt->fetchColumn();

                    if ($inventory_id) {
                        $update_inv = $pdo->prepare("
                            UPDATE warehouse_inventory 
                            SET actual_quantity = actual_quantity + ? 
                            WHERE inventory_id = ?
                        ");
                        $update_inv->execute([$rec_qty, $inventory_id]);
                    } else {
                        $insert_inv = $pdo->prepare("
                            INSERT INTO warehouse_inventory (warehouse_id, product_id, batch_id, bin_id, actual_quantity, safety_stock_level) 
                            VALUES (?, ?, ?, ?, ?, 0)
                        ");
                        $insert_inv->execute([
                            $order['to_warehouse_id'],
                            $item['product_id'],
                            $item['batch_id'],
                            $item['to_bin_id'],
                            $rec_qty
                        ]);
                    }
                }

                // Xử lý ghi nhận tổn thất (Loss) và cập nhật dòng transfer_items
                $total_lost_qty = $dispatched_qty - $rec_qty;

                if ($total_lost_qty > 0) {
                    // Đọc từ 2 checkbox
                    $is_transit = isset($_POST['loss_type_transit'][$item_id]);
                    $is_qc = isset($_POST['loss_type_qc'][$item_id]);

                    $selected_types = [];
                    if ($is_transit) $selected_types[] = 'lost';
                    if ($is_qc) $selected_types[] = 'damaged';

                    // Fallback phòng thủ nếu không có checkbox nào được tick
                    if (empty($selected_types)) {
                        $selected_types[] = ($qc_status === 'passed') ? 'lost' : 'damaged';
                    }

                    $num_types = count($selected_types);

                    $loss_stmt = $pdo->prepare("
                        INSERT INTO inventory_losses (transfer_item_id, batch_id, lost_quantity, loss_type, notes) 
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    if ($num_types === 1) {
                        // Chỉ có 1 loại loss
                        $l_type = $selected_types[0];
                        $default_notes = ($l_type === 'lost') ? 'Hư hỏng vận chuyển' : 'Hư hỏng kiểm định';
                        $loss_stmt->execute([$item_id, $item['batch_id'], $total_lost_qty, $l_type, $notes ?: $default_notes]);
                    } else {
                        // Chọn cả 2 loại loss: Chia đôi số lượng
                        $qty1 = ceil($total_lost_qty / 2);
                        $qty2 = $total_lost_qty - $qty1;

                        // Chèn loại 1: lost
                        $loss_stmt->execute([$item_id, $item['batch_id'], $qty1, 'lost', $notes ?: 'Hư hỏng vận chuyển']);

                        // Chèn loại 2: damaged (nếu > 0)
                        if ($qty2 > 0) {
                            $loss_stmt->execute([$item_id, $item['batch_id'], $qty2, 'damaged', $notes ?: 'Hư hỏng kiểm định']);
                        }
                    }
                }

                // Cập nhật dòng item với thực nhận và qc_status
                $update_item = $pdo->prepare("
                    UPDATE transfer_items 
                    SET received_qty = ?, qc_status = ? 
                    WHERE transfer_item_id = ?
                ");
                $update_item->execute([$rec_qty, $qc_status, $item_id]);
            }

            // Cập nhật trạng thái lệnh thành 'completed'
            $update_order = $pdo->prepare("UPDATE transfer_orders SET status = 'completed' WHERE transfer_id = ?");
            $update_order->execute([$transfer_id]);

            $pdo->commit();
            set_flash_message('success', 'Kiểm nhận QC và Nhập kho thành công! Trạng thái lệnh đã hoàn thành.');
            redirect('transfers.php?action=view&id=' . $transfer_id);

        } catch (Exception $e) {
            $pdo->rollBack();
            set_flash_message('danger', 'Lỗi kiểm nhận QC: ' . $e->getMessage());
            redirect('logistics.php?tab=qc&action=process&id=' . $transfer_id);
        }
    }
}

// ==================== TRUY VẤN DỮ LIỆU CÁC TAB ====================

// --- DATA TAB 1: QUẢN LÝ LÔ HÀNG ---
$products_list = [];
try {
    $products_list = $pdo->query("SELECT product_id, product_name, unit FROM products WHERE status = 'active' ORDER BY product_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi lấy danh sách sản phẩm: " . $e->getMessage());
}

$search_batch = trim($_GET['search_batch'] ?? '');
$filter_product = intval($_GET['product_id'] ?? 0);
$filter_status = trim($_GET['status'] ?? '');
$filter_expiry = trim($_GET['expiry'] ?? '');
$filter_sort = trim($_GET['sort'] ?? 'expiry_asc');

$where_batch = ["1=1"];
$params_batch = [];

if (!empty($search_batch)) {
    $where_batch[] = "(pb.batch_number LIKE ? OR p.product_name LIKE ?)";
    $params_batch[] = "%$search_batch%";
    $params_batch[] = "%$search_batch%";
}
if ($filter_product > 0) {
    $where_batch[] = "pb.product_id = ?";
    $params_batch[] = $filter_product;
}
if ($filter_status !== '') {
    $where_batch[] = "pb.status = ?";
    $params_batch[] = $filter_status;
}
if ($filter_expiry === 'valid') {
    $where_batch[] = "pb.expiry_date >= CURDATE()";
} elseif ($filter_expiry === 'near_expiry') {
    $where_batch[] = "pb.expiry_date >= CURDATE() AND pb.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 3 MONTH)";
} elseif ($filter_expiry === 'expired') {
    $where_batch[] = "pb.expiry_date < CURDATE()";
}

$where_batch_sql = implode(" AND ", $where_batch);

$sort_sql = "pb.expiry_date ASC";
if ($filter_sort === 'expiry_desc') {
    $sort_sql = "pb.expiry_date DESC";
} elseif ($filter_sort === 'name_asc') {
    $sort_sql = "p.product_name ASC";
} elseif ($filter_sort === 'batch_asc') {
    $sort_sql = "pb.batch_number ASC";
}

// 1. Phân trang Tab 1
try {
    $count_stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM product_batches pb 
        JOIN products p ON pb.product_id = p.product_id 
        WHERE $where_batch_sql
    ");
    $count_stmt->execute($params_batch);
    $total_batch_rows = intval($count_stmt->fetchColumn());
} catch (PDOException $e) {
    die("Lỗi đếm số lô hàng: " . $e->getMessage());
}

$page_batch = max(1, intval($_GET['page_batch'] ?? 1));
$limit_batch = 10;
$total_pages_batch = ceil($total_batch_rows / $limit_batch);
if ($page_batch > $total_pages_batch && $total_pages_batch > 0) $page_batch = $total_pages_batch;
$offset_batch = ($page_batch - 1) * $limit_batch;

// 2. Lấy danh sách lô hàng
$batches = [];
try {
    $query_batch = "
        SELECT pb.*, p.product_name, p.unit,
               COALESCE(SUM(wi.actual_quantity), 0) AS total_stock,
               GROUP_CONCAT(CONCAT(w.warehouse_name, '::', wi.actual_quantity) ORDER BY w.warehouse_name ASC SEPARATOR '||') AS distributions
        FROM product_batches pb 
        JOIN products p ON pb.product_id = p.product_id 
        LEFT JOIN warehouse_inventory wi ON pb.batch_id = wi.batch_id
        LEFT JOIN warehouses w ON wi.warehouse_id = w.warehouse_id
        WHERE $where_batch_sql
        GROUP BY pb.batch_id
        ORDER BY $sort_sql
        LIMIT $limit_batch OFFSET $offset_batch
    ";
    $stmt = $pdo->prepare($query_batch);
    $stmt->execute($params_batch);
    $batches = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi lấy danh sách lô hàng: " . $e->getMessage());
}

// Cảnh báo lô sắp hết hạn trong 3 tháng tới
$expiring_batches = [];
try {
    $expiring_stmt = $pdo->query("
        SELECT pb.*, p.product_name 
        FROM product_batches pb 
        JOIN products p ON pb.product_id = p.product_id 
        WHERE pb.expiry_date >= CURDATE() AND pb.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 3 MONTH) AND pb.status != 'blocked'
        ORDER BY pb.expiry_date ASC
    ");
    $expiring_batches = $expiring_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi lấy cảnh báo lô hàng: " . $e->getMessage());
}


// --- DATA TAB 2: TẠO LỆNH CHUYỂN ---
$from_warehouses = [];
$to_warehouses = [];
$all_bins = [];
$inventory_data = [];

try {
    $from_warehouses = $pdo->query("SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $to_warehouses = $pdo->query("SELECT warehouse_id, warehouse_name FROM warehouses WHERE warehouse_type = 'branch' ORDER BY warehouse_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $all_bins = $pdo->query("SELECT bin_id, warehouse_id, zone_name FROM warehouse_bins ORDER BY zone_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $inventory_data = $pdo->query("
        SELECT 
            wi.warehouse_id,
            wi.product_id,
            p.product_name,
            p.unit,
            wi.batch_id,
            pb.batch_number,
            wi.bin_id,
            wb.zone_name,
            wi.actual_quantity
        FROM warehouse_inventory wi
        JOIN products p ON wi.product_id = p.product_id
        JOIN product_batches pb ON wi.batch_id = pb.batch_id
        JOIN warehouse_bins wb ON wi.bin_id = wb.bin_id
        WHERE wi.actual_quantity > 0
        ORDER BY p.product_name ASC, pb.expiry_date ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi lấy thông tin chuyển kho: " . $e->getMessage());
}


// --- DATA TAB 3: NHẬP KHO QC ---
$pending_qc_transfers = [];
$process_order = null;
$process_items = [];

if ($active_tab === 'qc') {
    if ($action === 'process' && $id > 0) {
        // Chi tiết lệnh cần nhận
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
                WHERE to_ord.transfer_id = ? AND to_ord.status = 'in_transit'
            ");
            $stmt->execute([$id]);
            $process_order = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$process_order) {
                set_flash_message('danger', 'Không tìm thấy lệnh chuyển kho đang vận chuyển yêu cầu!');
                redirect('logistics.php?tab=qc');
            }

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
            $process_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            die("Lỗi lấy thông tin chi tiết QC: " . $e->getMessage());
        }
    } else {
        // Danh sách lệnh chuyển đang vận chuyển (in_transit)
        // 1. Phân trang Danh sách lệnh chờ QC
        try {
            $count_stmt = $pdo->query("SELECT COUNT(*) FROM transfer_orders WHERE status = 'in_transit'");
            $total_qc_rows = intval($count_stmt->fetchColumn());
        } catch (PDOException $e) {
            die("Lỗi đếm số lệnh chờ QC: " . $e->getMessage());
        }

        $page_qc = max(1, intval($_GET['page_qc'] ?? 1));
        $limit_qc = 10;
        $total_pages_qc = ceil($total_qc_rows / $limit_qc);
        if ($page_qc > $total_pages_qc && $total_pages_qc > 0) $page_qc = $total_pages_qc;
        $offset_qc = ($page_qc - 1) * $limit_qc;

        try {
            $list_stmt = $pdo->prepare("
                SELECT to_ord.*, 
                       w_from.warehouse_name AS from_warehouse, 
                       w_to.warehouse_name AS to_warehouse,
                       a.full_name AS creator
                FROM transfer_orders to_ord
                JOIN warehouses w_from ON to_ord.from_warehouse_id = w_from.warehouse_id
                JOIN warehouses w_to ON to_ord.to_warehouse_id = w_to.warehouse_id
                JOIN admins a ON to_ord.created_by = a.admin_id
                WHERE to_ord.status = 'in_transit'
                ORDER BY to_ord.created_date ASC
                LIMIT $limit_qc OFFSET $offset_qc
            ");
            $list_stmt->execute();
            $pending_qc_transfers = $list_stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            die("Lỗi truy vấn danh sách QC: " . $e->getMessage());
        }
    }
}

// Hàm sinh URL phân trang Tab 1
function get_batch_pagination_url($page_num) {
    $params = $_GET;
    unset($params['action']);
    unset($params['id']);
    $params['page_batch'] = $page_num;
    $params['tab'] = 'batch';
    return 'logistics.php?' . http_build_query($params);
}

// Hàm sinh URL phân trang Tab 3
function get_qc_pagination_url($page_num) {
    $params = $_GET;
    unset($params['action']);
    unset($params['id']);
    $params['page_qc'] = $page_num;
    $params['tab'] = 'qc';
    return 'logistics.php?' . http_build_query($params);
}

include 'header.php';
?>

<!-- Custom CSS chuyên biệt cho giao diện Logistics Navy -->
<style>
    .modern-card {
        background-color: #ffffff;
        border-radius: 12px !important;
        border: 1px solid #eef1f6;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03) !important;
        padding: 24px;
    }
    
    .table-clean th {
        border-top: none;
        border-left: none;
        border-right: none;
        border-bottom: 2px solid #eef1f6;
        padding: 16px 12px;
        font-weight: 600;
        text-transform: uppercase;
        font-size: 0.8rem;
        letter-spacing: 0.5px;
        color: #475569;
        background-color: #f8fafc;
    }
    
    .table-clean td {
        padding: 16px 12px;
        border-top: none;
        border-left: none;
        border-right: none;
        border-bottom: 1px solid #f1f3f7;
    }

    .btn-create-item {
        background: linear-gradient(135deg, #1e3a5f 0%, #0f1e36 100%) !important;
        color: #ffffff !important;
        border: 1px solid #1e3a5f !important;
        border-radius: 20px !important;
        padding: 8px 24px !important;
        font-weight: 700 !important;
        transition: all 0.25s ease !important;
        box-shadow: 0 4px 12px rgba(30, 58, 95, 0.18) !important;
    }
    .btn-create-item:hover {
        transform: translateY(-2px) !important;
        box-shadow: 0 6px 18px rgba(30, 58, 95, 0.3) !important;
        color: #ffffff !important;
    }

    .btn-search {
        background-color: #1e3a5f !important;
        color: #ffffff !important;
        border: 1px solid #1e3a5f !important;
        border-radius: 20px !important;
        font-weight: 600 !important;
        height: 38px !important;
        padding: 0 20px !important;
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
        height: 38px !important;
        padding: 0 16px !important;
    }
    .btn-reset:hover {
        background-color: #f8fafc !important;
        color: #1e293b !important;
    }

    .custom-filter-input {
        border: 1px solid #cbd5e1 !important;
        border-radius: 20px !important;
        background-color: #f8fafc !important;
        height: 38px !important;
        font-size: 0.9rem !important;
        transition: all 0.3s ease !important;
    }
    .custom-filter-input:focus {
        border-color: #1e3a5f !important;
        box-shadow: 0 0 0 3px rgba(30, 58, 95, 0.15) !important;
        background-color: #ffffff !important;
    }

    .tab-custom-link {
        transition: all 0.2s ease;
        border-bottom: 3px solid transparent !important;
    }
    .tab-custom-link.active {
        color: #1e3a5f !important;
        border-bottom-color: #1e3a5f !important;
    }

    .btn-action-edit {
        background-color: #ffffff !important;
        color: #ffc107 !important;
        border: 1px solid #ffeeba !important;
        border-radius: 50% !important;
        width: 36px !important;
        height: 36px !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1) !important;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02) !important;
        text-decoration: none !important;
    }
    .btn-action-edit:hover {
        background-color: #ffc107 !important;
        color: #000000 !important;
        border-color: #ffc107 !important;
        transform: translateY(-2px) !important;
        box-shadow: 0 4px 8px rgba(255, 193, 7, 0.2) !important;
    }

    .btn-action-delete {
        background-color: #ffffff !important;
        color: #dc3545 !important;
        border: 1px solid #fecaca !important;
        border-radius: 50% !important;
        width: 36px !important;
        height: 36px !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1) !important;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02) !important;
        text-decoration: none !important;
    }
    .btn-action-delete:hover {
        background-color: #dc3545 !important;
        color: #ffffff !important;
        border-color: #dc3545 !important;
        transform: translateY(-2px) !important;
        box-shadow: 0 4px 8px rgba(220, 53, 69, 0.25) !important;
    }

    .pagination .page-link {
        color: #1e3a5f !important;
        border-color: #dee2e6 !important;
        box-shadow: none !important;
        font-weight: 500;
        transition: all 0.2s ease;
    }
    .pagination .page-link:hover {
        background-color: rgba(30, 58, 95, 0.08) !important;
        color: #152c47 !important;
        border-color: #dee2e6 !important;
    }
    .pagination .page-item.active .page-link {
        background-color: #1e3a5f !important;
        border-color: #1e3a5f !important;
        color: #ffffff !important;
    }

    .btn-modal-save {
        background-color: #1e3a5f !important;
        color: #ffffff !important;
        border: 1px solid #1e3a5f !important;
        border-radius: 20px !important;
        font-weight: 600 !important;
        padding: 8px 24px !important;
    }
    .btn-modal-close {
        background-color: #ffffff !important;
        color: #475569 !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 20px !important;
        font-weight: 600 !important;
        padding: 8px 24px !important;
    }

    .alert-premium-warning {
        background-color: #fffbeb;
        border: 1px solid #fde68a;
        color: #b45309;
        border-radius: 12px;
    }
</style>

<div class="row mb-4 align-items-center">
    <div class="col-md-8 col-12">
        <h3 class="fw-bold text-dark mb-1">
            <?php if ($active_tab === 'batch'): ?>
                <i class="bi bi-box-seam me-2 text-primary"></i>
                Quản lý lô hàng
            <?php elseif ($active_tab === 'transfer'): ?>
                <i class="bi bi-truck me-2 text-primary"></i>
                Tạo lệnh chuyển kho
            <?php else: ?>
                <i class="bi bi-shield-check me-2 text-primary"></i>
                Nhập kho kiểm định QC
            <?php endif; ?>
        </h3>
        <p class="text-muted mb-0" style="font-size: 0.92rem;">
            <?php if ($active_tab === 'batch'): ?>
                💡 Quản lý thông tin các lô hàng sản xuất, thời hạn sử dụng và phân phối tồn kho chi tiết.
            <?php elseif ($active_tab === 'transfer'): ?>
                💡 Khởi tạo yêu cầu luân chuyển hàng hóa dược phẩm nội bộ giữa các kho hàng trong chuỗi.
            <?php else: ?>
                💡 Thực hiện kiểm nhận chất lượng sản phẩm (QC Passed / Failed) trước khi chính thức ghi tăng tồn kho đích.
            <?php endif; ?>
        </p>
    </div>
</div>

<div class="tab-content" id="logisticsTabsContent">
    
    <!-- ==================== TAB 1: QUẢN LÝ LÔ HÀNG ==================== -->
    <div class="tab-pane fade <?php echo $active_tab === 'batch' ? 'show active' : ''; ?>" id="batch-pane" role="tabpanel" aria-labelledby="batch-tab">
        
        <!-- Cảnh báo lô hàng sắp hết hạn (trong vòng 3 tháng) -->
        <?php if (!empty($expiring_batches)): ?>
            <div class="alert alert-premium-warning shadow-sm mb-4 p-4">
                <h5 class="fw-bold mb-2"><i class="bi bi-exclamation-triangle-fill me-2"></i>Cảnh báo: Có <?php echo count($expiring_batches); ?> lô hàng sắp hết hạn trong 3 tháng tới!</h5>
                <div style="max-height: 120px; overflow-y: auto;">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($expiring_batches as $eb): ?>
                            <?php 
                            $days_left = ceil((strtotime($eb['expiry_date']) - time()) / (60 * 60 * 24));
                            ?>
                            <li class="mb-1" style="font-size: 0.88rem;">
                                Sản phẩm: <strong class="text-dark"><?php echo sanitize($eb['product_name']); ?></strong> - Số lô: <span class="badge bg-secondary"><?php echo sanitize($eb['batch_number']); ?></span> - Hạn dùng: <strong class="text-danger"><?php echo date('d/m/Y', strtotime($eb['expiry_date'])); ?></strong> (Còn <?php echo $days_left; ?> ngày)
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h5 class="fw-bold text-dark mb-0"><i class="bi bi-list-task text-primary me-2"></i>Danh sách các lô hàng đang lưu trữ</h5>
            </div>
            <button class="btn btn-create-item fw-bold" data-bs-toggle="modal" data-bs-target="#addBatchModal">
                <i class="fa-solid fa-plus me-1"></i> Thêm lô mới
            </button>
        </div>

        <!-- Bộ lọc tìm kiếm -->
        <div class="card border-0 modern-card mb-4">
            <div class="card-body p-1">
                <form method="GET" action="logistics.php" class="row g-3 align-items-end">
                    <input type="hidden" name="tab" value="batch">
                    <div class="col-md-3 col-12">
                        <label for="search_batch" class="form-label fw-bold text-dark mb-1" style="font-size: 0.88rem;">Số lô / Tên SP:</label>
                        <input type="text" class="form-control custom-filter-input" id="search_batch" name="search_batch" value="<?php echo htmlspecialchars($search_batch); ?>" placeholder="Số lô hoặc tên sản phẩm...">
                    </div>
                    <div class="col-md-3 col-12">
                        <label for="product_id" class="form-label fw-bold text-dark mb-1" style="font-size: 0.88rem;">Sản phẩm:</label>
                        <select class="form-select custom-filter-input" id="product_id" name="product_id">
                            <option value="0">-- Tất cả sản phẩm --</option>
                            <?php foreach ($products_list as $p_opt): ?>
                                <option value="<?php echo $p_opt['product_id']; ?>" <?php echo $filter_product === $p_opt['product_id'] ? 'selected' : ''; ?>>
                                    <?php echo sanitize($p_opt['product_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 col-12">
                        <label for="status" class="form-label fw-bold text-dark mb-1" style="font-size: 0.88rem;">Trạng thái:</label>
                        <select class="form-select custom-filter-input" id="status" name="status">
                            <option value="">-- Tất cả --</option>
                            <option value="available" <?php echo $filter_status === 'available' ? 'selected' : ''; ?>>Khả dụng</option>
                            <option value="blocked" <?php echo $filter_status === 'blocked' ? 'selected' : ''; ?>>Bị khóa</option>
                        </select>
                    </div>
                    <div class="col-md-2 col-12">
                        <label for="sort" class="form-label fw-bold text-dark mb-1" style="font-size: 0.88rem;">Sắp xếp theo:</label>
                        <select class="form-select custom-filter-input" id="sort" name="sort">
                            <option value="expiry_asc" <?php echo $filter_sort === 'expiry_asc' ? 'selected' : ''; ?>>Hạn dùng tăng dần</option>
                            <option value="expiry_desc" <?php echo $filter_sort === 'expiry_desc' ? 'selected' : ''; ?>>Hạn dùng giảm dần</option>
                            <option value="name_asc" <?php echo $filter_sort === 'name_asc' ? 'selected' : ''; ?>>Tên sản phẩm A-Z</option>
                            <option value="batch_asc" <?php echo $filter_sort === 'batch_asc' ? 'selected' : ''; ?>>Số lô A-Z</option>
                        </select>
                    </div>
                    <div class="col-md-2 col-12 d-flex gap-2 justify-content-md-end">
                        <a href="logistics.php?tab=batch" class="btn btn-reset flex-grow-1 d-inline-flex align-items-center justify-content-center">Đặt lại</a>
                        <button type="submit" class="btn btn-search flex-grow-1">Tìm kiếm</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Bảng danh sách lô hàng -->
        <div class="card border-0 modern-card mb-4">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-clean table-hover align-middle mb-0" style="font-size: 0.9rem;">
                        <thead>
                            <tr class="text-muted">
                                <th style="width: 80px;" class="text-center">ID</th>
                                <th>Tên sản phẩm</th>
                                <th style="width: 130px;">Số lô</th>
                                <th style="width: 140px;">Ngày sản xuất</th>
                                <th style="width: 140px;">Hạn sử dụng</th>
                                <th style="width: 120px;" class="text-end">Tổng tồn</th>
                                <th style="width: 130px;" class="text-center">Trạng thái</th>
                                <th style="width: 130px;" class="text-center">Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($batches)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-5">
                                        <i class="bi bi-box-seam fs-2 d-block mb-3 text-secondary"></i>
                                        Không tìm thấy lô hàng nào phù hợp.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($batches as $b): ?>
                                    <?php 
                                    $has_stock = $b['total_stock'] > 0;
                                    
                                    // Quy chuẩn badge trạng thái
                                    $exp_timestamp = strtotime($b['expiry_date']);
                                    $now_timestamp = time();
                                    $three_months = 90 * 24 * 60 * 60;
                                    
                                    if ($b['status'] === 'blocked') {
                                        $status_badge = '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-10 px-2 py-1.5 fw-bold rounded-pill"><i class="bi bi-slash-circle me-1"></i> Bị khóa</span>';
                                    } elseif ($exp_timestamp < $now_timestamp) {
                                        $status_badge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-10 px-2 py-1.5 fw-bold rounded-pill"><i class="bi bi-x-circle me-1"></i> Hết hạn</span>';
                                    } elseif ($exp_timestamp <= ($now_timestamp + $three_months)) {
                                        $status_badge = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-10 px-2 py-1.5 fw-bold rounded-pill" style="color: #b45309 !important; background-color: #fffbeb !important;"><i class="bi bi-exclamation-circle me-1"></i> Cận hạn</span>';
                                    } else {
                                        $status_badge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-10 px-2 py-1.5 fw-bold rounded-pill"><i class="bi bi-check-circle me-1"></i> Khả dụng</span>';
                                    }
                                    ?>
                                    <tr>
                                        <td class="text-center fw-bold text-secondary">#<?php echo $b['batch_id']; ?></td>
                                        <td>
                                            <strong class="text-dark d-block"><?php echo sanitize($b['product_name']); ?></strong>
                                            <small class="text-muted d-block mt-0.5">Đơn vị: <?php echo sanitize($b['unit']); ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-primary border px-2 py-1.5 fw-bold"><?php echo sanitize($b['batch_number']); ?></span>
                                        </td>
                                        <td class="text-secondary"><?php echo $b['manufacturing_date'] ? date('d/m/Y', strtotime($b['manufacturing_date'])) : '-'; ?></td>
                                        <td class="fw-semibold <?php echo ($exp_timestamp < $now_timestamp) ? 'text-danger' : 'text-dark'; ?>"><?php echo date('d/m/Y', strtotime($b['expiry_date'])); ?></td>
                                        <td class="text-end fw-bold text-dark fs-6"><?php echo number_format($b['total_stock']); ?></td>
                                        <td class="text-center"><?php echo $status_badge; ?></td>
                                        <td class="text-center">
                                            <div class="d-inline-flex gap-2">
                                                <button class="btn-action-edit" data-bs-toggle="modal" data-bs-target="#editBatchModal<?php echo $b['batch_id']; ?>" title="Sửa lô">
                                                    <i class="fa-solid fa-pen" style="font-size: 0.82rem;"></i>
                                                </button>
                                                <a href="logistics.php?tab=batch&action=delete&id=<?php echo $b['batch_id']; ?>" 
                                                   class="btn-action-delete" 
                                                   onclick="return confirm('Bạn có chắc chắn muốn xóa lô này không? Lô chỉ có thể xóa khi chưa phát sinh tồn kho thực tế, lệnh vận chuyển hay hao hụt.');" 
                                                   title="Xóa lô">
                                                    <i class="fa-solid fa-trash" style="font-size: 0.82rem;"></i>
                                                </a>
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

        <!-- Phân trang Tab 1 -->
        <?php if ($total_pages_batch > 1): ?>
            <nav class="d-flex justify-content-center">
                <ul class="pagination pagination-sm">
                    <li class="page-item <?php echo ($page_batch <= 1) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="<?php echo get_batch_pagination_url($page_batch - 1); ?>" aria-label="Previous">&laquo;</a>
                    </li>
                    <?php for ($i = 1; $i <= $total_pages_batch; $i++): ?>
                        <li class="page-item <?php echo ($page_batch == $i) ? 'active' : ''; ?>">
                            <a class="page-link" href="<?php echo get_batch_pagination_url($i); ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php echo ($page_batch >= $total_pages_batch) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="<?php echo get_batch_pagination_url($page_batch + 1); ?>" aria-label="Next">&raquo;</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>

    </div>

    <!-- ==================== TAB 2: TẠO LỆNH CHUYỂN ==================== -->
    <div class="tab-pane fade <?php echo $active_tab === 'transfer' ? 'show active' : ''; ?>" id="transfer-pane" role="tabpanel" aria-labelledby="transfer-tab">
        
        <div class="card border-0 modern-card mb-4">
            <div class="card-header bg-white border-bottom-0 p-0 mb-3">
                <h5 class="fw-bold text-dark mb-0"><i class="bi bi-plus-circle-fill text-primary me-2"></i>Khởi tạo Lệnh chuyển kho nội bộ</h5>
            </div>
            <div class="card-body p-0">
                <form action="logistics.php?tab=transfer" method="POST" id="transferForm">
                    <input type="hidden" name="action_post" value="create_transfer">
                    
                    <div class="row mb-4">
                        <div class="col-md-6 mb-3">
                            <label for="from_warehouse_id" class="form-label fw-semibold">Kho xuất phát (From Warehouse) <span class="text-danger">*</span></label>
                            <select class="form-select border-primary" id="from_warehouse_id" name="from_warehouse_id" required>
                                <option value="">-- Chọn kho đi --</option>
                                <?php foreach ($from_warehouses as $wh): ?>
                                    <option value="<?php echo $wh['warehouse_id']; ?>"><?php echo sanitize($wh['warehouse_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="to_warehouse_id" class="form-label fw-semibold">Kho tiếp nhận (To Warehouse - Chỉ hiển thị Branch) <span class="text-danger">*</span></label>
                            <select class="form-select border-primary" id="to_warehouse_id" name="to_warehouse_id" required>
                                <option value="">-- Chọn kho đến --</option>
                                <?php foreach ($to_warehouses as $wh): ?>
                                    <option value="<?php echo $wh['warehouse_id']; ?>"><?php echo sanitize($wh['warehouse_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Bảng động thêm sản phẩm -->
                    <div class="card mb-4 bg-light">
                        <div class="card-header bg-white border-bottom-0 py-3 d-flex justify-content-between align-items-center">
                            <span class="fw-bold text-secondary" style="font-size: 0.9rem;">Danh sách dược phẩm luân chuyển</span>
                            <button type="button" class="btn btn-sm btn-primary fw-semibold" id="btnAddRow">
                                <i class="bi bi-plus-lg me-1"></i> Thêm dòng sản phẩm
                            </button>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-borderless bg-transparent mb-0 align-middle" id="itemsTable">
                                    <thead>
                                        <tr class="border-bottom text-muted" style="font-size: 0.85rem;">
                                            <th class="ps-3" style="width: 25%;">Tên sản phẩm</th>
                                            <th style="width: 18%;">Lô hàng</th>
                                            <th style="width: 20%;">Vị trí nguồn (From Bin)</th>
                                            <th style="width: 20%;">Vị trí đích (To Bin)</th>
                                            <th style="width: 12%;">Số lượng</th>
                                            <th style="width: 5%;" class="text-center">Xóa</th>
                                        </tr>
                                    </thead>
                                    <tbody id="itemsContainer">
                                        <!-- Dòng sản phẩm render qua JS -->
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Nút gửi yêu cầu -->
                    <div class="text-end">
                        <button type="submit" class="btn btn-create-item px-5 py-2.5 fw-semibold shadow-sm">
                            <i class="bi bi-save2 me-1"></i> Tạo lệnh chuyển kho
                        </button>
                    </div>

                </form>
            </div>
        </div>

    </div>

    <!-- ==================== TAB 3: NHẬP KHO QC ==================== -->
    <div class="tab-pane fade <?php echo $active_tab === 'qc' ? 'show active' : ''; ?>" id="qc-pane" role="tabpanel" aria-labelledby="qc-tab">
        
        <?php if ($action === 'process' && $process_order): ?>
            <!-- Form Kiểm Nhận QC chi tiết -->
            <div class="card border-0 modern-card mb-4">
                <div class="card-header bg-white border-bottom-0 p-0 mb-3 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold text-dark mb-0"><i class="bi bi-shield-check-fill text-primary me-2"></i>Chi tiết Kiểm nhận & Nhập kho QC</h5>
                    <a href="logistics.php?tab=qc" class="btn btn-sm btn-outline-secondary fw-bold rounded-pill px-3">
                        <i class="bi bi-arrow-left me-1"></i> Quay lại
                    </a>
                </div>
                
                <div class="card bg-light border-0 mb-4 p-3" style="border-radius: 8px;">
                    <div class="row text-center text-md-start">
                        <div class="col-md-3 mb-2 mb-md-0">
                            <span class="text-muted" style="font-size: 0.85rem;">Mã lệnh vận chuyển:</span>
                            <h5 class="fw-bold text-primary mb-0"><?php echo sanitize($process_order['transfer_code']); ?></h5>
                        </div>
                        <div class="col-md-3 mb-2 mb-md-0">
                            <span class="text-muted" style="font-size: 0.85rem;">Từ kho nguồn:</span>
                            <div class="fw-semibold text-dark"><?php echo sanitize($process_order['from_warehouse_name']); ?></div>
                        </div>
                        <div class="col-md-3 mb-2 mb-md-0">
                            <span class="text-muted" style="font-size: 0.85rem;">Đến kho tiếp nhận:</span>
                            <div class="fw-semibold text-dark"><?php echo sanitize($process_order['to_warehouse_name']); ?></div>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted" style="font-size: 0.85rem;">Ngày lập lệnh:</span>
                            <div class="fw-semibold text-dark"><?php echo format_datetime($process_order['created_date']); ?></div>
                        </div>
                    </div>
                </div>

                <form action="logistics.php?tab=qc" method="POST" id="qcForm">
                    <input type="hidden" name="action_post" value="receive_qc">
                    <input type="hidden" name="transfer_id" value="<?php echo $process_order['transfer_id']; ?>">
                    
                    <div class="table-responsive mb-4">
                        <table class="table table-clean align-middle mb-0" style="font-size: 0.88rem;">
                            <thead>
                                <tr class="text-muted">
                                    <th class="ps-3" style="width: 20%; min-width: 180px;">Sản phẩm / Số lô</th>
                                    <th style="width: 10%; min-width: 100px;">Kệ đích</th>
                                    <th class="text-center" style="width: 80px;">Đã xuất</th>
                                    <th class="text-center" style="width: 100px;">Thực nhận</th>
                                    <th class="text-center" style="width: 120px;">Kết quả QC</th>
                                    <th style="width: 260px;">Phân loại Loss</th>
                                    <th style="width: 350px; min-width: 300px;">Ghi chú lỗi / Lý do</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($process_items as $item): ?>
                                    <tr class="border-bottom qc-item-row" data-dispatched="<?php echo $item['dispatched_qty']; ?>" data-id="<?php echo $item['transfer_item_id']; ?>">
                                        <td class="ps-3">
                                            <strong class="text-dark"><?php echo sanitize($item['product_name']); ?></strong>
                                            <div class="text-muted" style="font-size: 0.76rem;">Số lô: <strong class="text-primary"><?php echo sanitize($item['batch_number']); ?></strong></div>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border px-2.5 py-1.5 fw-semibold"><i class="bi bi-geo-alt text-primary me-1"></i><?php echo sanitize($item['to_bin_name']); ?></span>
                                        </td>
                                        <td class="text-center fw-bold text-dark fs-5"><?php echo number_format($item['dispatched_qty']); ?></td>
                                        <td>
                                            <input type="number" class="form-control text-center fw-bold border-success input-received" 
                                                   name="received_qty[<?php echo $item['transfer_item_id']; ?>]" 
                                                   value="<?php echo $item['dispatched_qty']; ?>" min="0" max="<?php echo $item['dispatched_qty']; ?>" required
                                                   style="height: 38px;">
                                        </td>
                                        <td>
                                            <select class="form-select fw-semibold select-qc-status" name="qc_status[<?php echo $item['transfer_item_id']; ?>]" style="height: 38px;" required>
                                                <option value="" class="text-muted fw-bold" selected>-- Chọn --</option>
                                                <option value="passed" class="text-success fw-bold">PASSED</option>
                                                <option value="failed" class="text-danger fw-bold">FAILED</option>
                                            </select>
                                        </td>
                                        <td>
                                            <div class="loss-checkboxes-container" style="display: none;">
                                                <div class="form-check mb-1">
                                                    <input class="form-check-input chk-loss-transit" type="checkbox" 
                                                           name="loss_type_transit[<?php echo $item['transfer_item_id']; ?>]" 
                                                           value="lost" 
                                                           id="loss_transit_<?php echo $item['transfer_item_id']; ?>" disabled>
                                                    <label class="form-check-label text-dark fw-semibold" for="loss_transit_<?php echo $item['transfer_item_id']; ?>" style="font-size: 0.78rem; line-height: 1.3;">
                                                        Hư hỏng vận chuyển (đổ, vỡ, móp, thấm nước...)
                                                    </label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input chk-loss-qc" type="checkbox" 
                                                           name="loss_type_qc[<?php echo $item['transfer_item_id']; ?>]" 
                                                           value="damaged" 
                                                           id="loss_qc_<?php echo $item['transfer_item_id']; ?>" disabled>
                                                    <label class="form-check-label text-dark fw-semibold" for="loss_qc_<?php echo $item['transfer_item_id']; ?>" style="font-size: 0.78rem; line-height: 1.3;">
                                                        Hư hỏng kiểm định (hết hạn, sai thành phần, biến chất...)
                                                    </label>
                                                </div>
                                            </div>
                                            <span class="text-muted fst-italic no-loss-label" style="font-size: 0.85rem;">-- Không có loss --</span>
                                        </td>
                                        <td>
                                            <input type="text" class="form-control input-notes" 
                                                   name="notes[<?php echo $item['transfer_item_id']; ?>]" 
                                                   placeholder="Ghi chú nếu hao hụt hoặc kiểm định thất bại..."
                                                   style="height: 38px;">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="text-end">
                        <button type="submit" class="btn btn-create-item px-5 py-2.5 fw-bold shadow-sm">
                            <i class="bi bi-file-earmark-check me-1"></i> Xác nhận nhập kho & QC
                        </button>
                    </div>
                </form>
            </div>

            <script>
            document.addEventListener("DOMContentLoaded", function() {
                const rows = document.querySelectorAll(".qc-item-row");

                rows.forEach(row => {
                    const dispatched = parseInt(row.getAttribute("data-dispatched"));
                    const inputRec = row.querySelector(".input-received");
                    const selectQc = row.querySelector(".select-qc-status");
                    const checkboxesContainer = row.querySelector(".loss-checkboxes-container");
                    const noLossLabel = row.querySelector(".no-loss-label");
                    const chkTransit = row.querySelector(".chk-loss-transit");
                    const chkQc = row.querySelector(".chk-loss-qc");
                    const inputNotes = row.querySelector(".input-notes");

                    const suggestions = [
                        "",
                        "Vỡ/Đổ/Móp/Thấm nước",
                        "Hết hạn/Sai thành phần/Biến chất",
                        "Vỡ/Đổ/Móp/Thấm nước; Hết hạn/Sai thành phần/Biến chất"
                    ];

                    function updateNotesSuggestion() {
                        const isTransit = chkTransit.checked;
                        const isQc = chkQc.checked;
                        const currentNotes = inputNotes.value.trim();

                        if (suggestions.includes(currentNotes)) {
                            if (isTransit && isQc) {
                                inputNotes.value = "Vỡ/Đổ/Móp/Thấm nước; Hết hạn/Sai thành phần/Biến chất";
                            } else if (isTransit) {
                                inputNotes.value = "Vỡ/Đổ/Móp/Thấm nước";
                            } else if (isQc) {
                                inputNotes.value = "Hết hạn/Sai thành phần/Biến chất";
                            } else {
                                inputNotes.value = "";
                            }
                        }
                    }

                    if (chkTransit) chkTransit.addEventListener("change", updateNotesSuggestion);
                    if (chkQc) chkQc.addEventListener("change", updateNotesSuggestion);

                    function updateUiState() {
                        const recVal = parseInt(inputRec.value);
                        const isFailed = (selectQc.value === "failed");
                        const isLess = (!isNaN(recVal) && recVal < dispatched);
                        const showLoss = (isFailed || isLess);
                        
                        if (showLoss) {
                            if (checkboxesContainer) checkboxesContainer.style.display = "block";
                            if (noLossLabel) noLossLabel.style.display = "none";
                            if (chkTransit) chkTransit.disabled = false;
                            if (chkQc) chkQc.disabled = false;
                            
                            inputNotes.required = true;
                            inputNotes.placeholder = "Bắt buộc nhập lý do hao hụt hoặc kiểm định thất bại...";
                        } else {
                            if (checkboxesContainer) checkboxesContainer.style.display = "none";
                            if (noLossLabel) noLossLabel.style.display = "inline";
                            if (chkTransit) {
                                chkTransit.checked = false;
                                chkTransit.disabled = true;
                            }
                            if (chkQc) {
                                chkQc.checked = false;
                                chkQc.disabled = true;
                            }
                            
                            inputNotes.required = false;
                            inputNotes.placeholder = "Ghi chú nếu hao hụt...";
                            if (suggestions.includes(inputNotes.value.trim())) {
                                inputNotes.value = "";
                            }
                        }
                    }

                    // Lắng nghe thay đổi số lượng thực nhận
                    if (inputRec) {
                        inputRec.readOnly = false; // Luôn cho phép sửa trực tiếp ô Thực nhận

                        inputRec.addEventListener("input", function() {
                            let rawVal = this.value;
                            if (rawVal === "") {
                                updateUiState();
                                return;
                            }
                            
                            let recVal = parseInt(rawVal);
                            if (isNaN(recVal)) recVal = 0;
                            
                            if (recVal > dispatched) {
                                this.value = dispatched;
                                recVal = dispatched;
                            }
                            if (recVal < 0) {
                                this.value = 0;
                                recVal = 0;
                            }

                            updateUiState();
                        });

                        inputRec.addEventListener("blur", function() {
                            if (this.value === "") {
                                this.value = 0;
                                updateUiState();
                            }
                        });
                    }

                    // Lắng nghe thay đổi dropdown Kết quả QC
                    if (selectQc) {
                        selectQc.addEventListener("change", function() {
                            updateUiState();
                        });
                    }

                    // Khởi tạo trạng thái ban đầu
                    updateUiState();
                });

                // Xác định validation toàn form
                document.getElementById("qcForm").addEventListener("submit", function(e) {
                    let isValid = true;
                    rows.forEach(row => {
                        const selectQc = row.querySelector(".select-qc-status");
                        const qc = selectQc.value;
                        const dispatched = parseInt(row.getAttribute("data-dispatched"));
                        const rec = parseInt(row.querySelector(".input-received").value) || 0;
                        const chkTransit = row.querySelector(".chk-loss-transit");
                        const chkQc = row.querySelector(".chk-loss-qc");
                        const notes = row.querySelector(".input-notes");
                        
                        if (!qc) {
                            alert("Vui lòng chọn Kết quả QC cho tất cả các sản phẩm!");
                            selectQc.focus();
                            isValid = false;
                            return;
                        }

                        const isFailed = (qc === "failed");
                        const isLess = (rec < dispatched);
                        const hasLoss = (isFailed || isLess);

                        if (hasLoss) {
                            if (chkTransit && chkQc && !chkTransit.checked && !chkQc.checked) {
                                alert("Vui lòng chọn ít nhất một phân loại tổn thất (Hư hỏng vận chuyển hoặc Hư hỏng kiểm định)!");
                                chkTransit.focus();
                                isValid = false;
                            } else if (notes && !notes.value.trim()) {
                                alert("Bắt buộc phải nhập ghi chú/lý do!");
                                notes.focus();
                                isValid = false;
                            }
                        }
                    });

                    if (!isValid) {
                        e.preventDefault();
                    }
                });
            });
            </script>

        <?php else: ?>
            <!-- Danh sách lệnh đang vận chuyển chờ QC -->
            <div class="card border-0 modern-card mb-4">
                <div class="card-header bg-white border-bottom-0 p-0 mb-3">
                    <h5 class="fw-bold text-dark mb-0"><i class="bi bi-clock-history text-primary me-2"></i>Lệnh chuyển kho đang vận chuyển (In Transit)</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-clean table-hover align-middle mb-0" style="font-size: 0.9rem;">
                            <thead>
                                <tr class="text-muted">
                                    <th>Mã lệnh chuyển</th>
                                    <th>Từ kho nguồn</th>
                                    <th>Đến kho nhận tiếp</th>
                                    <th>Người tạo lệnh</th>
                                    <th>Ngày chuyển đi</th>
                                    <th class="text-center" style="width: 180px;">Kiểm định & Nhận</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($pending_qc_transfers)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-5">
                                            <i class="bi bi-truck-flatbed fs-2 d-block mb-3 text-secondary"></i>
                                            Hiện tại không có đơn chuyển hàng nào đang vận chuyển.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($pending_qc_transfers as $tf): ?>
                                        <tr>
                                            <td><strong class="text-primary"><?php echo sanitize($tf['transfer_code']); ?></strong></td>
                                            <td><?php echo sanitize($tf['from_warehouse']); ?></td>
                                            <td><?php echo sanitize($tf['to_warehouse']); ?></td>
                                            <td><?php echo sanitize($tf['creator']); ?></td>
                                            <td class="text-muted"><?php echo format_datetime($tf['created_date']); ?></td>
                                            <td class="text-center">
                                                <a href="logistics.php?tab=qc&action=process&id=<?php echo $tf['transfer_id']; ?>" class="btn btn-sm btn-success fw-bold px-3 rounded-pill">
                                                    <i class="bi bi-shield-fill-check me-1"></i> Nhập kho QC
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

            <!-- Phân trang Tab 3 -->
            <?php if ($total_pages_qc > 1): ?>
                <nav class="d-flex justify-content-center">
                    <ul class="pagination pagination-sm">
                        <li class="page-item <?php echo ($page_qc <= 1) ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo get_qc_pagination_url($page_qc - 1); ?>" aria-label="Previous">&laquo;</a>
                        </li>
                        <?php for ($i = 1; $i <= $total_pages_qc; $i++): ?>
                            <li class="page-item <?php echo ($page_qc == $i) ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo get_qc_pagination_url($i); ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo ($page_qc >= $total_pages_qc) ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo get_qc_pagination_url($page_qc + 1); ?>" aria-label="Next">&raquo;</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>

        <?php endif; ?>

    </div>
</div>


<!-- ==================== CÁC MODALS HỆ THỐNG ==================== -->

<!-- 1. MODAL THÊM LÔ MỚI -->
<div class="modal fade" id="addBatchModal" tabindex="-1" aria-labelledby="addBatchModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <form action="logistics.php?tab=batch" method="POST">
                <input type="hidden" name="action_post" value="add_batch">
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="addBatchModalLabel" style="color: #1e3a5f;">
                        <i class="bi bi-plus-circle me-2 text-primary"></i>
                        Thêm lô hàng mới
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="add_product_id" class="form-label fw-semibold">Sản phẩm dược <span class="text-danger">*</span></label>
                        <select class="form-select border-primary" id="add_product_id" name="product_id" required>
                            <option value="">-- Chọn sản phẩm --</option>
                            <?php foreach ($products_list as $p): ?>
                                <option value="<?php echo $p['product_id']; ?>"><?php echo sanitize($p['product_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="add_batch_number" class="form-label fw-semibold">Mã số lô (Batch Number) <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="add_batch_number" name="batch_number" required placeholder="Ví dụ: B-LC-9988">
                    </div>
                    <div class="row mb-3">
                        <div class="col-6">
                            <label for="add_manufacturing_date" class="form-label fw-semibold">Ngày sản xuất</label>
                            <input type="date" class="form-control" id="add_manufacturing_date" name="manufacturing_date">
                        </div>
                        <div class="col-6">
                            <label for="add_expiry_date" class="form-label fw-semibold">Ngày hết hạn <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="add_expiry_date" name="expiry_date" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label for="add_status" class="form-label fw-semibold">Trạng thái lô</label>
                        <select class="form-select" id="add_status" name="status">
                            <option value="available">Khả dụng (Available)</option>
                            <option value="blocked">Bị chặn/Khóa (Blocked)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-modal-save">Thêm lô hàng</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 2. MODALS SỬA LÔ HÀNG (LẶP THEO TỪNG BẢN GHI LÔ) -->
<?php foreach ($batches as $b): ?>
    <div class="modal fade" id="editBatchModal<?php echo $b['batch_id']; ?>" tabindex="-1" aria-labelledby="editBatchModalLabel<?php echo $b['batch_id']; ?>" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <form action="logistics.php?tab=batch&page_batch=<?php echo $page_batch; ?>&search_batch=<?php echo $search_batch; ?>&product_id=<?php echo $filter_product; ?>&status=<?php echo $filter_status; ?>&expiry=<?php echo $filter_expiry; ?>&sort=<?php echo $filter_sort; ?>" method="POST">
                    <input type="hidden" name="action_post" value="edit_batch">
                    <input type="hidden" name="batch_id" value="<?php echo $b['batch_id']; ?>">
                    <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                        <h5 class="modal-title fw-bold" id="editBatchModalLabel<?php echo $b['batch_id']; ?>" style="color: #1e3a5f;">
                            <i class="bi bi-pencil-square me-2 text-primary"></i>
                            Cập nhật lô hàng #<?php echo $b['batch_id']; ?>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label for="edit_product_id<?php echo $b['batch_id']; ?>" class="form-label fw-semibold">Sản phẩm dược <span class="text-danger">*</span></label>
                            <select class="form-select border-primary" id="edit_product_id<?php echo $b['batch_id']; ?>" name="product_id" required>
                                <?php foreach ($products_list as $p): ?>
                                    <option value="<?php echo $p['product_id']; ?>" <?php echo $p['product_id'] == $b['product_id'] ? 'selected' : ''; ?>>
                                        <?php echo sanitize($p['product_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="edit_batch_number<?php echo $b['batch_id']; ?>" class="form-label fw-semibold">Mã số lô (Batch Number) <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit_batch_number<?php echo $b['batch_id']; ?>" name="batch_number" value="<?php echo sanitize($b['batch_number']); ?>" required>
                        </div>
                        <div class="row mb-3">
                            <div class="col-6">
                                <label for="edit_manufacturing_date<?php echo $b['batch_id']; ?>" class="form-label fw-semibold">Ngày sản xuất</label>
                                <input type="date" class="form-control" id="edit_manufacturing_date<?php echo $b['batch_id']; ?>" name="manufacturing_date" value="<?php echo $b['manufacturing_date']; ?>">
                            </div>
                            <div class="col-6">
                                <label for="edit_expiry_date<?php echo $b['batch_id']; ?>" class="form-label fw-semibold">Ngày hết hạn <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="edit_expiry_date<?php echo $b['batch_id']; ?>" name="expiry_date" value="<?php echo $b['expiry_date']; ?>" required>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label for="edit_status<?php echo $b['batch_id']; ?>" class="form-label fw-semibold">Trạng thái lô</label>
                            <select class="form-select" id="edit_status<?php echo $b['batch_id']; ?>" name="status">
                                <option value="available" <?php echo $b['status'] === 'available' ? 'selected' : ''; ?>>Khả dụng (Available)</option>
                                <option value="blocked" <?php echo $b['status'] === 'blocked' ? 'selected' : ''; ?>>Bị chặn/Khóa (Blocked)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                        <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-modal-save">Cập nhật</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>


<!-- ==================== JAVASCRIPT ĐIỀU KHIỂN CHUYỂN KHO ĐỘNG (TAB 2) ==================== -->
<script>
    const inventoryData = <?php echo json_encode($inventory_data); ?>;
    const binsData = <?php echo json_encode($all_bins); ?>;
</script>

<script>
document.addEventListener("DOMContentLoaded", function() {
    const fromWhSelect = document.getElementById("from_warehouse_id");
    const toWhSelect = document.getElementById("to_warehouse_id");
    const itemsContainer = document.getElementById("itemsContainer");
    const btnAddRow = document.getElementById("btnAddRow");
    const transferForm = document.getElementById("transferForm");

    let rowCount = 0;

    // Đăng ký sự kiện thay đổi kho gửi/nhận
    fromWhSelect.addEventListener("change", resetRows);
    toWhSelect.addEventListener("change", function() {
        if (fromWhSelect.value === toWhSelect.value && toWhSelect.value !== "") {
            alert("Kho tiếp nhận không được trùng với kho xuất phát!");
            toWhSelect.value = "";
        }
        updateAllToBins();
    });

    function resetRows() {
        itemsContainer.innerHTML = "";
        rowCount = 0;
        if (fromWhSelect.value) {
            addRow();
        }
    }

    function addRow() {
        const fromWhId = fromWhSelect.value;
        if (!fromWhId) {
            alert("Vui lòng chọn Kho xuất phát trước khi thêm dòng!");
            return;
        }

        rowCount++;
        const rowId = `item-row-${rowCount}`;

        // Lấy danh sách sản phẩm độc nhất có trong kho nguồn đã chọn
        const whInventory = inventoryData.filter(item => item.warehouse_id == fromWhId);
        const uniqueProducts = [];
        const productMap = new Map();
        for (const item of whInventory) {
            if (!productMap.has(item.product_id)) {
                productMap.set(item.product_id, true);
                uniqueProducts.push({
                    product_id: item.product_id,
                    product_name: item.product_name,
                    unit: item.unit
                });
            }
        }

        // Tạo chuỗi option sản phẩm
        let productOptions = '<option value="">-- Chọn sản phẩm --</option>';
        uniqueProducts.forEach(p => {
            productOptions += `<option value="${p.product_id}">${p.product_name} (${p.unit})</option>`;
        });

        // Tạo chuỗi option vị trí đích (Bins của kho tiếp nhận)
        let toBinOptions = getToBinOptionsHtml();

        const tr = document.createElement("tr");
        tr.id = rowId;
        tr.className = "product-row border-bottom";
        tr.innerHTML = `
            <td class="ps-3">
                <select class="form-select product-select" name="product_id[]" required style="height: 38px;">
                    ${productOptions}
                </select>
            </td>
            <td>
                <select class="form-select batch-select" name="batch_id[]" required disabled style="height: 38px;">
                    <option value="">-- Chọn lô --</option>
                </select>
            </td>
            <td>
                <select class="form-select from-bin-select" name="from_bin_id[]" required disabled style="height: 38px;">
                    <option value="">-- Chọn vị trí --</option>
                </select>
                <div class="form-text text-success available-stock-text" style="font-size: 0.75rem;"></div>
            </td>
            <td>
                <select class="form-select to-bin-select" name="to_bin_id[]" required style="height: 38px;">
                    ${toBinOptions}
                </select>
            </td>
            <td>
                <input type="number" class="form-control qty-input" name="requested_qty[]" value="1" min="1" required disabled style="height: 38px;">
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-link text-danger btn-remove-row" style="height: 38px;"><i class="bi bi-trash3-fill fs-5"></i></button>
            </td>
        `;

        itemsContainer.appendChild(tr);

        // Đăng ký các sự kiện cho các select trong dòng mới
        const productSelect = tr.querySelector(".product-select");
        const batchSelect = tr.querySelector(".batch-select");
        const fromBinSelect = tr.querySelector(".from-bin-select");
        const qtyInput = tr.querySelector(".qty-input");
        const removeBtn = tr.querySelector(".btn-remove-row");

        productSelect.addEventListener("change", function() {
            const pId = this.value;
            batchSelect.innerHTML = '<option value="">-- Chọn lô --</option>';
            batchSelect.disabled = true;
            fromBinSelect.innerHTML = '<option value="">-- Chọn vị trí --</option>';
            fromBinSelect.disabled = true;
            qtyInput.disabled = true;
            tr.querySelector(".available-stock-text").innerText = "";

            if (!pId) return;

            // Lọc các lô hàng có sẵn của sản phẩm này tại kho nguồn
            const whProductBatches = whInventory.filter(item => item.product_id == pId);
            const uniqueBatches = [];
            const batchMap = new Map();
            for (const b of whProductBatches) {
                if (!batchMap.has(b.batch_id)) {
                    batchMap.set(b.batch_id, true);
                    uniqueBatches.push({
                        batch_id: b.batch_id,
                        batch_number: b.batch_number
                    });
                }
            }

            let batchOpts = '<option value="">-- Chọn lô --</option>';
            uniqueBatches.forEach(b => {
                batchOpts += `<option value="${b.batch_id}">${b.batch_number}</option>`;
            });
            batchSelect.innerHTML = batchOpts;
            batchSelect.disabled = false;
        });

        batchSelect.addEventListener("change", function() {
            const pId = productSelect.value;
            const bId = this.value;
            fromBinSelect.innerHTML = '<option value="">-- Chọn vị trí --</option>';
            fromBinSelect.disabled = true;
            qtyInput.disabled = true;
            tr.querySelector(".available-stock-text").innerText = "";

            if (!bId || !pId) return;

            // Lọc vị trí chứa lô hàng này
            const whProductBatchBins = whInventory.filter(item => item.product_id == pId && item.batch_id == bId);
            
            let binOpts = '<option value="">-- Chọn vị trí --</option>';
            whProductBatchBins.forEach(b => {
                binOpts += `<option value="${b.bin_id}" data-qty="${b.actual_quantity}">${b.zone_name}</option>`;
            });
            fromBinSelect.innerHTML = binOpts;
            fromBinSelect.disabled = false;
        });

        fromBinSelect.addEventListener("change", function() {
            const selectedOpt = this.options[this.selectedIndex];
            const stockText = tr.querySelector(".available-stock-text");
            
            if (!this.value) {
                qtyInput.disabled = true;
                stockText.innerText = "";
                return;
            }

            const maxQty = parseInt(selectedOpt.getAttribute("data-qty"));
            qtyInput.max = maxQty;
            qtyInput.disabled = false;
            stockText.innerText = `Sẵn có: ${maxQty}`;
            
            if (parseInt(qtyInput.value) > maxQty) {
                qtyInput.value = maxQty;
            }
        });

        qtyInput.addEventListener("input", function() {
            const maxQty = parseInt(this.max);
            if (parseInt(this.value) > maxQty) {
                alert(`Số lượng chuyển không được vượt quá số lượng tồn kho khả dụng (${maxQty})`);
                this.value = maxQty;
            }
        });

        removeBtn.addEventListener("click", function() {
            tr.remove();
        });
    }

    function getToBinOptionsHtml() {
        const toWhId = toWhSelect.value;
        let options = '<option value="">-- Chọn vị trí đích --</option>';
        if (toWhId) {
            const targetBins = binsData.filter(bin => bin.warehouse_id == toWhId);
            targetBins.forEach(bin => {
                options += `<option value="${bin.bin_id}">${bin.zone_name}</option>`;
            });
        }
        return options;
    }

    function updateAllToBins() {
        const selects = document.querySelectorAll(".to-bin-select");
        const optionsHtml = getToBinOptionsHtml();
        selects.forEach(select => {
            select.innerHTML = optionsHtml;
        });
    }

    btnAddRow.addEventListener("click", addRow);

    // Xử lý kiểm tra tính hợp lệ trước khi gửi form
    transferForm.addEventListener("submit", function(e) {
        if (!fromWhSelect.value || !toWhSelect.value) {
            alert("Vui lòng nhập đầy đủ thông tin Kho xuất phát và Kho tiếp nhận!");
            e.preventDefault();
            return;
        }

        const rows = document.querySelectorAll(".product-row");
        if (rows.length === 0) {
            alert("Lệnh chuyển kho phải có ít nhất 1 dòng sản phẩm!");
            e.preventDefault();
            return;
        }
    });
});
</script>

<?php
include 'footer.php';
?>
