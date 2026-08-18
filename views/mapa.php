<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/nav.php';
exigirPermissao('entregas', 'ler');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NEXUS MES · Mapa ao vivo</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600&family=IBM+Plex+Sans:wght@400;500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/dashboard.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<style>
  #mapa{ height:520px; border-radius:14px; overflow:hidden; border:1px solid var(--border); }
  .leaflet-popup-content-wrapper{ background:#151B23; color:#EDF0F5; border-radius:10px; }
  .leaflet-popup-tip{ background:#151B23; }
  .legenda{ display:flex; gap:18px; margin-top:12px; font-family:'IBM Plex Mono',monospace; font-size:11px; color:var(--text-faint); flex-wrap:wrap; }
  .legenda span{ display:flex; align-items:center; gap:6px; }
  .ponto{ width:10px; height:10px; border-radius:50%; display:inline-block; }
</style>
</head>
<body>
<?php renderNav('mapa'); ?>

<div class="panel">
  <div class="panel-head">
    <div class="panel-headtext">
      <span class="panel-title">Mapa ao vivo</span>
      <span class="panel-sub">Posição dos entregadores e entregas pendentes — atualiza a cada 10s</span>
    </div>
  </div>
  <div id="mapa"></div>
  <div class="legenda">
    <span><span class="ponto" style="background:#4CD3C2;"></span> entregador (posição atual)</span>
    <span><span class="ponto" style="background:#F5A94E;"></span> entrega pendente</span>
    <span><span class="ponto" style="background:#5B8DEF;"></span> entrega em rota</span>
  </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
const mapa = L.map('mapa', { zoomControl: true }).setView([-23.5505, -46.6333], 12);

// tiles escuros (CartoDB Dark Matter) — gratuitos, sem necessidade de chave de API
L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', {
  attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> &copy; <a href="https://carto.com/attributions">CARTO</a>',
  maxZoom: 19,
}).addTo(mapa);

let marcadoresEntregadores = {};
let marcadoresEntregas = {};

function iconePonto(cor){
  return L.divIcon({
    className: '',
    html: `<div style="width:16px; height:16px; border-radius:50%; background:${cor}; border:2px solid #0D1117; box-shadow:0 0 0 3px ${cor}33;"></div>`,
    iconSize: [16, 16],
    iconAnchor: [8, 8],
  });
}

const iconeEntregador = iconePonto('#4CD3C2');
const iconePendente = iconePonto('#F5A94E');
const iconeEmRota = iconePonto('#5B8DEF');

async function atualizarMapa(){
  try{
    const res = await fetch('/api/mapa.php');
    if (!res.ok) return;
    const data = await res.json();

    const idsVistos = new Set();
    data.posicoes.forEach(p => {
      idsVistos.add(p.entregador_id);
      const latlng = [p.latitude, p.longitude];
      const popup = `<b>${p.entregador_nome}</b><br>atualizado ${new Date(p.criado_em).toLocaleTimeString('pt-BR')}`;
      if (marcadoresEntregadores[p.entregador_id]) {
        marcadoresEntregadores[p.entregador_id].setLatLng(latlng).setPopupContent(popup);
      } else {
        marcadoresEntregadores[p.entregador_id] = L.marker(latlng, { icon: iconeEntregador }).addTo(mapa).bindPopup(popup);
      }
    });
    Object.keys(marcadoresEntregadores).forEach(id => {
      if (!idsVistos.has(Number(id)) && !idsVistos.has(id)) {
        mapa.removeLayer(marcadoresEntregadores[id]);
        delete marcadoresEntregadores[id];
      }
    });

    const idsEntregasVistas = new Set();
    data.entregas.forEach(e => {
      idsEntregasVistas.add(e.id);
      const latlng = [e.latitude_destino, e.longitude_destino];
      const icone = e.status === 'em_rota' ? iconeEmRota : iconePendente;
      const popup = `<b>${e.cliente_nome}</b><br>${e.endereco}<br><span style="color:#93A0B4;">entregador: ${e.entregador_nome}</span>`;
      if (marcadoresEntregas[e.id]) {
        marcadoresEntregas[e.id].setIcon(icone).setPopupContent(popup);
      } else {
        marcadoresEntregas[e.id] = L.marker(latlng, { icon: icone }).addTo(mapa).bindPopup(popup);
      }
    });
    Object.keys(marcadoresEntregas).forEach(id => {
      if (!idsEntregasVistas.has(id)) {
        mapa.removeLayer(marcadoresEntregas[id]);
        delete marcadoresEntregas[id];
      }
    });

    // na primeira carga, enquadra o mapa em tudo que existe
    if (!window.__mapaJaEnquadrado) {
      const todosPontos = [...data.posicoes.map(p=>[p.latitude,p.longitude]), ...data.entregas.map(e=>[e.latitude_destino,e.longitude_destino])];
      if (todosPontos.length) { mapa.fitBounds(todosPontos, { padding: [30,30] }); window.__mapaJaEnquadrado = true; }
    }
  }catch(err){ /* falha de rede silenciosa — tenta de novo no próximo ciclo */ }
}

atualizarMapa();
setInterval(atualizarMapa, 10000);
</script>
</body>
</html>
