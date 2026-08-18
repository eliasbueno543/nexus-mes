<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/nav.php';
exigirPermissao('producao', 'ler');
$csrfToken = gerarTokenCsrf();
$podeEscrever = podeAcessar('producao', 'escrever');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NEXUS MES · Produção</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600&family=IBM+Plex+Sans:wght@400;500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/dashboard.css">
</head>
<body>
<?php renderNav('producao'); ?>

<?php if ($podeEscrever): ?>
<div class="panel">
  <div class="panel-head"><div class="panel-headtext">
    <span class="panel-title">Registrar produção</span>
    <span class="panel-sub">Ao salvar, o produto final entra no estoque e a matéria-prima da ficha técnica é debitada automaticamente</span>
  </div></div>
  <form id="formProducao" style="display:grid; grid-template-columns:1fr 1fr 1fr 1fr auto; gap:12px; align-items:end;">
    <div class="form-row" style="margin:0;"><label>Máquina</label><select class="form-input" id="fMaquina" required></select></div>
    <div class="form-row" style="margin:0;"><label>Produto</label><select class="form-input" id="fProduto" required></select></div>
    <div class="form-row" style="margin:0;"><label>Peças boas</label><input class="form-input" id="fBoa" type="number" min="0" value="0" required></div>
    <div class="form-row" style="margin:0;"><label>Refugo</label><input class="form-input" id="fRefugo" type="number" min="0" value="0"></div>
    <button type="submit" class="btn btn-primary">Registrar</button>
  </form>
  <div id="resultadoConsumo" style="margin-top:14px;"></div>
</div>
<?php endif; ?>

<div class="panel">
  <div class="panel-head"><div class="panel-headtext">
    <span class="panel-title">Eventos de produção recentes</span>
    <span class="panel-sub">Mais recentes primeiro — atualiza a cada 5s</span>
  </div></div>
  <table>
    <thead><tr><th>Quando</th><th>Máquina</th><th>Produto</th><th>Boas</th><th>Refugo</th><th>Turno</th></tr></thead>
    <tbody id="tabelaBody"></tbody>
  </table>
</div>

<div class="toast" id="toast"></div>

<script>
const csrfToken = "<?= htmlspecialchars($csrfToken) ?>";
const podeEscrever = <?= $podeEscrever ? 'true' : 'false' ?>;
const fmtNum = v => Number(v).toLocaleString("pt-BR");

function mostrarToast(msg, tipo){
  const t = document.getElementById("toast");
  t.textContent = msg; t.className = "toast show " + tipo;
  setTimeout(()=> t.className = "toast", 3000);
}

async function carregar(){
  const res = await fetch("/api/producao.php");
  const data = await res.json();

  if (podeEscrever){
    const selMaquina = document.getElementById("fMaquina");
    const selProduto = document.getElementById("fProduto");
    if (!selMaquina.dataset.carregado){
      selMaquina.innerHTML = data.maquinas.map(m => `<option value="${m.id}">${m.nome}</option>`).join("");
      selProduto.innerHTML = data.produtos.map(p => `<option value="${p.id}">${p.nome}</option>`).join("");
      selMaquina.dataset.carregado = "1";
    }
  }

  document.getElementById("tabelaBody").innerHTML = data.eventos.length ? data.eventos.map(e => `
    <tr>
      <td style="font-family:'IBM Plex Mono',monospace; font-size:11.5px; color:#5C6779;">${new Date(e.criado_em).toLocaleTimeString('pt-BR')}</td>
      <td>${e.maquina_nome}</td>
      <td>${e.produto_nome}</td>
      <td style="color:#4CD3C2;">${fmtNum(e.quantidade_boa)}</td>
      <td style="color:${e.quantidade_refugo > 0 ? '#F0665A' : '#5C6779'};">${fmtNum(e.quantidade_refugo)}</td>
      <td>${e.turno ?? '—'}</td>
    </tr>
  `).join("") : `<tr><td colspan="6" class="empty-hint">Nenhum evento de produção registrado ainda.</td></tr>`;
}

document.getElementById("formProducao")?.addEventListener("submit", async (e)=>{
  e.preventDefault();
  const corpo = {
    maquina_id: document.getElementById("fMaquina").value,
    produto_id: document.getElementById("fProduto").value,
    quantidade_boa: document.getElementById("fBoa").value,
    quantidade_refugo: document.getElementById("fRefugo").value,
    turno: "",
    csrf_token: csrfToken,
  };
  const res = await fetch("/api/producao.php", { method:"POST", headers:{"Content-Type":"application/json"}, body: JSON.stringify(corpo) });
  const data = await res.json();
  if (res.ok){
    mostrarToast("Produção registrada — estoque atualizado automaticamente.", "ok");
    document.getElementById("fBoa").value = 0;
    document.getElementById("fRefugo").value = 0;
    if (data.materiais_consumidos.length){
      document.getElementById("resultadoConsumo").innerHTML =
        `<div class="empty-hint">Matéria-prima debitada automaticamente: ${data.materiais_consumidos.map(m=>`${m.produto_id} (−${fmtNum(m.quantidade)})`).join(", ")}</div>`;
    }
    carregar();
  } else {
    mostrarToast(data.erro || "Erro ao registrar.", "err");
  }
});

carregar();
setInterval(carregar, 5000);
</script>
</body>
</html>
