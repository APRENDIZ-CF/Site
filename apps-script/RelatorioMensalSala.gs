/**
 * Aprendiz – relatório mensal do aluguer da sala (Excel por e-mail)
 *
 * No dia 1 de cada mês, por volta das 9h00 de Luanda, envia um Excel com os alugueres da sala,
 * de 1 de fevereiro até ao último dia do mês anterior. Junta duas fontes, sem contar duas vezes:
 *   - as reservas confirmadas na Área reservada do site;
 *   - os eventos do Google Calendar "Sala de Formação" desta conta (se o calendário existir).
 *
 *   Execução de 1 de janeiro de 2027   → 01/02/2026 a 31/12/2026
 *   Execução de 1 de fevereiro de 2027 → 01/02/2026 a 31/01/2027 (ciclo completo)
 *   Execução de 1 de março de 2027     → 01/02/2027 a 28/02/2027 (começa um ciclo novo)
 *
 * COMO ATIVAR (depois de o site estar atualizado, com a conta Google da Aprendiz que tem o calendário):
 *  1. Em aprendiz2021.com/painel, no fim da página, abra "Chave do relatório mensal" e copie a chave.
 *  2. Abra https://script.google.com e clique em "Novo projeto". Apague o que lá estiver e cole TODO este código.
 *  3. Na linha RELATORIO_CHAVE_SITE, troque o texto entre aspas pela chave copiada, e guarde.
 *     (A chave fica só na sua conta Google; nunca a ponha no GitHub.)
 *  4. Na lista de funções, em cima, escolha "instalarRelatorioMensal", clique em "Executar" e autorize.
 *  5. Para receber já um relatório de teste, escolha "relatorioMensalSala" e clique em "Executar".
 */
var RELATORIO_CHAVE_SITE = "COLE-AQUI-A-CHAVE-DO-PAINEL";
var RELATORIO_SITE = "https://aprendiz2021.com/api/relatorio";
var RELATORIO_CALENDARIO = "Sala de Formação";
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
  var dados = juntarRelatorio(p), linhas = dados.linhas;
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
    subject: (dados.incompleto ? "INCOMPLETO – " : "") + "Relatório do aluguer da sala de formação – " + periodo,
    body: dados.avisos.map(function (a) { return "ATENÇÃO: " + a + "\n\n"; }).join("") + "Segue em anexo o relatório do aluguer da sala de formação (" + periodo + ").\n\n" +
      "Alugueres: " + linhas.length + "\nHoras: " + String(Math.round(horas * 100) / 100).replace(".", ",") +
      "\nValor estimado: " + String(valor).replace(/\B(?=(\d{3})+(?!\d))/g, ".") + " Kz\n\n" +
      "Fontes: reservas confirmadas no site e Google Calendar \"" + RELATORIO_CALENDARIO + "\". O valor usa os preços por hora do site e, como no site, " +
      "cada hora iniciada conta como hora completa. Os eventos de dia inteiro aparecem na lista com 0 horas.",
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

/** Junta site e calendário. Se uma das fontes falhar, o relatório segue com um aviso bem visível. */
function juntarRelatorio(p) {
  var avisos = [], incompleto = false, site = [], cal = null;
  try { site = reservasDoSite(p); } catch (err) {
    incompleto = true;
    avisos.push("faltam as reservas confirmadas no site, que não foi possível ler (" + err.message + ").");
  }
  cal = linhasCalendario(p);
  if (!cal) {
    if (incompleto) throw new Error("Não foi possível ler nem o site nem o calendário \"" + RELATORIO_CALENDARIO + "\".");
    avisos.push("esta conta Google não tem o calendário \"" + RELATORIO_CALENDARIO + "\"; o relatório só tem as reservas do site.");
    cal = [];
  }
  // A mesma reserva pode estar nos dois lados: fica a do site.
  var linhas = site.concat(cal.filter(function (c) {
    return !site.some(function (s) {
      return (c.id && c.id === s.id) || (c.data === s.data && c.inicio === s.inicio && c.fim === s.fim);
    });
  })).sort(function (x, y) { return (x.data + x.inicio) < (y.data + y.inicio) ? -1 : 1; });
  // Horários que se cruzam sem serem iguais: não se adivinha qual vale, avisa-se.
  linhas.forEach(function (x, i) {
    linhas.slice(i + 1).forEach(function (y) {
      if (x.horas && y.horas && x.data === y.data && y.inicio < x.fim) {
        avisos.push("em " + dataPt(x.data) + " há dois alugueres no mesmo horário (" + x.inicio + "–" + x.fim + " " + x.cliente + " e " +
          y.inicio + "–" + y.fim + " " + y.cliente + "). Foram contados os dois; confirme se é a mesma reserva.");
      }
    });
  });
  return { linhas: linhas, avisos: avisos, incompleto: incompleto };
}

/** Reservas confirmadas no site (guardadas na Hostinger). */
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
    return { id: r.id, data: r.data, dia: RELATORIO_DIAS[dow], inicio: r.inicio, fim: r.fim,
      horas: Math.round((min(r.fim) - min(r.inicio)) / 60 * 100) / 100, preco: precoRelatorio(dow),
      cliente: r.nome, email: r.email, origem: r.tipo === "pedido" ? "Site" : "Site (marcada pela Aprendiz)" };
  });
}

/** Eventos do calendário que começam dentro do período; null se a conta não tiver o calendário. */
function linhasCalendario(p) {
  var cals = CalendarApp.getCalendarsByName(RELATORIO_CALENDARIO), DIA = 86400000;
  if (!cals.length) return null;
  var de = Utilities.parseDate(p.de + " 00:00", RELATORIO_FUSO, "yyyy-MM-dd HH:mm");
  var ate = Utilities.parseDate(p.ate + " 00:00", RELATORIO_FUSO, "yyyy-MM-dd HH:mm");
  // Procura com folga e filtra pela data de início: o Google também devolve eventos que só tocam no período.
  return cals[0].getEvents(new Date(de.getTime() - DIA), new Date(ate.getTime() + 2 * DIA))
    .map(linhaRelatorio)
    .filter(function (l) { return l.data >= p.de && l.data <= p.ate; });
}

function linhaRelatorio(ev) {
  var diaInteiro = ev.isAllDayEvent();
  var ini = diaInteiro ? ev.getAllDayStartDate() : ev.getStartTime(), fim = diaInteiro ? null : ev.getEndTime();
  // O Google dá as datas de dia inteiro à meia-noite do fuso do projeto, não do de Luanda.
  var fuso = diaInteiro ? Session.getScriptTimeZone() : RELATORIO_FUSO;
  // Um evento editado à mão no Google Calendar pode ficar com a descrição em HTML.
  var desc = (ev.getDescription() || "").replace(/<br\s*\/?>/gi, "\n").replace(/<[^>]*>/g, "");
  var dow = Number(Utilities.formatDate(ini, fuso, "u")) % 7;  // 0 = domingo
  return {
    id: ((desc.match(/Reserva site: (\S+)/) || [])[1] || ""),
    data: Utilities.formatDate(ini, fuso, "yyyy-MM-dd"),
    dia: RELATORIO_DIAS[dow],
    inicio: diaInteiro ? "Dia inteiro" : Utilities.formatDate(ini, fuso, "HH:mm"),
    fim: diaInteiro ? "" : Utilities.formatDate(fim, fuso, "HH:mm"),
    horas: diaInteiro ? 0 : Math.round((fim - ini) / 36e5 * 100) / 100,
    preco: precoRelatorio(dow),
    cliente: ((desc.match(/Cliente: (.*)/) || [])[1] || ev.getTitle().replace(/^Reservado\s*[–-]\s*/, "")).trim(),
    email: ((desc.match(/E-mail: (.*)/) || [])[1] || "").trim(),
    origem: desc.indexOf("Reserva site:") !== -1 ? "Site" : "Calendário",
  };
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
