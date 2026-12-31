<?php
// Xác định trang hiện tại để tô màu active
$current_page = basename($_SERVER['PHP_SELF']);
$current_tab = $_GET['tab'] ?? '';
?>
<!-- Custom CSS cho Dropdown / Collapse Menu trong Sidebar -->
<style>
    .sidebar .nav-link[data-bs-toggle="collapse"] {
        position: relative;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .sidebar .nav-link[data-bs-toggle="collapse"] .dropdown-chevron {
        transition: transform 0.2s ease;
        font-size: 0.8rem;
    }
    .sidebar .nav-link[data-bs-toggle="collapse"][aria-expanded="true"] .dropdown-chevron {
        transform: rotate(180deg);
    }
    .style-submenu {
        background-color: rgba(0, 0, 0, 0.18);
        border-radius: 6px;
        margin: 2px 14px 6px 14px;
        padding: 4px 0;
    }
    .submenu-link {
        font-size: 0.82rem !important;
        padding: 8px 16px !important;
        color: rgba(255, 255, 255, 0.72) !important;
        display: flex;
        align-items: center;
        text-decoration: none;
        transition: all 0.2s ease;
    }
    .submenu-link:hover {
        color: #ffffff !important;
        background-color: rgba(255, 255, 255, 0.05);
        padding-left: 20px !important;
    }
    .submenu-link.active-submenu {
        color: #ffffff !important;
        font-weight: 600;
        background-color: rgba(255, 255, 255, 0.1);
        border-left: 3px solid #ffc107;
        padding-left: 17px !important;
    }
</style>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-logo text-center py-4">
        <a href="index.php" class="text-decoration-none text-white d-flex flex-column align-items-center justify-content-center gap-1">
            <?php if (file_exists('assets/images/logo.png')): ?>
                <div class="bg-white p-2 rounded-3 mb-2 d-inline-flex align-items-center justify-content-center" style="max-width: 85%; box-shadow: 0 4px 10px rgba(0,0,0,0.15);">
                    <img src="assets/images/logo.png?v=1.1" alt="Logo" class="img-fluid" style="max-height: 38px; object-fit: contain;">
                </div>
            <?php else: ?>
                <i class="bi bi-cross text-danger fs-3"></i>
            <?php endif; ?>
            <small class="text-white-50 text-uppercase fw-semibold" style="font-size: 0.7rem; letter-spacing: 1px; margin-top: 2px;">Internal Transfer</small>
        </a>
    </div>
    
    <nav class="nav flex-column mt-3">
        <!-- Dashboard -->
        <a class="nav-link <?php echo ($current_page == 'index.php') ? 'active' : ''; ?>" href="index.php">
            <i class="bi bi-speedometer2"></i>
            <span>Dashboard</span>
        </a>
        
        <!-- Quản lý sản phẩm Dropdown -->
        <?php 
        $is_product_active = ($current_page == 'catalog.php');
        ?>
        <a class="nav-link <?php echo $is_product_active ? 'active' : ''; ?>" 
           data-bs-toggle="collapse" 
           href="#productSubmenu" 
           role="button" 
           aria-expanded="<?php echo $is_product_active ? 'true' : 'false'; ?>" 
           aria-controls="productSubmenu">
            <div>
                <i class="bi bi-folder2-open"></i>
                <span>Quản lý sản phẩm</span>
            </div>
            <i class="bi bi-chevron-down dropdown-chevron"></i>
        </a>
        <div class="collapse <?php echo $is_product_active ? 'show' : ''; ?>" id="productSubmenu">
            <div class="style-submenu d-flex flex-column">
                <a class="submenu-link <?php echo ($is_product_active && $current_tab === 'category') ? 'active-submenu' : ''; ?>" href="catalog.php?tab=category">
                    <i class="bi bi-chevron-right me-1" style="font-size: 0.75rem;"></i> Danh mục
                </a>
                <a class="submenu-link <?php echo ($is_product_active && $current_tab === 'product') ? 'active-submenu' : ''; ?>" href="catalog.php?tab=product">
                    <i class="bi bi-chevron-right me-1" style="font-size: 0.75rem;"></i> Sản phẩm
                </a>
            </div>
        </div>
        
        <!-- Quản lý kho hàng Dropdown -->
        <?php 
        $is_warehouse_active = ($current_page == 'warehouse_management.php');
        ?>
        <a class="nav-link <?php echo $is_warehouse_active ? 'active' : ''; ?>" 
           data-bs-toggle="collapse" 
           href="#warehouseSubmenu" 
           role="button" 
           aria-expanded="<?php echo $is_warehouse_active ? 'true' : 'false'; ?>" 
           aria-controls="warehouseSubmenu">
            <div>
                <i class="bi bi-houses"></i>
                <span>Quản lý kho hàng</span>
            </div>
            <i class="bi bi-chevron-down dropdown-chevron"></i>
        </a>
        <div class="collapse <?php echo $is_warehouse_active ? 'show' : ''; ?>" id="warehouseSubmenu">
            <div class="style-submenu d-flex flex-column">
                <a class="submenu-link <?php echo ($is_warehouse_active && $current_tab === 'warehouse') ? 'active-submenu' : ''; ?>" href="warehouse_management.php?tab=warehouse">
                    <i class="bi bi-chevron-right me-1" style="font-size: 0.75rem;"></i> Danh sách kho
                </a>
                <a class="submenu-link <?php echo ($is_warehouse_active && $current_tab === 'bin') ? 'active-submenu' : ''; ?>" href="warehouse_management.php?tab=bin">
                    <i class="bi bi-chevron-right me-1" style="font-size: 0.75rem;"></i> Vị trí lưu trữ
                </a>
                <a class="submenu-link <?php echo ($is_warehouse_active && $current_tab === 'inventory') ? 'active-submenu' : ''; ?>" href="warehouse_management.php?tab=inventory">
                    <i class="bi bi-chevron-right me-1" style="font-size: 0.75rem;"></i> Tồn kho theo kho
                </a>
            </div>
        </div>
        
        <!-- Quản lý lô & vận chuyển Dropdown -->
        <?php 
        $is_logistics_active = ($current_page == 'logistics.php' || $current_page == 'transfers.php' || $current_page == 'transfer_out.php');
        ?>
        <a class="nav-link <?php echo $is_logistics_active ? 'active' : ''; ?>" 
           data-bs-toggle="collapse" 
           href="#logisticsSubmenu" 
           role="button" 
           aria-expanded="<?php echo $is_logistics_active ? 'true' : 'false'; ?>" 
           aria-controls="logisticsSubmenu">
            <div>
                <i class="bi bi-box-seam"></i>
                <span>Lô & Vận chuyển</span>
            </div>
            <i class="bi bi-chevron-down dropdown-chevron"></i>
        </a>
        <div class="collapse <?php echo $is_logistics_active ? 'show' : ''; ?>" id="logisticsSubmenu">
            <div class="style-submenu d-flex flex-column">
                <a class="submenu-link <?php echo ($current_page == 'logistics.php' && $current_tab === 'batch') ? 'active-submenu' : ''; ?>" href="logistics.php?tab=batch">
                    <i class="bi bi-chevron-right me-1" style="font-size: 0.75rem;"></i> Quản lý lô hàng
                </a>
                <a class="submenu-link <?php echo ($current_page == 'transfers.php' || $current_page == 'transfer_out.php') ? 'active-submenu' : ''; ?>" href="transfers.php">
                    <i class="bi bi-chevron-right me-1" style="font-size: 0.75rem;"></i> Danh sách lệnh chuyển
                </a>
                <a class="submenu-link <?php echo ($current_page == 'logistics.php' && $current_tab === 'qc') ? 'active-submenu' : ''; ?>" href="logistics.php?tab=qc">
                    <i class="bi bi-chevron-right me-1" style="font-size: 0.75rem;"></i> Nhập kho QC
                </a>
            </div>
        </div>
        
        <!-- Báo cáo thống kê -->
        <a class="nav-link <?php echo ($current_page == 'reports.php') ? 'active' : ''; ?>" href="reports.php">
            <i class="bi bi-file-earmark-bar-graph"></i>
            <span>Báo cáo thống kê</span>
        </a>
    </nav>
</aside>
