/**
 * Service Worker do app do entregador.
 *  - Faz cache do "app shell" (HTML/CSS/JS/ícones) para abrir mesmo sem sinal.
 *  - Chamadas de API (fetch para /api/) NUNCA são cacheadas — sempre tentam
 *    a rede primeiro, porque são dados vivos (entregas, GPS).
 *  - A fila de GPS/comprovantes pendentes (quando fica sem internet no meio
 *    de uma entrega) é responsabilidade do app.js, usando localStorage —
 *    o service worker só garante que o app abre offline.
 */

const CACHE_NAME = "nexus-entregas-v1";
const APP_SHELL = [
  "/entregador/app.php",
  "/entregador/assets/app.css",
  "/entregador/assets/app.js",
  "/entregador/assets/icon-192.png",
  "/entregador/assets/icon-512.png",
  "/entregador/manifest.json",
];

self.addEventListener("install", (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(APP_SHELL))
  );
  self.skipWaiting();
});

self.addEventListener("activate", (event) => {
  event.waitUntil(
    caches.keys().then((nomes) =>
      Promise.all(nomes.filter((n) => n !== CACHE_NAME).map((n) => caches.delete(n)))
    )
  );
  self.clients.claim();
});

self.addEventListener("fetch", (event) => {
  const url = new URL(event.request.url);

  // API e uploads: sempre rede, nunca cache (dados precisam estar atualizados)
  if (url.pathname.startsWith("/api/")) {
    event.respondWith(
      fetch(event.request).catch(() =>
        new Response(JSON.stringify({ erro: "offline", offline: true }), {
          headers: { "Content-Type": "application/json" },
          status: 503,
        })
      )
    );
    return;
  }

  // app shell: cache primeiro, com atualização em segundo plano
  event.respondWith(
    caches.match(event.request).then((cached) => {
      const buscaRede = fetch(event.request)
        .then((resposta) => {
          caches.open(CACHE_NAME).then((cache) => cache.put(event.request, resposta.clone()));
          return resposta;
        })
        .catch(() => cached);
      return cached || buscaRede;
    })
  );
});
