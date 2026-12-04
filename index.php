<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require_once 'config.php';

$isAdmin = ($_SESSION['role'] === 'Admin');
$page = $_GET['page'] ?? 'dashboard';

// ভাউচার সেভ করার হেল্পার ফাংশন
function saveVoucher($pdo, $vId, $bn, $en, $party, $phone, $rows, $total, $paid, $due, $curr = 'SAR') {
    $stmt = $pdo->prepare("INSERT INTO vouchers (voucher_id, voucher_type_bn, voucher_type_en, party_name, party_phone, details_json, total_amount, paid_amount, due_amount, currency) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$vId, $bn, $en, $party, $phone ?: '-', json_encode($rows, JSON_UNESCAPED_UNICODE), $total, $paid, $due, $curr]);
}

// ==================== FORM SUBMISSIONS ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $today = date('Y-m-d');

    // ১. CASH IN
    if ($action === 'cash_in') {
        $mod = $_POST['module'];
        $party = ($mod === 'Customer_Due_Pay') ? $_POST['customer_name'] : 'Owner / Balance Load';
        $wallet = $_POST['wallet'];
        $amt = floatval($_POST['amount']);
        $note = $_POST['note'];

        $trxId = recordLedger($pdo, 'IN', $mod, '-', $party, $wallet, $amt, $note);
        $remDue = 0;
        if ($mod === 'Customer_Due_Pay' && !empty($party)) {
            updatePartyBalance($pdo, $party, '', 'Customer', 0, $amt);
            $stmtD = $pdo->prepare("SELECT current_due FROM parties WHERE name = ? AND role = 'Customer'");
            $stmtD->execute([$party]);
            $remDue = floatval($stmtD->fetchColumn());
        }

        $rows = [
            ['label' => 'বিবরণ / Description', 'val' => ($mod === 'Customer_Due_Pay' ? 'বকেয়া টাকা জমা (Due Collection)' : 'ক্যাশ ইন / ব্যালেন্স লোড')],
            ['label' => 'নোট / Note', 'val' => $note ?: 'N/A'],
            ['label' => 'ওয়ালেট / Wallet', 'val' => $wallet]
        ];
        saveVoucher($pdo, $trxId, 'টাকা জমার রসিদ', 'MONEY RECEIPT / CASH IN', $party, '-', $rows, ($amt + $remDue), $amt, $remDue);
        header("Location: voucher.php?id=$trxId");
        exit;
    }

    // ২. EXPENSE
    if ($action === 'expense') {
        $mod = $_POST['module'];
        $party = ($mod === 'Supplier_Due_Pay') ? $_POST['supplier_name'] : 'Shop Expense';
        $wallet = $_POST['wallet'];
        $amt = floatval($_POST['amount']);
        $note = $_POST['note'];

        $trxId = recordLedger($pdo, 'OUT', $mod, '-', $party, $wallet, $amt, $note);
        if ($mod === 'Supplier_Due_Pay' && !empty($party)) {
            updatePartyBalance($pdo, $party, '', 'Supplier', 0, $amt);
        }

        $rows = [
            ['label' => 'খরচের ধরন / Expense Type', 'val' => ($mod === 'Supplier_Due_Pay' ? 'কোম্পানি ডিউ বিল পরিশোধ' : 'সাধারণ দোকান খরচ')],
            ['label' => 'বিবরণ / Note', 'val' => $note ?: 'N/A'],
            ['label' => 'ওয়ালেট / Wallet', 'val' => $wallet]
        ];
        saveVoucher($pdo, $trxId, 'খরচ / পেমেন্ট ভাউচার', 'PAYMENT / EXPENSE VOUCHER', $party, '-', $rows, $amt, $amt, 0);
        header("Location: voucher.php?id=$trxId");
        exit;
    }

    // ৩. AIR TICKET
    if ($action === 'save_ticket') {
        $tktId = 'TKT-' . rand(1000, 9999);
        $cust = $_POST['customer']; $phone = $_POST['phone'];
        $air = $_POST['airline']; $pnr = $_POST['pnr']; $sup = $_POST['supplier'];
        $buy = floatval($_POST['buy_price']); $sell = floatval($_POST['sell_price']); $paid = floatval($_POST['paid_amount']);
        $due = $sell - $paid; $profit = $sell - $buy; $wallet = $_POST['wallet'];

        $stmt = $pdo->prepare("INSERT INTO tickets VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$tktId, $today, $cust, $phone, $air, $pnr, $sup, $buy, $sell, $paid, $due, $profit]);

        updatePartyBalance($pdo, $cust, $phone, 'Customer', $sell, $paid);
        updatePartyBalance($pdo, $sup, '', 'Supplier', $buy, 0);
        if ($paid > 0) recordLedger($pdo, 'IN', 'Ticket_Sale', $tktId, $cust, $wallet, $paid, "$air ($pnr)");

        $rows = [
            ['label' => 'এয়ারলাইন্স / Airline', 'val' => $air],
            ['label' => 'পিএনআর / PNR Number', 'val' => $pnr],
            ['label' => 'পেমেন্ট মাধ্যম / Wallet', 'val' => $wallet]
        ];
        saveVoucher($pdo, $tktId, 'এয়ার টিকিট ভাউচার', 'AIR TICKET VOUCHER', $cust, $phone, $rows, $sell, $paid, $due);
        header("Location: voucher.php?id=$tktId");
        exit;
    }

    // ৪. HAND-CARRY CARGO
    if ($action === 'save_cargo') {
        $crgId = 'CRG-' . rand(1000, 9999);
        $sender = $_POST['sender']; $sPhone = $_POST['sender_phone'];
        $rec = $_POST['receiver_bd']; $rPhone = $_POST['receiver_phone']; $addr = $_POST['address_bd'];
        $items = trim($_POST['items_list']);
        $wt = floatval($_POST['weight']); $charge = floatval($_POST['charge']); $paid = floatval($_POST['paid']);
        $due = $charge - $paid; $carrier = trim($_POST['carrier']); $wallet = $_POST['wallet'];
        $status = $carrier ? 'With Carrier' : 'In Shop';

        $stmt = $pdo->prepare("INSERT INTO cargo VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$crgId, $today, $sender, $sPhone, $rec, $rPhone, $addr, $items, $wt, $charge, $paid, $due, $carrier ?: 'Not Assigned', $status]);

        updatePartyBalance($pdo, $sender, $sPhone, 'Customer', $charge, $paid);
        if ($paid > 0) recordLedger($pdo, 'IN', 'Cargo_Booking', $crgId, $sender, $wallet, $paid, "Cargo {$wt}KG to $rec");

        $rows = [
            ['label' => 'প্রাপক (BD) / Receiver', 'val' => "$rec ($rPhone)"],
            ['label' => 'ঠিকানা / BD Address', 'val' => $addr],
            ['label' => 'মালামালের তালিকা / Packing List', 'val' => $items ?: 'Standard Personal Goods'],
            ['label' => 'ওজন ও ক্যারিয়ার / Weight & Carrier', 'val' => "{$wt} KG | Carrier: " . ($carrier ?: 'Shop Stock')]
        ];
        saveVoucher($pdo, $crgId, 'হ্যান্ড-ক্যারি কার্গো ভাউচার', 'HAND-CARRY CARGO VOUCHER', $sender, $sPhone, $rows, $charge, $paid, $due);
        header("Location: voucher.php?id=$crgId");
        exit;
    }

    // ৪.১ CARGO STATUS UPDATE
    if ($action === 'update_cargo_status') {
        $cid = $_POST['cargo_id'];
        $st = $_POST['status'];
        $car = trim($_POST['carrier_name']);
        $stmt = $pdo->prepare("UPDATE cargo SET status = ?, carrier_name = ? WHERE cargo_id = ?");
        $stmt->execute([$st, $car, $cid]);
        header("Location: index.php?page=cargo&msg=Cargo+Status+Updated");
        exit;
    }

    // ৫. REMITTANCE
    if ($action === 'save_remit') {
        $remId = 'REM-' . rand(1000, 9999);
        $sender = $_POST['sender']; $phone = $_POST['phone'];
        $sar = floatval($_POST['sar']); $rate = floatval($_POST['rate']); $bdt = $sar * $rate;
        $method = $_POST['method']; $accNum = $_POST['account_number'];
        $profit = floatval($_POST['profit']); $wallet = $_POST['wallet'];

        $bankInfo = null;
        if ($method === 'Bank') {
            $bankInfo = "A/C Name: " . trim($_POST['bank_acc_name']) . " | Bank: " . trim($_POST['bank_name']) . " | Branch: " . trim($_POST['bank_branch']);
        }

        $stmt = $pdo->prepare("INSERT INTO remittance VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Sent', ?)");
        $stmt->execute([$remId, $today, $sender, $phone, $sar, $rate, $bdt, $method, $accNum, $bankInfo, $profit]);
        recordLedger($pdo, 'IN', 'Remittance_SAR', $remId, $sender, $wallet, $sar, "$method: $accNum (" . number_format($bdt, 0) . " BDT)");

        $rows = [
            ['label' => 'মাধ্যম / Method', 'val' => $method],
            ['label' => 'নম্বর / Account No', 'val' => $accNum],
            ['label' => 'রেট ও টাকা / Rate & BDT', 'val' => "$sar SAR × $rate = " . number_format($bdt, 2) . " BDT"]
        ];
        if ($bankInfo) $rows[] = ['label' => 'ব্যাংক তথ্য / Bank Details', 'val' => $bankInfo];

        saveVoucher($pdo, $remId, 'মানি ট্রান্সফার ভাউচার', 'REMITTANCE VOUCHER', $sender, $phone, $rows, $sar, $sar, 0);
        header("Location: voucher.php?id=$remId");
        exit;
    }

    // ৬. OTHER SERVICES
    if ($action === 'save_service') {
        $srvId = 'SRV-' . rand(1000, 9999);
        $sName = $_POST['service_name']; $cust = $_POST['customer']; $phone = $_POST['phone'];
        $charge = floatval($_POST['charge']); $paid = floatval($_POST['paid']); $due = $charge - $paid;
        $wallet = $_POST['wallet'];

        $stmt = $pdo->prepare("INSERT INTO services VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$srvId, $today, $cust, $phone, $sName, $charge, $paid, $due]);

        if ($due > 0) updatePartyBalance($pdo, $cust, $phone, 'Customer', $charge, $paid);
        if ($paid > 0) recordLedger($pdo, 'IN', 'Custom_Service', $srvId, $cust, $wallet, $paid, $sName);

        $rows = [
            ['label' => 'সার্ভিসের নাম / Service Name', 'val' => $sName],
            ['label' => 'পেমেন্ট মাধ্যম / Wallet', 'val' => $wallet]
        ];
        saveVoucher($pdo, $srvId, 'সার্ভিস পেমেন্ট ভাউচার', 'SERVICE PAYMENT RECEIPT', $cust, $phone, $rows, $charge, $paid, $due);
        header("Location: voucher.php?id=$srvId");
        exit;
    }

    // ৭. HAOLAT
    if ($action === 'save_haolat') {
        $hltId = 'HLT-' . rand(1000, 9999);
        $dir = $_POST['direction']; $person = $_POST['person']; $phone = $_POST['phone'];
        $amt = floatval($_POST['amount']); $wallet = $_POST['wallet']; $note = $_POST['note'];

        $stmt = $pdo->prepare("INSERT INTO haolat VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)");
        $stmt->execute([$hltId, $today, $person, $phone, $dir, $amt, $amt, $note]);
        recordLedger($pdo, ($dir === 'Taken' ? 'IN' : 'OUT'), "Haolat_$dir", $hltId, $person, $wallet, $amt, $note);

        $rows = [
            ['label' => 'ধরন / Type', 'val' => ($dir === 'Given' ? 'হাওলাত দেওয়া হয়েছে (Given)' : 'হাওলাত নেওয়া হয়েছে (Taken)')],
            ['label' => 'নোট / Note', 'val' => $note ?: 'N/A']
        ];
        saveVoucher($pdo, $hltId, 'হাওলাত ভাউচার', 'HAOLAT / LOAN VOUCHER', $person, $phone, $rows, $amt, $amt, 0);
        header("Location: voucher.php?id=$hltId");
        exit;
    }
}

// ==================== FETCH DATA ====================
$wallets = ['Shop Cash' => 0, 'Bank / Mada' => 0, 'BD Agent' => 0];
$wQuery = $pdo->query("SELECT wallet, SUM(cash_in - cash_out) as bal FROM master_ledger GROUP BY wallet");
foreach ($wQuery as $row) { $wallets[$row['wallet']] = floatval($row['bal']); }
$totalSaudi = $wallets['Shop Cash'] + $wallets['Bank / Mada'];

$tktStats = $pdo->query("SELECT COUNT(*) as cnt, COALESCE(SUM(sell_price),0) as sales, COALESCE(SUM(profit),0) as profit FROM tickets")->fetch();
$supDueTotal = $pdo->query("SELECT COALESCE(SUM(current_due),0) FROM parties WHERE role='Supplier'")->fetchColumn();
$custDueTotal = $pdo->query("SELECT COALESCE(SUM(current_due),0) FROM parties WHERE role='Customer'")->fetchColumn();
$crgShop = $pdo->query("SELECT COUNT(*) FROM cargo WHERE status='In Shop'")->fetchColumn();
$crgTransit = $pdo->query("SELECT COUNT(*) FROM cargo WHERE status='With Carrier'")->fetchColumn();
$remStats = $pdo->query("SELECT COALESCE(SUM(sar_amount),0) as sar, COALESCE(SUM(profit_sar),0) as profit FROM remittance")->fetch();
$srvStats = $pdo->query("SELECT COUNT(*) as cnt, COALESCE(SUM(charge),0) as total FROM services")->fetch();
$hltGiven = $pdo->query("SELECT COALESCE(SUM(balance),0) FROM haolat WHERE direction='Given'")->fetchColumn();
$hltTaken = $pdo->query("SELECT COALESCE(SUM(balance),0) FROM haolat WHERE direction='Taken'")->fetchColumn();

$dueCustomers = $pdo->query("SELECT * FROM parties WHERE role='Customer' AND current_due > 0 ORDER BY current_due DESC")->fetchAll();
$suppliers = $pdo->query("SELECT * FROM parties WHERE role='Supplier' ORDER BY current_due DESC")->fetchAll();
$allVouchers = $pdo->query("SELECT * FROM vouchers ORDER BY created_at DESC LIMIT 40")->fetchAll();
?>
<!DOCTYPE html>
<html lang="bn">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= SHOP_NAME ?> - Modern ERP</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root {
      --navy: #090e1a;
      --royal: #1e3a8a;
      --gold: #f59e0b;
      --glass-bg: rgba(255, 255, 255, 0.85);
      --glass-border: rgba(255, 255, 255, 0.6);
    }

    body {
      background: radial-gradient(circle at top right, #e0e7ff 0%, #f1f5f9 45%, #e2e8f0 100%);
      font-family: 'Plus Jakarta Sans', 'Hind Siliguri', sans-serif;
      overflow-x: hidden;
      min-height: 100vh;
    }

    /* Custom Cursor Follower */
    .cursor-glow {
      width: 28px;
      height: 28px;
      border: 2px solid rgba(245, 158, 11, 0.7);
      background: radial-gradient(circle, rgba(30, 58, 138, 0.25) 0%, transparent 70%);
      border-radius: 50%;
      position: fixed;
      pointer-events: none;
      transform: translate(-50%, -50%);
      transition: width 0.2s, height 0.2s, background 0.2s, transform 0.08s ease-out;
      z-index: 9999;
      box-shadow: 0 0 15px rgba(245, 158, 11, 0.4);
    }
    .cursor-glow.active-hover {
      width: 44px;
      height: 44px;
      border-color: #2563eb;
      background: radial-gradient(circle, rgba(245, 158, 11, 0.25) 0%, transparent 70%);
    }

    /* Glossy Sidebar */
    .sidebar {
      width: 270px;
      min-height: 100vh;
      background: linear-gradient(165deg, rgba(9, 14, 26, 0.96) 0%, rgba(30, 58, 138, 0.94) 100%);
      backdrop-filter: blur(16px);
      -webkit-backdrop-filter: blur(16px);
      color: #fff;
      position: fixed;
      top: 0; left: 0;
      z-index: 1000;
      box-shadow: 6px 0 30px rgba(15, 23, 42, 0.25);
      border-right: 1px solid rgba(255, 255, 255, 0.12);
      transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .sidebar-brand {
      padding: 20px 16px;
      background: linear-gradient(135deg, rgba(255,255,255,0.08), rgba(255,255,255,0.01));
      border-bottom: 2px solid rgba(245, 158, 11, 0.6);
      text-align: center;
    }

    /* Interactive Tabs with Hover & Glow */
    .nav-link-custom {
      display: flex;
      align-items: center;
      padding: 12px 18px;
      margin: 4px 12px;
      border-radius: 12px;
      color: #cbd5e1;
      text-decoration: none;
      font-weight: 600;
      font-size: 0.94rem;
      position: relative;
      overflow: hidden;
      transition: all 0.28s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .nav-link-custom i {
      width: 28px;
      font-size: 1.05rem;
      transition: transform 0.28s ease;
    }
    .nav-link-custom:hover {
      background: linear-gradient(90deg, rgba(255, 255, 255, 0.16) 0%, rgba(255, 255, 255, 0.04) 100%);
      color: #ffffff;
      transform: translateX(6px);
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
    }
    .nav-link-custom:hover i {
      transform: scale(1.2) rotate(-4deg);
      color: var(--gold);
    }
    .nav-link-custom.active {
      background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
      color: #090e1a;
      font-weight: 700;
      box-shadow: 0 6px 20px rgba(245, 158, 11, 0.45);
    }
    .nav-link-custom.active i { color: #090e1a; }

    .main-content {
      margin-left: 270px;
      padding: 22px;
      transition: all 0.35s ease;
    }

    /* Glossy Glass Topbar & Cards */
    .glossy-topbar {
      background: rgba(255, 255, 255, 0.82);
      backdrop-filter: blur(14px);
      -webkit-backdrop-filter: blur(14px);
      border: 1px solid var(--glass-border);
      border-radius: 16px;
      padding: 14px 22px;
      box-shadow: 0 8px 25px rgba(15, 23, 42, 0.06);
    }
    .card-box {
      background: var(--glass-bg);
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border: 1px solid var(--glass-border);
      border-radius: 16px;
      padding: 22px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
      margin-bottom: 22px;
      transition: transform 0.25s ease, box-shadow 0.25s ease;
    }
    .hover-lift:hover {
      transform: translateY(-5px);
      box-shadow: 0 14px 32px rgba(30, 58, 138, 0.14);
    }

    /* Glossy Wallet Cards */
    .stat-card {
      background: linear-gradient(145deg, #ffffff 0%, #f8fafc 100%);
      border-radius: 16px;
      padding: 18px;
      border: 1px solid rgba(226, 232, 240, 0.9);
      box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05);
      position: relative;
      overflow: hidden;
      transition: all 0.3s ease;
    }
    .stat-card::after {
      content: '';
      position: absolute;
      top: -50%; right: -50%;
      width: 100%; height: 100%;
      background: linear-gradient(45deg, transparent, rgba(255,255,255,0.6), transparent);
      transform: rotate(25deg);
      transition: 0.6s;
    }
    .stat-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 12px 28px rgba(30, 58, 138, 0.12);
    }

    /* Glossy Buttons & Click Ripple Effect */
    .btn-glossy {
      position: relative;
      overflow: hidden;
      border-radius: 10px;
      font-weight: 600;
      transition: all 0.25s ease;
      box-shadow: 0 4px 12px rgba(0,0,0,0.12);
    }
    .btn-glossy:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 18px rgba(0,0,0,0.18);
    }
    .btn-glossy:active {
      transform: scale(0.97);
    }
    .ripple-span {
      position: absolute;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.55);
      transform: scale(0);
      animation: ripple-anim 0.6s linear;
      pointer-events: none;
    }
    @keyframes ripple-anim {
      to { transform: scale(4); opacity: 0; }
    }

    /* Form Controls */
    .form-control, .form-select {
      border-radius: 10px;
      border: 1px solid #cbd5e1;
      padding: 10px 14px;
      transition: all 0.2s;
    }
    .form-control:focus, .form-select:focus {
      border-color: #2563eb;
      box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.15);
    }

    @media (max-width: 991px) {
      .sidebar { margin-left: -270px; }
      .sidebar.show { margin-left: 0; }
      .main-content { margin-left: 0; }
      .cursor-glow { display: none; }
    }
  </style>
</head>
<body>

<!-- Custom Cursor Element -->
<div class="cursor-glow" id="cursorGlow"></div>

<!-- ==================== GLOSSY SIDEBAR ==================== -->
<div class="sidebar" id="sidebarMenu">
  <div class="sidebar-brand">
    <div class="badge bg-warning text-dark mb-1 px-3 py-1 fw-bold">PREMIUM ERP</div>
    <h6 class="fw-bold text-white mb-1"><?= SHOP_NAME ?></h6>
    <small class="text-warning d-block fw-semibold"><?= SHOP_PROPRIETOR ?></small>
    <small class="text-light opacity-75"><i class="fas fa-phone me-1"></i><?= SHOP_PHONE ?></small>
  </div>

  <div class="mt-2">
    <a href="index.php?page=dashboard" class="nav-link-custom ripple-btn <?= $page=='dashboard'?'active':'' ?>">
      <i class="fas fa-chart-pie"></i> ড্যাশবোর্ড / Dashboard
    </a>
    <a href="index.php?page=cashbook" class="nav-link-custom ripple-btn <?= $page=='cashbook'?'active':'' ?>">
      <i class="fas fa-wallet"></i> জমা ও খরচ / Cash & Expense
    </a>
    <a href="index.php?page=tickets" class="nav-link-custom ripple-btn <?= $page=='tickets'?'active':'' ?>">
      <i class="fas fa-plane-departure"></i> এয়ার টিকিটিং / Air Tickets
    </a>
    <a href="index.php?page=cargo" class="nav-link-custom ripple-btn <?= $page=='cargo'?'active':'' ?>">
      <i class="fas fa-box-open"></i> হ্যান্ড-ক্যারি কার্গো / Cargo
    </a>
    <a href="index.php?page=remittance" class="nav-link-custom ripple-btn <?= $page=='remittance'?'active':'' ?>">
      <i class="fas fa-money-bill-transfer"></i> রেমিট্যান্স / Money Transfer
    </a>
    <a href="index.php?page=services" class="nav-link-custom ripple-btn <?= $page=='services'?'active':'' ?>">
      <i class="fas fa-id-card"></i> আদার সার্ভিস / Other Services
    </a>
    <a href="index.php?page=dues" class="nav-link-custom ripple-btn <?= $page=='dues'?'active':'' ?>">
      <i class="fas fa-user-clock"></i> বকেয়া ও রিমাইন্ডার / Dues
    </a>
    <a href="index.php?page=haolat" class="nav-link-custom ripple-btn <?= $page=='haolat'?'active':'' ?>">
      <i class="fas fa-handshake"></i> হাওলাত / Haolat Ledger
    </a>
    <a href="index.php?page=vouchers" class="nav-link-custom ripple-btn <?= $page=='vouchers'?'active':'' ?>">
      <i class="fas fa-file-invoice"></i> সকল ভাউচার / All Vouchers
    </a>
  </div>

  <div class="p-3 mt-3 border-top border-secondary">
    <div class="small text-light mb-2"><i class="fas fa-user-shield text-warning me-1"></i> Role: <strong><?= htmlspecialchars($_SESSION['role']) ?></strong></div>
    <a href="logout.php" class="btn btn-outline-warning btn-sm w-100 fw-bold btn-glossy ripple-btn"><i class="fas fa-power-off me-1"></i> লগআউট / Logout</a>
  </div>
</div>

<!-- ==================== MAIN CONTENT ==================== -->
<div class="main-content">

  <!-- Glossy Top Quick Bar -->
  <div class="glossy-topbar d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div class="d-flex align-items-center gap-2">
      <button class="btn btn-dark d-lg-none btn-glossy" onclick="document.getElementById('sidebarMenu').classList.toggle('show')"><i class="fas fa-bars"></i></button>
      <div>
        <h5 class="mb-0 fw-bold text-primary text-uppercase"><?= str_replace('_', ' ', $page) ?></h5>
        <small class="text-muted"><i class="fas fa-calendar-day me-1"></i><?= date('l, d F Y') ?></small>
      </div>
    </div>
    <div class="d-flex gap-2">
      <a href="index.php?page=cashbook" class="btn btn-success btn-sm px-3 py-2 btn-glossy ripple-btn"><i class="fas fa-plus-circle me-1"></i> জমা / Cash In</a>
      <a href="index.php?page=cashbook" class="btn btn-danger btn-sm px-3 py-2 btn-glossy ripple-btn"><i class="fas fa-minus-circle me-1"></i> খরচ / Expense</a>
      <a href="index.php?page=vouchers" class="btn btn-primary btn-sm px-3 py-2 btn-glossy ripple-btn"><i class="fas fa-print me-1"></i> A4 ভাউচার</a>
    </div>
  </div>

  <?php if (isset($_GET['msg'])): ?>
    <div class="alert alert-success py-2 fw-bold shadow-sm rounded-3"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($_GET['msg']) ?></div>
  <?php endif; ?>

  <!-- ==================== PAGE 1: DASHBOARD ==================== -->
  <?php if ($page === 'dashboard'): ?>
    <?php if ($isAdmin): ?>
    <div class="row g-3 mb-4">
      <div class="col-md-3"><div class="stat-card" style="border-left: 5px solid #16a34a;"><small class="text-muted fw-semibold">💵 নগদ ক্যাশ (Shop Cash)</small><h4 class="fw-bold text-success mb-0 mt-1"><?= number_format($wallets['Shop Cash'], 2) ?> <small class="fs-6">SAR</small></h4></div></div>
      <div class="col-md-3"><div class="stat-card" style="border-left: 5px solid #2563eb;"><small class="text-muted fw-semibold">💳 ব্যাংক / মাদা (Bank)</small><h4 class="fw-bold text-primary mb-0 mt-1"><?= number_format($wallets['Bank / Mada'], 2) ?> <small class="fs-6">SAR</small></h4></div></div>
      <div class="col-md-3"><div class="stat-card" style="border-left: 5px solid #0f172a;"><small class="text-muted fw-semibold">🏦 মোট সৌদি ব্যালেন্স</small><h4 class="fw-bold text-dark mb-0 mt-1"><?= number_format($totalSaudi, 2) ?> <small class="fs-6">SAR</small></h4></div></div>
      <div class="col-md-3"><div class="stat-card" style="border-left: 5px solid #d97706;"><small class="text-muted fw-semibold">🇧🇩 BD এজেন্ট ব্যালেন্স</small><h4 class="fw-bold text-warning mb-0 mt-1"><?= number_format($wallets['BD Agent'], 0) ?> <small class="fs-6">BDT</small></h4></div></div>
    </div>
    <?php endif; ?>

    <!-- Module Summary Cards -->
    <div class="row g-3 mb-4">
      <div class="col-md-4">
        <div class="card-box hover-lift border-top border-4 border-primary h-100">
          <h6 class="fw-bold text-primary"><i class="fas fa-plane-departure me-2"></i>এয়ার টিকিটিং (Ticketing)</h6>
          <p class="mb-1 small">মোট টিকিট: <strong><?= $tktStats['cnt'] ?></strong> | বিক্রয়: <strong><?= number_format($tktStats['sales'], 0) ?> SAR</strong></p>
          <p class="mb-3 small">কোম্পানি ডিউ: <strong class="text-danger"><?= number_format($supDueTotal, 2) ?> SAR</strong></p>
          <a href="index.php?page=tickets" class="btn btn-primary btn-sm w-100 btn-glossy ripple-btn">টিকিট ম্যানেজমেন্টে যান <i class="fas fa-arrow-right ms-1"></i></a>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card-box hover-lift border-top border-4 border-warning h-100">
          <h6 class="fw-bold text-dark"><i class="fas fa-box-open text-warning me-2"></i>হ্যান্ড-ক্যারি কার্গো (Cargo)</h6>
          <p class="mb-1 small">দোকানে জমা: <strong><?= $crgShop ?> টি</strong> | ক্যারিয়ারে: <strong><?= $crgTransit ?> টি</strong></p>
          <p class="mb-3 small text-muted">আইটেম লিস্ট ও A4 স্লিপ প্রিন্ট</p>
          <a href="index.php?page=cargo" class="btn btn-warning btn-sm w-100 btn-glossy ripple-btn">কার্গো ম্যানেজমেন্টে যান <i class="fas fa-arrow-right ms-1"></i></a>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card-box hover-lift border-top border-4 border-danger h-100">
          <h6 class="fw-bold text-danger"><i class="fas fa-money-bill-transfer me-2"></i>রেমিট্যান্স (bKash / Nagad / Bank)</h6>
          <p class="mb-1 small">মোট রিসিভ: <strong><?= number_format($remStats['sar'], 0) ?> SAR</strong></p>
          <p class="mb-3 small">কাস্টমার বকেয়া পাওনা: <strong class="text-danger"><?= number_format($custDueTotal, 2) ?> SAR</strong></p>
          <a href="index.php?page=remittance" class="btn btn-danger btn-sm w-100 btn-glossy ripple-btn">মানি ট্রান্সফারে যান <i class="fas fa-arrow-right ms-1"></i></a>
        </div>
      </div>
    </div>

    <!-- Saved Vouchers Quick Preview Table -->
    <div class="card-box">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fas fa-file-invoice text-primary me-2"></i>সর্বশেষ সেভ হওয়া ভাউচারসমূহ (Recent A4 Vouchers)</h6>
        <a href="index.php?page=vouchers" class="btn btn-sm btn-outline-primary fw-bold btn-glossy ripple-btn">সব ভাউচার দেখুন</a>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle">
          <thead class="table-light">
            <tr><th>ভাউচার নং</th><th>তারিখ</th><th>ধরন</th><th>কাস্টমার / পার্টি</th><th>মোট বিল</th><th>জমা</th><th>বকেয়া</th><th>A4 প্রিন্ট</th></tr>
          </thead>
          <tbody>
            <?php foreach (array_slice($allVouchers, 0, 8) as $v): ?>
              <tr>
                <td class="fw-bold text-primary"><?= $v['voucher_id'] ?></td>
                <td><small><?= date('d-M-Y h:i A', strtotime($v['created_at'])) ?></small></td>
                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($v['voucher_type_bn']) ?></span></td>
                <td class="fw-bold"><?= htmlspecialchars($v['party_name']) ?></td>
                <td><?= number_format($v['total_amount'], 2) ?></td>
                <td class="text-success fw-bold"><?= number_format($v['paid_amount'], 2) ?></td>
                <td class="text-danger fw-bold"><?= number_format($v['due_amount'], 2) ?></td>
                <td>
                  <a href="voucher.php?id=<?= $v['voucher_id'] ?>" target="_blank" class="btn btn-sm btn-primary btn-glossy ripple-btn">
                    <i class="fas fa-print me-1"></i> A4 প্রিভিউ
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <!-- ==================== PAGE 2: CASH IN & EXPENSE ==================== -->
  <?php if ($page === 'cashbook'): ?>
    <div class="row g-4">
      <div class="col-md-6">
        <div class="card-box border-top border-4 border-success">
          <h5 class="fw-bold text-success mb-3"><i class="fas fa-plus-circle me-2"></i>জমা / Cash In (Auto-Minus Customer Due)</h5>
          <form method="POST">
            <input type="hidden" name="action" value="cash_in">
            <div class="mb-3">
              <label class="form-label fw-bold">জমার ধরন / Type</label>
              <select class="form-select" name="module" onchange="document.getElementById('ciCustBox').style.display=this.value==='Customer_Due_Pay'?'block':'none'">
                <option value="Customer_Due_Pay">কাস্টমার বকেয়া আদায় (Customer Due থেকে মাইনাস হবে)</option>
                <option value="Capital_Cash_In">সরাসরি ক্যাশ ইন / ব্যালেন্স লোড</option>
              </select>
            </div>
            <div class="mb-3" id="ciCustBox">
              <label class="form-label fw-bold">কাস্টমার সিলেক্ট করুন / Select Customer</label>
              <select class="form-select" name="customer_name">
                <?php foreach($dueCustomers as $c): ?>
                  <option value="<?= htmlspecialchars($c['name']) ?>"><?= htmlspecialchars($c['name']) ?> (বাকি: <?= $c['current_due'] ?> SAR)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold">ওয়ালেট / Wallet</label>
              <select class="form-select" name="wallet"><option value="Shop Cash">Shop Cash (নগদ)</option><option value="Bank / Mada">Bank / Mada</option><option value="BD Agent">BD Agent (BDT)</option></select>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold">টাকার পরিমাণ / Amount</label>
              <input type="number" step="0.01" class="form-control form-control-lg" name="amount" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold">নোট / Note</label>
              <input type="text" class="form-control" name="note" placeholder="যেমন: বাকি টাকা জমা দিলো">
            </div>
            <button type="submit" class="btn btn-success btn-lg w-100 btn-glossy ripple-btn"><i class="fas fa-save me-2"></i>সেভ ও A4 ভাউচার প্রিন্ট</button>
          </form>
        </div>
      </div>

      <div class="col-md-6">
        <div class="card-box border-top border-4 border-danger">
          <h5 class="fw-bold text-danger mb-3"><i class="fas fa-minus-circle me-2"></i>খরচ / Expense (Auto-Minus Supplier Due)</h5>
          <form method="POST">
            <input type="hidden" name="action" value="expense">
            <div class="mb-3">
              <label class="form-label fw-bold">খরচের ধরন / Expense Type</label>
              <select class="form-select" name="module" onchange="document.getElementById('exSupBox').style.display=this.value==='Supplier_Due_Pay'?'block':'none'">
                <option value="Supplier_Due_Pay">টিকিট কোম্পানির ডিউ বিল পরিশোধ (Due মাইনাস হবে)</option>
                <option value="General_Expense">সাধারণ দোকান খরচ (ভাড়া, চা-নাস্তা, বিল)</option>
              </select>
            </div>
            <div class="mb-3" id="exSupBox">
              <label class="form-label fw-bold">কোম্পানি সিলেক্ট করুন / Select Supplier</label>
              <select class="form-select" name="supplier_name">
                <?php foreach($suppliers as $s): ?>
                  <option value="<?= htmlspecialchars($s['name']) ?>"><?= htmlspecialchars($s['name']) ?> (ডিউ: <?= $s['current_due'] ?> SAR)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold">ওয়ালেট / Wallet</label>
              <select class="form-select" name="wallet"><option value="Shop Cash">Shop Cash (নগদ)</option><option value="Bank / Mada">Bank / Mada</option></select>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold">টাকার পরিমাণ / Amount (SAR)</label>
              <input type="number" step="0.01" class="form-control form-control-lg" name="amount" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-bold">বিবরণ / Note</label>
              <input type="text" class="form-control" name="note" placeholder="বিবরণ লিখুন">
            </div>
            <button type="submit" class="btn btn-danger btn-lg w-100 btn-glossy ripple-btn"><i class="fas fa-save me-2"></i>খরচ সেভ ও A4 ভাউচার প্রিন্ট</button>
          </form>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ==================== PAGE 3: AIR TICKETING ==================== -->
  <?php if ($page === 'tickets'): 
    $ticketList = $pdo->query("SELECT * FROM tickets ORDER BY created_at DESC LIMIT 30")->fetchAll();
  ?>
    <div class="card-box border-top border-4 border-primary">
      <h5 class="fw-bold text-primary mb-3"><i class="fas fa-plane-departure me-2"></i>নতুন এয়ার টিকিট এন্ট্রি / New Air Ticket</h5>
      <form method="POST">
        <input type="hidden" name="action" value="save_ticket">
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label fw-bold">কাস্টমারের নাম / Name</label><input type="text" class="form-control" name="customer" required></div>
          <div class="col-md-4"><label class="form-label fw-bold">মোবাইল / Phone</label><input type="text" class="form-control" name="phone" placeholder="9665..." required></div>
          <div class="col-md-4"><label class="form-label fw-bold">সাপ্লায়ার কোম্পানি / Supplier</label><input type="text" class="form-control" name="supplier" placeholder="যেমন: Flyin / Company A" required></div>
          <div class="col-md-3">
            <label class="form-label fw-bold">এয়ারলাইন্স / Airline</label>
            <input type="text" class="form-control" name="airline" list="airList" required>
            <datalist id="airList"><option value="Saudia Airlines"><option value="Biman Bangladesh Airlines"><option value="Emirates"><option value="Qatar Airways"><option value="PIA"><option value="Air Arabia"><option value="Kuwait Airways"></datalist>
          </div>
          <div class="col-md-3"><label class="form-label fw-bold">PNR নম্বর</label><input type="text" class="form-control" name="pnr" required></div>
          <div class="col-md-2"><label class="form-label fw-bold">কেনা দাম / Buy</label><input type="number" step="0.01" class="form-control" name="buy_price" required></div>
          <div class="col-md-2"><label class="form-label fw-bold">বিক্রয় দাম / Sell</label><input type="number" step="0.01" class="form-control" name="sell_price" required></div>
          <div class="col-md-2"><label class="form-label fw-bold">নগদ জমা / Paid</label><input type="number" step="0.01" class="form-control" name="paid_amount" required></div>
          <div class="col-md-4">
            <label class="form-label fw-bold">পেমেন্ট ওয়ালেট / Wallet</label>
            <select class="form-select" name="wallet"><option value="Shop Cash">Shop Cash</option><option value="Bank / Mada">Bank / Mada</option></select>
          </div>
          <div class="col-md-8 d-flex align-items-end">
            <button type="submit" class="btn btn-primary btn-lg w-100 btn-glossy ripple-btn"><i class="fas fa-save me-2"></i>টিকিট সেভ করুন ও A4 ভাউচার প্রিন্ট করুন</button>
          </div>
        </div>
      </form>
    </div>

    <div class="card-box">
      <h6 class="fw-bold mb-3">সকল টিকিটের তালিকা (Ticket History)</h6>
      <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle">
          <thead class="table-light"><tr><th>ID</th><th>তারিখ</th><th>কাস্টমার</th><th>এয়ারলাইন্স & PNR</th><th>সাপ্লায়ার</th><th>বিক্রয়</th><th>জমা</th><th>বকেয়া</th><th>ভাউচার</th></tr></thead>
          <tbody>
            <?php foreach ($ticketList as $t): ?>
              <tr>
                <td class="fw-bold"><?= $t['tkt_id'] ?></td><td><?= $t['created_at'] ?></td>
                <td><?= htmlspecialchars($t['customer']) ?><br><small class="text-muted"><?= $t['phone'] ?></small></td>
                <td><?= htmlspecialchars($t['airline']) ?> (<strong><?= $t['pnr'] ?></strong>)</td>
                <td><?= htmlspecialchars($t['supplier']) ?></td>
                <td><?= $t['sell_price'] ?></td><td class="text-success"><?= $t['paid_amount'] ?></td><td class="text-danger fw-bold"><?= $t['due_amount'] ?></td>
                <td><a href="voucher.php?id=<?= $t['tkt_id'] ?>" target="_blank" class="btn btn-sm btn-primary btn-glossy ripple-btn"><i class="fas fa-print"></i> A4</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <!-- ==================== PAGE 4: HAND-CARRY CARGO ==================== -->
  <?php if ($page === 'cargo'): 
    $cargoList = $pdo->query("SELECT * FROM cargo ORDER BY created_at DESC LIMIT 30")->fetchAll();
  ?>
    <div class="card-box border-top border-4 border-warning">
      <h5 class="fw-bold text-dark mb-3"><i class="fas fa-box-open text-warning me-2"></i>নতুন হ্যান্ড-ক্যারি কার্গো বুকিং / Hand-Carry Cargo</h5>
      <form method="POST">
        <input type="hidden" name="action" value="save_cargo">
        <div class="row g-3">
          <div class="col-md-3"><label class="form-label fw-bold">প্রেরকের নাম (সৌদি)</label><input type="text" class="form-control" name="sender" required></div>
          <div class="col-md-3"><label class="form-label fw-bold">প্রেরকের মোবাইল</label><input type="text" class="form-control" name="sender_phone" required></div>
          <div class="col-md-3"><label class="form-label fw-bold">প্রাপকের নাম (বাংলাদেশ)</label><input type="text" class="form-control" name="receiver_bd" required></div>
          <div class="col-md-3"><label class="form-label fw-bold">প্রাপকের BD মোবাইল</label><input type="text" class="form-control" name="receiver_phone" required></div>
          <div class="col-md-6"><label class="form-label fw-bold">বাংলাদেশের পূর্ণ ঠিকানা / BD Address</label><input type="text" class="form-control" name="address_bd" required></div>
          <div class="col-md-6"><label class="form-label fw-bold">ক্যারিয়ার / যাত্রীর নাম (যেমন: জাহিদ ভাই)</label><input type="text" class="form-control" name="carrier" placeholder="ফাঁকা রাখলে In Shop থাকবে"></div>
          <div class="col-md-12">
            <label class="form-label fw-bold text-primary">মালামালের আনুমানিক তালিকা / Itemized Packing List</label>
            <textarea class="form-control" name="items_list" rows="2" placeholder="যেমন: ২টি কম্বল, ৫ কেজি চকলেট, ৩টি শাড়ি, ১টি মোবাইল..."></textarea>
          </div>
          <div class="col-md-3"><label class="form-label fw-bold">ওজন / Weight (KG)</label><input type="number" step="0.1" class="form-control" name="weight" required></div>
          <div class="col-md-3"><label class="form-label fw-bold">মোট বিল / Charge</label><input type="number" step="0.01" class="form-control" name="charge" required></div>
          <div class="col-md-3"><label class="form-label fw-bold">নগদ জমা / Paid</label><input type="number" step="0.01" class="form-control" name="paid" required></div>
          <div class="col-md-3"><label class="form-label fw-bold">ওয়ালেট</label><select class="form-select" name="wallet"><option value="Shop Cash">Shop Cash</option><option value="Bank / Mada">Bank / Mada</option></select></div>
          <div class="col-12"><button type="submit" class="btn btn-warning btn-lg w-100 btn-glossy ripple-btn"><i class="fas fa-save me-2"></i>কার্গো সেভ করুন ও A4 ভাউচার প্রিন্ট করুন</button></div>
        </div>
      </form>
    </div>

    <div class="card-box">
      <h6 class="fw-bold mb-3">কার্গো পার্সেল তালিকা ও স্ট্যাটাস আপডেট (Cargo Tracking)</h6>
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-light"><tr><th>ID</th><th>প্রেরক ও প্রাপক</th><th>মালামাল ও ওজন</th><th>বিল / বকেয়া</th><th>ক্যারিয়ার ও স্ট্যাটাস আপডেট</th><th>ভাউচার</th></tr></thead>
          <tbody>
            <?php foreach ($cargoList as $cg): ?>
              <tr>
                <td class="fw-bold"><?= $cg['cargo_id'] ?></td>
                <td><strong>From:</strong> <?= htmlspecialchars($cg['sender']) ?><br><strong>To:</strong> <?= htmlspecialchars($cg['receiver_bd']) ?> (<?= $cg['receiver_phone'] ?>)</td>
                <td><?= htmlspecialchars($cg['items_list']) ?><br><span class="badge bg-info text-dark"><?= $cg['weight_kg'] ?> KG</span></td>
                <td>বিল: <?= $cg['charge'] ?> | <span class="text-danger fw-bold">বাকি: <?= $cg['due'] ?></span></td>
                <td>
                  <form method="POST" class="d-flex gap-1">
                    <input type="hidden" name="action" value="update_cargo_status">
                    <input type="hidden" name="cargo_id" value="<?= $cg['cargo_id'] ?>">
                    <input type="text" name="carrier_name" class="form-control form-control-sm" value="<?= htmlspecialchars($cg['carrier_name']) ?>" style="width:120px;">
                    <select name="status" class="form-select form-select-sm" style="width:130px;">
                      <option <?= $cg['status']=='In Shop'?'selected':'' ?>>In Shop</option>
                      <option <?= $cg['status']=='With Carrier'?'selected':'' ?>>With Carrier</option>
                      <option <?= $cg['status']=='Received in BD'?'selected':'' ?>>Received in BD</option>
                      <option <?= $cg['status']=='Delivered'?'selected':'' ?>>Delivered</option>
                    </select>
                    <button type="submit" class="btn btn-sm btn-dark btn-glossy">Save</button>
                  </form>
                </td>
                <td><a href="voucher.php?id=<?= $cg['cargo_id'] ?>" target="_blank" class="btn btn-sm btn-warning btn-glossy ripple-btn"><i class="fas fa-print"></i> A4</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <!-- ==================== PAGE 5: REMITTANCE ==================== -->
  <?php if ($page === 'remittance'): 
    $remList = $pdo->query("SELECT * FROM remittance ORDER BY created_at DESC LIMIT 30")->fetchAll();
  ?>
    <div class="card-box border-top border-4 border-danger">
      <h5 class="fw-bold text-danger mb-3"><i class="fas fa-money-bill-transfer me-2"></i>রেমিট্যান্স / মানি ট্রান্সফার (bKash / Nagad / Bank)</h5>
      <form method="POST">
        <input type="hidden" name="action" value="save_remit">
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label fw-bold">প্রেরকের নাম / Sender</label><input type="text" class="form-control" name="sender" required></div>
          <div class="col-md-4"><label class="form-label fw-bold">সৌদি মোবাইল / Phone</label><input type="text" class="form-control" name="phone"></div>
          <div class="col-md-4"><label class="form-label fw-bold">রিসিভ ওয়ালেট</label><select class="form-select" name="wallet"><option value="Shop Cash">Shop Cash</option><option value="Bank / Mada">Bank / Mada</option></select></div>
          <div class="col-md-3"><label class="form-label fw-bold">রিয়াল / SAR</label><input type="number" step="0.01" class="form-control" id="rmSar" name="sar" oninput="calcBDT()" required></div>
          <div class="col-md-3"><label class="form-label fw-bold">রেট / Rate (BDT)</label><input type="number" step="0.01" class="form-control" id="rmRate" name="rate" value="32.50" oninput="calcBDT()" required></div>
          <div class="col-md-3"><label class="form-label fw-bold">লাভ / Profit (SAR)</label><input type="number" step="0.1" class="form-control" name="profit" value="5"></div>
          <div class="col-md-3"><label class="form-label fw-bold">মোট বাংলাদেশি টাকা</label><div class="form-control bg-light fw-bold text-danger" id="bdtPreview">0.00 BDT</div></div>
          
          <div class="col-md-4">
            <label class="form-label fw-bold">মাধ্যম / Method</label>
            <select class="form-select" name="method" id="rmMethod" onchange="toggleBankFields()">
              <option value="bKash">bKash (বিকাশ)</option>
              <option value="Nagad">Nagad (নগদ)</option>
              <option value="Bank">Bank (ব্যাংক অ্যাকাউন্ট)</option>
            </select>
          </div>
          <div class="col-md-8">
            <label class="form-label fw-bold" id="accNumLabel">বিকাশ নম্বর / bKash Number</label>
            <input type="text" class="form-control" name="account_number" id="accNumInput" placeholder="017XXXXXXXX" required>
          </div>

          <div id="bankExpandBox" class="col-12 p-3 border rounded bg-light" style="display:none;">
            <h6 class="fw-bold text-primary mb-2"><i class="fas fa-university me-1"></i> ব্যাংকের বিস্তারিত তথ্য / Bank Account Details</h6>
            <div class="row g-2">
              <div class="col-md-4"><input type="text" class="form-control" name="bank_acc_name" placeholder="অ্যাকাউন্ট হোল্ডারের নাম / A/C Name"></div>
              <div class="col-md-4"><input type="text" class="form-control" name="bank_name" placeholder="ব্যাংকের নাম (Islami / DBBL)"></div>
              <div class="col-md-4"><input type="text" class="form-control" name="bank_branch" placeholder="শাখা ও রাউটিং / Branch"></div>
            </div>
          </div>
          <div class="col-12"><button type="submit" class="btn btn-danger btn-lg w-100 btn-glossy ripple-btn"><i class="fas fa-save me-2"></i>ট্রান্সফার সেভ করুন ও A4 ভাউচার প্রিন্ট করুন</button></div>
        </div>
      </form>
    </div>

    <div class="card-box">
      <h6 class="fw-bold mb-3">রেমিট্যান্স তালিকা (Remittance History)</h6>
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-light"><tr><th>ID</th><th>তারিখ</th><th>প্রেরক</th><th>মাধ্যম ও নম্বর</th><th>SAR</th><th>BDT</th><th>ভাউচার</th></tr></thead>
          <tbody>
            <?php foreach ($remList as $r): ?>
              <tr>
                <td class="fw-bold"><?= $r['rem_id'] ?></td><td><?= $r['created_at'] ?></td><td><?= htmlspecialchars($r['sender']) ?></td>
                <td><strong><?= $r['method'] ?>:</strong> <?= htmlspecialchars($r['account_number']) ?><br><small class="text-muted"><?= htmlspecialchars($r['bank_details'] ?? '') ?></small></td>
                <td><?= $r['sar_amount'] ?> SAR</td><td class="fw-bold text-success"><?= number_format($r['bdt_amount'], 0) ?> BDT</td>
                <td><a href="voucher.php?id=<?= $r['rem_id'] ?>" target="_blank" class="btn btn-sm btn-danger btn-glossy ripple-btn"><i class="fas fa-print"></i> A4</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <!-- ==================== PAGE 6: OTHER SERVICES ==================== -->
  <?php if ($page === 'services'): 
    $srvList = $pdo->query("SELECT * FROM services ORDER BY created_at DESC LIMIT 30")->fetchAll();
  ?>
    <div class="card-box border-top border-4 border-info">
      <h5 class="fw-bold text-info mb-3"><i class="fas fa-id-card me-2"></i>আদার সার্ভিস / Other Services (ইকামা, পাসপোর্ট মালুমাত, নম্বর চেক)</h5>
      <form method="POST">
        <input type="hidden" name="action" value="save_service">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-bold">সার্ভিসের নাম সিলেক্ট করুন বা লিখুন</label>
            <input type="text" class="form-control" name="service_name" list="srvOptions" placeholder="যেমন: ইকামা চেক, পাসপোর্ট মালুমাত, নম্বর চেক..." required>
            <datalist id="srvOptions">
              <option value="ইকামা চেক ও প্রিন্ট / Iqama Check & Print">
              <option value="পাসপোর্ট মালুমাত / Passport Malumat">
              <option value="মোবাইল নম্বর ও সিম চেক / Mobile Number Check">
              <option value="আবশির অ্যাকাউন্ট সার্ভিস / Absher Service">
              <option value="ভিসা ও ছুটির পেপার প্রিন্ট / Exit Re-Entry Print">
            </datalist>
          </div>
          <div class="col-md-3"><label class="form-label fw-bold">কাস্টমারের নাম</label><input type="text" class="form-control" name="customer" required></div>
          <div class="col-md-3"><label class="form-label fw-bold">মোবাইল নম্বর</label><input type="text" class="form-control" name="phone"></div>
          <div class="col-md-4"><label class="form-label fw-bold">মোট বিল / Charge (SAR)</label><input type="number" step="0.01" class="form-control" name="charge" required></div>
          <div class="col-md-4"><label class="form-label fw-bold">নগদ জমা / Paid (SAR)</label><input type="number" step="0.01" class="form-control" name="paid" required></div>
          <div class="col-md-4"><label class="form-label fw-bold">ওয়ালেট</label><select class="form-select" name="wallet"><option value="Shop Cash">Shop Cash</option><option value="Bank / Mada">Bank / Mada</option></select></div>
          <div class="col-12"><button type="submit" class="btn btn-info text-white btn-lg w-100 btn-glossy ripple-btn"><i class="fas fa-save me-2"></i>সার্ভিস সেভ করুন ও A4 ভাউচার প্রিন্ট করুন</button></div>
        </div>
      </form>
    </div>

    <div class="card-box">
      <h6 class="fw-bold mb-3">আদার সার্ভিস তালিকা (Service History)</h6>
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-light"><tr><th>ID</th><th>তারিখ</th><th>কাস্টমার</th><th>সার্ভিস</th><th>বিল</th><th>জমা</th><th>বকেয়া</th><th>ভাউচার</th></tr></thead>
          <tbody>
            <?php foreach ($srvList as $s): ?>
              <tr>
                <td class="fw-bold"><?= $s['srv_id'] ?></td><td><?= $s['created_at'] ?></td><td><?= htmlspecialchars($s['customer']) ?></td>
                <td><?= htmlspecialchars($s['service_name']) ?></td><td><?= $s['charge'] ?></td><td class="text-success"><?= $s['paid'] ?></td><td class="text-danger"><?= $s['due'] ?></td>
                <td><a href="voucher.php?id=<?= $s['srv_id'] ?>" target="_blank" class="btn btn-sm btn-info text-white btn-glossy ripple-btn"><i class="fas fa-print"></i> A4</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <!-- ==================== PAGE 7: DUES & REMINDERS ==================== -->
  <?php if ($page === 'dues'): ?>
    <div class="row g-4">
      <div class="col-md-7">
        <div class="card-box border-top border-4 border-danger">
          <h5 class="fw-bold text-danger mb-3"><i class="fas fa-user-clock me-2"></i>কাস্টমার বকেয়া ও WhatsApp রিমাইন্ডার</h5>
          <table class="table table-bordered align-middle">
            <thead class="table-light"><tr><th>কাস্টমার</th><th>মোবাইল</th><th>বকেয়া (SAR)</th><th>অ্যাকশন</th></tr></thead>
            <tbody>
              <?php foreach ($dueCustomers as $c): 
                $msg = urlencode("আসসালামু আলাইকুম {$c['name']}, " . SHOP_NAME . " (বাথা, রিয়াদ | মোবাইল: " . SHOP_PHONE . ") থেকে বলছি। আপনার কাছে আমাদের {$c['current_due']} SAR বকেয়া রয়েছে। অনুগ্রহ করে দ্রুত পরিশোধ করবেন। ধন্যবাদ।");
                $cleanPhone = preg_replace('/[^0-9]/', '', $c['phone']);
              ?>
                <tr>
                  <td class="fw-bold"><?= htmlspecialchars($c['name']) ?></td><td><?= htmlspecialchars($c['phone']) ?></td>
                  <td class="text-danger fw-bold"><?= number_format($c['current_due'], 2) ?> SAR</td>
                  <td><a href="https://wa.me/<?= $cleanPhone ?>?text=<?= $msg ?>" target="_blank" class="btn btn-sm btn-success btn-glossy ripple-btn"><i class="fab fa-whatsapp"></i> রিমাইন্ডার</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="col-md-5">
        <div class="card-box border-top border-4 border-dark">
          <h5 class="fw-bold text-dark mb-3"><i class="fas fa-building me-2"></i>টিকিট কোম্পানি ডিউ (Supplier Due)</h5>
          <table class="table table-bordered align-middle">
            <thead class="table-light"><tr><th>কোম্পানি</th><th>বকেয়া (SAR)</th></tr></thead>
            <tbody>
              <?php foreach ($suppliers as $s): ?>
                <tr><td class="fw-bold"><?= htmlspecialchars($s['name']) ?></td><td class="text-danger fw-bold"><?= number_format($s['current_due'], 2) ?> SAR</td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ==================== PAGE 8: HAOLAT ==================== -->
  <?php if ($page === 'haolat'): ?>
    <div class="card-box border-top border-4 border-dark">
      <h5 class="fw-bold mb-3"><i class="fas fa-handshake me-2"></i>নতুন হাওলাত এন্ট্রি / Add Haolat</h5>
      <form method="POST">
        <input type="hidden" name="action" value="save_haolat">
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label fw-bold">ধরন</label><select class="form-select" name="direction"><option value="Given">হাওলাত দিলাম (ক্যাশ কমবে)</option><option value="Taken">হাওলাত নিলাম (ক্যাশ বাড়বে)</option></select></div>
          <div class="col-md-4"><label class="form-label fw-bold">ব্যক্তির নাম</label><input type="text" class="form-control" name="person" required></div>
          <div class="col-md-4"><label class="form-label fw-bold">মোবাইল</label><input type="text" class="form-control" name="phone"></div>
          <div class="col-md-4"><label class="form-label fw-bold">টাকার পরিমাণ (SAR)</label><input type="number" step="0.01" class="form-control" name="amount" required></div>
          <div class="col-md-4"><label class="form-label fw-bold">ওয়ালেট</label><select class="form-select" name="wallet"><option value="Shop Cash">Shop Cash</option><option value="Bank / Mada">Bank / Mada</option></select></div>
          <div class="col-md-4"><label class="form-label fw-bold">নোট</label><input type="text" class="form-control" name="note"></div>
          <div class="col-12"><button type="submit" class="btn btn-dark btn-lg w-100 btn-glossy ripple-btn">হাওলাত সেভ ও A4 ভাউচার প্রিন্ট</button></div>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <!-- ==================== PAGE 9: ALL VOUCHERS ARCHIVE ==================== -->
  <?php if ($page === 'vouchers'): ?>
    <div class="card-box border-top border-4 border-primary">
      <h5 class="fw-bold text-primary mb-3"><i class="fas fa-file-invoice me-2"></i>সকল সেভকৃত ভাউচার ও মানি রিসিট (Saved A4 Vouchers)</h5>
      <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle">
          <thead class="table-primary">
            <tr><th>ভাউচার নং</th><th>তারিখ ও সময়</th><th>ভাউচারের ধরন</th><th>কাস্টমার / পার্টি</th><th>মোট বিল</th><th>জমা</th><th>বকেয়া</th><th>অ্যাকশন</th></tr>
          </thead>
          <tbody>
            <?php foreach ($allVouchers as $v): ?>
              <tr>
                <td class="fw-bold text-primary"><?= $v['voucher_id'] ?></td>
                <td><?= date('d-M-Y h:i A', strtotime($v['created_at'])) ?></td>
                <td><?= htmlspecialchars($v['voucher_type_bn']) ?> <br><small class="text-muted"><?= htmlspecialchars($v['voucher_type_en']) ?></small></td>
                <td class="fw-bold"><?= htmlspecialchars($v['party_name']) ?></td>
                <td class="fw-bold"><?= number_format($v['total_amount'], 2) ?> <?= $v['currency'] ?></td>
                <td class="text-success fw-bold"><?= number_format($v['paid_amount'], 2) ?></td>
                <td class="text-danger fw-bold"><?= number_format($v['due_amount'], 2) ?></td>
                <td>
                  <a href="voucher.php?id=<?= $v['voucher_id'] ?>" target="_blank" class="btn btn-primary btn-sm btn-glossy ripple-btn">
                    <i class="fas fa-eye me-1"></i> প্রিভিউ ও A4 প্রিন্ট
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // ১. Custom Cursor Follower & Hover Detection
  const cursor = document.getElementById('cursorGlow');
  document.addEventListener('mousemove', e => {
    cursor.style.left = e.clientX + 'px';
    cursor.style.top = e.clientY + 'px';
  });

  document.querySelectorAll('a, button, input, select, textarea, .stat-card, .hover-lift').forEach(el => {
    el.addEventListener('mouseenter', () => cursor.classList.add('active-hover'));
    el.addEventListener('mouseleave', () => cursor.classList.remove('active-hover'));
  });

  // ২. Click Ripple Effect on Tabs & Buttons
  document.querySelectorAll('.ripple-btn, button, .nav-link-custom').forEach(btn => {
    btn.addEventListener('click', function(e) {
      const circle = document.createElement('span');
      const diameter = Math.max(this.clientWidth, this.clientHeight);
      const radius = diameter / 2;
      const rect = this.getBoundingClientRect();
      circle.style.width = circle.style.height = `${diameter}px`;
      circle.style.left = `${e.clientX - rect.left - radius}px`;
      circle.style.top = `${e.clientY - rect.top - radius}px`;
      circle.classList.add('ripple-span');
      const existing = this.querySelector('.ripple-span');
      if (existing) existing.remove();
      this.appendChild(circle);
    });
  });

  // ৩. Remittance BDT Calculation & Expandable Bank Box
  function calcBDT() {
    let sar = parseFloat(document.getElementById('rmSar').value) || 0;
    let rate = parseFloat(document.getElementById('rmRate').value) || 0;
    document.getElementById('bdtPreview').innerText = (sar * rate).toLocaleString('en-US', {minimumFractionDigits: 2}) + ' BDT';
  }

  function toggleBankFields() {
    let method = document.getElementById('rmMethod').value;
    let bankBox = document.getElementById('bankExpandBox');
    let label = document.getElementById('accNumLabel');
    let input = document.getElementById('accNumInput');

    if (method === 'Bank') {
      bankBox.style.display = 'block';
      label.innerText = 'ব্যাংক অ্যাকাউন্ট নম্বর / Bank A/C No';
      input.placeholder = 'Account Number লিখুন';
    } else {
      bankBox.style.display = 'none';
      label.innerText = method + ' নম্বর / ' + method + ' Number';
      input.placeholder = '017XXXXXXXX';
    }
  }
</script>
</body>
</html>