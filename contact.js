

function enviar() {
    const nome = document.getElementById("name").value;
    const email = document.getElementById("email").value;
    const assunto = document.getElementById("subject").value;
    const mensagem = document.getElementById("message").value;



    const corpo =
        "Nome: " + nome + "\n" +
        "E-mail: " + email + "\n\n" +
        "Mensagem:\n" + mensagem;

    const destinatario = "hedymondlane@gmail.com";
    const link = "https://mail.google.com/mail/?view=cm&fs=1&to=" + destinatario +
        "&tf=cm?subject=" + encodeURIComponent(assunto) +
        "&body=" + encodeURIComponent(corpo);

    window.location.href = link;
}
function resetForm() {
    document.getElementById("name").value = "";
    document.getElementById("email").value = "";
    document.getElementById("subject").value = "";
    document.getElementById("message").value = "";
}
function mais() {

    document.getElementById("mais").style.display = "none";
    document.getElementById("testb").innerHTML = "Ler mais"
}

function alternar() {
    let elemento = document.getElementById("mais");

    if (elemento.style.display === "none") {
        elemento.style.display = "block";
        document.getElementById("testb").innerHTML = "Ler menos"
    } else {
        elemento.style.display = "none";
        document.getElementById("testb").innerHTML = "Ler mais"
    }
}
function reservas() {
    const chegadaInput = document.getElementById("chegada");
    const saidaInput = document.getElementById("saida");
    const chegada = chegadaInput.value;
    const saida = saidaInput.value;

    if (!chegada || !saida) {
        alert("Seleccione a data de chegada e a data de partida.");
        return;
    }

    const hoje = new Date();
    const dataHoje = [
        hoje.getFullYear(),
        String(hoje.getMonth() + 1).padStart(2, "0"),
        String(hoje.getDate()).padStart(2, "0")
    ].join("-");

    if (chegada < dataHoje) {
        alert("A data de chegada não pode ser anterior a hoje.");
        chegadaInput.focus();
        return;
    }

    if (saida <= chegada) {
        alert("A data de partida deve ser posterior à data de chegada.");
        saidaInput.focus();
        return;
    }

    const params = new URLSearchParams({
        chegada: chegada,
        saida: saida
    });

    window.location.href = "Reserva.php?" + params.toString();
}

