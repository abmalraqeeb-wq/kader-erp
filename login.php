<?php
require_once __DIR__ . '/config/helpers.php';

if (!empty($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND status = 1 LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user'] = [
            'id' => $user['id'],
            'name' => $user['name'],
            'username' => $user['username'],
            'role' => $user['role']
        ];
        header('Location: index.php');
        exit;
    } else {
        $error = 'ভুল ইউজারনেম অথবা পাসওয়ার্ড!';
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= htmlspecialchars(COMPANY_NAME) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gradient-to-br from-[#061329] via-[#0b1f42] to-[#050d1d] flex items-center justify-center p-4 text-white">
    <div class="w-full max-w-md bg-white/10 backdrop-blur-xl border border-amber-400/30 rounded-2xl p-8 shadow-2xl">
        <div class="text-center mb-6">
            <div class="w-16 h-16 mx-auto rounded-2xl bg-gradient-to-tr from-amber-500 to-yellow-300 text-slate-950 font-extrabold text-2xl flex items-center justify-center shadow-lg">ERP</div>
            <h1 class="text-xl font-bold mt-4 text-amber-300"><?= htmlspecialchars(COMPANY_NAME) ?></h1>
            <p class="text-xs text-slate-300 mt-1">স্টাফ ও অ্যাডমিন পোর্টাল লগইন</p>
        </div>
        <?php if ($error): ?>
            <div class="bg-red-500/20 border border-red-400 text-red-200 text-sm px-4 py-2 rounded-lg mb-4"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form method="POST" class="space-y-4">
            <div>
                <label class="block text-xs text-amber-200 mb-1">ইউজারনেম</label>
                <input type="text" name="username" required class="w-full px-4 py-2.5 rounded-xl bg-slate-900/70 border border-white/15 focus:border-amber-400 outline-none text-sm" placeholder="admin">
            </div>
            <div>
                <label class="block text-xs text-amber-200 mb-1">পাসওয়ার্ড</label>
                <input type="password" name="password" required class="w-full px-4 py-2.5 rounded-xl bg-slate-900/70 border border-white/15 focus:border-amber-400 outline-none text-sm" placeholder="••••••••">
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-amber-500 to-yellow-400 text-slate-950 font-bold text-sm hover:opacity-95 transition">লগইন করুন</button>
        </form>
    </div>
</body>
</html>
