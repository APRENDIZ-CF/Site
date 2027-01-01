/**
 * Testes do relatório mensal da sala, com dados simulados (não usa a conta Google).
 * Correr: node --test apps-script/RelatorioMensalSala.test.js
 * Com XLSX_JSON=ficheiro.json guarda as células geradas, para as abrir numa folha de cálculo.
 */
const test = require("node:test"), assert = require("node:assert/strict"), fs = require("fs"), path = require("path"), vm = require("vm");
const CODIGO = fs.readFileSync(path.join(__dirname, "RelatorioMensalSala.gs"), "utf8");

function partes(d, tz) {
  const o = {};
  new Intl.DateTimeFormat("en-GB", { timeZone: tz, year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", weekday: "short", hourCycle: "h23" })
    .formatToParts(d).forEach((p) => { o[p.type] = p.value; });
  return o;
}
const SEMANA = { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 };
const luanda = (s) => new Date(s.replace(" ", "T") + ":00+01:00");
const evento = (ini, fim, titulo, desc = "") => ({
  isAllDayEvent: () => false, getStartTime: () => luanda(ini), getEndTime: () => luanda(fim), getTitle: () => titulo, getDescription: () => desc,
});

function ambiente({ agora, eventos = [], semCalendario = false, fusoProjeto = "Africa/Luanda", falhaExport = false, site = [], siteEstado = 200, chave = "chave-de-teste" }) {
  const r = { folhas: [], emails: [], lixo: [], pedidos: [], gatilhos: [{ getHandlerFunction: () => "outra" }] };
  class Data extends Date { constructor(...a) { a.length ? super(...a) : super(agora.getTime()); } }
  function folha(nome) {
    const f = { nome, cel: {}, fmt: {} };
    f.getRange = (l, c, nl = 1, nc = 1) => {
      const g = {};
      const cada = (fn) => { for (let i = 0; i < nl; i++) for (let j = 0; j < nc; j++) fn(l + i, c + j, i, j); return g; };
      ["setFontWeight", "setFontSize", "setBackground", "setFontColor"].forEach((m) => { g[m] = () => g; });
      g.setNumberFormat = (x) => cada((a, b) => { f.fmt[a + "," + b] = x; });
      g.setValues = (v) => {
        assert.equal(v.length, nl); v.forEach((x) => assert.equal(x.length, nc));
        return cada((a, b, i, j) => {
          let x = v[i][j];
          // Como no Google Sheets: sem formato de texto, "2026-02" e "01/02/2026" viram datas.
          if (typeof x === "string" && x[0] === "'") x = { texto: x.slice(1) };
          else if (typeof x === "string" && f.fmt[a + "," + b] !== "@" && /^\d{4}-\d{2}$|^\d{2}\/\d{2}\/\d{4}$|^\d{2}:\d{2}$/.test(x)) x = { convertido: x };
          f.cel[a + "," + b] = x;
        });
      };
      g.setValue = (x) => g.setValues([[x]]);
      return g;
    };
    f.setName = (n) => { f.nome = n; return f; };
    f.setFrozenRows = f.autoResizeColumns = () => f;
    r.folhas.push(f);
    return f;
  }
  const ctx = vm.createContext({
    Date: Data,
    Session: { getScriptTimeZone: () => fusoProjeto },
    Utilities: {
      formatDate: (d, tz, f) => {
        const p = partes(d, tz);
        return f.replace(/yyyy|MM|M|dd|HH|mm|u/g, (k) => ({ yyyy: p.year, MM: p.month, M: String(+p.month), dd: p.day, HH: p.hour, mm: p.minute, u: SEMANA[p.weekday] })[k]);
      },
      parseDate: (s) => luanda(s),
    },
    CalendarApp: { getCalendarsByName: () => semCalendario ? [] : [{
      getEvents: (de, ate) => eventos.filter((e) => e.isAllDayEvent() || (e.getEndTime() > de && e.getStartTime() < ate)),
    }] },
    SpreadsheetApp: { flush() {}, create: () => { const s1 = folha("Sheet1"); return { getId: () => "ID", getSheets: () => [s1], insertSheet: folha, setSpreadsheetLocale: (l) => { r.locale = l; } }; } },
    UrlFetchApp: { fetch: (u, o) => {
      r.pedidos.push([u, o]);
      if (u.startsWith("https://aprendiz2021.com/")) {
        const b = JSON.parse(o.payload), ok = siteEstado === 200;
        return { getResponseCode: () => siteEstado, getContentText: () => ok ? JSON.stringify({ ok, reservas: site.filter((x) => x.data >= b.de && x.data <= b.ate) }) : "<html>erro</html>" };
      } if (falhaExport) throw new Error("HTTP 500"); return { getBlob: () => ({ setName: (n) => ({ nome: n }) }) }; } },
    DriveApp: { getFileById: (id) => ({ setTrashed: (v) => r.lixo.push([id, v]) }) },
    MailApp: { sendEmail: (m) => r.emails.push(m) },
    ScriptApp: {
      getOAuthToken: () => "simulado", getProjectTriggers: () => r.gatilhos.slice(),
      deleteTrigger: (t) => r.gatilhos.splice(r.gatilhos.indexOf(t), 1),
      newTrigger: (fn) => {
        const t = { getHandlerFunction: () => fn }, b = {};
        ["timeBased", "onMonthDay", "atHour", "nearMinute", "inTimezone"].forEach((m) => { b[m] = (v) => { t[m] = v; return b; }; });
        b.create = () => { r.gatilhos.push(t); return t; };
        return b;
      },
    },
  });
  vm.runInContext(CODIGO, ctx);
  if (chave) ctx.RELATORIO_CHAVE_SITE = chave;
  r.ctx = ctx;
  return r;
}
const periodo = (agora) => { const a = ambiente({ agora: luanda(agora) }); return JSON.parse(JSON.stringify(a.ctx.periodoRelatorio(luanda(agora)))); };

test("período: 1 de janeiro cobre 1 de fevereiro a 31 de dezembro do ano anterior", () => {
  const p = periodo("2027-01-01 09:00");
  assert.deepEqual([p.de, p.ate, p.meses.length, p.meses[0], p.meses[10]], ["2026-02-01", "2026-12-31", 11, "2026-02", "2026-12"]);
});
test("período: 1 de fevereiro cobre o ciclo completo até 31 de janeiro", () => {
  const p = periodo("2027-02-01 09:00");
  assert.deepEqual([p.de, p.ate, p.meses.length, new Set(p.meses).size], ["2026-02-01", "2027-01-31", 12, 12]);
});
test("período: março, ano bissexto, e os outros meses", () => {
  assert.deepEqual(periodo("2027-03-01 09:00"), { de: "2027-02-01", ate: "2027-02-28", meses: ["2027-02"] });
  assert.equal(periodo("2028-03-01 09:00").ate, "2028-02-29");
  for (let m = 3; m <= 12; m++) {
    const p = periodo(`2026-${String(m).padStart(2, "0")}-01 09:00`);
    assert.equal(p.de, "2026-02-01"); assert.equal(p.meses.length, m - 2);
  }
});
test("período: usa a data de Luanda (00:30 de dia 1 ainda é dia 31 em UTC)", () => {
  assert.equal(periodo("2027-01-01 00:30").ate, "2026-12-31");
});

const diaInteiro = { isAllDayEvent: () => true, getTitle: () => "Manutenção", getDescription: () => "" };
const EVENTOS = [
  evento("2026-12-31 18:00", "2026-12-31 20:00", "Último dia"),                         // quinta, 2 h → 10.000
  evento("2026-01-31 22:00", "2026-02-01 02:00", "Começa antes do período"),            // fora
  evento("2026-02-01 08:00", "2026-02-01 10:00", "Reservado – Ana", "Reserva site: 1\nCliente: Ana\nE-mail: ana@exemplo.ao\nConfirmado em x"), // domingo → 14.000
  evento("2026-03-07 09:00", "2026-03-07 10:30", "Reservado - Rui", "Reserva site: 2<br>Cliente: <b>Rui</b><br>E-mail: rui@exemplo.ao"),     // sábado, 1,5 h → 2 × 6.000
  evento("2026-03-09 08:00", "2026-03-09 12:00", "=1+1"),                               // segunda, 4 h → 20.000
  evento("2027-01-01 00:00", "2027-01-01 02:00", "Depois do período"),                  // fora
];

test("relatório de 1 de janeiro: linhas, horas, totais e e-mail", () => {
  const di = { ...diaInteiro, getAllDayStartDate: () => new Date(Date.UTC(2026, 3, 15, 4)) }; // meia-noite em Nova Iorque
  const r = ambiente({ agora: luanda("2027-01-01 09:00"), eventos: [...EVENTOS, di], fusoProjeto: "America/New_York" });
  r.ctx.relatorioMensalSala();
  const [a, s] = r.folhas, linha = (f, l, n) => Array.from({ length: n }, (_, i) => f.cel[`${l},${i + 1}`]);
  assert.deepEqual(linha(a, 4, 12), ["2026-02", "01/02/2026", "Domingo", "08:00", "10:00", 2, "=ROUNDUP(F4,0)", 7000, "=G4*H4", "Ana", "ana@exemplo.ao", "Site"]);
  assert.deepEqual(linha(a, 5, 12), ["2026-03", "07/03/2026", "Sábado", "09:00", "10:30", 1.5, "=ROUNDUP(F5,0)", 6000, "=G5*H5", "Rui", "rui@exemplo.ao", "Site"]);
  assert.deepEqual(a.cel["6,10"], { texto: "=1+1" });
  assert.deepEqual(linha(a, 7, 6), ["2026-04", "15/04/2026", "Quarta", "Dia inteiro", "", 0]);
  assert.equal(a.cel["8,2"], "31/12/2026");
  assert.deepEqual(linha(a, 9, 9), ["TOTAL", "", "", "", "", "=SUM(F4:F8)", "=SUM(G4:G8)", "", "=SUM(I4:I8)"]);
  assert.equal(s.cel["12,1"], "2026-12"); assert.equal(s.cel["13,1"], "TOTAL");
  const m = r.emails[0];
  assert.equal(m.to, "geral@aprendiz2021.com");
  assert.match(m.subject, /01\/02\/2026 a 31\/12\/2026/);
  assert.match(m.body, /Alugueres: 5\nHoras: 9,5\nValor estimado: 56\.000 Kz/);
  assert.equal(m.attachments[0].nome, "Relatório aluguer sala – 2026-02-01 a 2026-12-31.xlsx");
  assert.deepEqual(r.lixo, [["ID", true]]);
  if (process.env.XLSX_JSON) fs.writeFileSync(process.env.XLSX_JSON, JSON.stringify(r.folhas.map((f) => ({ nome: f.nome, cel: f.cel, fmt: f.fmt }))));
});

test("sem alugueres: envia o relatório a zeros", () => {
  const r = ambiente({ agora: luanda("2027-02-01 09:00") });
  r.ctx.relatorioMensalSala();
  assert.equal(r.folhas[0].cel["4,1"], "TOTAL"); assert.equal(r.folhas[0].cel["4,9"], 0);
  assert.match(r.emails[0].body, /Alugueres: 0\nHoras: 0\nValor estimado: 0 Kz/);
});
const reserva = (id, data, inicio, fim, nome, tipo = "pedido") => ({ id, tipo, data, inicio, fim, nome, email: tipo === "pedido" ? "c@exemplo.ao" : "" });
test("site + calendário: a mesma reserva só conta uma vez", () => {
  const r = ambiente({ agora: luanda("2027-01-01 09:00"), site: [
    reserva("a1", "2026-12-19", "08:00", "11:00", "Rita"),                 // sábado, só no site → 18.000
    reserva("a2", "2026-12-20", "09:00", "10:00", "Telefone", "bloqueio"), // domingo, igual no calendário → 7.000
    reserva("a3", "2026-12-21", "09:00", "11:00", "Nuno"),                 // segunda, mudada de hora no calendário → 10.000
  ], eventos: [
    evento("2026-12-20 09:00", "2026-12-20 10:00", "Reservado"),
    evento("2026-12-21 14:00", "2026-12-21 16:00", "Reservado – Nuno", "Reserva site: a3\nCliente: Nuno"),
    evento("2026-12-22 08:00", "2026-12-22 09:00", "Só no calendário"),    // terça → 5.000
  ] });
  r.ctx.relatorioMensalSala();
  const a = r.folhas[0];
  assert.deepEqual([4, 5, 6, 7].map((l) => a.cel[l + ",12"]), ["Site", "Site (marcada pela Aprendiz)", "Site", "Calendário"]);
  assert.equal(a.cel["8,1"], "TOTAL");
  assert.match(r.emails[0].body, /^Segue[^]*Alugueres: 4\nHoras: 7\nValor estimado: 40\.000 Kz/);
});
test("horários que só se cruzam: contam os dois, com aviso", () => {
  const r = ambiente({ agora: luanda("2027-01-01 09:00"), site: [reserva("a1", "2026-12-21", "09:00", "11:00", "Nuno")],
    eventos: [evento("2026-12-21 10:00", "2026-12-21 12:00", "Outro")] });
  r.ctx.relatorioMensalSala();
  assert.match(r.emails[0].body, /^ATENÇÃO: em 21\/12\/2026 há dois alugueres[^]*Alugueres: 2/);
});
test("site em baixo ou chave por colar: segue o calendário, marcado como INCOMPLETO", () => {
  for (const x of [{ siteEstado: 500 }, { chave: "" }]) {
    const r = ambiente({ agora: luanda("2027-01-01 09:00"), eventos: EVENTOS, ...x });
    r.ctx.relatorioMensalSala();
    assert.match(r.emails[0].subject, /^INCOMPLETO – /); assert.match(r.emails[0].body, /^ATENÇÃO: faltam as reservas confirmadas no site/);
    assert.throws(() => r.ctx.instalarRelatorioMensal()); assert.equal(r.gatilhos.length, 1);
  }
});
test("sem o calendário: usa o site e avisa; sem nenhum dos dois, erro e nada enviado", () => {
  const r = ambiente({ agora: luanda("2027-01-01 09:00"), semCalendario: true, site: [reserva("a1", "2026-12-21", "09:00", "11:00", "Nuno")] });
  r.ctx.relatorioMensalSala();
  assert.match(r.emails[0].body, /^ATENÇÃO: esta conta Google não tem o calendário[^]*Alugueres: 1/);
  const s = ambiente({ agora: luanda("2027-01-01 09:00"), semCalendario: true, siteEstado: 500 });
  assert.throws(() => s.ctx.relatorioMensalSala(), /nem o site nem o calendário/); assert.equal(s.emails.length, 0);
});
test("falha a exportar: a folha temporária vai na mesma para o lixo e nada é enviado", () => {
  const r = ambiente({ agora: luanda("2027-02-01 09:00"), falhaExport: true });
  assert.throws(() => r.ctx.relatorioMensalSala(), /HTTP 500/);
  assert.equal(r.lixo.length, 1); assert.equal(r.emails.length, 0);
});
test("instalar duas vezes deixa um só agendamento: dia 1, 9h00, Luanda", () => {
  const r = ambiente({ agora: luanda("2027-01-02 09:00") });
  r.ctx.instalarRelatorioMensal(); r.ctx.instalarRelatorioMensal();
  const t = r.gatilhos.filter((x) => x.getHandlerFunction() === "relatorioMensalSala");
  assert.equal(t.length, 1); assert.equal(r.gatilhos.length, 2);
  assert.deepEqual([t[0].onMonthDay, t[0].atHour, t[0].nearMinute, t[0].inTimezone], [1, 9, 0, "Africa/Luanda"]);
});
