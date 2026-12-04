<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require_once 'config.php';

$id = $_GET['id'] ?? '';
$stmt = $pdo->prepare("SELECT * FROM vouchers WHERE voucher_id = ? LIMIT 1");
$stmt->execute([$id]);
$v = $stmt->fetch();

if (!$v) {
    die("<h3 style='text-align:center;margin-top:50px;'>ভাউচার খুঁজে পাওয়া যায়নি! / Voucher Not Found!</h3>");
}
$rows = json_decode($v['details_json'], true) ?: [];
?>
<!DOCTYPE html>
<html lang="bn">
<head>
  <meta charset="UTF-8">
  <title>A4 Voucher - <?= htmlspecialchars($v['voucher_id']) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
  <style>
    body { background: #e2e8f0; font-family: 'Segoe UI', Tahoma, sans-serif; }
    .a4-page {
      width: 210mm;
      min-height: 297mm;
      padding: 18mm 20mm;
      margin: 20px auto;
      background: #ffffff;
      box-shadow: 0 8px 30px rgba(0,0,0,0.15);
      border-top: 8px solid #1e3a8a;
      position: relative;
    }
    .v-header {
      border-bottom: 3px solid #d97706;
      padding-bottom: 15px;
      margin-bottom: 20px;
    }
    .v-title-badge {
      background: #1e3a8a;
      color: #fff;
      padding: 8px 20px;
      border-radius: 6px;
      display: inline-block;
      font-weight: 700;
      letter-spacing: 0.5px;
    }
    .sign-area {
      position: absolute;
      bottom: 25mm;
      left: 20mm;
      right: 20mm;
    }
    @page { size: A4; margin: 0; }
    @media print {
      body { background: #fff; margin: 0; }
      .a4-page { width: 100%; min-height: 100vh; margin: 0; box-shadow: none; border-top: 8px solid #1e3a8a; }
      .no-print { display: none !important; }
    }
  </style>
</head>
<body>

<div class="container text-center mt-3 no-print">
  <button onclick="window.print()" class="btn btn-primary btn-lg fw-bold px-4 shadow">
    <i class="fas fa-print me-2"></i> A4 পেপারে প্রিন্ট করুন / Print A4 Voucher
  </button>
  <a href="index.php?page=vouchers" class="btn btn-dark btn-lg fw-bold px-4 ms-2">
    <i class="fas fa-arrow-left me-2"></i> ফিরে যান / Back to System
  </a>
</div>

<div class="a4-page">
  <!-- Header -->
  <div class="v-header d-flex justify-content-between align-items-start">
    <div>
      <h3 class="fw-bold text-primary mb-1"><?= SHOP_NAME ?></h3>
      <p class="mb-1 text-dark fw-semibold"><?= SHOP_PROPRIETOR ?></p>
      <p class="mb-1 text-muted small"><i class="fas fa-location-dot me-1"></i><?= SHOP_ADDRESS ?></p>
      <p class="mb-0 text-muted small"><i class="fas fa-phone me-1"></i>Mobile / WhatsApp: <strong><?= SHOP_PHONE ?></strong> | Email: <?= SHOP_EMAIL ?></p>
    </div>
    <div class="text-end">
      <div class="v-title-badge mb-2"><?= htmlspecialchars($v['voucher_type_en']) ?><br><small><?= htmlspecialchars($v['voucher_type_bn']) ?></small></div>
      <div class="small mt-1"><strong>Voucher No:</strong> <span class="text-danger fw-bold fs-6"><?= htmlspecialchars($v['voucher_id']) ?></span></div>
      <div class="small"><strong>Date:</strong> <?= date('d M, Y h:i A', strtotime($v['created_at'])) ?></div>
    </div>
  </div>

  <!-- Customer Info Box -->
  <div class="row mb-4">
    <div class="col-12">
      <div class="p-3 bg-light border rounded">
        <div class="row">
          <div class="col-7">
            <small class="text-muted d-block">কাস্টমার / প্রেরকের নাম (Customer / Party Name):</small>
            <strong class="fs-5 text-dark"><?= htmlspecialchars($v['party_name']) ?></strong>
          </div>
          <div class="col-5 text-end">
            <small class="text-muted d-block">মোবাইল নম্বর (Mobile Number):</small>
            <strong class="fs-6 text-dark"><?= htmlspecialchars($v['party_phone']) ?></strong>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Details Table -->
  <h6 class="fw-bold text-uppercase text-secondary mb-2">লেনদেন ও সার্ভিসের বিস্তারিত বিবরণ (Transaction & Service Details)</h6>
  <table class="table table-bordered align-middle mb-4">
    <thead class="table-primary">
      <tr>
        <th style="width: 38%;">বিবরণ / Description</th>
        <th>তথ্য / Details</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <th class="bg-light"><?= htmlspecialchars($r['label']) ?></th>
          <td class="fs-6"><?= nl2br(htmlspecialchars($r['val'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <!-- Financial Summary -->
  <div class="row justify-content-end mt-4">
    <div class="col-6">
      <table class="table table-bordered">
        <tr>
          <th class="bg-light">মোট বিল / Total Amount:</th>
          <td class="text-end fw-bold fs-6"><?= number_format($v['total_amount'], 2) ?> <?= $v['currency'] ?></td>
        </tr>
        <tr class="table-success">
          <th>নগদ জমা / Paid Amount:</th>
          <td class="text-end fw-bold fs-6 text-success"><?= number_format($v['paid_amount'], 2) ?> <?= $v['currency'] ?></td>
        </tr>
        <tr class="table-danger">
          <th>বকেয়া / Due Balance:</th>
          <td class="text-end fw-bold fs-6 text-danger"><?= number_format($v['due_amount'], 2) ?> <?= $v['currency'] ?></td>
        </tr>
      </table>
    </div>
  </div>

  <!-- Signature Footer -->
  <div class="sign-area">
    <div class="row text-center pt-4">
      <div class="col-5">
        <div style="border-top: 1px solid #333; padding-top: 6px;">
          <strong>কাস্টমারের স্বাক্ষর</strong><br><small class="text-muted">Customer Signature</small>
        </div>
      </div>
      <div class="col-2"></div>
      <div class="col-5">
        <div style="border-top: 1px solid #333; padding-top: 6px;">
          <strong>কর্তৃপক্ষের স্বাক্ষর ও সিল</strong><br><small class="text-muted"><?= SHOP_NAME ?></small>
        </div>
      </div>
    </div>
    <p class="text-center text-muted small mt-4 mb-0">ধন্যবাদ! আমাদের সাথে থাকার জন্য আন্তরিক কৃতজ্ঞতা। / Thank you for your business!</p>
  </div>
</div>

</body>
</html>