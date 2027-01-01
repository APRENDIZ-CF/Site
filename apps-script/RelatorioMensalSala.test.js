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
function ambiente({ agora, falhaExport = false, site = [], siteEstado = 200, chave = "chave-de-teste" }) {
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
    Utilities: {
      formatDate: (d, tz, f) => {
        const p = partes(d, tz);
        return f.replace(/yyyy|MM|M|dd|HH|mm|u/g, (k) => ({ yyyy: p.year, MM: p.month, M: String(+p.month), dd: p.day, HH: p.hour, mm: p.minute, u: SEMANA[p.weekday] })[k]);
      },
    },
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

const reserva = (data, inicio, fim, nome, tipo = "pedido") => ({ id: data, tipo, data, inicio, fim, nome, email: tipo === "pedido" ? "c@exemplo.ao" : "" });
const SITE = [  // fora de ordem, como podem vir do site
  reserva("2026-12-31", "18:00", "20:00", "Último dia"),             // quinta, 2 h → 10.000
  reserva("2026-01-31", "08:00", "10:00", "Antes do período"),       // fora
  reserva("2026-02-01", "08:00", "10:00", "Ana"),                    // domingo, 2 h → 14.000
  reserva("2026-03-09", "08:00", "12:00", "=1+1", "bloqueio"),       // segunda, 4 h → 20.000
  reserva("2026-03-07", "09:00", "10:30", "Rui"),                    // sábado, 1,5 h → 2 × 6.000
  reserva("2027-01-01", "08:00", "10:00", "Depois do período"),      // fora
];
test("relatório de 1 de janeiro: linhas, horas, totais e e-mail", () => {
  const r = ambiente({ agora: luanda("2027-01-01 09:00"), site: SITE });
  r.ctx.relatorioMensalSala();
  const [a, s] = r.folhas, linha = (f, l, n) => Array.from({ length: n }, (_, i) => f.cel[`${l},${i + 1}`]);
  const pedido = JSON.parse(r.pedidos[0][1].payload);
  assert.deepEqual(pedido, { chave: "chave-de-teste", de: "2026-02-01", ate: "2026-12-31" });
  assert.deepEqual(linha(a, 4, 12), ["2026-02", "01/02/2026", "Domingo", "08:00", "10:00", 2, "=ROUNDUP(F4,0)", 7000, "=G4*H4", "Ana", "c@exemplo.ao", "Pedido no site"]);
  assert.deepEqual(linha(a, 5, 9), ["2026-03", "07/03/2026", "Sábado", "09:00", "10:30", 1.5, "=ROUNDUP(F5,0)", 6000, "=G5*H5"]);
  assert.deepEqual(linha(a, 6, 12).slice(7), [5000, "=G6*H6", { texto: "=1+1" }, "", "Marcada pela Aprendiz"]);
  assert.equal(a.cel["7,2"], "31/12/2026");
  assert.deepEqual(linha(a, 8, 9), ["TOTAL", "", "", "", "", "=SUM(F4:F7)", "=SUM(G4:G7)", "", "=SUM(I4:I7)"]);
  assert.equal(s.cel["12,1"], "2026-12"); assert.equal(s.cel["13,1"], "TOTAL");
  const m = r.emails[0];
  assert.equal(r.emails.length, 1); assert.equal(m.to, "geral@aprendiz2021.com");
  assert.match(m.subject, /01\/02\/2026 a 31\/12\/2026/);
  assert.match(m.body, /Alugueres: 4\nHoras: 9,5\nValor estimado: 56\.000 Kz/);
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
test("site em baixo ou chave por colar: avisa por e-mail, sem Excel, e não agenda", () => {
  for (const x of [{ siteEstado: 500 }, { chave: "" }]) {
    const r = ambiente({ agora: luanda("2027-01-01 09:00"), site: SITE, ...x });
    assert.throws(() => r.ctx.relatorioMensalSala());
    assert.equal(r.emails.length, 1); assert.match(r.emails[0].subject, /não foi possível criar/); assert.equal(r.emails[0].attachments, undefined);
    assert.equal(r.folhas.length, 0);
    assert.throws(() => r.ctx.instalarRelatorioMensal()); assert.equal(r.gatilhos.length, 1);
  }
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
