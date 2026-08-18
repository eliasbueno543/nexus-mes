/**
 * App do entregador.
 * Notas de design importantes:
 *  - GPS: usa watchPosition, envia a cada ~15s (não a cada mudança, para
 *    não gastar bateria/dados à toa).
 *  - Fila offline: pings de GPS e mudanças de status que falharem por falta
 *    de conexão são guardados no localStorage e reenviados sozinhos quando
 *    a internet volta. Fotos de comprovante PRECISAM de conexão no momento
 *    do envio (guardar imagem binária offline é bem mais complexo — fica
 *    para uma iteração futura se for necessário no seu caso de uso).
 */

const FILA_KEY = "nexus_fila_offline";
let watchId = null;
let entregaEmEdicao = null;
let filtroAtual = "";

/* ---------- service worker ---------- */
if ("serviceWorker" in navigator) {
  navigator.serviceWorker.register("/entregador/sw.js").catch(() => {});
}

/* ---------- utilitários ---------- */
function mostrarToast(msg, tipo = "ok") {
  const t = document.getElementById("toast");
  t.textContent = msg;
  t.className = "toast show " + tipo;
  setTimeout(() => (t.className = "toast"), 3000);
}

function atualizarBannerOffline() {
  document.getElementById("offlineBanner").style.display = navigator.onLine ? "none" : "block";
}
window.addEventListener("online", () => { atualizarBannerOffline(); processarFila(); });
window.addEventListener("offline", atualizarBannerOffline);
atualizarBannerOffline();

/* ---------- fila offline (GPS e mudanças de status) ---------- */
function enfileirar(item) {
  const fila = JSON.parse(localStorage.getItem(FILA_KEY) || "[]");
  fila.push({ ...item, tentativas: 0 });
  localStorage.setItem(FILA_KEY, JSON.stringify(fila));
}

async function processarFila() {
  let fila = JSON.parse(localStorage.getItem(FILA_KEY) || "[]");
  if (!fila.length || !navigator.onLine) return;

  const restante = [];
  for (const item of fila) {
    try {
      const res = await fetch(item.url, {
        method: item.method,
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(item.body),
      });
      if (!res.ok) throw new Error("falhou");
    } catch {
      item.tentativas++;
      if (item.tentativas < 5) restante.push(item); // desiste após 5 tentativas
    }
  }
  localStorage.setItem(FILA_KEY, JSON.stringify(restante));
  if (restante.length === 0 && fila.length > 0) mostrarToast("Dados pendentes sincronizados.", "ok");
}
setInterval(processarFila, 15000);

async function enviarOuEnfileirar(url, method, body) {
  try {
    const res = await fetch(url, { method, headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });
    if (!res.ok) throw new Error("falhou");
    return true;
  } catch {
    enfileirar({ url, method, body });
    return false;
  }
}

/* ---------- GPS ---------- */
function iniciarGps() {
  if (!("geolocation" in navigator)) {
    mostrarToast("Este aparelho não suporta GPS pelo navegador.", "err");
    return;
  }

  let ultimoEnvio = 0;
  watchId = navigator.geolocation.watchPosition(
    (pos) => {
      document.getElementById("gpsDot").className = "dot on";
      document.getElementById("gpsLabel").textContent = "GPS ativo";

      const agora = Date.now();
      if (agora - ultimoEnvio < 15000) return; // no máximo 1 envio a cada 15s
      ultimoEnvio = agora;

      enviarOuEnfileirar("/api/gps.php", "POST", {
        latitude: pos.coords.latitude,
        longitude: pos.coords.longitude,
        precisao_m: pos.coords.accuracy,
        csrf_token: window.CSRF_TOKEN,
      });
    },
    (err) => {
      document.getElementById("gpsDot").className = "dot err";
      document.getElementById("gpsLabel").textContent = "GPS negado/indisponível";
    },
    { enableHighAccuracy: true, maximumAge: 10000 }
  );

  const btn = document.getElementById("btnToggleGps");
  btn.textContent = "Parar rota (desativar GPS)";
  btn.classList.add("ativo");
}

function pararGps() {
  if (watchId !== null) navigator.geolocation.clearWatch(watchId);
  watchId = null;
  document.getElementById("gpsDot").className = "dot";
  document.getElementById("gpsLabel").textContent = "GPS parado";
  const btn = document.getElementById("btnToggleGps");
  btn.textContent = "Iniciar rota (ativar GPS)";
  btn.classList.remove("ativo");
}

document.getElementById("btnToggleGps").addEventListener("click", () => {
  if (watchId === null) iniciarGps(); else pararGps();
});

/* ---------- recalcular rota ---------- */
document.getElementById("btnRecalcular").addEventListener("click", () => {
  const chamarComOrigem = (lat, lng) => {
    fetch("/api/rotas.php", {
      method: "POST", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ origem_lat: lat, origem_lng: lng, csrf_token: window.CSRF_TOKEN }),
    })
      .then((r) => r.json())
      .then((data) => {
        if (data.ok) {
          mostrarToast(`Rota recalculada — ${data.ordem.length} parada(s), ${data.distancia_total_km ?? 0} km.`, "ok");
          carregarEntregas();
        } else {
          mostrarToast(data.erro || "Erro ao recalcular rota.", "err");
        }
      })
      .catch(() => mostrarToast("Sem conexão para recalcular a rota agora.", "err"));
  };

  if ("geolocation" in navigator) {
    navigator.geolocation.getCurrentPosition(
      (pos) => chamarComOrigem(pos.coords.latitude, pos.coords.longitude),
      () => chamarComOrigem(null, null) // usa o depósito padrão do .env
    );
  } else {
    chamarComOrigem(null, null);
  }
});

/* ---------- lista de entregas ---------- */
document.querySelectorAll(".chip").forEach((chip) => {
  chip.addEventListener("click", () => {
    document.querySelectorAll(".chip").forEach((c) => c.classList.remove("active"));
    chip.classList.add("active");
    filtroAtual = chip.dataset.status || "";
    carregarEntregas();
  });
});

function badge(status) {
  const labels = { pendente: "pendente", em_rota: "em rota", entregue: "entregue", falhou: "não entregue" };
  return `<span class="badge b-${status}">${labels[status] || status}</span>`;
}

function linkNavegacao(lat, lng, endereco) {
  if (lat && lng) return `https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`;
  return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(endereco)}`;
}

async function carregarEntregas() {
  const params = new URLSearchParams({ status: filtroAtual });
  const res = await fetch("/api/entregas.php?" + params.toString());
  if (!res.ok) {
    document.getElementById("listaEntregas").innerHTML = `<div class="empty-hint">Não foi possível carregar as entregas agora.</div>`;
    return;
  }
  const data = await res.json();

  document.getElementById("listaEntregas").innerHTML = data.entregas.length
    ? data.entregas.map((e) => `
      <div class="card-entrega">
        <div class="card-topo">
          <div class="card-seq">${e.sequencia_rota ?? "–"}</div>
          <div style="flex:1;">
            <div class="card-cliente">${e.cliente_nome}</div>
            <div class="card-endereco">${e.endereco}</div>
          </div>
          ${badge(e.status)}
        </div>
        <div class="card-meta">
          <span>📦 ${e.numero_volumes} volume(s)</span>
          ${e.entregue_em ? `<span>entregue ${new Date(e.entregue_em).toLocaleTimeString('pt-BR')}</span>` : ""}
        </div>
        ${e.status !== "entregue" && e.status !== "falhou" ? `
          <div class="card-botoes">
            <button class="btn-nav" onclick="window.open('${linkNavegacao(e.latitude_destino, e.longitude_destino, e.endereco)}', '_blank')">Navegar</button>
            <button class="btn-concluir" onclick='abrirModal(${JSON.stringify(e)})'>Concluir</button>
          </div>
        ` : ""}
      </div>
    `).join("")
    : `<div class="empty-hint">Nenhuma entrega ${filtroAtual === "todas" ? "hoje" : "pendente"} 🎉</div>`;
}

/* ---------- modal de conclusão ---------- */
function abrirModal(entrega) {
  entregaEmEdicao = entrega;
  document.getElementById("modalCliente").textContent = `${entrega.cliente_nome} — ${entrega.endereco}`;
  document.getElementById("fotoInput").value = "";
  document.getElementById("fotoPreviewWrap").innerHTML = "";
  document.getElementById("observacaoInput").value = "";
  document.getElementById("modalEntrega").classList.add("open");
}
function fecharModal() {
  document.getElementById("modalEntrega").classList.remove("open");
  entregaEmEdicao = null;
}

document.getElementById("fotoInput").addEventListener("change", (e) => {
  const file = e.target.files[0];
  if (!file) return;
  const url = URL.createObjectURL(file);
  document.getElementById("fotoPreviewWrap").innerHTML = `<img src="${url}" alt="Prévia do comprovante">`;
});

document.getElementById("btnConfirmarEntrega").addEventListener("click", async () => {
  if (!entregaEmEdicao) return;
  const fotoInput = document.getElementById("fotoInput");

  if (!fotoInput.files[0]) {
    mostrarToast("Tire uma foto do comprovante antes de confirmar.", "err");
    return;
  }
  if (!navigator.onLine) {
    mostrarToast("Sem conexão — tente novamente quando a internet voltar (o envio de foto precisa de conexão).", "err");
    return;
  }

  const formData = new FormData();
  formData.append("foto", fotoInput.files[0]);
  formData.append("entrega_id", entregaEmEdicao.id);
  formData.append("observacao", document.getElementById("observacaoInput").value);
  formData.append("csrf_token", window.CSRF_TOKEN);

  try {
    const resFoto = await fetch("/api/comprovantes.php", { method: "POST", body: formData });
    const dataFoto = await resFoto.json();
    if (!resFoto.ok) { mostrarToast(dataFoto.erro || "Erro ao enviar foto.", "err"); return; }

    await enviarOuEnfileirar("/api/entregas.php", "PATCH", {
      id: entregaEmEdicao.id, status: "entregue", csrf_token: window.CSRF_TOKEN,
    });

    mostrarToast("Entrega confirmada!", "ok");
    fecharModal();
    carregarEntregas();
  } catch {
    mostrarToast("Erro ao confirmar entrega.", "err");
  }
});

document.getElementById("btnMarcarFalha").addEventListener("click", async () => {
  if (!entregaEmEdicao) return;
  if (!confirm("Marcar esta entrega como não entregue?")) return;

  await enviarOuEnfileirar("/api/entregas.php", "PATCH", {
    id: entregaEmEdicao.id, status: "falhou", csrf_token: window.CSRF_TOKEN,
  });
  mostrarToast("Entrega marcada como não entregue.", "ok");
  fecharModal();
  carregarEntregas();
});

/* ---------- inicialização ---------- */
carregarEntregas();
setInterval(carregarEntregas, 20000);
processarFila();
