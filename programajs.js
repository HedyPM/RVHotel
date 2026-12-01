function alerta() {

    var nome = window.prompt("Digite o seu nome");
    alert("Seja bem vindo " + nome + "!");

}
const taxasCambio = {
    USD: 64.59,
    EUR: 72.30,
    ZAR: 3.91
};

const formulario = document.getElementById("formulario");
const campoMoeda = document.getElementById("moeda");
const campoPreco = document.getElementById("precoCif");
const campoCambio = document.getElementById("cambio");

// Formatar valores em meticais
function formatarMoeda(valor) {
    return valor.toLocaleString("pt-MZ", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    }) + " MT";
}


campoMoeda.addEventListener("change", function () {
    campoCambio.value = taxasCambio[campoMoeda.value];
});
formulario.addEventListener("submit", function (event) {
    event.preventDefault();

    const valorImportacao = Number(campoPreco.value);
    const cambio = Number(campoCambio.value);

    if (!Number.isFinite(valorImportacao) || !Number.isFinite(cambio) || valorImportacao <= 0 || cambio <= 0) {
        alert("Introduza um valor de importação e um câmbio superiores a zero.");
        return;
    }

    const cifMt = valorImportacao * cambio;

    const direitos = cifMt * 0.20;
    const ice = (cifMt + direitos) * 0.05;
    const iva = (cifMt + direitos + ice) * 0.16;
    const totalImpostos = direitos + ice + iva;
    const totalPagar = cifMt + totalImpostos;
    document.getElementById("valCifMt").textContent = formatarMoeda(cifMt);
    document.getElementById("valDireitos").textContent = formatarMoeda(direitos);
    document.getElementById("valIce").textContent = formatarMoeda(ice);
    document.getElementById("valIva").textContent = formatarMoeda(iva);
    document.getElementById("valImpostos").textContent = formatarMoeda(totalImpostos);
    document.getElementById("valTotal").textContent = formatarMoeda(totalPagar);
    document.getElementById("mensagem").hidden = false;
});

formulario.addEventListener("reset", function () {
    document.getElementById("valCifMt").textContent = "0,00 MT";
    document.getElementById("valDireitos").textContent = "0,00 MT";
    document.getElementById("valIce").textContent = "0,00 MT";
    document.getElementById("valIva").textContent = "0,00 MT";
    document.getElementById("valImpostos").textContent = "0,00 MT";
    document.getElementById("valTotal").textContent = "0,00 MT";
    document.getElementById("mensagem").hidden = true;
});