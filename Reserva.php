<?php
declare(strict_types=1);

session_start();
if (!isset($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
    header('Location: login.php');
    exit;
}
if ($_SESSION['user_status'] === 'f') {
    $tempoLimiteInatividade = 60 * 10;
    $agora = time();

    if (isset($_SESSION['last_activity']) && $agora - (int) $_SESSION['last_activity'] >= $tempoLimiteInatividade) {
        header('Location: logout.php');
        exit;
    }

    $_SESSION['last_activity'] = $agora;
}
require_once __DIR__ . '/config/database.php';

function reserva_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function reserva_date($value): string
{
    if (!is_string($value)) {
        throw new InvalidArgumentException('Introduza datas válidas para consultar a disponibilidade.');
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($date === false || $date->format('Y-m-d') !== $value) {
        throw new InvalidArgumentException('Introduza datas válidas para consultar a disponibilidade.');
    }

    return $value;
}

function reserva_arrival_date($value, string $today): string
{
    $arrival = reserva_date($value);
    if ($arrival < $today) {
        throw new InvalidArgumentException('A data de chegada não pode ser anterior a hoje.');
    }

    return $arrival;
}

$today = (new DateTimeImmutable('today'))->format('Y-m-d');

try {
    $pdo = hotel_pdo();
} catch (PDOException $exception) {
    error_log('RVHotel reservation database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('Não foi possível ligar à base de dados do hotel. Tente novamente mais tarde.');
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = reserva_h($_SESSION['csrf_token']);
$arrival = '';
$departure = '';
$availableRooms = [];
$error = '';
$success = $_SESSION['reservation_flash'] ?? '';
unset($_SESSION['reservation_flash']);
$guestName = '';
$guestEmail = '';
$guestPhone = '';
$selectedRoom = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $arrival = is_string($_POST['chegada'] ?? null) ? trim($_POST['chegada']) : '';
    $departure = is_string($_POST['saida'] ?? null) ? trim($_POST['saida']) : '';
    $guestName = is_string($_POST['nome_hospede'] ?? null) ? trim($_POST['nome_hospede']) : '';
    $guestEmail = is_string($_POST['email_hospede'] ?? null) ? trim($_POST['email_hospede']) : '';
    $guestPhone = is_string($_POST['telefone_hospede'] ?? null) ? trim($_POST['telefone_hospede']) : '';

    try {
        $submittedToken = $_POST['csrf_token'] ?? '';
        if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
            throw new InvalidArgumentException('A sessão expirou. Actualize a página e tente novamente.');
        }

        $arrival = reserva_arrival_date($arrival, $today);
        $departure = reserva_date($departure);
        if ($departure <= $arrival) {
            throw new InvalidArgumentException('A data de partida deve ser posterior à data de chegada.');
        }
        if ($guestName === '') {
            throw new InvalidArgumentException('Introduza o nome do hóspede.');
        }
        if (strlen($guestName) > 150 || strlen($guestEmail) > 150 || strlen($guestPhone) > 30) {
            throw new InvalidArgumentException('Um dos dados de contacto excede o limite permitido.');
        }
        if ($guestEmail === '' || !filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Introduza um e-mail válido para contacto.');
        }

        $selectedRoom = filter_var($_POST['id_quarto'] ?? '', FILTER_VALIDATE_INT);
        if ($selectedRoom === false || $selectedRoom < 1) {
            throw new InvalidArgumentException('Seleccione um quarto disponível.');
        }

        $pdo->beginTransaction();
        $roomStatement = $pdo->prepare(
            "SELECT q.id_quarto, t.preco_noite
             FROM quartos q
             JOIN tipos_quarto t ON t.id_tipo = q.id_tipo
             WHERE q.id_quarto = ? AND q.estado_atual = 'disponivel'
             FOR UPDATE"
        );
        $roomStatement->execute([$selectedRoom]);
        $room = $roomStatement->fetch();
        if ($room === false) {
            throw new InvalidArgumentException('O quarto escolhido não está disponível.');
        }

        $conflictStatement = $pdo->prepare(
            "SELECT COUNT(*) FROM reservas
             WHERE id_quarto = ?
               AND estado IN ('pendente', 'confirmada', 'check_in')
               AND data_chegada < ?
               AND data_partida > ?"
        );
        $conflictStatement->execute([$selectedRoom, $departure, $arrival]);
        if ((int) $conflictStatement->fetchColumn() > 0) {
            throw new InvalidArgumentException('O quarto acabou de ser reservado para esse período. Consulte novamente.');
        }

        $guestStatement = $pdo->prepare('SELECT id_hospede FROM hospedes WHERE email = ? LIMIT 1');
        $guestStatement->execute([$guestEmail]);
        $guestId = $guestStatement->fetchColumn();
        if ($guestId === false) {
            $guestStatement = $pdo->prepare(
                'INSERT INTO hospedes (nome_completo, email, telefone) VALUES (?, ?, ?)'
            );
            $guestStatement->execute([$guestName, $guestEmail, $guestPhone ?: null]);
            $guestId = (int) $pdo->lastInsertId();
        }

        $nights = (int) (new DateTimeImmutable($arrival))->diff(new DateTimeImmutable($departure))->days;
        $total = number_format($nights * (float) $room['preco_noite'], 2, '.', '');
        $reservationStatement = $pdo->prepare(
            "INSERT INTO reservas (id_hospede, id_quarto, data_chegada, data_partida, valor_total, estado)
             VALUES (?, ?, ?, ?, ?, 'pendente')"
        );
        $reservationStatement->execute([(int) $guestId, $selectedRoom, $arrival, $departure, $total]);
        $pdo->commit();

        $_SESSION['reservation_flash'] = 'Pedido de reserva enviado. A equipa do hotel irá confirmar a disponibilidade.';
        header('Location: Reserva.php?chegada=' . rawurlencode($arrival) . '&saida=' . rawurlencode($departure));
        exit;
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('RVHotel reservation submission failed: ' . $exception->getMessage());
        $error = 'Não foi possível registar a reserva. Verifique os dados e tente novamente.';
    }
} else {
    $arrival = is_string($_GET['chegada'] ?? null) ? trim($_GET['chegada']) : '';
    $departure = is_string($_GET['saida'] ?? null) ? trim($_GET['saida']) : '';
}

$hasValidSearch = false;
if ($arrival !== '' || $departure !== '') {
    try {
        $arrival = reserva_arrival_date($arrival, $today);
        $departure = reserva_date($departure);
        if ($departure <= $arrival) {
            throw new InvalidArgumentException('A data de partida deve ser posterior à data de chegada.');
        }
        $hasValidSearch = true;
    } catch (InvalidArgumentException $exception) {
        if ($error === '') {
            $error = $exception->getMessage();
        }
    }
}

if ($hasValidSearch) {
    $availabilityStatement = $pdo->prepare(
        "SELECT q.id_quarto, q.numero_quarto, q.andar, t.nome AS tipo_nome,
                t.capacidade_pessoas, t.preco_noite
         FROM quartos q
         JOIN tipos_quarto t ON t.id_tipo = q.id_tipo
         WHERE q.estado_atual = 'disponivel'
           AND NOT EXISTS (
               SELECT 1 FROM reservas r
               WHERE r.id_quarto = q.id_quarto
                 AND r.estado IN ('pendente', 'confirmada', 'check_in')
                 AND r.data_chegada < :departure
                 AND r.data_partida > :arrival
           )
         ORDER BY q.numero_quarto"
    );
    $availabilityStatement->execute(['departure' => $departure, 'arrival' => $arrival]);
    $availableRooms = $availabilityStatement->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="pt">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Disponibilidade dos quartos | RVHotel</title>
    <meta name="keywords" content="">
    <meta name="description" content="Consulte a disponibilidade dos quartos RVHotel.">
    <meta name="author" content="">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/responsive.css">
    <link rel="icon" href="images/fevicon.png" type="image/gif">
    <link rel="stylesheet" href="css/jquery.mCustomScrollbar.min.css">
    <link rel="shortcut icon" href="images/rv logo.png" type="">
</head>

<body class="main-layout">
    <div class="loader_bg">
        <div class="loader"><img src="images/loading.gif" alt="A carregar"></div>
    </div>

    <header>
        <div class="header" id="header">
            <div class="container">
                <div class="row">
                    <div class="col-xl-3 col-lg-3 col-md-3 col-sm-3 col logo_section">
                        <div class="full">
                            <div class="center-desk">
                                <div class="logo">
                                    <a href="index.html">
                                        <img src="images/rv logo.png" height="85" width="85"
                                            style="margin-top: -14px; border-radius: 50%;" alt="RVHotel">
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-9 col-lg-9 col-md-9 col-sm-9">
                        <nav class="navigation navbar navbar-expand-md navbar-dark">
                            <button class="navbar-toggler" type="button" data-toggle="collapse"
                                data-target="#navbarsExample04" aria-controls="navbarsExample04" aria-expanded="false"
                                aria-label="Abrir navegação">
                                <span class="navbar-toggler-icon"></span>
                            </button>
                            <div class="collapse navbar-collapse" id="navbarsExample04">
                                <ul class="navbar-nav mr-auto">
                                    <li class="nav-item">
                                        <a class="nav-link" href="index.html">Casa</a>
                                    </li>
                                    <!-- <li class="nav-item">
                                        <a class="nav-link" href="about.html">Sobre</a>
                                    </li> -->
                                    <li class="nav-item">
                                        <a class="nav-link" href="room.html">Quartos</a>
                                    </li>
                                    <li class="nav-item active">
                                        <a class="nav-link" href="Reserva.php">Disponibilidade</a>
                                    </li>
                                    <!-- <li class="nav-item">
                                        <a class="nav-link" href="gallery.html">Galeria</a>
                                    </li>-->
                                    <li class="nav-item">
                                        <a class="nav-link" href="servico.html">Servicos</a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link" href="contact.html">Contacto</a>
                                    </li>

                                </ul>
                            </div>
                        </nav>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <section class="back_re">
        <div class="title">
            <h2>Disponibilidade dos quartos</h2>
        </div>
    </section>

    <main class="availability-page">
        <div class="container">
            <section class="page-heading">
                <h1>Planeie a sua estadia</h1>
                <p class="mb-0">Consulte a ocupação noite a noite para o período escolhido.</p>
            </section>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger" role="alert"><?= reserva_h($error) ?></div>
            <?php endif; ?>
            <?php if (is_string($success) && $success !== ''): ?>
                <div class="alert alert-success" role="status"><?= reserva_h($success) ?></div>
            <?php endif; ?>

            <form class="search-panel" method="get" action="Reserva.php">
                <div class="form-row align-items-end">
                    <div class="form-group col-md-4 mb-md-0">
                        <label for="chegada">Data de chegada</label>
                        <input class="form-control" type="date" id="chegada" name="chegada"
                            value="<?= reserva_h($arrival) ?>" min="<?= reserva_h($today) ?>" required>
                    </div>
                    <div class="form-group col-md-4 mb-md-0">
                        <label for="saida">Data de partida</label>
                        <input class="form-control" type="date" id="saida" name="saida"
                            value="<?= reserva_h($departure) ?>" min="<?= reserva_h($today) ?>" required>
                    </div>
                    <div class="form-group col-md-4 mb-0">
                        <button class="btn btn-search btn-block" type="submit">
                            Ver disponibilidade
                        </button>
                    </div>
                </div>
            </form>

            <div class="legend" aria-label="Legenda da ocupação">
                <span class="legend-item">
                    <span class="legend-swatch swatch-free" aria-hidden="true"></span>
                    Disponível
                </span>
                <span class="legend-item">
                    <span class="legend-swatch swatch-busy" aria-hidden="true"></span>
                    Ocupado
                </span>
            </div>

            <div class="matrix-wrap">
                <table class="table table-bordered availability-table"
                    aria-label="Quartos disponíveis para o período escolhido">
                    <thead>
                        <tr>
                            <th>Número</th>
                            <th>Tipo e capacidade</th>
                            <th>Piso</th>
                            <th>Preço por noite</th>
                        </tr>
                    </thead>
                    <tbody id="matriz-quartos">
                        <?php if (!$hasValidSearch): ?>
                            <tr>
                                <td id="reserva" colspan="4">Escolha as datas para consultar os quartos.</td>
                            </tr>
                        <?php elseif (!$availableRooms): ?>
                            <tr>
                                <td colspan="4">Não há quartos disponíveis para estas datas.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($availableRooms as $room): ?>
                                <tr>
                                    <td><?= reserva_h($room['numero_quarto']) ?></td>
                                    <td><?= reserva_h($room['tipo_nome']) ?> · <?= (int) $room['capacidade_pessoas'] ?>
                                        pessoa(s)</td>
                                    <td><?= reserva_h($room['andar'] ?? '—') ?></td>
                                    <td><?= number_format((float) $room['preco_noite'], 2, ',', ' ') ?> MT</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p class="date-note" id="aviso-datas" aria-live="polite">
                <?php if (!$hasValidSearch): ?>
                    Escolha um intervalo válido para consultar os quartos.
                <?php else: ?>
                    A disponibilidade é calculada em tempo real para as datas seleccionadas.
                <?php endif; ?>
            </p>

            <?php if ($hasValidSearch && $availableRooms): ?>
                <form class="room-selection-panel" method="post" action="Reserva.php">
                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                    <input type="hidden" name="chegada" value="<?= reserva_h($arrival) ?>">
                    <input type="hidden" name="saida" value="<?= reserva_h($departure) ?>">
                    <div class="panel-heading">
                        <div>
                            <h2>Solicitar reserva</h2>
                            <p>Preencha os seus dados e seleccione um quarto para enviar o pedido.</p>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-lg-3">
                            <label for="nome-hospede">Nome completo *</label>
                            <input class="form-control" id="nome-hospede" name="nome_hospede"
                                value="<?= reserva_h($guestName) ?>" maxlength="150" required>
                        </div>
                        <div class="form-group col-lg-3">
                            <label for="email-hospede">E-mail *</label>
                            <input class="form-control" id="email-hospede" type="email" name="email_hospede"
                                value="<?= reserva_h($guestEmail) ?>" maxlength="150" required>
                        </div>
                        <div class="form-group col-lg-2">
                            <label for="telefone-hospede">Telefone</label>
                            <input class="form-control" id="telefone-hospede" name="telefone_hospede"
                                value="<?= reserva_h($guestPhone) ?>" maxlength="30">
                        </div>
                        <div class="form-group col-lg-2">
                            <label for="numero-quarto">Quarto *</label>
                            <select class="form-control" id="numero-quarto" name="id_quarto" required>
                                <option value="">Seleccione</option>
                                <?php foreach ($availableRooms as $room): ?>
                                    <option value="<?= (int) $room['id_quarto'] ?>" <?= $selectedRoom === (int) $room['id_quarto'] ? 'selected' : '' ?>>
                                        <?= reserva_h($room['numero_quarto'] . ' · ' . $room['tipo_nome']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-lg-2 d-flex align-items-end">
                            <button class="btn btn-search btn-block" type="submit">Enviar pedido</button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </main>

    <footer>
        <div class="footer">
            <div class="container">
                <div class="row">
                    <div class="col-md-4">
                        <h3>Contacte-nos</h3>
                        <ul class="conta">
                            <li><img src="icone/place-localizer.png" alt="" height="30" width="30"> Machava, Maputo</li>
                            <li><img src="icone/smartphone-call.png" alt="" height="30" width="30"> +258 85 30 81 238
                            </li>
                            <li>
                                <img src="icone/envelope.png" alt="" height="30" width="30">
                                <a href="https://mail.google.com/mail/?view=cm&amp;fs=1&amp;to=hedymondlane@gmail.com&amp;tf=cm?subject=Contacto%20do%20site&amp;body=Bom%20dia,%20gostaria%20de%20obter%20mais%20informações."
                                    target="_blank" rel="noopener">hedymondlane@gmail.com</a>
                            </li>
                        </ul>
                    </div>
                    <div class="col-md-4">
                        <h3>Menu Link</h3>
                        <ul class="link_menu">
                            <li><a href="index.html">Casa</a></li>
                            <li><a href="about.html">Sobre</a></li>
                            <li><a href="room.html">Quartos</a></li>
                            <li class="active"><a href="Reserva.php">Disponibilidade</a></li>
                            <li><a href="gallery.html">Galeria</a></li>
                            <li><a href="blog.html">Blog</a></li>
                            <li><a href="contact.html">Contacto</a></li>
                            <li><a href="jsproject.html">Programa JS</a></li>
                        </ul>
                    </div>
                    <div class="col-md-4">
                        <h3>Novidades</h3>
                        <ul class="social_icon">
                            <li>
                                <a href="https://www.linkedin.com/in/idilson-mondlane-red08?utm_source=share_via&amp;utm_content=profile&amp;utm_medium=member_android"
                                    aria-label="LinkedIn">
                                    <img src="icone/linkedin.png" alt="LinkedIn" height="30" width="30">
                                </a>
                            </li>
                            <li>
                                <a href="images/RVhotel.mp4" aria-label="Vídeo do RVHotel">
                                    <img src="icone/youtube (1).png" alt="YouTube" height="30" width="30">
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="copyright">
                <div class="container">
                    <div class="row">
                        <div class="col-md-10 offset-md-1">
                            <p>Idilson Pedro Mondlane © Copyright 2025.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </footer>

    <script src="js/jquery.min.js"></script>
    <script src="js/bootstrap.bundle.min.js"></script>
    <script src="js/jquery-3.0.0.min.js"></script>
    <script src="js/jquery.mCustomScrollbar.concat.min.js"></script>
    <script src="js/custom.js"></script>
    <script>
        (() => {
            let temporizadorInatividade;
            const tempoLimiteInatividade = <?= $tempoLimiteInatividade * 1000 ?>;

            const reiniciarTemporizadorInatividade = () => {
                window.clearTimeout(temporizadorInatividade);
                temporizadorInatividade = window.setTimeout(() => {
                    window.location.href = 'logout.php';
                }, tempoLimiteInatividade);
            };

            ['click', 'keydown', 'input', 'touchstart'].forEach((evento) => {
                document.addEventListener(evento, reiniciarTemporizadorInatividade, { passive: true });
            });

            reiniciarTemporizadorInatividade();
        })();
    </script>
</body>


</html>