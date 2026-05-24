-- ==========================================
-- KRALSOFT DIJITAL KATALOG VE SIPARIS SISTEMI
-- VERITABANI KURULUM SQL BETIGI
-- ==========================================

-- 1. KATEGORILER TABLOSU
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(255) NOT NULL,
  `sort_order` INT DEFAULT 0,
  `active` TINYINT(1) DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. URUNLER TABLOSU
CREATE TABLE IF NOT EXISTS `products` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `code` VARCHAR(100) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `price` DECIMAL(10,2) NOT NULL,
  `old_price` DECIMAL(10,2) DEFAULT NULL,
  `category_id` INT NOT NULL,
  `unit` VARCHAR(50) DEFAULT 'adet',
  `badge` VARCHAR(50) DEFAULT NULL,
  `colors` TEXT DEFAULT NULL, -- JSON renk listesi (örn: ["Siyah", "Kırmızı"])
  `stock` INT DEFAULT 0,
  `active` TINYINT(1) DEFAULT 1,
  `sort_order` INT DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_cat` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. URUN GORSELLERI TABLOSU
CREATE TABLE IF NOT EXISTS `product_images` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT NOT NULL,
  `filename` VARCHAR(255) NOT NULL,
  `is_primary` TINYINT(1) DEFAULT 0,
  `sort_order` INT DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_prod` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. BANNER / SLIDER TABLOSU
CREATE TABLE IF NOT EXISTS `banners` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `filename` VARCHAR(255) DEFAULT NULL,
  `active` TINYINT(1) DEFAULT 1,
  `sort_order` INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. AYARLAR TABLOSU
CREATE TABLE IF NOT EXISTS `settings` (
  `key_name` VARCHAR(100) PRIMARY KEY,
  `value` TEXT DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. SIPARISLER TABLOSU
CREATE TABLE IF NOT EXISTS `orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `customer_name` VARCHAR(255) NOT NULL,
  `customer_phone` VARCHAR(50) NOT NULL,
  `customer_address` TEXT NOT NULL,
  `customer_note` TEXT DEFAULT NULL,
  `total_price` DECIMAL(10,2) NOT NULL,
  `payment_method` VARCHAR(50) DEFAULT 'havale',
  `status` VARCHAR(50) DEFAULT 'pending', -- pending (beklemede), approved (onaylandı), shipped (kargolandı), cancelled (iptal)
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. SIPARIS KALEMLERI TABLOSU
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `product_name` VARCHAR(255) NOT NULL,
  `product_code` VARCHAR(100) DEFAULT NULL,
  `price` DECIMAL(10,2) NOT NULL,
  `qty` INT NOT NULL,
  KEY `idx_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==========================================
-- BAZI VARSAYILAN KURAL VE VERILERIN EKLENMESI
-- ==========================================

-- Banners tablosunu 4 boş slayt ile önceden dolduralım
INSERT IGNORE INTO `banners` (`id`, `filename`, `active`, `sort_order`) VALUES
(1, NULL, 1, 1),
(2, NULL, 1, 2),
(3, NULL, 1, 3),
(4, NULL, 1, 4);

-- Varsayılan sistem ve tema ayarlarını ekleyelim
INSERT INTO `settings` (`key_name`, `value`) VALUES
('brand_name', 'Kralsoft'),
('brand_sub', 'kralsoft.com'),
('phone', '0542 646 12 65'),
('whatsapp', '905426461265'),
('email', 'info@kralsoft.com'),
('address', 'Kralsoft Yazılım ve Bilişim Hizmetleri'),
('instagram', 'https://instagram.com/kralsoft'),
('facebook', 'https://facebook.com/kralsoft'),
('about', 'Kralsoft Dijital Katalog & Sipariş yönetim sistemi ile işletmenizin tüm ürünlerini modern bir arayüzle sergileyebilir, sepet üzerinden doğrudan WhatsApp siparişleri alabilir ve web sitenizi tamamen admin panelinden özelleştirebilirsiniz.'),
('logo', NULL),
('iban', 'TR50 0020 5000 0906 9134 0000 01'),
('iban_name', 'Kralsoft Yazılım'),
-- TEMA AYARLARI (Varsayılan Açık Tema - Universal Minimalist)
('theme_mode', 'light'),
('theme_primary_color', '#E8580A'),
('theme_secondary_color', '#C44A08'),
('theme_bg_color', '#F9F6F0'),
('theme_card_bg_color', '#ffffff'),
('theme_text_color', '#1C1917'),
('theme_font', 'DM Sans'),
-- SEO & ENTEGRASYON AYARLARI
('seo_title', 'Kralsoft Dijital Katalog — Modern Ürün Sergileme'),
('seo_description', 'İşletmenizin ürün kataloğunu Kralsoft güvencesiyle dijitalleştirin. Kredi kartı veya havale ile WhatsApp siparişleri almaya başlayın.'),
('seo_keywords', 'dijital katalog, qr menü, online katalog, whatsapp sipariş, e-ticaret, kralsoft'),
('google_analytics', ''),
('google_search_console', ''),
('google_tag_manager', ''),
('admin_user', 'kralsoft2025'),
('admin_pass_hash', 'cae4ee435a07e2ff946072863af30368ccbde6d7ab00fd3bdace8de377987f93');
