<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/nav.php';
exigirLogin();
$usuario = usuarioLogado();
$csrfToken = gerarTokenCsrf();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NEXUS MES · Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600&family=IBM+Plex+Sans:wght@400;500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/dashboard.css">
</head>
<body>
<?php renderNav('dashboard'); ?>

<div style="display:flex; justify-content:flex-end; margin-bottom:16px;">
  <span class="status-pill"><span class="status-dot" id="statusDot"></span><span id="statusLabel">Atualizando…</span></span>
</div>

<div class="kpi-grid" id="kpiGrid"></div>

<div class="grid-2">
  <div class="panel">
    <div class="panel-head"><div class="panel-headtext"><span class="panel-title">OEE por máquina — hoje</span><span class="panel-sub">Disponibilidade × Performance × Qualidade</span></div></div>
    <table><thead><tr><th>Máquina</th><th>Disponibilidade</th><th>Performance</th><th>Qualidade</th><th>OEE</th></tr></thead><tbody id="oeeBody"></tbody></table>
  </div>
  <div class="panel">
    <div class="panel-head"><div class="panel-headtext"><span class="panel-title">Curva ABC</span><span class="panel-sub">Produtos por participação na receita (12 meses)</span></div></div>
    <div id="abcList"></div>
  </div>
</div>

<div class="grid-2">
  <div class="panel">
    <div class="panel-head"><div class="panel-headtext"><span class="panel-title">Estoque abaixo do mínimo</span><span class="panel-sub">Itens que precisam de reposição</span></div></div>
    <table><thead><tr><th>Item</th><th>Local</th><th>Qtd.</th><th>Mínimo</th></tr></thead><tbody id="estoqueBaixoBody"></tbody></table>
  </div>
  <div class="panel">
    <div class="panel-head"><div class="panel-headtext"><span class="panel-title">Alertas automáticos</span><span class="panel-sub">Gerados pelo sistema, clique para resolver</span></div></div>
    <div id="alertasList"></div>
  </div>
</div>

<script>
const csrfToken = "<?= htmlspecialchars($csrfToken) ?>";
const fmtBRL = v => (v||0).toLocaleString("pt-BR",{style:"currency",currency:"BRL"});
const fmtNum = v => (v||0).toLocaleString("pt-BR");
const fmtPct = v => ((v||0)*100).toFixed(1) + "%";

function badge(label, tone){ return `<span class="badge b-${tone}">${label}</span>`; }

async function carregarKpis(){
  try{
    const res = await fetch("/api/kpis.php");
    if (!res.ok) throw new Error("erro na API");
    const data = await res.json();
    render(data);
    document.getElementById("statusDot").style.background = "#4CD3C2";
    document.getElementById("statusLabel").textContent = "Ao vivo — atualizado agora";
  }catch(err){
    document.getElementById("statusDot").style.background = "#F0665A";
    document.getElementById("statusLabel").textContent = "Sem conexão com a API";
  }
}

function render(data){
  document.getElementById("kpiGrid").innerHTML = `
    <div class="panel kpi-card" style="--kpi-accent:#5B8DEF"><div class="kpi-label">Receita do mês</div><div class="kpi-value">${fmtBRL(data.vendas_mes.receita_mes)}</div></div>
    <div class="panel kpi-card" style="--kpi-accent:#4CD3C2"><div class="kpi-label">Unidades vendidas no mês</div><div class="kpi-value">${fmtNum(data.vendas_mes.unidades_mes)}</div></div>
    <div class="panel kpi-card" style="--kpi-accent:${data.estoque_baixo.length?'#F0665A':'#4CD3C2'}"><div class="kpi-label">Itens em falta</div><div class="kpi-value">${data.estoque_baixo.length}</div></div>
    <div class="panel kpi-card" style="--kpi-accent:#F5A94E"><div class="kpi-label">Alertas em aberto</div><div class="kpi-value">${data.alertas.length}</div></div>
  `;

  document.getElementById("oeeBody").innerHTML = data.oee_hoje.length ? data.oee_hoje.map(m=>`
    <tr><td>${m.maquina_nome}</td><td>${fmtPct(m.disponibilidade)}</td><td>${fmtPct(m.performance)}</td><td>${fmtPct(m.qualidade)}</td>
    <td>${badge(fmtPct(m.oee), m.oee>0.85?'teal':m.oee>0.6?'amber':'red')}</td></tr>`).join("")
    : `<tr><td colspan="5" class="empty-hint">Sem eventos de produção registrados hoje ainda.</td></tr>`;

  document.getElementById("abcList").innerHTML = data.curva_abc.length ? data.curva_abc.map((p,idx)=>`
    <div class="rank-row"><span class="rank-num">${idx+1}</span>
      <div style="flex:1;"><div style="display:flex; justify-content:space-between;"><span>${p.nome}</span>
      <span style="font-family:'IBM Plex Mono',monospace; font-size:12px; color:#93A0B4;">${fmtBRL(p.receita_total)}</span></div></div>
      ${badge('classe ' + p.classe, p.classe==='A'?'teal':p.classe==='B'?'amber':'neutral')}
    </div>`).join("") : `<div class="empty-hint">Sem vendas registradas nos últimos 12 meses.</div>`;

  document.getElementById("estoqueBaixoBody").innerHTML = data.estoque_baixo.length ? data.estoque_baixo.map(i=>`
    <tr><td>${i.nome}</td><td style="font-family:'IBM Plex Mono',monospace;">${i.localizacao_id}</td>
    <td>${fmtNum(i.quantidade)}</td><td style="color:#5C6779;">${fmtNum(i.quantidade_minima)}</td></tr>`).join("")
    : `<tr><td colspan="4" class="empty-hint">Nenhum item abaixo do mínimo.</td></tr>`;

  document.getElementById("alertasList").innerHTML = data.alertas.length ? data.alertas.map(a=>`
    <div class="rank-row" style="cursor:pointer;" onclick="resolverAlerta(${a.id})">
      <div style="flex:1;">
        <div style="display:flex; justify-content:space-between; align-items:center;">
          <span>${a.mensagem}</span>${badge(a.nivel, a.nivel==='critico'?'red':a.nivel==='atencao'?'amber':'neutral')}
        </div>
      </div>
    </div>`).join("") : `<div class="empty-hint">Nenhum alerta em aberto.</div>`;
}

async function resolverAlerta(id){
  await fetch("/api/alertas.php", {
    method: "POST", headers: {"Content-Type":"application/json"},
    body: JSON.stringify({ id, csrf_token: csrfToken })
  });
  carregarKpis();
}

carregarKpis();
setInterval(carregarKpis, 5000); // atualização automática a cada 5s
</script>
</body>
</html>
