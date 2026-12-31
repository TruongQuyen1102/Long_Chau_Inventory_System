<?php
require_once 'config.php';
require_login();

// --- AJAX API: LẤY DANH SÁCH BINS CỦA KHO ---
if (isset($_GET['action']) && $_GET['action'] === 'get_warehouse_bins') {
    $wh_id = intval($_GET['warehouse_id'] ?? 0);
    try {
        $stmt = $pdo->prepare("
            SELECT wb.bin_id, wb.zone_name, wb.capacity, COALESCE(SUM(wi.actual_quantity), 0) AS total_qty
            FROM warehouse_bins wb
            LEFT JOIN warehouse_inventory wi ON wb.bin_id = wi.bin_id
            WHERE wb.warehouse_id = ?
            GROUP BY wb.bin_id
            ORDER BY wb.zone_name ASC
        ");
        $stmt->execute([$wh_id]);
        $bins = $stmt->fetchAll(PDO::FETCH_ASSOC);
        header('Content-Type: application/json');
        echo json_encode($bins);
        exit;
    } catch (PDOException $e) {
        header('HTTP/1.1 500 Internal Server Error');
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}

// --- AJAX API: THỰC HIỆN ĐIỀU CHUYỂN KỆ NỘI BỘ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'move_bin') {
    header('Content-Type: application/json');
    
    $inventory_id = intval($_POST['inventory_id'] ?? 0);
    $to_bin_id = intval($_POST['to_bin_id'] ?? 0);
    $qty = intval($_POST['quantity'] ?? 0);
    $admin_id = $_SESSION['admin']['admin_id'] ?? 1;
    
    if ($inventory_id <= 0 || $to_bin_id <= 0 || $qty <= 0) {
        echo json_encode(['success' => false, 'error' => 'Dữ liệu điều chuyển không hợp lệ!']);
        exit;
    }
    
    try {
        $pdo->beginTransaction();
        
        // Lock the source inventory record
        $stmt = $pdo->prepare("SELECT * FROM warehouse_inventory WHERE inventory_id = ? FOR UPDATE");
        $stmt->execute([$inventory_id]);
        $inv = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$inv) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Không tìm thấy thông tin tồn kho hiện tại!']);
            exit;
        }
        
        $from_bin_id = $inv['bin_id'];
        $product_id = $inv['product_id'];
        $batch_id = $inv['batch_id'];
        $warehouse_id = $inv['warehouse_id'];
        $actual_qty = $inv['actual_quantity'];
        
        if ($to_bin_id === $from_bin_id) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Kệ đích phải khác kệ hiện tại của sản phẩm!']);
            exit;
        }
        
        if ($qty > $actual_qty) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Số lượng chuyển vượt quá số lượng tồn hiện có!']);
            exit;
        }
        
        // Verify destination bin belongs to the same warehouse
        $stmt_bin = $pdo->prepare("SELECT warehouse_id FROM warehouse_bins WHERE bin_id = ?");
        $stmt_bin->execute([$to_bin_id]);
        $bin_wh = $stmt_bin->fetchColumn();
        if ($bin_wh != $warehouse_id) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Kệ đích không thuộc cùng một kho với kệ nguồn!']);
            exit;
        }
        
        // 1. Trừ số lượng ở kệ nguồn
        $new_source_qty = $actual_qty - $qty;
        $stmt_update_source = $pdo->prepare("UPDATE warehouse_inventory SET actual_quantity = ? WHERE inventory_id = ?");
        $stmt_update_source->execute([$new_source_qty, $inventory_id]);
        
        // 2. Cộng số lượng vào kệ đích
        $stmt_dest = $pdo->prepare("
            SELECT inventory_id, actual_quantity 
            FROM warehouse_inventory 
            WHERE warehouse_id = ? AND product_id = ? AND batch_id = ? AND bin_id = ? 
            LIMIT 1
        ");
        $stmt_dest->execute([$warehouse_id, $product_id, $batch_id, $to_bin_id]);
        $dest_inv = $stmt_dest->fetch(PDO::FETCH_ASSOC);
        
        if ($dest_inv) {
            $new_dest_qty = $dest_inv['actual_quantity'] + $qty;
            $stmt_update_dest = $pdo->prepare("UPDATE warehouse_inventory SET actual_quantity = ? WHERE inventory_id = ?");
            $stmt_update_dest->execute([$new_dest_qty, $dest_inv['inventory_id']]);
        } else {
            $stmt_insert = $pdo->prepare("
                INSERT INTO warehouse_inventory (warehouse_id, product_id, batch_id, bin_id, actual_quantity, safety_stock_level) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt_insert->execute([$warehouse_id, $product_id, $batch_id, $to_bin_id, $qty, intval($inv['safety_stock_level'])]);
        }
        
        // 3. Ghi nhận lịch sử điều chuyển kệ nội bộ
        $stmt_move = $pdo->prepare("
            INSERT INTO internal_movements (warehouse_id, product_id, batch_id, from_bin_id, to_bin_id, quantity, performed_by, movement_date) 
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt_move->execute([$warehouse_id, $product_id, $batch_id, $from_bin_id, $to_bin_id, $qty, $admin_id]);
        
        $pdo->commit();
        echo json_encode(['success' => true]);
        exit;
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => 'Lỗi hệ thống: ' . $e->getMessage()]);
        exit;
    }
}

// --- AJAX API: THỰC HIỆN ĐIỀU CHUYỂN KỆ HÀNG LOẠT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'bulk_move_bin') {
    header('Content-Type: application/json');
    
    $to_bin_id = intval($_POST['to_bin_id'] ?? 0);
    $inventory_ids = $_POST['inventory_ids'] ?? [];
    $quantities = $_POST['quantities'] ?? [];
    $admin_id = $_SESSION['admin']['admin_id'] ?? 1;
    
    if ($to_bin_id <= 0 || empty($inventory_ids) || empty($quantities)) {
        echo json_encode(['success' => false, 'error' => 'Dữ liệu điều chuyển hàng loạt không hợp lệ!']);
        exit;
    }
    
    try {
        $pdo->beginTransaction();
        
        // Xác minh kệ đích tồn tại và lấy warehouse_id của kệ đích
        $stmt_bin = $pdo->prepare("SELECT warehouse_id FROM warehouse_bins WHERE bin_id = ?");
        $stmt_bin->execute([$to_bin_id]);
        $target_warehouse_id = $stmt_bin->fetchColumn();
        
        if (!$target_warehouse_id) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Không tìm thấy kệ đích trong hệ thống!']);
            exit;
        }
        
        foreach ($inventory_ids as $index => $inventory_id) {
            $inventory_id = intval($inventory_id);
            $qty = intval($quantities[$index] ?? 0);
            
            if ($inventory_id <= 0 || $qty <= 0) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'Thông số điều chuyển của một số mặt hàng không hợp lệ!']);
                exit;
            }
            
            // Lock and fetch current source inventory record
            $stmt = $pdo->prepare("SELECT * FROM warehouse_inventory WHERE inventory_id = ? FOR UPDATE");
            $stmt->execute([$inventory_id]);
            $inv = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$inv) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'Không tìm thấy thông tin tồn kho nguồn cho một số sản phẩm!']);
                exit;
            }
            
            $from_bin_id = $inv['bin_id'];
            $product_id = $inv['product_id'];
            $batch_id = $inv['batch_id'];
            $warehouse_id = $inv['warehouse_id'];
            $actual_qty = $inv['actual_quantity'];
            
            if ($to_bin_id === $from_bin_id) {
                continue; // Bỏ qua sản phẩm đã nằm sẵn ở kệ đích
            }
            
            if ($target_warehouse_id != $warehouse_id) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'Kệ đích không thuộc cùng một kho với một số sản phẩm được chọn!']);
                exit;
            }
            
            if ($qty > $actual_qty) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'Số lượng cần chuyển vượt quá số lượng tồn hiện có!']);
                exit;
            }
            
            // 1. Trừ số lượng ở kệ nguồn
            $new_source_qty = $actual_qty - $qty;
            $stmt_update_source = $pdo->prepare("UPDATE warehouse_inventory SET actual_quantity = ? WHERE inventory_id = ?");
            $stmt_update_source->execute([$new_source_qty, $inventory_id]);
            
            // 2. Cộng số lượng vào kệ đích
            $stmt_dest = $pdo->prepare("
                SELECT inventory_id, actual_quantity 
                FROM warehouse_inventory 
                WHERE warehouse_id = ? AND product_id = ? AND batch_id = ? AND bin_id = ? 
                LIMIT 1
            ");
            $stmt_dest->execute([$warehouse_id, $product_id, $batch_id, $to_bin_id]);
            $dest_inv = $stmt_dest->fetch(PDO::FETCH_ASSOC);
            
            if ($dest_inv) {
                $new_dest_qty = $dest_inv['actual_quantity'] + $qty;
                $stmt_update_dest = $pdo->prepare("UPDATE warehouse_inventory SET actual_quantity = ? WHERE inventory_id = ?");
                $stmt_update_dest->execute([$new_dest_qty, $dest_inv['inventory_id']]);
            } else {
                $stmt_insert = $pdo->prepare("
                    INSERT INTO warehouse_inventory (warehouse_id, product_id, batch_id, bin_id, actual_quantity, safety_stock_level) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt_insert->execute([$warehouse_id, $product_id, $batch_id, $to_bin_id, $qty, intval($inv['safety_stock_level'])]);
            }
            
            // 3. Ghi nhận lịch sử điều chuyển kệ nội bộ
            $stmt_move = $pdo->prepare("
                INSERT INTO internal_movements (warehouse_id, product_id, batch_id, from_bin_id, to_bin_id, quantity, performed_by, movement_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt_move->execute([$warehouse_id, $product_id, $batch_id, $from_bin_id, $to_bin_id, $qty, $admin_id]);
        }
        
        $pdo->commit();
        echo json_encode(['success' => true]);
        exit;
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => 'Lỗi hệ thống: ' . $e->getMessage()]);
        exit;
    }
}

// --- AJAX API: TỰ ĐỘNG PHÂN BỔ ĐỀU SẢN PHẨM GIỮA CÁC KỆ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'auto_balance_bins') {
    header('Content-Type: application/json');
    $warehouse_id = intval($_POST['warehouse_id'] ?? 0);
    $admin_id = $_SESSION['admin']['admin_id'] ?? 1;

    if ($warehouse_id <= 0) {
        echo json_encode(['success' => false, 'error' => 'Kho hàng không hợp lệ!']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // 1. Lấy danh sách kệ của kho
        $stmt_bins = $pdo->prepare("SELECT bin_id, zone_name, capacity FROM warehouse_bins WHERE warehouse_id = ?");
        $stmt_bins->execute([$warehouse_id]);
        $bins = $stmt_bins->fetchAll(PDO::FETCH_ASSOC);

        if (count($bins) < 2) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Kho hàng cần có ít nhất 2 kệ để phân bổ!']);
            exit;
        }

        // 2. Lấy danh sách tồn kho chi tiết đang có sản phẩm
        $stmt_inv = $pdo->prepare("
            SELECT inventory_id, bin_id, product_id, batch_id, actual_quantity, safety_stock_level
            FROM warehouse_inventory 
            WHERE warehouse_id = ? AND actual_quantity > 0
        ");
        $stmt_inv->execute([$warehouse_id]);
        $inventory_items = $stmt_inv->fetchAll(PDO::FETCH_ASSOC);

        // Tính tổng lượng sản phẩm hiện tại của từng kệ
        $bin_loads = [];
        foreach ($bins as $b) {
            $bin_loads[$b['bin_id']] = 0;
        }
        foreach ($inventory_items as $item) {
            $bin_loads[$item['bin_id']] += intval($item['actual_quantity']);
        }

        // Tính tổng lượng sản phẩm toàn kho và tổng sức chứa
        $total_load = array_sum($bin_loads);
        $total_capacity = 0;
        foreach ($bins as $b) {
            $total_capacity += intval($b['capacity'] ?? 1000);
        }

        if ($total_capacity <= 0) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Tổng sức chứa các kệ trong kho phải lớn hơn 0!']);
            exit;
        }

        if ($total_load <= 0) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Kho hàng hiện tại không có sản phẩm nào để phân bổ!']);
            exit;
        }

        // Tính tỷ lệ tải lượng mục tiêu
        $target_ratio = $total_load / $total_capacity;

        // Tính target load, deficit, excess cho từng kệ
        $excesses = []; // [bin_id => value]
        $deficits = []; // [bin_id => value]
        foreach ($bins as $b) {
            $bid = $b['bin_id'];
            $cap = intval($b['capacity'] ?? 1000);
            $target = $cap * $target_ratio;
            $current = $bin_loads[$bid];
            $diff = $current - $target;
            if ($diff > 0.5) {
                $excesses[$bid] = $diff;
            } elseif ($diff < -0.5) {
                $deficits[$bid] = abs($diff);
            }
        }

        $moves_summary = []; // Ghi lại các lệnh di chuyển thực tế

        // Vòng lặp phân bổ
        $max_iterations = 1000;
        $iteration = 0;
        while (!empty($excesses) && !empty($deficits) && $iteration < $max_iterations) {
            $iteration++;
            // Tìm kệ thừa nhiều nhất và kệ thiếu nhiều nhất
            arsort($excesses);
            arsort($deficits);

            reset($excesses);
            $src_id = key($excesses);
            $src_excess = current($excesses);

            reset($deficits);
            $dest_id = key($deficits);
            $dest_deficit = current($deficits);

            $move_amount = min($src_excess, $dest_deficit);
            if ($move_amount < 1) {
                break;
            }

            // Lấy các sản phẩm có thể chuyển từ kệ nguồn $src_id
            $src_items = [];
            foreach ($inventory_items as &$item) {
                if ($item['bin_id'] == $src_id && $item['actual_quantity'] > 0) {
                    $src_items[] = &$item;
                }
            }
            unset($item);

            if (empty($src_items)) {
                // Không còn sản phẩm để chuyển từ kệ nguồn này
                unset($excesses[$src_id]);
                continue;
            }

            // Greedy: Chuyển bớt sản phẩm từ kệ nguồn sang kệ đích
            $moved_in_step = 0;
            foreach ($src_items as &$src_item) {
                $qty_to_move = min($src_item['actual_quantity'], $move_amount - $moved_in_step);
                $qty_to_move = floor($qty_to_move); // Phải là số nguyên
                if ($qty_to_move <= 0) {
                    continue;
                }

                $pid = $src_item['product_id'];
                $bid = $src_item['batch_id'];
                $inv_id = $src_item['inventory_id'];

                // 1. Trừ kệ nguồn
                $src_item['actual_quantity'] -= $qty_to_move;
                $stmt_dec = $pdo->prepare("UPDATE warehouse_inventory SET actual_quantity = actual_quantity - ? WHERE inventory_id = ?");
                $stmt_dec->execute([$qty_to_move, $inv_id]);

                // 2. Cộng kệ đích
                $stmt_find_dest = $pdo->prepare("
                    SELECT inventory_id FROM warehouse_inventory 
                    WHERE warehouse_id = ? AND product_id = ? AND batch_id = ? AND bin_id = ? 
                    LIMIT 1
                ");
                $stmt_find_dest->execute([$warehouse_id, $pid, $bid, $dest_id]);
                $dest_inv_id = $stmt_find_dest->fetchColumn();

                if ($dest_inv_id) {
                    $stmt_inc = $pdo->prepare("UPDATE warehouse_inventory SET actual_quantity = actual_quantity + ? WHERE inventory_id = ?");
                    $stmt_inc->execute([$qty_to_move, $dest_inv_id]);
                } else {
                    $stmt_ins = $pdo->prepare("
                        INSERT INTO warehouse_inventory (warehouse_id, product_id, batch_id, bin_id, actual_quantity, safety_stock_level) 
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $stmt_ins->execute([$warehouse_id, $pid, $bid, $dest_id, $qty_to_move, intval($src_item['safety_stock_level'] ?? 0)]);
                }

                // 3. Ghi nhận nhật ký di chuyển
                $stmt_log = $pdo->prepare("
                    INSERT INTO internal_movements (warehouse_id, product_id, batch_id, from_bin_id, to_bin_id, quantity, performed_by, movement_date) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt_log->execute([$warehouse_id, $pid, $bid, $src_id, $dest_id, $qty_to_move, $admin_id]);

                // Lưu lại thông tin báo cáo
                $stmt_pname = $pdo->prepare("SELECT product_name FROM products WHERE product_id = ?");
                $stmt_pname->execute([$pid]);
                $p_name = $stmt_pname->fetchColumn();

                $stmt_bnum = $pdo->prepare("SELECT batch_number FROM product_batches WHERE batch_id = ?");
                $stmt_bnum->execute([$bid]);
                $b_num = $stmt_bnum->fetchColumn();

                $src_name = '';
                $dest_name = '';
                foreach ($bins as $bin) {
                    if ($bin['bin_id'] == $src_id) $src_name = $bin['zone_name'];
                    if ($bin['bin_id'] == $dest_id) $dest_name = $bin['zone_name'];
                }

                $moves_summary[] = [
                    'product_name' => $p_name,
                    'batch_number' => $b_num,
                    'from_bin' => $src_name,
                    'to_bin' => $dest_name,
                    'quantity' => $qty_to_move
                ];

                $moved_in_step += $qty_to_move;
                if ($moved_in_step >= $move_amount) {
                    break;
                }
            }
            unset($src_item);

            if ($moved_in_step <= 0) {
                // Không di chuyển được thêm, để tránh lặp vô hạn
                break;
            }

            // Cập nhật lại excess và deficit
            $excesses[$src_id] -= $moved_in_step;
            $deficits[$dest_id] -= $moved_in_step;

            if ($excesses[$src_id] < 1) unset($excesses[$src_id]);
            if ($deficits[$dest_id] < 1) unset($deficits[$dest_id]);
        }

        // Dọn dẹp các dòng tồn kho bằng 0 để giữ sạch DB
        $pdo->exec("DELETE FROM warehouse_inventory WHERE warehouse_id = $warehouse_id AND actual_quantity = 0");

        $pdo->commit();
        echo json_encode(['success' => true, 'moves' => $moves_summary]);
        exit;
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => 'Lỗi hệ thống: ' . $e->getMessage()]);
        exit;
    }
}

$action = sanitize($_GET['action'] ?? 'list');
$id = intval($_GET['id'] ?? 0);

// Xác định tab đang active (warehouse = danh sách kho, bin = vị trí lưu trữ, inventory = tồn kho chi tiết)
$active_tab = sanitize($_GET['tab'] ?? 'warehouse');
if (!in_array($active_tab, ['warehouse', 'bin', 'inventory'])) {
    $active_tab = 'warehouse';
}

// Lấy danh sách toàn bộ kho để chọn trong các dropdown
try {
    $all_warehouses_list = $pdo->query("SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi lấy danh sách kho: " . $e->getMessage());
}

// Xác định kho đang chọn trong Tab 2 (Sơ đồ Bins)
$bin_warehouse_id = intval($_GET['bin_warehouse_id'] ?? 0);
if ($bin_warehouse_id <= 0 && !empty($all_warehouses_list)) {
    $bin_warehouse_id = $all_warehouses_list[0]['warehouse_id'];
}

// Xác định kho đang chọn trong Tab 3 (Tồn kho)
$inv_warehouse_id = intval($_GET['inv_warehouse_id'] ?? 0);
if ($inv_warehouse_id <= 0 && !empty($all_warehouses_list)) {
    $inv_warehouse_id = $all_warehouses_list[0]['warehouse_id'];
}

// ==================== XỬ LÝ HÀNH ĐỘNG GET (XÓA) ====================

// 1. Xóa kho hàng
if ($action === 'delete_warehouse' && $id > 0) {
    try {
        // Kiểm tra xem kho có vị trí lưu trữ (bins) không
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_bins WHERE warehouse_id = ?");
        $stmt->execute([$id]);
        $has_bins = $stmt->fetchColumn() > 0;

        // Kiểm tra xem kho có hàng tồn nào không
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_inventory WHERE warehouse_id = ?");
        $stmt->execute([$id]);
        $has_inventory = $stmt->fetchColumn() > 0;

        // Kiểm tra xem kho có trong lệnh chuyển kho nào không
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM transfer_orders WHERE from_warehouse_id = ? OR to_warehouse_id = ?");
        $stmt->execute([$id, $id]);
        $has_transfers = $stmt->fetchColumn() > 0;

        if ($has_bins) {
            set_flash_message('danger', 'Không thể xóa kho này vì kho đang chứa các vị trí lưu trữ (bins)! Hãy xóa các bins trước.');
        } elseif ($has_inventory) {
            set_flash_message('danger', 'Không thể xóa kho này vì vẫn còn hàng tồn kho ghi nhận tại kho!');
        } elseif ($has_transfers) {
            set_flash_message('danger', 'Không thể xóa kho này vì kho đã có lịch sử chuyển nhận hàng liên quan!');
        } else {
            // Xóa kho
            $stmt = $pdo->prepare("DELETE FROM warehouses WHERE warehouse_id = ?");
            $stmt->execute([$id]);
            set_flash_message('success', 'Xóa kho hàng thành công!');
        }
    } catch (PDOException $e) {
        set_flash_message('danger', 'Lỗi khi xóa kho: ' . $e->getMessage());
    }
    redirect('warehouse_management.php?tab=warehouse');
}

// 2. Xóa vị trí lưu trữ (bin)
if ($action === 'delete_bin' && $id > 0) {
    try {
        // Lấy thông tin bin trước khi xóa để biết Zone cha
        $stmt = $pdo->prepare("SELECT * FROM warehouse_bins WHERE bin_id = ?");
        $stmt->execute([$id]);
        $bin_to_delete = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($bin_to_delete) {
            $wh_id = $bin_to_delete['warehouse_id'];
            $full_name = $bin_to_delete['zone_name'];
            $zone_parent = '';
            if (strpos($full_name, ' - ') !== false) {
                list($zone_parent, $junk) = explode(' - ', $full_name, 2);
                $zone_parent = trim($zone_parent);
            }

            // Kiểm tra xem vị trí này có đang chứa hàng tồn không (actual_quantity > 0)
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_inventory WHERE bin_id = ? AND actual_quantity > 0");
            $stmt->execute([$id]);
            $has_inventory = $stmt->fetchColumn() > 0;

            // Kiểm tra xem vị trí này có trong lệnh chuyển kho nào không
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM transfer_items WHERE from_bin_id = ? OR to_bin_id = ?");
            $stmt->execute([$id, $id]);
            $has_transfers = $stmt->fetchColumn() > 0;

            if ($has_inventory) {
                set_flash_message('danger', 'Không thể xóa vị trí này vì hiện đang ghi nhận có chứa tồn kho hàng hóa!');
            } elseif ($has_transfers) {
                set_flash_message('danger', 'Không thể xóa vị trí này vì đã có lịch sử luân chuyển hàng hóa liên quan!');
            } else {
                // Xóa bin
                $stmt = $pdo->prepare("DELETE FROM warehouse_bins WHERE bin_id = ?");
                $stmt->execute([$id]);
                
                // Nếu có zone cha, kiểm tra xem còn bin nào khác trong zone này không
                if (!empty($zone_parent)) {
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_bins WHERE warehouse_id = ? AND zone_name LIKE ?");
                    $stmt->execute([$wh_id, $zone_parent . ' - %']);
                    $remaining_bins = $stmt->fetchColumn();
                    
                    // Nếu không còn bin nào khác, tự động tạo lại bản ghi rỗng cho Zone để giữ lại Zone trên sơ đồ
                    if ($remaining_bins == 0) {
                        $stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_bins WHERE warehouse_id = ? AND zone_name = ?");
                        $stmt->execute([$wh_id, $zone_parent]);
                        if ($stmt->fetchColumn() == 0) {
                            $stmt = $pdo->prepare("INSERT INTO warehouse_bins (warehouse_id, zone_name) VALUES (?, ?)");
                            $stmt->execute([$wh_id, $zone_parent]);
                        }
                    }
                }
                
                set_flash_message('success', 'Xóa vị trí lưu trữ thành công!');
            }
        } else {
            set_flash_message('danger', 'Không tìm thấy vị trí lưu trữ cần xóa!');
        }
    } catch (PDOException $e) {
        set_flash_message('danger', 'Lỗi khi xóa vị trí lưu trữ: ' . $e->getMessage());
    }
    redirect('warehouse_management.php?tab=bin&bin_warehouse_id=' . $bin_warehouse_id);
}


// ==================== XỬ LÝ HÀNH ĐỘNG POST (THÊM / SỬA / CẬP NHẬT) ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action_post = sanitize($_POST['action_post'] ?? '');

    // 1. Thêm kho hàng
    if ($action_post === 'add_warehouse') {
        $warehouse_name = trim($_POST['warehouse_name'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $warehouse_type = trim($_POST['warehouse_type'] ?? 'branch');

        if (empty($warehouse_name) || empty($warehouse_type)) {
            set_flash_message('danger', 'Vui lòng nhập Tên kho và Loại kho hàng!');
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO warehouses (warehouse_name, address, warehouse_type) VALUES (?, ?, ?)");
                $stmt->execute([$warehouse_name, $address, $warehouse_type]);
                set_flash_message('success', 'Thêm kho hàng mới thành công!');
            } catch (PDOException $e) {
                set_flash_message('danger', 'Lỗi khi lưu dữ liệu kho: ' . $e->getMessage());
            }
        }
        redirect('warehouse_management.php?tab=warehouse');
    }

    // 2. Sửa kho hàng
    if ($action_post === 'edit_warehouse') {
        $wh_id = intval($_POST['warehouse_id'] ?? 0);
        $warehouse_name = trim($_POST['warehouse_name'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $warehouse_type = trim($_POST['warehouse_type'] ?? 'branch');

        if ($wh_id <= 0 || empty($warehouse_name) || empty($warehouse_type)) {
            set_flash_message('danger', 'Thông tin cập nhật kho hàng không hợp lệ!');
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE warehouses SET warehouse_name = ?, address = ?, warehouse_type = ? WHERE warehouse_id = ?");
                $stmt->execute([$warehouse_name, $address, $warehouse_type, $wh_id]);
                set_flash_message('success', 'Cập nhật thông tin kho hàng thành công!');
            } catch (PDOException $e) {
                set_flash_message('danger', 'Lỗi khi sửa dữ liệu kho: ' . $e->getMessage());
            }
        }
        redirect('warehouse_management.php?tab=warehouse');
    }

    // 3. Thêm Zone mới (ở Tab 2)
    if ($action_post === 'add_zone') {
        $wh_id = intval($_POST['warehouse_id'] ?? 0);
        $zone_name = trim($_POST['zone_name'] ?? '');
        if ($wh_id <= 0 || empty($zone_name)) {
            set_flash_message('danger', 'Vui lòng nhập đầy đủ thông tin để thêm Zone!');
        } else {
            try {
                // Kiểm tra trùng tên Zone
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_bins WHERE warehouse_id = ? AND (zone_name = ? OR zone_name LIKE ?)");
                $stmt->execute([$wh_id, $zone_name, $zone_name . ' - %']);
                if ($stmt->fetchColumn() > 0) {
                    set_flash_message('danger', 'Zone này đã tồn tại hoặc có vị trí trùng tên!');
                } else {
                    // Thêm Zone rỗng
                    $stmt = $pdo->prepare("INSERT INTO warehouse_bins (warehouse_id, zone_name) VALUES (?, ?)");
                    $stmt->execute([$wh_id, $zone_name]);
                    set_flash_message('success', 'Thêm Zone mới thành công!');
                }
            } catch (PDOException $e) {
                set_flash_message('danger', 'Lỗi khi lưu dữ liệu Zone: ' . $e->getMessage());
            }
        }
        redirect('warehouse_management.php?tab=bin&bin_warehouse_id=' . $wh_id);
    }

    // 4. Thêm Bin mới (ở Tab 2)
    if ($action_post === 'add_bin') {
        $wh_id = intval($_POST['warehouse_id'] ?? 0);
        $zone_parent = trim($_POST['zone_parent'] ?? '');
        $bin_name = trim($_POST['bin_name'] ?? '');
        $capacity = intval($_POST['capacity'] ?? 1000);
        if ($capacity <= 0) $capacity = 1000;
        
        if ($wh_id <= 0 || empty($zone_parent) || empty($bin_name)) {
            set_flash_message('danger', 'Vui lòng chọn Zone và nhập Tên Bin!');
        } else {
            $full_name = "$zone_parent - $bin_name";
            try {
                // Kiểm tra trùng tên Bin
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_bins WHERE warehouse_id = ? AND zone_name = ?");
                $stmt->execute([$wh_id, $full_name]);
                if ($stmt->fetchColumn() > 0) {
                    set_flash_message('danger', 'Vị trí (Bin) này đã tồn tại trong kho!');
                } else {
                    // Thêm Bin mới
                    $stmt = $pdo->prepare("INSERT INTO warehouse_bins (warehouse_id, zone_name, capacity) VALUES (?, ?, ?)");
                    $stmt->execute([$wh_id, $full_name, $capacity]);
                    
                    // Dọn dẹp bản ghi rỗng của Zone cha (nếu có)
                    $stmt = $pdo->prepare("DELETE FROM warehouse_bins WHERE warehouse_id = ? AND zone_name = ?");
                    $stmt->execute([$wh_id, $zone_parent]);
                    
                    set_flash_message('success', 'Thêm vị trí (Bin) mới thành công!');
                }
            } catch (PDOException $e) {
                set_flash_message('danger', 'Lỗi khi lưu dữ liệu Bin: ' . $e->getMessage());
            }
        }
        redirect('warehouse_management.php?tab=bin&bin_warehouse_id=' . $wh_id);
    }

    // 5. Sửa Bin (ở Tab 2)
    if ($action_post === 'edit_bin') {
        $wh_id = intval($_POST['warehouse_id'] ?? 0);
        $bin_id = intval($_POST['bin_id'] ?? 0);
        $zone_parent = trim($_POST['zone_parent'] ?? '');
        $bin_name = trim($_POST['bin_name'] ?? '');
        $capacity = intval($_POST['capacity'] ?? 1000);
        if ($capacity <= 0) $capacity = 1000;
        
        if ($wh_id <= 0 || $bin_id <= 0 || empty($zone_parent) || empty($bin_name)) {
            set_flash_message('danger', 'Vui lòng cung cấp đầy đủ thông tin sửa!');
        } else {
            $full_name = "$zone_parent - $bin_name";
            try {
                // Kiểm tra trùng tên (trừ chính nó)
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_bins WHERE warehouse_id = ? AND zone_name = ? AND bin_id != ?");
                $stmt->execute([$wh_id, $full_name, $bin_id]);
                if ($stmt->fetchColumn() > 0) {
                    set_flash_message('danger', 'Tên vị trí này đã tồn tại trong kho!');
                } else {
                    // Cập nhật
                    $stmt = $pdo->prepare("UPDATE warehouse_bins SET zone_name = ?, capacity = ? WHERE bin_id = ?");
                    $stmt->execute([$full_name, $capacity, $bin_id]);
                    set_flash_message('success', 'Cập nhật vị trí thành công!');
                }
            } catch (PDOException $e) {
                set_flash_message('danger', 'Lỗi khi sửa dữ liệu Bin: ' . $e->getMessage());
            }
        }
        redirect('warehouse_management.php?tab=bin&bin_warehouse_id=' . $wh_id);
    }

    // 6. Cập nhật tồn kho hàng loạt (ở Tab 3)
    if ($action_post === 'update_inventory') {
        $inv_wh_id = intval($_POST['inv_warehouse_id'] ?? 0);
        $inventory_ids = $_POST['inventory_ids'] ?? [];
        $actual_qtys = $_POST['actual_qtys'] ?? [];
        $safety_levels = $_POST['safety_levels'] ?? [];

        if ($inv_wh_id <= 0) {
            set_flash_message('danger', 'Kho hàng không hợp lệ!');
            redirect('warehouse_management.php?tab=inventory');
        }

        try {
            $pdo->beginTransaction();
            $stmt_update_inv = $pdo->prepare("
                UPDATE warehouse_inventory 
                SET actual_quantity = ?, safety_stock_level = ? 
                WHERE inventory_id = ? AND warehouse_id = ?
            ");
            
            foreach ($inventory_ids as $index => $inv_id) {
                $inv_id = intval($inv_id);
                $qty = intval($actual_qtys[$index] ?? 0);
                $safety = intval($safety_levels[$index] ?? 0);
                
                if ($qty < 0) $qty = 0;
                if ($safety < 0) $safety = 0;
                
                $stmt_update_inv->execute([$qty, $safety, $inv_id, $inv_wh_id]);
            }
            
            $pdo->commit();
            set_flash_message('success', 'Cập nhật tồn kho và mức an toàn thành công!');
        } catch (Exception $e) {
            $pdo->rollBack();
            set_flash_message('danger', 'Lỗi khi cập nhật tồn kho: ' . $e->getMessage());
        }
        redirect("warehouse_management.php?tab=inventory&inv_warehouse_id=" . $inv_wh_id);
    }
}

// ==================== TRUY VẤN DỮ LIỆU CÁC TAB ====================

// --- DATA TAB 1: DANH SÁCH KHO ---
$search_wh = trim($_GET['search_wh'] ?? '');
$type_wh = trim($_GET['type_wh'] ?? '');

$where_wh = ["1=1"];
$params_wh = [];

if (!empty($search_wh)) {
    $where_wh[] = "w.warehouse_name LIKE ?";
    $params_wh[] = "%$search_wh%";
}
if ($type_wh !== '') {
    $where_wh[] = "w.warehouse_type = ?";
    $params_wh[] = $type_wh;
}
$where_wh_sql = implode(" AND ", $where_wh);

// 1. Phân trang Danh sách kho
try {
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouses w WHERE $where_wh_sql");
    $count_stmt->execute($params_wh);
    $total_wh_rows = intval($count_stmt->fetchColumn());
} catch (PDOException $e) {
    die("Lỗi đếm số lượng kho hàng: " . $e->getMessage());
}
$page_wh = max(1, intval($_GET['page_wh'] ?? 1));
$limit = 10;
$total_pages_wh = ceil($total_wh_rows / $limit);
if ($page_wh > $total_pages_wh && $total_pages_wh > 0) $page_wh = $total_pages_wh;
$offset_wh = ($page_wh - 1) * $limit;

// 2. Lấy dữ liệu kho hàng phân trang
try {
    $query_wh = "
        SELECT 
            w.*,
            (SELECT COUNT(*) FROM warehouse_bins WHERE warehouse_id = w.warehouse_id) AS total_bins,
            COUNT(DISTINCT wi.product_id) AS total_products,
            COALESCE(SUM(wi.actual_quantity), 0) AS total_quantity,
            COALESCE(SUM(CASE WHEN wi.actual_quantity = 0 THEN 1 ELSE 0 END), 0) AS zero_stock_count,
            COALESCE(SUM(CASE WHEN wi.actual_quantity > 0 AND wi.actual_quantity < wi.safety_stock_level THEN 1 ELSE 0 END), 0) AS low_stock_count
        FROM warehouses w
        LEFT JOIN warehouse_inventory wi ON w.warehouse_id = wi.warehouse_id
        WHERE $where_wh_sql
        GROUP BY w.warehouse_id
        ORDER BY w.warehouse_name ASC
        LIMIT $limit OFFSET $offset_wh
    ";
    $stmt = $pdo->prepare($query_wh);
    $stmt->execute($params_wh);
    $warehouses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi truy vấn danh sách kho: " . $e->getMessage());
}


// --- DATA TAB 2: SƠ ĐỒ VỊ TRÍ (BINS) ---
$zones_data = [];
$bin_inventory = [];
$bin_products = [];
$db_bins = [];

if ($bin_warehouse_id > 0) {
    try {
        // Lấy tất cả bins của kho đang chọn
        $stmt = $pdo->prepare("SELECT * FROM warehouse_bins WHERE warehouse_id = ? ORDER BY zone_name ASC");
        $stmt->execute([$bin_warehouse_id]);
        $db_bins = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Phân tách cấu trúc Zone - Bin
        foreach ($db_bins as $b) {
            $full_name = trim($b['zone_name']);
            if (strpos($full_name, ' - ') !== false) {
                list($z_name, $b_name) = explode(' - ', $full_name, 2);
                $z_name = trim($z_name);
                $b_name = trim($b_name);
                
                if (!isset($zones_data[$z_name])) {
                    $zones_data[$z_name] = [];
                }
                $zones_data[$z_name][] = [
                    'bin_id' => $b['bin_id'],
                    'bin_name' => $b_name,
                    'full_name' => $full_name,
                    'capacity' => intval($b['capacity'] ?? 1000)
                ];
            } else {
                $z_name = $full_name;
                if (!isset($zones_data[$z_name])) {
                    $zones_data[$z_name] = [];
                }
            }
        }
        ksort($zones_data);

        // Lấy dữ liệu tổng hợp hàng tồn theo từng bin
        $stmt_inv = $pdo->prepare("
            SELECT 
                bin_id,
                COUNT(DISTINCT product_id) AS total_products,
                COALESCE(SUM(actual_quantity), 0) AS total_quantity
            FROM warehouse_inventory
            WHERE warehouse_id = ?
            GROUP BY bin_id
        ");
        $stmt_inv->execute([$bin_warehouse_id]);
        $bin_inventory = $stmt_inv->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

        // Lấy danh sách sản phẩm trong tất cả bins của kho (Tối ưu N+1)
        $stmt_p = $pdo->prepare("
            SELECT 
                wi.*, 
                p.product_name, 
                p.unit,
                pb.batch_number, 
                pb.expiry_date
            FROM warehouse_inventory wi
            JOIN products p ON wi.product_id = p.product_id
            LEFT JOIN product_batches pb ON wi.batch_id = pb.batch_id
            WHERE wi.warehouse_id = ? AND wi.actual_quantity > 0
            ORDER BY p.product_name ASC
        ");
        $stmt_p->execute([$bin_warehouse_id]);
        $all_products_bin = $stmt_p->fetchAll(PDO::FETCH_ASSOC);

        foreach ($all_products_bin as $p_item) {
            $b_id = $p_item['bin_id'];
            if (!isset($bin_products[$b_id])) {
                $bin_products[$b_id] = [];
            }
            $bin_products[$b_id][] = $p_item;
        }
    } catch (PDOException $e) {
        die("Lỗi lấy dữ liệu sơ đồ kho: " . $e->getMessage());
    }
}


// --- DATA TAB 3: TỒN KHO THEO KHO ---
$inventory_items = [];
if ($inv_warehouse_id > 0) {
    try {
        $stmt_inv_list = $pdo->prepare("
            SELECT wi.*, p.product_name, p.unit, pb.batch_number, pb.expiry_date, wb.zone_name AS from_bin_name
            FROM warehouse_inventory wi
            JOIN products p ON wi.product_id = p.product_id
            LEFT JOIN product_batches pb ON wi.batch_id = pb.batch_id
            LEFT JOIN warehouse_bins wb ON wi.bin_id = wb.bin_id
            WHERE wi.warehouse_id = ?
            ORDER BY p.product_name ASC
        ");
        $stmt_inv_list->execute([$inv_warehouse_id]);
        $inventory_items = $stmt_inv_list->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        die("Lỗi lấy tồn kho chi tiết: " . $e->getMessage());
    }
}

// Hàm hỗ trợ tạo URL phân trang Tab 1
function get_pagination_url($page_num) {
    $params = $_GET;
    unset($params['action']);
    unset($params['id']);
    $params['page_wh'] = $page_num;
    $params['tab'] = 'warehouse';
    return 'warehouse_management.php?' . http_build_query($params);
}

include 'header.php';
?>

<!-- Custom CSS cho Sơ đồ Grid, Card Bin, Button và Pagination -->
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

    .btn-create-wh {
        background: linear-gradient(135deg, #1e3a5f 0%, #0f1e36 100%) !important;
        color: #ffffff !important;
        border: 1px solid #1e3a5f !important;
        border-radius: 20px !important;
        padding: 8px 24px !important;
        font-weight: 700 !important;
        transition: all 0.25s ease !important;
        box-shadow: 0 4px 12px rgba(30, 58, 95, 0.18) !important;
    }
    .btn-create-wh:hover {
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

    .btn-action-view {
        background-color: #ffffff !important;
        color: #1e3a5f !important;
        border: 1px solid #cbd5e1 !important;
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
    .btn-action-view:hover {
        background-color: #1e3a5f !important;
        color: #ffffff !important;
        border-color: #1e3a5f !important;
        transform: translateY(-2px) !important;
        box-shadow: 0 4px 8px rgba(30, 58, 95, 0.2) !important;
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

    /* CSS cho Card Bin và hiệu ứng Hover */
    .bin-card {
        transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        background-color: #ffffff;
        border: 1px solid #eef1f6 !important;
        border-radius: 10px !important;
        min-height: 120px;
    }
    .bin-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 20px rgba(30, 58, 95, 0.08) !important;
        border-color: #1e3a5f !important;
    }
    .bin-actions-hover {
        opacity: 0;
        pointer-events: none;
        transition: opacity 0.2s ease, transform 0.2s ease;
        transform: translateY(-2px);
    }
    .bin-card:hover .bin-actions-hover {
        opacity: 1;
        pointer-events: auto;
        transform: translateY(0);
    }
    
    /* Cảnh báo tồn kho hàng dòng */
    .table-danger-light {
        background-color: rgba(220, 53, 69, 0.04) !important;
        transition: background-color 0.2s ease;
    }
    .table-warning-light {
        background-color: rgba(255, 193, 7, 0.04) !important;
        transition: background-color 0.2s ease;
    }
</style>

<div class="row mb-4 align-items-center">
    <div class="col-md-8 col-12">
        <h3 class="fw-bold text-dark mb-1">
            <?php if ($active_tab === 'warehouse'): ?>
                <i class="bi bi-houses me-2 text-primary"></i>
                Danh sách kho hàng
            <?php elseif ($active_tab === 'bin'): ?>
                <i class="bi bi-geo-alt me-2 text-primary"></i>
                Vị trí lưu trữ (Bins)
            <?php else: ?>
                <i class="bi bi-box me-2 text-primary"></i>
                Tồn kho theo kho
            <?php endif; ?>
        </h3>
        <p class="text-muted mb-0" style="font-size: 0.92rem;">
            <?php if ($active_tab === 'warehouse'): ?>
                💡 Quản lý toàn bộ danh sách kho tổng (Central) và kho chi nhánh (Branch) thuộc hệ thống FPT Long Châu.
            <?php elseif ($active_tab === 'bin'): ?>
                💡 Thiết lập và quản lý sơ đồ phân bổ vị trí kệ hàng (Bins) chi tiết của từng kho.
            <?php else: ?>
                💡 Theo dõi chi tiết, điều chỉnh lượng tồn kho thực tế và hạn mức an toàn cho từng mặt hàng dược phẩm.
            <?php endif; ?>
        </p>
    </div>
</div>

<div class="tab-content" id="warehouseTabsContent">
    
    <!-- ==================== TAB 1: DANH SÁCH KHO ==================== -->
    <div class="tab-pane fade <?php echo $active_tab === 'warehouse' ? 'show active' : ''; ?>" id="warehouse-pane" role="tabpanel" aria-labelledby="warehouse-tab">
        
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h5 class="fw-bold text-dark mb-0"><i class="fa-solid fa-list-check text-primary me-2"></i>Danh sách kho hàng & Nhà thuốc</h5>
            </div>
            <button class="btn btn-create-wh fw-bold" data-bs-toggle="modal" data-bs-target="#addWarehouseModal">
                <i class="fa-solid fa-plus me-1"></i> Thêm kho mới
            </button>
        </div>

        <!-- Bộ lọc -->
        <div class="card border-0 modern-card mb-4">
            <div class="card-body p-1">
                <form method="GET" action="warehouse_management.php" class="row g-3 align-items-end">
                    <input type="hidden" name="tab" value="warehouse">
                    <div class="col-md-5 col-12">
                        <label for="search_wh" class="form-label fw-bold text-dark mb-1" style="font-size: 0.88rem;">Tên kho:</label>
                        <input type="text" class="form-control custom-filter-input" id="search_wh" name="search_wh" value="<?php echo htmlspecialchars($search_wh); ?>" placeholder="Tìm tên kho...">
                    </div>
                    <div class="col-md-4 col-12">
                        <label for="type_wh" class="form-label fw-bold text-dark mb-1" style="font-size: 0.88rem;">Loại kho:</label>
                        <select class="form-select custom-filter-input" id="type_wh" name="type_wh">
                            <option value="">-- Tất cả loại kho --</option>
                            <option value="central" <?php echo $type_wh === 'central' ? 'selected' : ''; ?>>Central (Kho tổng)</option>
                            <option value="branch" <?php echo $type_wh === 'branch' ? 'selected' : ''; ?>>Branch (Kho chi nhánh/Nhà thuốc)</option>
                        </select>
                    </div>
                    <div class="col-md-3 col-12 d-flex gap-2 justify-content-md-end">
                        <a href="warehouse_management.php?tab=warehouse" class="btn btn-reset flex-grow-1 flex-md-grow-0 d-inline-flex align-items-center justify-content-center">Đặt lại</a>
                        <button type="submit" class="btn btn-search flex-grow-1 flex-md-grow-0">Tìm kiếm</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Bảng danh sách kho -->
        <div class="card border-0 modern-card mb-4">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-clean table-hover align-middle mb-0" style="font-size: 0.9rem;">
                        <thead>
                            <tr class="text-muted">
                                <th style="width: 80px;" class="text-center">Mã kho</th>
                                <th>Tên kho hàng / Nhà thuốc</th>
                                <th style="width: 170px;">Loại kho</th>
                                <th style="width: 160px;" class="text-center">Số lượng sản phẩm</th>
                                <th style="width: 120px;" class="text-center">Tổng tồn</th>
                                <th style="width: 180px;">Cảnh báo</th>
                                <th style="width: 150px;" class="text-center">Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($warehouses)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-5">
                                        <i class="fa-solid fa-box-open fs-2 d-block mb-3 text-secondary"></i>
                                        Không tìm thấy kho hàng nào phù hợp.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($warehouses as $w): ?>
                                    <?php 
                                    $w_id = $w['warehouse_id'];
                                    $type_badge = $w['warehouse_type'] === 'central' 
                                        ? '<span class="badge bg-opacity-10 px-2.5 py-1.5 fw-bold rounded-pill" style="background-color: rgba(30, 58, 95, 0.1); color: #1e3a5f; border: 1px solid rgba(30, 58, 95, 0.15);"><i class="bi bi-building me-1"></i> Central (Kho tổng)</span>'
                                        : '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-10 px-2.5 py-1.5 fw-bold rounded-pill"><i class="bi bi-shop me-1"></i> Branch (Chi nhánh lẻ)</span>';
                                    
                                    $warning_badge = '';
                                    if ($w['zero_stock_count'] > 0) {
                                        $warning_badge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-10 px-2.5 py-1.5 fw-bold rounded-pill d-inline-flex align-items-center"><i class="bi bi-exclamation-circle-fill me-1"></i> Thiếu hàng (' . $w['zero_stock_count'] . ' SP)</span>';
                                    } elseif ($w['low_stock_count'] > 0) {
                                        $warning_badge = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-10 px-2.5 py-1.5 fw-bold rounded-pill d-inline-flex align-items-center" style="color: #856404 !important; background-color: #fff3cd !important; border-color: #ffeeba !important;"><i class="bi bi-exclamation-triangle-fill me-1"></i> Tồn thấp (' . $w['low_stock_count'] . ' SP)</span>';
                                    } else {
                                        $warning_badge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-10 px-2.5 py-1.5 fw-bold rounded-pill d-inline-flex align-items-center"><i class="bi bi-check-circle-fill me-1"></i> OK</span>';
                                    }
                                    ?>
                                    <tr>
                                        <td class="text-center fw-bold text-secondary">#<?php echo $w_id; ?></td>
                                        <td>
                                            <strong class="text-dark d-block"><?php echo sanitize($w['warehouse_name']); ?></strong>
                                            <small class="text-muted d-block mt-1">
                                                <i class="fa-solid fa-location-dot me-1" style="font-size: 0.78rem;"></i>
                                                <?php echo sanitize($w['address'] ?: 'Chưa cập nhật địa chỉ'); ?>
                                            </small>
                                            <small class="text-muted d-block mt-0.5">
                                                <i class="fa-solid fa-boxes-stacked me-1" style="font-size: 0.78rem;"></i>
                                                Số vị trí kệ (Bins): <strong class="text-dark"><?php echo $w['total_bins']; ?></strong> vị trí
                                            </small>
                                        </td>
                                        <td><?php echo $type_badge; ?></td>
                                        <td class="text-center fw-bold text-dark"><?php echo number_format($w['total_products']); ?> SP đang có</td>
                                        <td class="text-center fw-bold text-primary" style="font-size: 0.95rem;"><?php echo number_format($w['total_quantity']); ?></td>
                                        <td><?php echo $warning_badge; ?></td>
                                        <td class="text-center">
                                            <div class="d-inline-flex gap-2">
                                                <button class="btn-action-view" data-bs-toggle="modal" data-bs-target="#viewWarehouseModal<?php echo $w_id; ?>" title="Xem vị trí kệ (Bins)">
                                                    <i class="fa-solid fa-eye" style="font-size: 0.82rem;"></i>
                                                </button>
                                                <button class="btn-action-edit" data-bs-toggle="modal" data-bs-target="#editWarehouseModal<?php echo $w_id; ?>" title="Sửa kho">
                                                    <i class="fa-solid fa-pen" style="font-size: 0.82rem;"></i>
                                                </button>
                                                <a href="warehouse_management.php?action=delete_warehouse&id=<?php echo $w_id; ?>" class="btn-action-delete" onclick="return confirm('Bạn có chắc chắn muốn xóa kho này không? Kho chỉ xóa được khi trống hoàn toàn (không có kệ, hàng tồn hay chuyển kho).');" title="Xóa kho">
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

        <!-- Phân trang -->
        <?php if ($total_pages_wh > 1): ?>
            <nav class="d-flex justify-content-center">
                <ul class="pagination pagination-sm">
                    <li class="page-item <?php echo ($page_wh <= 1) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="<?php echo get_pagination_url($page_wh - 1); ?>" aria-label="Previous">&laquo;</a>
                    </li>
                    <?php for ($i = 1; $i <= $total_pages_wh; $i++): ?>
                        <li class="page-item <?php echo ($page_wh == $i) ? 'active' : ''; ?>">
                            <a class="page-link" href="<?php echo get_pagination_url($i); ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php echo ($page_wh >= $total_pages_wh) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="<?php echo get_pagination_url($page_wh + 1); ?>" aria-label="Next">&raquo;</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>

    </div>

    <!-- ==================== TAB 2: VỊ TRÍ LƯU TRỮ (BINS) ==================== -->
    <div class="tab-pane fade <?php echo $active_tab === 'bin' ? 'show active' : ''; ?>" id="bin-pane" role="tabpanel" aria-labelledby="bin-tab">
        
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h5 class="fw-bold text-dark mb-0"><i class="fa-solid fa-map-location-dot text-primary me-2"></i>Sơ đồ vị trí kệ hàng (Bins Grid Map)</h5>
            </div>
            <div class="d-flex gap-2">
                <?php if ($bin_warehouse_id > 0 && count($db_bins) >= 2): ?>
                    <button class="btn btn-outline-success fw-bold d-inline-flex align-items-center" id="btn_auto_balance" data-warehouse-id="<?php echo $bin_warehouse_id; ?>" style="border-radius: 8px;">
                        <i class="fa-solid fa-scale-balanced me-1.5"></i> Cân bằng tải kệ hàng
                    </button>
                <?php endif; ?>
                <button class="btn btn-create-wh fw-bold" data-bs-toggle="modal" data-bs-target="#addZoneModal">
                    <i class="fa-solid fa-plus me-1"></i> Thêm Zone
                </button>
            </div>
        </div>

        <!-- Bộ lọc chọn kho -->
        <div class="card border-0 modern-card mb-4">
            <div class="card-body p-1">
                <form method="GET" action="warehouse_management.php" class="row align-items-center">
                    <input type="hidden" name="tab" value="bin">
                    <div class="col-12 col-md-6">
                        <label for="bin_warehouse_id" class="form-label fw-bold text-dark mb-1" style="font-size: 0.92rem;">
                            <i class="fa-solid fa-warehouse text-primary me-1"></i> Chọn kho hàng để hiển thị sơ đồ:
                        </label>
                        <select class="form-select custom-select-filter" id="bin_warehouse_id" name="bin_warehouse_id" onchange="this.form.submit()">
                            <?php foreach ($all_warehouses_list as $wh): ?>
                                <option value="<?php echo $wh['warehouse_id']; ?>" <?php echo ($bin_warehouse_id == $wh['warehouse_id']) ? 'selected' : ''; ?>>
                                    <?php echo sanitize($wh['warehouse_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>

        <!-- VẼ SƠ ĐỒ THEO CÁC ZONE -->
        <?php if (empty($zones_data)): ?>
            <div class="card border-0 modern-card text-center py-5 mb-4">
                <i class="fa-solid fa-signs-post fs-1 d-block mb-3 text-secondary"></i>
                <h5 class="fw-bold text-dark">Kho hàng này chưa có sơ đồ vị trí lưu trữ!</h5>
                <p class="text-muted">Nhấn nút "Thêm Zone" ở góc trên bên phải để tạo khu vực lưu trữ đầu tiên.</p>
            </div>
        <?php else: ?>
            <?php foreach ($zones_data as $zone_title => $bins_list): ?>
                <div class="card border-0 shadow-sm p-4 mb-4" style="background-color: #ffffff; border-radius: 12px; border: 1px solid #eef1f6;">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <h5 class="fw-bold text-dark mb-0">
                            <i class="fa-solid fa-layer-group text-primary me-2"></i>
                            <?php echo sanitize($zone_title); ?>
                        </h5>
                        <button class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-bold" style="font-size: 0.8rem;" data-bs-toggle="modal" data-bs-target="#addBinModal" data-zone="<?php echo sanitize($zone_title); ?>" onclick="setAddBinZone(this)">
                            <i class="fa-solid fa-plus me-1"></i> Thêm bin vào zone
                        </button>
                    </div>
                    
                    <?php if (empty($bins_list)): ?>
                        <div class="text-center py-4 text-muted border rounded-3 bg-light bg-opacity-50" style="border-style: dashed !important;">
                            <i class="fa-solid fa-circle-info fs-5 d-block mb-2 text-secondary"></i>
                            <span style="font-size: 0.9rem;">Zone này đang trống. Hãy thêm bin mới để bắt đầu lưu trữ hàng hóa!</span>
                        </div>
                    <?php else: ?>
                        <!-- Grid chứa bins -->
                        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-4 g-3">
                            <?php foreach ($bins_list as $bin): ?>
                                <?php
                                $bin_id = $bin['bin_id'];
                                $inv = $bin_inventory[$bin_id] ?? ['total_products' => 0, 'total_quantity' => 0];
                                $total_products = intval($inv['total_products']);
                                $total_quantity = intval($inv['total_quantity']);
                                
                                $capacity = intval($bin['capacity'] ?? 1000);
                                $percent = min(100, round(($total_quantity / $capacity) * 100));
                                
                                $progress_class = 'bg-success';
                                if ($percent >= 90) {
                                    $progress_class = 'bg-danger';
                                } elseif ($percent >= 70) {
                                    $progress_class = 'bg-warning text-dark';
                                }
                                ?>
                                <div class="col">
                                    <div class="card h-100 bin-card p-3 position-relative shadow-sm" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#binProductsModal<?php echo $bin_id; ?>">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <span class="badge bg-primary bg-opacity-10 text-primary fw-bold px-2.5 py-1" style="font-size: 0.76rem;">
                                                <i class="fa-solid fa-cube me-1"></i> <?php echo sanitize($bin['bin_name']); ?>
                                            </span>
                                            
                                            <!-- Nút sửa/xóa khi hover -->
                                            <div class="bin-actions-hover position-absolute top-2 end-2 d-inline-flex">
                                                <button class="btn btn-light border rounded-circle text-primary me-1 p-0" style="width: 26px; height: 26px; display: inline-flex; align-items: center; justify-content: center;" data-bs-toggle="modal" data-bs-target="#editBinModal<?php echo $bin_id; ?>" onclick="event.stopPropagation();">
                                                    <i class="fa-solid fa-pen" style="font-size: 0.72rem;"></i>
                                                </button>
                                                <a href="warehouse_management.php?action=delete_bin&id=<?php echo $bin_id; ?>&bin_warehouse_id=<?php echo $bin_warehouse_id; ?>" class="btn btn-light border rounded-circle text-danger p-0" style="width: 26px; height: 26px; display: inline-flex; align-items: center; justify-content: center;" onclick="event.stopPropagation(); return confirm('Bạn có chắc chắn muốn xóa bin này không? Bin chỉ được phép xóa khi không chứa sản phẩm.');">
                                                    <i class="fa-solid fa-trash-can" style="font-size: 0.72rem;"></i>
                                                </a>
                                            </div>
                                        </div>
                                        
                                        <?php if ($total_quantity == 0): ?>
                                            <div class="text-center py-3 text-muted">
                                                <i class="fa-solid fa-box-open text-secondary fs-4 d-block mb-1"></i>
                                                <span class="fst-italic fw-medium" style="font-size: 0.82rem;">Trống</span>
                                            </div>
                                        <?php else: ?>
                                            <div class="mt-2">
                                                <div class="d-flex justify-content-between mb-1" style="font-size: 0.78rem;">
                                                    <span class="text-muted">Đang chứa: <strong><?php echo $total_products; ?></strong> loại SP</span>
                                                    <span class="text-muted">Tồn: <strong><?php echo number_format($total_quantity); ?></strong> / <?php echo number_format($capacity); ?></span>
                                                </div>
                                                <div class="progress" style="height: 6px; border-radius: 3px; background-color: #f1f3f7;">
                                                    <div class="progress-bar <?php echo $progress_class; ?>" role="progressbar" style="width: <?php echo $percent; ?>%;" aria-valuenow="<?php echo $percent; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                                </div>
                                                <div class="text-end mt-1 text-muted" style="font-size: 0.72rem;">
                                                    Dung tích: <strong><?php echo $percent; ?>%</strong>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

    </div>

    <!-- ==================== TAB 3: TỒN KHO THEO KHO ==================== -->
    <div class="tab-pane fade <?php echo $active_tab === 'inventory' ? 'show active' : ''; ?>" id="inventory-pane" role="tabpanel" aria-labelledby="inventory-tab">
        
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h5 class="fw-bold text-dark mb-0"><i class="fa-solid fa-boxes-stacked text-primary me-2"></i>Bảng quản lý Tồn kho theo kho</h5>
            </div>
        </div>

        <!-- Bộ lọc chọn kho -->
        <div class="card border-0 modern-card mb-4">
            <div class="card-body p-1">
                <form method="GET" action="warehouse_management.php" class="row align-items-center">
                    <input type="hidden" name="tab" value="inventory">
                    <div class="col-12 col-md-6">
                        <label for="inv_warehouse_id" class="form-label fw-bold text-dark mb-1" style="font-size: 0.92rem;">
                            <i class="fa-solid fa-warehouse text-primary me-1"></i> Chọn kho hàng để xem và sửa tồn kho:
                        </label>
                        <select class="form-select custom-select-filter" id="inv_warehouse_id" name="inv_warehouse_id" onchange="this.form.submit()">
                            <?php foreach ($all_warehouses_list as $wh): ?>
                                <option value="<?php echo $wh['warehouse_id']; ?>" <?php echo ($inv_warehouse_id == $wh['warehouse_id']) ? 'selected' : ''; ?>>
                                    <?php echo sanitize($wh['warehouse_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>

        <!-- Cảnh báo nếu có sản phẩm dưới hạn mức an toàn -->
        <?php
        $low_stock_count = 0;
        $out_of_stock_count = 0;
        if (!empty($inventory_items)) {
            foreach ($inventory_items as $item) {
                $act_qty = intval($item['actual_quantity']);
                $saf_qty = intval($item['safety_stock_level']);
                if ($act_qty < $saf_qty) {
                    if ($act_qty === 0) {
                        $out_of_stock_count++;
                    } else {
                        $low_stock_count++;
                    }
                }
            }
        }
        ?>
        <?php if ($low_stock_count > 0 || $out_of_stock_count > 0): ?>
            <div class="alert alert-warning border-0 shadow-sm d-flex align-items-center mb-4 p-3" style="border-radius: 12px; background: linear-gradient(135deg, #fff9db 0%, #fff3cd 100%); border-left: 5px solid #ffc107 !important;">
                <div class="me-3 fs-4 text-warning">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <div>
                    <h6 class="alert-heading fw-bold text-warning-dark mb-1" style="font-size: 0.95rem; color: #856404;">Cảnh báo tồn kho an toàn!</h6>
                    <span class="text-dark" style="font-size: 0.88rem;">
                        Phát hiện <strong><?php echo $low_stock_count + $out_of_stock_count; ?></strong> sản phẩm đang dưới hạn mức an toàn 
                        (trong đó có <strong><?php echo $low_stock_count; ?></strong> sản phẩm tồn thấp và <strong><?php echo $out_of_stock_count; ?></strong> sản phẩm đã hết hàng).
                    </span>
                </div>
            </div>
        <?php endif; ?>

        <!-- Bảng chỉnh sửa tồn kho -->
        <div class="card border-0 modern-card mb-4">
            <?php if (!empty($inventory_items)): ?>
                <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center" style="border-top-left-radius: 12px; border-top-right-radius: 12px; border-bottom: 1px solid #f1f3f7 !important;">
                    <h6 class="fw-bold text-dark mb-0" style="font-size: 0.95rem;">
                        <i class="fa-solid fa-boxes-stacked text-primary me-2"></i> Danh sách sản phẩm tồn kho
                    </h6>
                    <button type="button" class="btn btn-outline-primary rounded-pill px-4 py-2 fw-bold" id="btn_bulk_transfer" disabled style="transition: all 0.2s ease; font-size: 0.85rem;">
                        <i class="fa-solid fa-right-left me-1"></i> Chuyển kệ hàng loạt <span class="badge bg-primary ms-1" id="bulk_transfer_count" style="display: none;">0</span>
                    </button>
                </div>
            <?php endif; ?>
            <div class="card-body p-0">
                <form method="POST" action="warehouse_management.php">
                    <input type="hidden" name="action_post" value="update_inventory">
                    <input type="hidden" name="inv_warehouse_id" value="<?php echo $inv_warehouse_id; ?>">
                    
                    <div class="table-responsive">
                        <table class="table table-clean table-hover align-middle mb-0" style="font-size: 0.9rem;">
                            <thead>
                                <tr class="text-muted">
                                    <th style="width: 50px;" class="text-center">
                                        <input type="checkbox" class="form-check-input" id="check_all_inventory">
                                    </th>
                                    <th>Tên sản phẩm</th>
                                    <th style="width: 150px;">Số lô</th>
                                    <th style="width: 130px;">Hạn dùng</th>
                                    <th style="width: 170px;" class="text-center">Kệ hàng</th>
                                    <th style="width: 170px;" class="text-center">Số lượng tồn</th>
                                    <th style="width: 170px;" class="text-center">Hạn mức an toàn</th>
                                    <th style="width: 120px;" class="text-center">Điều chuyển</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($inventory_items)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-5">
                                            <i class="fa-solid fa-box-open fs-2 d-block mb-3 text-secondary"></i>
                                            Kho hàng này hiện chưa có sản phẩm nào.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($inventory_items as $item): ?>
                                        <?php 
                                        $exp_date = !empty($item['expiry_date']) ? date('d/m/Y', strtotime($item['expiry_date'])) : '-';
                                        $act_qty = intval($item['actual_quantity']);
                                        $saf_qty = intval($item['safety_stock_level']);
                                        $row_class = '';
                                        $qty_border_class = 'border-primary';
                                        $badge_warning = '';
                                        
                                        if ($act_qty < $saf_qty) {
                                            if ($act_qty === 0) {
                                                $row_class = 'table-danger-light';
                                                $qty_border_class = 'border-danger';
                                                $badge_warning = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 ms-2" style="font-size: 0.72rem;"><i class="fa-solid fa-xmark-circle me-0.5"></i> Hết hàng</span>';
                                            } else {
                                                $row_class = 'table-warning-light';
                                                $qty_border_class = 'border-warning';
                                                $badge_warning = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 ms-2" style="color: #b45309 !important; border-color: #f59e0b !important; font-size: 0.72rem;"><i class="fa-solid fa-exclamation-triangle me-0.5"></i> Tồn thấp</span>';
                                            }
                                        }
                                        ?>
                                        <tr class="<?php echo $row_class; ?>">
                                            <td class="text-center">
                                                <input type="checkbox" class="form-check-input check-inventory-item" 
                                                       data-inventory-id="<?php echo $item['inventory_id']; ?>"
                                                       data-product-name="<?php echo htmlspecialchars($item['product_name']); ?>"
                                                       data-batch-number="<?php echo htmlspecialchars($item['batch_number'] ?: 'N/A'); ?>"
                                                       data-from-bin-id="<?php echo $item['bin_id']; ?>"
                                                       data-from-bin-name="<?php echo htmlspecialchars($item['from_bin_name'] ?: 'Không rõ'); ?>"
                                                       data-warehouse-id="<?php echo $item['warehouse_id']; ?>"
                                                       data-actual-quantity="<?php echo $item['actual_quantity']; ?>"
                                                       data-unit="<?php echo htmlspecialchars($item['unit']); ?>">
                                            </td>
                                            <td>
                                                <strong class="text-dark"><?php echo sanitize($item['product_name']); ?></strong><?php echo $badge_warning; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-primary border px-2 py-1 fw-bold"><?php echo sanitize($item['batch_number'] ?: 'N/A'); ?></span>
                                            </td>
                                            <td class="text-secondary"><?php echo $exp_date; ?></td>
                                            <td class="text-center">
                                                <span class="badge bg-secondary bg-opacity-10 text-secondary border px-2.5 py-1.5 rounded-3 fw-bold" style="font-size: 0.8rem;">
                                                    <i class="fa-solid fa-map-pin me-1 text-primary"></i><?php echo sanitize($item['from_bin_name'] ?: 'Không rõ'); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <input type="hidden" name="inventory_ids[]" value="<?php echo $item['inventory_id']; ?>">
                                                <div class="input-group input-group-sm justify-content-center">
                                                    <input type="number" 
                                                           class="form-control form-control-sm text-center fw-bold <?php echo $qty_border_class; ?> mx-auto rounded-3" 
                                                           name="actual_qtys[]" 
                                                           value="<?php echo $item['actual_quantity']; ?>" 
                                                           min="0" 
                                                           required 
                                                           style="max-width: 80px; height: 34px;">
                                                    <span class="input-group-text bg-light text-muted border-0 fw-semibold px-2" style="font-size: 0.8rem; height: 34px; border: 1px solid #cbd5e1 !important; border-left: none !important; border-radius: 0 8px 8px 0;">
                                                        <?php echo sanitize($item['unit']); ?>
                                                    </span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="input-group input-group-sm justify-content-center">
                                                    <input type="number" 
                                                           class="form-control form-control-sm text-center fw-bold border-secondary mx-auto rounded-3" 
                                                           name="safety_levels[]" 
                                                           value="<?php echo $item['safety_stock_level']; ?>" 
                                                           min="0" 
                                                           required 
                                                           style="max-width: 80px; height: 34px;">
                                                    <span class="input-group-text bg-light text-muted border-0 fw-semibold px-2" style="font-size: 0.8rem; height: 34px; border: 1px solid #cbd5e1 !important; border-left: none !important; border-radius: 0 8px 8px 0;">
                                                        <?php echo sanitize($item['unit']); ?>
                                                    </span>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" 
                                                        class="btn btn-sm btn-outline-primary rounded-pill btn-transfer-bin px-2.5 py-1"
                                                        data-inventory-id="<?php echo $item['inventory_id']; ?>"
                                                        data-product-id="<?php echo $item['product_id']; ?>"
                                                        data-product-name="<?php echo htmlspecialchars($item['product_name']); ?>"
                                                        data-batch-id="<?php echo $item['batch_id']; ?>"
                                                        data-batch-number="<?php echo htmlspecialchars($item['batch_number'] ?: 'N/A'); ?>"
                                                        data-from-bin-id="<?php echo $item['bin_id']; ?>"
                                                        data-from-bin-name="<?php echo htmlspecialchars($item['from_bin_name'] ?: 'Không rõ'); ?>"
                                                        data-warehouse-id="<?php echo $item['warehouse_id']; ?>"
                                                        data-actual-quantity="<?php echo $item['actual_quantity']; ?>"
                                                        data-unit="<?php echo htmlspecialchars($item['unit']); ?>"
                                                        style="font-size: 0.78rem;">
                                                    <i class="fa-solid fa-right-left"></i> Chuyển
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <?php if (!empty($inventory_items)): ?>
                        <div class="p-4 bg-light bg-opacity-50 border-top d-flex justify-content-end gap-3" style="border-bottom-left-radius: 12px; border-bottom-right-radius: 12px;">
                            <button type="submit" class="btn btn-modal-save px-4 py-2.5">
                                <i class="fa-solid fa-floppy-disk me-1"></i> Lưu thay đổi
                            </button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

    </div>
</div>


<!-- ==================== MODALS HỆ THỐNG ==================== -->

<!-- 1. MODAL THÊM KHO MỚI -->
<div class="modal fade" id="addWarehouseModal" tabindex="-1" aria-labelledby="addWarehouseModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <form action="warehouse_management.php?tab=warehouse" method="POST">
                <input type="hidden" name="action_post" value="add_warehouse">
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="addWarehouseModalLabel" style="color: #1e3a5f;">
                        <i class="fa-solid fa-plus-circle me-2 text-primary"></i>
                        Thêm kho hàng mới
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="add_warehouse_name" class="form-label fw-semibold">Tên kho / Nhà thuốc <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="add_warehouse_name" name="warehouse_name" required placeholder="Ví dụ: Nhà thuốc Long Châu - Đống Đa">
                    </div>
                    <div class="mb-3">
                        <label for="add_warehouse_type" class="form-label fw-semibold">Loại kho hàng <span class="text-danger">*</span></label>
                        <select class="form-select" id="add_warehouse_type" name="warehouse_type" required>
                            <option value="branch">Branch (Kho chi nhánh / Nhà thuốc lẻ)</option>
                            <option value="central">Central (Kho tổng / Kho trung tâm)</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label for="add_address" class="form-label fw-semibold">Địa chỉ chi tiết</label>
                        <textarea class="form-control" id="add_address" name="address" rows="3" placeholder="Số nhà, tên đường, quận, thành phố..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-modal-save">Lưu lại</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 2. MODAL THÊM ZONE MỚI -->
<div class="modal fade" id="addZoneModal" tabindex="-1" aria-labelledby="addZoneModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <form action="warehouse_management.php?tab=bin" method="POST">
                <input type="hidden" name="action_post" value="add_zone">
                <input type="hidden" name="warehouse_id" value="<?php echo $bin_warehouse_id; ?>">
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="addZoneModalLabel" style="color: #1e3a5f;">
                        <i class="fa-solid fa-plus-circle me-2 text-primary"></i>
                        Thêm Zone mới
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="zone_name" class="form-label fw-semibold">Tên Zone <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="zone_name" name="zone_name" required placeholder="Ví dụ: Zone C">
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold text-muted">Mô tả / Ghi chú khu vực</label>
                        <textarea class="form-control" rows="3" placeholder="Khu vực lưu trữ hàng nước, khu vực hàng khô..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-modal-save">Lưu lại</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 3. MODAL THÊM BIN MỚI VÀO ZONE -->
<div class="modal fade" id="addBinModal" tabindex="-1" aria-labelledby="addBinModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <form action="warehouse_management.php?tab=bin" method="POST">
                <input type="hidden" name="action_post" value="add_bin">
                <input type="hidden" name="warehouse_id" value="<?php echo $bin_warehouse_id; ?>">
                <input type="hidden" id="add_bin_zone_parent" name="zone_parent" value="">
                
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="addBinModalLabel" style="color: #1e3a5f;">
                        <i class="fa-solid fa-cube me-2 text-primary"></i>
                        Thêm Bin mới vào <span id="add_bin_zone_display" class="text-primary"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="bin_name" class="form-label fw-semibold">Tên vị trí / Kệ / Ô (Bin Name) <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="bin_name" name="bin_name" required placeholder="Ví dụ: BIN-C01">
                        <small class="text-muted mt-1 d-block">Tên hiển thị đầy đủ của vị trí sẽ là: <strong>[Tên Zone] - [Tên Bin]</strong></small>
                    </div>
                    <div class="mb-3">
                        <label for="bin_capacity" class="form-label fw-semibold">Sức chứa tối đa (Capacity) <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="bin_capacity" name="capacity" value="1000" min="1" required placeholder="Ví dụ: 1000">
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold text-muted">Ghi chú vị trí</label>
                        <textarea class="form-control" rows="2" placeholder="Ghi chú kệ hàng..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-modal-save">Lưu lại</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ==================== CÁC MODAL LẶP THEO KHO HÀNG (SỬA KHO & XEM KỆ KHO) ==================== -->
<?php foreach ($warehouses as $w): ?>
    <?php
    $w_id = $w['warehouse_id'];
    // Lấy lại bins của kho này để xem chi tiết
    $stmt_bins = $pdo->prepare("SELECT * FROM warehouse_bins WHERE warehouse_id = ? ORDER BY zone_name ASC");
    $stmt_bins->execute([$w_id]);
    $w_bins = $stmt_bins->fetchAll(PDO::FETCH_ASSOC);
    ?>
    
    <!-- Modal Xem Chi Tiết Bins -->
    <div class="modal fade" id="viewWarehouseModal<?php echo $w_id; ?>" tabindex="-1" aria-labelledby="viewWarehouseModalLabel<?php echo $w_id; ?>" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="viewWarehouseModalLabel<?php echo $w_id; ?>" style="color: #1e3a5f;">
                        <i class="fa-solid fa-boxes-stacked me-2 text-primary"></i>
                        Vị trí kệ hàng (Bins) - <?php echo sanitize($w['warehouse_name']); ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="text-muted" style="font-size: 0.9rem;">
                        Danh sách vị trí kệ chi tiết dùng để sắp xếp và quản lý hàng hóa trong kho:
                    </p>
                    <?php if (empty($w_bins)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fa-solid fa-box-open fs-3 d-block mb-2 text-secondary"></i>
                            Kho hàng này chưa được cấu hình vị trí lưu trữ (Bins) nào.
                        </div>
                    <?php else: ?>
                        <div class="list-group list-group-flush" style="max-height: 350px; overflow-y: auto;">
                            <?php foreach ($w_bins as $index => $bin): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center border-0 border-bottom py-3 px-1" style="font-size: 0.92rem;">
                                    <div>
                                        <span class="text-muted me-2" style="font-size: 0.8rem;"><?php echo $index + 1; ?>.</span>
                                        <i class="fa-solid fa-box text-secondary me-2"></i>
                                        <strong><?php echo sanitize($bin['zone_name']); ?></strong>
                                    </div>
                                    <span class="badge bg-light text-dark border rounded-pill px-2.5 py-1">Bin ID: #<?php echo $bin['bin_id']; ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Chỉnh Sửa Kho Hàng -->
    <div class="modal fade" id="editWarehouseModal<?php echo $w_id; ?>" tabindex="-1" aria-labelledby="editWarehouseModalLabel<?php echo $w_id; ?>" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <form action="warehouse_management.php?tab=warehouse&page_wh=<?php echo $page_wh; ?>&search_wh=<?php echo $search_wh; ?>&type_wh=<?php echo $type_wh; ?>" method="POST">
                    <input type="hidden" name="action_post" value="edit_warehouse">
                    <input type="hidden" name="warehouse_id" value="<?php echo $w_id; ?>">
                    <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                        <h5 class="modal-title fw-bold" id="editWarehouseModalLabel<?php echo $w_id; ?>" style="color: #1e3a5f;">
                            <i class="fa-solid fa-pen-to-square me-2 text-primary"></i>
                            Chỉnh sửa thông tin kho hàng
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label for="edit_warehouse_name<?php echo $w_id; ?>" class="form-label fw-semibold">Tên kho / Nhà thuốc <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit_warehouse_name<?php echo $w_id; ?>" name="warehouse_name" value="<?php echo sanitize($w['warehouse_name']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_warehouse_type<?php echo $w_id; ?>" class="form-label fw-semibold">Loại kho hàng <span class="text-danger">*</span></label>
                            <select class="form-select" id="edit_warehouse_type<?php echo $w_id; ?>" name="warehouse_type" required>
                                <option value="branch" <?php echo $w['warehouse_type'] === 'branch' ? 'selected' : ''; ?>>Branch (Kho chi nhánh / Nhà thuốc lẻ)</option>
                                <option value="central" <?php echo $w['warehouse_type'] === 'central' ? 'selected' : ''; ?>>Central (Kho tổng / Kho trung tâm)</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label for="edit_address<?php echo $w_id; ?>" class="form-label fw-semibold">Địa chỉ chi tiết</label>
                            <textarea class="form-control" id="edit_address<?php echo $w_id; ?>" name="address" rows="3" placeholder="Số nhà, tên đường..."><?php echo sanitize($w['address'] ?? ''); ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                        <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-modal-save">Cập nhật kho</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>


<!-- ==================== CÁC MODAL LẶP THEO BINS CỦA KHO ĐANG CHỌN (XEM SẢN PHẨM & SỬA BIN) ==================== -->
<?php foreach ($db_bins as $b): ?>
    <?php
    $b_id = $b['bin_id'];
    $full_name = trim($b['zone_name']);
    $z_parent = '';
    $b_self = $full_name;
    
    if (strpos($full_name, ' - ') !== false) {
        list($z_parent, $b_self) = explode(' - ', $full_name, 2);
        $z_parent = trim($z_parent);
        $b_self = trim($b_self);
    }
    $products_list = $bin_products[$b_id] ?? [];
    ?>
    
    <!-- Modal Xem sản phẩm trong kệ -->
    <div class="modal fade" id="binProductsModal<?php echo $b_id; ?>" tabindex="-1" aria-labelledby="binProductsModalLabel<?php echo $b_id; ?>" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="binProductsModalLabel<?php echo $b_id; ?>" style="color: #1e3a5f;">
                        <i class="fa-solid fa-boxes-stacked me-2 text-primary"></i>
                        Danh sách sản phẩm tại kệ <?php echo sanitize($full_name); ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <?php if (empty($products_list)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fa-solid fa-box-open fs-3 d-block mb-2 text-secondary"></i>
                            Kệ hàng này hiện đang trống.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-clean-modal table-hover align-middle mb-0" style="font-size: 0.88rem;">
                                <thead>
                                    <tr class="text-muted">
                                        <th>Tên sản phẩm</th>
                                        <th style="width: 140px;">Số lô</th>
                                        <th style="width: 130px;" class="text-end">Số lượng</th>
                                        <th style="width: 130px;" class="text-center">Hạn dùng</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($products_list as $prod): ?>
                                        <?php 
                                        $exp_date = !empty($prod['expiry_date']) ? date('d/m/Y', strtotime($prod['expiry_date'])) : '-';
                                        ?>
                                        <tr>
                                            <td><strong class="text-dark"><?php echo sanitize($prod['product_name']); ?></strong></td>
                                            <td><span class="badge bg-light text-primary border px-2 py-1 fw-bold"><?php echo sanitize($prod['batch_number']); ?></span></td>
                                            <td class="text-end fw-bold text-dark"><?php echo number_format($prod['actual_quantity']) . ' ' . sanitize($prod['unit']); ?></td>
                                            <td class="text-center text-secondary"><?php echo $exp_date; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Sửa Bin -->
    <div class="modal fade" id="editBinModal<?php echo $b_id; ?>" tabindex="-1" aria-labelledby="editBinModalLabel<?php echo $b_id; ?>" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <form action="warehouse_management.php?tab=bin&bin_warehouse_id=<?php echo $bin_warehouse_id; ?>" method="POST">
                    <input type="hidden" name="action_post" value="edit_bin">
                    <input type="hidden" name="warehouse_id" value="<?php echo $bin_warehouse_id; ?>">
                    <input type="hidden" name="bin_id" value="<?php echo $b_id; ?>">
                    
                    <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                        <h5 class="modal-title fw-bold" id="editBinModalLabel<?php echo $b_id; ?>" style="color: #1e3a5f;">
                            <i class="fa-solid fa-pen-to-square me-2 text-primary"></i>
                            Chỉnh sửa vị trí lưu trữ
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label for="edit_zone_parent<?php echo $b_id; ?>" class="form-label fw-semibold">Thuộc Zone <span class="text-danger">*</span></label>
                            <select class="form-select" id="edit_zone_parent<?php echo $b_id; ?>" name="zone_parent" required>
                                <?php foreach (array_keys($zones_data) as $z_opt): ?>
                                    <option value="<?php echo sanitize($z_opt); ?>" <?php echo $z_parent === $z_opt ? 'selected' : ''; ?>>
                                        <?php echo sanitize($z_opt); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="edit_bin_name<?php echo $b_id; ?>" class="form-label fw-semibold">Tên vị trí / Kệ / Ô <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit_bin_name<?php echo $b_id; ?>" name="bin_name" value="<?php echo sanitize($b_self); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_bin_capacity<?php echo $b_id; ?>" class="form-label fw-semibold">Sức chứa tối đa (Capacity) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="edit_bin_capacity<?php echo $b_id; ?>" name="capacity" value="<?php echo intval($b['capacity'] ?? 1000); ?>" min="1" required placeholder="Ví dụ: 1000">
                        </div>
                    </div>
                    <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                        <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-modal-save">Cập nhật vị trí</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>


<!-- Modal Điều Chuyển Kệ Hàng Nội Bộ -->
<div class="modal fade" id="transferBinModal" tabindex="-1" aria-labelledby="transferBinModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <form id="transferBinForm">
                <input type="hidden" name="inventory_id" id="t_inventory_id">
                <input type="hidden" name="warehouse_id" id="t_warehouse_id">
                
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="transferBinModalLabel" style="color: #1e3a5f;">
                        <i class="fa-solid fa-right-left me-2 text-primary"></i>
                        Điều chuyển kệ hàng nội bộ
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-danger d-none" id="t_error_alert" role="alert" style="font-size: 0.88rem; border-radius: 8px;"></div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted mb-1" style="font-size: 0.85rem;">Sản phẩm:</label>
                        <input type="text" class="form-control bg-light" id="t_product_name" readonly style="font-weight: 600;">
                    </div>
                    <div class="row mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold text-muted mb-1" style="font-size: 0.85rem;">Số lô:</label>
                            <input type="text" class="form-control bg-light" id="t_batch_number" readonly style="font-weight: 600;">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold text-muted mb-1" style="font-size: 0.85rem;">Kệ hiện tại:</label>
                            <input type="text" class="form-control bg-light" id="t_from_bin_name" readonly style="font-weight: 600;">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted mb-1" style="font-size: 0.85rem;">Số lượng tồn khả dụng:</label>
                        <div class="input-group">
                            <input type="text" class="form-control bg-light" id="t_available_qty" readonly style="font-weight: 600;">
                            <span class="input-group-text bg-light border-start-0 text-muted" id="t_unit_label" style="font-size: 0.82rem;"></span>
                        </div>
                    </div>
                    <hr class="my-3 text-muted" style="opacity: 0.2;">
                    <div class="mb-3">
                        <label for="t_quantity" class="form-label fw-semibold text-dark mb-1">Số lượng cần chuyển <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="t_quantity" name="quantity" min="1" required placeholder="Nhập số lượng">
                            <button class="btn btn-outline-secondary px-3" type="button" id="t_btn_select_all" style="font-size: 0.82rem; font-weight: 600; border-color: #cbd5e1; border-left: none; border-right: none;">Tất cả</button>
                            <span class="input-group-text bg-light text-muted" id="t_unit_addon" style="font-size: 0.82rem;"></span>
                        </div>
                        <small class="text-muted d-block mt-1">Phải lớn hơn 0 và nhỏ hơn hoặc bằng tồn thực tế.</small>
                    </div>
                    <div class="mb-2">
                        <label for="t_to_bin_id" class="form-label fw-semibold text-dark mb-1">Chọn kệ đích (To Bin) <span class="text-danger">*</span></label>
                        <select class="form-select" id="t_to_bin_id" name="to_bin_id" required>
                            <option value="">-- Đang tải danh sách kệ... --</option>
                        </select>
                        <small class="text-muted d-block mt-1">Chỉ hiển thị các kệ thuộc cùng một kho hàng này.</small>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Hủy bỏ</button>
                    <button type="submit" class="btn btn-modal-save" id="t_btn_submit">Xác nhận chuyển</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Điều Chuyển Kệ Hàng Loạt -->
<div class="modal fade" id="bulkTransferModal" tabindex="-1" aria-labelledby="bulkTransferModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <form id="bulkTransferForm">
                <input type="hidden" name="warehouse_id" id="bulk_warehouse_id" value="<?php echo $inv_warehouse_id; ?>">
                
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="bulkTransferModalLabel" style="color: #1e3a5f;">
                        <i class="fa-solid fa-right-left me-2 text-primary"></i>
                        Điều chuyển kệ hàng loạt (<span id="bulk_selected_count_display">0</span> sản phẩm)
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-danger d-none" id="bulk_error_alert" role="alert" style="font-size: 0.88rem; border-radius: 8px;"></div>
                    
                    <div class="table-responsive mb-3 border rounded-3 overflow-hidden">
                        <table class="table table-clean-modal table-hover align-middle mb-0" style="font-size: 0.88rem;">
                            <thead class="table-light">
                                <tr class="text-muted">
                                    <th>Sản phẩm / Số lô</th>
                                    <th>Kệ hiện tại</th>
                                    <th class="text-center" style="width: 120px;">Tồn thực tế</th>
                                    <th class="text-center" style="width: 150px;">Số lượng chuyển</th>
                                </tr>
                            </thead>
                            <tbody id="bulk_transfer_items_tbody">
                                <!-- Chèn động các dòng bằng JS -->
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="mb-2">
                        <label for="bulk_to_bin_id" class="form-label fw-semibold text-dark mb-1">Chọn kệ đích chung (To Bin) <span class="text-danger">*</span></label>
                        <select class="form-select" id="bulk_to_bin_id" name="to_bin_id" required>
                            <option value="">-- Đang tải danh sách kệ... --</option>
                        </select>
                        <small class="text-muted d-block mt-1">Các sản phẩm được chọn sẽ được chuyển sang vị trí kệ mới này.</small>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Hủy bỏ</button>
                    <button type="submit" class="btn btn-modal-save" id="bulk_btn_submit">Xác nhận chuyển hàng loạt</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Javascript helper để gán Zone cha cho Modal thêm bin & xử lý AJAX điều chuyển kệ -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function setAddBinZone(button) {
    const zone = button.getAttribute('data-zone');
    document.getElementById('add_bin_zone_parent').value = zone;
    document.getElementById('add_bin_zone_display').innerText = zone;
}

document.addEventListener("DOMContentLoaded", function() {
    // Xử lý sự kiện mở Modal Điều Chuyển Kệ
    const transferForm = document.getElementById("transferBinForm");
    const errorAlert = document.getElementById("t_error_alert");
    const toBinSelect = document.getElementById("t_to_bin_id");
    const quantityInput = document.getElementById("t_quantity");
    const submitBtn = document.getElementById("t_btn_submit");
    const selectAllBtn = document.getElementById("t_btn_select_all");
    
    if (selectAllBtn && quantityInput) {
        selectAllBtn.addEventListener("click", function() {
            quantityInput.value = quantityInput.max;
        });
    }
    
    // Khởi tạo Bootstrap Modal instance
    let transferModalInstance = null;
    const transferModalEl = document.getElementById("transferBinModal");
    if (transferModalEl) {
        transferModalInstance = new bootstrap.Modal(transferModalEl);
    }
    
    document.querySelectorAll(".btn-transfer-bin").forEach(btn => {
        btn.addEventListener("click", function() {
            // Reset form & alert
            transferForm.reset();
            errorAlert.classList.add("d-none");
            errorAlert.innerText = "";
            toBinSelect.innerHTML = '<option value="">-- Đang tải danh sách kệ... --</option>';
            submitBtn.disabled = true;
            
            const invId = this.getAttribute("data-inventory-id");
            const prodId = this.getAttribute("data-product-id");
            const prodName = this.getAttribute("data-product-name");
            const batchId = this.getAttribute("data-batch-id");
            const batchNum = this.getAttribute("data-batch-number");
            const fromBinId = this.getAttribute("data-from-bin-id");
            const fromBinName = this.getAttribute("data-from-bin-name");
            const warehouseId = this.getAttribute("data-warehouse-id");
            const actualQty = parseInt(this.getAttribute("data-actual-quantity") || 0);
            const unit = this.getAttribute("data-unit");
            
            // Điền thông tin cố định vào form
            document.getElementById("t_inventory_id").value = invId;
            document.getElementById("t_warehouse_id").value = warehouseId;
            document.getElementById("t_product_name").value = prodName;
            document.getElementById("t_batch_number").value = batchNum;
            document.getElementById("t_from_bin_name").value = fromBinName;
            document.getElementById("t_available_qty").value = actualQty.toLocaleString();
            
            document.getElementById("t_unit_label").innerText = unit;
            document.getElementById("t_unit_addon").innerText = unit;
            
            // Thiết lập ràng buộc số lượng
            quantityInput.max = actualQty;
            quantityInput.min = 1;
            
            if (actualQty <= 0) {
                errorAlert.classList.remove("d-none");
                errorAlert.innerText = "Sản phẩm hiện đang có số lượng tồn bằng 0, không thể điều chuyển!";
                submitBtn.disabled = true;
            } else {
                submitBtn.disabled = false;
            }
            
            // Hiển thị modal trước
            if (transferModalInstance) {
                transferModalInstance.show();
            }
            
            // Gọi AJAX lấy danh sách kệ của kho hàng hiện tại
            fetch(`warehouse_management.php?action=get_warehouse_bins&warehouse_id=${warehouseId}`)
                .then(res => {
                    if (!res.ok) throw new Error("Lỗi tải danh sách kệ");
                    return res.json();
                })
                .then(bins => {
                    toBinSelect.innerHTML = '';
                    
                    // Lọc bỏ kệ hiện tại của sản phẩm
                    const filteredBins = bins.filter(b => b.bin_id != fromBinId);
                    
                    if (filteredBins.length === 0) {
                        toBinSelect.innerHTML = '<option value="">-- Kho không có kệ khác khả dụng --</option>';
                        submitBtn.disabled = true;
                        errorAlert.classList.remove("d-none");
                        errorAlert.innerText = "Kho hàng này hiện không có kệ khác để thực hiện điều chuyển!";
                        return;
                    }
                    
                    toBinSelect.innerHTML = '<option value="">-- Chọn kệ đích --</option>';
                    filteredBins.forEach(b => {
                        const opt = document.createElement("option");
                        opt.value = b.bin_id;
                        opt.innerText = b.zone_name + " (Đang chứa: " + parseInt(b.total_qty).toLocaleString() + " / " + parseInt(b.capacity).toLocaleString() + ")";
                        toBinSelect.appendChild(opt);
                    });
                })
                .catch(err => {
                    console.error(err);
                    toBinSelect.innerHTML = '<option value="">-- Lỗi tải danh sách kệ --</option>';
                    errorAlert.classList.remove("d-none");
                    errorAlert.innerText = "Không thể tải danh sách kệ hàng từ hệ thống!";
                });
        });
    });
    
    // Xử lý gửi Form AJAX POST
    if (transferForm) {
        transferForm.addEventListener("submit", function(e) {
            e.preventDefault();
            
            const qty = parseInt(quantityInput.value || 0);
            const maxQty = parseInt(quantityInput.max || 0);
            const toBinId = toBinSelect.value;
            
            errorAlert.classList.add("d-none");
            errorAlert.innerText = "";
            
            // Client-side validations
            if (qty <= 0) {
                errorAlert.classList.remove("d-none");
                errorAlert.innerText = "Số lượng điều chuyển phải lớn hơn 0!";
                return;
            }
            
            if (qty > maxQty) {
                errorAlert.classList.remove("d-none");
                errorAlert.innerText = `Số lượng điều chuyển không được lớn hơn tồn kho thực tế (${maxQty.toLocaleString()})!`;
                return;
            }
            
            if (!toBinId) {
                errorAlert.classList.remove("d-none");
                errorAlert.innerText = "Vui lòng chọn kệ hàng đích!";
                return;
            }
            
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Đang xử lý...';
            
            const formData = new FormData(this);
            
            fetch("warehouse_management.php?action=move_bin", {
                method: "POST",
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert("Điều chuyển vị trí kệ hàng thành công!");
                    const warehouseId = document.getElementById("t_warehouse_id").value;
                    window.location.href = `warehouse_management.php?tab=inventory&inv_warehouse_id=${warehouseId}`;
                } else {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = "Xác nhận chuyển";
                    errorAlert.classList.remove("d-none");
                    errorAlert.innerText = data.error || "Có lỗi xảy ra trong quá trình điều chuyển!";
                }
            })
            .catch(err => {
                console.error(err);
                submitBtn.disabled = false;
                submitBtn.innerHTML = "Xác nhận chuyển";
                errorAlert.classList.remove("d-none");
                errorAlert.innerText = "Lỗi kết nối mạng, vui lòng thử lại!";
            });
        });
    }
    
    // --- XỬ LÝ CHỌN CHECKBOX & ĐIỀU CHUYỂN HÀNG LOẠT ---
    const checkAll = document.getElementById("check_all_inventory");
    const checkItems = document.querySelectorAll(".check-inventory-item");
    const btnBulkTransfer = document.getElementById("btn_bulk_transfer");
    const bulkTransferCount = document.getElementById("bulk_transfer_count");
    
    // Khởi tạo Bootstrap Modal hàng loạt
    let bulkTransferModalInstance = null;
    const bulkModalEl = document.getElementById("bulkTransferModal");
    if (bulkModalEl) {
        bulkTransferModalInstance = new bootstrap.Modal(bulkModalEl);
    }
    
    function updateBulkButtonState() {
        const checkedCount = document.querySelectorAll(".check-inventory-item:checked").length;
        if (checkedCount > 0) {
            btnBulkTransfer.disabled = false;
            bulkTransferCount.style.display = "inline-block";
            bulkTransferCount.innerText = checkedCount;
            btnBulkTransfer.classList.remove("btn-outline-primary");
            btnBulkTransfer.classList.add("btn-primary");
            btnBulkTransfer.style.color = "#ffffff";
        } else {
            btnBulkTransfer.disabled = true;
            bulkTransferCount.style.display = "none";
            btnBulkTransfer.classList.remove("btn-primary");
            btnBulkTransfer.classList.add("btn-outline-primary");
            btnBulkTransfer.style.color = "";
        }
    }
    
    if (checkAll) {
        checkAll.addEventListener("change", function() {
            checkItems.forEach(item => {
                item.checked = this.checked;
            });
            updateBulkButtonState();
        });
    }
    
    checkItems.forEach(item => {
        item.addEventListener("change", function() {
            if (!this.checked && checkAll) {
                checkAll.checked = false;
            }
            updateBulkButtonState();
        });
    });
    
    if (btnBulkTransfer) {
        btnBulkTransfer.addEventListener("click", function() {
            const checkedItems = document.querySelectorAll(".check-inventory-item:checked");
            if (checkedItems.length === 0) return;
            
            const tbody = document.getElementById("bulk_transfer_items_tbody");
            const countDisplay = document.getElementById("bulk_selected_count_display");
            const toBinSelectBulk = document.getElementById("bulk_to_bin_id");
            const errorAlertBulk = document.getElementById("bulk_error_alert");
            const formBulk = document.getElementById("bulkTransferForm");
            const submitBtnBulk = document.getElementById("bulk_btn_submit");
            
            // Clear previous errors & load placeholder
            errorAlertBulk.classList.add("d-none");
            errorAlertBulk.innerText = "";
            toBinSelectBulk.innerHTML = '<option value="">-- Đang tải danh sách kệ... --</option>';
            submitBtnBulk.disabled = true;
            
            tbody.innerHTML = "";
            countDisplay.innerText = checkedItems.length;
            
            let warehouseId = null;
            
            // Nạp danh sách sản phẩm được chọn vào bảng trong Modal
            checkedItems.forEach(item => {
                const invId = item.getAttribute("data-inventory-id");
                const prodName = item.getAttribute("data-product-name");
                const batchNum = item.getAttribute("data-batch-number");
                const fromBinName = item.getAttribute("data-from-bin-name");
                const actualQty = parseInt(item.getAttribute("data-actual-quantity") || 0);
                const unit = item.getAttribute("data-unit");
                warehouseId = item.getAttribute("data-warehouse-id");
                
                const tr = document.createElement("tr");
                tr.innerHTML = `
                    <td>
                        <strong class="text-dark">${prodName}</strong>
                        <div class="text-muted" style="font-size: 0.76rem; margin-top: 1px;">Lô: <span class="badge bg-light text-primary border fw-semibold px-2 py-0.5">${batchNum}</span></div>
                        <input type="hidden" name="inventory_ids[]" value="${invId}">
                    </td>
                    <td>
                        <span class="badge bg-secondary bg-opacity-10 text-secondary border px-2 py-1 rounded-3" style="font-size: 0.78rem;">
                            <i class="fa-solid fa-map-pin me-1 text-primary"></i>${fromBinName}
                        </span>
                    </td>
                    <td class="text-center fw-bold text-secondary">${actualQty.toLocaleString()} ${unit}</td>
                    <td>
                        <div class="input-group input-group-sm justify-content-center">
                            <input type="number" 
                                   class="form-control form-control-sm text-center fw-bold border-primary mx-auto rounded-3" 
                                   name="quantities[]" 
                                   value="${actualQty}" 
                                   min="1" 
                                   max="${actualQty}" 
                                   required 
                                   style="max-width: 90px; height: 34px;">
                            <span class="input-group-text bg-light text-muted border-0 fw-semibold px-2" style="font-size: 0.8rem; height: 34px; border: 1px solid #cbd5e1 !important; border-left: none !important; border-radius: 0 8px 8px 0;">
                                ${unit}
                            </span>
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);
            });
            
            // Lưu warehouse_id vào trường ẩn
            document.getElementById("bulk_warehouse_id").value = warehouseId;
            
            // Hiển thị modal hàng loạt
            if (bulkTransferModalInstance) {
                bulkTransferModalInstance.show();
            }
            
            // Tải danh sách kệ của kho hàng
            if (warehouseId) {
                fetch(`warehouse_management.php?action=get_warehouse_bins&warehouse_id=${warehouseId}`)
                    .then(res => {
                        if (!res.ok) throw new Error("Lỗi tải danh sách kệ");
                        return res.json();
                    })
                    .then(bins => {
                        toBinSelectBulk.innerHTML = '';
                        if (bins.length === 0) {
                            toBinSelectBulk.innerHTML = '<option value="">-- Kho không có kệ khả dụng --</option>';
                            submitBtnBulk.disabled = true;
                            errorAlertBulk.classList.remove("d-none");
                            errorAlertBulk.innerText = "Kho hàng này hiện không có kệ nào khả dụng!";
                            return;
                        }
                        
                        toBinSelectBulk.innerHTML = '<option value="">-- Chọn kệ đích --</option>';
                        bins.forEach(b => {
                            const opt = document.createElement("option");
                            opt.value = b.bin_id;
                            opt.innerText = b.zone_name + " (Đang chứa: " + parseInt(b.total_qty).toLocaleString() + " / " + parseInt(b.capacity).toLocaleString() + ")";
                            toBinSelectBulk.appendChild(opt);
                        });
                        submitBtnBulk.disabled = false;
                    })
                    .catch(err => {
                        console.error(err);
                        toBinSelectBulk.innerHTML = '<option value="">-- Lỗi tải danh sách kệ --</option>';
                        errorAlertBulk.classList.remove("d-none");
                        errorAlertBulk.innerText = "Không thể tải danh sách kệ hàng từ hệ thống!";
                    });
            }
        });
    }
    // Xử lý submit form hàng loạt
    const bulkTransferForm = document.getElementById("bulkTransferForm");
    if (bulkTransferForm) {
        bulkTransferForm.addEventListener("submit", function(e) {
            e.preventDefault();
            
            const errorAlertBulk = document.getElementById("bulk_error_alert");
            const submitBtnBulk = document.getElementById("bulk_btn_submit");
            const toBinId = document.getElementById("bulk_to_bin_id").value;
            
            errorAlertBulk.classList.add("d-none");
            errorAlertBulk.innerText = "";
            
            if (!toBinId) {
                errorAlertBulk.classList.remove("d-none");
                errorAlertBulk.innerText = "Vui lòng chọn kệ đích chung!";
                return;
            }
            
            // Client-side validation cho từng dòng trong modal
            let qtyValid = true;
            let qtyErrorMessage = "";
            
            document.querySelectorAll("#bulk_transfer_items_tbody tr").forEach(tr => {
                const qtyInput = tr.querySelector("input[name='quantities[]']");
                const qty = parseInt(qtyInput.value || 0);
                const maxQty = parseInt(qtyInput.max || 0);
                const prodName = tr.querySelector("strong").innerText;
                
                if (qty <= 0) {
                    qtyValid = false;
                    qtyErrorMessage = `Số lượng cần chuyển của sản phẩm "${prodName}" phải lớn hơn 0!`;
                } else if (qty > maxQty) {
                    qtyValid = false;
                    qtyErrorMessage = `Số lượng cần chuyển của sản phẩm "${prodName}" không được vượt quá số lượng tồn (${maxQty})!`;
                }
            });
            
            if (!qtyValid) {
                errorAlertBulk.classList.remove("d-none");
                errorAlertBulk.innerText = qtyErrorMessage;
                return;
            }
            
            submitBtnBulk.disabled = true;
            submitBtnBulk.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Đang xử lý...';
            
            const formData = new FormData(this);
            const warehouseId = document.getElementById("bulk_warehouse_id").value;
            
            fetch("warehouse_management.php?action=bulk_move_bin", {
                method: "POST",
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert("Điều chuyển hàng loạt các sản phẩm thành công!");
                    window.location.href = `warehouse_management.php?tab=inventory&inv_warehouse_id=${warehouseId}`;
                } else {
                    submitBtnBulk.disabled = false;
                    submitBtnBulk.innerHTML = "Xác nhận chuyển hàng loạt";
                    errorAlertBulk.classList.remove("d-none");
                    errorAlertBulk.innerText = data.error || "Có lỗi xảy ra trong quá trình điều chuyển hàng loạt!";
                }
            })
            .catch(err => {
                console.error(err);
                submitBtnBulk.disabled = false;
                submitBtnBulk.innerHTML = "Xác nhận chuyển hàng loạt";
                errorAlertBulk.classList.remove("d-none");
                errorAlertBulk.innerText = "Lỗi kết nối mạng, vui lòng thử lại!";
            });
        });
    }
    
    // --- XỬ LÝ CÂN BẰNG TẢI KỆ HÀNG TỰ ĐỘNG ---
    const btnAutoBalance = document.getElementById("btn_auto_balance");
    if (btnAutoBalance) {
        btnAutoBalance.addEventListener("click", function() {
            const warehouseId = this.getAttribute("data-warehouse-id");
            if (!warehouseId) return;

            Swal.fire({
                title: 'Cân bằng tải kệ hàng?',
                text: 'Hệ thống sẽ tự động tính toán và di chuyển bớt sản phẩm từ các kệ quá tải sang các kệ còn không gian trống để cân đối tải lượng. Bạn có chắc chắn muốn thực hiện?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#1250b5',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Đồng ý phân bổ',
                cancelButtonText: 'Hủy bỏ'
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Đang xử lý...',
                        text: 'Vui lòng chờ trong giây lát.',
                        allowOutsideClick: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    const formData = new FormData();
                    formData.append('warehouse_id', warehouseId);

                    fetch('warehouse_management.php?action=auto_balance_bins', {
                        method: 'POST',
                        body: formData
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            let movesText = '';
                            if (data.moves && data.moves.length > 0) {
                                movesText = '<div class="text-start mt-3" style="max-height: 200px; overflow-y: auto; font-size: 0.82rem; border-top: 1px solid #eee; padding-top: 10px;">';
                                data.moves.forEach(m => {
                                    movesText += `<div>• Đã chuyển <strong>${m.quantity}</strong> SP <strong>${m.product_name}</strong> (Lô ${m.batch_number}) từ <em>${m.from_bin}</em> sang <em>${m.to_bin}</em></div>`;
                                });
                                movesText += '</div>';
                            } else {
                                movesText = '<p class="mt-2">Các kệ hàng hiện đang ở trạng thái cân bằng lý tưởng, không cần di chuyển thêm sản phẩm nào.</p>';
                            }

                            Swal.fire({
                                title: 'Thành công!',
                                html: `Đã thực hiện phân bổ đều sản phẩm thành công.${movesText}`,
                                icon: 'success',
                                confirmButtonColor: '#1250b5'
                            }).then(() => {
                                window.location.href = `warehouse_management.php?tab=bin&bin_warehouse_id=${warehouseId}`;
                            });
                        } else {
                            Swal.fire({
                                title: 'Thất bại!',
                                text: data.error || 'Có lỗi xảy ra trong quá trình cân bằng tải kệ hàng!',
                                icon: 'error',
                                confirmButtonColor: '#1250b5'
                            });
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        Swal.fire({
                            title: 'Lỗi mạng!',
                            text: 'Không thể kết nối đến máy chủ. Vui lòng thử lại!',
                            icon: 'error',
                            confirmButtonColor: '#1250b5'
                        });
                    });
                }
            });
        });
    }
});
</script>

<?php
include 'footer.php';
?>
