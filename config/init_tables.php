<?php
require_once 'database.php';

function initAllTables() {
    $conn = getDBConnection();
    
    // Disable foreign key checks temporarily
    $conn->query("SET FOREIGN_KEY_CHECKS=0");
    
    // Appointments table (without foreign keys first, add them later)
    // NOTE: This table has been extended over time with additional columns for
    // queue management, priority, duration, and patient contact details.
    $sql = "CREATE TABLE IF NOT EXISTS appointments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT NOT NULL,
        doctor_id INT NOT NULL,
        appointment_date DATE NOT NULL,
        appointment_time TIME NOT NULL,
        status VARCHAR(50) DEFAULT 'Scheduled',
        notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    $conn->query($sql);
    
    // Best-effort migrations for extended appointment fields so older
    // installations are upgraded automatically without data loss.
    $appointmentMigrationColumns = [
        // Snapshot of patient details at the time of booking
        'patient_ic' => "ALTER TABLE appointments ADD COLUMN patient_ic VARCHAR(50) DEFAULT NULL AFTER patient_id",
        'patient_phone' => "ALTER TABLE appointments ADD COLUMN patient_phone VARCHAR(20) DEFAULT NULL AFTER patient_ic",
        'patient_email' => "ALTER TABLE appointments ADD COLUMN patient_email VARCHAR(255) DEFAULT NULL AFTER patient_phone",

        // Department & scheduling details
        'department' => "ALTER TABLE appointments ADD COLUMN department VARCHAR(255) DEFAULT NULL AFTER doctor_id",
        'duration_minutes' => "ALTER TABLE appointments ADD COLUMN duration_minutes INT NOT NULL DEFAULT 15 AFTER appointment_time",
        'reason' => "ALTER TABLE appointments ADD COLUMN reason TEXT DEFAULT NULL AFTER duration_minutes",

        // Smart queue + priority
        'queue_number' => "ALTER TABLE appointments ADD COLUMN queue_number INT DEFAULT NULL AFTER reason",
        'priority' => "ALTER TABLE appointments ADD COLUMN priority VARCHAR(20) NOT NULL DEFAULT 'Normal' AFTER queue_number",
        'queue_status' => "ALTER TABLE appointments ADD COLUMN queue_status VARCHAR(50) DEFAULT 'Waiting' AFTER priority",

        // Live waiting-time estimation
        'estimated_start_time' => "ALTER TABLE appointments ADD COLUMN estimated_start_time DATETIME DEFAULT NULL AFTER queue_status",
        'estimated_wait_minutes' => "ALTER TABLE appointments ADD COLUMN estimated_wait_minutes INT NOT NULL DEFAULT 0 AFTER estimated_start_time",

        // Emergency override tracking
        'emergency_flag' => "ALTER TABLE appointments ADD COLUMN emergency_flag TINYINT(1) NOT NULL DEFAULT 0 AFTER estimated_wait_minutes",
        'override_reason' => "ALTER TABLE appointments ADD COLUMN override_reason TEXT DEFAULT NULL AFTER emergency_flag"
    ];

    foreach ($appointmentMigrationColumns as $col => $alterSql) {
        try {
            $exists = $conn->query("SHOW COLUMNS FROM appointments LIKE '{$col}'");
            if ($exists && $exists->num_rows == 0) {
                $conn->query($alterSql);
            }
        } catch (Exception $e) {
            // Ignore migration errors (column might already exist with different definition)
        }
    }
    
    // Doctors table (shared between Admin + Public)
    // Includes required columns + legacy columns for backward compatibility.
    $sql = "CREATE TABLE IF NOT EXISTS doctors (
        id INT AUTO_INCREMENT PRIMARY KEY,
        doctor_name VARCHAR(255) NULL,
        name VARCHAR(255) NOT NULL,
        gender VARCHAR(10) DEFAULT NULL,
        qualification VARCHAR(255) DEFAULT NULL,
        specialty VARCHAR(255) DEFAULT NULL,
        specialization VARCHAR(255) NOT NULL,
        designation VARCHAR(255) DEFAULT NULL,
        phone VARCHAR(20) DEFAULT NULL,
        email VARCHAR(255) NOT NULL UNIQUE,
        day_off VARCHAR(20) DEFAULT NULL,
        status VARCHAR(50) DEFAULT 'Active',
        availability VARCHAR(50) DEFAULT 'Available',
        is_expert TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    $conn->query($sql);

    // Ensure required columns exist even if table was created previously with older schema
    $requiredCols = [
        'doctor_name' => "ALTER TABLE doctors ADD COLUMN doctor_name VARCHAR(255) NULL AFTER id",
        'gender' => "ALTER TABLE doctors ADD COLUMN gender VARCHAR(10) DEFAULT NULL",
        'qualification' => "ALTER TABLE doctors ADD COLUMN qualification VARCHAR(255) DEFAULT NULL",
        'specialty' => "ALTER TABLE doctors ADD COLUMN specialty VARCHAR(255) DEFAULT NULL",
        'designation' => "ALTER TABLE doctors ADD COLUMN designation VARCHAR(255) DEFAULT NULL",
        'day_off' => "ALTER TABLE doctors ADD COLUMN day_off VARCHAR(20) DEFAULT NULL",
        'status' => "ALTER TABLE doctors ADD COLUMN status VARCHAR(50) DEFAULT 'Active'",
        'is_expert' => "ALTER TABLE doctors ADD COLUMN is_expert TINYINT(1) NOT NULL DEFAULT 0"
    ];

    foreach ($requiredCols as $col => $alterSql) {
        $columns = $conn->query("SHOW COLUMNS FROM doctors LIKE '{$col}'");
        if ($columns && $columns->num_rows == 0) {
            $conn->query($alterSql);
        }
    }

    // Migrate legacy data into required columns (best-effort)
    $conn->query("UPDATE doctors SET doctor_name = name WHERE (doctor_name IS NULL OR doctor_name = '') AND name IS NOT NULL AND name != ''");
    $conn->query("UPDATE doctors SET specialty = specialization WHERE (specialty IS NULL OR specialty = '') AND specialization IS NOT NULL AND specialization != ''");
    $conn->query("UPDATE doctors SET status = CASE WHEN availability = 'Available' THEN 'Active' ELSE 'Inactive' END WHERE (status IS NULL OR status = '')");
    
    // Chat Settings table
    $sql = "CREATE TABLE IF NOT EXISTS chat_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL DEFAULT 'MedHospital Chat',
        welcome_message TEXT NOT NULL DEFAULT 'Hi! How can I help you today?',
        fallback_message TEXT NOT NULL DEFAULT 'Sorry, I''m not sure. Please contact us.',
        business_hours_message TEXT DEFAULT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )";
    $conn->query($sql);
    
    // Insert default chat settings if table is empty
    $result = $conn->query("SELECT COUNT(*) as count FROM chat_settings");
    $row = $result->fetch_assoc();
    if ($row['count'] == 0) {
        $conn->query("INSERT INTO chat_settings (title, welcome_message, fallback_message) VALUES ('MedHospital Chat', 'Hi! How can I help you today?', 'Sorry, I''m not sure. Please contact us.')");
    }
    
    // Chat FAQ table
    $sql = "CREATE TABLE IF NOT EXISTS chat_faq (
        id INT AUTO_INCREMENT PRIMARY KEY,
        keyword VARCHAR(255) NOT NULL,
        answer TEXT NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_keyword (keyword)
    )";
    $conn->query($sql);
    
    // Insert default FAQs if table is empty
    $result = $conn->query("SELECT COUNT(*) as count FROM chat_faq");
    $row = $result->fetch_assoc();
    if ($row['count'] == 0) {
        $defaultFAQs = [
            ['appointment', 'To book an appointment, please call us at +60 1158504910 during business hours (8:00 AM - 8:00 PM) or visit our online portal.', 1],
            ['appointments', 'To book an appointment, please call us at +60 1158504910 during business hours (8:00 AM - 8:00 PM) or visit our online portal.', 1],
            ['doctor', 'You can view our expert doctors on the "Our Expert Doctors" section of our website. All our doctors are highly qualified and experienced.', 1],
            ['doctors', 'You can view our expert doctors on the "Our Expert Doctors" section of our website. All our doctors are highly qualified and experienced.', 1],
            ['pharmacy', 'Our pharmacy is open during business hours. You can get your prescriptions filled at our in-house pharmacy.', 1],
            ['emergency', 'For emergencies, please call us immediately or visit our emergency department which is available 24/7.', 1],
            ['contact', 'You can contact us at +60 1158504910 or email us at danieljka16@gmail.com. Our business hours are 8:00 AM - 8:00 PM.', 1],
            ['hours', 'Our business hours are 8:00 AM - 8:00 PM. Emergency services are available 24/7.', 1]
        ];
        $stmt = $conn->prepare("INSERT INTO chat_faq (keyword, answer, is_active) VALUES (?, ?, ?)");
        foreach ($defaultFAQs as $faq) {
            $stmt->bind_param("ssi", $faq[0], $faq[1], $faq[2]);
            $stmt->execute();
        }
        $stmt->close();
    }
    
    // Staff table
    $sql = "CREATE TABLE IF NOT EXISTS staff (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        role VARCHAR(255) NOT NULL,
        department VARCHAR(100) NOT NULL DEFAULT 'General',
        email VARCHAR(255) NOT NULL UNIQUE,
        phone VARCHAR(50) NOT NULL,
        gender VARCHAR(20) DEFAULT NULL,
        ic_number VARCHAR(50) NOT NULL,
        address TEXT DEFAULT NULL,
        working_shift VARCHAR(50) DEFAULT NULL,
        join_date DATE DEFAULT NULL,
        status VARCHAR(50) DEFAULT 'Active',
        notes TEXT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )";
    $conn->query($sql);
    
    // Add new columns if table already exists (migration)
    $migrationColumns = [
        'department' => "ALTER TABLE staff ADD COLUMN department VARCHAR(100) NOT NULL DEFAULT 'General' AFTER role",
        'gender' => "ALTER TABLE staff ADD COLUMN gender VARCHAR(20) DEFAULT NULL AFTER phone",
        'ic_number' => "ALTER TABLE staff ADD COLUMN ic_number VARCHAR(50) NOT NULL DEFAULT '' AFTER gender",
        'address' => "ALTER TABLE staff ADD COLUMN address TEXT DEFAULT NULL AFTER ic_number",
        'working_shift' => "ALTER TABLE staff ADD COLUMN working_shift VARCHAR(50) DEFAULT NULL AFTER address",
        'join_date' => "ALTER TABLE staff ADD COLUMN join_date DATE DEFAULT NULL AFTER working_shift",
        'notes' => "ALTER TABLE staff ADD COLUMN notes TEXT DEFAULT NULL AFTER status",
        'updated_at' => "ALTER TABLE staff ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at"
    ];
    
    foreach ($migrationColumns as $colName => $sql) {
        $checkCol = $conn->query("SHOW COLUMNS FROM staff LIKE '$colName'");
        if ($checkCol->num_rows == 0) {
            try {
                $conn->query($sql);
            } catch (Exception $e) {
                // Column might already exist or have different definition, skip
            }
        }
    }
    
    // Pharmacy table
    $sql = "CREATE TABLE IF NOT EXISTS pharmacy (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_name VARCHAR(255) NOT NULL,
        category VARCHAR(255) NOT NULL,
        quantity INT NOT NULL DEFAULT 0,
        unit_price DECIMAL(10, 2) NOT NULL,
        expiry_date DATE,
        status VARCHAR(50) DEFAULT 'In Stock',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    $conn->query($sql);

    // Medicines table (preferred pharmacy data model)
    $sql = "CREATE TABLE IF NOT EXISTS medicines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        medicine_name VARCHAR(255) NOT NULL,
        category VARCHAR(255) DEFAULT NULL,
        dosage_form VARCHAR(100) DEFAULT NULL,
        strength VARCHAR(100) DEFAULT NULL,
        stock_qty INT NOT NULL DEFAULT 0,
        reorder_level INT NOT NULL DEFAULT 10,
        expiry_date DATE DEFAULT NULL,
        batch_no VARCHAR(100) DEFAULT NULL,
        supplier VARCHAR(255) DEFAULT NULL,
        status VARCHAR(50) DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    $conn->query($sql);

    // Dispense logs table
    $sql = "CREATE TABLE IF NOT EXISTS dispense_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT DEFAULT NULL,
        patient_name VARCHAR(255) DEFAULT NULL,
        medicine_id INT NOT NULL,
        qty INT NOT NULL,
        notes TEXT DEFAULT NULL,
        dispensed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        created_by INT DEFAULT NULL,
        created_by_email VARCHAR(255) DEFAULT NULL
    )";
    $conn->query($sql);

    // Best-effort migration: if medicines empty but pharmacy has items, seed medicines from pharmacy
    try {
        $medCount = $conn->query("SELECT COUNT(*) as count FROM medicines")->fetch_assoc()['count'] ?? 0;
        $phCount = $conn->query("SELECT COUNT(*) as count FROM pharmacy")->fetch_assoc()['count'] ?? 0;
        if (intval($medCount) === 0 && intval($phCount) > 0) {
            $res = $conn->query("SELECT product_name, category, quantity, expiry_date, status, created_at FROM pharmacy ORDER BY id");
            $stmt = $conn->prepare("INSERT INTO medicines (medicine_name, category, stock_qty, reorder_level, expiry_date, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $defaultReorder = 10;
            while ($row = $res->fetch_assoc()) {
                $name = $row['product_name'];
                $cat = $row['category'] ?? null;
                $qty = intval($row['quantity'] ?? 0);
                $expiry = $row['expiry_date'] ?? null;
                // Map stock-based status into Active/Inactive (keep it Active unless explicitly out-of-stock)
                $stat = (isset($row['status']) && strtolower($row['status']) === 'out of stock') ? 'Inactive' : 'Active';
                $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');
                $stmt->bind_param("ssiisss", $name, $cat, $qty, $defaultReorder, $expiry, $stat, $createdAt);
                $stmt->execute();
            }
            $stmt->close();
        }
    } catch (Exception $e) {
        // ignore migration errors
    }
    
    // Patient orders table (for payment tracking)
    $sql = "CREATE TABLE IF NOT EXISTS patient_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT NOT NULL,
        order_details TEXT,
        total_amount DECIMAL(10, 2) DEFAULT 0,
        payment_status VARCHAR(50) DEFAULT 'Unpaid',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    $conn->query($sql);
    
    // Re-enable foreign key checks
    $conn->query("SET FOREIGN_KEY_CHECKS=1");
    
    // Insert sample data if tables are empty
    $doctorCount = $conn->query("SELECT COUNT(*) as count FROM doctors")->fetch_assoc()['count'];
    if ($doctorCount == 0) {
        $doctors = [
            ['Dr. Sarah Johnson', 'Cardiology', 'sarah.johnson@medhospital.com', '+1-555-0101', 'Available'],
            ['Dr. Michael Chen', 'Surgery', 'michael.chen@medhospital.com', '+1-555-0102', 'Available'],
            ['Dr. Emily Rodriguez', 'Pediatrics', 'emily.rodriguez@medhospital.com', '+1-555-0103', 'Available']
        ];
        $stmt = $conn->prepare("INSERT INTO doctors (doctor_name, name, specialty, specialization, email, phone, status, availability) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($doctors as $doc) {
            $status = 'Active';
            $stmt->bind_param("ssssssss", $doc[0], $doc[0], $doc[1], $doc[1], $doc[2], $doc[3], $status, $doc[4]);
            $stmt->execute();
        }
        $stmt->close();
    }
    
    $pharmacyCount = $conn->query("SELECT COUNT(*) as count FROM pharmacy")->fetch_assoc()['count'];
    if ($pharmacyCount == 0) {
        $products = [
            ['Paracetamol 500mg', 'Medication', 500, 5.99, '2025-12-31', 'In Stock'],
            ['Ibuprofen 200mg', 'Medication', 300, 7.50, '2025-11-30', 'In Stock'],
            ['Bandages', 'Medical Supplies', 1000, 2.99, '2026-06-30', 'In Stock'],
            ['Syringes 5ml', 'Medical Supplies', 200, 1.50, '2025-09-30', 'Low Stock']
        ];
        $stmt = $conn->prepare("INSERT INTO pharmacy (product_name, category, quantity, unit_price, expiry_date, status) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($products as $prod) {
            $stmt->bind_param("ssidss", $prod[0], $prod[1], $prod[2], $prod[3], $prod[4], $prod[5]);
            $stmt->execute();
        }
        $stmt->close();
    }
    
    $conn->close();
}

// Initialize tables
initAllTables();
?>
