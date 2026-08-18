<?php
/**
 * Autenticação e controle de acesso por nível (RBAC).
 *
 * Decisões de segurança importantes, para quem for revisar/auditar:
 *  - Senhas: password_hash() com PASSWORD_DEFAULT (bcrypt), nunca texto puro
 *  - Login: protegido contra força bruta (bloqueio após N tentativas, ver .env)
 *  - Sessão: cookie HttpOnly + SameSite=Lax, id de sessão regenerado no login
 *  - CSRF: token único por sessão, exigido em todo POST
 *  - SQL: 100% prepared statements via PDO (nunca concatenar entrada do usuário)
 */

require_once __DIR__ . '/../config/database.php';

function iniciarSessaoSegura(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_set_cookie_params([
        'lifetime' => (int) env('SESSION_LIFETIME_MIN', 120) * 60,
        'path'     => '/',
        'secure'   => env('SESSION_SECURE_COOKIE', 'true') === 'true',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function usuarioLogado(): ?array
{
    iniciarSessaoSegura();
    return $_SESSION['usuario'] ?? null;
}

function exigirLogin(): void
{
    if (!usuarioLogado()) {
        header('Location: /index.php?erro=sessao_expirada');
        exit;
    }
}

/**
 * Verifica se o usuário logado tem permissão para uma ação num módulo.
 * Permissões vêm de niveis_acesso.permissoes (JSONB), ex: {"estoque":["ler","escrever"]}
 * "*":["*"] concede acesso total (nível admin).
 */
function podeAcessar(string $modulo, string $acao = 'ler'): bool
{
    $usuario = usuarioLogado();
    if (!$usuario) {
        return false;
    }
    $permissoes = $usuario['permissoes'] ?? [];

    if (isset($permissoes['*']) && in_array('*', $permissoes['*'], true)) {
        return true;
    }
    return isset($permissoes[$modulo]) && in_array($acao, $permissoes[$modulo], true);
}

function exigirPermissao(string $modulo, string $acao = 'ler'): void
{
    exigirLogin();
    if (!podeAcessar($modulo, $acao)) {
        http_response_code(403);
        die('Acesso negado — seu nível de acesso não permite esta ação.');
    }
}

function gerarTokenCsrf(): string
{
    iniciarSessaoSegura();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validarCsrf(?string $token): bool
{
    iniciarSessaoSegura();
    return $token !== null && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Tenta autenticar. Retorna ['ok' => true] em sucesso, ou ['ok' => false, 'erro' => '...'].
 * Aplica bloqueio temporário após MAX_LOGIN_ATTEMPTS falhas seguidas.
 */
function tentarLogin(string $email, string $senha): array
{
    $pdo = db();

    $stmt = $pdo->prepare('
        SELECT u.id, u.nome, u.email, u.senha_hash, u.ativo, u.tentativas_login,
               u.bloqueado_ate, n.id AS nivel_id, n.nome AS nivel_nome, n.permissoes
        FROM usuarios u
        JOIN niveis_acesso n ON n.id = u.nivel_acesso_id
        WHERE u.email = :email
        LIMIT 1
    ');
    $stmt->execute(['email' => $email]);
    $usuario = $stmt->fetch();

    $registrarLog = function (?string $usuarioId, string $acao) use ($pdo) {
        $log = $pdo->prepare('INSERT INTO logs_acesso (usuario_id, acao, ip) VALUES (:uid, :acao, :ip)');
        $log->execute([
            'uid'  => $usuarioId,
            'acao' => $acao,
            'ip'   => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    };

    if (!$usuario) {
        $registrarLog(null, 'login_falha_email_invalido');
        // mensagem genérica de propósito — não revela se o e-mail existe
        return ['ok' => false, 'erro' => 'E-mail ou senha inválidos.'];
    }

    if (!$usuario['ativo']) {
        $registrarLog($usuario['id'], 'login_falha_usuario_inativo');
        return ['ok' => false, 'erro' => 'Este usuário está desativado. Fale com o administrador.'];
    }

    if ($usuario['bloqueado_ate'] && strtotime($usuario['bloqueado_ate']) > time()) {
        $registrarLog($usuario['id'], 'login_falha_bloqueado');
        return ['ok' => false, 'erro' => 'Muitas tentativas erradas. Tente novamente em alguns minutos.'];
    }

    if (!password_verify($senha, $usuario['senha_hash'])) {
        $tentativas = (int) $usuario['tentativas_login'] + 1;
        $maxTentativas = (int) env('MAX_LOGIN_ATTEMPTS', 5);
        $bloquear = $tentativas >= $maxTentativas;

        $upd = $pdo->prepare('
            UPDATE usuarios SET tentativas_login = :t,
              bloqueado_ate = CASE WHEN :bloquear THEN now() + (:min || \' minutes\')::interval ELSE bloqueado_ate END
            WHERE id = :id
        ');
        $upd->execute([
            't' => $tentativas,
            'bloquear' => $bloquear ? 't' : 'f',
            'min' => env('LOCKOUT_MINUTES', 15),
            'id' => $usuario['id'],
        ]);

        $registrarLog($usuario['id'], 'login_falha_senha');
        return ['ok' => false, 'erro' => 'E-mail ou senha inválidos.'];
    }

    // sucesso: zera tentativas, atualiza último login, regenera id de sessão
    $pdo->prepare('UPDATE usuarios SET tentativas_login = 0, bloqueado_ate = NULL, ultimo_login = now() WHERE id = :id')
        ->execute(['id' => $usuario['id']]);

    iniciarSessaoSegura();
    session_regenerate_id(true);

    $_SESSION['usuario'] = [
        'id'          => $usuario['id'],
        'nome'        => $usuario['nome'],
        'email'       => $usuario['email'],
        'nivel'       => $usuario['nivel_nome'],
        'permissoes'  => json_decode($usuario['permissoes'], true),
    ];

    $registrarLog($usuario['id'], 'login_sucesso');
    return ['ok' => true];
}

function fazerLogout(): void
{
    iniciarSessaoSegura();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie('PHPSESSID', '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

/**
 * Utilitário para criar um usuário com senha já hasheada — usar apenas
 * em scripts de setup/seed, nunca aceitar senha em texto puro do request
 * sem passar por password_hash().
 */
function criarUsuario(string $nome, string $email, string $senhaTextoPuro, int $nivelAcessoId): string
{
    $pdo = db();
    $hash = password_hash($senhaTextoPuro, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('
        INSERT INTO usuarios (nome, email, senha_hash, nivel_acesso_id)
        VALUES (:nome, :email, :hash, :nivel) RETURNING id
    ');
    $stmt->execute(['nome' => $nome, 'email' => $email, 'hash' => $hash, 'nivel' => $nivelAcessoId]);
    return $stmt->fetchColumn();
}
