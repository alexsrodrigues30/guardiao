CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  pass_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','parent') NOT NULL DEFAULT 'parent',
  active TINYINT(1) NOT NULL DEFAULT 1,
  max_devices INT NOT NULL DEFAULT 5,
  email_alerts TINYINT(1) NOT NULL DEFAULT 1,
  weekly_report TINYINT(1) NOT NULL DEFAULT 1,
  plan VARCHAR(20) NOT NULL DEFAULT 'free',
  sub_status VARCHAR(20) NOT NULL DEFAULT 'none',
  sub_until DATE NULL,
  asaas_customer_id VARCHAR(40) NULL,
  asaas_sub_id VARCHAR(40) NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rate_limits (
  k VARCHAR(190) NOT NULL PRIMARY KEY,
  hits INT NOT NULL DEFAULT 0,
  reset_at INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_resets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY idx_pr_user (user_id),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS billing_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  event VARCHAR(40) NOT NULL,
  payment_id VARCHAR(40) NULL,
  value DECIMAL(10,2) NULL,
  raw TEXT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_bill_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS devices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  device_type VARCHAR(10) NOT NULL DEFAULT 'phone',
  pair_code VARCHAR(10) NULL,
  token VARCHAR(64) NULL UNIQUE,
  model VARCHAR(120) NULL,
  android_version VARCHAR(20) NULL,
  app_version VARCHAR(20) NULL,
  is_device_owner TINYINT(1) NOT NULL DEFAULT 0,
  battery TINYINT NULL,
  pin_salt VARCHAR(32) NOT NULL,
  pin_hash VARCHAR(64) NOT NULL,
  locked TINYINT(1) NOT NULL DEFAULT 0,
  install_until INT NOT NULL DEFAULT 0,
  policy_version INT NOT NULL DEFAULT 1,
  daily_limit_min INT NOT NULL DEFAULT 0,
  filter_on TINYINT(1) NOT NULL DEFAULT 0,
  safe_search TINYINT(1) NOT NULL DEFAULT 0,
  net_blocked TINYINT(1) NOT NULL DEFAULT 0,
  safe_dns VARCHAR(190) NULL,
  location_interval INT NOT NULL DEFAULT 15,
  lat DOUBLE NULL,
  lng DOUBLE NULL,
  loc_acc INT NULL,
  loc_at DATETIME NULL,
  last_seen DATETIME NULL,
  current_app VARCHAR(190) NULL,
  created_at DATETIME NOT NULL,
  KEY idx_dev_user (user_id),
  CONSTRAINT fk_dev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS device_apps (
  device_id INT NOT NULL,
  package VARCHAR(190) NOT NULL,
  label VARCHAR(190) NOT NULL,
  allowed TINYINT(1) NOT NULL DEFAULT 0,
  daily_limit_min INT NOT NULL DEFAULT 0,
  installed TINYINT(1) NOT NULL DEFAULT 1,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  category INT NOT NULL DEFAULT -1,
  first_seen DATETIME NOT NULL,
  PRIMARY KEY (device_id, package),
  CONSTRAINT fk_apps_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS usage_daily (
  device_id INT NOT NULL,
  day DATE NOT NULL,
  package VARCHAR(190) NOT NULL,
  seconds INT NOT NULL DEFAULT 0,
  PRIMARY KEY (device_id, day, package),
  CONSTRAINT fk_usage_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS media_log (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  package VARCHAR(190) NOT NULL,
  title VARCHAR(400) NOT NULL,
  channel VARCHAR(200) NULL,
  seen_at DATETIME NOT NULL,
  seconds INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_media (device_id, package, title(150), seen_at),
  KEY idx_media_dev (device_id, seen_at),
  CONSTRAINT fk_media_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS app_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  local_id VARCHAR(40) NOT NULL,
  type ENUM('unlock','install','time') NOT NULL,
  package VARCHAR(190) NULL,
  label VARCHAR(190) NOT NULL,
  note VARCHAR(300) NULL,
  status ENUM('pending','approved','denied') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL,
  resolved_at DATETIME NULL,
  UNIQUE KEY uq_req (device_id, local_id),
  CONSTRAINT fk_req_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS extra_time (
  device_id INT NOT NULL,
  day DATE NOT NULL,
  package VARCHAR(190) NOT NULL,
  minutes INT NOT NULL DEFAULT 0,
  PRIMARY KEY (device_id, day, package),
  CONSTRAINT fk_extra_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS locations (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  lat DOUBLE NOT NULL,
  lng DOUBLE NOT NULL,
  acc INT NULL,
  recorded_at DATETIME NOT NULL,
  UNIQUE KEY uq_loc (device_id, recorded_at),
  CONSTRAINT fk_loc_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS apks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  label VARCHAR(190) NOT NULL,
  package VARCHAR(190) NULL,
  version_name VARCHAR(60) NULL,
  version_code INT NULL,
  filename VARCHAR(80) NOT NULL,
  size BIGINT NOT NULL,
  sha256 CHAR(64) NOT NULL,
  auto_allow TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  KEY idx_apk_user (user_id),
  CONSTRAINT fk_apk_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS blocked_domains (
  id INT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  domain VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_dom (device_id, domain),
  CONSTRAINT fk_dom_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS schedules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  label VARCHAR(100) NOT NULL,
  days VARCHAR(7) NOT NULL DEFAULT '1234567',
  start_min INT NOT NULL,
  end_min INT NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  KEY idx_sched_dev (device_id),
  CONSTRAINT fk_sched_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS commands (
  id INT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  type VARCHAR(20) NOT NULL,
  payload TEXT NULL,
  status ENUM('pending','sent','done','failed') NOT NULL DEFAULT 'pending',
  result VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  done_at DATETIME NULL,
  KEY idx_cmd_dev (device_id, status),
  CONSTRAINT fk_cmd_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS geofences (
  id INT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  label VARCHAR(100) NOT NULL,
  lat DOUBLE NULL,
  lng DOUBLE NULL,
  radius_m INT NOT NULL DEFAULT 150,
  ssid VARCHAR(64) NULL,
  notify_enter TINYINT(1) NOT NULL DEFAULT 1,
  notify_exit TINYINT(1) NOT NULL DEFAULT 1,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  KEY idx_geo_dev (device_id),
  CONSTRAINT fk_geo_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS alerts (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  local_id VARCHAR(40) NOT NULL,
  type ENUM('enter','exit','sos','battery_low','tamper','offline') NOT NULL,
  geofence_id INT NULL,
  label VARCHAR(100) NULL,
  lat DOUBLE NULL,
  lng DOUBLE NULL,
  seen TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_alert (device_id, local_id),
  KEY idx_alert_dev (device_id, seen),
  CONSTRAINT fk_alert_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS device_wifi (
  device_id INT NOT NULL,
  ssid VARCHAR(64) NOT NULL,
  last_seen DATETIME NOT NULL,
  PRIMARY KEY (device_id, ssid),
  CONSTRAINT fk_wifi_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS contacts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  device_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  whatsapp TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY idx_contact_dev (device_id),
  CONSTRAINT fk_contact_dev FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
