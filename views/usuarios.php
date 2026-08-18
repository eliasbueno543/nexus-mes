<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/nav.php';
exigirLogin();
$usuario = usuarioLogado();
if ($usuario['nivel'] !== 'admin') {
    http_response_code(403);
    die('Acesso negado — apenas administradores gerenciam usuários.');
}
$csrfToken = gerarTokenCsrf();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NEXUS MES · Usuários</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600&family=IBM+Plex+Sans:wght@400;500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/dashboard.css">
</head>
<body>
<?php renderNav('usuarios'); ?>

<div class="panel">
  <div class="toolbar">
    <div class="panel-headtext">
      <span class="panel-title">Usuários e níveis de acesso</span>
      <span class="panel-sub">Cada nível define quais módulos a pessoa pode ler/editar</span>
    </div>
    <button class="btn btn-primary" onclick="abrirModalNovo()">+ Novo usuário</button>
  </div>

  <table>
    <thead><tr><th>Nome</th><th>E-mail</th><th>Nível</th><th>Status</th><th>Último login</th><th></th></tr></thead>
    <tbody id="tabelaBody"></tbody>
  </table>
</div>

<div class="modal-backdrop" id="modalNovo">
  <div class="modal">
    <h3>Novo usuário</h3>
    <form id="formNovo">
      <div class="form-row"><label>Nome</label><input class="form-input" id="nNome" required></div>
      <div class="form-row"><label>E-mail</label><input class="form-input" id="nEmail" type="email" required></div>
      <div class="form-row"><label>Senha temporária (mín. 8 caracteres)</label><input class="form-input" id="nSenha" type="password" minlength="8" required></div>
      <div class="form-row"><label>Nível de acesso</label><select class="form-input" id="nNivel" required></select></div>
      <div class="modal-actions">
        <button type="button" class="btn" onclick="fechar('modalNovo')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Criar usuário</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="modalEditar">
  <div class="modal">
    <h3>Editar usuário</h3>
    <form id="formEditar">
      <input type="hidden" id="eId">
      <div class="form-row"><label>Nível de acesso</label><select class="form-input" id="eNivel" required></select></div>
      <div class="form-row">
        <label><input type="checkbox" id="eAtivo"> Usuário ativo</label>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn" onclick="fechar('modalEditar')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar</button>
      </div>
    </form>
    <hr style="border-color:var(--border); margin:16px 0;">
    <div class="form-row"><label>Redefinir senha (deixe em branco para não alterar)</label><input class="form-input" id="eNovaSenha" type="password" minlength="8"></div>
    <button class="btn" onclick="redefinirSenha()">Redefinir senha</button>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
const csrfToken = "<?= htmlspecialchars($csrfToken) ?>";
const usuarioAtualId = "<?= htmlspecialchars($usuario['id']) ?>";
const badge = (l,t) => `<span class="badge b-${t}">${l}</span>`;
let niveis = [];

function mostrarToast(msg, tipo){
  const t = document.getElementById("toast");
  t.textContent = msg; t.className = "toast show " + tipo;
  setTimeout(()=> t.className = "toast", 2500);
}
function abrir(id){ document.getElementById(id).classList.add("open"); }
function fechar(id){ document.getElementById(id).classList.remove("open"); }

async function carregarNiveis(){
  const res = await fetch("/api/niveis_acesso.php");
  const data = await res.json();
  niveis = data.niveis;
  const opts = niveis.map(n => `<option value="${n.id}">${n.nome}</option>`).join("");
  document.getElementById("nNivel").innerHTML = opts;
  document.getElementById("eNivel").innerHTML = opts;
}

async function carregarUsuarios(){
  const res = await fetch("/api/usuarios.php");
  const data = await res.json();
  document.getElementById("tabelaBody").innerHTML = data.usuarios.map(u => `
    <tr>
      <td>${u.nome} ${u.id === usuarioAtualId ? '<span style="color:#5C6779; font-size:11px;">(você)</span>' : ''}</td>
      <td style="color:#93A0B4;">${u.email}</td>
      <td>${badge(u.nivel_nome, 'neutral')}</td>
      <td>${badge(u.ativo ? 'ativo' : 'inativo', u.ativo ? 'teal' : 'red')}</td>
      <td style="font-family:'IBM Plex Mono',monospace; font-size:11.5px; color:#5C6779;">${u.ultimo_login ? new Date(u.ultimo_login).toLocaleString('pt-BR') : 'nunca'}</td>
      <td class="row-actions"><button onclick='abrirEdicao(${JSON.stringify(u)})'>Editar</button></td>
    </tr>
  `).join("");
}

function abrirModalNovo(){ document.getElementById("formNovo").reset(); abrir("modalNovo"); }

document.getElementById("formNovo").addEventListener("submit", async (e)=>{
  e.preventDefault();
  const corpo = {
    nome: document.getElementById("nNome").value.trim(),
    email: document.getElementById("nEmail").value.trim(),
    senha: document.getElementById("nSenha").value,
    nivel_acesso_id: document.getElementById("nNivel").value,
    csrf_token: csrfToken,
  };
  const res = await fetch("/api/usuarios.php", { method:"POST", headers:{"Content-Type":"application/json"}, body: JSON.stringify(corpo) });
  const data = await res.json();
  if (res.ok){ mostrarToast("Usuário criado.", "ok"); fechar("modalNovo"); carregarUsuarios(); }
  else mostrarToast(data.erro || "Erro ao criar usuário.", "err");
});

let usuarioEmEdicao = null;
function abrirEdicao(u){
  usuarioEmEdicao = u;
  document.getElementById("eId").value = u.id;
  document.getElementById("eNivel").value = u.nivel_id;
  document.getElementById("eAtivo").checked = u.ativo;
  document.getElementById("eNovaSenha").value = "";
  abrir("modalEditar");
}

document.getElementById("formEditar").addEventListener("submit", async (e)=>{
  e.preventDefault();
  const corpo = {
    id: document.getElementById("eId").value,
    nivel_acesso_id: document.getElementById("eNivel").value,
    ativo: document.getElementById("eAtivo").checked,
    csrf_token: csrfToken,
  };
  const res = await fetch("/api/usuarios.php", { method:"PATCH", headers:{"Content-Type":"application/json"}, body: JSON.stringify(corpo) });
  const data = await res.json();
  if (res.ok){ mostrarToast("Usuário atualizado.", "ok"); fechar("modalEditar"); carregarUsuarios(); }
  else mostrarToast(data.erro || "Erro ao atualizar.", "err");
});

async function redefinirSenha(){
  const novaSenha = document.getElementById("eNovaSenha").value;
  if (novaSenha.length < 8){ mostrarToast("A senha precisa ter pelo menos 8 caracteres.", "err"); return; }
  const res = await fetch("/api/usuarios.php", {
    method:"PUT", headers:{"Content-Type":"application/json"},
    body: JSON.stringify({ acao:"resetar_senha", id: document.getElementById("eId").value, nova_senha: novaSenha, csrf_token: csrfToken }),
  });
  if (res.ok) mostrarToast("Senha redefinida.", "ok");
  else mostrarToast("Erro ao redefinir senha.", "err");
}

carregarNiveis().then(carregarUsuarios);
</script>
</body>
</html>
