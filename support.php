<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT username, email, full_name, role, profile_photo, deped_id FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_result = $stmt->get_result();
$user = $user_result->fetch_assoc() ?: ['full_name' => 'User', 'role' => 'borrower'];
$stmt->close();

$role = $user['role'] ?? 'borrower';
if ($role === 'admin') {
    $dashboard_url = 'admin_dashboard.php';
} elseif ($role === 'accountant') {
    $dashboard_url = 'accountant_dashboard.php';
} else {
    $dashboard_url = 'borrower_dashboard.php';
}

$profile_photo = $user['profile_photo'] ?? '';
$profile_photo_exists = $profile_photo && file_exists(__DIR__ . '/' . $profile_photo);
$role_label = ucfirst($role);
$notification_count = 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Support Center - DepEd Loan System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/shared.css">
    <script src="assets/notifications.js" defer></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f5f5;
            color: #333;
        }
        .navbar {
            background: white;
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            position: fixed;
            top: 0;
            left: 250px;
            right: 0;
            z-index: 1000;
        }

        .welcome-message {
            font-size: 1.1rem;
            color: #333;
        }

        .welcome-message strong {
            color: #8b0000;
        }

        .nav-icons {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            position: relative;
        }

        .icon-button {
            position: relative;
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #666;
            transition: color 0.3s;
        }

        .icon-button:hover {
            color: #8b0000;
        }

        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #e74c3c;
            color: white;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .container {
            display: flex;
            margin-top: 70px;
            min-height: calc(100vh - 70px);
        }

        .sidebar {
            width: 240px;
            background: rgba(179, 0, 0, 0.9);
            backdrop-filter: blur(10px);
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            padding-top: 0.25rem;
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            overflow: hidden;
            z-index: 999;
            display: flex;
            flex-direction: column;
        }

        .sidebar-header {
            padding: 1.5rem 1.25rem 1rem;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        }

        .sidebar-logo {
            width: 64px;
            height: 64px;
            margin: 0 auto 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .sidebar-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .sidebar-title {
            color: rgba(255, 255, 255, 0.85);
            font-size: 0.85rem;
            letter-spacing: 0.02em;
        }

        .sidebar-menu {
            list-style: none;
            flex: 1;
            padding: 0.5rem 0.5rem 1rem;
            overflow: hidden;
        }

        .sidebar-item {
            margin-bottom: 0.1rem;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            padding: 0.65rem 1rem;
            margin: 0.2rem 0.5rem;
            color: rgba(255, 255, 255, 0.92);
            text-decoration: none;
            transition: all 0.3s;
            border-left: 0;
            border-radius: 12px;
            gap: 0.85rem;
            font-size: 0.95rem;
            font-weight: 500;
        }

        .sidebar-link:hover {
            background: rgba(255, 255, 255, 0.14);
            color: white;
        }

        .sidebar-link.active {
            background: rgba(255, 255, 255, 0.22);
            color: white;
            font-weight: 600;
        }

        .sidebar-icon {
            margin-right: 0;
            font-size: 1.1rem;
            width: 26px;
            text-align: center;
        }

        .main-content {
            flex: 1;
            margin-left: 240px;
            padding: 2rem;
        }

        .content-section {
            background: white;
            padding: 1.5rem;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 1.5rem;
        }

        .support-header h1 {
            font-size: 1.8rem;
            color: #8b0000;
        }
        .support-header p {
            color: #6b7280;
            margin-top: 0.25rem;
            margin-bottom: 0.4rem;
        }
        .support-container {
            max-width: 1100px;
            margin: 0 auto 3rem;
            display: grid;
            gap: 1.6rem;
        }
        .support-header {
            margin-bottom: 0.2rem;
        }
        .support-hero {
            background: linear-gradient(120deg, rgba(139, 0, 0, 0.12), rgba(220, 20, 60, 0.18));
            border: 1px solid rgba(220, 20, 60, 0.2);
            border-radius: 18px;
            padding: 1.75rem 2rem;
            display: grid;
            gap: 0.75rem;
            margin-top: 0.4rem;
        }
        .support-hero h2 {
            font-size: 1.5rem;
            color: #111827;
        }
        .support-hero p {
            color: #4b5563;
            max-width: 720px;
        }
        .support-kpis {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 1rem;
            margin-top: 1.25rem;
        }
        .kpi-card {
            background: #ffffff;
            border-radius: 14px;
            border: 1px solid #eef1f4;
            padding: 1rem 1.1rem;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.06);
        }
        .kpi-card span {
            display: block;
            color: #6b7280;
            font-size: 0.85rem;
        }
        .kpi-card strong {
            color: #111827;
            font-size: 1.1rem;
        }
        .support-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.25rem;
        }
        .support-card {
            background: white;
            border-radius: 14px;
            border: 1px solid #eef1f4;
            padding: 1.4rem;
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.06);
        }
        .support-card h3 {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #111827;
            font-size: 1.1rem;
            margin-bottom: 0.75rem;
        }
        .support-card i {
            color: #8b0000;
        }
        .support-list {
            list-style: none;
            display: grid;
            gap: 0.5rem;
            color: #4b5563;
            font-size: 0.95rem;
        }
        .support-list li {
            display: flex;
            gap: 0.5rem;
            align-items: flex-start;
        }
        .support-list i {
            margin-top: 0.2rem;
        }
        .support-banner {
            background: linear-gradient(135deg, #8b0000 0%, #dc143c 100%);
            color: white;
            border-radius: 16px;
            padding: 1.6rem 2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }
        .support-banner a {
            color: #8b0000;
            background: white;
            padding: 0.6rem 1.2rem;
            border-radius: 999px;
            text-decoration: none;
            font-weight: 600;
        }
        .support-two-col {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 1.25rem;
        }
        .support-panel {
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid #eef1f4;
            padding: 1.25rem 1.5rem;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.05);
        }
        .support-panel h3 {
            color: #111827;
            margin-bottom: 0.75rem;
            font-size: 1.05rem;
        }
        .support-steps {
            display: grid;
            gap: 0.75rem;
        }
        .step-card {
            display: flex;
            gap: 0.75rem;
            align-items: flex-start;
        }
        .step-number {
            width: 32px;
            height: 32px;
            border-radius: 10px;
            background: rgba(139, 0, 0, 0.1);
            color: #8b0000;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .tag-list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .tag {
            background: #f3f4f6;
            color: #4b5563;
            padding: 0.3rem 0.65rem;
            border-radius: 999px;
            font-size: 0.85rem;
        }
        .support-note {
            background: #fff7ed;
            border: 1px solid #fed7aa;
            color: #9a3412;
            padding: 0.75rem 1rem;
            border-radius: 12px;
            font-size: 0.9rem;
            margin-top: 1rem;
        }
        .support-faq {
            background: white;
            border-radius: 16px;
            padding: 1.5rem 2rem;
            border: 1px solid #eef1f4;
        }
        .support-faq h2 {
            margin-bottom: 1rem;
            font-size: 1.3rem;
            color: #111827;
        }
        .faq-item {
            padding: 0.9rem 0;
            border-bottom: 1px solid #f1f5f9;
        }
        .faq-item:last-child { border-bottom: none; }
        .faq-item h4 {
            font-size: 1rem;
            color: #1f2937;
            margin-bottom: 0.4rem;
        }
        .faq-item p {
            color: #6b7280;
            font-size: 0.95rem;
        }
        @media (max-width: 768px) {
            .navbar {
                left: 0;
                padding: 1rem;
            }

            .sidebar {
                width: 100%;
                position: relative;
                height: auto;
                order: 2;
            }

            .main-content {
                margin-left: 0;
                order: 1;
            }

            .container {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="welcome-message">
            <div class="welcome-block">
                <div class="welcome-title">Welcome back, <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>! 👋</div>
                <div class="welcome-meta">
                    <span class="meta-pill"><i class="fas fa-id-badge"></i> <?php echo htmlspecialchars($role_label); ?></span>
                    <span><i class="fas fa-calendar-check"></i> <?php echo date('M d, Y'); ?></span>
                    <span><i class="fas fa-headset"></i> Support</span>
                </div>
            </div>
        </div>
        <div class="nav-icons">
            <?php include 'notifications.php'; ?>
            <div class="profile-icon" title="Profile" onclick="toggleProfileDropdown()">
                <?php if ($profile_photo_exists): ?>
                    <img src="<?php echo htmlspecialchars($profile_photo); ?>" alt="Profile Photo">
                <?php else: ?>
                    <span class="profile-initial"><?php echo strtoupper(substr($user['full_name'], 0, 1)); ?></span>
                <?php endif; ?>
                <div class="status-indicator"></div>
                <div class="profile-dropdown" id="profileDropdown">
                    <div class="dropdown-header">
                        <div class="dropdown-user-info">
                            <div class="dropdown-user-avatar">
                                <?php if ($profile_photo_exists): ?>
                                    <img src="<?php echo htmlspecialchars($profile_photo); ?>" alt="Profile Photo">
                                <?php else: ?>
                                    <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                                <?php endif; ?>
                            </div>
                            <div class="dropdown-user-details">
                                <div class="dropdown-user-name"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                <div class="dropdown-user-email"><?php echo htmlspecialchars($user['email'] ?? ''); ?></div>
                                <div class="dropdown-user-email">DepEd ID: <?php echo htmlspecialchars($user['deped_id'] ?? 'Not set'); ?></div>
                            </div>
                        </div>
                    </div>
                    <a href="#" class="dropdown-item" onclick="openProfileModal('profile'); return false;">
                        <i class="fas fa-user-edit"></i>
                        Update Profile
                    </a>
                    <a href="#" class="dropdown-item" onclick="openProfileModal('password'); return false;">
                        <i class="fas fa-key"></i>
                        Change Password
                    </a>
                    <div class="dropdown-divider"></div>
                    <a href="logout.php" class="dropdown-item logout-item">
                        <i class="fas fa-sign-out-alt"></i>
                        Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <div class="container">
        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-logo">
                    <img src="SDO.jpg" alt="DepEd Loan System Logo">
                </div>
                <div class="sidebar-title">DepEd Loan System</div>
            </div>

            <ul class="sidebar-menu">
                <li class="sidebar-item">
                    <a href="<?php echo $dashboard_url; ?>" class="sidebar-link">
                        <span class="sidebar-icon">
                            <i class="<?php echo ($role === 'borrower') ? 'fas fa-home' : 'fas fa-tachometer-alt'; ?>"></i>
                        </span>
                        <?php echo ($role === 'admin') ? 'Admin Dashboard' : (($role === 'accountant') ? 'Accountant Dashboard' : 'Borrower Dashboard'); ?>
                    </a>
                </li>
                <?php if ($role === 'borrower'): ?>
                    <li class="sidebar-item">
                        <a href="my_loans.php" class="sidebar-link">
                            <span class="sidebar-icon"><i class="fas fa-credit-card"></i></span>
                            My Loans
                        </a>
                    </li>
                    <li class="sidebar-item">
                        <a href="apply_loan.php" class="sidebar-link">
                            <span class="sidebar-icon"><i class="fas fa-plus-circle"></i></span>
                            Apply for Loan
                        </a>
                    </li>
                    <li class="sidebar-item">
                        <a href="loan_history.php" class="sidebar-link">
                            <span class="sidebar-icon"><i class="fas fa-history"></i></span>
                            Loan History
                        </a>
                    </li>
                <?php else: ?>
                    <li class="sidebar-item">
                        <a href="loan_applications.php" class="sidebar-link">
                            <span class="sidebar-icon"><i class="fas fa-clipboard-list"></i></span>
                            Loan Applications
                        </a>
                    </li>
                    <li class="sidebar-item">
                        <a href="all_loans.php" class="sidebar-link">
                            <span class="sidebar-icon"><i class="fas fa-file-invoice-dollar"></i></span>
                            All Loans
                        </a>
                    </li>
                    <?php if ($role === 'admin'): ?>
                        <li class="sidebar-item">
                            <a href="manage_users.php" class="sidebar-link">
                                <span class="sidebar-icon"><i class="fas fa-users"></i></span>
                                Manage Users
                            </a>
                        </li>
                    <?php else: ?>
                        <li class="sidebar-item">
                            <a href="accountant_manage_users.php" class="sidebar-link">
                                <span class="sidebar-icon"><i class="fas fa-users"></i></span>
                                Manage Users
                            </a>
                        </li>
                    <?php endif; ?>
                    <li class="sidebar-item">
                        <a href="admin_reports.php" class="sidebar-link">
                            <span class="sidebar-icon"><i class="fas fa-chart-bar"></i></span>
                            Reports
                        </a>
                    </li>
                <?php endif; ?>
                <li class="sidebar-item">
                    <a href="support.php" class="sidebar-link active">
                        <span class="sidebar-icon"><i class="fas fa-headset"></i></span>
                        Support
                    </a>
                </li>
            </ul>
        </aside>

        <main class="main-content">
            <div class="content-section">
                <div class="support-header">
                    <h1>Support Center</h1>
                    <p>Hello, <?php echo htmlspecialchars($user['full_name']); ?>. We are here to help you.</p>
                </div>

                <section class="support-container">
                    <section class="support-hero">
                        <h2>Borrower Help Desk</h2>
                        <p>Get fast answers about your loan, payments, and account updates. We can help you track your application, confirm deductions, and resolve profile concerns.</p>
                        <div class="support-kpis">
                            <div class="kpi-card">
                                <span>Typical response time</span>
                                <strong>Within 1 business day</strong>
                            </div>
                            <div class="kpi-card">
                                <span>Support channels</span>
                                <strong>Email • Phone • On-site</strong>
                            </div>
                            <div class="kpi-card">
                                <span>Ticket updates</span>
                                <strong>Mon–Sat, 8AM–5PM</strong>
                            </div>
                        </div>
                    </section>

                    <section class="support-grid">
                        <div class="support-card">
                            <h3><i class="fas fa-headset"></i> Contact Support</h3>
                            <ul class="support-list">
                                <li><i class="fas fa-envelope"></i> support@depedloan.gov.ph</li>
                                <li><i class="fas fa-phone-alt"></i> (02) 1234-5678</li>
                                <li><i class="fas fa-map-marker-alt"></i> SDO Cabuyao City, Laguna</li>
                            </ul>
                        </div>
                        <div class="support-card">
                            <h3><i class="fas fa-clock"></i> Office Hours</h3>
                            <ul class="support-list">
                                <li><i class="fas fa-calendar-day"></i> Monday - Friday: 8:00 AM - 5:00 PM</li>
                                <li><i class="fas fa-calendar-day"></i> Saturday: 9:00 AM - 12:00 PM</li>
                                <li><i class="fas fa-ban"></i> Sunday & holidays: Closed</li>
                            </ul>
                        </div>
                        <div class="support-card">
                            <h3><i class="fas fa-file-alt"></i> Common Requests</h3>
                            <ul class="support-list">
                                <li><i class="fas fa-check"></i> Loan status updates</li>
                                <li><i class="fas fa-check"></i> Payment breakdown</li>
                                <li><i class="fas fa-check"></i> Account verification</li>
                                <li><i class="fas fa-check"></i> DepEd ID correction</li>
                            </ul>
                        </div>
                    </section>

                    <section class="support-two-col">
                        <div class="support-panel">
                            <h3><i class="fas fa-list-check"></i> Quick Self-Service Steps</h3>
                            <div class="support-steps">
                                <div class="step-card">
                                    <div class="step-number">1</div>
                                    <div>
                                        <strong>Check your loan status</strong>
                                        <p>Open <em>My Loans</em> to see active loans, due dates, and balances.</p>
                                    </div>
                                </div>
                                <div class="step-card">
                                    <div class="step-number">2</div>
                                    <div>
                                        <strong>Review deductions</strong>
                                        <p>Use <em>Loan History</em> for a month-to-month deduction summary.</p>
                                    </div>
                                </div>
                                <div class="step-card">
                                    <div class="step-number">3</div>
                                    <div>
                                        <strong>Update your profile</strong>
                                        <p>Correct name or DepEd ID in <em>Update Profile</em> for faster verification.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="support-panel">
                            <h3><i class="fas fa-clipboard-list"></i> Before You Contact Us</h3>
                            <ul class="support-list">
                                <li><i class="fas fa-id-card"></i> Prepare your DepEd ID and full name</li>
                                <li><i class="fas fa-file-invoice"></i> Provide your loan ID or application date</li>
                                <li><i class="fas fa-receipt"></i> Include the month of the deduction in question</li>
                                <li><i class="fas fa-envelope-open-text"></i> Use your registered email if possible</li>
                            </ul>
                            <div class="support-note">
                                For faster action, include a screenshot of your loan summary or history.
                            </div>
                        </div>
                    </section>

                    <section class="support-banner">
                        <div>
                            <h2>Need urgent assistance?</h2>
                            <p>Send an email with your DepEd ID and full name for faster verification.</p>
                        </div>
                        <a href="mailto:support@depedloan.gov.ph">Email Support</a>
                    </section>

                    <section class="support-two-col">
                        <div class="support-panel">
                            <h3><i class="fas fa-shield-alt"></i> Security Reminders</h3>
                            <ul class="support-list">
                                <li><i class="fas fa-lock"></i> We will never ask for your password via email.</li>
                                <li><i class="fas fa-user-shield"></i> Share only your DepEd ID and loan details.</li>
                                <li><i class="fas fa-exclamation-circle"></i> Report suspicious messages to support immediately.</li>
                            </ul>
                        </div>
                        <div class="support-panel">
                            <h3><i class="fas fa-tags"></i> Topics We Handle</h3>
                            <div class="tag-list">
                                <span class="tag">Loan application</span>
                                <span class="tag">Approval status</span>
                                <span class="tag">Payment schedule</span>
                                <span class="tag">Deduction issues</span>
                                <span class="tag">Profile updates</span>
                                <span class="tag">Account access</span>
                            </div>
                        </div>
                    </section>

                    <section class="support-faq">
                        <h2>Frequently Asked Questions</h2>
                        <div class="faq-item">
                            <h4>How do I check my remaining balance?</h4>
                            <p>Use the Loan Balance Checker on the landing page or view it in your dashboard under loan summary.</p>
                        </div>
                        <div class="faq-item">
                            <h4>My DepEd ID is incorrect, how can I update it?</h4>
                            <p>Go to Update Profile and enter your correct DepEd ID. For admin/accountant accounts, update it in the same profile page.</p>
                        </div>
                        <div class="faq-item">
                            <h4>How do I reset my password?</h4>
                            <p>On the login page, click “Forgot password” and follow the OTP verification steps.</p>
                        </div>
                        <div class="faq-item">
                            <h4>Who can I contact for payment concerns?</h4>
                            <p>Email support@depedloan.gov.ph or call the hotline during office hours.</p>
                        </div>
                        <div class="faq-item">
                            <h4>How long does loan approval take?</h4>
                            <p>Approval timelines depend on document completeness. You can follow updates in Loan Applications.</p>
                        </div>
                    </section>
                </section>
            </div>
        </main>
    </div>

    <div id="profileModalOverlay" class="profile-modal-overlay">
        <div class="profile-modal-content">
            <iframe id="profileModalFrame" src="" title="Profile Settings"></iframe>
        </div>
    </div>

    <script>
        function toggleProfileDropdown() {
            var dropdown = document.getElementById('profileDropdown');
            dropdown.classList.toggle('active');
        }

        document.addEventListener('click', function(event) {
            var profileIcon = document.querySelector('.profile-icon');
            var profileDropdown = document.getElementById('profileDropdown');
            if (profileIcon && !profileIcon.contains(event.target)) {
                profileDropdown.classList.remove('active');
            }
        });

        function openProfileModal(tab) {
            var overlay = document.getElementById('profileModalOverlay');
            var frame = document.getElementById('profileModalFrame');
            var safeTab = tab === 'password' ? 'password' : 'profile';
            frame.src = 'profile_update.php?tab=' + safeTab + '&embed=1';
            if (tab === 'password') overlay.classList.add('change-password-modal');
            else overlay.classList.remove('change-password-modal');
            overlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeProfileModal() {
            var overlay = document.getElementById('profileModalOverlay');
            var frame = document.getElementById('profileModalFrame');
            overlay.classList.remove('active', 'change-password-modal');
            document.body.style.overflow = 'auto';
            frame.src = '';
        }

        document.addEventListener('click', function(event) {
            if (event.target && event.target.id === 'profileModalOverlay') {
                closeProfileModal();
            }
        });
    </script>
</body>
</html>
