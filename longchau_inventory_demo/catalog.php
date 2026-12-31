<?php
require_once 'config.php';
require_login();

$action = sanitize($_GET['action'] ?? 'list');
$id = intval($_GET['id'] ?? 0);

// Xác định tab đang active (category = danh mục, product = sản phẩm)
$active_tab = sanitize($_GET['tab'] ?? 'category');
if (!in_array($active_tab, ['category', 'product'])) {
    $active_tab = 'category';
}

// ==================== XỬ LÝ HÀNH ĐỘNG GET (XÓA) ====================

// 1. Xóa danh mục
if ($action === 'delete_category' && $id > 0) {
    try {
        // Kiểm tra xem danh mục có sản phẩm nào đang liên kết không
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
        $stmt->execute([$id]);
        $has_products = $stmt->fetchColumn() > 0;

        if ($has_products) {
            set_flash_message('danger', 'Không thể xóa danh mục này vì đang có sản phẩm thuộc danh mục! Vui lòng xóa hoặc chuyển sản phẩm sang danh mục khác trước.');
        } else {
            $stmt = $pdo->prepare("DELETE FROM categories WHERE category_id = ?");
            $stmt->execute([$id]);
            set_flash_message('success', 'Xóa danh mục sản phẩm thành công!');
        }
    } catch (PDOException $e) {
        set_flash_message('danger', 'Lỗi khi xóa danh mục: ' . $e->getMessage());
    }
    redirect('catalog.php?tab=category');
}

// 2. Xóa sản phẩm
if ($action === 'delete_product' && $id > 0) {
    try {
        // Kiểm tra xem sản phẩm có đang chứa hàng tồn ở kho nào không (actual_quantity > 0)
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_inventory WHERE product_id = ? AND actual_quantity > 0");
        $stmt->execute([$id]);
        $has_stock = $stmt->fetchColumn() > 0;

        // Kiểm tra xem sản phẩm có trong lệnh chuyển kho nào không
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM transfer_items WHERE product_id = ?");
        $stmt->execute([$id]);
        $has_transfers = $stmt->fetchColumn() > 0;

        if ($has_stock) {
            set_flash_message('danger', 'Không thể xóa sản phẩm này vì vẫn còn hàng tồn kho tại các vị trí kệ hàng!');
        } elseif ($has_transfers) {
            set_flash_message('danger', 'Không thể xóa sản phẩm này vì sản phẩm đã có lịch sử luân chuyển hàng hóa liên quan!');
        } else {
            // Xóa sản phẩm khỏi bảng products
            // Xóa cả bản ghi trong bảng warehouse_inventory nếu có actual_quantity = 0 để làm sạch CSDL
            $stmt = $pdo->prepare("DELETE FROM warehouse_inventory WHERE product_id = ?");
            $stmt->execute([$id]);

            $stmt = $pdo->prepare("DELETE FROM products WHERE product_id = ?");
            $stmt->execute([$id]);
            set_flash_message('success', 'Xóa sản phẩm thành công!');
        }
    } catch (PDOException $e) {
        set_flash_message('danger', 'Lỗi khi xóa sản phẩm: ' . $e->getMessage());
    }
    redirect('catalog.php?tab=product');
}

// ==================== XỬ LÝ HÀNH ĐỘNG POST (THÊM / SỬA) ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action_post = sanitize($_POST['action_post'] ?? '');

    // 1. Thêm danh mục
    if ($action_post === 'add_category') {
        $category_name = trim($_POST['category_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = sanitize($_POST['status'] ?? 'active');

        if (empty($category_name)) {
            set_flash_message('danger', 'Vui lòng nhập tên danh mục!');
            redirect('catalog.php?tab=category');
        }

        try {
            // Kiểm tra trùng tên danh mục
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE category_name = ?");
            $stmt->execute([$category_name]);
            if ($stmt->fetchColumn() > 0) {
                set_flash_message('danger', 'Tên danh mục này đã tồn tại!');
            } else {
                $stmt = $pdo->prepare("INSERT INTO categories (category_name, description, status, parent_id) VALUES (?, ?, ?, NULL)");
                $stmt->execute([$category_name, $description, $status]);
                set_flash_message('success', 'Thêm danh mục mới thành công!');
            }
        } catch (PDOException $e) {
            set_flash_message('danger', 'Lỗi khi thêm danh mục: ' . $e->getMessage());
        }
        redirect('catalog.php?tab=category');
    }

    // 2. Sửa danh mục
    if ($action_post === 'edit_category') {
        $category_id = intval($_POST['category_id'] ?? 0);
        $category_name = trim($_POST['category_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = sanitize($_POST['status'] ?? 'active');

        if ($category_id <= 0 || empty($category_name)) {
            set_flash_message('danger', 'Thông tin cập nhật danh mục không hợp lệ!');
            redirect('catalog.php?tab=category');
        }

        try {
            // Kiểm tra trùng tên danh mục khác
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE category_name = ? AND category_id != ?");
            $stmt->execute([$category_name, $category_id]);
            if ($stmt->fetchColumn() > 0) {
                set_flash_message('danger', 'Tên danh mục này đã tồn tại!');
            } else {
                $stmt = $pdo->prepare("UPDATE categories SET category_name = ?, description = ?, status = ? WHERE category_id = ?");
                $stmt->execute([$category_name, $description, $status, $category_id]);
                set_flash_message('success', 'Cập nhật danh mục thành công!');
            }
        } catch (PDOException $e) {
            set_flash_message('danger', 'Lỗi khi cập nhật danh mục: ' . $e->getMessage());
        }
        redirect('catalog.php?tab=category');
    }

    // 3. Thêm sản phẩm
    if ($action_post === 'add_product') {
        $product_name = trim($_POST['product_name'] ?? '');
        $active_ingredient = trim($_POST['active_ingredient'] ?? '');
        $dosage_concentration = trim($_POST['dosage_concentration'] ?? '');
        $unit = trim($_POST['unit'] ?? '');
        $price = floatval($_POST['price'] ?? 0);
        $storage_condition = trim($_POST['storage_condition'] ?? '');
        $status = sanitize($_POST['status'] ?? 'active');
        $category_id = intval($_POST['category_id'] ?? 0);

        if (empty($product_name) || $category_id <= 0) {
            set_flash_message('danger', 'Vui lòng điền tên sản phẩm và chọn danh mục sản phẩm!');
            redirect('catalog.php?tab=product');
        }

        try {
            // Kiểm tra trùng tên sản phẩm trong cùng danh mục
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE product_name = ? AND category_id = ?");
            $stmt->execute([$product_name, $category_id]);
            if ($stmt->fetchColumn() > 0) {
                set_flash_message('danger', 'Sản phẩm này đã tồn tại trong danh mục đã chọn!');
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO products (product_name, active_ingredient, dosage_concentration, unit, price, storage_condition, status, category_id) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$product_name, $active_ingredient, $dosage_concentration, $unit, $price, $storage_condition, $status, $category_id]);
                set_flash_message('success', 'Thêm sản phẩm mới thành công!');
            }
        } catch (PDOException $e) {
            set_flash_message('danger', 'Lỗi khi thêm sản phẩm: ' . $e->getMessage());
        }
        redirect('catalog.php?tab=product');
    }

    // 4. Sửa sản phẩm
    if ($action_post === 'edit_product') {
        $product_id = intval($_POST['product_id'] ?? 0);
        $product_name = trim($_POST['product_name'] ?? '');
        $active_ingredient = trim($_POST['active_ingredient'] ?? '');
        $dosage_concentration = trim($_POST['dosage_concentration'] ?? '');
        $unit = trim($_POST['unit'] ?? '');
        $price = floatval($_POST['price'] ?? 0);
        $storage_condition = trim($_POST['storage_condition'] ?? '');
        $status = sanitize($_POST['status'] ?? 'active');
        $category_id = intval($_POST['category_id'] ?? 0);

        if ($product_id <= 0 || empty($product_name) || $category_id <= 0) {
            set_flash_message('danger', 'Thông tin cập nhật sản phẩm không hợp lệ!');
            redirect('catalog.php?tab=product');
        }

        try {
            // Kiểm tra trùng tên sản phẩm khác trong cùng danh mục
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE product_name = ? AND category_id = ? AND product_id != ?");
            $stmt->execute([$product_name, $category_id, $product_id]);
            if ($stmt->fetchColumn() > 0) {
                set_flash_message('danger', 'Sản phẩm này đã tồn tại trong danh mục đã chọn!');
            } else {
                $stmt = $pdo->prepare("
                    UPDATE products 
                    SET product_name = ?, active_ingredient = ?, dosage_concentration = ?, unit = ?, price = ?, storage_condition = ?, status = ?, category_id = ?
                    WHERE product_id = ?
                ");
                $stmt->execute([$product_name, $active_ingredient, $dosage_concentration, $unit, $price, $storage_condition, $status, $category_id, $product_id]);
                set_flash_message('success', 'Cập nhật sản phẩm thành công!');
            }
        } catch (PDOException $e) {
            set_flash_message('danger', 'Lỗi khi cập nhật sản phẩm: ' . $e->getMessage());
        }
        redirect('catalog.php?tab=product');
    }
}

// ==================== TRUY VẤN VÀ BỘ LỌC ====================

// 1. DATA CHO TAB 1: DANH MỤC
$search_cat = trim($_GET['search_cat'] ?? '');
$status_cat = sanitize($_GET['status_cat'] ?? '');

$where_cat = ["1=1"];
$params_cat = [];

if (!empty($search_cat)) {
    $where_cat[] = "category_name LIKE ?";
    $params_cat[] = "%$search_cat%";
}
if (!empty($status_cat)) {
    $where_cat[] = "status = ?";
    $params_cat[] = $status_cat;
}
$where_cat_sql = implode(" AND ", $where_cat);

// Phân trang Tab 1
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE $where_cat_sql");
    $stmt->execute($params_cat);
    $total_cats = intval($stmt->fetchColumn());
} catch (PDOException $e) {
    die("Lỗi đếm danh mục: " . $e->getMessage());
}
$page_cat = max(1, intval($_GET['page_cat'] ?? 1));
$limit = 10;
$total_pages_cat = ceil($total_cats / $limit);
if ($page_cat > $total_pages_cat && $total_pages_cat > 0) $page_cat = $total_pages_cat;
$offset_cat = ($page_cat - 1) * $limit;

try {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE $where_cat_sql ORDER BY category_name ASC LIMIT $limit OFFSET $offset_cat");
    $stmt->execute($params_cat);
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi lấy danh mục: " . $e->getMessage());
}


// 2. DATA CHO TAB 2: SẢN PHẨM
$search_prod = trim($_GET['search_prod'] ?? '');
$category_id_prod = intval($_GET['category_id_prod'] ?? 0);

$where_prod = ["1=1"];
$params_prod = [];

if (!empty($search_prod)) {
    $where_prod[] = "p.product_name LIKE ?";
    $params_prod[] = "%$search_prod%";
}
if ($category_id_prod > 0) {
    $where_prod[] = "p.category_id = ?";
    $params_prod[] = $category_id_prod;
}
$where_prod_sql = implode(" AND ", $where_prod);

// Phân trang Tab 2
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE $where_prod_sql");
    $stmt->execute($params_prod);
    $total_prods = intval($stmt->fetchColumn());
} catch (PDOException $e) {
    die("Lỗi đếm sản phẩm: " . $e->getMessage());
}
$page_prod = max(1, intval($_GET['page_prod'] ?? 1));
$total_pages_prod = ceil($total_prods / $limit);
if ($page_prod > $total_pages_prod && $total_pages_prod > 0) $page_prod = $total_pages_prod;
$offset_prod = ($page_prod - 1) * $limit;

try {
    $stmt = $pdo->prepare("
        SELECT p.*, c.category_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.category_id 
        WHERE $where_prod_sql 
        ORDER BY p.product_name ASC 
        LIMIT $limit OFFSET $offset_prod
    ");
    $stmt->execute($params_prod);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi lấy sản phẩm: " . $e->getMessage());
}

// 3. Lấy toàn bộ danh mục dạng active phục vụ select option cho Modal sản phẩm
$all_cats_dropdown = [];
$all_cats_hierarchy = [];
try {
    $all_cats_dropdown = $pdo->query("SELECT category_id, category_name FROM categories WHERE status = 'active' ORDER BY category_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    
    // Lấy toàn bộ danh mục đang hoạt động kèm parent_id để phục vụ bộ lọc phân cấp động
    $cats_raw = $pdo->query("SELECT category_id, category_name, parent_id FROM categories WHERE status = 'active' ORDER BY category_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $level1 = [];
    $level2 = [];
    foreach ($cats_raw as $c) {
        if (is_null($c['parent_id'])) {
            $level1[$c['category_id']] = [
                'id' => intval($c['category_id']),
                'name' => $c['category_name'],
                'children' => []
            ];
        } else {
            $level2[] = $c;
        }
    }
    foreach ($level2 as $c) {
        $p_id = $c['parent_id'];
        if (isset($level1[$p_id])) {
            $level1[$p_id]['children'][] = [
                'id' => intval($c['category_id']),
                'name' => $c['category_name']
            ];
        }
    }
    // Sắp xếp lại cấp 1 theo tên
    usort($level1, function($a, $b) {
        return strcmp($a['name'], $b['name']);
    });
    $all_cats_hierarchy = $level1;
} catch (PDOException $e) {
    die("Lỗi lấy danh mục drop-down và phân cấp: " . $e->getMessage());
}

// Hàm hỗ trợ URL phân trang độc lập
function get_url_cat($page_num) {
    $params = $_GET;
    $params['page_cat'] = $page_num;
    $params['tab'] = 'category';
    unset($params['action']);
    unset($params['id']);
    return 'catalog.php?' . http_build_query($params);
}
function get_url_prod($page_num) {
    $params = $_GET;
    $params['page_prod'] = $page_num;
    $params['tab'] = 'product';
    unset($params['action']);
    unset($params['id']);
    return 'catalog.php?' . http_build_query($params);
}

include 'header.php';
?>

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
        padding: 14px 12px;
        font-weight: 600;
        text-transform: uppercase;
        font-size: 0.8rem;
        letter-spacing: 0.5px;
        color: #475569;
        background-color: #f8fafc;
    }
    
    .table-clean td {
        padding: 14px 12px;
        border-top: none;
        border-left: none;
        border-right: none;
        border-bottom: 1px solid #f1f3f7;
    }

    .btn-create-catalog {
        background: linear-gradient(135deg, #1e3a5f 0%, #0f1e36 100%) !important;
        color: #ffffff !important;
        border: 1px solid #1e3a5f !important;
        border-radius: 20px !important;
        padding: 8px 24px !important;
        font-weight: 700 !important;
        transition: all 0.25s ease !important;
        box-shadow: 0 4px 12px rgba(30, 58, 95, 0.18) !important;
    }
    .btn-create-catalog:hover {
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

    .btn-action-icon {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 50% !important;
        transition: all 0.2s ease;
    }
    .btn-action-icon:hover {
        transform: translateY(-2px);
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
    
    .pagination .page-link {
        color: #1e3a5f !important;
        border-radius: 8px !important;
        border: 1px solid #eef1f6 !important;
        margin: 0 2px;
        font-weight: 600;
        transition: all 0.2s ease;
    }
    .pagination .page-item.active .page-link {
        background-color: #1e3a5f !important;
        border-color: #1e3a5f !important;
        color: #ffffff !important;
    }
</style>

<div class="row mb-4 align-items-center">
    <div class="col-md-8 col-12">
        <h3 class="fw-bold text-dark mb-1">
            <?php if ($active_tab === 'category'): ?>
                <i class="bi bi-folder2 me-2 text-primary"></i>
                Danh mục sản phẩm
            <?php else: ?>
                <i class="bi bi-capsule-pill me-2 text-primary"></i>
                Sản phẩm
            <?php endif; ?>
        </h3>
        <p class="text-muted mb-0" style="font-size: 0.92rem;">
            <?php if ($active_tab === 'category'): ?>
                💡 Quản lý toàn bộ danh mục dược phẩm trong hệ thống FPT Long Châu.
            <?php else: ?>
                💡 Quản lý thông tin chi tiết các sản phẩm dược phẩm trong hệ thống FPT Long Châu.
            <?php endif; ?>
        </p>
    </div>
    <div class="col-md-4 col-12 text-md-end mt-3 mt-md-0">
        <?php if ($active_tab === 'category'): ?>
            <button class="btn btn-create-catalog fw-bold" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                <i class="fa-solid fa-plus me-1"></i> Thêm danh mục
            </button>
        <?php else: ?>
            <button class="btn btn-create-catalog fw-bold" data-bs-toggle="modal" data-bs-target="#addProductModal">
                <i class="fa-solid fa-plus me-1"></i> Thêm sản phẩm
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="tab-content" id="catalogTabsContent">
    <!-- ==================== TAB 1: DANH MỤC SẢN PHẨM ==================== -->
    <div class="tab-pane fade <?php echo $active_tab === 'category' ? 'show active' : ''; ?>" id="category-tab-pane" role="tabpanel" aria-labelledby="category-tab">
        
        <!-- BỘ LỌC TÌM KIẾM DANH MỤC -->
        <div class="card border-0 modern-card mb-4">
            <div class="card-body p-1">
                <form method="GET" action="catalog.php" class="row g-3 align-items-end">
                    <input type="hidden" name="tab" value="category">
                    <div class="col-md-5 col-12">
                        <label for="search_cat" class="form-label fw-bold text-dark mb-1" style="font-size: 0.88rem;">Tên danh mục:</label>
                        <input type="text" class="form-control custom-filter-input" id="search_cat" name="search_cat" value="<?php echo htmlspecialchars($search_cat); ?>" placeholder="Tìm tên danh mục...">
                    </div>
                    <div class="col-md-4 col-12">
                        <label for="status_cat" class="form-label fw-bold text-dark mb-1" style="font-size: 0.88rem;">Trạng thái:</label>
                        <select class="form-select custom-filter-input" id="status_cat" name="status_cat">
                            <option value="">-- Tất cả trạng thái --</option>
                            <option value="active" <?php echo $status_cat === 'active' ? 'selected' : ''; ?>>Đang hoạt động (Active)</option>
                            <option value="inactive" <?php echo $status_cat === 'inactive' ? 'selected' : ''; ?>>Ngừng hoạt động (Inactive)</option>
                        </select>
                    </div>
                    <div class="col-md-3 col-12 d-flex gap-2 justify-content-md-end">
                        <a href="catalog.php?tab=category" class="btn btn-reset flex-grow-1 flex-md-grow-0 d-inline-flex align-items-center justify-content-center">Đặt lại</a>
                        <button type="submit" class="btn btn-search flex-grow-1 flex-md-grow-0">Tìm kiếm</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- BẢNG DANH MỤC -->
        <div class="card border-0 modern-card mb-4">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-clean table-hover align-middle mb-0" style="font-size: 0.9rem;">
                        <thead>
                            <tr class="text-muted">
                                <th style="width: 80px;" class="text-center">ID</th>
                                <th>Tên danh mục</th>
                                <th>Mô tả</th>
                                <th style="width: 180px;">Trạng thái</th>
                                <th style="width: 140px;" class="text-center">Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($categories)): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-5">
                                        <i class="fa-regular fa-folder-open fs-2 d-block mb-3 text-secondary"></i>
                                        Không tìm thấy danh mục nào phù hợp.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($categories as $cat): ?>
                                    <?php 
                                    $cat_id = $cat['category_id'];
                                    $badge_class = $cat['status'] === 'active' ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-10' : 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-10';
                                    $status_text = $cat['status'] === 'active' ? 'Hoạt động' : 'Ngừng hoạt động';
                                    ?>
                                    <tr>
                                        <td class="text-center fw-bold text-secondary">#<?php echo $cat_id; ?></td>
                                        <td><strong class="text-dark"><?php echo sanitize($cat['category_name']); ?></strong></td>
                                        <td class="text-secondary"><?php echo sanitize($cat['description'] ?: '-'); ?></td>
                                        <td>
                                            <span class="badge <?php echo $badge_class; ?> px-2.5 py-1.5 fw-bold rounded-pill">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-inline-flex gap-2">
                                                <button class="btn btn-sm btn-light border btn-action-icon text-warning" data-bs-toggle="modal" data-bs-target="#editCategoryModal<?php echo $cat_id; ?>" title="Sửa danh mục">
                                                    <i class="fa-solid fa-pen" style="font-size: 0.8rem;"></i>
                                                </button>
                                                <a href="catalog.php?action=delete_category&id=<?php echo $cat_id; ?>" class="btn btn-sm btn-light border btn-action-icon text-danger" onclick="return confirm('Bạn có chắc chắn muốn xóa danh mục này? Danh mục chỉ được xóa khi không có sản phẩm bên trong.');" title="Xóa danh mục">
                                                    <i class="fa-solid fa-trash" style="font-size: 0.8rem;"></i>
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

        <!-- PHÂN TRANG DANH MỤC -->
        <?php if ($total_pages_cat > 1): ?>
            <nav class="d-flex justify-content-center">
                <ul class="pagination pagination-sm">
                    <li class="page-item <?php echo ($page_cat <= 1) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="<?php echo get_url_cat($page_cat - 1); ?>" aria-label="Previous">&laquo;</a>
                    </li>
                    <?php for ($i = 1; $i <= $total_pages_cat; $i++): ?>
                        <li class="page-item <?php echo ($page_cat == $i) ? 'active' : ''; ?>">
                            <a class="page-link" href="<?php echo get_url_cat($i); ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php echo ($page_cat >= $total_pages_cat) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="<?php echo get_url_cat($page_cat + 1); ?>" aria-label="Next">&raquo;</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>

    </div>

    <!-- ==================== TAB 2: SẢN PHẨM ==================== -->
    <div class="tab-pane fade <?php echo $active_tab === 'product' ? 'show active' : ''; ?>" id="product-tab-pane" role="tabpanel" aria-labelledby="product-tab">
        
        <!-- BỘ LỌC TÌM KIẾM SẢN PHẨM -->
        <div class="card border-0 modern-card mb-4">
            <div class="card-body p-1">
                <form method="GET" action="catalog.php" class="row g-3 align-items-end">
                    <input type="hidden" name="tab" value="product">
                    <div class="col-md-5 col-12">
                        <label for="search_prod" class="form-label fw-bold text-dark mb-1" style="font-size: 0.88rem;">Tên sản phẩm:</label>
                        <input type="text" class="form-control custom-filter-input" id="search_prod" name="search_prod" value="<?php echo htmlspecialchars($search_prod); ?>" placeholder="Tìm tên sản phẩm...">
                    </div>
                    <div class="col-md-4 col-12">
                        <label class="form-label fw-bold text-dark mb-1" style="font-size: 0.88rem;">Danh mục:</label>
                        <div class="dropdown w-100" id="categoryFilterDropdown">
                            <button class="btn btn-outline-secondary dropdown-toggle w-100 text-start d-flex justify-content-between align-items-center custom-filter-input" type="button" id="categoryDropdownBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" style="background-color: #f8fafc; border: 1px solid #cbd5e1; border-radius: 20px; font-size: 0.9rem; height: 38px; color: #475569; padding: 0 16px;">
                                <span id="selectedCategoryLabel">-- Tất cả danh mục --</span>
                            </button>
                            <div class="dropdown-menu p-2 shadow-sm w-100" id="categoryDropdownMenu" aria-labelledby="categoryDropdownBtn" style="border-radius: 12px; min-width: 260px; max-height: 350px; overflow-y: auto; z-index: 1050;">
                                <!-- Sẽ được render động bằng JS -->
                            </div>
                        </div>
                        <input type="hidden" name="category_id_prod" id="category_id_prod" value="<?php echo $category_id_prod; ?>">
                    </div>
                    <div class="col-md-3 col-12 d-flex gap-2 justify-content-md-end">
                        <a href="catalog.php?tab=product" class="btn btn-reset flex-grow-1 flex-md-grow-0 d-inline-flex align-items-center justify-content-center">Đặt lại</a>
                        <button type="submit" class="btn btn-search flex-grow-1 flex-md-grow-0">Tìm kiếm</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- BẢNG SẢN PHẨM -->
        <div class="card border-0 modern-card mb-4">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-clean table-hover align-middle mb-0" style="font-size: 0.9rem;">
                        <thead>
                            <tr class="text-muted">
                                <th>Tên sản phẩm</th>
                                <th>Danh mục</th>
                                <th style="width: 100px;">Đơn vị</th>
                                <th style="width: 140px;" class="text-end">Giá bán</th>
                                <th style="width: 160px;">Trạng thái</th>
                                <th style="width: 140px;" class="text-center">Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($products)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-5">
                                        <i class="fa-solid fa-capsules fs-2 d-block mb-3 text-secondary"></i>
                                        Không tìm thấy sản phẩm nào phù hợp.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($products as $prod): ?>
                                    <?php 
                                    $prod_id = $prod['product_id'];
                                    $badge_class = $prod['status'] === 'active' ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-10' : 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-10';
                                    $status_text = $prod['status'] === 'active' ? 'Đang kinh doanh' : 'Ngừng kinh doanh';
                                    ?>
                                    <tr>
                                        <td>
                                            <strong class="text-dark d-block"><?php echo sanitize($prod['product_name']); ?></strong>
                                            <?php if (!empty($prod['active_ingredient'])): ?>
                                                <small class="text-muted" style="font-size: 0.76rem;">
                                                    Hoạt chất: <?php echo sanitize($prod['active_ingredient']); ?> (<?php echo sanitize($prod['dosage_concentration']); ?>)
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border"><?php echo sanitize($prod['category_name'] ?: 'Nửa danh mục'); ?></span>
                                        </td>
                                        <td><?php echo sanitize($prod['unit']); ?></td>
                                        <td class="text-end fw-bold text-primary"><?php echo number_format($prod['price'], 0, ',', '.'); ?> đ</td>
                                        <td>
                                            <span class="badge <?php echo $badge_class; ?> px-2.5 py-1.5 fw-bold rounded-pill">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-inline-flex gap-2">
                                                <!-- Chi tiết -->
                                                <button class="btn btn-sm btn-light border btn-action-icon text-primary" data-bs-toggle="modal" data-bs-target="#viewProductModal<?php echo $prod_id; ?>" title="Chi tiết sản phẩm">
                                                    <i class="fa-solid fa-eye" style="font-size: 0.8rem;"></i>
                                                </button>
                                                <!-- Sửa -->
                                                <button class="btn btn-sm btn-light border btn-action-icon text-warning" data-bs-toggle="modal" data-bs-target="#editProductModal<?php echo $prod_id; ?>" title="Sửa sản phẩm">
                                                    <i class="fa-solid fa-pen" style="font-size: 0.8rem;"></i>
                                                </button>
                                                <!-- Xóa -->
                                                <a href="catalog.php?action=delete_product&id=<?php echo $prod_id; ?>" class="btn btn-sm btn-light border btn-action-icon text-danger" onclick="return confirm('Bạn có chắc chắn muốn xóa sản phẩm này? Sản phẩm chỉ được xóa khi không còn tồn kho và lịch sử chuyển.');" title="Xóa sản phẩm">
                                                    <i class="fa-solid fa-trash" style="font-size: 0.8rem;"></i>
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

        <!-- PHÂN TRANG SẢN PHẨM -->
        <?php if ($total_pages_prod > 1): ?>
            <nav class="d-flex justify-content-center">
                <ul class="pagination pagination-sm">
                    <li class="page-item <?php echo ($page_prod <= 1) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="<?php echo get_url_prod($page_prod - 1); ?>" aria-label="Previous">&laquo;</a>
                    </li>
                    <?php for ($i = 1; $i <= $total_pages_prod; $i++): ?>
                        <li class="page-item <?php echo ($page_prod == $i) ? 'active' : ''; ?>">
                            <a class="page-link" href="<?php echo get_url_prod($i); ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php echo ($page_prod >= $total_pages_prod) ? 'disabled' : ''; ?>">
                        <a class="page-link" href="<?php echo get_url_prod($page_prod + 1); ?>" aria-label="Next">&raquo;</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>

    </div>
</div>

<!-- ==================== MODALS HỆ THỐNG ==================== -->

<!-- 1. MODAL THÊM DANH MỤC MỚI -->
<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-labelledby="addCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <form action="catalog.php?tab=category" method="POST">
                <input type="hidden" name="action_post" value="add_category">
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="addCategoryModalLabel" style="color: #1e3a5f;">
                        <i class="fa-solid fa-folder-plus me-2 text-primary"></i>
                        Thêm danh mục mới
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="category_name" class="form-label fw-semibold">Tên danh mục <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="category_name" name="category_name" required placeholder="Ví dụ: Thuốc kháng sinh">
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label fw-semibold text-muted">Mô tả</label>
                        <textarea class="form-control" id="description" name="description" rows="3" placeholder="Mô tả nhóm hàng..."></textarea>
                    </div>
                    <div class="mb-1">
                        <label for="status" class="form-label fw-semibold">Trạng thái <span class="text-danger">*</span></label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="active">Đang hoạt động (Active)</option>
                            <option value="inactive">Ngừng hoạt động (Inactive)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-modal-save">Lưu danh mục</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 2. MODAL THÊM SẢN PHẨM MỚI -->
<div class="modal fade" id="addProductModal" tabindex="-1" aria-labelledby="addProductModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <form action="catalog.php?tab=product" method="POST">
                <input type="hidden" name="action_post" value="add_product">
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="addProductModalLabel" style="color: #1e3a5f;">
                        <i class="fa-solid fa-plus-circle me-2 text-primary"></i>
                        Thêm sản phẩm mới
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row">
                        <!-- Cột 1 -->
                        <div class="col-md-6 col-12">
                            <div class="mb-3">
                                <label for="prod_name" class="form-label fw-semibold">Tên sản phẩm <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="prod_name" name="product_name" required placeholder="Ví dụ: Panadol Extra">
                            </div>
                            <div class="mb-3">
                                <label for="active_ingredient" class="form-label fw-semibold text-muted">Hoạt chất chính</label>
                                <input type="text" class="form-control" id="active_ingredient" name="active_ingredient" placeholder="Ví dụ: Paracetamol">
                            </div>
                            <div class="mb-3">
                                <label for="dosage_concentration" class="form-label fw-semibold text-muted">Hàm lượng / Nồng độ</label>
                                <input type="text" class="form-control" id="dosage_concentration" name="dosage_concentration" placeholder="Ví dụ: 500mg">
                            </div>
                            <div class="mb-3">
                                <label for="unit" class="form-label fw-semibold text-muted">Đơn vị tính</label>
                                <input type="text" class="form-control" id="unit" name="unit" placeholder="Ví dụ: Hộp, Viên, Chai" required>
                            </div>
                        </div>
                        
                        <!-- Cột 2 -->
                        <div class="col-md-6 col-12">
                            <div class="mb-3">
                                <label for="price" class="form-label fw-semibold text-muted">Giá bán (đ) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="price" name="price" min="0" required placeholder="Ví dụ: 75000">
                            </div>
                            <div class="mb-3">
                                <label for="storage_condition" class="form-label fw-semibold text-muted">Điều kiện bảo quản</label>
                                <input type="text" class="form-control" id="storage_condition" name="storage_condition" placeholder="Ví dụ: Bảo quản dưới 30 độ C">
                            </div>
                            <div class="mb-3">
                                <label for="prod_category" class="form-label fw-semibold">Danh mục <span class="text-danger">*</span></label>
                                <select class="form-select" id="prod_category" name="category_id" required>
                                    <option value="">-- Chọn danh mục --</option>
                                    <?php foreach ($all_cats_dropdown as $c_drop): ?>
                                        <option value="<?php echo $c_drop['category_id']; ?>">
                                            <?php echo sanitize($c_drop['category_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="prod_status" class="form-label fw-semibold">Trạng thái <span class="text-danger">*</span></label>
                                <select class="form-select" id="prod_status" name="status" required>
                                    <option value="active">Đang kinh doanh (Active)</option>
                                    <option value="inactive">Ngừng kinh doanh (Inactive)</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-modal-save">Lưu sản phẩm</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 3. CÁC MODAL SỬA VÀ XEM CHI TIẾT (Lặp theo Categories và Products của trang hiện tại) -->

<!-- A. Modal sửa danh mục -->
<?php foreach ($categories as $cat): ?>
    <?php $cat_id = $cat['category_id']; ?>
    <div class="modal fade" id="editCategoryModal<?php echo $cat_id; ?>" tabindex="-1" aria-labelledby="editCategoryModalLabel<?php echo $cat_id; ?>" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <form action="catalog.php?tab=category&page_cat=<?php echo $page_cat; ?>&search_cat=<?php echo $search_cat; ?>&status_cat=<?php echo $status_cat; ?>" method="POST">
                    <input type="hidden" name="action_post" value="edit_category">
                    <input type="hidden" name="category_id" value="<?php echo $cat_id; ?>">
                    
                    <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                        <h5 class="modal-title fw-bold" id="editCategoryModalLabel<?php echo $cat_id; ?>" style="color: #1e3a5f;">
                            <i class="fa-solid fa-pen-to-square me-2 text-primary"></i>
                            Sửa danh mục
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label for="edit_category_name<?php echo $cat_id; ?>" class="form-label fw-semibold">Tên danh mục <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit_category_name<?php echo $cat_id; ?>" name="category_name" value="<?php echo sanitize($cat['category_name']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_description<?php echo $cat_id; ?>" class="form-label fw-semibold text-muted">Mô tả</label>
                            <textarea class="form-control" id="edit_description<?php echo $cat_id; ?>" name="description" rows="3"><?php echo sanitize($cat['description'] ?? ''); ?></textarea>
                        </div>
                        <div class="mb-1">
                            <label for="edit_status<?php echo $cat_id; ?>" class="form-label fw-semibold">Trạng thái <span class="text-danger">*</span></label>
                            <select class="form-select" id="edit_status<?php echo $cat_id; ?>" name="status" required>
                                <option value="active" <?php echo $cat['status'] === 'active' ? 'selected' : ''; ?>>Đang hoạt động (Active)</option>
                                <option value="inactive" <?php echo $cat['status'] === 'inactive' ? 'selected' : ''; ?>>Ngừng hoạt động (Inactive)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                        <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-modal-save">Cập nhật danh mục</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<!-- B. Modals Sửa & Xem chi tiết Sản phẩm -->
<?php foreach ($products as $prod): ?>
    <?php $prod_id = $prod['product_id']; ?>
    
    <!-- Modal Xem chi tiết sản phẩm -->
    <div class="modal fade" id="viewProductModal<?php echo $prod_id; ?>" tabindex="-1" aria-labelledby="viewProductModalLabel<?php echo $prod_id; ?>" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                    <h5 class="modal-title fw-bold" id="viewProductModalLabel<?php echo $prod_id; ?>" style="color: #1e3a5f;">
                        <i class="fa-solid fa-circle-info me-2 text-primary"></i>
                        Thông tin chi tiết sản phẩm
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <table class="table table-borderless align-middle mb-0" style="font-size: 0.92rem;">
                        <tr>
                            <td class="text-muted" style="width: 150px;">Mã sản phẩm:</td>
                            <td><strong>#<?php echo $prod_id; ?></strong></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Tên sản phẩm:</td>
                            <td><strong class="text-dark fs-6"><?php echo sanitize($prod['product_name']); ?></strong></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Hoạt chất chính:</td>
                            <td><?php echo sanitize($prod['active_ingredient'] ?: '-'); ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Hàm lượng:</td>
                            <td><?php echo sanitize($prod['dosage_concentration'] ?: '-'); ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Danh mục:</td>
                            <td><span class="badge bg-light text-dark border"><?php echo sanitize($prod['category_name'] ?: 'N/A'); ?></span></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Đơn vị tính:</td>
                            <td><?php echo sanitize($prod['unit']); ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Giá bán:</td>
                            <td><strong class="text-primary"><?php echo number_format($prod['price'], 0, ',', '.'); ?> đ</strong></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Bảo quản:</td>
                            <td><?php echo sanitize($prod['storage_condition'] ?: 'Điều kiện thường'); ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Trạng thái:</td>
                            <td>
                                <?php if ($prod['status'] === 'active'): ?>
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-10 px-2 py-1 fw-bold rounded-pill">Đang kinh doanh</span>
                                <?php else: ?>
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-10 px-2 py-1 fw-bold rounded-pill">Ngừng kinh doanh</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>
                </div>
                <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                    <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Chỉnh sửa sản phẩm -->
    <div class="modal fade" id="editProductModal<?php echo $prod_id; ?>" tabindex="-1" aria-labelledby="editProductModalLabel<?php echo $prod_id; ?>" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <form action="catalog.php?tab=product&page_prod=<?php echo $page_prod; ?>&search_prod=<?php echo $search_prod; ?>&category_id_prod=<?php echo $category_id_prod; ?>" method="POST">
                    <input type="hidden" name="action_post" value="edit_product">
                    <input type="hidden" name="product_id" value="<?php echo $prod_id; ?>">
                    
                    <div class="modal-header bg-light" style="border-top-left-radius: 15px; border-top-right-radius: 15px; border-bottom: 1px solid #eef1f6;">
                        <h5 class="modal-title fw-bold" id="editProductModalLabel<?php echo $prod_id; ?>" style="color: #1e3a5f;">
                            <i class="fa-solid fa-pen-to-square me-2 text-primary"></i>
                            Chỉnh sửa sản phẩm
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="row">
                            <!-- Cột 1 -->
                            <div class="col-md-6 col-12">
                                <div class="mb-3">
                                    <label for="edit_prod_name<?php echo $prod_id; ?>" class="form-label fw-semibold">Tên sản phẩm <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="edit_prod_name<?php echo $prod_id; ?>" name="product_name" value="<?php echo sanitize($prod['product_name']); ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label for="edit_active_ingredient<?php echo $prod_id; ?>" class="form-label fw-semibold text-muted">Hoạt chất chính</label>
                                    <input type="text" class="form-control" id="edit_active_ingredient<?php echo $prod_id; ?>" name="active_ingredient" value="<?php echo sanitize($prod['active_ingredient'] ?? ''); ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="edit_dosage_concentration<?php echo $prod_id; ?>" class="form-label fw-semibold text-muted">Hàm lượng / Nồng độ</label>
                                    <input type="text" class="form-control" id="edit_dosage_concentration<?php echo $prod_id; ?>" name="dosage_concentration" value="<?php echo sanitize($prod['dosage_concentration'] ?? ''); ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="edit_unit<?php echo $prod_id; ?>" class="form-label fw-semibold text-muted">Đơn vị tính</label>
                                    <input type="text" class="form-control" id="edit_unit<?php echo $prod_id; ?>" name="unit" value="<?php echo sanitize($prod['unit']); ?>" required>
                                </div>
                            </div>
                            
                            <!-- Cột 2 -->
                            <div class="col-md-6 col-12">
                                <div class="mb-3">
                                    <label for="edit_price<?php echo $prod_id; ?>" class="form-label fw-semibold text-muted">Giá bán (đ) <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control" id="edit_price<?php echo $prod_id; ?>" name="price" value="<?php echo intval($prod['price']); ?>" min="0" required>
                                </div>
                                <div class="mb-3">
                                    <label for="edit_storage_condition<?php echo $prod_id; ?>" class="form-label fw-semibold text-muted">Điều kiện bảo quản</label>
                                    <input type="text" class="form-control" id="edit_storage_condition<?php echo $prod_id; ?>" name="storage_condition" value="<?php echo sanitize($prod['storage_condition'] ?? ''); ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="edit_prod_category<?php echo $prod_id; ?>" class="form-label fw-semibold">Danh mục <span class="text-danger">*</span></label>
                                    <select class="form-select" id="edit_prod_category<?php echo $prod_id; ?>" name="category_id" required>
                                        <option value="">-- Chọn danh mục --</option>
                                        <?php foreach ($all_cats_dropdown as $c_drop): ?>
                                            <option value="<?php echo $c_drop['category_id']; ?>" <?php echo $prod['category_id'] == $c_drop['category_id'] ? 'selected' : ''; ?>>
                                                <?php echo sanitize($c_drop['category_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="edit_prod_status<?php echo $prod_id; ?>" class="form-label fw-semibold">Trạng thái <span class="text-danger">*</span></label>
                                    <select class="form-select" id="edit_prod_status<?php echo $prod_id; ?>" name="status" required>
                                        <option value="active" <?php echo $prod['status'] === 'active' ? 'selected' : ''; ?>>Đang kinh doanh (Active)</option>
                                        <option value="inactive" <?php echo $prod['status'] === 'inactive' ? 'selected' : ''; ?>>Ngừng kinh doanh (Inactive)</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light" style="border-bottom-left-radius: 15px; border-bottom-right-radius: 15px; border-top: 1px solid #eef1f6;">
                        <button type="button" class="btn btn-modal-close" data-bs-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-modal-save">Cập nhật sản phẩm</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<!-- Javascript điều khiển Bộ lọc danh mục phân cấp trong 1 button -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const categoriesData = <?php echo json_encode($all_cats_hierarchy); ?>;
    const currentSelectedId = parseInt(document.getElementById('category_id_prod').value) || 0;
    const labelSpan = document.getElementById('selectedCategoryLabel');
    const inputHidden = document.getElementById('category_id_prod');
    const dropdownMenu = document.getElementById('categoryDropdownMenu');
    const dropdownBtn = document.getElementById('categoryDropdownBtn');
    
    // Tìm tên danh mục đang chọn để hiển thị ban đầu
    let selectedLabel = '-- Tất cả danh mục --';
    if (currentSelectedId > 0) {
        // Tìm ở Level 1
        for (const catId in categoriesData) {
            const cat = categoriesData[catId];
            if (cat.id === currentSelectedId) {
                selectedLabel = cat.name;
                break;
            }
            // Tìm ở Level 2
            const child = cat.children.find(c => c.id === currentSelectedId);
            if (child) {
                selectedLabel = child.name;
                break;
            }
        }
    }
    labelSpan.textContent = selectedLabel;

    // Hàm render menu
    function renderMenu(state) {
        dropdownMenu.innerHTML = '';
        
        if (state === 'level1') {
            // Tất cả danh mục
            const allItem = document.createElement('button');
            allItem.type = 'button';
            allItem.className = 'dropdown-item fw-bold text-primary py-2';
            allItem.style.fontSize = '0.88rem';
            allItem.innerHTML = '<i class="bi bi-collection me-1.5"></i> Tất cả danh mục';
            allItem.addEventListener('click', function() {
                selectCategory(0, '-- Tất cả danh mục --');
            });
            dropdownMenu.appendChild(allItem);
            
            const divider = document.createElement('hr');
            divider.className = 'dropdown-divider my-1';
            dropdownMenu.appendChild(divider);

            // Danh mục Level 1
            for (const catId in categoriesData) {
                const cat = categoriesData[catId];
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'dropdown-item d-flex justify-content-between align-items-center py-2';
                btn.style.fontSize = '0.88rem';
                
                if (cat.children && cat.children.length > 0) {
                    btn.innerHTML = `<span>${cat.name}</span> <i class="bi bi-chevron-right text-muted" style="font-size: 0.75rem;"></i>`;
                    btn.addEventListener('click', function(e) {
                        e.stopPropagation();
                        renderMenu('level2_' + cat.id);
                    });
                } else {
                    btn.textContent = cat.name;
                    btn.addEventListener('click', function() {
                        selectCategory(cat.id, cat.name);
                    });
                }
                dropdownMenu.appendChild(btn);
            }
        } else if (state.startsWith('level2_')) {
            const parentId = parseInt(state.split('_')[1]);
            let parentCat = null;
            for (const catId in categoriesData) {
                if (categoriesData[catId].id === parentId) {
                    parentCat = categoriesData[catId];
                    break;
                }
            }

            if (parentCat) {
                // Nút quay lại
                const backBtn = document.createElement('button');
                backBtn.type = 'button';
                backBtn.className = 'dropdown-item text-secondary py-2 border-bottom mb-1';
                backBtn.style.fontSize = '0.85rem';
                backBtn.innerHTML = '<i class="bi bi-arrow-left me-1.5 fw-bold"></i> <strong>Quay lại</strong>';
                backBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    renderMenu('level1');
                });
                dropdownMenu.appendChild(backBtn);

                // Nút chọn tất cả cha
                const selectParentBtn = document.createElement('button');
                selectParentBtn.type = 'button';
                selectParentBtn.className = 'dropdown-item fw-semibold text-primary py-2';
                selectParentBtn.style.fontSize = '0.88rem';
                selectParentBtn.innerHTML = `<i class="bi bi-check2-all me-1.5"></i> Chọn tất cả: ${parentCat.name}`;
                selectParentBtn.addEventListener('click', function() {
                    selectCategory(parentCat.id, parentCat.name);
                });
                dropdownMenu.appendChild(selectParentBtn);

                const divider = document.createElement('hr');
                divider.className = 'dropdown-divider my-1';
                dropdownMenu.appendChild(divider);

                // Danh mục Level 2
                parentCat.children.forEach(child => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'dropdown-item py-2 ps-3.5';
                    btn.style.fontSize = '0.88rem';
                    btn.textContent = child.name;
                    btn.addEventListener('click', function() {
                        selectCategory(child.id, child.name);
                    });
                    dropdownMenu.appendChild(btn);
                });
            }
        }
    }

    // Hàm chọn danh mục
    function selectCategory(id, name) {
        inputHidden.value = id;
        labelSpan.textContent = name;
        
        // Đóng dropdown Bootstrap
        const dropdownInstance = bootstrap.Dropdown.getInstance(dropdownBtn);
        if (dropdownInstance) {
            dropdownInstance.hide();
        }
    }

    // Khởi tạo menu ban đầu là level1
    renderMenu('level1');

    // Reset về Level 1 mỗi khi mở dropdown
    dropdownBtn.addEventListener('show.bs.dropdown', function() {
        renderMenu('level1');
    });
});
</script>

<?php
include 'footer.php';
?>
