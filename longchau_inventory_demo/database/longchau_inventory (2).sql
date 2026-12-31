-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Máy chủ: 127.0.0.1
-- Thời gian đã tạo: Th6 07, 2026 lúc 10:09 AM
-- Phiên bản máy phục vụ: 10.4.32-MariaDB
-- Phiên bản PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Cơ sở dữ liệu: `longchau_inventory`
--

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `admins`
--

INSERT INTO `admins` (`admin_id`, `username`, `password`, `full_name`, `email`, `phone`) VALUES
(1, 'admin', 'e10adc3949ba59abbe56e057f20f883e', 'Quản trị viên', 'admin@longchau.com', '0987654321');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `categories`
--

CREATE TABLE `categories` (
  `category_id` int(11) NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `status` varchar(20) DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `categories`
--

INSERT INTO `categories` (`category_id`, `category_name`, `parent_id`, `description`, `status`) VALUES
(1, 'Thuốc', NULL, 'Thuốc kê đơn và không kê đơn', 'active'),
(2, 'Thực phẩm chức năng', NULL, 'TPCN bổ sung dinh dưỡng', 'active'),
(3, 'Dược mỹ phẩm', NULL, 'Mỹ phẩm có thành phần dược', 'active'),
(4, 'Chăm sóc cá nhân', NULL, 'Sản phẩm vệ sinh, chăm sóc', 'active'),
(5, 'Thiết bị y tế', NULL, 'Máy đo, dụng cụ y tế', 'active'),
(6, 'Tim mạch & Máu', 1, 'Điều trị và hỗ trợ bệnh lý tim mạch', 'active'),
(7, 'Thần kinh', 1, 'Hỗ trợ điều trị rối loạn thần kinh', 'active'),
(8, 'Tiêu hóa & Gan mật', 1, 'Hỗ trợ tiêu hóa, gan, mật', 'active'),
(9, 'Vitamin & Khoáng chất', 2, 'Bổ sung vitamin và khoáng chất', 'active'),
(10, 'Miễn dịch - Đề kháng', 2, 'Tăng cường sức đề kháng', 'active'),
(11, 'Cơ xương khớp', 2, 'Hỗ trợ xương khớp', 'active'),
(12, 'Chăm sóc da mặt', 3, 'Sản phẩm chăm sóc da mặt', 'active'),
(13, 'Chăm sóc cơ thể', 3, 'Sản phẩm chăm sóc cơ thể', 'active'),
(14, 'Chăm sóc tóc - da đầu', 3, 'Sản phẩm chăm sóc tóc', 'active'),
(15, 'Chăm sóc răng miệng', 4, 'Sản phẩm chăm sóc răng miệng', 'active'),
(16, 'Vệ sinh cá nhân', 4, 'Sản phẩm vệ sinh cá nhân', 'active'),
(17, 'Đồ dùng gia đình', 4, 'Đồ dùng gia đình', 'active'),
(18, 'Dụng cụ theo dõi', 5, 'Thiết bị theo dõi sức khỏe', 'active'),
(19, 'Dụng cụ sơ cứu', 5, 'Bộ dụng cụ sơ cứu', 'active'),
(20, 'Khẩu trang', 5, 'Các loại khẩu trang', 'active');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `internal_movements`
--

CREATE TABLE `internal_movements` (
  `movement_id` int(11) NOT NULL,
  `warehouse_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `batch_id` int(11) NOT NULL,
  `from_bin_id` int(11) NOT NULL,
  `to_bin_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `performed_by` int(11) NOT NULL,
  `movement_date` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `internal_movements`
--

INSERT INTO `internal_movements` (`movement_id`, `warehouse_id`, `product_id`, `batch_id`, `from_bin_id`, `to_bin_id`, `quantity`, `performed_by`, `movement_date`) VALUES
(3, 1, 4, 4, 1, 2, 400, 1, '2026-06-06 22:10:38'),
(4, 1, 12, 12, 1, 2, 300, 1, '2026-06-06 22:13:10'),
(31, 1, 39, 39, 1, 2, 39, 1, '2026-06-06 22:20:26'),
(32, 1, 32, 32, 1, 2, 150, 1, '2026-06-06 22:20:26'),
(33, 1, 30, 30, 1, 2, 300, 1, '2026-06-06 22:20:26'),
(34, 1, 13, 13, 1, 2, 100, 1, '2026-06-06 22:20:26'),
(35, 1, 17, 17, 1, 2, 100, 1, '2026-06-06 22:20:26'),
(36, 1, 15, 15, 1, 2, 50, 1, '2026-06-06 22:20:26'),
(37, 1, 12, 12, 1, 2, 100, 1, '2026-06-06 22:20:26'),
(38, 1, 33, 33, 1, 2, 100, 1, '2026-06-06 22:20:26'),
(39, 1, 2, 2, 1, 2, 250, 1, '2026-06-06 22:20:26'),
(40, 1, 25, 25, 1, 2, 150, 1, '2026-06-06 22:20:26'),
(41, 1, 1, 1, 1, 3, 400, 1, '2026-06-06 22:27:57'),
(42, 1, 3, 3, 1, 3, 2000, 1, '2026-06-06 22:27:57'),
(43, 1, 5, 5, 1, 3, 100, 1, '2026-06-06 22:27:57'),
(44, 1, 6, 6, 1, 3, 300, 1, '2026-06-06 22:27:57'),
(45, 1, 7, 7, 1, 3, 600, 1, '2026-06-06 22:27:57'),
(46, 1, 8, 8, 1, 3, 69, 1, '2026-06-06 22:27:57'),
(47, 1, 8, 8, 1, 2, 181, 1, '2026-06-06 22:27:57'),
(48, 1, 9, 9, 1, 2, 500, 1, '2026-06-06 22:27:57'),
(49, 1, 10, 10, 1, 2, 200, 1, '2026-06-06 22:27:57'),
(50, 1, 11, 11, 1, 2, 150, 1, '2026-06-06 22:27:57'),
(51, 1, 14, 14, 1, 2, 80, 1, '2026-06-06 22:27:57'),
(52, 1, 16, 16, 1, 2, 60, 1, '2026-06-06 22:27:57'),
(53, 1, 18, 18, 1, 2, 200, 1, '2026-06-06 22:27:57'),
(54, 1, 19, 19, 1, 2, 59, 1, '2026-06-06 22:27:57'),
(55, 1, 4, 4, 2, 13, 400, 1, '2026-06-06 22:32:25'),
(56, 1, 12, 12, 2, 13, 400, 1, '2026-06-06 22:32:25'),
(57, 1, 39, 39, 2, 13, 39, 1, '2026-06-06 22:32:25'),
(58, 1, 32, 32, 2, 13, 150, 1, '2026-06-06 22:32:25'),
(59, 1, 30, 30, 2, 13, 300, 1, '2026-06-06 22:32:25'),
(60, 1, 13, 13, 2, 13, 100, 1, '2026-06-06 22:32:25'),
(61, 1, 17, 17, 2, 13, 100, 1, '2026-06-06 22:32:25'),
(62, 1, 15, 15, 2, 13, 50, 1, '2026-06-06 22:32:25'),
(63, 1, 33, 33, 2, 13, 100, 1, '2026-06-06 22:32:25'),
(64, 1, 2, 2, 2, 13, 95, 1, '2026-06-06 22:32:25'),
(65, 1, 1, 1, 3, 13, 400, 1, '2026-06-06 22:32:25'),
(66, 1, 3, 3, 3, 13, 1334, 1, '2026-06-06 22:32:25'),
(67, 1, 19, 19, 1, 13, 1, 1, '2026-06-06 22:32:25'),
(68, 1, 19, 19, 1, 15, 90, 1, '2026-06-06 22:33:00'),
(69, 1, 20, 20, 1, 15, 80, 1, '2026-06-06 22:33:00'),
(70, 1, 21, 21, 1, 15, 100, 1, '2026-06-06 22:33:00'),
(71, 1, 22, 22, 1, 15, 120, 1, '2026-06-06 22:33:00'),
(72, 1, 23, 23, 1, 15, 90, 1, '2026-06-06 22:33:00'),
(73, 1, 24, 24, 1, 15, 200, 1, '2026-06-06 22:33:00'),
(74, 1, 26, 26, 1, 15, 100, 1, '2026-06-06 22:33:00'),
(75, 1, 27, 27, 1, 15, 80, 1, '2026-06-06 22:33:00'),
(76, 1, 28, 28, 1, 15, 7, 1, '2026-06-06 22:33:00'),
(77, 1, 4, 4, 13, 15, 400, 1, '2026-06-06 22:33:00'),
(78, 1, 12, 12, 13, 15, 400, 1, '2026-06-06 22:33:00'),
(79, 1, 39, 39, 13, 15, 39, 1, '2026-06-06 22:33:00'),
(80, 1, 32, 32, 13, 15, 27, 1, '2026-06-06 22:33:00'),
(81, 1, 2, 2, 2, 15, 155, 1, '2026-06-06 22:33:00'),
(82, 1, 25, 25, 2, 15, 150, 1, '2026-06-06 22:33:00'),
(83, 1, 8, 8, 2, 15, 128, 1, '2026-06-06 22:33:00'),
(84, 1, 3, 3, 3, 15, 433, 1, '2026-06-06 22:33:00'),
(85, 1, 28, 28, 1, 16, 93, 1, '2026-06-06 22:33:38'),
(86, 1, 29, 29, 1, 16, 200, 1, '2026-06-06 22:33:38'),
(87, 1, 31, 31, 1, 16, 500, 1, '2026-06-06 22:33:38'),
(88, 1, 34, 34, 1, 16, 120, 1, '2026-06-06 22:33:38'),
(89, 1, 35, 35, 1, 16, 80, 1, '2026-06-06 22:33:38'),
(90, 1, 36, 36, 1, 16, 8, 1, '2026-06-06 22:33:38'),
(91, 1, 32, 32, 13, 17, 123, 1, '2026-06-06 22:33:38'),
(92, 1, 30, 30, 13, 17, 300, 1, '2026-06-06 22:33:38'),
(93, 1, 13, 13, 13, 17, 100, 1, '2026-06-06 22:33:38'),
(94, 1, 17, 17, 13, 17, 100, 1, '2026-06-06 22:33:38'),
(95, 1, 15, 15, 13, 17, 50, 1, '2026-06-06 22:33:38'),
(96, 1, 33, 33, 13, 17, 100, 1, '2026-06-06 22:33:38'),
(97, 1, 2, 2, 13, 17, 95, 1, '2026-06-06 22:33:38'),
(98, 1, 1, 1, 13, 17, 133, 1, '2026-06-06 22:33:38'),
(99, 1, 19, 19, 15, 16, 90, 1, '2026-06-06 22:33:38'),
(100, 1, 20, 20, 15, 16, 80, 1, '2026-06-06 22:33:38'),
(101, 1, 21, 21, 15, 16, 100, 1, '2026-06-06 22:33:38'),
(102, 1, 22, 22, 15, 16, 120, 1, '2026-06-06 22:33:38'),
(103, 1, 23, 23, 15, 16, 90, 1, '2026-06-06 22:33:38'),
(104, 1, 24, 24, 15, 16, 200, 1, '2026-06-06 22:33:38'),
(105, 1, 26, 26, 15, 16, 100, 1, '2026-06-06 22:33:38'),
(106, 1, 27, 27, 15, 16, 80, 1, '2026-06-06 22:33:38'),
(107, 1, 28, 28, 15, 16, 7, 1, '2026-06-06 22:33:38'),
(108, 1, 4, 4, 15, 16, 130, 1, '2026-06-06 22:33:38'),
(109, 1, 8, 8, 2, 17, 53, 1, '2026-06-06 22:33:38'),
(110, 1, 9, 9, 2, 17, 448, 1, '2026-06-06 22:33:38'),
(111, 1, 3, 3, 3, 16, 233, 1, '2026-06-06 22:33:38'),
(112, 1, 5, 5, 3, 16, 100, 1, '2026-06-06 22:33:38'),
(113, 1, 6, 6, 3, 16, 71, 1, '2026-06-06 22:33:38'),
(114, 1, 6, 6, 3, 17, 97, 1, '2026-06-06 22:33:38'),
(115, 1, 28, 28, 16, 18, 100, 1, '2026-06-06 22:34:32'),
(116, 1, 29, 29, 16, 18, 200, 1, '2026-06-06 22:34:32'),
(117, 1, 31, 31, 16, 18, 150, 1, '2026-06-06 22:34:32'),
(118, 1, 36, 36, 1, 18, 42, 1, '2026-06-06 22:34:32'),
(119, 1, 37, 37, 1, 18, 100, 1, '2026-06-06 22:34:32'),
(120, 1, 38, 38, 1, 18, 30, 1, '2026-06-06 22:34:32'),
(121, 1, 40, 40, 1, 18, 80, 1, '2026-06-06 22:34:32'),
(122, 1, 41, 41, 1, 18, 48, 1, '2026-06-06 22:34:32'),
(123, 1, 1, 1, 13, 18, 267, 1, '2026-06-06 22:34:32'),
(124, 1, 3, 3, 13, 18, 33, 1, '2026-06-06 22:34:32'),
(125, 1, 4, 4, 15, 18, 270, 1, '2026-06-06 22:34:32'),
(126, 1, 12, 12, 15, 18, 30, 1, '2026-06-06 22:34:32'),
(127, 1, 32, 32, 17, 18, 123, 1, '2026-06-06 22:34:32'),
(128, 1, 30, 30, 17, 18, 174, 1, '2026-06-06 22:34:32'),
(129, 1, 9, 9, 2, 18, 52, 1, '2026-06-06 22:34:32'),
(130, 1, 10, 10, 2, 18, 98, 1, '2026-06-06 22:34:32'),
(131, 1, 6, 6, 3, 18, 132, 1, '2026-06-06 22:34:32'),
(132, 1, 7, 7, 3, 18, 18, 1, '2026-06-06 22:34:32'),
(133, 1, 4, 4, 16, 2, 60, 1, '2026-06-06 22:36:27'),
(134, 1, 28, 28, 18, 16, 14, 1, '2026-06-07 13:51:56'),
(135, 1, 41, 41, 1, 16, 13, 1, '2026-06-07 13:51:56'),
(136, 1, 3, 3, 13, 17, 13, 1, '2026-06-07 13:51:56'),
(137, 1, 10, 10, 2, 16, 6, 1, '2026-06-07 13:51:56'),
(138, 1, 7, 7, 3, 16, 6, 1, '2026-06-07 13:51:56'),
(139, 1, 12, 12, 15, 17, 3, 1, '2026-06-07 13:51:56');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `inventory_losses`
--

CREATE TABLE `inventory_losses` (
  `loss_id` int(11) NOT NULL,
  `transfer_item_id` int(11) NOT NULL,
  `batch_id` int(11) NOT NULL,
  `lost_quantity` int(11) NOT NULL,
  `loss_type` varchar(50) DEFAULT NULL,
  `reported_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `inventory_losses`
--

INSERT INTO `inventory_losses` (`loss_id`, `transfer_item_id`, `batch_id`, `lost_quantity`, `loss_type`, `reported_date`, `notes`) VALUES
(1, 4, 1, 5, 'damaged', '2026-06-05 08:21:25', 'hỏng');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `products`
--

CREATE TABLE `products` (
  `product_id` int(11) NOT NULL,
  `product_name` varchar(200) NOT NULL,
  `active_ingredient` varchar(200) DEFAULT NULL,
  `dosage_concentration` varchar(100) DEFAULT NULL,
  `unit` varchar(20) DEFAULT NULL,
  `price` decimal(12,2) DEFAULT NULL,
  `storage_condition` varchar(100) DEFAULT NULL,
  `status` varchar(20) DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `products`
--

INSERT INTO `products` (`product_id`, `product_name`, `active_ingredient`, `dosage_concentration`, `unit`, `price`, `storage_condition`, `status`, `category_id`) VALUES
(1, 'Hoạt Huyết Trường Phúc', 'Cao đặc hỗn hợp dược liệu', '3 vỉ x 10 viên', 'Hộp', 100000.00, 'Khô thoáng', 'active', 6),
(2, 'Cebraton Traphaco', 'Đinh lăng, Cao khô lá Bạch quả', '5 vỉ x 10 viên', 'Hộp', 160000.00, 'Khô thoáng', 'active', 6),
(3, 'Gikanin 500mg', 'N-Acetyl-dl-leucin', '500mg', 'Viên', 1000.00, 'Khô thoáng', 'active', 6),
(4, 'Momvina', 'Dimethylhydrate', '50mg', 'Hộp', 91000.00, 'Khô thoáng', 'active', 7),
(5, 'Laferine 80mg', 'Cao khô lá Bạch quả', '80mg', 'Hộp', 1200000.00, 'Khô thoáng', 'active', 7),
(6, 'Dưỡng Tâm An Thần Danapha', 'Long nhãn, Lá vông, Lá dâu', '100 viên', 'Hộp', 75000.00, 'Khô thoáng', 'active', 7),
(7, 'Simegaz Plus OPV', 'Nhôm hydroxyd, Magnesi hydroxyd', '10ml', 'Gói', 4000.00, 'Khô thoáng', 'active', 8),
(8, 'Đại Tràng Trường Phúc', 'Cao đặc hỗn hợp dược liệu', '3 vỉ x 10 viên', 'Hộp', 105000.00, 'Khô thoáng', 'active', 8),
(9, 'Fudophos Phương Đông', 'Sucralfat', '1000mg', 'Gói', 3900.00, 'Khô thoáng', 'active', 8),
(10, 'Omega 3 Power', 'Dầu cá tự nhiên', '1000mg', 'Hộp', 330000.00, 'Khô thoáng', 'active', 9),
(11, 'NutriGrow Nutrimed', 'Calcium Citrate, Vitamin D3, K2', '60 viên', 'Hộp', 480000.00, 'Khô thoáng', 'active', 9),
(12, 'Canxi D3 K2 Kingphar', 'Calci glucoheptonat, Vitamin D3, K2', '550mg', 'Hộp', 115000.00, 'Khô thoáng', 'active', 9),
(13, 'Brauer Baby D3+K2', 'Vitamin D3, Vitamin K2', '10ml', 'Hộp', 316800.00, 'Khô thoáng', 'active', 10),
(14, 'Sâm Đông Trùng Hạ Thảo', 'Nhân sâm, Linh chi, Đông trùng hạ thảo', '20 vỉ', 'Hộp', 382000.00, 'Khô thoáng', 'active', 10),
(15, 'Calcium Premium', 'Canxi từ vỏ sò, Magie', '120 viên', 'Hộp', 920000.00, 'Khô thoáng', 'active', 11),
(16, 'Dr. Caci Ocavill', 'Canxi bisglycinate, Vitamin D3, K2', '60 viên', 'Hộp', 599000.00, 'Khô thoáng', 'active', 11),
(17, 'Calci Nano Hải Thượng', 'Canxi carbonate nano', '60 viên', 'Hộp', 250000.00, 'Khô thoáng', 'active', 11),
(18, 'SVR Sebiaclear', 'Glycerin, Gluconolactone', '200ml', 'Tuýp', 405000.00, 'Khô thoáng', 'active', 12),
(19, 'JMSolution Ringer', 'Peg-6 Caprylic', '500ml', 'Chai', 159200.00, 'Khô thoáng', 'active', 12),
(20, 'Transino Cream', 'Glycosyl Trehalose', '35g', 'Hộp', 1110000.00, 'Khô thoáng', 'active', 12),
(21, 'Sachi Thảo dược', 'Trà xanh, Tinh dầu tràm', '250ml', 'Hộp', 139000.00, 'Khô thoáng', 'active', 13),
(22, 'Neo Acness', 'Tinh chất tràm trà', '250ml', 'Hộp', 185000.00, 'Khô thoáng', 'active', 13),
(23, 'Dr.Ciccarelli Cream', 'Betaine', '25ml', 'Hộp', 176000.00, 'Khô thoáng', 'active', 13),
(24, 'Dầu xả Hoa Bưởi', 'Tinh dầu bưởi', '300ml', 'Hộp', 100000.00, 'Khô thoáng', 'active', 14),
(25, 'Dầu gội Haircare', 'Panthenol', '50ml', 'Tuýp', 68000.00, 'Khô thoáng', 'active', 14),
(26, 'Dầu gội khô Batiste', 'Rice Bran', '200ml', 'Chai', 156000.00, 'Khô thoáng', 'active', 14),
(27, 'Pearlie White', 'Chlorhexidine', '250ml', 'Chai', 175000.00, 'Khô thoáng', 'active', 15),
(28, 'Kin Gingival', 'Chiết xuất chăm sóc nướu', '250ml', 'Chai', 142000.00, 'Khô thoáng', 'active', 15),
(29, 'Nước muối Vinh Phúc', 'Nano bạc', '1000ml', 'Chai', 18000.00, 'Khô thoáng', 'active', 15),
(30, 'Bông tẩy trang KamiCare', '100% bông thiên nhiên', '120 miếng', 'Túi', 26400.00, 'Khô thoáng', 'active', 16),
(31, 'Tăm bông Niva', 'Bông, nhựa', '100 que', 'Túi', 9500.00, 'Khô thoáng', 'active', 16),
(32, 'Bông Silcot', 'Sợi Rayon', '82 miếng', 'Hộp', 38000.00, 'Khô thoáng', 'active', 16),
(33, 'Cao đuổi muỗi Ola Papi', 'Tinh dầu thảo dược', '20g', 'Hộp', 76000.00, 'Khô thoáng', 'active', 17),
(34, 'Xịt chống muỗi Remos', 'Sả chanh', '150ml', 'Chai', 70000.00, 'Khô thoáng', 'active', 17),
(35, 'Tinh dầu Thảo Nguyên', 'Sả chanh', '200ml', 'Chai', 89250.00, 'Khô thoáng', 'active', 17),
(36, 'Nhiệt kế Fuji', 'Nhựa', '1 cái', 'Hộp', 69000.00, 'Khô thoáng', 'active', 18),
(37, 'Que thử Easy Max', 'Kim loại', '25 que', 'Hộp', 169000.00, 'Khô thoáng', 'active', 18),
(38, 'Máy đo huyết áp Omron', 'Nhựa', '1 cái', 'Hộp', 850000.00, 'Khô thoáng', 'active', 18),
(39, 'Băng Urgo Family', 'Polyethylene', '20 miếng', 'Gói', 16000.00, 'Khô thoáng', 'active', 19),
(40, 'Xịt giảm đau Ovifa', 'Xuyên ô, Tam thất', '60ml', 'Hộp', 125000.00, 'Khô thoáng', 'active', 19),
(41, 'Miếng dán hạ sốt Lion', 'Miếng dán', '8 gói', 'Hộp', 130000.00, 'Khô thoáng', 'active', 19),
(42, 'Khẩu trang Niva N95', 'Vải không dệt', '10 cái', 'Hộp', 49000.00, 'Khô thoáng', 'active', 20),
(43, 'Khẩu trang Hamita', 'Vải không dệt', '5 cái', 'Gói', 35000.00, 'Khô thoáng', 'active', 20),
(44, 'Khẩu trang Dolphin', 'Vải', '10 cái', 'Hộp', 24000.00, 'Khô thoáng', 'active', 20);

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `product_batches`
--

CREATE TABLE `product_batches` (
  `batch_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `batch_number` varchar(50) NOT NULL,
  `manufacturing_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `status` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `product_batches`
--

INSERT INTO `product_batches` (`batch_id`, `product_id`, `batch_number`, `manufacturing_date`, `expiry_date`, `status`) VALUES
(1, 1, 'HOẠTH-001', '2024-01-01', '2026-06-30', 'available'),
(2, 2, 'CEBRA-002', '2024-01-01', '2027-12-31', 'available'),
(3, 3, 'GIKAN-003', '2024-01-01', '2027-12-31', 'available'),
(4, 4, 'MOMVI-004', '2024-01-01', '2027-12-31', 'available'),
(5, 5, 'LAFER-005', '2024-01-01', '2027-12-31', 'available'),
(6, 6, 'DƯỠNG-006', '2024-01-01', '2027-12-31', 'available'),
(7, 7, 'SIMEG-007', '2024-01-01', '2027-12-31', 'available'),
(8, 8, 'ĐẠITR-008', '2024-01-01', '2027-12-31', 'available'),
(9, 9, 'FUDOP-009', '2024-01-01', '2027-12-31', 'available'),
(10, 10, 'OMEGA-010', '2024-01-01', '2027-12-31', 'available'),
(11, 11, 'NUTRI-011', '2024-01-01', '2027-12-31', 'available'),
(12, 12, 'CANXI-012', '2024-01-01', '2027-12-31', 'available'),
(13, 13, 'BRAUE-013', '2024-01-01', '2027-12-31', 'available'),
(14, 14, 'SÂMĐÔ-014', '2024-01-01', '2027-12-31', 'available'),
(15, 15, 'CALCI-015', '2024-01-01', '2027-12-31', 'available'),
(16, 16, 'DR.CA-016', '2024-01-01', '2027-12-31', 'available'),
(17, 17, 'CALCI-017', '2024-01-01', '2027-12-31', 'available'),
(18, 18, 'SVRSE-018', '2024-01-01', '2027-12-31', 'available'),
(19, 19, 'JMSOL-019', '2024-01-01', '2027-12-31', 'available'),
(20, 20, 'TRANS-020', '2024-01-01', '2027-12-31', 'available'),
(21, 21, 'SACHI-021', '2024-01-01', '2027-12-31', 'available'),
(22, 22, 'NEOAC-022', '2024-01-01', '2027-12-31', 'available'),
(23, 23, 'DR.CI-023', '2024-01-01', '2027-12-31', 'available'),
(24, 24, 'DẦUXẢ-024', '2024-01-01', '2027-12-31', 'available'),
(25, 25, 'DẦUGỘ-025', '2024-01-01', '2027-12-31', 'available'),
(26, 26, 'DẦUGỘ-026', '2024-01-01', '2027-12-31', 'available'),
(27, 27, 'PEARL-027', '2024-01-01', '2027-12-31', 'available'),
(28, 28, 'KINGI-028', '2024-01-01', '2027-12-31', 'available'),
(29, 29, 'NƯỚCM-029', '2024-01-01', '2027-12-31', 'available'),
(30, 30, 'BÔNGT-030', '2024-01-01', '2027-12-31', 'available'),
(31, 31, 'TĂMBÔ-031', '2024-01-01', '2027-12-31', 'available'),
(32, 32, 'BÔNGS-032', '2024-01-01', '2027-12-31', 'available'),
(33, 33, 'CAOĐU-033', '2024-01-01', '2027-12-31', 'available'),
(34, 34, 'XỊTCH-034', '2024-01-01', '2027-12-31', 'available'),
(35, 35, 'TINHD-035', '2024-01-01', '2027-12-31', 'available'),
(36, 36, 'NHIỆT-036', '2024-01-01', '2027-12-31', 'available'),
(37, 37, 'QUETH-037', '2024-01-01', '2027-12-31', 'available'),
(38, 38, 'MÁYĐO-038', '2024-01-01', '2027-12-31', 'available'),
(39, 39, 'BĂNGU-039', '2024-01-01', '2027-12-31', 'available'),
(40, 40, 'XỊTGI-040', '2024-01-01', '2027-12-31', 'available'),
(41, 41, 'MIẾNG-041', '2024-01-01', '2027-12-31', 'available'),
(42, 42, 'KHẨUT-042', '2024-01-01', '2027-12-31', 'available'),
(43, 43, 'KHẨUT-043', '2024-01-01', '2027-12-31', 'available'),
(44, 44, 'KHẨUT-044', '2024-01-01', '2027-12-31', 'available');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `transfer_items`
--

CREATE TABLE `transfer_items` (
  `transfer_item_id` int(11) NOT NULL,
  `transfer_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `batch_id` int(11) NOT NULL,
  `from_bin_id` int(11) NOT NULL,
  `to_bin_id` int(11) NOT NULL,
  `requested_qty` int(11) DEFAULT 0,
  `dispatched_qty` int(11) DEFAULT 0,
  `received_qty` int(11) DEFAULT 0,
  `qc_status` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `transfer_items`
--

INSERT INTO `transfer_items` (`transfer_item_id`, `transfer_id`, `product_id`, `batch_id`, `from_bin_id`, `to_bin_id`, `requested_qty`, `dispatched_qty`, `received_qty`, `qc_status`) VALUES
(1, 1, 1, 1, 1, 4, 100, 100, 100, 'passed'),
(2, 1, 2, 2, 1, 4, 50, 50, 50, 'passed'),
(4, 2, 1, 1, 1, 5, 80, 80, 75, 'passed'),
(5, 2, 3, 3, 2, 5, 150, 150, 150, 'passed'),
(7, 3, 4, 4, 2, 6, 60, 60, 60, 'passed'),
(11, 7, 39, 39, 15, 10, 10, 10, 10, 'passed'),
(12, 8, 1, 1, 1, 2, 5, 0, 0, NULL),
(13, 10, 30, 30, 17, 12, 30, 30, 0, 'pending');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `transfer_orders`
--

CREATE TABLE `transfer_orders` (
  `transfer_id` int(11) NOT NULL,
  `transfer_code` varchar(50) NOT NULL,
  `from_warehouse_id` int(11) NOT NULL,
  `to_warehouse_id` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` varchar(30) DEFAULT NULL,
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `transfer_orders`
--

INSERT INTO `transfer_orders` (`transfer_id`, `transfer_code`, `from_warehouse_id`, `to_warehouse_id`, `created_by`, `created_date`, `status`, `notes`) VALUES
(1, 'TF-20260601-001', 1, 2, 1, '2026-06-05 08:04:19', 'completed', NULL),
(2, 'TF-20260601-002', 1, 3, 1, '2026-06-05 08:04:19', 'completed', NULL),
(3, 'TF-20260602-001', 1, 4, 1, '2026-06-05 08:04:19', 'completed', NULL),
(7, 'TF-20260606-4234', 1, 8, 1, '2026-06-06 15:44:39', 'completed', 'Người dùng hủy lệnh trực tiếp'),
(8, 'TF-TEST-CANCEL-1780760778', 1, 1, 1, '2026-06-06 15:46:18', 'cancelled', 'Người dùng hủy lệnh trực tiếp'),
(10, 'TF-20260606-4861', 1, 10, 1, '2026-06-06 15:48:45', 'in_transit', NULL);

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `warehouses`
--

CREATE TABLE `warehouses` (
  `warehouse_id` int(11) NOT NULL,
  `warehouse_name` varchar(100) NOT NULL,
  `address` text DEFAULT NULL,
  `warehouse_type` varchar(30) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `warehouses`
--

INSERT INTO `warehouses` (`warehouse_id`, `warehouse_name`, `address`, `warehouse_type`) VALUES
(1, 'Kho tổng Long Châu', 'KCN Quang Minh, Mê Linh, Hà Nội', 'central'),
(2, 'Nhà thuốc Long Châu - Cầu Giấy', 'Quận Cầu Giấy, Hà Nội', 'branch'),
(3, 'Nhà thuốc Long Châu - Hai Bà Trưng', 'Quận Hai Bà Trưng, Hà Nội', 'branch'),
(4, 'Nhà thuốc Long Châu - Long Biên', 'Quận Long Biên, Hà Nội', 'branch'),
(5, 'Nhà thuốc Long Châu - Hoàn Kiếm', 'Quận Hoàn Kiếm, Hà Nội', 'branch'),
(6, 'Nhà thuốc Long Châu - Đống Đa', 'Quận Đống Đa, Hà Nội', 'branch'),
(7, 'Nhà thuốc Long Châu - Hoàng Mai', 'Quận Hoàng Mai, Hà Nội', 'branch'),
(8, 'Nhà thuốc Long Châu - Bắc Từ Liêm', 'Quận Bắc Từ Liêm, Hà Nội', 'branch'),
(9, 'Nhà thuốc Long Châu - Nam Từ Liêm', 'Quận Nam Từ Liêm, Hà Nội', 'branch'),
(10, 'Nhà thuốc Long Châu - Hà Đông', 'Quận Hà Đông, Hà Nội', 'branch');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `warehouse_bins`
--

CREATE TABLE `warehouse_bins` (
  `bin_id` int(11) NOT NULL,
  `warehouse_id` int(11) NOT NULL,
  `zone_name` varchar(100) DEFAULT NULL,
  `capacity` int(11) NOT NULL DEFAULT 1000
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `warehouse_bins`
--

INSERT INTO `warehouse_bins` (`bin_id`, `warehouse_id`, `zone_name`, `capacity`) VALUES
(1, 1, 'Khu A - Kệ 1', 2000),
(2, 1, 'Khu A - Kệ 2', 1000),
(3, 1, 'Khu B - Kệ 1', 1000),
(4, 2, 'Khu chính - Kệ 1', 1000),
(5, 3, 'Khu chính - Kệ 1', 1000),
(6, 4, 'Khu chính - Kệ 1', 1000),
(7, 5, 'Khu chính - Kệ 1', 1000),
(8, 6, 'Khu chính - Kệ 1', 1000),
(9, 7, 'Khu chính - Kệ 1', 1000),
(10, 8, 'Khu chính - Kệ 1', 1000),
(11, 9, 'Khu chính - Kệ 1', 1000),
(12, 10, 'Khu chính - Kệ 1', 1000),
(13, 1, 'Khu B - Kệ 2', 2000),
(15, 1, 'Zone C - Kệ 1', 2000),
(16, 1, 'Khu A - Kệ 3', 3000),
(17, 1, 'Zone C - Kệ 2', 2000),
(18, 1, 'Khu B - Kệ 3', 3000);

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `warehouse_inventory`
--

CREATE TABLE `warehouse_inventory` (
  `inventory_id` int(11) NOT NULL,
  `warehouse_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `batch_id` int(11) NOT NULL,
  `bin_id` int(11) NOT NULL,
  `actual_quantity` int(11) DEFAULT 0,
  `safety_stock_level` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Đang đổ dữ liệu cho bảng `warehouse_inventory`
--

INSERT INTO `warehouse_inventory` (`inventory_id`, `warehouse_id`, `product_id`, `batch_id`, `bin_id`, `actual_quantity`, `safety_stock_level`) VALUES
(41, 1, 41, 41, 1, 89, 30),
(42, 1, 42, 42, 1, 500, 100),
(43, 1, 43, 43, 1, 300, 60),
(44, 1, 44, 44, 1, 400, 80),
(64, 2, 1, 1, 4, 100, 100),
(65, 2, 2, 2, 4, 40, 50),
(66, 3, 1, 1, 5, 75, 100),
(67, 3, 3, 3, 5, 150, 200),
(110, 1, 7, 7, 3, 576, 100),
(111, 1, 8, 8, 3, 69, 50),
(114, 1, 10, 10, 2, 96, 50),
(115, 1, 11, 11, 2, 150, 30),
(116, 1, 14, 14, 2, 80, 20),
(117, 1, 16, 16, 2, 60, 15),
(118, 1, 18, 18, 2, 200, 40),
(119, 1, 19, 19, 2, 59, 30),
(131, 1, 3, 3, 13, 1288, 200),
(132, 1, 19, 19, 13, 1, 30),
(143, 1, 12, 12, 15, 367, 60),
(144, 1, 39, 39, 15, 29, 40),
(145, 1, 32, 32, 15, 27, 30),
(146, 1, 2, 2, 15, 155, 50),
(147, 1, 25, 25, 15, 150, 30),
(148, 1, 8, 8, 15, 128, 50),
(149, 1, 3, 3, 15, 433, 200),
(152, 1, 31, 31, 16, 350, 100),
(153, 1, 34, 34, 16, 120, 25),
(154, 1, 35, 35, 16, 80, 20),
(155, 1, 36, 36, 16, 8, 10),
(157, 1, 30, 30, 17, 96, 60),
(158, 1, 13, 13, 17, 100, 20),
(159, 1, 17, 17, 17, 100, 20),
(160, 1, 15, 15, 17, 50, 10),
(161, 1, 33, 33, 17, 100, 20),
(162, 1, 2, 2, 17, 95, 50),
(163, 1, 1, 1, 17, 133, 100),
(164, 1, 19, 19, 16, 90, 30),
(165, 1, 20, 20, 16, 80, 20),
(166, 1, 21, 21, 16, 100, 20),
(167, 1, 22, 22, 16, 120, 25),
(168, 1, 23, 23, 16, 90, 20),
(169, 1, 24, 24, 16, 200, 40),
(170, 1, 26, 26, 16, 100, 20),
(171, 1, 27, 27, 16, 80, 20),
(172, 1, 4, 4, 16, 70, 80),
(173, 1, 8, 8, 17, 53, 50),
(174, 1, 9, 9, 17, 448, 100),
(175, 1, 3, 3, 16, 233, 200),
(176, 1, 5, 5, 16, 100, 20),
(177, 1, 6, 6, 16, 71, 50),
(178, 1, 6, 6, 17, 97, 50),
(179, 1, 28, 28, 18, 86, 20),
(180, 1, 29, 29, 18, 200, 40),
(181, 1, 31, 31, 18, 150, 100),
(182, 1, 36, 36, 18, 42, 10),
(183, 1, 37, 37, 18, 100, 20),
(184, 1, 38, 38, 18, 30, 5),
(185, 1, 40, 40, 18, 80, 20),
(186, 1, 41, 41, 18, 48, 30),
(187, 1, 1, 1, 18, 267, 100),
(188, 1, 3, 3, 18, 33, 200),
(189, 1, 4, 4, 18, 270, 80),
(190, 1, 12, 12, 18, 30, 60),
(191, 1, 32, 32, 18, 123, 30),
(192, 1, 30, 30, 18, 174, 60),
(193, 1, 9, 9, 18, 52, 100),
(194, 1, 10, 10, 18, 98, 50),
(195, 1, 6, 6, 18, 132, 50),
(196, 1, 7, 7, 18, 18, 100),
(198, 4, 4, 4, 6, 60, 0),
(199, 8, 39, 39, 10, 10, 0),
(200, 1, 28, 28, 16, 14, 20),
(201, 1, 41, 41, 16, 13, 30),
(202, 1, 3, 3, 17, 13, 200),
(203, 1, 10, 10, 16, 6, 50),
(204, 1, 7, 7, 16, 6, 100),
(205, 1, 12, 12, 17, 3, 60);

--
-- Chỉ mục cho các bảng đã đổ
--

--
-- Chỉ mục cho bảng `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Chỉ mục cho bảng `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`category_id`),
  ADD KEY `parent_id` (`parent_id`);

--
-- Chỉ mục cho bảng `internal_movements`
--
ALTER TABLE `internal_movements`
  ADD PRIMARY KEY (`movement_id`),
  ADD KEY `warehouse_id` (`warehouse_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `from_bin_id` (`from_bin_id`),
  ADD KEY `to_bin_id` (`to_bin_id`),
  ADD KEY `performed_by` (`performed_by`);

--
-- Chỉ mục cho bảng `inventory_losses`
--
ALTER TABLE `inventory_losses`
  ADD PRIMARY KEY (`loss_id`),
  ADD KEY `transfer_item_id` (`transfer_item_id`),
  ADD KEY `batch_id` (`batch_id`);

--
-- Chỉ mục cho bảng `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`product_id`),
  ADD KEY `category_id` (`category_id`);

--
-- Chỉ mục cho bảng `product_batches`
--
ALTER TABLE `product_batches`
  ADD PRIMARY KEY (`batch_id`),
  ADD UNIQUE KEY `unique_batch` (`product_id`,`batch_number`);

--
-- Chỉ mục cho bảng `transfer_items`
--
ALTER TABLE `transfer_items`
  ADD PRIMARY KEY (`transfer_item_id`),
  ADD KEY `transfer_id` (`transfer_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `from_bin_id` (`from_bin_id`),
  ADD KEY `to_bin_id` (`to_bin_id`);

--
-- Chỉ mục cho bảng `transfer_orders`
--
ALTER TABLE `transfer_orders`
  ADD PRIMARY KEY (`transfer_id`),
  ADD UNIQUE KEY `transfer_code` (`transfer_code`),
  ADD KEY `from_warehouse_id` (`from_warehouse_id`),
  ADD KEY `to_warehouse_id` (`to_warehouse_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Chỉ mục cho bảng `warehouses`
--
ALTER TABLE `warehouses`
  ADD PRIMARY KEY (`warehouse_id`);

--
-- Chỉ mục cho bảng `warehouse_bins`
--
ALTER TABLE `warehouse_bins`
  ADD PRIMARY KEY (`bin_id`),
  ADD KEY `warehouse_id` (`warehouse_id`);

--
-- Chỉ mục cho bảng `warehouse_inventory`
--
ALTER TABLE `warehouse_inventory`
  ADD PRIMARY KEY (`inventory_id`),
  ADD KEY `warehouse_id` (`warehouse_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `bin_id` (`bin_id`);

--
-- AUTO_INCREMENT cho các bảng đã đổ
--

--
-- AUTO_INCREMENT cho bảng `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT cho bảng `categories`
--
ALTER TABLE `categories`
  MODIFY `category_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT cho bảng `internal_movements`
--
ALTER TABLE `internal_movements`
  MODIFY `movement_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=140;

--
-- AUTO_INCREMENT cho bảng `inventory_losses`
--
ALTER TABLE `inventory_losses`
  MODIFY `loss_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT cho bảng `products`
--
ALTER TABLE `products`
  MODIFY `product_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=45;

--
-- AUTO_INCREMENT cho bảng `product_batches`
--
ALTER TABLE `product_batches`
  MODIFY `batch_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=45;

--
-- AUTO_INCREMENT cho bảng `transfer_items`
--
ALTER TABLE `transfer_items`
  MODIFY `transfer_item_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT cho bảng `transfer_orders`
--
ALTER TABLE `transfer_orders`
  MODIFY `transfer_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT cho bảng `warehouses`
--
ALTER TABLE `warehouses`
  MODIFY `warehouse_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT cho bảng `warehouse_bins`
--
ALTER TABLE `warehouse_bins`
  MODIFY `bin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT cho bảng `warehouse_inventory`
--
ALTER TABLE `warehouse_inventory`
  MODIFY `inventory_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=206;

--
-- Các ràng buộc cho các bảng đã đổ
--

--
-- Các ràng buộc cho bảng `categories`
--
ALTER TABLE `categories`
  ADD CONSTRAINT `categories_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`category_id`);

--
-- Các ràng buộc cho bảng `internal_movements`
--
ALTER TABLE `internal_movements`
  ADD CONSTRAINT `internal_movements_ibfk_1` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`warehouse_id`),
  ADD CONSTRAINT `internal_movements_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`),
  ADD CONSTRAINT `internal_movements_ibfk_3` FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`batch_id`),
  ADD CONSTRAINT `internal_movements_ibfk_4` FOREIGN KEY (`from_bin_id`) REFERENCES `warehouse_bins` (`bin_id`),
  ADD CONSTRAINT `internal_movements_ibfk_5` FOREIGN KEY (`to_bin_id`) REFERENCES `warehouse_bins` (`bin_id`),
  ADD CONSTRAINT `internal_movements_ibfk_6` FOREIGN KEY (`performed_by`) REFERENCES `admins` (`admin_id`);

--
-- Các ràng buộc cho bảng `inventory_losses`
--
ALTER TABLE `inventory_losses`
  ADD CONSTRAINT `inventory_losses_ibfk_1` FOREIGN KEY (`transfer_item_id`) REFERENCES `transfer_items` (`transfer_item_id`),
  ADD CONSTRAINT `inventory_losses_ibfk_2` FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`batch_id`);

--
-- Các ràng buộc cho bảng `products`
--
ALTER TABLE `products`
  ADD CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`);

--
-- Các ràng buộc cho bảng `product_batches`
--
ALTER TABLE `product_batches`
  ADD CONSTRAINT `product_batches_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`);

--
-- Các ràng buộc cho bảng `transfer_items`
--
ALTER TABLE `transfer_items`
  ADD CONSTRAINT `transfer_items_ibfk_1` FOREIGN KEY (`transfer_id`) REFERENCES `transfer_orders` (`transfer_id`),
  ADD CONSTRAINT `transfer_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`),
  ADD CONSTRAINT `transfer_items_ibfk_3` FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`batch_id`),
  ADD CONSTRAINT `transfer_items_ibfk_4` FOREIGN KEY (`from_bin_id`) REFERENCES `warehouse_bins` (`bin_id`),
  ADD CONSTRAINT `transfer_items_ibfk_5` FOREIGN KEY (`to_bin_id`) REFERENCES `warehouse_bins` (`bin_id`);

--
-- Các ràng buộc cho bảng `transfer_orders`
--
ALTER TABLE `transfer_orders`
  ADD CONSTRAINT `transfer_orders_ibfk_1` FOREIGN KEY (`from_warehouse_id`) REFERENCES `warehouses` (`warehouse_id`),
  ADD CONSTRAINT `transfer_orders_ibfk_2` FOREIGN KEY (`to_warehouse_id`) REFERENCES `warehouses` (`warehouse_id`),
  ADD CONSTRAINT `transfer_orders_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `admins` (`admin_id`);

--
-- Các ràng buộc cho bảng `warehouse_bins`
--
ALTER TABLE `warehouse_bins`
  ADD CONSTRAINT `warehouse_bins_ibfk_1` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`warehouse_id`);

--
-- Các ràng buộc cho bảng `warehouse_inventory`
--
ALTER TABLE `warehouse_inventory`
  ADD CONSTRAINT `warehouse_inventory_ibfk_1` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`warehouse_id`),
  ADD CONSTRAINT `warehouse_inventory_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`),
  ADD CONSTRAINT `warehouse_inventory_ibfk_3` FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`batch_id`),
  ADD CONSTRAINT `warehouse_inventory_ibfk_4` FOREIGN KEY (`bin_id`) REFERENCES `warehouse_bins` (`bin_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
