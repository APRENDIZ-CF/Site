<?php
/**
 * Pedido de reserva da sala de formação (versão PHP de reserva.js).
 * GET  /api/reserva → dados bancários da conta da sala.
 * POST /api/reserva → guarda o pedido (pendente), e-mail à Aprendiz (anexos + botões Confirmar/Anular) e cópia ao cliente.
 * Horários já confirmados são recusados (409).
 */
define('APRENDIZ_API', true);
require __DIR__ . '/_lib.php';
require __DIR__ . '/_reservas.php';

$SALA = pagamento()['SALA'];

if (metodo(['GET', 'POST']) === 'GET') {
  responder(200, ['ok' => true, 'iban' => $SALA['IBAN'], 'titular' => $SALA['TITULAR'], 'banco' => $SALA['BANCO']], 'public, max-age=300');
}

$CLAUSULAS = [
  'Acesso à sala apenas nas datas e horas marcadas',
  'Troca de datas/horas só com notificação de 24 horas de antecedência e se houver vaga',
  'Ressarcimento por cancelamento só com notificação de 24 horas de antecedência',
  'Reparação ou troca de bens danificados',
];

$b = corpo();
if (!empty($b['website'])) responder(200, ['ok' => true]); // anti-spam

$nome = campo($b, 'nome'); $empresa = campo($b, 'empresa'); $email = campo($b, 'email'); $telefone = campo($b, 'telefone', 40);
$data = campo($b, 'data', 80); $horario = campo($b, 'horario', 60); $valor = campo($b, 'valor', 40); $mensagem = campo($b, 'mensagem', 2000);
$dataIso = campo($b, 'data_iso', 10); $inicio = campo($b, 'inicio', 5); $fim = campo($b, 'fim', 5);
$hoje = hoje_luanda();

if ($nome === '' || !email_valido($email)) erro(400, 'Nome e e-mail válidos são obrigatórios.');
if ($telefone === '') erro(400, 'O telefone é obrigatório.');
if ($data === '' || $horario === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataIso) || !preg_match('/^\d{2}:\d{2}$/', $inicio) || !preg_match('/^\d{2}:\d{2}$/', $fim)) {
  erro(400, 'Escolha o dia e o horário no calendário.');
}
if ($inicio >= $fim || $inicio < '08:00' || $fim > '20:00' || $dataIso < $hoje) erro(400, 'Escolha um dia e um horário válidos no calendário.');
for ($i = 1; $i <= count($CLAUSULAS); $i++) {
  if (campo($b, "aceita_$i", 5) !== 'Sim') erro(400, 'É necessário concordar com todas as condições.');
}
$extComp = ficheiro_valido($b['comprovativo'] ?? null);
if (!$extComp) erro(400, 'Carregue o comprovativo de pagamento (PDF ou foto, até 3 MB).');
$ext = ficheiro_valido($b['documento_ficheiro'] ?? null);
if (!$ext) erro(400, 'Carregue o documento de identificação (PDF ou foto, até 3 MB).');
if (!mail_configurado()) {
  registar("Reserva recebida mas nenhum serviço de e-mail está configurado: $nome – $data");
  erro(503, 'Serviço de e-mail não configurado.');
}

$linhas = [['Data', $data], ['Horário', $horario], ['Valor estimado', $valor],
  ['Nome', $nome], ['Empresa', $empresa], ['E-mail', $email], ['Telefone', $telefone], ['Mensagem', $mensagem]];
foreach ($CLAUSULAS as $c) $linhas[] = [$c, 'Concorda'];
$linhas[] = ['Pagamento', 'Transferência para ' . $SALA['IBAN'] . ' (' . $SALA['BANCO'] . ' – ' . $SALA['TITULAR'] . ')'];
$linhas[] = ['Anexos', 'Comprovativo de pagamento e documento de identificação'];
$linhas[] = ['Data do pedido', data_pt($hoje)];
$linhas[] = ['Estado', 'A confirmar disponibilidade e pagamento pela Aprendiz'];
$linhas = array_values(array_filter($linhas, fn($r) => $r[1] !== ''));

$s = slug($nome);
$anexos = [
  ['filename' => "comprovativo-$s.$extComp", 'content' => $b['comprovativo']['data'], 'contentType' => $b['comprovativo']['type']],
  ['filename' => "documento-identificacao-$s.$ext", 'content' => $b['documento_ficheiro']['data'], 'contentType' => $b['documento_ficheiro']['type']],
];
$nota = 'A Aprendiz vai confirmar a disponibilidade da sala e enviar a confirmação da reserva por e-mail.';

// Guarda o pedido como pendente; recusa se o horário já estiver confirmado para outra pessoa
$id = novo_id();
try {
  $ocupada = reservas(function (array &$lista) use ($id, $dataIso, $inicio, $fim, $nome, $empresa, $email, $telefone, $data, $horario, $valor, $mensagem) {
    if (conflito($lista, $dataIso, $inicio, $fim)) return true;
    $agora = gmdate('Y-m-d H:i', time() + 3600);
    $lista[] = ['id' => $id, 'estado' => 'pendente', 'tipo' => 'pedido', 'data' => $dataIso, 'inicio' => $inicio, 'fim' => $fim,
      'nome' => $nome, 'empresa' => $empresa, 'email' => $email, 'telefone' => $telefone, 'data_txt' => $data, 'horario' => $horario,
      'valor' => $valor, 'mensagem' => $mensagem, 'criado' => $agora, 'alterado' => $agora];
    return false;
  });
} catch (Throwable $e) {
  registar('Erro ao guardar a reserva: ' . $e->getMessage());
  erro(500, 'Não foi possível registar a reserva.');
}
if ($ocupada) erro(409, 'Este horário já foi reservado por outra pessoa. Escolha outro horário no calendário.');

$botoes = ['confirmar' => url_painel($id, 'confirmar'), 'anular' => url_painel($id, 'anular')];
$htmlBotoes = '<p style="font-family:Arial,sans-serif;font-size:15px;margin:24px 0 10px"><b>Depois de verificar a disponibilidade e o pagamento:</b></p>'
    . '<table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr>'
    . '<td style="padding:0 12px 10px 0"><a href="' . esc($botoes['confirmar']) . '" style="display:inline-block;background:#1B7A2E;color:#fff;padding:14px 26px;text-decoration:none;font-family:Arial,sans-serif;font-weight:bold;font-size:15px;border-radius:4px">&#10004; Confirmar</a></td>'
    . '<td style="padding:0 0 10px 0"><a href="' . esc($botoes['anular']) . '" style="display:inline-block;background:#C62828;color:#fff;padding:14px 26px;text-decoration:none;font-family:Arial,sans-serif;font-weight:bold;font-size:15px;border-radius:4px">&#10006; Anular</a></td>'
    . '</tr></table>'
    . '<p style="font-family:Arial,sans-serif;font-size:13px;color:#6B6B6B">Em ambos os casos o cliente recebe um e-mail a informar. Confirmar marca o horário como ocupado no calendário do site (ninguém mais o pode reservar). Anular liberta o horário.</p>'
    . '<p style="font-family:Arial,sans-serif;font-size:13px"><a href="' . esc(url_painel($id)) . '" style="color:#0D3A01">Ver todas as reservas</a></p>';
$textoBotoes = "\n\nConfirmar esta reserva: {$botoes['confirmar']}\nAnular esta reserva: {$botoes['anular']}";
$corpoTexto = texto_linhas($linhas);

try {
  enviar_mail([
    'to' => admin_to(), 'replyTo' => $email, 'subject' => "Reserva de sala – $data, $horario – $nome",
    'text' => $corpoTexto . $textoBotoes . "\n\n" . RODAPE_TEXTO,
    'html' => tabela('Pedido de reserva da sala de formação', $linhas) . $htmlBotoes . RODAPE_HTML,
    'attachments' => $anexos,
  ]);
} catch (Throwable $e) {
  registar('Erro ao enviar e-mail de reserva: ' . $e->getMessage());
  try { reservas(function (array &$l) use ($id) { $l = array_values(array_filter($l, fn($r) => $r['id'] !== $id)); }); } catch (Throwable) {}
  erro(502, 'Falha no envio.');
}
// Cópia para o cliente (sem anexos e sem botões); não bloqueia o pedido se falhar
try {
  enviar_mail([
    'to' => $email, 'replyTo' => admin_to(), 'subject' => "Recebemos o seu pedido de reserva – $data, $horario",
    'text' => $corpoTexto . "\n\n$nota\n\n" . RODAPE_TEXTO,
    'html' => tabela('Pedido de reserva da sala de formação', array_values(array_filter($linhas, fn($r) => $r[0] !== 'Anexos')))
      . '<p style="font-family:Arial,sans-serif;font-size:14px;color:#6B6B6B">' . esc($nota) . '</p>' . RODAPE_HTML,
  ]);
} catch (Throwable $e) {
  registar('Erro ao enviar cópia ao cliente: ' . $e->getMessage());
}
guardar_na_drive('Reservas de sala', "$hoje $nome – $data $horario", $anexos, $corpoTexto);
responder(200, ['ok' => true]);
