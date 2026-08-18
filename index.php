<?php
require_once __DIR__ . '/includes/auth.php';

iniciarSessaoSegura();

// já logado? manda para o lugar certo dependendo do nível
if ($usuario = usuarioLogado()) {
    header('Location: ' . ($usuario['nivel'] === 'entregador' ? '/entregador/app.php' : '/views/dashboard.php'));
    exit;
}

$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf($_POST['csrf_token'] ?? null)) {
        $erro = 'Sessão inválida, recarregue a página e tente de novo.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $senha = $_POST['senha'] ?? '';

        if ($email === '' || $senha === '') {
            $erro = 'Preencha e-mail e senha.';
        } else {
            $resultado = tentarLogin($email, $senha);
            if ($resultado['ok']) {
                $destino = usuarioLogado()['nivel'] === 'entregador' ? '/entregador/app.php' : '/views/dashboard.php';
                header('Location: ' . $destino);
                exit;
            }
            $erro = $resultado['erro'];
        }
    }
}

$csrfToken = gerarTokenCsrf();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NEXUS MES · Login</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600&family=IBM+Plex+Sans:wght@400;500&display=swap" rel="stylesheet">
<style>
  :root{ --bg:#0D1117; --panel:#151B23; --border:#242D3A; --text:#EDF0F5; --text-dim:#93A0B4; --amber:#F5A94E; --red:#F0665A; }
  *{box-sizing:border-box; margin:0; padding:0;}
  body{
    background: radial-gradient(circle at 20% 20%, rgba(91,141,239,.08), transparent 45%), var(--bg);
    color:var(--text); font-family:'IBM Plex Sans',sans-serif;
    min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px;
  }
  .card{ background:var(--panel); border:1px solid var(--border); border-radius:16px; padding:36px 34px; width:100%; max-width:380px;
    box-shadow:0 20px 60px -20px rgba(0,0,0,.6); }
  .brand{ display:flex; align-items:center; gap:10px; margin-bottom:26px; }
  .brand-mark{ width:36px; height:36px; border-radius:9px; background:linear-gradient(135deg,#3D2E17,#182A4A); display:flex; align-items:center; justify-content:center; }
  .brand-title{ font-family:'Space Grotesk',sans-serif; font-size:16px; font-weight:600; }
  .brand-sub{ font-size:11.5px; color:var(--text-dim); margin-top:2px; }
  label{ display:block; font-size:12.5px; color:var(--text-dim); margin-bottom:6px; margin-top:16px; }
  input{ width:100%; background:#0F151C; border:1px solid var(--border); border-radius:9px; padding:11px 13px;
    color:var(--text); font-size:14px; font-family:inherit; outline:none; }
  input:focus{ border-color:var(--amber); }
  button{ width:100%; margin-top:24px; background:var(--amber); color:#241804; border:none; border-radius:9px;
    padding:12px; font-size:14px; font-weight:600; cursor:pointer; font-family:inherit; }
  button:hover{ filter:brightness(1.06); }
  .erro{ background:#3A1D1C; color:var(--red); border-radius:8px; padding:10px 13px; font-size:12.5px; margin-top:16px; }
  .rodape{ text-align:center; font-size:11px; color:var(--text-dim); margin-top:22px; }
</style>
</head>
<body>
  <div class="card">
    <div class="brand">
      <div class="brand-mark">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#F5A94E" stroke-width="2"><circle cx="12" cy="12" r="2"/><path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-8.49a6 6 0 0 0 0 8.49M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/></svg>
      </div>
      <div>
        <div class="brand-title">NEXUS MES</div>
        <div class="brand-sub">Produção · Estoque · Logística</div>
      </div>
    </div>

    <form method="POST" action="/index.php" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

      <label for="email">E-mail</label>
      <input type="email" id="email" name="email" required autofocus>

      <label for="senha">Senha</label>
      <input type="password" id="senha" name="senha" required>

      <?php if ($erro): ?>
        <div class="erro"><?= htmlspecialchars($erro) ?></div>
      <?php endif; ?>

      <button type="submit">Entrar</button>
    </form>

    <div class="rodape">Acesso restrito · uso interno</div>
  </div>
</body>
</html>
