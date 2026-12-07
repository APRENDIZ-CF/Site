<?php
/**
 * Pedido de reserva da sala de formação (versão PHP de reserva.js).
 * GET  /api/reserva → dados bancários da conta da sala.
 * POST /api/reserva → e-mail à Aprendiz (anexos + botões Confirmar/Anular) e cópia ao cliente.
 */
define('APRENDIZ_API', true);
require __DIR__ . '/_lib.php';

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

// Botões Confirmar / Anular: ligações assinadas (HMAC com DRIVE_UPLOAD_TOKEN) para o Apps Script
$botoes = null;
$url = cfg('DRIVE_UPLOAD_URL'); $token = cfg('DRIVE_UPLOAD_TOKEN');
if ($url !== '' && $token !== '') {
  $p = ['id' => bin2hex(random_bytes(5)), 'data' => $dataIso, 'inicio' => $inicio, 'fim' => $fim, 'nome' => mb_substr($nome, 0, 80), 'email' => $email];
  $link = function (string $acao) use ($p, $url, $token): string {
    $sig = hash_hmac('sha256', implode('|', [$acao, $p['id'], $p['data'], $p['inicio'], $p['fim'], $p['nome'], $p['email']]), $token);
    return $url . '?' . http_build_query(['acao' => $acao] + $p + ['sig' => $sig]);
  };
  $botoes = ['confirmar' => $link('confirmar'), 'anular' => $link('anular')];
}
$htmlBotoes = $botoes
  ? '<p style="font-family:Arial,sans-serif;font-size:15px;margin:24px 0 8px"><b>Depois de verificar a disponibilidade e o pagamento:</b></p>'
    . '<p><a href="' . esc($botoes['confirmar']) . '" style="display:inline-block;background:#0D3A01;color:#fff;padding:12px 22px;text-decoration:none;font-family:Arial,sans-serif;font-weight:bold;border-radius:4px">✅ Confirmar reserva</a>&nbsp;&nbsp;'
    . '<a href="' . esc($botoes['anular']) . '" style="display:inline-block;background:#B3261E;color:#fff;padding:12px 22px;text-decoration:none;font-family:Arial,sans-serif;font-weight:bold;border-radius:4px">❌ Anular reserva</a></p>'
    . '<p style="font-family:Arial,sans-serif;font-size:13px;color:#6B6B6B">Confirmar marca o horário como ocupado no calendário do site e avisa o cliente por e-mail. Anular liberta o horário (use-o se a reserva já tinha sido confirmada).</p>'
  : '<p style="font-family:Arial,sans-serif;font-size:13px;color:#6B6B6B">(Os botões Confirmar/Anular aparecem quando o script da Google estiver configurado.)</p>';
$textoBotoes = $botoes ? "\n\nConfirmar reserva: {$botoes['confirmar']}\nAnular reserva: {$botoes['anular']}" : '';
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
