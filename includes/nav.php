<?php
/**
 * Renderiza o cabeçalho + barra de navegação, reaproveitado em todas
 * as telas internas. Uso:
 *   require_once __DIR__ . '/../includes/nav.php';
 *   renderNav('dashboard'); // nome da aba ativa
 */

function renderNav(string $ativa): void
{
    $usuario = usuarioLogado();

    $itens = [
        ['id' => 'dashboard', 'label' => 'Dashboard', 'href' => '/views/dashboard.php', 'requer' => null],
        ['id' => 'producao',  'label' => 'Produção', 'href' => '/views/producao.php', 'requer' => ['producao', 'ler']],
        ['id' => 'produtos',  'label' => 'Produtos e matéria-prima', 'href' => '/views/produtos.php', 'requer' => ['produtos', 'ler']],
        ['id' => 'usuarios',  'label' => 'Usuários', 'href' => '/views/usuarios.php', 'requer' => ['usuarios', 'ler']],
        ['id' => 'alertas',   'label' => 'Alertas', 'href' => '/views/alertas.php', 'requer' => ['alertas', 'ler']],
        ['id' => 'mapa',      'label' => 'Mapa ao vivo', 'href' => '/views/mapa.php', 'requer' => ['entregas', 'ler']],
    ];
    ?>
    <div class="header">
      <div class="brand">
        <div class="brand-mark">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#F5A94E" stroke-width="2"><circle cx="12" cy="12" r="2"/><path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-8.49a6 6 0 0 0 0 8.49M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/></svg>
        </div>
        <div>
          <div class="brand-title">NEXUS MES</div>
          <div class="brand-sub">Olá, <?= htmlspecialchars($usuario['nome']) ?> · perfil: <?= htmlspecialchars($usuario['nivel']) ?></div>
        </div>
      </div>
      <a href="/logout.php" class="logout-btn">Sair</a>
    </div>

    <div class="tabs">
      <?php foreach ($itens as $item): ?>
        <?php if ($item['requer'] && !podeAcessar($item['requer'][0], $item['requer'][1])) continue; ?>
        <a class="tab-btn <?= $ativa === $item['id'] ? 'active' : '' ?>" href="<?= $item['href'] ?>"><?= $item['label'] ?></a>
      <?php endforeach; ?>
    </div>
    <?php
}
