<?php
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Get user information
$user_id = $_SESSION['user_id'];
$user_sql = "SELECT username, email, full_name, created_at, profile_photo, deped_id FROM users WHERE id = ?";
$stmt = $conn->prepare($user_sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_result = $stmt->get_result();
$user_data = $user_result->fetch_assoc();
$stmt->close();
$profile_photo = $user_data['profile_photo'] ?? '';
$profile_photo_exists = $profile_photo && file_exists(__DIR__ . '/' . $profile_photo);

// Format registration date
$account_age = date_diff(date_create($user_data['created_at']), date_create())->format('%y years, %m months');

// Fetch approved/active loans for borrower with deductions summary
$loans = [];
$loan_stmt = $conn->prepare(
    "SELECT 
        l.id,
        l.loan_amount,
        l.loan_term,
        l.status,
        l.application_date,
        l.reviewed_at,
        l.released_at,
        l.monthly_payment,
        l.total_amount,
        l.total_interest,
        l.reviewed_by_name,
        l.reviewed_by_role,
        COALESCE(SUM(d.amount), 0) AS total_paid
     FROM loans l
     LEFT JOIN deductions d ON d.loan_id = l.id
     WHERE l.user_id = ? AND l.status IN ('approved', 'completed')
     GROUP BY l.id
     ORDER BY l.application_date DESC"
);
$loan_stmt->bind_param("i", $user_id);
$loan_stmt->execute();
$loan_result = $loan_stmt->get_result();
while ($row = $loan_result->fetch_assoc()) {
    $loans[] = $row;
}
$loan_stmt->close();

// Fetch deductions grouped by loan for payments view
$deductions_by_loan = [];
$deductions_stmt = $conn->prepare(
    "SELECT loan_id, deduction_date, amount
     FROM deductions
     WHERE borrower_id = ?
     ORDER BY deduction_date ASC"
);
$deductions_stmt->bind_param("i", $user_id);
$deductions_stmt->execute();
$deductions_result = $deductions_stmt->get_result();
while ($row = $deductions_result->fetch_assoc()) {
    $loan_id = (int) $row['loan_id'];
    if (!isset($deductions_by_loan[$loan_id])) {
        $deductions_by_loan[$loan_id] = [];
    }
    $deductions_by_loan[$loan_id][] = [
        'date' => $row['deduction_date'],
        'amount' => (float) $row['amount'],
    ];
}
$deductions_stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Loans - DepEd Loan System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/shared.css">
    <script src="assets/notifications.js" defer></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f5f5;
            min-height: 100vh;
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
            font-size: 1.2rem;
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
        
        .sidebar-item.logout {
            border-top: 1px solid rgba(255, 255, 255, 0.2);
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            padding: 1rem 0;
            text-align: center;
        }
        
        .sidebar-item.logout .sidebar-link {
            justify-content: center;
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
            padding: 2rem;
            margin-left: 250px;
        }
        
        .content-section {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }
        
        .section-title {
            font-size: 1.5rem;
            color: #333;
            margin-bottom: 1.5rem;
        }
        
        .loan-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .loan-card {
            background: white;
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
            border: 1px solid #eef1f4;
            border-left: 6px solid #8b0000;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .loan-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 16px 32px rgba(15, 23, 42, 0.12);
        }
        
        .loan-status {
            display: inline-block;
            padding: 0.35rem 0.85rem;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 700;
            margin-bottom: 0.9rem;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-completed {
            background: #d1ecf1;
            color: #0c5460;
        }
        
        .loan-amount {
            font-size: 2rem;
            font-weight: 700;
            color: #1f2933;
            margin-bottom: 0.25rem;
        }
        
        .loan-details {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.3rem;
        }

        .loan-meta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.6rem 1rem;
            margin-top: 0.75rem;
        }

        .loan-meta-item {
            background: #f8fafc;
            border: 1px solid #eef2f7;
            border-radius: 10px;
            padding: 0.6rem 0.75rem;
            font-size: 0.88rem;
            color: #475569;
        }

        .loan-meta-item strong {
            display: block;
            font-size: 0.78rem;
            color: #8b0000;
            margin-bottom: 0.2rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .payments-btn {
            margin-top: 1rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 999px;
            border: 1px solid #e5e7eb;
            background: #ffffff;
            color: #8b0000;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .payments-btn:hover {
            background: #fff5f5;
            box-shadow: 0 8px 16px rgba(139, 0, 0, 0.12);
        }

        .payments-modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(6px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            z-index: 3000;
        }

        .payments-modal-overlay.active {
            display: flex;
        }

        .payments-modal {
            background: #ffffff;
            border-radius: 16px;
            width: min(520px, 95vw);
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.25);
            border: 1px solid rgba(0, 0, 0, 0.06);
            overflow: hidden;
        }

        .payments-modal-header {
            padding: 1rem 1.25rem;
            background: linear-gradient(135deg, #8b0000 0%, #dc143c 100%);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-weight: 600;
        }

        .payments-modal-body {
            padding: 1.25rem;
            max-height: 60vh;
            overflow-y: auto;
        }

        .payments-list {
            display: grid;
            gap: 0.6rem;
        }

        .payments-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.65rem 0.85rem;
            border-radius: 10px;
            background: #f8fafc;
            border: 1px solid #eef2f7;
            font-size: 0.9rem;
        }

        .payments-empty {
            text-align: center;
            color: #6b7280;
            font-size: 0.95rem;
            padding: 1.5rem 0;
        }

        .payments-close {
            background: transparent;
            border: none;
            color: #fff;
            font-size: 1.1rem;
            cursor: pointer;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #666;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #ddd;
            margin-bottom: 1rem;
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
            
            .welcome-message {
                font-size: 1rem;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="welcome-message">
            <div class="welcome-block">
                <div class="welcome-title">Welcome back, <strong><?php echo htmlspecialchars($user_data['full_name']); ?></strong>! 👋</div>
                <div class="welcome-meta">
                    <span class="meta-pill"><i class="fas fa-id-badge"></i> Borrower</span>
                    <span><i class="fas fa-calendar-check"></i> <?php echo date('M d, Y'); ?></span>
                    <span><i class="fas fa-credit-card"></i> My Loans</span>
                </div>
            </div>
        </div>
        <div class="nav-icons">
            <?php include 'notifications.php'; ?>
            <div class="profile-icon" title="Profile" onclick="toggleProfileDropdown()">
                <?php if ($profile_photo_exists): ?>
                    <img src="<?php echo htmlspecialchars($profile_photo); ?>" alt="Profile Photo">
                <?php else: ?>
                    <span class="profile-initial"><?php echo strtoupper(substr($user_data['full_name'], 0, 1)); ?></span>
                <?php endif; ?>
                <div class="status-indicator"></div>
                <div class="profile-dropdown" id="profileDropdown">
                    <div class="dropdown-header">
                        <div class="dropdown-user-info">
                            <div class="dropdown-user-avatar">
                                <?php if ($profile_photo_exists): ?>
                                    <img src="<?php echo htmlspecialchars($profile_photo); ?>" alt="Profile Photo">
                                <?php else: ?>
                                    <?php echo strtoupper(substr($user_data['full_name'], 0, 1)); ?>
                                <?php endif; ?>
                            </div>
                            <div class="dropdown-user-details">
                                <div class="dropdown-user-name"><?php echo htmlspecialchars($user_data['full_name']); ?></div>
                                <div class="dropdown-user-email"><?php echo htmlspecialchars($user_data['email']); ?></div>
                                <div class="dropdown-user-email">DepEd ID: <?php echo htmlspecialchars($user_data['deped_id'] ?? 'Not set'); ?></div>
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
                    <a href="borrower_dashboard.php" class="sidebar-link">
                        <span class="sidebar-icon"><i class="fas fa-home"></i></span>
                        Borrower Dashboard
                    </a>
                </li>
                <li class="sidebar-item">
                    <a href="my_loans.php" class="sidebar-link active">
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
                <li class="sidebar-item">
                    <a href="support.php" class="sidebar-link">
                        <span class="sidebar-icon"><i class="fas fa-headset"></i></span>
                        Support
                    </a>
                </li>
            </ul>
            
        </aside>
        
        <main class="main-content">
            <div class="content-section">
                <h2 class="section-title">My Loans</h2>
                <?php if (!empty($loans)): ?>
                    <div class="loan-grid">
                        <?php foreach ($loans as $loan): ?>
                            <?php
                                $status = strtolower($loan['status'] ?? '');
                                $status_label = $status === 'completed' ? 'Completed' : 'Active';
                                $status_class = $status === 'completed' ? 'status-completed' : 'status-active';
                                $applied_at = !empty($loan['application_date']) ? date('M d, Y', strtotime($loan['application_date'])) : 'N/A';
                                $approved_at = !empty($loan['released_at']) ? date('M d, Y', strtotime($loan['released_at'])) : (!empty($loan['reviewed_at']) ? date('M d, Y', strtotime($loan['reviewed_at'])) : 'N/A');
                                $monthly_payment = (float) ($loan['monthly_payment'] ?? 0);
                                $total_amount = (float) (($loan['total_amount'] ?? 0) ?: ($loan['loan_amount'] ?? 0));
                                $total_interest = (float) ($loan['total_interest'] ?? 0);
                                $total_paid = (float) ($loan['total_paid'] ?? 0);
                                $remaining_balance = max($total_amount - $total_paid, 0);
                                $approver_name = $loan['reviewed_by_name'] ?? 'N/A';
                                $approver_role = $loan['reviewed_by_role'] ?? '';
                                $approver_label = $approver_name !== 'N/A' ? $approver_name . ($approver_role ? " ({$approver_role})" : '') : 'N/A';
                            ?>
                            <div class="loan-card">
                                <span class="loan-status <?php echo $status_class; ?>"><?php echo $status_label; ?></span>
                                <div class="loan-amount">₱<?php echo number_format((float) $loan['loan_amount'], 2); ?></div>
                                <div class="loan-meta-grid">
                                    <div class="loan-meta-item">
                                        <strong>Loan ID</strong>
                                        #<?php echo (int) $loan['id']; ?>
                                    </div>
                                    <div class="loan-meta-item">
                                        <strong>Term</strong>
                                        <?php echo (int) $loan['loan_term']; ?> months
                                    </div>
                                    <div class="loan-meta-item">
                                        <strong>Applied</strong>
                                        <?php echo $applied_at; ?>
                                    </div>
                                    <div class="loan-meta-item">
                                        <strong>Approved</strong>
                                        <?php echo $approved_at; ?>
                                    </div>
                                    <div class="loan-meta-item">
                                        <strong>Monthly Payment</strong>
                                        ₱<?php echo number_format($monthly_payment, 2); ?>
                                    </div>
                                    <div class="loan-meta-item">
                                        <strong>Total Interest</strong>
                                        ₱<?php echo number_format($total_interest, 2); ?>
                                    </div>
                                    <div class="loan-meta-item">
                                        <strong>Total Paid</strong>
                                        ₱<?php echo number_format($total_paid, 2); ?>
                                    </div>
                                    <div class="loan-meta-item">
                                        <strong>Remaining Balance</strong>
                                        ₱<?php echo number_format($remaining_balance, 2); ?>
                                    </div>
                                    <div class="loan-meta-item">
                                        <strong>Approved By</strong>
                                        <?php echo htmlspecialchars($approver_label); ?>
                                    </div>
                                </div>
                                <button type="button" class="payments-btn" data-loan-id="<?php echo (int) $loan['id']; ?>">
                                    <i class="fas fa-eye"></i> View Payments
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-credit-card"></i>
                        <h3>No loans found</h3>
                        <p>You don't have any active loans at the moment.</p>
                        <p style="margin-top: 1rem;">
                            <a href="apply_loan.php" style="color: #8b0000; text-decoration: none; font-weight: 600;">
                                <i class="fas fa-plus-circle"></i> Apply for your first loan
                            </a>
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <script>
        function toggleProfileDropdown() {
            const dropdown = document.getElementById('profileDropdown');
            dropdown.classList.toggle('active');
        }
        
        // Close dropdown when clicking outside
        document.addEventListener('click', function(event) {
            const profileIcon = document.querySelector('.profile-icon');
            const dropdown = document.getElementById('profileDropdown');
            
            if (!profileIcon.contains(event.target)) {
                dropdown.classList.remove('active');
            }
        });
    </script>

    <div id="profileModalOverlay" class="profile-modal-overlay">
        <div class="profile-modal-content">
            <iframe id="profileModalFrame" src="" title="Profile Settings"></iframe>
        </div>
    </div>

    <div id="paymentsModalOverlay" class="payments-modal-overlay" aria-hidden="true">
        <div class="payments-modal" role="dialog" aria-modal="true" aria-labelledby="paymentsModalTitle">
            <div class="payments-modal-header">
                <span id="paymentsModalTitle">Payments</span>
                <button type="button" class="payments-close" id="paymentsModalClose" aria-label="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="payments-modal-body">
                <div id="paymentsList" class="payments-list"></div>
            </div>
        </div>
    </div>

    <script>
        function openProfileModal(tab) {
            const overlay = document.getElementById('profileModalOverlay');
            const frame = document.getElementById('profileModalFrame');
            const safeTab = tab === 'password' ? 'password' : 'profile';
            frame.src = 'profile_update.php?tab=' + safeTab + '&embed=1';
            if (tab === 'password') overlay.classList.add('change-password-modal');
            else overlay.classList.remove('change-password-modal');
            overlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeProfileModal() {
            const overlay = document.getElementById('profileModalOverlay');
            const frame = document.getElementById('profileModalFrame');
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

    <script>
        const loanPayments = <?php echo json_encode($deductions_by_loan); ?>;
        const paymentsOverlay = document.getElementById('paymentsModalOverlay');
        const paymentsList = document.getElementById('paymentsList');
        const paymentsTitle = document.getElementById('paymentsModalTitle');

        function openPaymentsModal(loanId) {
            const items = loanPayments[loanId] || [];
            paymentsTitle.textContent = `Payments for Loan #${loanId}`;
            paymentsList.innerHTML = '';
            if (!items.length) {
                paymentsList.innerHTML = '<div class="payments-empty">No payments recorded yet.</div>';
            } else {
                items.forEach((item) => {
                    const date = new Date(item.date);
                    const monthLabel = date.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
                    const amount = Number(item.amount || 0).toLocaleString('en-PH', { minimumFractionDigits: 2 });
                    const row = document.createElement('div');
                    row.className = 'payments-item';
                    row.innerHTML = `<span>${monthLabel}</span><strong>₱${amount}</strong>`;
                    paymentsList.appendChild(row);
                });
            }
            paymentsOverlay.classList.add('active');
            paymentsOverlay.setAttribute('aria-hidden', 'false');
        }

        function closePaymentsModal() {
            paymentsOverlay.classList.remove('active');
            paymentsOverlay.setAttribute('aria-hidden', 'true');
        }

        document.querySelectorAll('.payments-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                openPaymentsModal(btn.getAttribute('data-loan-id'));
            });
        });

        document.getElementById('paymentsModalClose').addEventListener('click', closePaymentsModal);
        paymentsOverlay.addEventListener('click', (event) => {
            if (event.target === paymentsOverlay) {
                closePaymentsModal();
            }
        });
    </script>
</body>
</html>
