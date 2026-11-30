-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 28, 2026 at 05:43 PM
-- Server version: 8.0.27
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `thunderbolt_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `consignments`
--

CREATE TABLE `consignments` (
  `id` int NOT NULL,
  `tracking_number` varchar(50) NOT NULL,
  `sender_name` varchar(100) NOT NULL,
  `receiver_name` varchar(100) NOT NULL,
  `origin` varchar(100) DEFAULT NULL,
  `destination` varchar(100) DEFAULT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'Pending',
  `weight` varchar(20) DEFAULT NULL,
  `estimated_delivery` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `consignments`
--

INSERT INTO `consignments` (`id`, `tracking_number`, `sender_name`, `receiver_name`, `origin`, `destination`, `status`, `weight`, `estimated_delivery`, `created_at`) VALUES
(1, 'TB-2026-0001', 'Nike Flexy', 'jane', 'limbe', 'douala', 'In Transit', '12kg', '2026-11-29', '2026-11-28 11:13:17'),
(2, 'TB-2026-0002', 'Nike Flexy', 'mike', 'limbe', 'douala', 'Pending', '68kg', '2026-11-29', '2026-11-28 12:48:00'),
(3, 'TB-2026-0003', 'Nike Flexy', 'mike', 'limbe', 'douala', 'Pending', '12kg', '2026-11-29', '2026-11-28 13:50:38');

-- --------------------------------------------------------

--
-- Table structure for table `consignment_updates`
--

CREATE TABLE `consignment_updates` (
  `id` int NOT NULL,
  `tracking_number` varchar(50) NOT NULL,
  `status_text` varchar(255) NOT NULL,
  `location` varchar(100) DEFAULT NULL,
  `update_time` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `consignment_updates`
--

INSERT INTO `consignment_updates` (`id`, `tracking_number`, `status_text`, `location`, `update_time`) VALUES
(1, 'TB-2026-0001', 'Shipment confirmed', 'limbe', '2026-11-28 11:13:18'),
(2, 'TB-2026-0002', 'Shipment confirmed', 'limbe', '2026-11-28 12:48:00'),
(3, 'TB-2026-0001', 'we are reviviewing the product', 'doula', '2026-11-28 13:46:33'),
(4, 'TB-2026-0003', 'Shipment confirmed', 'limbe', '2026-11-28 13:50:38');

-- --------------------------------------------------------

--
-- Table structure for table `quotes`
--

CREATE TABLE `quotes` (
  `id` int NOT NULL,
  `quote_ref` varchar(30) NOT NULL,
  `customer_name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `freight_type` varchar(50) DEFAULT NULL,
  `origin_city` varchar(100) DEFAULT NULL,
  `destination_city` varchar(100) DEFAULT NULL,
  `incoterm` varchar(10) DEFAULT NULL,
  `height` varchar(30) DEFAULT NULL,
  `weight` varchar(30) DEFAULT NULL,
  `options` varchar(255) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'New',
  `quoted_price` varchar(50) DEFAULT NULL,
  `admin_note` text,
  `consignment_tracking` varchar(50) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `quotes`
--

INSERT INTO `quotes` (`id`, `quote_ref`, `customer_name`, `email`, `phone`, `freight_type`, `origin_city`, `destination_city`, `incoterm`, `height`, `weight`, `options`, `status`, `quoted_price`, `admin_note`, `consignment_tracking`, `created_at`) VALUES
(1, 'QT-2026-1819', 'Nike Flexy', 'nikeflexy@gmail.com', '67545332', 'Road Type', 'limbe', 'douala', 'Cip', '1.2m', '12kg', 'Fragile, Insurance, Packaging', 'Accepted', '200USD', 'price valide for 2hrs', 'TB-2026-0001', '2026-11-27 08:44:39'),
(2, 'QT-2026-4929', 'Nike Flexy', 'nikeflexy@gmail.com', '67545332', '', 'limbe', 'douala', 'EXW', '1.2m', '68kg', 'Fragile, Insurance, Packaging', 'Accepted', '222USD', 'price valide for 2hrs', 'TB-2026-0002', '2026-11-28 10:40:07'),
(3, 'QT-2026-3692', 'Nike Flexy', 'nikeflexy@gmail.com', '675453322', 'Road Type', 'limbe', 'douala', 'EXW', '1.2m', '12kg', 'Fragile, Insurance, Packaging', 'Accepted', '100USD', 'price valid for a day', 'TB-2026-0003', '2026-11-28 12:45:13');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `consignments`
--
ALTER TABLE `consignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `tracking_number` (`tracking_number`);

--
-- Indexes for table `consignment_updates`
--
ALTER TABLE `consignment_updates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `tracking_number` (`tracking_number`);

--
-- Indexes for table `quotes`
--
ALTER TABLE `quotes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `quote_ref` (`quote_ref`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `consignments`
--
ALTER TABLE `consignments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `consignment_updates`
--
ALTER TABLE `consignment_updates`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `quotes`
--
ALTER TABLE `quotes`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `consignment_updates`
--
ALTER TABLE `consignment_updates`
  ADD CONSTRAINT `consignment_updates_ibfk_1` FOREIGN KEY (`tracking_number`) REFERENCES `consignments` (`tracking_number`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
