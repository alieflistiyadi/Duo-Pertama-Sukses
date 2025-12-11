-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 05, 2025 at 02:32 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `duopertamasukses`
--

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

CREATE TABLE `customers` (
  `customer_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `address` text DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `customers`
--

INSERT INTO `customers` (`customer_id`, `name`, `address`, `phone`, `email`, `created_at`) VALUES
(1, 'Alief Listyadi', 'Villa Mutiara Cikarang 2 Blok D4 NO 18. Desa Sukasejati, Kec. Cikarang Selatan, Kab. Bekasi, Jawa Barat', '081383033323', NULL, '2025-11-04 06:54:40'),
(2, 'PT Wirarimba Lintang Nusantara', 'Villa Mutiara Cikarang 2 Blok D4 NO 18. Desa Sukasejati, Kec. Cikarang Selatan, Kab. Bekasi, Jawa Barat', '0899211233', NULL, '2025-11-04 08:17:04'),
(3, 'PT Abadi Bangun Jaya ', 'jl melati', '08991299209', NULL, '2025-11-05 01:05:53');

-- --------------------------------------------------------

--
-- Table structure for table `invoices`
--

CREATE TABLE `invoices` (
  `invoice_id` int(11) NOT NULL,
  `po_id` int(11) DEFAULT NULL,
  `invoice_date` date DEFAULT curdate(),
  `subtotal` decimal(12,2) DEFAULT NULL,
  `ppn` decimal(12,2) DEFAULT NULL,
  `total` decimal(12,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `product_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(12,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `stock` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`product_id`, `name`, `description`, `price`, `created_at`, `stock`) VALUES
(1, 'Biji PP Ori', 'Biji PP Ori', 10000.00, '2025-11-04 03:39:25', 0),
(2, 'Biji PE Ori', 'Biji PE Ori', 20000.00, '2025-11-04 04:21:34', 0),
(3, 'BIJI ABS ORI', 'BIJI ABS ORI', 25000.00, '2025-11-04 06:39:02', 10),
(4, 'BIJI PS ORI', 'BIJI PS ORI', 16000.00, '2025-11-04 08:14:00', 120);

-- --------------------------------------------------------

--
-- Table structure for table `purchase_orders`
--

CREATE TABLE `purchase_orders` (
  `po_id` int(11) NOT NULL,
  `order_no` varchar(100) NOT NULL,
  `order_date` date NOT NULL,
  `to_name` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `subtotal` decimal(12,2) DEFAULT 0.00,
  `ppn` decimal(12,2) DEFAULT 0.00,
  `total` decimal(12,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `purchase_orders`
--

INSERT INTO `purchase_orders` (`po_id`, `order_no`, `order_date`, `to_name`, `address`, `customer_id`, `subtotal`, `ppn`, `total`, `created_at`) VALUES
(1, 'DPS/PO-HTP/001/2025', '2025-01-12', 'PT. Jaya Abadi Perkasa', 'JL. KIJ 7', NULL, 200000.00, 22000.00, 222000.00, '2025-11-04 03:39:25'),
(2, 'DPS/PO-HTP/002/2025', '2025-02-01', 'PT. Jaya Abasi', 'makmur', NULL, 400000.00, 44000.00, 444000.00, '2025-11-04 04:21:34'),
(3, 'DPS/PO-HTP/003/2025', '2025-06-20', 'PT. Jaya Abasi', 'makmur jaya ', NULL, 500000.00, 55000.00, 555000.00, '2025-11-04 06:39:02'),
(4, 'DPS/PO-HTP/004/2025', '2025-10-21', 'PT. Berdikari', 'Bediri di kaki sendiri ', NULL, 2648000.00, 291280.00, 2939280.00, '2025-11-04 08:13:59');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_order_items`
--

CREATE TABLE `purchase_order_items` (
  `item_id` int(11) NOT NULL,
  `po_id` int(11) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `satuan` varchar(50) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `qty` int(11) DEFAULT NULL,
  `price` decimal(12,2) DEFAULT NULL,
  `amount` decimal(12,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `purchase_order_items`
--

INSERT INTO `purchase_order_items` (`item_id`, `po_id`, `description`, `satuan`, `product_id`, `qty`, `price`, `amount`) VALUES
(1, 1, 'Biji PP Ori', 'KG', 1, 20, 10000.00, 200000.00),
(2, 2, 'Biji PE Ori', 'KG', 2, 20, 20000.00, 400000.00),
(3, 3, 'BIJI ABS ORI', 'KG', 3, 20, 25000.00, 500000.00),
(5, 4, 'BIJI PS ORI', 'KG', NULL, 128, 16000.00, 2048000.00),
(6, 4, 'BIJI PS KW', 'KG ', NULL, 50, 12000.00, 600000.00);

-- --------------------------------------------------------

--
-- Table structure for table `stock_log`
--

CREATE TABLE `stock_log` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `change_type` enum('IN','OUT') NOT NULL,
  `quantity` int(11) NOT NULL,
  `reference_table` varchar(50) DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `stock_log`
--

INSERT INTO `stock_log` (`id`, `product_id`, `change_type`, `quantity`, `reference_table`, `reference_id`, `note`, `created_at`) VALUES
(1, 2, 'IN', 20, 'purchase_orders', 2, 'Barang masuk dari Purchase Order', '2025-11-04 04:21:34'),
(2, 2, 'OUT', 15, 'sales_orders', 0, 'Barang keluar untuk penjualan', '2025-11-04 04:29:55'),
(3, 3, 'IN', 20, 'purchase_orders', 3, 'Barang masuk dari Purchase Order', '2025-11-04 06:39:02'),
(4, 3, 'OUT', 10, 'sales_orders', 0, 'Barang keluar untuk Penjualan', '2025-11-04 08:11:33'),
(5, 4, 'IN', 128, 'purchase_orders', 4, 'Barang masuk dari Purchase Order', '2025-11-04 08:14:00'),
(6, 4, 'OUT', 8, 'sales_orders', 0, 'Barang keluar untuk Penjualan', '2025-11-04 08:18:25'),
(7, 2, 'OUT', 5, 'sales_orders', 0, 'Barang keluar untuk Penjualan', '2025-11-05 01:06:23');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`customer_id`);

--
-- Indexes for table `invoices`
--
ALTER TABLE `invoices`
  ADD PRIMARY KEY (`invoice_id`),
  ADD KEY `po_id` (`po_id`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`product_id`);

--
-- Indexes for table `purchase_orders`
--
ALTER TABLE `purchase_orders`
  ADD PRIMARY KEY (`po_id`),
  ADD KEY `customer_id` (`customer_id`);

--
-- Indexes for table `purchase_order_items`
--
ALTER TABLE `purchase_order_items`
  ADD PRIMARY KEY (`item_id`),
  ADD KEY `po_id` (`po_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `stock_log`
--
ALTER TABLE `stock_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `customer_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `invoices`
--
ALTER TABLE `invoices`
  MODIFY `invoice_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `product_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `purchase_orders`
--
ALTER TABLE `purchase_orders`
  MODIFY `po_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `purchase_order_items`
--
ALTER TABLE `purchase_order_items`
  MODIFY `item_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `stock_log`
--
ALTER TABLE `stock_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `invoices`
--
ALTER TABLE `invoices`
  ADD CONSTRAINT `invoices_ibfk_1` FOREIGN KEY (`po_id`) REFERENCES `purchase_orders` (`po_id`);

--
-- Constraints for table `purchase_orders`
--
ALTER TABLE `purchase_orders`
  ADD CONSTRAINT `purchase_orders_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`);

--
-- Constraints for table `purchase_order_items`
--
ALTER TABLE `purchase_order_items`
  ADD CONSTRAINT `purchase_order_items_ibfk_1` FOREIGN KEY (`po_id`) REFERENCES `purchase_orders` (`po_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `purchase_order_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`);

--
-- Constraints for table `stock_log`
--
ALTER TABLE `stock_log`
  ADD CONSTRAINT `stock_log_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
