/**
 * Dados de pagamento das formações e da sala (transferência bancária / IBAN).
 *
 * >>> EDITAR EM api/_pagamento.json <<<  (o mesmo ficheiro serve a Vercel e a Hostinger)
 *
 * - IBAN, TITULAR e BANCO: dados da conta que recebe os pagamentos.
 * - PRECOS: valor de cada formação para PARTICULARES, em Kwanzas (número inteiro, sem pontos).
 *   Também aceita texto (ex.: "17.000 Kz / hora") para preços por hora.
 *   Se uma formação não tiver preço (null), o aluno vê "valor a confirmar".
 * - PROMOCOES: até à data "ate" (inclusive, hora de Luanda) aplica-se "valor".
 * - SALA: conta do ALUGUER DA SALA DE FORMAÇÃO.
 */
const DADOS = require("./_pagamento.json");
const { IBAN, TITULAR, BANCO, PRECOS, PROMOCOES, SALA } = DADOS;

const hojeLuanda = () => new Date(Date.now() + 60 * 60 * 1000).toISOString().slice(0, 10); // UTC+1

/** Preço a cobrar hoje: o promocional se ainda estiver dentro do prazo, senão o normal. */
function precoAtual(formacao, hoje = hojeLuanda()) {
  const p = PROMOCOES[formacao];
  return p && hoje <= p.ate ? p.valor : PRECOS[formacao];
}

const formatKz = (n) => (typeof n === "string" ? n : typeof n === "number" ? String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ".") + " Kz" : null);

module.exports = { IBAN, TITULAR, BANCO, PRECOS, PROMOCOES, precoAtual, hojeLuanda, formatKz, SALA };
