<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config/database.php';

function auth_post_value(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function auth_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$error = '';
$success = '';
$mode = isset($_GET['mode']) && $_GET['mode'] === 'register' ? 'register' : 'login';
$databaseAvailable = true;

try {
    $pdo = hotel_pdo();
} catch (PDOException $exception) {
    error_log('RVHotel authentication database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    $databaseAvailable = false;
    $error = 'Não foi possível ligar à base de dados. Tente novamente mais tarde.';
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = auth_post_value('csrf_token');
    $action = auth_post_value('action');

    if (!hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        $error = 'A sessão expirou. Atualize a página e tente novamente.';
    } elseif ($databaseAvailable && $action === 'register') {
        $mode = 'register';
        $name = auth_post_value('name');
        $username = auth_post_value('username');
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $passwordConfirmation = isset($_POST['password_confirmation']) && is_string($_POST['password_confirmation'])
            ? $_POST['password_confirmation']
            : '';

        if (!preg_match('/\A.{1,100}\z/us', $name)) {
            $error = 'Introduza um nome válido (até 100 caracteres).';
        } elseif (!preg_match('/\A.{3,100}\z/us', $username)) {
            $error = 'O nome de utilizador deve ter entre 3 e 100 caracteres.';
        } elseif (strlen($password) > 72 || !preg_match('/\A.{8,}\z/us', $password)) {
            $error = 'A palavra-passe deve ter pelo menos 8 caracteres e no máximo 72 bytes.';
        } elseif ($password !== $passwordConfirmation) {
            $error = 'As palavras-passe não coincidem.';
        } elseif ($databaseAvailable) {
            try {
                $statement = $pdo->prepare(
                    'INSERT INTO usuarios (nome, usuario, senha, status) VALUES (:nome, :usuario, :senha, :s)'
                );
                $statement->execute([
                    'nome' => $name,
                    'usuario' => $username,
                    'senha' => password_hash($password, PASSWORD_DEFAULT),
                    's' => 'f'
                ]);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $mode = 'login';
                $success = 'Cadastro realizado. Entre com o seu nome de utilizador e palavra-passe.';
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $error = 'Esse nome de utilizador já está em uso.';
                } else {
                    error_log('RVHotel user registration failed: ' . $exception->getMessage());
                    $error = 'Não foi possível concluir o cadastro. Tente novamente.';
                }
            }
        }
    } elseif ($databaseAvailable && $action === 'login') {
        $username = auth_post_value('username');
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

        try {
            $statement = $pdo->prepare(
                'SELECT id, usuario, senha, status FROM usuarios WHERE usuario = :usuario LIMIT 1'
            );
            $statement->execute(['usuario' => $username]);
            $user = $statement->fetch();

            if ($user && password_verify($password, $user['senha'])) {
                session_regenerate_id(true);
                $_SESSION['authenticated'] = true;
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['username'] = $user['usuario'];
                $_SESSION['user_status'] = $user['status'];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            } else {
                $error = 'Utilizador ou palavra-passe inválidos.';
            }
        } catch (PDOException $exception) {
            error_log('RVHotel authentication query failed: ' . $exception->getMessage());
            $error = 'Não foi possível verificar os dados. Tente novamente.';
        }
    } elseif ($databaseAvailable) {
        $error = 'A operação solicitada não é válida.';
    }
}

$isAuthenticated = isset($_SESSION['authenticated']) && $_SESSION['authenticated'] === true;
if ($isAuthenticated) {
    header('Location: gestao.php');
    exit;
}
$csrfToken = auth_h($_SESSION['csrf_token']);
$usernameValue = isset($username) ? auth_h($username) : '';
?>
<!DOCTYPE html>
<html lang="pt" data-theme="dark" data-bs-theme="dark">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#090909">
    <title><?= $mode === 'register' ? 'Criar conta' : 'Entrar' ?> | RVHotel</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="frontdesk/css/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="frontdesk/css/style.css">
    <link rel="stylesheet" href="css/login.css">
    <link rel="shortcut icon" href="images/rv logo.png" type="image/png">
</head>

<body class="auth-body">
    <a class="skip-link" href="#main">Saltar para o conteúdo principal</a>
    <div class="auth">
        <aside class="auth-visual" aria-label="RVHotel">
            <img src="frontdesk/img/lobby.jpg" alt="Interior acolhedor de um hotel">
            <div class="auth-visual-inner">
                <a class="brand brand-on-dark" href="index.html" aria-label="RVHotel, página inicial">
                    <span class="brand-mark"><img src="images/rv logo.png" alt=""></span>
                    <span class="brand-word">RVHotel</span>
                </a>
                <figure class="auth-quote">
                    <blockquote><p>Bem-vindo ao seu espaço de gestão hoteleira.</p></blockquote>
                    <figcaption>RVHotel · Moçambique</figcaption>
                </figure>
                <p class="auth-visual-note">Uma estadia memorável começa com uma boa gestão.</p>
            </div>
        </aside>

        <div class="auth-main">
            <header class="auth-header">
                <a class="brand" href="index.html" aria-label="RVHotel, página inicial">
                    <span class="brand-mark"><img src="images/rv logo.png" alt=""></span>
                    <span class="brand-word">RVHotel</span>
                </a>
                <a class="auth-home" href="index.html">Voltar ao site</a>
            </header>

            <main id="main" class="auth-card" tabindex="-1">
                <p class="eyebrow">RVHOTEL · ÁREA DE ACESSO</p>
                <h1 class="auth-title"><?= $mode === 'register' ? 'Criar a sua conta' : 'Entrar na sua conta' ?></h1>
                <p class="auth-sub">
                    <?= $mode === 'register' ? 'Preencha os dados para criar uma conta RVHotel.' : 'Aceda à sua conta RVHotel para gerir as operações do hotel.' ?>
                </p>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= auth_h($error) ?></div>
                <?php endif; ?>
                <?php if ($success !== ''): ?>
                    <div class="alert alert-success" role="status"><?= auth_h($success) ?></div>
                <?php endif; ?>

                <?php if ($mode === 'register'): ?>
                    <form class="auth-form" method="post" action="login.php?mode=register">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                        <input type="hidden" name="action" value="register">

                        <div class="mb-3">
                            <label class="form-label" for="name">Nome completo</label>
                            <input class="form-control" id="name" name="name" type="text" maxlength="100"
                                autocomplete="name" placeholder="O seu nome"
                                value="<?= isset($name) ? auth_h($name) : '' ?>" required autofocus>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="username">Nome de utilizador</label>
                            <input class="form-control" id="username" name="username" type="text" minlength="3"
                                maxlength="100" autocomplete="username" placeholder="Escolha um nome de utilizador"
                                value="<?= $usernameValue ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="password">Palavra-passe</label>
                            <input class="form-control" id="password" name="password" type="password" minlength="8"
                                maxlength="72" autocomplete="new-password" placeholder="Pelo menos 8 caracteres" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="password_confirmation">Confirmar palavra-passe</label>
                            <input class="form-control" id="password_confirmation" name="password_confirmation"
                                type="password" minlength="8" maxlength="72" autocomplete="new-password"
                                placeholder="Repita a palavra-passe" required>
                        </div>
                        <button class="btn btn-ink btn-lg w-100" type="submit" <?= !$databaseAvailable ? 'disabled' : '' ?>>
                            Criar conta
                        </button>
                    </form>
                    <p class="auth-note">Já tem uma conta? <a href="login.php">Entrar</a></p>
                <?php else: ?>
                    <form class="auth-form" method="post" action="login.php">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                        <input type="hidden" name="action" value="login">

                        <div class="mb-3">
                            <label class="form-label" for="username">Nome de utilizador</label>
                            <input class="form-control" id="username" name="username" type="text"
                                autocomplete="username" placeholder="O seu nome de utilizador"
                                value="<?= $usernameValue ?>" required autofocus>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="password">Palavra-passe</label>
                            <input class="form-control" id="password" name="password" type="password"
                                autocomplete="current-password" placeholder="A sua palavra-passe" required>
                        </div>
                        <button class="btn btn-ink btn-lg w-100" type="submit" <?= !$databaseAvailable ? 'disabled' : '' ?>>
                            Entrar na conta
                        </button>
                    </form>
                    <p class="auth-note">Ainda não tem uma conta? <a href="login.php?mode=register">Criar conta</a></p>
                <?php endif; ?>
            </main>

            <footer class="app-footer auth-footer">
                <p>RVHotel · Idilson Pedro Mondlane © Copyright 2025.</p>
            </footer>
        </div>
    </div>
</body>

</html>