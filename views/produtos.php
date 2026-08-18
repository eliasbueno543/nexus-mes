<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/nav.php';
exigirPermissao('produtos', 'ler');
$csrfToken = gerarTokenCsrf();
$podeEscrever = podeAcessar('produtos', 'escrever');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NEXUS MES · Produtos</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600&family=IBM+Plex+Sans:wght@400;500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/dashboard.css">
</head>
<body>
<?php renderNav('produtos'); ?>

<div class="panel">
  <div class="toolbar">
    <div class="panel-headtext">
      <span class="panel-title">Produtos e matéria-prima</span>
      <span class="panel-sub">Cadastro usado por estoque, produção e vendas</span>
    </div>
    <div style="display:flex; gap:8px;">
      <div class="search-box">
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#5C6779" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
        <input id="busca" placeholder="buscar por nome ou código">
      </div>
      <select id="filtroTipo">
        <option value="Todos">Todos os tipos</option>
        <option value="materia_prima">Matéria-prima</option>
        <option value="produto_final">Produto final</option>
      </select>
      <?php if ($podeEscrever): ?>
        <button class="btn btn-primary" onclick="abrirModal()">+ Novo produto</button>
      <?php endif; ?>
    </div>
  </div>

  <table>
    <thead><tr>
      <th>Código</th><th>Nome</th><th>Tipo</th><th>Unidade</th><th>Preço venda</th><th>Custo</th><th>Status</th>
      <?php if ($podeEscrever): ?><th></th><?php endif; ?>
    </tr></thead>
    <tbody id="tabelaBody"></tbody>
  </table>
</div>

<?php if ($podeEscrever): ?>
<div class="modal-backdrop" id="modalBackdrop">
  <div class="modal">
    <h3 id="modalTitulo">Novo produto</h3>
    <form id="formProduto">
      <input type="hidden" id="modoEdicao" value="criar">
      <div class="form-row">
        <label>Código (ex: MP-1050 ou PA-3020)</label>
        <input class="form-input" id="fId" required>
      </div>
      <div class="form-row">
        <label>Nome</label>
        <input class="form-input" id="fNome" required>
      </div>
      <div class="form-row">
        <label>Tipo</label>
        <select class="form-input" id="fTipo" required>
          <option value="materia_prima">Matéria-prima</option>
          <option value="produto_final">Produto final</option>
        </select>
      </div>
      <div class="form-row">
        <label>Unidade</label>
        <input class="form-input" id="fUnidade" value="un">
      </div>
      <div class="form-row">
        <label>Preço de venda (R$, opcional)</label>
        <input class="form-input" id="fPreco" type="number" step="0.01">
      </div>
      <div class="form-row">
        <label>Custo unitário (R$, opcional)</label>
        <input class="form-input" id="fCusto" type="number" step="0.01">
      </div>
      <div class="modal-actions">
        <button type="button" class="btn" onclick="fecharModal()">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="toast" id="toast"></div>

<script>
const csrfToken = "<?= htmlspecialchars($csrfToken) ?>";
const podeEscrever = <?= $podeEscrever ? 'true' : 'false' ?>;
const fmtBRL = v => v==null ? "—" : Number(v).toLocaleString("pt-BR",{style:"currency",currency:"BRL"});
const badge = (l,t) => `<span class="badge b-${t}">${l}</span>`;

function mostrarToast(msg, tipo){
  const t = document.getElementById("toast");
  t.textContent = msg; t.className = "toast show " + tipo;
  setTimeout(()=> t.className = "toast", 2500);
}

async function carregar(){
  const busca = document.getElementById("busca").value;
  const tipo = document.getElementById("filtroTipo").value;
  const params = new URLSearchParams({ busca, tipo });
  const res = await fetch("/api/produtos.php?" + params.toString());
  const data = await res.json();

  document.getElementById("tabelaBody").innerHTML = data.produtos.map(p => `
    <tr>
      <td style="font-family:'IBM Plex Mono',monospace; color:#93A0B4;">${p.id}</td>
      <td>${p.nome}</td>
      <td>${badge(p.tipo === 'materia_prima' ? 'Matéria-prima' : 'Produto final', p.tipo === 'materia_prima' ? 'neutral' : 'teal')}</td>
      <td>${p.unidade}</td>
      <td>${fmtBRL(p.preco_venda)}</td>
      <td>${fmtBRL(p.custo_unitario)}</td>
      <td>${badge(p.ativo ? 'ativo' : 'inativo', p.ativo ? 'teal' : 'red')}</td>
      ${podeEscrever ? `<td class="row-actions">
        <button onclick='editar(${JSON.stringify(p)})'>Editar</button>
        <button onclick="inativar('${p.id}')">Inativar</button>
      </td>` : ''}
    </tr>
  `).join("") || `<tr><td colspan="8" class="empty-hint">Nenhum produto encontrado.</td></tr>`;
}

document.getElementById("busca").addEventListener("input", debounce(carregar, 300));
document.getElementById("filtroTipo").addEventListener("change", carregar);
function debounce(fn, ms){ let t; return (...a)=>{ clearTimeout(t); t=setTimeout(()=>fn(...a), ms); }; }

function abrirModal(){
  document.getElementById("modalTitulo").textContent = "Novo produto";
  document.getElementById("modoEdicao").value = "criar";
  document.getElementById("formProduto").reset();
  document.getElementById("fId").disabled = false;
  document.getElementById("modalBackdrop").classList.add("open");
}
function editar(p){
  document.getElementById("modalTitulo").textContent = "Editar produto";
  document.getElementById("modoEdicao").value = "editar";
  document.getElementById("fId").value = p.id;
  document.getElementById("fId").disabled = true; // código não muda depois de criado
  document.getElementById("fNome").value = p.nome;
  document.getElementById("fTipo").value = p.tipo;
  document.getElementById("fUnidade").value = p.unidade;
  document.getElementById("fPreco").value = p.preco_venda ?? '';
  document.getElementById("fCusto").value = p.custo_unitario ?? '';
  document.getElementById("modalBackdrop").classList.add("open");
}
function fecharModal(){ document.getElementById("modalBackdrop").classList.remove("open"); }

document.getElementById("formProduto")?.addEventListener("submit", async (e)=>{
  e.preventDefault();
  const modo = document.getElementById("modoEdicao").value;
  const corpo = {
    id: document.getElementById("fId").value.trim(),
    nome: document.getElementById("fNome").value.trim(),
    tipo: document.getElementById("fTipo").value,
    unidade: document.getElementById("fUnidade").value.trim() || 'un',
    preco_venda: document.getElementById("fPreco").value,
    custo_unitario: document.getElementById("fCusto").value,
    ativo: true,
    csrf_token: csrfToken,
  };
  const res = await fetch("/api/produtos.php", {
    method: modo === "criar" ? "POST" : "PUT",
    headers: {"Content-Type":"application/json"},
    body: JSON.stringify(corpo),
  });
  const data = await res.json();
  if (res.ok){
    mostrarToast("Produto salvo com sucesso.", "ok");
    fecharModal(); carregar();
  } else {
    mostrarToast(data.erro || "Erro ao salvar.", "err");
  }
});

async function inativar(id){
  if (!confirm("Inativar este produto? Ele deixa de aparecer nas listagens, mas o histórico é mantido.")) return;
  const res = await fetch("/api/produtos.php", {
    method: "DELETE", headers: {"Content-Type":"application/json"},
    body: JSON.stringify({ id, csrf_token: csrfToken }),
  });
  if (res.ok){ mostrarToast("Produto inativado.", "ok"); carregar(); }
  else mostrarToast("Erro ao inativar.", "err");
}

carregar();
</script>
</body>
</html>
