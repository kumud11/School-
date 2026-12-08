-- ============================================
-- Software License / Activation Settings
-- ============================================
CREATE TABLE IF NOT EXISTS software_license (
    id INT AUTO_INCREMENT PRIMARY KEY,
    license_key VARCHAR(64) DEFAULT 'KK-GURU-STANDARD',
    is_active TINYINT(1) DEFAULT 1,
    activated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME DEFAULT NULL,
    activated_by INT DEFAULT NULL,
    plan ENUM('trial','3_month','6_month','1_year','lifetime') DEFAULT 'trial',
    auto_renew TINYINT(1) DEFAULT 0,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (activated_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_license_active (is_active, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed default active license
INSERT IGNORE INTO software_license (id, license_key, is_active, activated_at, expires_at, plan, activated_by)
VALUES (1, 'KK-GURU-STANDARD', 1, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY), 'trial', 1);
