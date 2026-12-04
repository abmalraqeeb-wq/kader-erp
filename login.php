<?php
session_start();
require_once 'config.php';

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    if (!empty($username) && !empty($password)) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];

            header("Location: index.php");
            exit;
        } else {
            $error = 'ইউজারনেম বা পাসওয়ার্ড ভুল হয়েছে! / Invalid Username or Password!';
        }
    } else {
        $error = 'সবগুলো ঘর পূরণ করুন। / Please fill all fields.';
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login - <?= SHOP_NAME ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
  <style>
    body {
      background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      font-family: 'Segoe UI', Tahoma, sans-serif;
    }
    .login-card {
      background: #ffffff;
      border-radius: 16px;
      padding: 32px 28px;
      width: 100%;
      max-width: 420px;
      box-shadow: 0 15px 35px rgba(0,0,0,0.3);
      border-top: 5px solid #d97706;
    }
    .brand-icon {
      width: 60px;
      height: 60px;
      background: #eff6ff;
      color: #1e3a8a;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 26px;
      margin: 0 auto 12px;
    }
    .btn-login {
      background: #1e3a8a;
      color: #fff;
      font-weight: 600;
      padding: 10px;
      border-radius: 10px;
    }
    .btn-login:hover { background: #0f172a; color: #fff; }
  </style>
</head>
<body>

<div class="login-card">
  <div class="text-center mb-4">
    <div class="brand-icon"><i class="fas fa-plane-departure"></i></div>
    <h5 class="fw-bold text-dark mb-1"><?= SHOP_NAME ?></h5>
    <small class="text-muted d-block"><i class="fas fa-location-dot me-1"></i><?= SHOP_ADDRESS ?></small>
    <small class="text-primary fw-bold"><i class="fas fa-phone me-1"></i><?= SHOP_PHONE ?></small>
  </div>

  <?php if ($error): ?>
    <div class="alert alert-danger py-2 small text-center"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="POST" autocomplete="off">
    <div class="mb-3">
      <label class="form-label small fw-bold text-secondary">ইউজারনেম / Username</label>
      <div class="input-group">
        <span class="input-group-text bg-light"><i class="fas fa-user text-muted"></i></span>
        <input type="text" name="username" class="form-control" placeholder="admin বা staff" required autofocus>
      </div>
    </div>

    <div class="mb-4">
      <label class="form-label small fw-bold text-secondary">পাসওয়ার্ড / Password</label>
      <div class="input-group">
        <span class="input-group-text bg-light"><i class="fas fa-lock text-muted"></i></span>
        <input type="password" name="password" id="passInput" class="form-control" placeholder="••••••••" required>
        <button class="btn btn-outline-secondary" type="button" onclick="togglePass()"><i class="fas fa-eye" id="eyeIcon"></i></button>
      </div>
    </div>

    <button type="submit" class="btn btn-login w-100 shadow-sm">
      <i class="fas fa-right-to-bracket me-1"></i> প্রবেশ করুন / Login
    </button>
  </form>
</div>

<script>
  function togglePass() {
    const inp = document.getElementById('passInput');
    const icon = document.getElementById('eyeIcon');
    if (inp.type === 'password') {
      inp.type = 'text';
      icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
      inp.type = 'password';
      icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
  }
</script>
</body>
</html>