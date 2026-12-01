<?php
session_start();
if (!isset($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
    header('Location: login.php');
    exit;
}
?>
<script>alert("Conectado ")</script>
<?php
if ($_SESSION['user_status'] === 'f') {
    header('Location: logout.php');
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>registar administrador</title>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/gestao.css">
    <link rel="shortcut icon" href="images/rv logo.png" type="">
</head>

<body>
    <form method="post" class="management-form">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="tab" value="hospedes">
        <input type="hidden" name="action" value="guardar_hospede">
        <input type="hidden" name="id" value="<?= selected($editing ?? [], 'id_hospede') ?>">
        <div class="form-row">
            <div class="form-group col-lg-3"><label for="guest-name">Nome completo *</label><input class="form-control"
                    id="guest-name" name="nome" value="<?= selected($editing ?? [], 'nome_completo') ?>" maxlength="150"
                    required></div>
            <div class="form-group col-lg-3"><label for="guest-email">E-mail</label><input class="form-control"
                    id="guest-email" type="email" name="email" value="<?= selected($editing ?? [], 'email') ?>"
                    maxlength="150"></div>
            <div class="form-group col-lg-3"><label for="guest-phone">Telefone</label><input class="form-control"
                    id="guest-phone" name="telefone" value="<?= selected($editing ?? [], 'telefone') ?>" maxlength="30">
            </div>
            <div class="form-group col-lg-3"><label for="guest-document">Documento</label><input class="form-control"
                    id="guest-document" name="documento"
                    value="<?= selected($editing ?? [], 'documento_identificacao') ?>" maxlength="50"></div>
        </div>
        <button class="btn btn-primary-action" type="submit">
            <?= $editKind === 'hospede' && $editing ? 'Guardar alterações' : 'Adicionar hóspede' ?>
        </button>
        <?php if ($editKind === 'hospede' && $editing): ?><a class="btn btn-outline-light ml-2"
                href="gestao.php?tab=hospedes">Cancelar</a>
        <?php endif; ?>
    </form>


</body>

</html>