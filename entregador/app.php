<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/entregas.php';
exigirLogin();

$usuario = usuarioLogado();
$entregador = entregadorAtual();

if (!$entregador) {
    http_response_code(403);
    die('Este usuário não está vinculado a um cadastro de entregador. Peça para um administrador cadastrá-lo em Usuários, com o nível "entregador", e depois vincular na tabela entregadores.');
}

$csrfToken = gerarTokenCsrf();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>NEXUS Entregas</title>
<link rel="manifest" href="/entregador/manifest.json">
<meta name="theme-color" content="#0D1117">
<link rel="apple-touch-icon" href="/entregador/assets/icon-192.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600&family=IBM+Plex+Sans:wght@400;500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/entregador/assets/app.css">
</head>
<body>

<div class="topbar">
  <div class="brand">
    <div class="brand-mark"><img src="/entregador/assets/icon-192.png" alt="" width="22" height="22"></div>
    <div>
      <div class="brand-title">NEXUS Entregas</div>
      <div class="brand-sub"><?= htmlspecialchars($usuario['nome']) ?></div>
    </div>
  </div>
  <div class="gps-pill" id="gpsPill"><span class="dot" id="gpsDot"></span><span id="gpsLabel">GPS parado</span></div>
</div>

<div class="actions-row">
  <button class="btn-block" id="btnToggleGps">Iniciar rota (ativar GPS)</button>
  <button class="btn-outline" id="btnRecalcular">Recalcular rota</button>
</div>

<div id="offlineBanner" class="offline-banner" style="display:none;">
  Sem conexão — as ações continuam sendo salvas no aparelho e enviadas assim que a internet voltar.
</div>

<div class="filtro-row">
  <button class="chip active" data-status="">Pendentes</button>
  <button class="chip" data-status="todas">Todas de hoje</button>
</div>

<div id="listaEntregas" class="lista-entregas"></div>

<!-- modal de confirmação de entrega -->
<div class="modal-backdrop" id="modalEntrega">
  <div class="modal">
    <h3>Confirmar entrega</h3>
    <p class="modal-sub" id="modalCliente"></p>

    <div class="form-row">
      <label>Foto do comprovante</label>
      <input type="file" id="fotoInput" accept="image/*" capture="environment">
      <div id="fotoPreviewWrap"></div>
    </div>

    <div class="form-row">
      <label>Observação (opcional)</label>
      <textarea id="observacaoInput" rows="2" placeholder="Ex: entregue na portaria"></textarea>
    </div>

    <div class="modal-actions">
      <button type="button" class="btn-outline" onclick="fecharModal()">Cancelar</button>
      <button type="button" class="btn-primary" id="btnConfirmarEntrega">Confirmar entrega</button>
    </div>
    <button type="button" class="btn-danger-link" id="btnMarcarFalha">Marcar como não entregue</button>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
  window.CSRF_TOKEN = "<?= htmlspecialchars($csrfToken) ?>";
  window.ENTREGADOR_ID = "<?= htmlspecialchars($entregador['id']) ?>";
</script>
<script src="/entregador/assets/app.js"></script>
</body>
</html>
