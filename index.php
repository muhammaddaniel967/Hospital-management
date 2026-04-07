<?php
require_once 'config/database.php';
require_once 'config/session.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MedHospital - Excellence in Healthcare</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/chatbot.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar" id="navbar">
        <div class="nav-container">
            <a href="index.php" class="logo">MedHospital</a>
            <button class="nav-toggle" id="navToggle" type="button" aria-label="Open menu" aria-controls="navMenu" aria-expanded="false">
                <span class="nav-toggle-bar"></span>
                <span class="nav-toggle-bar"></span>
                <span class="nav-toggle-bar"></span>
            </button>
            <ul class="nav-menu" id="navMenu">
                <li><a href="#home">Home</a></li>
                <li><a href="#about">About</a></li>
                <li><a href="#services">Services</a></li>
                <li><a href="#location">Location</a></li>
                <li><a href="#departments">Departments</a></li>
                <li><a href="#appointment">Appointment</a></li>
                <li><a href="#contact">Contact</a></li>
                <li><a href="#info">Info</a></li>
                <?php if (isLoggedIn()): ?>
                    <li><a href="dashboard.php" class="btn" style="padding: 0.5rem 1.5rem; margin: 0;">Dashboard</a></li>
                    <li><a href="dashboard.php?logout=1" style="color: #FF6B6B;">Logout</a></li>
                <?php else: ?>
                    <li><a href="login.php">Login</a></li>
                    <li><a href="register.php" class="btn" style="padding: 0.5rem 1.5rem; margin: 0;">Register</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="home" class="hero">
        <div class="hero-content">
            <h1>Welcome to MedHospital</h1>
            <p>Excellence in Healthcare, Compassion in Service</p>
            <a href="#appointment" class="btn btn-primary">Book an Appointment</a>
        </div>
    </section>

    <!-- Appointments Online -->
    <section id="appointments-online" class="section">
        <style>
            #appointments-online {
                padding: 56px 0;
                position: relative;
                background:
                    radial-gradient(1200px 600px at -10% -20%, rgba(99, 179, 237, 0.18), transparent 60%),
                    radial-gradient(900px 480px at 110% 10%, rgba(59, 130, 246, 0.16), transparent 60%),
                    linear-gradient(180deg, rgba(10, 22, 46, 0.9), rgba(8, 18, 35, 0.9));
            }
            #appointments-online .oa-container {
                max-width: 1060px;
                margin: 0 auto;
                padding: 0 16px;
                color: #e8ecf3;
            }
            #appointments-online .oa-header {
                text-align: center;
                margin-bottom: 26px;
            }
            #appointments-online .oa-title {
                margin: 0;
                font-size: 2rem;
                letter-spacing: 0.2px;
            }
            #appointments-online .oa-subtitle {
                margin: 8px 0 0 0;
                color: #9fb0c9;
                font-size: 0.98rem;
            }
            #appointments-online .oa-card {
                background: rgba(255,255,255,0.07);
                border: 1px solid rgba(147, 197, 253, 0.22);
                border-radius: 14px;
                box-shadow: 0 10px 30px rgba(0,0,0,0.25);
                padding: 22px;
                backdrop-filter: blur(10px);
                -webkit-backdrop-filter: blur(10px);
            }
            #appointments-online .row {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 16px;
                margin-bottom: 14px;
            }
            #appointments-online .row .col-12 {
                grid-column: 1 / -1;
            }
            #appointments-online label {
                display: block;
                font-size: 0.9rem;
                color: #cdd6e4;
                margin-bottom: 6px;
            }
            #appointments-online input,
            #appointments-online select,
            #appointments-online textarea {
                width: 100%;
                background: rgba(2, 44, 85, 0.55);
                border: 1px solid rgba(147, 197, 253, 0.18);
                border-radius: 10px;
                padding: 10px 12px;
                color: #e8ecf3;
                outline: none;
                transition: border-color .2s ease, box-shadow .2s ease;
            }
            #appointments-online input::placeholder,
            #appointments-online textarea::placeholder {
                color: #96a6bf;
            }
            #appointments-online input:focus,
            #appointments-online select:focus,
            #appointments-online textarea:focus {
                border-color: rgba(96, 165, 250, 0.85);
                box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.25);
            }
            #appointments-online .actions {
                display: flex;
                align-items: center;
                justify-content: flex-end;
                margin-top: 10px;
                gap: 12px;
            }
            #appointments-online .btn.btn-primary {
                background: linear-gradient(135deg, #60a5fa, #3b82f6);
                border: none;
                color: #fff;
                border-radius: 10px;
                padding: 10px 16px;
                font-weight: 600;
                cursor: pointer;
                transition: transform .05s ease, box-shadow .2s ease;
                box-shadow: 0 8px 20px rgba(59,130,246,.30);
            }
            #appointments-online .btn.btn-primary:hover {
                box-shadow: 0 10px 26px rgba(59,130,246,.42);
                transform: translateY(-1px);
            }
            #appointments-online #oa_message {
                margin-top: 8px;
                font-size: 0.95rem;
            }
            @media (max-width: 768px) {
                #appointments-online .row {
                    grid-template-columns: 1fr;
                }
                #appointments-online .actions {
                    justify-content: stretch;
                }
                #appointments-online .btn.btn-primary {
                    width: 100%;
                }
            }
        </style>
        <div class="oa-container">
            <div class="oa-header">
                <h2 class="oa-title">Book Appointment Online</h2>
                <p class="oa-subtitle">Fill in the form below. Our admin team will review and confirm your request.</p>
            </div>
            <div class="oa-card">
            <form id="onlineAppointmentForm" novalidate>
                <div class="row">
                    <div class="col">
                        <label for="oa_patient_name">Patient Name</label>
                        <input type="text" id="oa_patient_name" name="patient_name" placeholder="Patient name" required>
                    </div>
                    <div class="col">
                        <label for="oa_patient_ic">IC/Patient ID</label>
                        <input type="text" id="oa_patient_ic" name="patient_ic" placeholder="e.g. 900101-10-1234" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col">
                        <label for="oa_patient_phone">Phone</label>
                        <input type="tel" id="oa_patient_phone" name="patient_phone" placeholder="+60..." required>
                    </div>
                    <div class="col">
                        <label for="oa_patient_email">Email</label>
                        <input type="email" id="oa_patient_email" name="patient_email" placeholder="name@email.com" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col">
                        <label for="oa_department">Department</label>
                        <select id="oa_department" name="department" required>
                            <option value="">Select Department</option>
                            <option value="Cardiology">Cardiology</option>
                            <option value="Neurology">Neurology</option>
                            <option value="Orthopedics">Orthopedics</option>
                            <option value="Oncology">Oncology</option>
                            <option value="Gynecology">Gynecology</option>
                            <option value="Internal Medicine">Internal Medicine</option>
                        </select>
                    </div>
                    <div class="col">
                        <label for="oa_doctor_id">Doctor</label>
                        <select id="oa_doctor_id" name="doctor_id" required>
                            <option value="">Select Doctor</option>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col">
                        <label for="oa_date">Appointment Date</label>
                        <input type="date" id="oa_date" name="appointment_date" required>
                    </div>
                    <div class="col">
                        <label for="oa_time">Appointment Time</label>
                        <input type="time" id="oa_time" name="appointment_time" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-12">
                        <label for="oa_reason">Reason for Visit</label>
                        <textarea id="oa_reason" name="reason" rows="3" placeholder="Describe your symptoms or reason"></textarea>
                        <div class="helper" style="margin-top:6px;color:#9fb0c9;font-size:0.85rem;">Your information is kept private and used only for scheduling.</div>
                    </div>
                </div>
                <div class="actions">
                    <button type="submit" id="oa_submit" class="btn btn-primary">Submit Request</button>
                </div>
                <div id="oa_message" aria-live="polite"></div>
            </form>
            </div>
        </div>
    </section>

    <script>
    (function() {
        // Populate doctors (robust public fetch with JSON diagnostics)
        const buildDoctorsUrl = () => {
            const dateVal = document.getElementById('oa_date')?.value || '';
            // Build against the current app base (handles subfolder like /Med_system/)
            const basePath = window.location.pathname.replace(/[^/]*$/, ''); // drop filename
            const url = new URL(basePath + 'admin/modules/appointments.php', window.location.origin);
            url.searchParams.set('action', 'list_doctors');
            if (dateVal) url.searchParams.set('date', dateVal);
            return url.toString();
        };
        const loadDoctors = () => fetch(buildDoctorsUrl())
            .then(async r => {
                const text = await r.text();
                let data = null;
                try { data = text ? JSON.parse(text) : null; }
                catch (e) {
                    console.error('Doctors API non-JSON response:', text);
                    throw new Error('Invalid doctors API response');
                }
                return data;
            })
            .then(data => {
                const select = document.getElementById('oa_doctor_id');
                if (!select) return;
                // cache doctors for date filtering
                window.__PUBLIC_DOCTORS__ = (data && data.success && Array.isArray(data.data)) ? data.data : [];
                const renderForDate = () => {
                    const dateEl = document.getElementById('oa_date');
                    const val = dateEl ? dateEl.value : '';
                    const weekdayNames = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
                    let w = '';
                    if (val) {
                        const d = new Date(val + 'T00:00:00');
                        if (!isNaN(d.getTime())) w = weekdayNames[d.getDay()];
                    }
                    select.innerHTML = '<option value=\"\">Select Doctor</option>';
                    if (window.__PUBLIC_DOCTORS__.length) {
                        window.__PUBLIC_DOCTORS__.forEach(doc => {
                            const name = doc.name || doc.doctor_name || '';
                            const spec = doc.specialization ? ` — ${doc.specialization}` : '';
                            const label = name ? `${name}${spec}` : `Doctor #${doc.id}`;
                            const off = (doc.day_off || '').toLowerCase();
                            const inactive = (doc.status || '').toLowerCase() === 'inactive';
                            const isOff = w && off.includes(w.toLowerCase());
                            if (!isOff && !inactive) {
                                const opt = document.createElement('option');
                                opt.value = doc.id;
                                opt.textContent = label;
                                select.appendChild(opt);
                            }
                        });
                    } else {
                        const opt = document.createElement('option');
                        opt.value = '';
                        opt.textContent = 'No doctors available';
                        opt.disabled = true;
                        select.appendChild(opt);
                    }
                };
                renderForDate();
                const dateEl = document.getElementById('oa_date');
                if (dateEl && !dateEl.__bindDocs) {
                    dateEl.addEventListener('change', () => {
                        // reload from server so vacations are respected
                        loadDoctors().then(res => {
                            // Fallback: if none available for this date, try without date (show all active)
                            const hasAny = Array.isArray(window.__PUBLIC_DOCTORS__) && window.__PUBLIC_DOCTORS__.length > 0;
                            if (!hasAny) {
                                const basePath = window.location.pathname.replace(/[^/]*$/, '');
                                const url = new URL(basePath + 'admin/modules/appointments.php', window.location.origin);
                                url.searchParams.set('action', 'list_doctors');
                                fetch(url.toString())
                                    .then(r => r.json())
                                    .then(data2 => {
                                        window.__PUBLIC_DOCTORS__ = (data2 && data2.success && Array.isArray(data2.data)) ? data2.data : [];
                                        renderForDate();
                                    })
                                    .catch(()=>renderForDate());
                            } else {
                                renderForDate();
                            }
                        }).catch(()=>renderForDate());
                    });
                    dateEl.__bindDocs = true;
                }
            })
            .catch(err => {
                console.error('Failed to load doctors:', err);
                const select = document.getElementById('oa_doctor_id');
                if (select) {
                    select.innerHTML = '';
                    const opt = document.createElement('option');
                    opt.value = '';
                    opt.textContent = 'Failed to load doctors';
                    opt.disabled = true;
                    select.appendChild(opt);
                }
            });
        loadDoctors();

        const form = document.getElementById('onlineAppointmentForm');
        if (form) {
            form.addEventListener('submit', function(e) {
                // guard: prevent booking doctor on off day/inactive
                try {
                    const dateVal = document.getElementById('oa_date')?.value || '';
                    const docId = document.getElementById('oa_doctor_id')?.value || '';
                    const msg = document.getElementById('oa_message');
                    if (dateVal && docId && Array.isArray(window.__PUBLIC_DOCTORS__)) {
                        const d = new Date(dateVal + 'T00:00:00');
                        const weekdayNames = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
                        const dayName = weekdayNames[d.getDay()];
                        const doc = window.__PUBLIC_DOCTORS__.find(x => String(x.id) === String(docId));
                        const off = (doc && doc.day_off) ? String(doc.day_off).toLowerCase() : '';
                        const inactive = (doc && doc.status) ? String(doc.status).toLowerCase() === 'inactive' : false;
                        if (inactive || (dayName && off.includes(dayName.toLowerCase()))) {
                            e.preventDefault();
                            if (msg) {
                                msg.style.color = 'tomato';
                                msg.textContent = inactive ? 'Selected doctor is inactive. Please choose another doctor.' : `Selected doctor is off on ${dayName}. Please choose another doctor or date.`;
                            } else {
                                alert('Selected doctor is unavailable for the chosen date.');
                            }
                            return;
                        }
                    }
                } catch (_) {}
                e.preventDefault();
                const btn = document.getElementById('oa_submit');
                const msg = document.getElementById('oa_message');
                if (btn) btn.disabled = true;
                if (msg) msg.textContent = 'Submitting...';
                const fd = new FormData(form);
                fetch('api/book_appointment.php', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            msg.style.color = 'limegreen';
                            msg.textContent = data.message || 'Appointment request submitted.';
                            form.reset();
                        } else {
                            msg.style.color = 'tomato';
                            msg.textContent = data.message || 'Failed to submit appointment.';
                        }
                    })
                    .catch(err => {
                        msg.style.color = 'tomato';
                        msg.textContent = 'Network error: ' + err.message;
                    })
                    .finally(() => {
                        if (btn) btn.disabled = false;
                    });
            });
        }
    })();
    </script>
    <!-- About Section -->
    <section id="about" class="section fade-in">
        <div class="section-title">
            <h2>About Our Hospital</h2>
        </div>
        <div style="max-width: 900px; margin: 0 auto; text-align: center;">
            <p style="font-size: 1.2rem; line-height: 2;">
                MedHospital has been a beacon of medical excellence for over three decades. 
                We combine cutting-edge technology with compassionate care to provide world-class 
                healthcare services. Our commitment to patient well-being and medical innovation 
                has made us a trusted name in healthcare.
            </p>
            <p style="font-size: 1.2rem; line-height: 2; margin-top: var(--spacing-md);">
                With a team of highly qualified medical professionals and state-of-the-art facilities, 
                we ensure that every patient receives personalized attention and the highest quality 
                of medical care.
            </p>
        </div>
    </section>

    <!-- Services Section -->
    <section id="services" class="section fade-in">
        <div class="section-title">
            <h2>Our Services</h2>
        </div>
        <div class="card-grid">
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="data:image/jpeg;base64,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" alt="Emergency Care" class="card-image" loading="lazy">
                </div>
                <h3>Emergency Care</h3>
                <p>24/7 emergency services with rapid response times and expert medical teams ready to handle critical situations.</p>
            </div>
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://static.vecteezy.com/system/resources/previews/044/849/994/non_2x/surgery-flat-minimalist-modern-logo-vector.jpg" alt="Surgery" class="card-image" loading="lazy">
                </div>
                <h3>Surgery</h3>
                <p>Advanced surgical procedures performed by experienced surgeons using the latest minimally invasive techniques.</p>
            </div>
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://welcarehospital.net/wp-content/uploads/2025/07/Cardiology-1.jpg" alt="Cardiology" class="card-image" loading="lazy">
                </div>
                <h3>Cardiology</h3>
                <p>Comprehensive heart care including diagnostics, treatment, and preventive cardiology services.</p>
            </div>
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://www.hmsmirdifhospital.ae/cdn/images/banner/1000/pediatrics-and-neonatology-department-1653467809.jpg.jpg.webp" alt="Pediatrics" class="card-image" loading="lazy">
                </div>
                <h3>Pediatrics</h3>
                <p>Specialized care for children from infancy through adolescence with a child-friendly environment.</p>
            </div>
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://t3.ftcdn.net/jpg/03/25/17/90/360_F_325179057_gmUlayo0HpMMzwtGFkAOpDLpp7ou27ZZ.jpg" alt="Radiology" class="card-image" loading="lazy">
                </div>
                <h3>Radiology</h3>
                <p>Advanced imaging services including MRI, CT scans, ultrasound, and X-ray with expert radiologists.</p>
            </div>
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://t4.ftcdn.net/jpg/01/78/76/71/360_F_178767166_PClhMfl7foAUMqscawjzOjDy6r5TjpLz.jpg" alt="Laboratory Services" class="card-image" loading="lazy">
                </div>
                <h3>Laboratory Services</h3>
                <p>Comprehensive diagnostic testing with fast and accurate results for all your medical needs.</p>
            </div>
        </div>
    </section>

    <!-- Clinic Location Section -->
    <section id="location" class="section fade-in">
        <div class="section-title">
            <h2>Clinic Location</h2>
        </div>
        <?php
            $locationConn = getDBConnection();
            $locationConn->query("CREATE TABLE IF NOT EXISTS clinic_locations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                clinic_name VARCHAR(255) NOT NULL,
                address TEXT NOT NULL,
                map_embed_url TEXT DEFAULT NULL,
                google_maps_url TEXT DEFAULT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )");
            $locationData = null;
            $locRes = $locationConn->query("SELECT * FROM clinic_locations WHERE is_active = 1 ORDER BY updated_at DESC, id DESC LIMIT 1");
            if ($locRes && $locRes->num_rows > 0) {
                $locationData = $locRes->fetch_assoc();
            } else {
                $locRes = $locationConn->query("SELECT * FROM clinic_locations ORDER BY updated_at DESC, id DESC LIMIT 1");
                if ($locRes && $locRes->num_rows > 0) {
                    $locationData = $locRes->fetch_assoc();
                }
            }
            $locationConn->close();
        ?>
        <div class="card" style="max-width: 1000px; margin: 0 auto;">
            <h3 style="margin-bottom: .5rem;">
                <?php echo htmlspecialchars($locationData['clinic_name'] ?? 'MedHospital Clinic'); ?>
            </h3>
            <p style="margin-bottom: 1rem; color: var(--text-secondary);">
                <?php echo htmlspecialchars($locationData['address'] ?? '2, Jalan Dwitasik, Bandar Sri Permaisuri, 56000 Cheras, Wilayah Persekutuan Kuala Lumpur'); ?>
            </p>
            <div style="border-radius: 12px; overflow: hidden; border: 1px solid rgba(74, 144, 226, 0.22); min-height: 360px; background: #f1f5f9;">
                <?php if (!empty($locationData['map_embed_url'])): ?>
                    <iframe
                        src="<?php echo htmlspecialchars($locationData['map_embed_url']); ?>"
                        width="100%"
                        height="420"
                        style="border:0;"
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"
                        allowfullscreen>
                    </iframe>
                <?php else: ?>
                    <div style="padding:2rem; text-align:center; color:#475569;">
                        <i class="fas fa-map-marked-alt" style="font-size:2rem; margin-bottom:.5rem;"></i>
                        <p>Map is not configured yet. Please set it from Admin > Location.</p>
                    </div>
                <?php endif; ?>
            </div>
            <?php if (!empty($locationData['google_maps_url'])): ?>
                <p style="margin-top: 1rem;">
                    <a class="btn btn-primary" href="<?php echo htmlspecialchars($locationData['google_maps_url']); ?>" target="_blank" rel="noopener">
                        <i class="fas fa-directions"></i> Open in Google Maps
                    </a>
                </p>
            <?php endif; ?>
        </div>
    </section>

    <!-- Departments Section -->
    <section id="departments" class="section fade-in">
        <div class="section-title">
            <h2>Our Departments</h2>
        </div>
        <div class="card-grid">
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://static.vecteezy.com/system/resources/previews/016/223/362/non_2x/human-heart-logo-medical-cardiology-icon-illustration-vector.jpg" alt="Cardiology department" class="card-image">
                </div>
                <h3>Cardiology</h3>
                <p>Complete heart and cardiovascular care with advanced diagnostic and treatment facilities.</p>
            </div>
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://img.freepik.com/premium-vector/minimal-neurology-logo-template_416562-639.jpg" alt="Neurology department" class="card-image">
                </div>
                <h3>Neurology</h3>
                <p>Expert care for neurological disorders with cutting-edge diagnostic and treatment options.</p>
            </div>
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://i.pinimg.com/736x/d6/8e/b2/d68eb2fbda31d27926a3b1890163c4b1.jpg" alt="Orthopedics department" class="card-image">
                </div>
                <h3>Orthopedics</h3>
                <p>Comprehensive bone, joint, and muscle care with surgical and non-surgical treatments.</p>
            </div>
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://thumbs.dreamstime.com/b/detection-cancer-cells-analysis-line-color-icon-oncology-medical-research-concept-sign-web-page-mobile-app-logo-160826825.jpg" alt="Oncology department" class="card-image">
                </div>
                <h3>Oncology</h3>
                <p>Advanced cancer care with multidisciplinary approach and state-of-the-art treatment facilities.</p>
            </div>
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://www.pngkey.com/png/detail/410-4109116_obstetrics-and-gynecology-specialist-logo.png" alt="Gynecology department" class="card-image">
                </div>
                <h3>Gynecology</h3>
                <p>Women's health services including obstetrics, gynecology, and reproductive health care.</p>
            </div>
            <div class="card slide-in">
                <div class="card-image-wrapper">
                    <img src="https://static.vecteezy.com/system/resources/thumbnails/056/450/949/small/a-medical-symbol-with-a-shield-icon-free-vector.jpg" alt="Internal Medicine department" class="card-image">
                </div>
                <h3>Internal Medicine</h3>
                <p>Comprehensive adult medicine with focus on prevention, diagnosis, and treatment of diseases.</p>
            </div>
        </div>
    </section>

    <!-- Appointment Section -->
    <section id="appointment" class="section fade-in">
        <div class="section-title">
            <h2>Appointment Information</h2>
        </div>
        <div style="max-width: 800px; margin: 0 auto;">
            <div class="card">
                <h3 style="text-align: center; margin-bottom: var(--spacing-md);">How to Book an Appointment</h3>
                <p style="margin-bottom: var(--spacing-sm);"><strong style="color: var(--primary-blue);">Phone Booking:</strong> Call us at <strong>+60 1158504910</strong> during business hours (8:00 AM - 8:00 PM)</p>
                <p style="margin-bottom: var(--spacing-sm);"><strong style="color: var(--primary-green);">Online Booking:</strong> Visit our online portal or contact us via email at danieljka16@gmail.com</p>
                <p style="margin-bottom: var(--spacing-sm);"><strong style="color: var(--primary-purple);">Walk-in Appointments:</strong> Available for urgent cases, subject to doctor availability</p>
                <p style="margin-bottom: var(--spacing-sm);"><strong style="color: var(--primary-pink);">Emergency Services:</strong> Available 24/7</p>
                <p style="margin-top: var(--spacing-md); text-align: center;">
                    <a href="#contact" class="btn">Contact Us for Appointments</a>
                </p>
            </div>
        </div>
    </section>

    <!-- Contact Section -->
    <section id="contact" class="section fade-in">
        <div class="section-title">
            <h2>Contact Us</h2>
        </div>
        <div class="card-grid">
            <div class="card slide-in">
                <h3>Address</h3>
                <p>2, Jalan Dwitasik, Bandar Sri Permaisuri, 56000 Cheras, Wilayah Persekutuan Kuala Lumpur</p>
            </div>
            <div class="card slide-in">
                <h3>Phone</h3>
                <p>Main: 0391713481<br>Emergency: 01158504910<br>Appointments: 039173481</p>
            </div>
            <div class="card slide-in">
                <h3>Email</h3>
                <p>General: danieljka16@gmail.com<br>Appointments: careclinic@gmail.com<br>Emergency: careclinic@gmail.com</p>
            </div>
            <div class="card slide-in">
                <h3>Hours</h3>
                <p>Monday - Friday: 8:00 AM - 8:00 PM<br>Saturday: 9:00 AM - 5:00 PM<br>Sunday: Emergency Only<br>Emergency: 24/7</p>
            </div>
        </div>
    </section>

    <!-- General Information Section -->
    <section id="info" class="section fade-in">
        <div class="section-title">
            <h2>General Information</h2>
        </div>
        <div style="max-width: 900px; margin: 0 auto;">
            <div class="card">
                <h3>Visiting Hours</h3>
                <p>General Wards: 10:00 AM - 8:00 PM daily<br>ICU: Limited visiting hours, please check with nursing staff<br>Emergency: Immediate family only</p>
            </div>
            <div class="card" style="margin-top: var(--spacing-md);">
                <h3>Parking</h3>
                <p>Free parking available for all patients and visitors. Valet service available at the main entrance.</p>
            </div>
            <div class="card" style="margin-top: var(--spacing-md);">
                <h3>Insurance</h3>
                <p>We accept most major insurance plans. Please contact our billing department to verify coverage before your visit.</p>
            </div>
            <div class="card" style="margin-top: var(--spacing-md);">
                <h3>Accessibility</h3>
                <p>Our facility is fully accessible with wheelchair ramps, elevators, and accessible restrooms throughout the building.</p>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <p>&copy; <?php echo date('Y'); ?> MedHospital. All rights reserved. | Excellence in Healthcare</p>
    </footer>

    <!-- Floating Shapes -->
    <div class="floating-shape"></div>
    <div class="floating-shape"></div>
    <div class="floating-shape"></div>

    <script>
        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const navbar = document.getElementById('navbar');
            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });

        // Mobile burger menu
        (function() {
            const toggle = document.getElementById('navToggle');
            const menu = document.getElementById('navMenu');
            if (!toggle || !menu) return;

            function setOpen(open) {
                menu.classList.toggle('active', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
            }

            toggle.addEventListener('click', function(e) {
                e.preventDefault();
                const isOpen = menu.classList.contains('active');
                setOpen(!isOpen);
            });

            // Close when clicking a menu link (mobile UX)
            menu.querySelectorAll('a').forEach(a => {
                a.addEventListener('click', () => setOpen(false));
            });

            // Close on Escape
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') setOpen(false);
            });

            // Ensure menu is closed when resizing up to desktop
            window.addEventListener('resize', () => {
                if (window.innerWidth > 768) setOpen(false);
            });
        })();

        // Smooth scroll for navigation links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Add click animation to cards
        document.querySelectorAll('.card').forEach(card => {
            card.addEventListener('click', function() {
                this.style.transform = 'scale(0.98)';
                setTimeout(() => {
                    this.style.transform = '';
                }, 150);
            });
        });

        // Intersection Observer for fade-in animations
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };

        const observer = new IntersectionObserver(function(entries) {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        }, observerOptions);

        // Observe all sections and cards
        document.querySelectorAll('.section, .card').forEach(el => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(20px)';
            el.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
            observer.observe(el);
        });
    </script>
    <script src="assets/js/chatbot.js"></script>
</body>
</html>
