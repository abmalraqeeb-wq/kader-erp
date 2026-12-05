<?php
require_once __DIR__ . '/config/helpers.php';
requireLogin();

$id = (int)($_GET['id'] ?? 0);
$mode = $_GET['mode'] ?? '80mm';

$stmt = $pdo->prepare("
    SELECT t.*, a.account_name, c.name AS customer_name, c.phone AS customer_phone, c.customer_code, s.supplier_name, cb.cargo_code, cb.total_bags, cb.total_weight, cb.destination
    FROM transactions t
    LEFT JOIN accounts a ON t.account_id = a.id
    LEFT JOIN customers c ON t.customer_id = c.id
    LEFT JOIN suppliers s ON t.supplier_id = s.id
    LEFT JOIN cargo_bookings cb ON cb.transaction_id = t.id
    WHERE t.id = ?
");
$stmt->execute([$id]);
$tx = $stmt->fetch();
if (!$tx) die('Voucher Not Found');

$meta = json_decode($tx['meta_json'] ?? '{}', true) ?: [];
$widthClass = $mode === '58mm' ? 'w-[58mm]' : ($mode === '80mm' ? 'w-[80mm]' : 'w-[210mm]');
$waText = urlencode("আসসালামু আলাইকুম {$tx['customer_name']},\nভাউচার নং: {$tx['voucher_no']}\nসেক্টর: {$tx['sector']}\nমোট: {$tx['total_amount']} SAR\nজমা: {$tx['paid_amount']} SAR\nবাকি: {$tx['due_amount']} SAR\nধন্যবাদ - " . COMPANY_NAME);
$waPhone = preg_replace('/[^0-9]/', '', $tx['customer_phone'] ?? '');
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($tx['voucher_no']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; padding: 0 !important; }
        }
    </style>
</head>
<body class="bg-slate-900 py-6 flex flex-col items-center">
    <div class="no-print flex flex-wrap gap-2 mb-4">
        <a href="?id=<?= $id ?>&mode=58mm" class="px-3 py-1.5 rounded bg-slate-700 text-white text-xs">58mm POS</a>
        <a href="?id=<?= $id ?>&mode=80mm" class="px-3 py-1.5 rounded bg-slate-700 text-white text-xs">80mm POS</a>
        <a href="?id=<?= $id ?>&mode=a4" class="px-3 py-1.5 rounded bg-slate-700 text-white text-xs">A4 Invoice</a>
        <button onclick="window.print()" class="px-4 py-1.5 rounded bg-amber-400 text-slate-950 font-bold text-xs">প্রিন্ট / PDF</button>
        <?php if ($waPhone): ?>
            <a href="https://wa.me/<?= $waPhone ?>?text=<?= $waText ?>" target="_blank" class="px-4 py-1.5 rounded bg-emerald-500 text-white font-bold text-xs">WhatsApp রিসিট</a>
        <?php endif; ?>
    </div>

    <div class="<?= $widthClass ?> bg-white text-slate-900 p-4 shadow-xl text-xs font-mono">
        <div class="text-center border-b border-dashed border-slate-400 pb-2">
            <h1 class="font-bold text-sm"><?= htmlspecialchars(COMPANY_NAME) ?></h1>
            <p class="text-[10px]"><?= htmlspecialchars(COMPANY_ADDRESS) ?></p>
            <p class="text-[10px]">Tel: <?= htmlspecialchars(COMPANY_PHONE) ?></p>
        </div>

        <div class="py-2 border-b border-dashed border-slate-400 space-y-1">
            <div class="flex justify-between"><span>Voucher:</span><strong><?= htmlspecialchars($tx['voucher_no']) ?></strong></div>
            <div class="flex justify-between"><span>Date:</span><span><?= date('d-m-Y H:i', strtotime($tx['created_at'])) ?></span></div>
            <div class="flex justify-between"><span>Sector:</span><strong><?= htmlspecialchars($tx['sector']) ?></strong></div>
            <?php if ($tx['customer_name']): ?>
                <div class="flex justify-between"><span>Customer:</span><span><?= htmlspecialchars($tx['customer_name']) ?> (<?= $tx['customer_code'] ?>)</span></div>
                <div class="flex justify-between"><span>Phone:</span><span><?= htmlspecialchars($tx['customer_phone']) ?></span></div>
            <?php endif; ?>
        </div>

        <?php if (!empty($meta)): ?>
        <div class="py-2 border-b border-dashed border-slate-400 space-y-1">
            <?php foreach ($meta as $k => $v): if ($v === '' || $v === 0) continue; ?>
                <div class="flex justify-between"><span class="capitalize"><?= htmlspecialchars(str_replace('_', ' ', $k)) ?>:</span><strong><?= htmlspecialchars((string)$v) ?></strong></div>
            <?php endforeach; ?>
            <?php if ($tx['cargo_code']): ?>
                <div class="flex justify-between"><span>Cargo Code:</span><strong><?= htmlspecialchars($tx['cargo_code']) ?></strong></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="py-2 border-b border-dashed border-slate-400 space-y-1">
            <div class="flex justify-between"><span>Total Amount:</span><strong><?= number_format((float)$tx['total_amount'], 2) ?> SAR</strong></div>
            <div class="flex justify-between"><span>Paid Amount:</span><strong><?= number_format((float)$tx['paid_amount'], 2) ?> SAR</strong></div>
            <div class="flex justify-between"><span>Due Amount:</span><strong><?= number_format((float)$tx['due_amount'], 2) ?> SAR</strong></div>
            <div class="flex justify-between"><span>Account:</span><span><?= htmlspecialchars($tx['account_name']) ?></span></div>
        </div>

        <div class="pt-3 flex flex-col items-center">
            <div id="qrcode"></div>
            <p class="text-[10px] mt-2 text-center">Thank you for your business!</p>
        </div>
    </div>

    <script>
        new QRCode(document.getElementById("qrcode"), {
            text: "<?= $tx['voucher_no'] ?> | <?= $tx['paid_amount'] ?> SAR",
            width: 84,
            height: 84
        });
    </script>
</body>
</html>
