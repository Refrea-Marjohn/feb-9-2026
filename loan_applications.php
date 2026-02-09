<?php
require_once 'config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Get user info
$user_id = $_SESSION['user_id'];
$sql = "SELECT * FROM users WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$profile_photo = $user['profile_photo'] ?? '';
$profile_photo_exists = $profile_photo && file_exists(__DIR__ . '/' . $profile_photo);

// Check if user is admin or accountant
$is_admin = ($user['role'] ?? '') === 'admin' || $user['username'] === 'admin';
$is_accounting = ($user['role'] ?? '') === 'accountant';
if (!$is_admin && !$is_accounting) {
    header("Location: borrower_dashboard.php");
    exit();
}

$dashboard_url = $is_accounting ? 'accountant_dashboard.php' : 'admin_dashboard.php';
$dashboard_label = $is_accounting ? 'Accountant Dashboard' : 'Admin Dashboard';
$role_label = $is_accounting ? 'Accountant' : 'Administrator';
$access_label = $is_accounting ? 'Accountant Access' : 'Admin Access';

// Handle loan approval/rejection
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    $loan_id = $_POST['loan_id'];
    $action = $_POST['action'];
    $action_comment = trim($_POST['action_comment'] ?? '');
    $reviewed_by_id = $user_id;
    $reviewed_by_name = $user['full_name'] ?? 'Unknown';
    $reviewed_by_role = $user['role'] ?? ($user['username'] === 'admin' ? 'admin' : 'accountant');
    $loan_label = "Loan Application #{$loan_id}";
    $loan_amount = null;
    $borrower_name = null;
    $borrower_id = null;
    $loan_info_stmt = $conn->prepare("SELECT l.loan_amount, l.user_id, u.full_name FROM loans l JOIN users u ON l.user_id = u.id WHERE l.id = ?");
    if ($loan_info_stmt) {
        $loan_info_stmt->bind_param("i", $loan_id);
        $loan_info_stmt->execute();
        $loan_info = $loan_info_stmt->get_result()->fetch_assoc();
        $loan_info_stmt->close();
        if ($loan_info) {
            $loan_amount = $loan_info['loan_amount'];
            $borrower_name = $loan_info['full_name'];
            $borrower_id = (int) $loan_info['user_id'];
            $loan_label = "Loan Application #{$loan_id} - {$borrower_name}";
        }
    }
    
    if ($action === 'approve') {
        $stmt = $conn->prepare("UPDATE loans SET status = 'approved', reviewed_by_id = ?, reviewed_by_role = ?, reviewed_by_name = ?, reviewed_at = NOW(), released_at = NOW() WHERE id = ?");
        $stmt->bind_param("issi", $reviewed_by_id, $reviewed_by_role, $reviewed_by_name, $loan_id);
        $message = "Loan application approved successfully!";
    } elseif ($action === 'reject') {
        $stmt = $conn->prepare("UPDATE loans SET status = 'rejected', reviewed_by_id = ?, reviewed_by_role = ?, reviewed_by_name = ?, reviewed_at = NOW() WHERE id = ?");
        $stmt->bind_param("issi", $reviewed_by_id, $reviewed_by_role, $reviewed_by_name, $loan_id);
        $message = "Loan application rejected!";
    }
    
    if ($stmt->execute()) {
        $success = $message;
        $amount_note = $loan_amount !== null ? " for ₱" . number_format($loan_amount, 2) : '';
        $action_type = $action === 'approve' ? 'APPROVE' : 'REJECT';
        $action_label = $action === 'approve' ? 'Approved' : 'Rejected';
        $comment_note = $action_comment !== '' ? " Comment: " . $action_comment : '';
        if ($borrower_id) {
            $notif_title = $action === 'approve' ? 'Loan Approved' : 'Loan Rejected';
            $notif_message = "{$action_label} {$loan_label}{$amount_note}.{$comment_note}";
            $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)");
            if ($notif_stmt) {
                $notif_type = $action === 'approve' ? 'success' : 'danger';
                $notif_stmt->bind_param("isss", $borrower_id, $notif_title, $notif_message, $notif_type);
                $notif_stmt->execute();
                $notif_stmt->close();
            }
        }
        log_audit(
            $conn,
            $action_type,
            "{$action_label} {$loan_label}{$amount_note}.{$comment_note}",
            'Loan Applications',
            $loan_label,
            $reviewed_by_id,
            $reviewed_by_name,
            $reviewed_by_role
        );
    } else {
        $error = "Error updating loan status.";
    }
    $stmt->close();
}

// Fetch all loan applications with user details
$all_loans = [];
$stmt = $conn->prepare("SELECT l.*, u.full_name, u.email FROM loans l JOIN users u ON l.user_id = u.id ORDER BY l.application_date DESC");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $all_loans[] = $row;
}
$stmt->close();

// Separate loans by status
$pending_loans = array_filter($all_loans, fn($loan) => $loan['status'] == 'pending');
$completed_loans = array_filter($all_loans, fn($loan) => $loan['status'] != 'pending');
$pending_loans_count = count($pending_loans);

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loan Applications - DepEd Loan System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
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

        .main-content {
            flex: 1;
            padding: 2rem;
            margin-left: 250px;
        }

        .section-title {
            font-size: 1.5rem;
            color: #333;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .section-title i {
            color: #8b0000;
        }

        .section-badge {
            background: linear-gradient(135deg, #8b0000 0%, #dc143c 100%);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: auto;
        }

        .content-section {
            background: white;
            padding: 2rem;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .summary-cards {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
            align-items: stretch;
        }

        .summary-card {
            background: white;
            border-radius: 18px;
            padding: 1.25rem 1.5rem;
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08);
            border: 1px solid #eef1f4;
            display: grid;
            grid-template-columns: 56px 1fr;
            grid-template-rows: auto auto;
            align-items: center;
            column-gap: 1rem;
            row-gap: 0.45rem;
            transition: all 0.3s ease;
            border-left: 6px solid;
            min-height: 120px;
            height: 100%;
        }

        .summary-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 14px 28px rgba(15, 23, 42, 0.12);
        }

        .summary-card.pending {
            border-left-color: #ffc107;
        }

        .summary-card.approved {
            border-left-color: #28a745;
        }

        .summary-card.rejected {
            border-left-color: #dc3545;
        }

        .summary-card.total {
            border-left-color: #8b0000;
        }

        .summary-icon {
            width: 54px;
            height: 54px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            background: #ffffff;
            border: 2px solid transparent;
            justify-self: center;
            grid-row: 1 / span 2;
        }

        .summary-card.pending .summary-icon {
            border-color: #ffc107;
            color: #b86a00;
        }

        .summary-card.approved .summary-icon {
            border-color: #28a745;
            color: #1d7a34;
        }

        .summary-card.rejected .summary-icon {
            border-color: #dc3545;
            color: #b02a37;
        }

        .summary-card.total .summary-icon {
            border-color: #8b0000;
            color: #8b0000;
        }

        .summary-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-width: 0;
            gap: 0.15rem;
        }

        .summary-number {
            font-size: 2.1rem;
            font-weight: 700;
            color: #333;
            margin-bottom: 0.1rem;
            line-height: 1;
        }

        .summary-label {
            font-size: 0.95rem;
            color: #6b7280;
            font-weight: 600;
            line-height: 1.2;
            min-height: 2.4em;
        }

        .summary-status {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.45rem 0.9rem;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 600;
            white-space: nowrap;
            align-self: center;
            justify-self: start;
            grid-column: 2;
            min-width: 120px;
            justify-content: center;
        }

        @media (max-width: 1200px) {
            .summary-cards {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 768px) {
            .summary-cards {
                grid-template-columns: 1fr;
            }
        }

        .pending-status {
            background: #fff7e0;
            color: #856404;
        }

        .approved-status {
            background: #e8f5ee;
            color: #155724;
        }

        .rejected-status {
            background: #fdebec;
            color: #721c24;
        }

        .total-status {
            background: #f4e7ea;
            color: #8b0000;
        }

        .loan-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        .loan-table th,
        .loan-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }

        .loan-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #495057;
        }

        .loan-table tr:hover {
            background: #f8f9fa;
        }

        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }

        .btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 500;
            transition: all 0.3s;
        }

        .btn-approve {
            background: #28a745;
            color: white;
        }

        .btn-approve:hover {
            background: #218838;
        }

        .btn-reject {
            background: #dc3545;
            color: white;
        }

        .btn-reject:hover {
            background: #c82333;
        }

        .confirm-modal-overlay {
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

        .confirm-modal-overlay.active {
            display: flex;
        }

        .confirm-modal {
            background: #ffffff;
            border-radius: 16px;
            width: min(420px, 95vw);
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.25);
            border: 1px solid rgba(0, 0, 0, 0.06);
            overflow: hidden;
        }

        .confirm-modal-header {
            padding: 1rem 1.25rem;
            background: linear-gradient(135deg, #8b0000 0%, #dc143c 100%);
            color: #fff;
            display: flex;
            align-items: center;
            gap: 0.6rem;
            font-weight: 600;
        }

        .confirm-modal-body {
            padding: 1.25rem;
            color: #374151;
            font-size: 0.95rem;
        }

        .confirm-modal-actions {
            padding: 1rem 1.25rem 1.25rem;
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
        }

        .confirm-btn {
            border: none;
            border-radius: 10px;
            padding: 0.55rem 1.2rem;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .confirm-btn-primary {
            background: #8b0000;
            color: #fff;
            box-shadow: 0 8px 18px rgba(139, 0, 0, 0.25);
        }

        .confirm-btn-secondary {
            background: #f3f4f6;
            color: #374151;
        }

        .confirm-btn:hover {
            transform: translateY(-1px);
        }

        .confirm-modal textarea {
            width: 100%;
            min-height: 90px;
            margin-top: 0.75rem;
            padding: 0.65rem 0.75rem;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            font-size: 0.9rem;
            resize: vertical;
        }

        .btn-info {
            background: #17a2b8;
            color: white;
        }

        .btn-info:hover {
            background: #138496;
        }

        .loan-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .loan-stats .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            text-align: center;
            border-left: 4px solid #8b0000;
        }

        .loan-stats .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #333;
            margin-bottom: 0.5rem;
        }

        .loan-stats .stat-label {
            color: #666;
            font-size: 0.9rem;
            font-weight: 500;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
        }

        .modal-content {
            background-color: white;
            margin: 3% auto;
            padding: 0;
            border-radius: 15px;
            width: 90%;
            max-width: 1200px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .modal-header {
            background: linear-gradient(135deg, #8b0000 0%, #dc143c 100%);
            color: white;
            padding: 1.1rem 1.4rem;
            border-radius: 15px 15px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h3 {
            margin: 0;
            font-size: 1.1rem;
        }

        .close {
            color: white;
            font-size: 24px;
            font-weight: bold;
            cursor: pointer;
            line-height: 1;
        }

        .close:hover {
            opacity: 0.7;
        }

        .modal-body {
            padding: 1.2rem 1.4rem 1.5rem;
            max-height: none;
            overflow-y: visible;
        }

        .loan-detail-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.85rem;
        }

        .detail-section {
            background: #f8f9fa;
            border-radius: 12px;
            border: 1px solid #eceff3;
            padding: 0.8rem 1rem;
        }

        .detail-section h4 {
            margin: 0 0 0.75rem;
            font-size: 0.85rem;
            color: #8b0000;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .detail-list {
            display: grid;
            gap: 0.45rem;
        }

        .detail-row {
            display: grid;
            grid-template-columns: 130px 1fr;
            gap: 0.45rem;
            align-items: start;
            font-size: 0.85rem;
        }

        .detail-label {
            color: #555;
            font-weight: 600;
        }

        .detail-value {
            color: #333;
            font-weight: 500;
        }

        .detail-value strong {
            color: #8b0000;
        }

        @media (max-width: 900px) {
            .loan-detail-grid {
                grid-template-columns: 1fr;
            }

            .detail-row {
                grid-template-columns: 1fr;
            }
        }

        .success {
            background: #d4edda;
            color: #155724;
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1rem;
            border: 1px solid #c3e6cb;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1rem;
            border: 1px solid #f5c6cb;
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #dee2e6;
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="welcome-message">
            <div class="welcome-block">
                <div class="welcome-title">Welcome back, <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong>! 👋</div>
                <div class="welcome-meta">
                    <span class="meta-pill"><i class="fas fa-id-badge"></i> <?php echo $role_label; ?></span>
                    <span><i class="fas fa-calendar-check"></i> <?php echo date('M d, Y'); ?></span>
                    <span><i class="fas fa-clipboard-check"></i> Loan Applications</span>
                    <span><i class="fas fa-shield-alt"></i> <?php echo $access_label; ?></span>
                </div>
            </div>
        </div>
        <div class="nav-icons">
            <?php include __DIR__ . '/notifications.php'; ?>
            <div class="profile-icon" title="Profile" onclick="toggleProfileDropdown()">
                <?php if ($profile_photo_exists): ?>
                    <img src="<?php echo htmlspecialchars($profile_photo); ?>" alt="Profile Photo">
                <?php else: ?>
                    <span class="profile-initial"><?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?></span>
                <?php endif; ?>
                <div class="status-indicator"></div>
                <div class="profile-dropdown" id="profileDropdown">
                    <div class="dropdown-header">
                        <div class="dropdown-user-info">
                            <div class="dropdown-user-avatar">
                                <?php if ($profile_photo_exists): ?>
                                    <img src="<?php echo htmlspecialchars($profile_photo); ?>" alt="Profile Photo">
                                <?php else: ?>
                                    <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
                                <?php endif; ?>
                            </div>
                            <div class="dropdown-user-details">
                                <div class="dropdown-user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></div>
                                <div class="dropdown-user-email"><?php echo htmlspecialchars($_SESSION['email'] ?? ''); ?></div>
                                <div class="dropdown-user-email">DepEd ID: <?php echo htmlspecialchars($_SESSION['deped_id'] ?? 'Not set'); ?></div>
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
                        <span class="sidebar-icon"><i class="fas fa-tachometer-alt"></i></span>
                        <?php echo $dashboard_label; ?>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a href="loan_applications.php" class="sidebar-link active">
                        <span class="sidebar-icon"><i class="fas fa-clipboard-list"></i></span>
                        Loan Applications
                        <?php if ($pending_loans_count > 0): ?>
                            <span class="sidebar-badge"><?php echo $pending_loans_count; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="sidebar-item">
                    <a href="all_loans.php" class="sidebar-link">
                        <span class="sidebar-icon"><i class="fas fa-file-invoice-dollar"></i></span>
                        All Loans
                    </a>
                </li>
                <?php if ($is_admin): ?>
                    <li class="sidebar-item">
                        <a href="manage_users.php" class="sidebar-link">
                            <span class="sidebar-icon"><i class="fas fa-users"></i></span>
                            Manage Users
                        </a>
                    </li>
                    <li class="sidebar-item">
                        <a href="audit_trail.php" class="sidebar-link">
                            <span class="sidebar-icon"><i class="fas fa-user-shield"></i></span>
                            Audit Trail
                        </a>
                    </li>
                <?php elseif ($is_accounting): ?>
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
            </ul>
            
        </aside>

        <main class="main-content">
            <?php if (!empty($success)): ?>
                <div class="success"><?php echo $success; ?></div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="error"><?php echo $error; ?></div>
            <?php endif; ?>

            <!-- Summary Cards Section -->
            <div class="summary-cards">
                <div class="summary-card pending">
                    <div class="summary-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="summary-content">
                        <div class="summary-number"><?php echo count($pending_loans); ?></div>
                        <div class="summary-label">Pending Applications</div>
                    </div>
                    <div class="summary-status pending-status">
                        <i class="fas fa-exclamation-circle"></i>
                        <span>For Review</span>
                    </div>
                </div>

                <div class="summary-card approved">
                    <div class="summary-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="summary-content">
                        <div class="summary-number"><?php echo count(array_filter($all_loans, fn($loan) => $loan['status'] == 'approved')); ?></div>
                        <div class="summary-label">Approved Applications</div>
                    </div>
                    <div class="summary-status approved-status">
                        <i class="fas fa-check"></i>
                        <span>Completed</span>
                    </div>
                </div>

                <div class="summary-card rejected">
                    <div class="summary-icon">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <div class="summary-content">
                        <div class="summary-number"><?php echo count(array_filter($all_loans, fn($loan) => $loan['status'] == 'rejected')); ?></div>
                        <div class="summary-label">Rejected Applications</div>
                    </div>
                    <div class="summary-status rejected-status">
                        <i class="fas fa-times"></i>
                        <span>Declined</span>
                    </div>
                </div>

                <div class="summary-card total">
                    <div class="summary-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <div class="summary-content">
                        <div class="summary-number"><?php echo count($all_loans); ?></div>
                        <div class="summary-label">Total Applications</div>
                    </div>
                    <div class="summary-status total-status">
                        <i class="fas fa-chart-bar"></i>
                        <span>All Time</span>
                    </div>
                </div>
            </div>

            <!-- Pending Applications Section -->
            <div class="content-section">
                <h2 class="section-title">
                    <i class="fas fa-clock"></i>
                    Pending Loan Applications
                    <span class="section-badge"><?php echo count($pending_loans); ?></span>
                </h2>

                <?php if (empty($pending_loans)): ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <h3>No Pending Applications</h3>
                        <p>There are currently no pending loan applications to review.</p>
                    </div>
                <?php else: ?>
                    <table class="loan-table">
                        <thead>
                            <tr>
                                <th>Application Date</th>
                                <th>Applicant</th>
                                <th>Email</th>
                                <th>Loan Amount</th>
                                <th>Term</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_loans as $loan): ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($loan['application_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($loan['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($loan['email']); ?></td>
                                    <td>₱<?php echo number_format($loan['loan_amount'], 2); ?></td>
                                    <td><?php echo $loan['loan_term']; ?> months</td>
                                    <td><span class="status-badge status-pending">Pending</span></td>
                                    <td>
                                        <div class="action-buttons">
                                            <button class="btn btn-info" onclick="viewLoanInfo(<?php echo $loan['id']; ?>)">
                                                <i class="fas fa-eye"></i> View
                                            </button>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="loan_id" value="<?php echo $loan['id']; ?>">
                                                <input type="hidden" name="action" value="approve">
                                                <input type="hidden" name="action_comment" class="action-comment" value="">
                                                <button type="button" class="btn btn-approve" data-confirm="Approve this loan application?" data-confirm-title="Approve Application">
                                                    <i class="fas fa-check"></i> Approve
                                                </button>
                                            </form>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="loan_id" value="<?php echo $loan['id']; ?>">
                                                <input type="hidden" name="action" value="reject">
                                                <input type="hidden" name="action_comment" class="action-comment" value="">
                                                <button type="button" class="btn btn-reject" data-confirm="Reject this loan application?" data-confirm-title="Reject Application">
                                                    <i class="fas fa-times"></i> Reject
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Completed Applications Section -->
            <div class="content-section">
                <h2 class="section-title">
                    <i class="fas fa-check-circle"></i>
                    Completed Applications
                    <span class="section-badge"><?php echo count($completed_loans); ?></span>
                </h2>

                <?php if (empty($completed_loans)): ?>
                    <div class="empty-state">
                        <i class="fas fa-history"></i>
                        <h3>No Completed Applications</h3>
                        <p>There are no approved or rejected loan applications yet.</p>
                    </div>
                <?php else: ?>
                    <table class="loan-table">
                        <thead>
                            <tr>
                                <th>Application Date</th>
                                <th>Applicant</th>
                                <th>Email</th>
                                <th>Loan Amount</th>
                                <th>Term</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($completed_loans as $loan): ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($loan['application_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($loan['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($loan['email']); ?></td>
                                    <td>₱<?php echo number_format($loan['loan_amount'], 2); ?></td>
                                    <td><?php echo $loan['loan_term']; ?> months</td>
                                    <td>
                                        <?php
                                        $statusClass = '';
                                        switch($loan['status']) {
                                            case 'approved': $statusClass = 'status-approved'; break;
                                            case 'rejected': $statusClass = 'status-rejected'; break;
                                        }
                                        ?>
                                        <span class="status-badge <?php echo $statusClass; ?>">
                                            <?php echo ucfirst($loan['status']); ?>
                                        </span>
                                        <?php if (!empty($loan['reviewed_by_name'])): ?>
                                            <div style="margin-top: 4px; font-size: 0.78rem; color: #666;">
                                                By <?php echo htmlspecialchars($loan['reviewed_by_name']); ?>
                                                (<?php echo htmlspecialchars(ucfirst($loan['reviewed_by_role'] ?? '')); ?>)
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button class="btn btn-info" onclick="viewLoanInfo(<?php echo $loan['id']; ?>)">
                                                <i class="fas fa-eye"></i> View Info
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Loan Information Modal -->
            <div id="loanModal" class="modal">
                <div class="modal-content">
                    <div class="modal-header">
                        <h3>Loan Application Details</h3>
                        <span class="close" onclick="closeModal()">&times;</span>
                    </div>
                    <div class="modal-body" id="loanDetails">
                        <!-- Loan details will be loaded here -->
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        function viewLoanInfo(loanId) {
            // Fetch loan details via AJAX
            fetch(`get_loan_details.php?id=${loanId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const details = data.loan;
                        const detailsHtml = `
                            <div class="loan-detail-grid">
                                <div class="detail-section">
                                    <h4><i class="fas fa-user"></i> Applicant Info</h4>
                                    <div class="detail-list">
                                        <div class="detail-row">
                                            <div class="detail-label">Name</div>
                                            <div class="detail-value"><strong>${details.full_name}</strong></div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Email</div>
                                            <div class="detail-value">${details.email}</div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Application Date</div>
                                            <div class="detail-value">${new Date(details.application_date).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' })}</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="detail-section">
                                    <h4><i class="fas fa-file-contract"></i> Loan Details</h4>
                                    <div class="detail-list">
                                        <div class="detail-row">
                                            <div class="detail-label">Loan Amount</div>
                                            <div class="detail-value"><strong>₱${parseFloat(details.loan_amount).toLocaleString('en-PH', {minimumFractionDigits: 2})}</strong></div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Loan Purpose</div>
                                            <div class="detail-value">${details.loan_purpose}</div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Loan Term</div>
                                            <div class="detail-value">${details.loan_term} months</div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Net Pay</div>
                                            <div class="detail-value">₱${parseFloat(details.net_pay).toLocaleString('en-PH', {minimumFractionDigits: 2})}</div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Monthly Payment</div>
                                            <div class="detail-value"><strong>₱${parseFloat(details.monthly_payment).toLocaleString('en-PH', {minimumFractionDigits: 2})}</strong></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="detail-section">
                                    <h4><i class="fas fa-user-tie"></i> Co-Maker Info</h4>
                                    <div class="detail-list">
                                        <div class="detail-row">
                                            <div class="detail-label">Name</div>
                                            <div class="detail-value"><strong>${details.co_maker_full_name}</strong></div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Position</div>
                                            <div class="detail-value">${details.co_maker_position}</div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Assignment</div>
                                            <div class="detail-value">${details.co_maker_school_assignment}</div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Employment Status</div>
                                            <div class="detail-value">${details.co_maker_employment_status}</div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Net Pay</div>
                                            <div class="detail-value">₱${parseFloat(details.co_maker_net_pay).toLocaleString('en-PH', {minimumFractionDigits: 2})}</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="detail-section">
                                    <h4><i class="fas fa-file-upload"></i> Payslips</h4>
                                    <div class="detail-list">
                                        <div class="detail-row">
                                            <div class="detail-label">Borrower Payslip</div>
                                            <div class="detail-value">
                                                ${details.payslip_filename ? `<a href="download_payslip.php?id=${details.id}" class="view-btn" target="_blank"><i class="fas fa-file-download"></i> View Payslip</a>` : 'Not available'}
                                            </div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Co-Maker Payslip</div>
                                            <div class="detail-value">
                                                ${details.co_maker_payslip_filename ? `<a href="download_payslip.php?id=${details.id}&type=co_maker" class="view-btn" target="_blank"><i class="fas fa-file-download"></i> View Payslip</a>` : 'Not available'}
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="detail-section">
                                    <h4><i class="fas fa-calculator"></i> Totals</h4>
                                    <div class="detail-list">
                                        <div class="detail-row">
                                            <div class="detail-label">Total Amount</div>
                                            <div class="detail-value"><strong>₱${parseFloat(details.total_amount).toLocaleString('en-PH', {minimumFractionDigits: 2})}</strong></div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Total Interest</div>
                                            <div class="detail-value">₱${parseFloat(details.total_interest).toLocaleString('en-PH', {minimumFractionDigits: 2})}</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="detail-section">
                                    <h4><i class="fas fa-check-circle"></i> Review Status</h4>
                                    <div class="detail-list">
                                        <div class="detail-row">
                                            <div class="detail-label">Reviewed By</div>
                                            <div class="detail-value">${details.reviewed_by_name ? `${details.reviewed_by_name} (${details.reviewed_by_role || 'N/A'})` : 'Not reviewed yet'}</div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Reviewed At</div>
                                            <div class="detail-value">${details.reviewed_at ? new Date(details.reviewed_at).toLocaleString() : 'N/A'}</div>
                                        </div>
                                        <div class="detail-row">
                                            <div class="detail-label">Status</div>
                                            <div class="detail-value">
                                                <span class="status-badge status-${details.status}">
                                                    <i class="fas fa-${details.status === 'pending' ? 'clock' : (details.status === 'approved' ? 'check-circle' : 'times-circle')}"></i>
                                                    ${details.status.charAt(0).toUpperCase() + details.status.slice(1)}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `;
                        document.getElementById('loanDetails').innerHTML = detailsHtml;
                        document.getElementById('loanModal').style.display = 'block';
                    } else {
                        alert('Error loading loan details');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error loading loan details');
                });
        }

        function closeModal() {
            document.getElementById('loanModal').style.display = 'none';
        }

        // Close modal when clicking outside of it
        window.onclick = function(event) {
            const modal = document.getElementById('loanModal');
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        }
    </script>

    <div id="profileModalOverlay" class="profile-modal-overlay">
        <div class="profile-modal-content">
            <iframe id="profileModalFrame" src="" title="Profile Settings"></iframe>
        </div>
    </div>

    <div id="confirmModalOverlay" class="confirm-modal-overlay" aria-hidden="true">
        <div class="confirm-modal" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
            <div class="confirm-modal-header">
                <i class="fas fa-exclamation-circle"></i>
                <span id="confirmModalTitle">Confirm Action</span>
            </div>
            <div class="confirm-modal-body" id="confirmModalMessage">
                Are you sure you want to proceed?
                <textarea id="confirmModalComment" placeholder="Add comment (optional)"></textarea>
            </div>
            <div class="confirm-modal-actions">
                <button type="button" class="confirm-btn confirm-btn-secondary" id="confirmModalCancel">Cancel</button>
                <button type="button" class="confirm-btn confirm-btn-primary" id="confirmModalOk">Confirm</button>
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

        let pendingConfirmForm = null;
        const confirmOverlay = document.getElementById('confirmModalOverlay');
        const confirmTitle = document.getElementById('confirmModalTitle');
        const confirmMessage = document.getElementById('confirmModalMessage');
        const confirmComment = document.getElementById('confirmModalComment');

        function openConfirmModal(message, title, form) {
            confirmTitle.textContent = title || 'Confirm Action';
            confirmMessage.childNodes[0].textContent = message || 'Are you sure you want to proceed?';
            confirmComment.value = '';
            pendingConfirmForm = form;
            confirmOverlay.classList.add('active');
            confirmOverlay.setAttribute('aria-hidden', 'false');
        }

        function closeConfirmModal() {
            pendingConfirmForm = null;
            confirmOverlay.classList.remove('active');
            confirmOverlay.setAttribute('aria-hidden', 'true');
        }

        document.querySelectorAll('button[data-confirm]').forEach((button) => {
            button.addEventListener('click', (event) => {
                event.preventDefault();
                const message = button.getAttribute('data-confirm');
                const title = button.getAttribute('data-confirm-title');
                const form = button.closest('form');
                if (form) {
                    openConfirmModal(message, title, form);
                }
            });
        });

        document.getElementById('confirmModalCancel').addEventListener('click', closeConfirmModal);
        document.getElementById('confirmModalOk').addEventListener('click', () => {
            if (pendingConfirmForm) {
                const commentInput = pendingConfirmForm.querySelector('.action-comment');
                if (commentInput) {
                    commentInput.value = confirmComment.value.trim();
                }
                pendingConfirmForm.submit();
            }
            closeConfirmModal();
        });

        confirmOverlay.addEventListener('click', (event) => {
            if (event.target === confirmOverlay) {
                closeConfirmModal();
            }
        });
    </script>
</body>
</html>
