<?php
declare(strict_types=1);

session_start();

if (!isset($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
    header('Location: login.php');
    exit;
}
if ($_SESSION['user_status'] === 'f') {
    header('Location: index.html');
    exit;
}
if ($_SESSION['user_status'] === 't') {
    $tempoLimiteInatividade = 60 * 30;
    $agora = time();

    if (isset($_SESSION['last_activity']) && $agora - (int) $_SESSION['last_activity'] >= $tempoLimiteInatividade) {
        header('Location: logout.php');
        exit;
    }

    $_SESSION['last_activity'] = $agora;
}

//verificacao de inputs
require_once __DIR__ . '/config/database.php';

function h($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function form_text(string $chave, bool $obrigatorio = false): string
{
    $valor = $_POST[$chave] ?? '';

    if (!is_string($valor)) {
        throw new InvalidArgumentException('Um dos campos enviados é inválido.');
    }

    $valor = trim($valor);
    if ($obrigatorio && $valor === '') {
        throw new InvalidArgumentException('Preencha todos os campos obrigatórios.');
    }

    return $valor;
}

function form_id(string $chave, bool $obrigatorio = true): int
{
    $valor = $_POST[$chave] ?? '';
    if ($valor === '' && !$obrigatorio) {
        return 0;
    }

    $identificador = filter_var($valor, FILTER_VALIDATE_INT);
    if ($identificador === false || $identificador < 1) {
        throw new InvalidArgumentException('Selecione um registo válido.');
    }

    return $identificador;
}

function form_integer(string $chave, int $minimo = 1): int
{
    $valorInformado = filter_var($_POST[$chave] ?? '', FILTER_VALIDATE_INT);
    if ($valorInformado === false || $valorInformado < $minimo) {
        throw new InvalidArgumentException('Introduza um número válido.');
    }

    return $valorInformado;
}

function form_money(string $chave, bool $permitirZero = false): string
{
    $valorInformado = str_replace(',', '.', form_text($chave, true));
    if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $valorInformado)) {
        throw new InvalidArgumentException('Introduza um valor monetário válido.');
    }

    $quantia = (float) $valorInformado;
    if ($quantia > 99999999.99 || $quantia < 0 || (!$permitirZero && $quantia <= 0)) {
        throw new InvalidArgumentException('O valor deve ser maior que zero.');
    }

    return number_format($quantia, 2, '.', '');
}

function form_date(string $chave): string
{
    $valorInformado = form_text($chave, true);
    $dataValidada = DateTimeImmutable::createFromFormat('!Y-m-d', $valorInformado);
    if ($dataValidada === false || $dataValidada->format('Y-m-d') !== $valorInformado) {
        throw new InvalidArgumentException('Introduza uma data válida.');
    }

    return $valorInformado;
}

function form_datetime(string $chave): string
{
    $valor = form_text($chave, true);
    $dataValidada = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $valor);
    if ($dataValidada === false || $dataValidada->format('Y-m-d\TH:i') !== $valor) {
        throw new InvalidArgumentException('Introduza uma data e hora válidas.');
    }

    return $dataValidada->format('Y-m-d H:i:s');
}

function require_choice(string $valor, array $opcoes, string $mensagem): string
{
    if (!in_array($valor, $opcoes, true)) {
        throw new InvalidArgumentException($mensagem);
    }

    return $valor;
}

function selected(array $registro, string $chave, $valorAlternativo = ''): string
{
    return h($registro[$chave] ?? $valorAlternativo);
}

try {
    $conexao = hotel_pdo();
} catch (PDOException $excecao) {
    error_log('RVHotel management database connection failed: ' . $excecao->getMessage());
    http_response_code(500);
    exit('Não foi possível ligar à base de dados do hotel. Verifique a configuração e tente novamente.');
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$tokenCsrf = h($_SESSION['csrf_token']);

$abas = [
    'dashboard' => 'Resumo',
    'hospedes' => 'Hóspedes',
    'quartos' => 'Quartos',
    'reservas' => 'Reservas',
    'pagamentos' => 'Pagamentos',
    'servicos' => 'Serviços',
];
$aba = $_GET['tab'] ?? 'dashboard';
if (!is_string($aba) || !array_key_exists($aba, $abas)) {
    $aba = 'dashboard';
}

$erro = '';
if (isset($_SESSION['management_flash']) && is_array($_SESSION['management_flash'])) {
    $aviso = $_SESSION['management_flash'];
    unset($_SESSION['management_flash']);
} else {
    $aviso = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $abaEnviada = $_POST['tab'] ?? '';
    if (is_string($abaEnviada) && array_key_exists($abaEnviada, $abas)) {
        $aba = $abaEnviada;
    }
    //Manipulacao de dados na bd
    try {
        $tokenEnviado = form_text('csrf_token', true);
        if (!hash_equals($_SESSION['csrf_token'], $tokenEnviado)) {
            throw new InvalidArgumentException('A sessão expirou. Atualize a página e tente novamente.');
        }

        $acao = form_text('action', true);
        $mensagemSucesso = '';

        switch ($acao) {
            case 'guardar_hospede':
                $identificador = form_id('id', false);
                $nome = form_text('nome', true);
                $email = form_text('email');
                $telefone = form_text('telefone');
                $documento = form_text('documento');
                if (strlen($nome) > 150 || strlen($email) > 150 || strlen($telefone) > 30 || strlen($documento) > 50) {
                    throw new InvalidArgumentException('Um dos campos excede o limite de caracteres permitido.');
                }
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new InvalidArgumentException('Introduza um endereço de e-mail válido.');
                }

                if ($identificador > 0) {
                    $consulta = $conexao->prepare(
                        'UPDATE hospedes SET nome_completo = ?, email = ?, telefone = ?, documento_identificacao = ? WHERE id_hospede = ?'
                    );
                    $consulta->execute([$nome, $email ?: null, $telefone ?: null, $documento ?: null, $identificador]);
                    $mensagemSucesso = 'Hóspede actualizado.';
                } else {
                    $consulta = $conexao->prepare(
                        'INSERT INTO hospedes (nome_completo, email, telefone, documento_identificacao) VALUES (?, ?, ?, ?)'
                    );
                    $consulta->execute([$nome, $email ?: null, $telefone ?: null, $documento ?: null]);
                    $mensagemSucesso = 'Hóspede registado.';
                }
                $aba = 'hospedes';
                break;

            case 'eliminar_hospede':

                $consulta = $conexao->prepare('DELETE FROM hospedes WHERE id_hospede = ?');
                $consulta->execute([form_id('id')]);
                $mensagemSucesso = 'Hóspede eliminado.';
                $aba = 'hospedes';
                break;

            case 'guardar_tipo':
                $identificador = form_id('id', false);
                $nome = form_text('nome', true);
                $descricao = form_text('descricao');
                if (strlen($nome) > 120) {
                    throw new InvalidArgumentException('O nome do tipo pode ter no máximo 120 caracteres.');
                }
                $capacidade = form_integer('capacidade');
                $preco = form_money('preco_noite', true);
                if ($identificador > 0) {
                    $consulta = $conexao->prepare(
                        'UPDATE tipos_quarto SET nome = ?, descricao = ?, capacidade_pessoas = ?, preco_noite = ? WHERE id_tipo = ?'
                    );
                    $consulta->execute([$nome, $descricao ?: null, $capacidade, $preco, $identificador]);
                    $mensagemSucesso = 'Tipo de quarto actualizado.';
                } else {
                    $consulta = $conexao->prepare(
                        'INSERT INTO tipos_quarto (nome, descricao, capacidade_pessoas, preco_noite) VALUES (?, ?, ?, ?)'
                    );
                    $consulta->execute([$nome, $descricao ?: null, $capacidade, $preco]);
                    $mensagemSucesso = 'Tipo de quarto registado.';
                }
                $aba = 'quartos';
                break;

            case 'eliminar_tipo':
                $consulta = $conexao->prepare('DELETE FROM tipos_quarto WHERE id_tipo = ?');
                $consulta->execute([form_id('id')]);
                $mensagemSucesso = 'Tipo de quarto eliminado.';
                $aba = 'quartos';
                break;

            case 'guardar_quarto':
                $identificador = form_id('id', false);
                $numero = form_text('numero_quarto', true);
                if (strlen($numero) > 20) {
                    throw new InvalidArgumentException('O número do quarto pode ter no máximo 20 caracteres.');
                }
                $tipo = form_id('id_tipo');
                $valorAndar = form_text('andar');
                $andar = $valorAndar === '' ? null : filter_var($valorAndar, FILTER_VALIDATE_INT);
                if ($valorAndar !== '' && $andar === false) {
                    throw new InvalidArgumentException('Introduza um número de piso válido.');
                }
                $estado = require_choice(
                    form_text('estado', true),
                    ['disponivel', 'ocupado', 'manutencao'],
                    'Seleccione um estado de quarto válido.'
                );

                if ($identificador > 0) {
                    $consulta = $conexao->prepare(
                        'UPDATE quartos SET id_tipo = ?, numero_quarto = ?, andar = ?, estado_atual = ? WHERE id_quarto = ?'
                    );
                    $consulta->execute([$tipo, $numero, $andar, $estado, $identificador]);
                    $mensagemSucesso = 'Quarto actualizado.';
                } else {
                    $consulta = $conexao->prepare(
                        'INSERT INTO quartos (id_tipo, numero_quarto, andar, estado_atual) VALUES (?, ?, ?, ?)'
                    );
                    $consulta->execute([$tipo, $numero, $andar, $estado]);
                    $mensagemSucesso = 'Quarto registado.';
                }
                $aba = 'quartos';
                break;

            case 'eliminar_quarto':
                $consulta = $conexao->prepare('DELETE FROM quartos WHERE id_quarto = ?');
                $consulta->execute([form_id('id')]);
                $mensagemSucesso = 'Quarto eliminado.';
                $aba = 'quartos';
                break;

            case 'guardar_reserva':
                $identificador = form_id('id', false);
                $hospede = form_id('id_hospede');
                $quarto = form_id('id_quarto');
                $chegada = form_date('data_chegada');
                $partida = form_date('data_partida');
                if ($partida <= $chegada) {
                    throw new InvalidArgumentException('A data de partida deve ser posterior à chegada.');
                }
                $conexao->beginTransaction();
                $estado = require_choice(
                    form_text('estado', true),
                    ['pendente', 'confirmada', 'cancelada', 'check_in', 'check_out'],
                    'Seleccione um estado de reserva válido.'
                );

                $estadosAtivos = ['pendente', 'confirmada', 'check_in'];
                if (in_array($estado, $estadosAtivos, true)) {
                    $sqlConflito = "SELECT COUNT(*) FROM reservas
                        WHERE id_quarto = ?
                          AND estado IN ('pendente', 'confirmada', 'check_in')
                          AND data_chegada < ?
                          AND data_partida > ?";
                    $parametrosConflito = [$quarto, $partida, $chegada];
                    if ($identificador > 0) {
                        $sqlConflito .= ' AND id_reserva <> ?';
                        $parametrosConflito[] = $identificador;
                    }
                    $consultaConflito = $conexao->prepare($sqlConflito);
                    $consultaConflito->execute($parametrosConflito);
                    if ((int) $consultaConflito->fetchColumn() > 0) {
                        throw new InvalidArgumentException('O quarto já tem uma reserva activa nesse período.');
                    }
                }

                $consultaPrecoNoite = $conexao->prepare(
                    'SELECT t.preco_noite FROM quartos q JOIN tipos_quarto t ON t.id_tipo = q.id_tipo WHERE q.id_quarto = ? FOR UPDATE'
                );
                $consultaPrecoNoite->execute([$quarto]);
                $precoNoite = $consultaPrecoNoite->fetchColumn();
                if ($precoNoite === false) {
                    throw new InvalidArgumentException('Seleccione um quarto existente.');
                }
                $numeroNoites = (int) (new DateTimeImmutable($chegada))->diff(new DateTimeImmutable($partida))->days;
                $totalServicos = 0.0;
                if ($identificador > 0) {
                    $consultaTotalServicos = $conexao->prepare(
                        'SELECT COALESCE(SUM(quantidade * preco_unitario), 0) FROM reserva_servicos WHERE id_reserva = ?'
                    );
                    $consultaTotalServicos->execute([$identificador]);
                    $totalServicos = (float) $consultaTotalServicos->fetchColumn();
                }
                $total = number_format($numeroNoites * (float) $precoNoite + $totalServicos, 2, '.', '');

                if ($identificador > 0) {
                    $consulta = $conexao->prepare(
                        'UPDATE reservas SET id_hospede = ?, id_quarto = ?, data_chegada = ?, data_partida = ?, valor_total = ?, estado = ? WHERE id_reserva = ?'
                    );
                    $consulta->execute([$hospede, $quarto, $chegada, $partida, $total, $estado, $identificador]);
                    $mensagemSucesso = 'Reserva actualizada.';
                } else {
                    $consulta = $conexao->prepare(
                        'INSERT INTO reservas (id_hospede, id_quarto, data_chegada, data_partida, valor_total, estado) VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $consulta->execute([$hospede, $quarto, $chegada, $partida, $total, $estado]);
                    $mensagemSucesso = 'Reserva registada.';
                }
                $conexao->commit();
                $aba = 'reservas';
                break;

            case 'eliminar_reserva':
                $consulta = $conexao->prepare('DELETE FROM reservas WHERE id_reserva = ?');
                $consulta->execute([form_id('id')]);
                $mensagemSucesso = 'Reserva eliminada.';
                $aba = 'reservas';
                break;

            case 'guardar_pagamento':
                $identificador = form_id('id', false);
                $reserva = form_id('id_reserva');
                $valor = form_money('valor');
                $data = form_datetime('data_pagamento');
                $metodo = require_choice(
                    form_text('metodo', true),
                    ['dinheiro', 'cartao', 'transferencia', 'mpesa', 'outro'],
                    'Seleccione um método de pagamento válido.'
                );
                $estado = require_choice(
                    form_text('estado', true),
                    ['pendente', 'pago', 'estornado'],
                    'Seleccione um estado de pagamento válido.'
                );
                $referencia = form_text('referencia');

                if ($identificador > 0) {
                    $consulta = $conexao->prepare(
                        'UPDATE pagamentos SET id_reserva = ?, valor = ?, data_pagamento = ?, metodo = ?, estado = ?, referencia = ? WHERE id_pagamento = ?'
                    );
                    $consulta->execute([$reserva, $valor, $data, $metodo, $estado, $referencia ?: null, $identificador]);
                    $mensagemSucesso = 'Pagamento actualizado.';
                } else {
                    $consulta = $conexao->prepare(
                        'INSERT INTO pagamentos (id_reserva, valor, data_pagamento, metodo, estado, referencia) VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $consulta->execute([$reserva, $valor, $data, $metodo, $estado, $referencia ?: null]);
                    $mensagemSucesso = 'Pagamento registado.';
                }
                $aba = 'pagamentos';
                break;

            case 'eliminar_pagamento':
                $consulta = $conexao->prepare('DELETE FROM pagamentos WHERE id_pagamento = ?');
                $consulta->execute([form_id('id')]);
                $mensagemSucesso = 'Pagamento eliminado.';
                $aba = 'pagamentos';
                break;

            case 'guardar_servico':
                $identificador = form_id('id', false);
                $nome = form_text('nome', true);
                $descricao = form_text('descricao');
                if (strlen($nome) > 120) {
                    throw new InvalidArgumentException('O nome do serviço pode ter no máximo 120 caracteres.');
                }
                $preco = form_money('preco_base', true);
                $ativo = isset($_POST['ativo']) ? 1 : 0;
                if ($identificador > 0) {
                    $consulta = $conexao->prepare(
                        'UPDATE servicos SET nome = ?, descricao = ?, preco_base = ?, ativo = ? WHERE id_servico = ?'
                    );
                    $consulta->execute([$nome, $descricao ?: null, $preco, $ativo, $identificador]);
                    $mensagemSucesso = 'Serviço actualizado.';
                } else {
                    $consulta = $conexao->prepare(
                        'INSERT INTO servicos (nome, descricao, preco_base, ativo) VALUES (?, ?, ?, ?)'
                    );
                    $consulta->execute([$nome, $descricao ?: null, $preco, $ativo]);
                    $mensagemSucesso = 'Serviço registado.';
                }
                $aba = 'servicos';
                break;

            case 'eliminar_servico':
                $consulta = $conexao->prepare('DELETE FROM servicos WHERE id_servico = ?');
                $consulta->execute([form_id('id')]);
                $mensagemSucesso = 'Serviço eliminado.';
                $aba = 'servicos';
                break;

            case 'adicionar_servico_reserva':
                $reserva = form_id('id_reserva');
                $servico = form_id('id_servico');
                $quantidade = form_integer('quantidade');
                $conexao->beginTransaction();
                $consultaReserva = $conexao->prepare('SELECT estado FROM reservas WHERE id_reserva = ? FOR UPDATE');
                $consultaReserva->execute([$reserva]);
                $estadoReserva = $consultaReserva->fetchColumn();
                if ($estadoReserva === false || $estadoReserva === 'cancelada') {
                    throw new InvalidArgumentException('Seleccione uma reserva activa.');
                }
                $consultaServico = $conexao->prepare('SELECT preco_base FROM servicos WHERE id_servico = ? AND ativo = 1');
                $consultaServico->execute([$servico]);
                $precoServico = $consultaServico->fetchColumn();
                if ($precoServico === false) {
                    throw new InvalidArgumentException('Seleccione um serviço activo.');
                }
                $insercao = $conexao->prepare(
                    'INSERT INTO reserva_servicos (id_reserva, id_servico, quantidade, preco_unitario) VALUES (?, ?, ?, ?)'
                );
                $insercao->execute([$reserva, $servico, $quantidade, $precoServico]);
                $atualizacao = $conexao->prepare('UPDATE reservas SET valor_total = valor_total + ? WHERE id_reserva = ?');
                $atualizacao->execute([number_format($quantidade * (float) $precoServico, 2, '.', ''), $reserva]);
                $conexao->commit();
                $mensagemSucesso = 'Serviço adicionado à reserva.';
                $aba = 'servicos';
                break;

            case 'remover_servico_reserva':
                $identificador = form_id('id');
                $conexao->beginTransaction();
                $consultaConsumo = $conexao->prepare(
                    'SELECT id_reserva, quantidade, preco_unitario FROM reserva_servicos WHERE id_reserva_servico = ? FOR UPDATE'
                );
                $consultaConsumo->execute([$identificador]);
                $consumoItem = $consultaConsumo->fetch();
                if ($consumoItem === false) {
                    throw new InvalidArgumentException('O serviço seleccionado já não existe na reserva.');
                }
                $exclusao = $conexao->prepare('DELETE FROM reserva_servicos WHERE id_reserva_servico = ?');
                $exclusao->execute([$identificador]);
                $subtracao = $conexao->prepare(
                    'UPDATE reservas SET valor_total = GREATEST(valor_total - ?, 0) WHERE id_reserva = ?'
                );
                $subtracao->execute([
                    number_format((int) $consumoItem['quantidade'] * (float) $consumoItem['preco_unitario'], 2, '.', ''),
                    (int) $consumoItem['id_reserva'],
                ]);
                $conexao->commit();
                $mensagemSucesso = 'Serviço removido da reserva.';
                $aba = 'servicos';
                break;

            default:
                throw new InvalidArgumentException('A operação solicitada não é válida.');
        }

        $_SESSION['management_flash'] = ['type' => 'success', 'message' => $mensagemSucesso];
        header('Location: gestao.php?tab=' . rawurlencode($aba));
        exit;
    } catch (InvalidArgumentException $excecao) {
        if ($conexao->inTransaction()) {
            $conexao->rollBack();
        }
        $erro = $excecao->getMessage();
    } catch (PDOException $excecao) {
        if ($conexao->inTransaction()) {
            $conexao->rollBack();
        }
        error_log('RVHotel management operation failed: ' . $excecao->getMessage());
        $erro = $excecao->getCode() === '23000'
            ? 'Não é possível eliminar este registo porque existem dados relacionados.'
            : 'Não foi possível concluir a operação. Verifique os dados e tente novamente.';
    }
}

$tiposEdicao = [
    'hospede' => ['tab' => 'hospedes', 'table' => 'hospedes', 'key' => 'id_hospede'],
    'tipo' => ['tab' => 'quartos', 'table' => 'tipos_quarto', 'key' => 'id_tipo'],
    'quarto' => ['tab' => 'quartos', 'table' => 'quartos', 'key' => 'id_quarto'],
    'reserva' => ['tab' => 'reservas', 'table' => 'reservas', 'key' => 'id_reserva'],
    'pagamento' => ['tab' => 'pagamentos', 'table' => 'pagamentos', 'key' => 'id_pagamento'],
    'servico' => ['tab' => 'servicos', 'table' => 'servicos', 'key' => 'id_servico'],
];
$tipoEdicao = $_GET['edit_kind'] ?? '';
$identificadorEdicao = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : 0;
$editing = null;
if (
    is_string($tipoEdicao) && isset($tiposEdicao[$tipoEdicao]) && $tiposEdicao[$tipoEdicao]['tab'] === $aba
    && $identificadorEdicao !== false && $identificadorEdicao > 0
) {
    $configEdicao = $tiposEdicao[$tipoEdicao];
    $consulta = $conexao->prepare(
        'SELECT * FROM ' . $configEdicao['table'] . ' WHERE ' . $configEdicao['key'] . ' = ?'
    );
    $consulta->execute([$identificadorEdicao]);
    $editing = $consulta->fetch() ?: null;
}

$hospedes = $conexao->query('SELECT * FROM hospedes ORDER BY nome_completo')->fetchAll();
$tiposQuarto = $conexao->query('SELECT * FROM tipos_quarto ORDER BY nome')->fetchAll();
$quartos = $conexao->query(
    'SELECT q.*, t.nome AS tipo_nome, t.preco_noite FROM quartos q JOIN tipos_quarto t ON t.id_tipo = q.id_tipo ORDER BY q.numero_quarto'
)->fetchAll();
$reservas = $conexao->query(
    'SELECT r.*, h.nome_completo, q.numero_quarto, t.nome AS tipo_nome
     FROM reservas r
     JOIN hospedes h ON h.id_hospede = r.id_hospede
     JOIN quartos q ON q.id_quarto = r.id_quarto
     JOIN tipos_quarto t ON t.id_tipo = q.id_tipo
     ORDER BY r.data_chegada DESC, r.id_reserva DESC'
)->fetchAll();
$pesquisaReserva = isset($_GET['reserva_q']) && is_string($_GET['reserva_q'])
    ? trim($_GET['reserva_q'])
    : '';
$filtroEstadoReserva = isset($_GET['reserva_estado']) && is_string($_GET['reserva_estado'])
    ? trim($_GET['reserva_estado'])
    : '';
$estadosReservaValidos = ['pendente', 'confirmada', 'cancelada', 'check_in', 'check_out'];
if (!in_array($filtroEstadoReserva, $estadosReservaValidos, true)) {
    $filtroEstadoReserva = '';
}
$reservasFiltradas = array_values(array_filter($reservas, static function (array $reservaItem) use ($pesquisaReserva, $filtroEstadoReserva): bool {
    if ($filtroEstadoReserva !== '' && (string) $reservaItem['estado'] !== $filtroEstadoReserva) {
        return false;
    }

    if ($pesquisaReserva === '') {
        return true;
    }

    $textoPesquisavel = implode(' ', [
        (string) $reservaItem['id_reserva'],
        (string) $reservaItem['nome_completo'],
        (string) $reservaItem['numero_quarto'],
        (string) $reservaItem['tipo_nome'],
        (string) $reservaItem['data_chegada'],
        (string) $reservaItem['data_partida'],
        (string) $reservaItem['valor_total'],
        (string) $reservaItem['estado'],
    ]);

    return stripos($textoPesquisavel, $pesquisaReserva) !== false;
}));
$pagamentos = $conexao->query(
    'SELECT p.*, r.id_reserva, h.nome_completo
     FROM pagamentos p
     JOIN reservas r ON r.id_reserva = p.id_reserva
     JOIN hospedes h ON h.id_hospede = r.id_hospede
     ORDER BY p.data_pagamento DESC, p.id_pagamento DESC'
)->fetchAll();
$servicos = $conexao->query('SELECT * FROM servicos ORDER BY nome')->fetchAll();
$servicosReserva = $conexao->query(
    'SELECT rs.*, r.id_reserva, h.nome_completo, s.nome AS servico_nome
     FROM reserva_servicos rs
     JOIN reservas r ON r.id_reserva = rs.id_reserva
     JOIN hospedes h ON h.id_hospede = r.id_hospede
     JOIN servicos s ON s.id_servico = rs.id_servico
     ORDER BY rs.data_consumo DESC'
)->fetchAll();
$totalPago = (float) $conexao->query(
    "SELECT COALESCE(SUM(valor), 0) FROM pagamentos WHERE estado = 'pago'"
)->fetchColumn();
$quartosDisponiveis = (int) $conexao->query(
    "SELECT COUNT(*) FROM quartos WHERE estado_atual = 'disponivel'"
)->fetchColumn();
$quantidadeQuartos = count($quartos);
$dataHoje = date('Y-m-d');

$consultaChegadas = $conexao->prepare(
    "SELECT COUNT(*) FROM reservas WHERE data_chegada = ? AND estado IN ('pendente', 'confirmada', 'check_in')"
);
$consultaChegadas->execute([$dataHoje]);
$chegadasHoje = (int) $consultaChegadas->fetchColumn();

$consultaPartidas = $conexao->prepare(
    "SELECT COUNT(*) FROM reservas WHERE data_partida = ? AND estado IN ('confirmada', 'check_in', 'check_out')"
);
$consultaPartidas->execute([$dataHoje]);
$partidasHoje = (int) $consultaPartidas->fetchColumn();

$reservasAtivas = (int) $conexao->query(
    "SELECT COUNT(*) FROM reservas WHERE estado IN ('pendente', 'confirmada', 'check_in')"
)->fetchColumn();
$estadoQuartos = [
    'disponivel' => $quartosDisponiveis,
    'ocupado' => (int) $conexao->query("SELECT COUNT(*) FROM quartos WHERE estado_atual = 'ocupado'")->fetchColumn(),
    'manutencao' => (int) $conexao->query("SELECT COUNT(*) FROM quartos WHERE estado_atual = 'manutencao'")->fetchColumn(),
];
$reservasHoje = $conexao->prepare(
    'SELECT r.*, h.nome_completo, q.numero_quarto, t.nome AS tipo_nome
     FROM reservas r
     JOIN hospedes h ON h.id_hospede = r.id_hospede
     JOIN quartos q ON q.id_quarto = r.id_quarto
     JOIN tipos_quarto t ON t.id_tipo = q.id_tipo
     WHERE r.data_chegada = ? OR r.data_partida = ?
     ORDER BY r.data_chegada, r.id_reserva'
);
$reservasHoje->execute([$dataHoje, $dataHoje]);
$reservasHoje = $reservasHoje->fetchAll();

function edit_link(string $aba, string $tipoItem, int $identificador): string
{
    return 'gestao.php?tab=' . rawurlencode($aba) . '&edit_kind=' . rawurlencode($tipoItem) . '&id=' . $identificador;
}

function delete_form(string $tokenCsrf, string $aba, string $acao, int $identificador): string
{
    return '<form method="post" class="inline-form" onsubmit="return confirm(\'Tem a certeza que pretende eliminar este registo?\')">'
        . '<input type="hidden" name="csrf_token" value="' . $tokenCsrf . '">'
        . '<input type="hidden" name="tab" value="' . h($aba) . '">'
        . '<input type="hidden" name="action" value="' . h($acao) . '">'
        . '<input type="hidden" name="id" value="' . $identificador . '">'
        . '<button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button></form>';
}

$aviso = $aviso ?? null;
?>
<!DOCTYPE html>
<html lang="pt" data-theme="dark" data-bs-theme="dark">

<head>
    <meta charset="utf-8">
    <script>document.documentElement.classList.add('js')</script>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#090909">
    <title>Gestão | RVHotel</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="frontdesk/css/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="frontdesk/css/style.css">
    <link rel="stylesheet" href="css/gestao.css">
    <link rel="shortcut icon" href="images/rv logo.png" type="image/png">
</head>

<body data-theme="dark" data-bs-theme="dark">
    <a class="skip-link" href="#main">Saltar para o conteúdo principal</a>
    <div class="app">
        <aside class="sidebar offcanvas-lg offcanvas-start" id="sidebar" tabindex="-1" aria-label="Navegação principal">
            <div class="sidebar-head">
                <a class="brand" href="index.html" aria-label="RVHotel, página inicial">
                    <span class="brand-mark"><img src="images/rv logo.png" alt=""></span>
                    <span class="brand-word">RVHotel</span>
                </a>
                <button class="icon-btn sidebar-close d-lg-none" type="button" data-bs-dismiss="offcanvas"
                    data-bs-target="#sidebar" aria-label="Fechar navegação">×</button>
            </div>
            <nav class="side-nav" aria-label="Gestão do hotel">
                <p class="side-label">Administração</p>
                <ul class="side-list">
                    <?php
                    $iconesAbas = [
                        'dashboard' => '<svg class="ic" viewBox="0 0 24 24"
                fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"
                aria-hidden="true" focusable="false">
                <rect x="3" y="3" width="7.5" height="9" rx="1.5" />
                <rect x="13.5" y="3" width="7.5" height="5.5" rx="1.5" />
                <rect x="13.5" y="11.5" width="7.5" height="9.5" rx="1.5" />
                <rect x="3" y="15" width="7.5" height="6" rx="1.5" />',

                        'hospedes' => ' <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <path d="M16 20v-1.5a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4V20" />
                <circle cx="9.5" cy="7.5" r="3.75" />
                <path d="M21 20v-1.5a4 4 0 0 0-3-3.87M15.5 3.9a3.75 3.75 0 0 1 0 7.2" />
              </svg>',
                        'quartos' => '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"> <path d="M3 19.5V12a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v7.5" />   <path d="M5 10V6.5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2V10" />  <path d="M12 4.5V10M3 16.5h18" />
              </svg>',
                        'reservas' => '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <rect x="3" y="4.5" width="18" height="16.5" rx="2" />
                <path d="M8 2.5v4M16 2.5v4M3 10h18" />
                <path d="m9 15.5 2 2 4-4" />
              </svg>',
                        'pagamentos' => ' <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <path d="M16 20v-1.5a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4V20" />
                <circle cx="9.5" cy="7.5" r="3.75" />
                <path d="M21 20v-1.5a4 4 0 0 0-3-3.87M15.5 3.9a3.75 3.75 0 0 1 0 7.2" />
              </svg>',
                        'servicos' => '<svg class="ic" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"
                aria-hidden="true" focusable="false">
                <path d="M11 3.5 12.9 8.6 18 10.5l-5.1 1.9L11 17.5l-1.9-5.1L4 10.5l5.1-1.9z" />
                <path d="m18.5 14.5.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8z" />
              </svg>',
                    ];
                    foreach ($abas as $chave => $rotulo): ?>
                        <li>
                            <a class="side-link<?= $aba === $chave ? ' active' : '' ?>"
                                href="gestao.php?tab=<?= h($chave) ?>" <?= $aba === $chave ? 'aria-current="page"' : '' ?>>
                                <span class="management-side-icon" aria-hidden="true"><?= $iconesAbas[$chave] ?></span>
                                <span><?= h($rotulo) ?></span>
                            </a>
                        </li>


                    <?php endforeach; ?>
                    <li>
                        <a class="side-link" href="useradmin.php">
                            <span class="management-side-icon" aria-hidden="true">⚙</span>
                            <span>Conta</span>
                        </a>
                    </li>
                    <li>
                        <a class="side-link" href="index.html">
                            <span class="management-side-icon" aria-hidden="true">⌂</span>
                            <span>Voltar ao site</span>
                        </a>
                    </li>
                </ul>
            </nav>
            <div class="side-tonight">
                <div class="side-tonight-head">
                    <span>Quartos disponíveis</span>
                    <strong><?= $quantidadeQuartos > 0 ? number_format($quartosDisponiveis / $quantidadeQuartos * 100, 0) : 0 ?>%</strong>
                </div>
                <div class="side-meter" role="img"
                    aria-label="<?= $quartosDisponiveis ?> de <?= $quantidadeQuartos ?> quartos disponíveis">
                    <span
                        style="width: <?= $quantidadeQuartos > 0 ? min(100, $quartosDisponiveis / $quantidadeQuartos * 100) : 0 ?>%"></span>
                </div>
                <p><?= $quartosDisponiveis ?> de <?= $quantidadeQuartos ?> quartos disponíveis</p>
            </div>
            <div class="side-user">
                <span class="avatar avatar-sm avatar-brass"
                    aria-hidden="true"><?= h(strtoupper(substr((string) ($_SESSION['username'] ?? 'AD'), 0, 2))) ?></span>
                <span class="side-user-text">
                    <strong><?= h($_SESSION['username'] ?? 'Administrador') ?></strong>
                    <small>Gestor RVHotel</small>
                </span>
                <form method="get" action="logout.php" class="sidebar-logout">
                    <button class="icon-btn icon-btn-quiet" type="submit" aria-label="Terminar sessão"><svg class="ic"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                            <path d="m16 17 5-5-5-5M21 12H9" />
                        </svg></button>
                </form>
            </div>
        </aside>

        <div class="app-main">
            <header class="topbar">
                <button class="icon-btn d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar"
                    aria-controls="sidebar" aria-label="Abrir navegação">☰</button>
                <div class="property-switch">
                    <span class="property-btn">
                        <span class="property-mark"><img src="images/rv logo.png" alt=""></span>
                        <span class="property-text">
                            <span class="property-name">RVHotel</span>
                            <span class="property-meta">Gestão hoteleira</span>
                        </span>
                    </span>
                </div>
                <?php if ($aba === 'dashboard'): ?>
                    <form class="topbar-search d-none d-md-flex" action="gestao.php" method="get" role="search"
                        aria-label="Pesquisar reservas no dashboard">
                        <input type="hidden" name="tab" value="reservas">
                        <label class="visually-hidden" for="dashboard-reservation-search">Pesquisar reservas</label>
                        <span aria-hidden="true">⌕</span>
                        <input id="dashboard-reservation-search" name="reserva_q" type="search"
                            placeholder="Pesquisar hóspede, quarto ou reserva" autocomplete="off">
                        <kbd aria-hidden="true">/</kbd>
                    </form>
                <?php endif; ?>
                <div class="topbar-actions">
                    <span class="business-date d-none d-md-inline-flex">
                        <span aria-hidden="true">
                            <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                <rect x="3" y="4.5" width="18" height="16.5" rx="2" />
                                <path d="M8 2.5v4M16 2.5v4M3 10h18" />
                            </svg>
                        </span>
                        <span><?= h(date('d/m/Y')) ?></span>
                    </span>
                    <span class="topbar-user"><?= h($_SESSION['username'] ?? 'Administrador') ?></span>
                </div>
            </header>

            <main id="main" class="app-content" tabindex="-1">
                <div class="page-head">
                    <div>
                        <p class="eyebrow">RVHOTEL · ADMINISTRAÇÃO</p>
                        <h1 class="page-title"><?= h($abas[$aba]) ?></h1>
                        <p class="page-sub">Administre hóspedes, quartos, reservas, pagamentos e serviços num só lugar.
                        </p>
                    </div>
                </div>

                <?php if ($erro !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= h($erro) ?></div>
                <?php endif; ?>
                <?php if (is_array($aviso) && isset($aviso['message'])): ?>
                    <div class="alert alert-success" role="status"><?= h($aviso['message']) ?></div>
                <?php endif; ?>

                <?php if ($aba === 'dashboard'): ?>
                    <section class="kpi-grid" aria-label="Resumo da gestão">
                        <article class="kpi">
                            <div class="kpi-top">
                                <h2 class="kpi-label">Hóspedes registados</h2><span class="kpi-ic" aria-hidden="true"><svg
                                        class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                        <path d="M16 20v-1.5a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4V20" />
                                        <circle cx="9.5" cy="7.5" r="3.75" />
                                        <path d="M21 20v-1.5a4 4 0 0 0-3-3.87M15.5 3.9a3.75 3.75 0 0 1 0 7.2" />
                                    </svg></span>
                            </div>
                            <p class="kpi-value"><?= count($hospedes) ?></p>
                            <p class="kpi-foot"><span>Clientes na base de dados</span></p>
                        </article>
                        <article class="kpi">
                            <div class="kpi-top">
                                <h2 class="kpi-label">Quartos disponíveis</h2><span class="kpi-ic" aria-hidden="true"><svg
                                        class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                        <path d="M3 19.5V12a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v7.5" />
                                        <path d="M5 10V6.5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2V10" />
                                        <path d="M12 4.5V10M3 16.5h18" />
                                    </svg></span>
                            </div>
                            <p class="kpi-value"><?= $quartosDisponiveis ?><span class="kpi-unit"> /
                                    <?= $quantidadeQuartos ?></span>
                            </p>
                            <div class="meter" role="img"
                                aria-label="<?= $quartosDisponiveis ?> de <?= $quantidadeQuartos ?> quartos disponíveis">
                                <span
                                    style="width: <?= $quantidadeQuartos > 0 ? min(100, $quartosDisponiveis / $quantidadeQuartos * 100) : 0 ?>%"></span>
                            </div>
                        </article>
                        <article class="kpi">
                            <div class="kpi-top">
                                <h2 class="kpi-label">Reservas registadas</h2><span class="kpi-ic" aria-hidden="true"><svg
                                        class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                        <rect x="3" y="4.5" width="18" height="16.5" rx="2" />
                                        <path d="M8 2.5v4M16 2.5v4M3 10h18" />
                                        <path d="m9 15.5 2 2 4-4" />
                                    </svg></span>
                            </div>
                            <p class="kpi-value"><?= $reservasAtivas ?></p>
                            <p class="kpi-foot"><span><?= count($reservas) ?> reservas no histórico</span></p>
                        </article>
                        <article class="kpi">
                            <div class="kpi-top">
                                <h2 class="kpi-label">Pagamentos recebidos</h2><span class="kpi-ic" aria-hidden="true"><svg
                                        class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                        <path d="M16 20v-1.5a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4V20" />
                                        <circle cx="9.5" cy="7.5" r="3.75" />
                                        <path d="M21 20v-1.5a4 4 0 0 0-3-3.87M15.5 3.9a3.75 3.75 0 0 1 0 7.2" />
                                    </svg></span>
                            </div>
                            <p class="kpi-value"><?= number_format($totalPago, 2, ',', ' ') ?><span class="kpi-unit">
                                    MT</span></p>
                        </article>
                    </section>

                    <div class="dash-grid">
                        <div class="dash-col">
                            <section class="panel management-panel">
                                <div class="panel-head">
                                    <div>
                                        <h2 class="panel-title">Movimento de hoje</h2>
                                        <p class="panel-sub"><?= h(date('d/m/Y')) ?> · chegadas e partidas</p>
                                    </div>
                                </div>
                                <div class="summary-grid">
                                    <article class="summary-card">
                                        <span>Chegadas</span>
                                        <strong><?= $chegadasHoje ?></strong>
                                    </article>
                                    <article class="summary-card">
                                        <span>Partidas</span>
                                        <strong><?= $partidasHoje ?></strong>
                                    </article>
                                    <article class="summary-card">
                                        <span>Reservas activas</span>
                                        <strong><?= $reservasAtivas ?></strong>
                                    </article>
                                </div>
                            </section>

                            <section class="panel management-panel">
                                <div class="panel-head">
                                    <div>
                                        <h2 class="panel-title">Reservas de hoje</h2>
                                        <p class="panel-sub">Chegadas e partidas previstas</p>
                                    </div>
                                </div>
                                <?php if ($reservasHoje): ?>
                                    <div class="table-responsive">
                                        <table class="table management-table">
                                            <thead>
                                                <tr>
                                                    <th>Hóspede</th>
                                                    <th>Quarto</th>
                                                    <th>Período</th>
                                                    <th>Estado</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($reservasHoje as $reservaItem): ?>
                                                    <tr>
                                                        <td><?= h($reservaItem['nome_completo']) ?></td>
                                                        <td><?= h($reservaItem['numero_quarto']) ?></td>
                                                        <td><?= h(date('d/m', strtotime((string) $reservaItem['data_chegada']))) ?>
                                                            –
                                                            <?= h(date('d/m', strtotime((string) $reservaItem['data_partida']))) ?>
                                                        </td>
                                                        <td><?= h($reservaItem['estado']) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <p class="empty-state">Não existem chegadas ou partidas registadas para hoje.</p>
                                <?php endif; ?>
                            </section>
                        </div>

                        <div class="dash-col">
                            <section class="panel management-panel">
                                <div class="panel-head">
                                    <div>
                                        <h2 class="panel-title">Estado dos quartos</h2>
                                        <p class="panel-sub">Distribuição actual · <?= $quantidadeQuartos ?> quartos</p>
                                    </div>
                                </div>
                                <div class="status-bar" role="img"
                                    aria-label="<?= $estadoQuartos['disponivel'] ?> disponíveis, <?= $estadoQuartos['ocupado'] ?> ocupados e <?= $estadoQuartos['manutencao'] ?> em manutenção">
                                    <?php if ($quantidadeQuartos > 0): ?>
                                        <span class="is-clean" style="flex-grow:<?= $estadoQuartos['disponivel'] ?>"></span>
                                        <span class="is-occupied" style="flex-grow:<?= $estadoQuartos['ocupado'] ?>"></span>
                                        <span class="is-ooo" style="flex-grow:<?= $estadoQuartos['manutencao'] ?>"></span>
                                    <?php endif; ?>
                                </div>
                                <ul class="status-list">
                                    <li><span class="status-key is-clean" aria-hidden="true">✓</span><span
                                            class="status-text"><strong>Disponíveis</strong><small>Prontos para
                                                reserva</small></span><span
                                            class="status-num"><?= $estadoQuartos['disponivel'] ?></span></li>
                                    <li><span class="status-key is-occupied" aria-hidden="true">♙</span><span
                                            class="status-text"><strong>Ocupados</strong><small>Quartos em
                                                uso</small></span><span
                                            class="status-num"><?= $estadoQuartos['ocupado'] ?></span></li>
                                    <li><span class="status-key is-ooo" aria-hidden="true">⌁</span><span
                                            class="status-text"><strong>Manutenção</strong><small>Quartos
                                                indisponíveis</small></span><span
                                            class="status-num"><?= $estadoQuartos['manutencao'] ?></span></li>
                                </ul>
                            </section>
                        </div>
                    </div>

                    <section class="management-panel panel">
                        <div class="panel-head">
                            <div>
                                <h2 class="panel-title">Acesso rápido</h2>
                                <p class="panel-sub">Escolha uma área para consultar ou gerir os respectivos registos.</p>
                            </div>
                        </div>
                        <div class="quick-links">
                            <?php foreach (array_slice($abas, 1, null, true) as $chave => $rotulo): ?>
                                <a href="gestao.php?tab=<?= h($chave) ?>"><?= h($rotulo) ?><span aria-hidden="true">→</span></a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php elseif ($aba === 'hospedes'): ?>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2><?= $tipoEdicao === 'hospede' && $editing ? 'Actualizar hóspede' : 'Registar hóspede' ?>
                                </h2>
                                <p>Os hóspedes associados a reservas não podem ser eliminados.</p>
                            </div>
                        </div>
                        <form method="post" class="management-form">
                            <input type="hidden" name="csrf_token" value="<?= $tokenCsrf ?>">
                            <input type="hidden" name="tab" value="hospedes">
                            <input type="hidden" name="action" value="guardar_hospede">
                            <input type="hidden" name="id" value="<?= selected($editing ?? [], 'id_hospede') ?>">
                            <div class="form-row">
                                <div class="form-group col-lg-3"><label for="guest-name">Nome completo *</label><input
                                        class="form-control" id="guest-name" name="nome"
                                        value="<?= selected($editing ?? [], 'nome_completo') ?>" maxlength="150" required>
                                </div>
                                <div class="form-group col-lg-3"><label for="guest-email">E-mail</label><input
                                        class="form-control" id="guest-email" type="email" name="email"
                                        value="<?= selected($editing ?? [], 'email') ?>" maxlength="150"></div>
                                <div class="form-group col-lg-3"><label for="guest-phone">Telefone</label><input
                                        class="form-control" id="guest-phone" name="telefone"
                                        value="<?= selected($editing ?? [], 'telefone') ?>" maxlength="30"></div>
                                <div class="form-group col-lg-3">
                                    <label for="guest-document">Documento</label>
                                    <input class="form-control" id="guest-document" name="documento"
                                        value="<?= selected($editing ?? [], 'documento_identificacao') ?>" maxlength="50">
                                </div>

                            </div>
                            <button class="btn btn-primary-action"
                                type="submit"><?= $tipoEdicao === 'hospede' && $editing ? 'Guardar alterações' : 'Adicionar hóspede' ?></button>
                            <?php if ($tipoEdicao === 'hospede' && $editing): ?><a class="btn btn-outline-light ml-2"
                                    href="gestao.php?tab=hospedes">Cancelar</a><?php endif; ?>
                        </form>
                    </section>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Hóspedes registados</h2>
                                <p><?= count($hospedes) ?> registo(s)</p>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table management-table">
                                <thead>
                                    <tr>
                                        <th>Nome</th>
                                        <th>E-mail</th>
                                        <th>Telefone</th>
                                        <th>Documento</th>
                                        <th>Acções</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($hospedes as $hospedeItem): ?>
                                        <tr>
                                            <td><?= h($hospedeItem['nome_completo']) ?></td>
                                            <td><?= h($hospedeItem['email'] ?? '—') ?></td>
                                            <td><?= h($hospedeItem['telefone'] ?? '—') ?></td>
                                            <td><?= h($hospedeItem['documento_identificacao'] ?? '—') ?></td>
                                            <td class="actions"><a class="btn btn-sm btn-outline-light"
                                                    href="<?= h(edit_link('hospedes', 'hospede', (int) $hospedeItem['id_hospede'])) ?>">Editar</a><?= delete_form($tokenCsrf, 'hospedes', 'eliminar_hospede', (int) $hospedeItem['id_hospede']) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$hospedes): ?>
                                        <tr>
                                            <td colspan="5" class="empty-state">Ainda não há hóspedes registados.</td>
                                        </tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php elseif ($aba === 'quartos'): ?>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2><?= $tipoEdicao === 'tipo' && $editing ? 'Actualizar tipo de quarto' : 'Cadastrar tipo de quarto' ?>
                                </h2>
                                <p>Defina a capacidade e o preço por noite.</p>
                            </div>
                        </div>
                        <form method="post" class="management-form">
                            <input type="hidden" name="csrf_token" value="<?= $tokenCsrf ?>"><input type="hidden" name="tab"
                                value="quartos"><input type="hidden" name="action" value="guardar_tipo"><input type="hidden"
                                name="id"
                                value="<?= selected($tipoEdicao === 'tipo' ? ($editing ?? []) : [], 'id_tipo') ?>">
                            <div class="form-row">
                                <div class="form-group col-md-4"><label for="type-name">Nome *</label><input
                                        class="form-control" id="type-name" name="nome"
                                        value="<?= selected($tipoEdicao === 'tipo' ? ($editing ?? []) : [], 'nome') ?>"
                                        required maxlength="120"></div>
                                <div class="form-group col-md-2"><label for="capacity">Capacidade *</label><input
                                        class="form-control" id="capacity" type="number" min="1" name="capacidade"
                                        value="<?= selected($tipoEdicao === 'tipo' ? ($editing ?? []) : [], 'capacidade_pessoas', 2) ?>"
                                        required></div>
                                <div class="form-group col-md-2"><label for="rate">Preço/noite *</label><input
                                        class="form-control" id="rate" type="number" min="0" step="0.01" name="preco_noite"
                                        value="<?= selected($tipoEdicao === 'tipo' ? ($editing ?? []) : [], 'preco_noite') ?>"
                                        required></div>
                                <div class="form-group col-md-4"><label for="type-description">Descrição</label><input
                                        class="form-control" id="type-description" name="descricao"
                                        value="<?= selected($tipoEdicao === 'tipo' ? ($editing ?? []) : [], 'descricao') ?>">
                                </div>
                            </div>
                            <button class="btn btn-primary-action"
                                type="submit"><?= $tipoEdicao === 'tipo' && $editing ? 'Guardar alterações' : 'Adicionar tipo' ?></button>
                            <?php if ($tipoEdicao === 'tipo' && $editing): ?><a class="btn btn-outline-light ml-2"
                                    href="gestao.php?tab=quartos">Cancelar</a><?php endif; ?>
                        </form>
                    </section>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Tipos de quarto</h2>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table management-table">
                                <thead>
                                    <tr>
                                        <th>Tipo</th>
                                        <th>Capacidade</th>
                                        <th>Preço/noite</th>
                                        <th>Acções</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tiposQuarto as $tipoQuartoItem): ?>
                                        <tr>
                                            <td><?= h($tipoQuartoItem['nome']) ?></td>
                                            <td><?= (int) $tipoQuartoItem['capacidade_pessoas'] ?></td>
                                            <td><?= number_format((float) $tipoQuartoItem['preco_noite'], 2, ',', ' ') ?> MT
                                            </td>
                                            <td class="actions"><a class="btn btn-sm btn-outline-light"
                                                    href="<?= h(edit_link('quartos', 'tipo', (int) $tipoQuartoItem['id_tipo'])) ?>">Editar</a><?= delete_form($tokenCsrf, 'quartos', 'eliminar_tipo', (int) $tipoQuartoItem['id_tipo']) ?>
                                            </td>
                                        </tr><?php endforeach; ?>
                                    <?php if (!$tiposQuarto): ?>
                                        <tr>
                                            <td colspan="4" class="empty-state">Registe primeiro um tipo de quarto.</td>
                                        </tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2><?= $tipoEdicao === 'quarto' && $editing ? 'Actualizar quarto' : 'Cadastrar quarto' ?>
                                </h2>
                                <p>Quartos associados a reservas não podem ser eliminados.</p>
                            </div>
                        </div>
                        <form method="post" class="management-form">
                            <input type="hidden" name="csrf_token" value="<?= $tokenCsrf ?>"><input type="hidden" name="tab"
                                value="quartos"><input type="hidden" name="action" value="guardar_quarto"><input
                                type="hidden" name="id"
                                value="<?= selected($tipoEdicao === 'quarto' ? ($editing ?? []) : [], 'id_quarto') ?>">
                            <div class="form-row">
                                <div class="form-group col-md-3"><label for="room-number">Número *</label><input
                                        class="form-control" id="room-number" name="numero_quarto"
                                        value="<?= selected($tipoEdicao === 'quarto' ? ($editing ?? []) : [], 'numero_quarto') ?>"
                                        required maxlength="20"></div>
                                <div class="form-group col-md-3"><label for="room-type">Tipo *</label>
                                    <select class="form-control" id="room-type" name="id_tipo" required>
                                        <option value="">Seleccione</option>
                                        <?php foreach ($tiposQuarto as $tipoQuartoItem): ?>
                                            <option value="<?= (int) $tipoQuartoItem['id_tipo'] ?>" <?= (int) ($editing['id_tipo'] ?? 0) === (int) $tipoQuartoItem['id_tipo'] && $tipoEdicao === 'quarto' ? 'selected' : '' ?>>
                                                <?= h($tipoQuartoItem['nome']) ?>
                                            </option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group col-md-2"><label for="room-floor">Piso</label><input
                                        class="form-control" id="room-floor" type="number" name="andar"
                                        value="<?= selected($tipoEdicao === 'quarto' ? ($editing ?? []) : [], 'andar') ?>">
                                </div>
                                <div class="form-group col-md-4"><label for="room-state">Estado</label><select
                                        class="form-control" id="room-state" name="estado">
                                        <option value="disponivel" <?= ($editing['estado_atual'] ?? 'disponivel') === 'disponivel' ? 'selected' : '' ?>>Disponível</option>
                                        <option value="ocupado" <?= ($editing['estado_atual'] ?? '') === 'ocupado' ? 'selected' : '' ?>>Ocupado</option>
                                        <option value="manutencao" <?= ($editing['estado_atual'] ?? '') === 'manutencao' ? 'selected' : '' ?>>Manutenção</option>
                                    </select></div>
                            </div>
                            <button class="btn btn-primary-action"
                                type="submit"><?= $tipoEdicao === 'quarto' && $editing ? 'Guardar alterações' : 'Adicionar quarto' ?></button>
                            <?php if ($tipoEdicao === 'quarto' && $editing): ?><a class="btn btn-outline-light ml-2"
                                    href="gestao.php?tab=quartos">Cancelar</a><?php endif; ?>
                        </form>
                    </section>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Quartos registados</h2>
                                <p><?= count($quartos) ?> quarto(s)</p>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table management-table">
                                <thead>
                                    <tr>
                                        <th>Número</th>
                                        <th>Tipo</th>
                                        <th>Piso</th>
                                        <th>Estado</th>
                                        <th>Acções</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($quartos as $quartoItem): ?>
                                        <tr>
                                            <td><?= h($quartoItem['numero_quarto']) ?></td>
                                            <td><?= h($quartoItem['tipo_nome']) ?></td>
                                            <td><?= h($quartoItem['andar'] ?? '—') ?></td>
                                            <td><?= h($quartoItem['estado_atual']) ?></td>
                                            <td class="actions"><a class="btn btn-sm btn-outline-light"
                                                    href="<?= h(edit_link('quartos', 'quarto', (int) $quartoItem['id_quarto'])) ?>">Editar</a><?= delete_form($tokenCsrf, 'quartos', 'eliminar_quarto', (int) $quartoItem['id_quarto']) ?>
                                            </td>
                                        </tr><?php endforeach; ?>
                                    <?php if (!$quartos): ?>
                                        <tr>
                                            <td colspan="5" class="empty-state">Ainda não há quartos registados.</td>
                                        </tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php elseif ($aba === 'reservas'): ?>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2><?= $tipoEdicao === 'reserva' && $editing ? 'Actualizar reserva' : 'Registar reserva' ?>
                                </h2>
                                <p>O total é calculado com base no preço do quarto e no número de noites.</p>
                            </div>
                        </div>
                        <form method="post" class="management-form">
                            <input type="hidden" name="csrf_token" value="<?= $tokenCsrf ?>"><input type="hidden" name="tab"
                                value="reservas"><input type="hidden" name="action" value="guardar_reserva"><input
                                type="hidden" name="id"
                                value="<?= selected($tipoEdicao === 'reserva' ? ($editing ?? []) : [], 'id_reserva') ?>">
                            <div class="form-row">
                                <div class="form-group col-lg-3"><label for="booking-guest">Hóspede *</label><select
                                        class="form-control" id="booking-guest" name="id_hospede" required>
                                        <option value="">Seleccione</option><?php foreach ($hospedes as $hospedeItem): ?>
                                            <option value="<?= (int) $hospedeItem['id_hospede'] ?>" <?= (int) ($editing['id_hospede'] ?? 0) === (int) $hospedeItem['id_hospede'] && $tipoEdicao === 'reserva' ? 'selected' : '' ?>>
                                                <?= h($hospedeItem['nome_completo']) ?>
                                            </option><?php endforeach; ?>
                                    </select></div>
                                <div class="form-group col-lg-3"><label for="booking-room">Quarto *</label><select
                                        class="form-control" id="booking-room" name="id_quarto" required>
                                        <option value="">Seleccione</option><?php foreach ($quartos as $quartoItem): ?>
                                            <option value="<?= (int) $quartoItem['id_quarto'] ?>" <?= (int) ($editing['id_quarto'] ?? 0) === (int) $quartoItem['id_quarto'] && $tipoEdicao === 'reserva' ? 'selected' : '' ?>>
                                                <?= h($quartoItem['numero_quarto'] . ' · ' . $quartoItem['tipo_nome']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select></div>
                                <div class="form-group col-lg-2"><label for="arrival">Chegada *</label><input
                                        class="form-control" id="arrival" type="date" name="data_chegada"
                                        value="<?= selected($tipoEdicao === 'reserva' ? ($editing ?? []) : [], 'data_chegada') ?>"
                                        required></div>
                                <div class="form-group col-lg-2"><label for="departure">Partida *</label><input
                                        class="form-control" id="departure" type="date" name="data_partida"
                                        value="<?= selected($tipoEdicao === 'reserva' ? ($editing ?? []) : [], 'data_partida') ?>"
                                        required></div>
                                <div class="form-group col-lg-2"><label for="booking-state">Estado</label><select
                                        class="form-control" id="booking-state"
                                        name="estado"><?php foreach (['pendente', 'confirmada', 'cancelada', 'check_in', 'check_out'] as $estadoItem): ?>
                                            <option value="<?= h($estadoItem) ?>" <?= ($editing['estado'] ?? 'pendente') === $estadoItem && $tipoEdicao === 'reserva' ? 'selected' : '' ?>>
                                                <?= h(ucfirst(str_replace('_', ' ', $estadoItem))) ?>
                                            </option><?php endforeach; ?>
                                    </select></div>
                            </div>
                            <button class="btn btn-primary-action"
                                type="submit"><?= $tipoEdicao === 'reserva' && $editing ? 'Guardar alterações' : 'Adicionar reserva' ?></button>
                            <?php if ($tipoEdicao === 'reserva' && $editing): ?><a class="btn btn-outline-light ml-2"
                                    href="gestao.php?tab=reservas">Cancelar</a><?php endif; ?>
                        </form>
                    </section>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Reservas</h2>
                                <p><?= count($reservasFiltradas) ?> de <?= count($reservas) ?> reserva(s)</p>
                            </div>
                        </div>
                        <form method="get" class="reservation-search" role="search" aria-label="Pesquisar reservas">
                            <input type="hidden" name="tab" value="reservas">
                            <div class="reservation-search-field">
                                <label for="reservation-search" class="visually-hidden">Pesquisar reservas</label>
                                <span class="reservation-search-icon" aria-hidden="true">⌕</span>
                                <input id="reservation-search" class="form-control" type="search" name="reserva_q"
                                    value="<?= h($pesquisaReserva) ?>"
                                    placeholder="Hóspede, quarto, estado, data ou nº da reserva" autocomplete="off">
                            </div>
                            <select class="form-control reservation-state-filter" name="reserva_estado"
                                aria-label="Filtrar reservas por estado">
                                <option value="">Todos os estados</option>
                                <?php foreach ($estadosReservaValidos as $estadoItem): ?>
                                    <option value="<?= h($estadoItem) ?>" <?= $filtroEstadoReserva === $estadoItem ? 'selected' : '' ?>>
                                        <?= h(ucfirst(str_replace('_', ' ', $estadoItem))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-primary-action" type="submit">Pesquisar</button>
                            <?php if ($pesquisaReserva !== '' || $filtroEstadoReserva !== ''): ?>
                                <a class="btn btn-outline-light" href="gestao.php?tab=reservas">Limpar</a>
                            <?php endif; ?>
                        </form>
                        <div class="table-responsive">
                            <table class="table management-table">
                                <thead>
                                    <tr>
                                        <th>Hóspede</th>
                                        <th>Quarto</th>
                                        <th>Período</th>
                                        <th>Total</th>
                                        <th>Estado</th>
                                        <th>Acções</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($reservasFiltradas as $reservaItem): ?>
                                        <tr>
                                            <td><?= h($reservaItem['nome_completo']) ?></td>
                                            <td><?= h($reservaItem['numero_quarto']) ?> · <?= h($reservaItem['tipo_nome']) ?>
                                            </td>
                                            <td><?= h($reservaItem['data_chegada']) ?> — <?= h($reservaItem['data_partida']) ?>
                                            </td>
                                            <td><?= number_format((float) $reservaItem['valor_total'], 2, ',', ' ') ?> MT</td>
                                            <td><?= h($reservaItem['estado']) ?></td>
                                            <td class="actions"><a class="btn btn-sm btn-outline-light"
                                                    href="<?= h(edit_link('reservas', 'reserva', (int) $reservaItem['id_reserva'])) ?>">Editar</a><?= delete_form($tokenCsrf, 'reservas', 'eliminar_reserva', (int) $reservaItem['id_reserva']) ?>
                                            </td>
                                        </tr><?php endforeach; ?>
                                    <?php if (!$reservasFiltradas): ?>
                                        <tr>
                                            <td colspan="6" class="empty-state">
                                                <?= $reservas ? 'Nenhuma reserva corresponde à pesquisa.' : 'Ainda não há reservas registadas.' ?>
                                            </td>
                                        </tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php elseif ($aba === 'pagamentos'): ?>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2><?= $tipoEdicao === 'pagamento' && $editing ? 'Actualizar pagamento' : 'Registar pagamento' ?>
                                </h2>
                                <p>Registe o valor, o método e o estado de cada pagamento.</p>
                            </div>
                        </div>
                        <form method="post" class="management-form">
                            <input type="hidden" name="csrf_token" value="<?= $tokenCsrf ?>"><input type="hidden" name="tab"
                                value="pagamentos"><input type="hidden" name="action" value="guardar_pagamento"><input
                                type="hidden" name="id"
                                value="<?= selected($tipoEdicao === 'pagamento' ? ($editing ?? []) : [], 'id_pagamento') ?>">
                            <div class="form-row">
                                <div class="form-group col-lg-3"><label for="payment-reservation">Reserva *</label><select
                                        class="form-control" id="payment-reservation" name="id_reserva" required>
                                        <option value="">Seleccione</option><?php foreach ($reservas as $reservaItem): ?>
                                            <option value="<?= (int) $reservaItem['id_reserva'] ?>" <?= (int) ($editing['id_reserva'] ?? 0) === (int) $reservaItem['id_reserva'] && $tipoEdicao === 'pagamento' ? 'selected' : '' ?>>
                                                #<?= (int) $reservaItem['id_reserva'] ?> ·
                                                <?= h($reservaItem['nome_completo']) ?>
                                            </option><?php endforeach; ?>
                                    </select></div>
                                <div class="form-group col-lg-2"><label for="payment-amount">Valor (MT) *</label><input
                                        class="form-control" id="payment-amount" type="number" min="0.01" step="0.01"
                                        name="valor"
                                        value="<?= selected($tipoEdicao === 'pagamento' ? ($editing ?? []) : [], 'valor') ?>"
                                        required></div>
                                <div class="form-group col-lg-2"><label for="payment-date">Data e hora *</label><input
                                        class="form-control" id="payment-date" type="datetime-local" name="data_pagamento"
                                        value="<?= isset($editing['data_pagamento']) && $tipoEdicao === 'pagamento' ? h(date('Y-m-d\TH:i', strtotime($editing['data_pagamento']))) : date('Y-m-d\TH:i') ?>"
                                        required></div>
                                <div class="form-group col-lg-2"><label for="payment-method">Método *</label><select
                                        class="form-control" id="payment-method"
                                        name="metodo"><?php foreach (['dinheiro' => 'Dinheiro', 'cartao' => 'Cartão', 'transferencia' => 'Transferência', 'mpesa' => 'M-Pesa', 'outro' => 'Outro'] as $valorInformado => $rotulo): ?>
                                            <option value="<?= h($valorInformado) ?>" <?= ($editing['metodo'] ?? 'dinheiro') === $valorInformado && $tipoEdicao === 'pagamento' ? 'selected' : '' ?>>
                                                <?= h($rotulo) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select></div>
                                <div class="form-group col-lg-1"><label for="payment-state">Estado</label><select
                                        class="form-control" id="payment-state"
                                        name="estado"><?php foreach (['pago', 'pendente', 'estornado'] as $estadoItem): ?>
                                            <option value="<?= h($estadoItem) ?>" <?= ($editing['estado'] ?? 'pago') === $estadoItem && $tipoEdicao === 'pagamento' ? 'selected' : '' ?>>
                                                <?= h(ucfirst($estadoItem)) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select></div>
                                <div class="form-group col-lg-2"><label for="payment-reference">Referência</label><input
                                        class="form-control" id="payment-reference" name="referencia"
                                        value="<?= selected($tipoEdicao === 'pagamento' ? ($editing ?? []) : [], 'referencia') ?>"
                                        maxlength="100"></div>
                            </div>
                            <button class="btn btn-primary-action"
                                type="submit"><?= $tipoEdicao === 'pagamento' && $editing ? 'Guardar alterações' : 'Adicionar pagamento' ?></button>
                            <?php if ($tipoEdicao === 'pagamento' && $editing): ?><a class="btn btn-outline-light ml-2"
                                    href="gestao.php?tab=pagamentos">Cancelar</a><?php endif; ?>
                        </form>
                    </section>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Pagamentos</h2>
                                <p><?= count($pagamentos) ?> registo(s) · Total recebido:
                                    <?= number_format($totalPago, 2, ',', ' ') ?> MT
                                </p>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table management-table">
                                <thead>
                                    <tr>
                                        <th>Reserva</th>
                                        <th>Hóspede</th>
                                        <th>Data</th>
                                        <th>Valor</th>
                                        <th>Método</th>
                                        <th>Estado</th>
                                        <th>Acções</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pagamentos as $pagamentoItem): ?>
                                        <tr>
                                            <td>#<?= (int) $pagamentoItem['id_reserva'] ?></td>
                                            <td><?= h($pagamentoItem['nome_completo']) ?></td>
                                            <td><?= h($pagamentoItem['data_pagamento']) ?></td>
                                            <td><?= number_format((float) $pagamentoItem['valor'], 2, ',', ' ') ?> MT</td>
                                            <td><?= h($pagamentoItem['metodo']) ?></td>
                                            <td><?= h($pagamentoItem['estado']) ?></td>
                                            <td class="actions"><a class="btn btn-sm btn-outline-light"
                                                    href="<?= h(edit_link('pagamentos', 'pagamento', (int) $pagamentoItem['id_pagamento'])) ?>">Editar</a><?= delete_form($tokenCsrf, 'pagamentos', 'eliminar_pagamento', (int) $pagamentoItem['id_pagamento']) ?>
                                            </td>
                                        </tr><?php endforeach; ?>
                                    <?php if (!$pagamentos): ?>
                                        <tr>
                                            <td colspan="7" class="empty-state">Ainda não há pagamentos registados.</td>
                                        </tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php elseif ($aba === 'servicos'): ?>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2><?= $tipoEdicao === 'servico' && $editing ? 'Actualizar serviço' : 'Cadastrar serviço' ?>
                                </h2>
                                <p>O catálogo permite adicionar serviços às reservas dos hóspedes.</p>
                            </div>
                        </div>
                        <form method="post" class="management-form">
                            <input type="hidden" name="csrf_token" value="<?= $tokenCsrf ?>"><input type="hidden" name="tab"
                                value="servicos"><input type="hidden" name="action" value="guardar_servico"><input
                                type="hidden" name="id"
                                value="<?= selected($tipoEdicao === 'servico' ? ($editing ?? []) : [], 'id_servico') ?>">
                            <div class="form-row">
                                <div class="form-group col-md-4"><label for="service-name">Nome *</label><input
                                        class="form-control" id="service-name" name="nome"
                                        value="<?= selected($tipoEdicao === 'servico' ? ($editing ?? []) : [], 'nome') ?>"
                                        maxlength="120" required></div>
                                <div class="form-group col-md-5"><label for="service-description">Descrição</label><input
                                        class="form-control" id="service-description" name="descricao"
                                        value="<?= selected($tipoEdicao === 'servico' ? ($editing ?? []) : [], 'descricao') ?>">
                                </div>
                                <div class="form-group col-md-2"><label for="service-price">Preço base (MT) *</label><input
                                        class="form-control" id="service-price" type="number" name="preco_base" min="0"
                                        step="0.01"
                                        value="<?= selected($tipoEdicao === 'servico' ? ($editing ?? []) : [], 'preco_base') ?>"
                                        required></div>
                                <div class="form-group col-md-1 d-flex align-items-end"><label class="check-label"><input
                                            type="checkbox" name="ativo" value="1" <?= !isset($editing['ativo']) || ($tipoEdicao === 'servico' && (int) $editing['ativo'] === 1) ? 'checked' : '' ?>>
                                        Activo</label></div>
                            </div>
                            <button class="btn btn-primary-action"
                                type="submit"><?= $tipoEdicao === 'servico' && $editing ? 'Guardar alterações' : 'Adicionar serviço' ?></button>
                            <?php if ($tipoEdicao === 'servico' && $editing): ?><a class="btn btn-outline-light ml-2"
                                    href="gestao.php?tab=servicos">Cancelar</a><?php endif; ?>
                        </form>
                    </section>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Catálogo de serviços</h2>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table management-table">
                                <thead>
                                    <tr>
                                        <th>Serviço</th>
                                        <th>Descrição</th>
                                        <th>Preço base</th>
                                        <th>Estado</th>
                                        <th>Acções</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($servicos as $servicoItem): ?>
                                        <tr>
                                            <td><?= h($servicoItem['nome']) ?></td>
                                            <td><?= h($servicoItem['descricao'] ?? '—') ?></td>
                                            <td><?= number_format((float) $servicoItem['preco_base'], 2, ',', ' ') ?> MT</td>
                                            <td><?= (int) $servicoItem['ativo'] === 1 ? 'Activo' : 'Inactivo' ?></td>
                                            <td class="actions"><a class="btn btn-sm btn-outline-light"
                                                    href="<?= h(edit_link('servicos', 'servico', (int) $servicoItem['id_servico'])) ?>">Editar</a><?= delete_form($tokenCsrf, 'servicos', 'eliminar_servico', (int) $servicoItem['id_servico']) ?>
                                            </td>
                                        </tr><?php endforeach; ?>
                                    <?php if (!$servicos): ?>
                                        <tr>
                                            <td colspan="5" class="empty-state">Ainda não há serviços registados.</td>
                                        </tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Adicionar serviço a uma reserva</h2>
                                <p>O custo do serviço é acrescentado ao total da reserva.</p>
                            </div>
                        </div>
                        <form method="post" class="management-form">
                            <input type="hidden" name="csrf_token" value="<?= $tokenCsrf ?>"><input type="hidden" name="tab"
                                value="servicos"><input type="hidden" name="action" value="adicionar_servico_reserva">
                            <div class="form-row">
                                <div class="form-group col-md-5"><label for="service-booking">Reserva *</label><select
                                        class="form-control" id="service-booking" name="id_reserva" required>
                                        <option value="">Seleccione</option>
                                        <?php foreach ($reservas as $reservaItem):
                                            if ($reservaItem['estado'] !== 'cancelada'): ?>
                                                <option value="<?= (int) $reservaItem['id_reserva'] ?>">
                                                    #<?= (int) $reservaItem['id_reserva'] ?> ·
                                                    <?= h($reservaItem['nome_completo']) ?>
                                                </option><?php endif; endforeach; ?>
                                    </select></div>
                                <div class="form-group col-md-5"><label for="service-choice">Serviço activo *</label><select
                                        class="form-control" id="service-choice" name="id_servico" required>
                                        <option value="">Seleccione</option>
                                        <?php foreach ($servicos as $servicoItem):
                                            if ((int) $servicoItem['ativo'] === 1): ?>
                                                <option value="<?= (int) $servicoItem['id_servico'] ?>">
                                                    <?= h($servicoItem['nome']) ?> ·
                                                    <?= number_format((float) $servicoItem['preco_base'], 2, ',', ' ') ?> MT
                                                </option>
                                            <?php endif; endforeach; ?>
                                    </select></div>
                                <div class="form-group col-md-2"><label for="service-quantity">Quantidade *</label><input
                                        class="form-control" id="service-quantity" type="number" name="quantidade" min="1"
                                        value="1" required></div>
                            </div>
                            <button class="btn btn-primary-action" type="submit">Adicionar à reserva</button>
                        </form>
                    </section>
                    <section class="management-panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Serviços consumidos</h2>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table management-table">
                                <thead>
                                    <tr>
                                        <th>Reserva</th>
                                        <th>Hóspede</th>
                                        <th>Serviço</th>
                                        <th>Quantidade</th>
                                        <th>Preço unitário</th>
                                        <th>Data</th>
                                        <th>Acções</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($servicosReserva as $consumoItem): ?>
                                        <tr>
                                            <td>#<?= (int) $consumoItem['id_reserva'] ?></td>
                                            <td><?= h($consumoItem['nome_completo']) ?></td>
                                            <td><?= h($consumoItem['servico_nome']) ?></td>
                                            <td><?= (int) $consumoItem['quantidade'] ?></td>
                                            <td><?= number_format((float) $consumoItem['preco_unitario'], 2, ',', ' ') ?> MT
                                            </td>
                                            <td><?= h($consumoItem['data_consumo']) ?></td>
                                            <td><?= delete_form($tokenCsrf, 'servicos', 'remover_servico_reserva', (int) $consumoItem['id_reserva_servico']) ?>
                                            </td>
                                        </tr><?php endforeach; ?>
                                    <?php if (!$servicosReserva): ?>
                                        <tr>
                                            <td colspan="7" class="empty-state">Ainda não há serviços associados a reservas.
                                            </td>
                                        </tr><?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                <?php endif; ?>
            </main>
            <footer class="app-footer">
                <p>RVHotel · Gestão hoteleira</p>
                <p>Idilson Pedro Mondlane © Copyright 2025.</p>
            </footer>
        </div>
    </div>
    <script src="frontdesk/js/vendor/bootstrap.bundle.min.js"></script>
    <?php if (($_SESSION['user_status'] ?? null) === 't'): ?>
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
    <?php endif; ?>
</body>

</html>