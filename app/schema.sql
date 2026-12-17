CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(32) NOT NULL UNIQUE,
  name VARCHAR(80) NOT NULL,
  role ENUM('terapis','supervisor','admin') NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS therapists (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  code VARCHAR(10) NOT NULL DEFAULT '',
  phone VARCHAR(20) NULL,
  joined_on DATE NULL,
  annual_leave_quota TINYINT UNSIGNED NOT NULL DEFAULT 12,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS shifts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(40) NOT NULL UNIQUE,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS schedules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  therapist_id INT UNSIGNED NOT NULL,
  work_date DATE NOT NULL,
  shift_id INT UNSIGNED NULL,               -- NULL = libur
  UNIQUE KEY uq_sched (therapist_id, work_date),
  FOREIGN KEY (therapist_id) REFERENCES therapists(id),
  FOREIGN KEY (shift_id) REFERENCES shifts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS attendance (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  therapist_id INT UNSIGNED NOT NULL,
  work_date DATE NOT NULL,
  shift_id INT UNSIGNED NULL,
  check_in DATETIME NULL,
  check_out DATETIME NULL,
  status ENUM('belum','hadir','terlambat','cuti','sakit','unpaid') NOT NULL DEFAULT 'belum',
  late_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  corrected_by INT UNSIGNED NULL,
  correction_reason VARCHAR(255) NULL,
  UNIQUE KEY uq_att (therapist_id, work_date),
  FOREIGN KEY (therapist_id) REFERENCES therapists(id),
  FOREIGN KEY (shift_id) REFERENCES shifts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS leave_types (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(40) NOT NULL UNIQUE,
  advance_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  deducts_quota TINYINT(1) NOT NULL DEFAULT 0,
  requires_doc TINYINT(1) NOT NULL DEFAULT 0,
  yearly_quota SMALLINT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS leave_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  therapist_id INT UNSIGNED NOT NULL,
  leave_type_id INT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  reason VARCHAR(255) NULL,
  doc_path VARCHAR(255) NULL,
  status ENUM('menunggu','disetujui','ditolak','dibatalkan') NOT NULL DEFAULT 'menunggu',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (therapist_id) REFERENCES therapists(id),
  FOREIGN KEY (leave_type_id) REFERENCES leave_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS shift_swaps (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  requester_id INT UNSIGNED NOT NULL,
  target_id INT UNSIGNED NOT NULL,
  requester_date DATE NOT NULL,
  target_date DATE NOT NULL,
  reason VARCHAR(255) NULL,
  requester_shift_id INT UNSIGNED NULL,
  target_shift_id INT UNSIGNED NULL,
  status ENUM('menunggu_terapis','menunggu_supervisor','disetujui','ditolak','dibatalkan') NOT NULL DEFAULT 'menunggu_terapis',
  target_decided_at DATETIME NULL,
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (requester_id) REFERENCES therapists(id),
  FOREIGN KEY (target_id) REFERENCES therapists(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS absence_explanations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  attendance_id INT UNSIGNED NOT NULL,
  reason VARCHAR(255) NULL,
  doc_path VARCHAR(255) NULL,
  deadline_at DATETIME NOT NULL,
  kind ENUM('sakit','lainnya') NOT NULL DEFAULT 'lainnya',
  status ENUM('menunggu','diterima','ditolak','kedaluwarsa') NOT NULL DEFAULT 'menunggu',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  result_status ENUM('sakit','cuti','unpaid') NULL,
  decision_note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_exp (attendance_id),
  FOREIGN KEY (attendance_id) REFERENCES attendance(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  phone VARCHAR(20) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS treatments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  duration_min SMALLINT UNSIGNED NOT NULL,
  price INT UNSIGNED NOT NULL,              -- rupiah, bilangan bulat
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NULL,
  customer_name VARCHAR(80) NULL,           -- walk-in tanpa nama
  therapist_id INT UNSIGNED NOT NULL,
  treatment_id INT UNSIGNED NOT NULL,
  start_at DATETIME NOT NULL,
  end_at DATETIME NOT NULL,
  type ENUM('booking','walkin') NOT NULL DEFAULT 'booking',
  status ENUM('terjadwal','berjalan','selesai','batal') NOT NULL DEFAULT 'terjadwal',
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_book_th (therapist_id, start_at),
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (therapist_id) REFERENCES therapists(id),
  FOREIGN KEY (treatment_id) REFERENCES treatments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS commission_periods (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  period_ym CHAR(7) NOT NULL UNIQUE,        -- contoh 2026-12
  status ENUM('terbuka','final') NOT NULL DEFAULT 'terbuka',
  corrections_lock_on DATE NULL,            -- gajian dikurangi 5 hari
  finalized_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS transactions (   -- satu baris = layanan tercatat + komisinya (cetak transaksi)
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NULL,
  therapist_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NULL,
  treatment_id INT UNSIGNED NOT NULL,
  price INT UNSIGNED NOT NULL,
  commission_pct DECIMAL(5,2) NOT NULL,     -- disalin saat dicetak
  commission_amount INT UNSIGNED NOT NULL,
  printed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  printed_by INT UNSIGNED NULL,
  period_id INT UNSIGNED NULL,
  voided TINYINT(1) NOT NULL DEFAULT 0,
  KEY idx_tx_th (therapist_id, printed_at),
  FOREIGN KEY (therapist_id) REFERENCES therapists(id),
  FOREIGN KEY (treatment_id) REFERENCES treatments(id),
  FOREIGN KEY (period_id) REFERENCES commission_periods(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS commission_adjustments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  period_id INT UNSIGNED NOT NULL,
  therapist_id INT UNSIGNED NOT NULL,
  kind ENUM('bonus','potongan') NOT NULL,
  amount INT UNSIGNED NOT NULL,
  note VARCHAR(255) NULL,
  FOREIGN KEY (period_id) REFERENCES commission_periods(id),
  FOREIGN KEY (therapist_id) REFERENCES therapists(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(40) PRIMARY KEY,
  v VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS audit_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(40) NOT NULL,
  entity VARCHAR(40) NOT NULL,
  entity_id INT UNSIGNED NULL,
  detail TEXT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  username VARCHAR(64) NOT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_la (ip, username, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
