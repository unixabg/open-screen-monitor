CREATE TABLE `tbl_config` (
  `name` varchar(127) NOT NULL DEFAULT '',
  `value` text NOT NULL DEFAULT '',
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `tbl_config` (`name`, `value`) VALUES ('dbSchemaVersion', '14');

CREATE TABLE `tbl_filter_entry` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `url` varchar(255) NOT NULL DEFAULT '',
  `action` varchar(31) NOT NULL DEFAULT '',
  `resourceType` varchar(31) NOT NULL DEFAULT '',
  `username` varchar(63) NOT NULL DEFAULT '',
  `subnet` varchar(18) NOT NULL DEFAULT '',
  `initiator` varchar(1023) NOT NULL DEFAULT '',
  `enabled` int(1) NOT NULL DEFAULT 1,
  `comment` varchar(2047) NOT NULL DEFAULT '',
  `priority` int(7) NOT NULL DEFAULT 50,
  `appName` varchar(31) NOT NULL DEFAULT '',
  `rewrite` varchar(2083) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_filter_entry_group` (
  `appName` varchar(31) NOT NULL DEFAULT '',
  `filterID` varchar(255) NOT NULL DEFAULT '',
  KEY `idx_filterid` (`filterID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


CREATE TABLE `tbl_filter_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL DEFAULT '',
  `username` varchar(63) NOT NULL DEFAULT '',
  `deviceid` varchar(63) NOT NULL DEFAULT '',
  `action` varchar(15) NOT NULL DEFAULT '',
  `type` varchar(63) NOT NULL DEFAULT '',
  `url` varchar(2083) NOT NULL DEFAULT '',
  `date` date NOT NULL DEFAULT current_timestamp(),
  `time` time NOT NULL DEFAULT current_timestamp(),
  `initiator` varchar(1023) NOT NULL DEFAULT '',
  `ruleid` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `filterlogdate` (`date`),
  KEY `idx_date_type_user_time` (`date`,`type`,`username`,`time`),
  KEY `idx_deviceid_date` (`deviceid`,`date`,`username`,`time`),
  KEY `idx_date_username` (`date`,`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



CREATE TABLE `tbl_group_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `groupid` varchar(255) NOT NULL DEFAULT '',
  `name` varchar(127) NOT NULL DEFAULT '',
  `value` text NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_group_name` (`groupid`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



CREATE TABLE `tbl_lab_device` (
  `deviceid` varchar(63) NOT NULL,
  `path` varchar(255) NOT NULL DEFAULT '',
  `annotateduser` varchar(127) NOT NULL DEFAULT '',
  `annotatedlocation` varchar(127) NOT NULL DEFAULT '',
  `annotatedassetid` varchar(127) NOT NULL DEFAULT '',
  `lastSynced` datetime NOT NULL DEFAULT current_timestamp(),
  `serialnumber` varchar(63) NOT NULL DEFAULT '',
  PRIMARY KEY (`deviceid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



CREATE TABLE `tbl_lab_permission` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(63) NOT NULL DEFAULT '',
  `groupid` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


CREATE TABLE `tbl_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `timestamp` datetime NOT NULL DEFAULT current_timestamp(),
  `ip` varchar(45) NOT NULL DEFAULT '',
  `username` varchar(63) NOT NULL DEFAULT '',
  `type` varchar(63) NOT NULL DEFAULT '',
  `targetid` varchar(255) NOT NULL DEFAULT '',
  `data` text NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_username` (`username`),
  KEY `idx_type` (`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



CREATE TABLE `tbl_oneroster` (
  `email` varchar(63) NOT NULL DEFAULT '',
  `role` varchar(10) NOT NULL DEFAULT '',
  `name` varchar(63) NOT NULL DEFAULT '',
  `class` varchar(63) NOT NULL DEFAULT '',
  KEY `idx_class_role` (`class`,`role`),
  KEY `idx_email_role` (`email`,`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE `tbl_announcement` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `audience` varchar(15) NOT NULL DEFAULT 'all',
  `username` varchar(255) NOT NULL DEFAULT '',
  `message` text NOT NULL DEFAULT '',
  `startDate` date DEFAULT NULL,
  `endDate` date DEFAULT NULL,
  `createdBy` varchar(63) NOT NULL DEFAULT '',
  `created` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE `tbl_investigation` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kind` varchar(15) NOT NULL DEFAULT '',
  `username` varchar(255) NOT NULL DEFAULT '',
  `site` varchar(2083) NOT NULL DEFAULT '',
  `starts` datetime NOT NULL DEFAULT current_timestamp(),
  `ends` datetime NOT NULL,
  `note` varchar(255) NOT NULL DEFAULT '',
  `createdBy` varchar(63) NOT NULL DEFAULT '',
  `endedBy` varchar(63) NOT NULL DEFAULT '',
  `created` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ends` (`ends`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tbl_announcement_dismissed` (
  `announcementid` int(11) NOT NULL,
  `username` varchar(63) NOT NULL,
  `dismissed` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`announcementid`,`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
