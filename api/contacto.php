<?php
/** POST /api/contacto – formulários de contacto, reserva por WhatsApp e agendar visita (versão PHP de contacto.js). */
define('APRENDIZ_API', true);
require __DIR__ . '/_lib.php';

metodo(['POST']);
$b = corpo();
if (!empty($b['website'])) responder(200, ['ok' => true]); // anti-spam: campo invisível

$nome = campo($b, 'nome');
$email = campo($b, 'email');
if ($nome === '' || !email_valido($email)) erro(400, 'Nome e e-mail válidos são obrigatórios.');

$LABELS = [
  'formulario' => 'Formulário', 'nome' => 'Nome', 'empresa' => 'Empresa', 'email' => 'E-mail', 'telefone' => 'Telefone',
  'assunto' => 'Assunto', 'formacao' => 'Formação', 'data' => 'Data', 'horario' => 'Horário', 'hora' => 'Hora',
  'participantes' => 'Nº de participantes', 'plano' => 'Plano', 'mensagem' => 'Mensagem', 'pagina' => 'Página',
];
$linhas = [];
foreach ($LABELS as $k => $rotulo) {
  $v = campo($b, $k, 5000);
  if ($v !== '') $linhas[] = [$rotulo, $v];
}
$tipo = campo($b, 'formulario') ?: 'Contacto';

if (!mail_configurado()) {
  registar("Formulário recebido mas nenhum serviço de e-mail está configurado: $tipo – $nome");
  erro(503, 'Serviço de e-mail não configurado.');
}
try {
  enviar_mail([
    'to' => admin_to(), 'replyTo' => $email, 'fromName' => 'Site Aprendiz',
    'subject' => "[Site Aprendiz] $tipo – $nome",
    'text' => texto_linhas($linhas), 'html' => tabela($tipo, $linhas),
  ]);
} catch (Throwable $e) {
  registar('Erro ao enviar e-mail: ' . $e->getMessage());
  erro(502, 'Falha no envio.');
}
responder(200, ['ok' => true]);
