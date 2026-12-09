-- MySQL dump 10.13  Distrib 8.0.46, for Linux (x86_64)
--
-- Host: localhost    Database: nario
-- ------------------------------------------------------
-- Server version	8.0.46-0ubuntu0.24.04.6

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `admins`
--

DROP TABLE IF EXISTS `admins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admins` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_login` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admins`
--

LOCK TABLES `admins` WRITE;
/*!40000 ALTER TABLE `admins` DISABLE KEYS */;
INSERT INTO `admins` VALUES (1,'nariobro','$2y$10$YM55aNJ/inYyEfKwYQdb3O4fT2BtDlmwyUTYwLzzom6AW0BytW06C','2026-11-19 18:26:55','2026-11-19 18:09:55');
/*!40000 ALTER TABLE `admins` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `items`
--

DROP TABLE IF EXISTS `items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('partner','client','product','game') COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `url` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `logo` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `preview` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `tagline` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `description` text COLLATE utf8mb4_unicode_ci,
  `status` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `category` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `size` enum('sm','wide','tall','lg') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sm',
  `accent` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `embed` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_type` (`type`,`is_active`,`sort_order`)
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `items`
--

LOCK TABLES `items` WRITE;
/*!40000 ALTER TABLE `items` DISABLE KEYS */;
INSERT INTO `items` VALUES (1,'partner','Bisoft Systems LTD','https://bisoftlive.duckdns.org/bisoft','uploads/partner/61874c0ce242c9c54203.jpg','','Distribution partner · Software Development and Data Analysis Company','','','','sm','#4fc3ff',1,1,1,'2026-11-19 18:09:55','2026-11-19 19:00:47'),(2,'partner','Gamil Technologies','https://gamil.com/about-us/','uploads/partner/11aa42d46ddf3d32aaa1.png','','Distribution partner · Demo entry','','','','sm','#ff4fa3',1,2,1,'2026-11-19 18:09:55','2026-11-19 19:02:38'),(3,'partner','Anchor Tides Limited','https://tides.co.ke','uploads/partner/c60df3c50a87bad4b7de.png','','Distribution partner · Holdings Company','','','','sm','#ff9f1c',1,4,1,'2026-11-19 18:09:55','2026-11-19 19:04:17'),(4,'partner','BattleCloud Innovations','https://www.callofduty.com/warzone','uploads/partner/f51421bcfe6e9250da8a.jpg','uploads/partner/previews/683609a37e3ee86aff24.jpg','Distribution partner · Systems Security','','','','sm','#ff4fa3',1,3,1,'2026-11-19 18:09:55','2026-11-19 19:06:16'),(5,'partner','Technodot Solutions','https://www.technodotsolutions.com/','uploads/partner/a2a0c12261658424bbc7.png','','Distribution partner · Tech Company','','','','sm','#c6ff4f',1,5,1,'2026-11-19 18:09:55','2026-11-19 19:07:19'),(6,'partner','Paul Onteri','https://paulonteri.com','uploads/partner/b9fc43dabb544b6e2c7b.png','','Distribution partner · Freelancer','','','','sm','#22e3c9',1,5,1,'2026-11-19 18:09:55','2026-11-19 19:09:11'),(7,'client','Lush Lawn GTA','https://bisoftlive.duckdns.org/lushlawn','uploads/client/052a1e6b1886c5c6570c.png','','Lawn Care Services in Mississauga, GTA, Built For Results','','','','sm','#c6ff4f',1,1,1,'2026-11-19 18:09:55','2026-11-19 19:10:37'),(8,'client','Fine Aromas of Kenya','https://finearomaskenya.com','uploads/client/7f2ad00d0ade198c5e23.png','','organic products','','','','sm','#8c6bff',1,6,1,'2026-11-19 18:09:55','2026-11-19 19:21:26'),(9,'client','Wadeo Ventures','https://bisoftlive.duckdns.org/wad','uploads/client/0ae138c8510b85547818.jpg','','Security Systems Specialists','','','','sm','#ff9f1c',1,4,1,'2026-11-19 18:09:55','2026-11-19 19:17:31'),(10,'client','Pollyfleur','https://bisoftlive.duckdns.org/pollyfleur','uploads/client/a19eadb376d89d31c885.png','','Pollyfleur got all your floral needs','','','','sm','#ff4fa3',1,2,1,'2026-11-19 18:09:55','2026-11-19 19:16:19'),(11,'client','Magnate Flowers','https://www.magnateflowers.com','uploads/client/535b7ab58e2bc8cfe02f.png','','Dynamic Kenyan flower company','','','','sm','#22e3c9',1,5,1,'2026-11-19 18:09:55','2026-11-19 19:19:17'),(12,'client','Vikao Homes','https://bisoftlive.duckdns.org/vikao/','uploads/client/bb09851a342b582922b4.png','','Real Estate & Property Listings','','','','sm','#ff9f1c',1,3,1,'2026-11-19 18:09:55','2026-11-19 19:21:47'),(13,'product','Mfuko POS','https://bisoftlive.duckdns.org/mfuko','uploads/product/123a92333d411823b3fc.png','','Point of sale built for African SMEs: M-Pesa, credit sales, split payments, multi-store stock and AI insights.','','Live','Retail','lg','#c6ff4f',0,0,1,'2026-11-19 18:09:55','2026-11-19 19:23:02'),(14,'product','Flower ERP','https://bisoftlive.duckdns.org/magnate','uploads/product/ca5d1e382a6714a07b0a.png','','System for Managing Flower Ordering, Packaging and Freight','','Live','Enterprise','wide','#22e3c9',0,1,1,'2026-11-19 18:09:55','2026-11-19 19:24:27'),(15,'product','Funeral Planner','https://bisoftlive.duckdns.org/ndanda','uploads/product/969c76aa97fa9399a42a.png','','System to Plan Funerals and Digitizing the entire Process','','R&D','AI & Data','tall','#8c6bff',0,2,1,'2026-11-19 18:09:55','2026-11-19 19:26:42'),(16,'product','POS Lite','https://bisoftlive.duckdns.org/pos','uploads/product/639c65b12852e1b1029c.png','','A Lite POS System','','Live','Fintech','sm','#22e3c9',0,3,1,'2026-11-19 18:09:55','2026-11-19 19:28:51'),(17,'product','Loan Management System','https://bisoftlive.duckdns.org/lms','uploads/product/cad10241d01fac6356db.jpg','','A System to Help Verify Members and Manage Loan Applications, Approval and Processing','','R&D','Finance','sm','#c6ff4f',0,5,1,'2026-11-19 18:09:55','2026-11-19 19:30:23'),(20,'game','Turkana: First Steps','','','','Survival-exploration across ancient Lake Turkana.',NULL,'In development','PC · Steam','sm','#f4c542',1,0,1,'2026-11-19 18:09:55','2026-11-19 18:09:55'),(21,'game','Matatu Rush','','','','Arcade runner through Nairobi traffic. Loud, fast, colourful.',NULL,'Prototype','iOS · Android','sm','#ff4fa3',1,1,1,'2026-11-19 18:09:55','2026-11-19 18:09:55'),(22,'game','Savanna Legends','','','','Card battler built on African myths and heroes.',NULL,'Concept','PC · Mobile','sm','#22e3c9',1,2,1,'2026-11-19 18:09:55','2026-11-19 18:09:55');
/*!40000 ALTER TABLE `items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `messages`
--

DROP TABLE IF EXISTS `messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `messages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `company` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `interest` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `budget` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `messages`
--

LOCK TABLES `messages` WRITE;
/*!40000 ALTER TABLE `messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settings`
--

DROP TABLE IF EXISTS `settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `settings` (
  `skey` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `svalue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`skey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settings`
--

LOCK TABLES `settings` WRITE;
/*!40000 ALTER TABLE `settings` DISABLE KEYS */;
INSERT INTO `settings` VALUES ('email','timcatech@gmail.com'),('facebook','https://www.facebook.com/nario_labs'),('founded','2026'),('github','https://github.com/nario-labs'),('handle','@nario_labs'),('instagram','https://instagram.com/nario_labs'),('linkedin','https://www.linkedin.com/company/nario-labs'),('location','Nairobi, Kenya'),('meta_description','Nario Labs is the mother factory of software: we build engines that partners brand and sell, run an R&D lab, ship SaaS, build custom systems and make African games.'),('phone','+254711235022'),('phone_display','+254 711 235 022'),('site_name','Nario Labs'),('tagline','The origin point of software.'),('tiktok','https://www.tiktok.com/@nario_labs'),('whatsapp','254711235022'),('whatsapp_message','Hi Nario Labs, I would like to talk about a project.'),('x','https://x.com/nario_labs'),('youtube','https://www.youtube.com/@nario_labs');
/*!40000 ALTER TABLE `settings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-09  8:31:29
