CREATE TABLE IF NOT EXISTS `#__lazybird_readaloud` (
  `article_id` int NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'none',
  `hash` varchar(64) NOT NULL DEFAULT '',
  `file` varchar(255) NOT NULL DEFAULT '',
  `duration` int NOT NULL DEFAULT 0,
  `voice_name` varchar(255) NOT NULL DEFAULT '',
  `error` varchar(500) NOT NULL DEFAULT '',
  `updated` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`article_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
