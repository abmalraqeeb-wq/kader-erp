<?php
require_once __DIR__ . '/config/helpers.php';
requireLogin();

$cargoId = (int)($_GET['cargo_id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT cb.*, c.name AS customer_name, c.phone AS customer_phone, c.customer_code
    FROM cargo_bookings cb
    JOIN customers c ON cb.customer_id = c.id
    WHERE cb.id = ?
");
$stmt->execute([$cargoId]);
$cargo = $stmt->fetch();
if (!$cargo) die('Cargo booking not found');

$bagsStmt = $pdo->prepare("SELECT * FROM cargo_bags WHERE cargo_booking_id = ? ORDER BY id ASC");
$bagsStmt->execute([$cargoId]);
$bags = $bagsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>Bag Labels - <?= htmlspecialchars($cargo['cargo_code']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        @media print { .no-print { display: none; } .label-box { page-break-after: always; } }
    </style>
</head>
<body class="bg-slate-900 p-4 flex flex-col items-center">
    <button onclick="window.print()" class="no-print mb-4 px-5 py-2 rounded-lg bg-amber-400 text-slate-950 font-bold text-sm">সব বস্তার স্টিকার প্রিন্ট করুন</button>

    <div class="space-y-4">
        <?php foreach ($bags as $idx => $bag): ?>
        <div class="label-box w-[80mm] bg-white text-slate-950 p-4 border-2 border-black font-mono text-xs">
            <div class="text-center font-bold border-b border-black pb-1"><?= htmlspecialchars(COMPANY_NAME) ?></div>
            <div class="flex justify-between items-center my-2">
                <div>
                    <div class="text-lg font-extrabold"><?= htmlspecialchars($bag['bag_serial']) ?></div>
                    <div class="text-[11px] font-bold"><?= htmlspecialchars($cargo['cargo_code']) ?></div>
                    <div>Bag <?= $idx + 1 ?> of <?= count($bags) ?></div>
                </div>
                <div id="qr-<?= $bag['id'] ?>"></div>
            </div>
            <div class="border-t border-black pt-1 space-y-0.5 text-[11px]">
                <div><strong>Sender:</strong> <?= htmlspecialchars($cargo['customer_name']) ?></div>
                <div><strong>Phone:</strong> <?= htmlspecialchars($cargo['customer_phone']) ?></div>
                <div><strong>Dest:</strong> <?= htmlspecialchars($cargo['destination']) ?></div>
            </div>
        </div>
        <script>
            new QRCode(document.getElementById("qr-<?= $bag['id'] ?>"), {
                text: "<?= $cargo['cargo_code'] ?>-<?= $bag['bag_serial'] ?>",
                width: 68, height: 68
            });
        </script>
        <?php endforeach; ?>
    </div>
</body>
</html>
