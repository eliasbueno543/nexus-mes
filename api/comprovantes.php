<?php
/**
 * Upload de foto de comprovante de entrega. Não usa _bootstrap.php porque
 * aquele arquivo assume corpo JSON — aqui o corpo é multipart/form-data.
 *
 * Validações de segurança aplicadas (upload de arquivo é uma das partes
 * mais sensíveis de qualquer sistema web):
 *  - Confere o tipo real do arquivo (getimagesize), não só a extensão
 *    ou o Content-Type enviado pelo navegador — ambos podem ser forjados
 *  - Limita o tamanho (configurável no .env)
 *  - Gera um novo nome de arquivo (nunca usa o nome enviado pelo usuário)
 *  - Salva fora de qualquer pasta com execução de PHP habilitada
 *    (uploads/.htaccess já bloqueia isso)
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/entregas.php';

header('Content-Type: application/json; charset=utf-8');
iniciarSessaoSegura();

if (!usuarioLogado()) {
    http_response_code(401);
    echo json_encode(['erro' => 'Não autenticado.']);
    exit;
}

if (!validarCsrf($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['erro' => 'Sessão inválida.']);
    exit;
}

if (!podeAcessar('entregas', 'escrever_propria') && !podeAcessar('entregas', 'escrever')) {
    http_response_code(403);
    echo json_encode(['erro' => 'Acesso negado.']);
    exit;
}

$entregador = entregadorAtual();
if (!$entregador) {
    http_response_code(403);
    echo json_encode(['erro' => 'Este usuário não está vinculado a um cadastro de entregador.']);
    exit;
}

$entregaId = $_POST['entrega_id'] ?? '';
$observacao = trim($_POST['observacao'] ?? '');

if (!$entregaId || !entregaPertenceA($entregaId, $entregador['id'])) {
    http_response_code(403);
    echo json_encode(['erro' => 'Esta entrega não pertence a você.']);
    exit;
}

if (empty($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['erro' => 'Envie uma foto do comprovante.']);
    exit;
}

$arquivo = $_FILES['foto'];
$limiteBytes = (int) env('UPLOAD_MAX_SIZE_MB', 8) * 1024 * 1024;

if ($arquivo['size'] > $limiteBytes) {
    http_response_code(400);
    echo json_encode(['erro' => 'Foto maior que o limite permitido (' . env('UPLOAD_MAX_SIZE_MB', 8) . 'MB).']);
    exit;
}

// valida que é realmente uma imagem (não confia na extensão nem no Content-Type enviado)
$info = @getimagesize($arquivo['tmp_name']);
$tiposPermitidos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

if (!$info || !isset($tiposPermitidos[$info['mime']])) {
    http_response_code(400);
    echo json_encode(['erro' => 'Arquivo precisa ser uma imagem JPEG, PNG ou WebP.']);
    exit;
}

$extensao = $tiposPermitidos[$info['mime']];
$nomeArquivo = 'comprovante_' . $entregaId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extensao;
$pastaDestino = __DIR__ . '/../uploads/comprovantes/';
$caminhoDestino = $pastaDestino . $nomeArquivo;

if (!move_uploaded_file($arquivo['tmp_name'], $caminhoDestino)) {
    error_log("Falha ao mover upload de comprovante para $caminhoDestino");
    http_response_code(500);
    echo json_encode(['erro' => 'Erro ao salvar a foto.']);
    exit;
}

$caminhoRelativo = 'uploads/comprovantes/' . $nomeArquivo;

$stmt = db()->prepare('
    INSERT INTO comprovantes_entrega (entrega_id, foto_path, observacao)
    VALUES (:eid, :foto, :obs) RETURNING id
');
$stmt->execute(['eid' => $entregaId, 'foto' => $caminhoRelativo, 'obs' => $observacao ?: null]);

echo json_encode(['ok' => true, 'foto_path' => $caminhoRelativo]);
