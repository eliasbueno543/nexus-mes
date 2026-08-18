<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/nav.php';
exigirPermissao('alertas', 'ler');
$csrfToken = gerarTokenCsrf();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NEXUS MES · Alertas</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600&family=IBM+Plex+Sans:wght@400;500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/dashboard.css">
</head>
<body>
<?php renderNav('alertas'); ?>

<div class="panel">
  <div class="toolbar">
    <div class="panel-headtext">
      <span class="panel-title">Alertas do sistema</span>
      <span class="panel-sub">Gerados automaticamente pelo worker (estoque, produção, OEE) — ver docs/INSTALACAO.md para agendar</span>
    </div>
    <select id="filtro">
      <option value="abertos">Em aberto</option>
      <option value="todos">Todos</option>
    </select>
  </div>
  <table>
    <thead><tr><th>Nível</th><th>Tipo</th><th>Mensagem</th><th>Criado em</th><th>Status</th><th></th></tr></thead>
    <tbody id="tabelaBody"></tbody>
  </table>
</div>

<div class="toast" id="toast"></div>

<script>
const csrfToken = "<?= htmlspecialchars($csrfToken) ?>";
const badge = (l,t) => `<span class="badge b-${t}">${l}</span>`;

function mostrarToast(msg, tipo){
  const t = document.getElementById("toast");
  t.textContent = msg; t.className = "toast show " + tipo;
  setTimeout(()=> t.className = "toast", 2500);
}

async function carregar(){
  const res = await fetch("/api/alertas.php");
  const data = await res.json();
  const filtro = document.getElementById("filtro").value;
  const lista = filtro === "abertos" ? data.alertas.filter(a=>!a.resolvido) : data.alertas;

  document.getElementById("tabelaBody").innerHTML = lista.length ? lista.map(a => `
    <tr>
      <td>${badge(a.nivel, a.nivel==='critico'?'red':a.nivel==='atencao'?'amber':'neutral')}</td>
      <td style="font-family:'IBM Plex Mono',monospace; font-size:11.5px; color:#93A0B4;">${a.tipo}</td>
      <td>${a.mensagem}</td>
      <td style="font-family:'IBM Plex Mono',monospace; font-size:11.5px; color:#5C6779;">${new Date(a.criado_em).toLocaleString('pt-BR')}</td>
      <td>${badge(a.resolvido ? 'resolvido' : 'aberto', a.resolvido ? 'teal' : 'amber')}</td>
      <td class="row-actions">${a.resolvido ? '' : `<button onclick="resolver(${a.id})">Resolver</button>`}</td>
    </tr>
  `).join("") : `<tr><td colspan="6" class="empty-hint">Nenhum alerta encontrado.</td></tr>`;
}

async function resolver(id){
  await fetch("/api/alertas.php", {
    method: "POST", headers: {"Content-Type":"application/json"},
    body: JSON.stringify({ id, csrf_token: csrfToken }),
  });
  mostrarToast("Alerta resolvido.", "ok");
  carregar();
}

document.getElementById("filtro").addEventListener("change", carregar);
carregar();
</script>
</body>
</html>
