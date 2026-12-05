<?php
require_once __DIR__ . '/config/helpers.php';
header('Content-Type: application/json; charset=utf-8');

$user = requireLogin();
$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'dashboard_data':
            $accounts = $pdo->query("SELECT * FROM accounts ORDER BY id ASC")->fetchAll();
            $suppliers = $pdo->query("SELECT * FROM suppliers ORDER BY supplier_name ASC")->fetchAll();
            $customers = $pdo->query("SELECT * FROM customers ORDER BY id DESC LIMIT 100")->fetchAll();
            $txs = $pdo->query("
                SELECT t.*, a.account_name, c.name AS customer_name, c.phone AS customer_phone, c.customer_code, s.supplier_name, cb.cargo_code, cb.id AS cargo_id
                FROM transactions t
                LEFT JOIN accounts a ON t.account_id = a.id
                LEFT JOIN customers c ON t.customer_id = c.id
                LEFT JOIN suppliers s ON t.supplier_id = s.id
                LEFT JOIN cargo_bookings cb ON cb.transaction_id = t.id
                ORDER BY t.id DESC LIMIT 100
            ")->fetchAll();
            $audits = $pdo->query("SELECT al.*, u.name AS user_name FROM audit_logs al LEFT JOIN users u ON al.user_id = u.id ORDER BY al.id DESC LIMIT 30")->fetchAll();
            echo json_encode(['status' => 'ok', 'accounts' => $accounts, 'suppliers' => $suppliers, 'customers' => $customers, 'transactions' => $txs, 'audits' => $audits]);
            break;

        case 'add_account':
            if (!hasRole(['admin'])) throw new Exception('শুধুমাত্র অ্যাডমিন নতুন অ্যাকাউন্ট যোগ করতে পারবেন।');
            $name = trim($_POST['account_name'] ?? '');
            $type = $_POST['account_type'] ?? 'cash';
            $bal = (float)($_POST['balance'] ?? 0);
            if (!$name) throw new Exception('অ্যাকাউন্টের নাম দিন।');
            $stmt = $pdo->prepare("INSERT INTO accounts (account_name, account_type, balance) VALUES (?, ?, ?)");
            $stmt->execute([$name, $type, $bal]);
            echo json_encode(['status' => 'ok', 'message' => 'নতুন অ্যাকাউন্ট যুক্ত হয়েছে']);
            break;

        case 'add_supplier':
            $name = trim($_POST['supplier_name'] ?? '');
            $sector = $_POST['sector'] ?? 'Ticket';
            $phone = trim($_POST['phone'] ?? '');
            if (!$name) throw new Exception('সাপ্লায়ারের নাম দিন।');
            $stmt = $pdo->prepare("INSERT INTO suppliers (supplier_name, sector, phone) VALUES (?, ?, ?)");
            $stmt->execute([$name, $sector, $phone]);
            echo json_encode(['status' => 'ok', 'message' => 'সাপ্লায়ার সেটআপ সম্পন্ন']);
            break;

        case 'create_transaction':
            $pdo->beginTransaction();
            $txType = $_POST['tx_type'] ?? 'cash_in';
            $sector = $_POST['sector'] ?? 'Others';
            $accountId = (int)($_POST['account_id'] ?? 0);
            $supplierId = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
            $totalAmount = (float)($_POST['total_amount'] ?? 0);
            $paidAmount = (float)($_POST['paid_amount'] ?? $totalAmount);
            $dueAmount = max(0, $totalAmount - $paidAmount);
            $note = trim($_POST['note'] ?? '');

            if ($accountId <= 0 || $totalAmount <= 0) {
                throw new Exception('সঠিক অ্যাকাউন্ট এবং টাকার পরিমাণ দিন।');
            }

            $customerId = null;
            $custName = trim($_POST['customer_name'] ?? '');
            $custPhone = trim($_POST['customer_phone'] ?? '');
            if ($custName !== '' && $custPhone !== '') {
                $customerId = getOrCreateCustomer($pdo, $custName, $custPhone, $sector === 'Due_Collection' ? 'Others' : $sector);
            }

            $meta = [];
            if ($sector === 'Ticket') {
                $meta = [
                    'pnr' => trim($_POST['pnr'] ?? ''),
                    'flight_date' => $_POST['flight_date'] ?? '',
                    'route' => trim($_POST['route'] ?? '')
                ];
            } elseif ($sector === 'Remittance') {
                $meta = [
                    'sar_amount' => (float)($_POST['sar_amount'] ?? 0),
                    'exchange_rate' => (float)($_POST['exchange_rate'] ?? 0),
                    'service_charge' => (float)($_POST['service_charge'] ?? 0),
                    'bdt_amount' => (float)($_POST['bdt_amount'] ?? 0),
                    'receiver_name' => trim($_POST['receiver_name'] ?? '')
                ];
            } elseif ($sector === 'Cargo') {
                $meta = [
                    'destination' => trim($_POST['destination'] ?? ''),
                    'total_bags' => (int)($_POST['total_bags'] ?? 1),
                    'total_weight' => (float)($_POST['total_weight'] ?? 0)
                ];
            }

            $voucherNo = generateVoucherNo($pdo);
            $stmt = $pdo->prepare("INSERT INTO transactions (voucher_no, tx_type, sector, account_id, customer_id, supplier_id, total_amount, paid_amount, due_amount, meta_json, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$voucherNo, $txType, $sector, $accountId, $customerId, $supplierId, $totalAmount, $paidAmount, $dueAmount, json_encode($meta, JSON_UNESCAPED_UNICODE), $note, $user['id']]);
            $txId = (int)$pdo->lastInsertId();

            if ($txType === 'cash_in') {
                $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE id = ?")->execute([$paidAmount, $accountId]);
                if ($customerId) {
                    if ($sector === 'Due_Collection') {
                        $pdo->prepare("UPDATE customers SET due_amount = GREATEST(0, due_amount - ?) WHERE id = ?")->execute([$paidAmount, $customerId]);
                    } elseif ($dueAmount > 0) {
                        $pdo->prepare("UPDATE customers SET due_amount = due_amount + ? WHERE id = ?")->execute([$dueAmount, $customerId]);
                    }
                }
            } else {
                $pdo->prepare("UPDATE accounts SET balance = balance - ? WHERE id = ?")->execute([$paidAmount, $accountId]);
                if ($supplierId) {
                    if ($dueAmount > 0) {
                        $pdo->prepare("UPDATE suppliers SET due_balance = due_balance + ? WHERE id = ?")->execute([$dueAmount, $supplierId]);
                    } else {
                        $pdo->prepare("UPDATE suppliers SET due_balance = GREATEST(0, due_balance - ?) WHERE id = ?")->execute([$paidAmount, $supplierId]);
                    }
                }
            }

            if ($sector === 'Cargo' && $customerId) {
                $cargoCode = generateCargoCode($pdo);
                $totalBags = max(1, (int)($_POST['total_bags'] ?? 1));
                $totalWeight = (float)($_POST['total_weight'] ?? 0);
                $dest = trim($_POST['destination'] ?? 'Bangladesh');

                $cStmt = $pdo->prepare("INSERT INTO cargo_bookings (cargo_code, transaction_id, customer_id, destination, total_bags, total_weight) VALUES (?, ?, ?, ?, ?, ?)");
                $cStmt->execute([$cargoCode, $txId, $customerId, $dest, $totalBags, $totalWeight]);
                $cargoId = (int)$pdo->lastInsertId();

                $bStmt = $pdo->prepare("INSERT INTO cargo_bags (cargo_booking_id, bag_serial, weight_kg) VALUES (?, ?, ?)");
                $avgWeight = $totalBags > 0 ? round($totalWeight / $totalBags, 2) : 0;
                for ($i = 1; $i <= $totalBags; $i++) {
                    $bagSerial = 'BAG-' . str_pad((string)$i, 3, '0', STR_PAD_LEFT);
                    $bStmt->execute([$cargoId, $bagSerial, $avgWeight]);
                }
            }

            if ($customerId && !empty($_FILES['document']['name']) && $_FILES['document']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
                    $fileName = 'DOC_' . $customerId . '_' . time() . '.' . $ext;
                    $target = __DIR__ . '/uploads/' . $fileName;
                    if (move_uploaded_file($_FILES['document']['tmp_name'], $target)) {
                        $pdo->prepare("INSERT INTO documents (customer_id, doc_type, file_path) VALUES (?, ?, ?)")
                            ->execute([$customerId, $_POST['doc_type'] ?? 'Passport/Iqama', 'uploads/' . $fileName]);
                    }
                }
            }

            logAudit($pdo, $user['id'], 'CREATE', 'transactions', $txId, "Created {$voucherNo} ({$sector}) Amount: {$paidAmount}");
            $pdo->commit();
            echo json_encode(['status' => 'ok', 'voucher_no' => $voucherNo, 'tx_id' => $txId]);
            break;

        case 'delete_transaction':
            if (!hasRole(['admin'])) throw new Exception('ডিলিট করার অনুমতি শুধু অ্যাডমিনের রয়েছে।');
            $txId = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM transactions WHERE id = ?");
            $stmt->execute([$txId]);
            $tx = $stmt->fetch();
            if (!$tx) throw new Exception('লেনদেন পাওয়া যায়নি।');

            $pdo->beginTransaction();
            if ($tx['tx_type'] === 'cash_in') {
                $pdo->prepare("UPDATE accounts SET balance = balance - ? WHERE id = ?")->execute([$tx['paid_amount'], $tx['account_id']]);
            } else {
                $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE id = ?")->execute([$tx['paid_amount'], $tx['account_id']]);
            }
            $pdo->prepare("DELETE FROM transactions WHERE id = ?")->execute([$txId]);
            logAudit($pdo, $user['id'], 'DELETE', 'transactions', $txId, "Deleted {$tx['voucher_no']} Amount: {$tx['paid_amount']}");
            $pdo->commit();
            echo json_encode(['status' => 'ok', 'message' => 'লেনদেন মুছে ফেলা হয়েছে এবং ব্যালেন্স সমন্বয় করা হয়েছে।']);
            break;

        default:
            throw new Exception('Invalid API Action');
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
