/**
 * Aprendiz – relatório mensal do aluguer da sala (Excel por e-mail)
 *
 * No dia 1 de cada mês, por volta das 9h00 de Luanda, envia um Excel com os alugueres da sala,
 * de 1 de fevereiro até ao último dia do mês anterior. Os dados são as reservas confirmadas na
 * Área reservada do site (não usa o Google Calendar).
 *
 *   Execução de 1 de janeiro de 2027   → 01/02/2026 a 31/12/2026
 *   Execução de 1 de fevereiro de 2027 → 01/02/2026 a 31/01/2027 (ciclo completo)
 *   Execução de 1 de março de 2027     → 01/02/2027 a 28/02/2027 (começa um ciclo novo)
 *
 * COMO ATIVAR (depois de o site estar atualizado, com a conta Google da Aprendiz):
 *  1. Em aprendiz2021.com/painel, no fim da página, abra "Chave do relatório mensal" e copie a chave.
 *  2. Abra https://script.google.com e clique em "Novo projeto". Apague o que lá estiver e cole TODO este código.
 *  3. Na linha RELATORIO_CHAVE_SITE, troque o texto entre aspas pela chave copiada, e guarde.
 *     (A chave fica só na sua conta Google; nunca a ponha no GitHub.)
 *  4. Na lista de funções, em cima, escolha "instalarRelatorioMensal", clique em "Executar" e autorize.
 *  5. Para receber já um relatório de teste, escolha "relatorioMensalSala" e clique em "Executar".
 */
var RELATORIO_CHAVE_SITE = "COLE-AQUI-A-CHAVE-DO-PAINEL";
var RELATORIO_SITE = "https://aprendiz2021.com/api/relatorio";
var RELATORIO_FUSO = "Africa/Luanda";
var RELATORIO_PARA = "geral@aprendiz2021.com";
var RELATORIO_MES_INICIO = 2;                                            // 2 = fevereiro
var RELATORIO_PRECO_HORA = { util: 5000, sabado: 6000, domingo: 7000 };  // Kz, iguais aos do site
var RELATORIO_DIAS = ["Domingo", "Segunda", "Terça", "Quarta", "Quinta", "Sexta", "Sábado"];

/** Executar UMA vez. Repetir não duplica: o agendamento anterior é substituído. */
function instalarRelatorioMensal() {
  reservasDoSite(periodoRelatorio(new Date()));  // avisa já se a chave estiver errada
  ScriptApp.getProjectTriggers().forEach(function (t) {
    if (t.getHandlerFunction() === "relatorioMensalSala") ScriptApp.deleteTrigger(t);
  });
  ScriptApp.newTrigger("relatorioMensalSala").timeBased()
    .onMonthDay(1).atHour(9).nearMinute(0).inTimezone(RELATORIO_FUSO).create();
}

/** Cria o Excel e envia-o para RELATORIO_PARA. */
function relatorioMensalSala() {
  var p = periodoRelatorio(new Date());
  var linhas;
  try { linhas = reservasDoSite(p); } catch (err) {
    MailApp.sendEmail({
      to: RELATORIO_PARA, name: "Aprendiz – Consultoria & Formação", subject: "Relatório do aluguer da sala: não foi possível criar",
      body: "Não foi possível ler as reservas do site: " + err.message + ".\n\n" +
        "Depois de resolver, abra o projeto em script.google.com e execute \"relatorioMensalSala\" para receber o relatório.",
    });
    throw err;
  }
  var nome = "Relatório aluguer sala – " + p.de + " a " + p.ate;
  var periodo = dataPt(p.de) + " a " + dataPt(p.ate);

  var ss = SpreadsheetApp.create(nome), xlsx;
  try {
    preencherRelatorio(ss, periodo, p.meses, linhas);
    SpreadsheetApp.flush();
    xlsx = UrlFetchApp.fetch("https://docs.google.com/spreadsheets/d/" + ss.getId() + "/export?format=xlsx",
      { headers: { Authorization: "Bearer " + ScriptApp.getOAuthToken() } }).getBlob().setName(nome + ".xlsx");
  } finally {
    DriveApp.getFileById(ss.getId()).setTrashed(true);  // a folha é só temporária
  }

  var horas = 0, valor = 0;
  linhas.forEach(function (l) { horas += l.horas; valor += Math.ceil(l.horas) * l.preco; });
  MailApp.sendEmail({
    to: RELATORIO_PARA, name: "Aprendiz – Consultoria & Formação",
    subject: "Relatório do aluguer da sala de formação – " + periodo,
    body: "Segue em anexo o relatório do aluguer da sala de formação (" + periodo + ").\n\n" +
      "Alugueres: " + linhas.length + "\nHoras: " + String(Math.round(horas * 100) / 100).replace(".", ",") +
      "\nValor estimado: " + String(valor).replace(/\B(?=(\d{3})+(?!\d))/g, ".") + " Kz\n\n" +
      "Fonte: reservas confirmadas na Área reservada do site. O valor usa os preços por hora do site e, como no site, " +
      "cada hora iniciada conta como hora completa.",
    attachments: [xlsx],
  });
}

/** Período do relatório para o dia indicado: { de, ate } em yyyy-MM-dd e a lista de meses yyyy-MM. */
function periodoRelatorio(hoje) {
  var ano = Number(Utilities.formatDate(hoje, RELATORIO_FUSO, "yyyy")), mes = Number(Utilities.formatDate(hoje, RELATORIO_FUSO, "M"));
  var fimAno = mes === 1 ? ano - 1 : ano, fimMes = mes === 1 ? 12 : mes - 1;  // mês anterior
  var a = fimMes >= RELATORIO_MES_INICIO ? fimAno : fimAno - 1, m = RELATORIO_MES_INICIO, meses = [];
  while (a < fimAno || (a === fimAno && m <= fimMes)) {
    meses.push(a + "-" + doisDigitos(m));
    if (++m > 12) { m = 1; a++; }
  }
  var ultimo = new Date(Date.UTC(fimAno, fimMes, 0)).getUTCDate();
  return { de: meses[0] + "-01", ate: meses[meses.length - 1] + "-" + doisDigitos(ultimo), meses: meses };
}

/** Reservas confirmadas no site (guardadas na Hostinger), por ordem de data. */
function reservasDoSite(p) {
  if (RELATORIO_CHAVE_SITE.indexOf("COLE-AQUI") === 0) throw new Error("falta colar a chave na linha RELATORIO_CHAVE_SITE");
  var resp = UrlFetchApp.fetch(RELATORIO_SITE, {
    method: "post", contentType: "application/json", muteHttpExceptions: true,
    payload: JSON.stringify({ chave: RELATORIO_CHAVE_SITE, de: p.de, ate: p.ate }),
  });
  var estado = resp.getResponseCode(), j = null;
  try { j = JSON.parse(resp.getContentText()); } catch (err) {}
  if (estado !== 200 || !j || !j.ok) throw new Error(j && j.error ? j.error : "o site respondeu " + estado);
  return j.reservas.map(function (r) {
    var dow = new Date(r.data + "T00:00:00Z").getUTCDay();
    var min = function (h) { return Number(h.slice(0, 2)) * 60 + Number(h.slice(3)); };
    return { data: r.data, dia: RELATORIO_DIAS[dow], inicio: r.inicio, fim: r.fim,
      horas: Math.round((min(r.fim) - min(r.inicio)) / 60 * 100) / 100, preco: precoRelatorio(dow),
      cliente: r.nome, email: r.email, origem: r.tipo === "pedido" ? "Pedido no site" : "Marcada pela Aprendiz" };
  }).sort(function (x, y) { return (x.data + x.inicio) < (y.data + y.inicio) ? -1 : 1; });
}

function preencherRelatorio(ss, periodo, meses, linhas) {
  ss.setSpreadsheetLocale("en_US");  // as fórmulas abaixo usam vírgulas, seja qual for a língua da conta
  var sh = ss.getSheets()[0].setName("Alugueres");
  var cab = ["Mês", "Data", "Dia", "Início", "Fim", "Horas", "Horas cobradas", "Preço/hora (Kz)", "Valor (Kz)", "Cliente", "E-mail", "Origem"];
  sh.getRange(1, 1).setValue("Aluguer da sala de formação – " + periodo).setFontWeight("bold").setFontSize(13);
  cabecalhoRelatorio(sh.getRange(3, 1, 1, cab.length), cab);
  var n = linhas.length, tot = 4 + n, ult = tot - 1;
  if (n) {
    // O formato de texto tem de vir antes dos valores; senão o Google converte "2026-02" numa data.
    sh.getRange(4, 1, n, 5).setNumberFormat("@");
    sh.getRange(4, 10, n, 3).setNumberFormat("@");
    sh.getRange(4, 1, n, cab.length).setValues(linhas.map(function (l, i) {
      var r = i + 4;
      return [l.data.slice(0, 7), dataPt(l.data), l.dia, l.inicio, l.fim, l.horas, "=ROUNDUP(F" + r + ",0)", l.preco,
        "=G" + r + "*H" + r, textoSeguro(l.cliente), textoSeguro(l.email), l.origem];
    }));
  }
  var soma = function (c) { return n ? "=SUM(" + c + "4:" + c + ult + ")" : 0; };
  sh.getRange(tot, 1, 1, 9).setValues([["TOTAL", "", "", "", "", soma("F"), soma("G"), "", soma("I")]]).setFontWeight("bold");
  sh.getRange(4, 8, n + 1, 2).setNumberFormat("#,##0");
  sh.setFrozenRows(3);
  sh.autoResizeColumns(2, cab.length - 1);

  var rs = ss.insertSheet("Resumo mensal"), t = meses.length + 2;
  cabecalhoRelatorio(rs.getRange(1, 1, 1, 5), ["Mês", "Alugueres", "Horas", "Horas cobradas", "Valor (Kz)"]);
  rs.getRange(2, 1, meses.length, 1).setNumberFormat("@");
  rs.getRange(2, 1, meses.length, 5).setValues(meses.map(function (mm, i) {
    if (!n) return [mm, 0, 0, 0, 0];
    var igual = "(Alugueres!$A$4:$A$" + ult + "=A" + (i + 2) + ")";
    var somaMes = function (c) { return "=SUMPRODUCT(" + igual + "*Alugueres!$" + c + "$4:$" + c + "$" + ult + ")"; };
    return [mm, "=SUMPRODUCT(" + igual + "*1)", somaMes("F"), somaMes("G"), somaMes("I")];
  }));
  rs.getRange(t, 1, 1, 5).setValues([["TOTAL"].concat(["B", "C", "D", "E"].map(function (c) {
    return "=SUM(" + c + "2:" + c + (t - 1) + ")";
  }))]).setFontWeight("bold");
  rs.getRange(2, 5, meses.length + 1, 1).setNumberFormat("#,##0");
  rs.autoResizeColumns(1, 5);
}

function cabecalhoRelatorio(intervalo, titulos) {
  intervalo.setValues([titulos]).setFontWeight("bold").setBackground("#0D3A01").setFontColor("#FFFFFF");
}

function precoRelatorio(dow) {
  return dow === 0 ? RELATORIO_PRECO_HORA.domingo : dow === 6 ? RELATORIO_PRECO_HORA.sabado : RELATORIO_PRECO_HORA.util;
}

/** Um nome começado por = ou + seria lido como fórmula; o apóstrofo obriga o Google a tratá-lo como texto. */
function textoSeguro(t) { return /^[=+\-@']/.test(t) ? "'" + t : t; }
function dataPt(iso) { return iso.split("-").reverse().join("/"); }
function doisDigitos(n) { return (n < 10 ? "0" : "") + n; }
