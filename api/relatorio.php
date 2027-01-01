<?php
/**
 * POST /api/relatorio { chave, de, ate } → reservas confirmadas entre as duas datas (inclusive), para o
 * relatório mensal (apps-script/RelatorioMensalSala.gs). Só leitura.
 * A chave é própria do relatório (não abre o painel) e vê-se no fim da Área reservada.
 */
define('APRENDIZ_API', true);
require __DIR__ . '/_lib.php';
require __DIR__ . '/_reservas.php';

metodo(['POST']);
$b = corpo();
try {
  if (!hash_equals(chave_relatorio(), campo($b, 'chave', 100))) erro(403, 'Chave do relatório errada.');
  $de = campo($b, 'de', 10); $ate = campo($b, 'ate', 10);
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $de) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate)) erro(400, 'Datas inválidas.');
  $out = [];
  foreach (reservas() as $r) {
    if (($r['estado'] ?? '') !== 'confirmada' || ($r['data'] ?? '') < $de || $r['data'] > $ate) continue;
    $out[] = ['id' => $r['id'], 'tipo' => $r['tipo'] ?? '', 'data' => $r['data'], 'inicio' => $r['inicio'], 'fim' => $r['fim'],
      'nome' => $r['nome'] ?? '', 'email' => $r['email'] ?? ''];
  }
} catch (Throwable $e) {
  registar('Erro no relatório das reservas: ' . $e->getMessage());
  erro(500, 'Não foi possível ler as reservas.');
}
responder(200, ['ok' => true, 'reservas' => $out]);
