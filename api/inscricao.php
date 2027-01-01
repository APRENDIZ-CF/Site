<?php
/**
 * Inscrição numa formação com pagamento por transferência (versão PHP de inscricao.js).
 * GET  /api/inscricao → preços e dados bancários.
 * POST /api/inscricao → valida, envia UM e-mail à Aprendiz com o formando em CC e os 2 anexos.
 */
define('APRENDIZ_API', true);
require __DIR__ . '/_lib.php';

$P = pagamento();
$hoje = hoje_luanda();

if (metodo(['GET', 'POST']) === 'GET') {
  $precos = [];
  $semCert = [];
  foreach (array_keys($P['PRECOS']) as $k) {
    $preco = preco_atual($k, $hoje);
    $precos[$k] = format_kz($preco);
    $semCert[$k] = format_kz(preco_sem_certificado($k, $preco));
  }
  $promocoes = [];
  foreach ($P['PROMOCOES'] ?? [] as $k => $p) {
    $promocoes[$k] = ['promo' => format_kz($p['valor']), 'normal' => format_kz($P['PRECOS'][$k] ?? null), 'ate' => $p['ateTexto'], 'ativa' => $hoje <= $p['ate']];
  }
  responder(200, ['ok' => true, 'precos' => $precos, 'precosSemCertificado' => $semCert, 'descontoSemCertificado' => format_kz(desconto_sem_certificado()), 'promocoes' => (object)$promocoes, 'iban' => $P['IBAN'], 'titular' => $P['TITULAR'], 'banco' => $P['BANCO']], 'public, max-age=300');
}

$b = corpo();
if (!empty($b['website'])) responder(200, ['ok' => true]); // anti-spam

$nome = campo($b, 'nome'); $email = campo($b, 'email'); $telefone = campo($b, 'telefone', 40);
$formacao = campo($b, 'formacao'); $modalidade = campo($b, 'modalidade', 40); $tema = campo($b, 'tema', 120);
$documento = campo($b, 'documento', 40); $dataFormacao = campo($b, 'data_formacao', 10); $horario = campo($b, 'horario', 60);
$aceitaCancel = campo($b, 'aceita_cancelamento', 5) === 'Sim'; $aceitaRegras = campo($b, 'aceita_regras', 5) === 'Sim';
$certificado = campo($b, 'certificado', 5) ?: 'Sim'; // páginas antigas em cache não enviam o campo
$plano = formacao_privada($formacao);

if ($nome === '' || !email_valido($email)) erro(400, 'Nome e e-mail válidos são obrigatórios.');
if ($telefone === '') erro(400, 'O telefone é obrigatório.');
if (!in_array($modalidade, ['Presencial', 'Online'], true)) erro(400, 'Escolha a modalidade.');
if (!array_key_exists($formacao, $P['PRECOS'])) erro(400, 'Escolha uma formação da lista.');
if (!in_array($certificado, ['Sim', 'Não'], true)) erro(400, 'Indique se quer certificado.');
if ($plano && $tema === '') erro(400, 'Indique o tema das aulas privadas.');
if ($documento === '') erro(400, 'Indique o nº do documento de identificação.');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFormacao)) erro(400, 'Indique a data da formação.');
if ($horario === '') erro(400, 'Indique o horário da formação.');
if (!$aceitaCancel || !$aceitaRegras) erro(400, 'É necessário concordar com as condições.');
$extComp = ficheiro_valido($b['comprovativo'] ?? null);
if (!$extComp) erro(400, 'Carregue o comprovativo de pagamento (PDF ou foto, até 3 MB).');
$extDoc = ficheiro_valido($b['documento_ficheiro'] ?? null);
if (!$extDoc) erro(400, 'Carregue o documento de identificação (PDF ou foto, até 3 MB).');
if (!mail_configurado()) {
  registar("Inscrição recebida mas nenhum serviço de e-mail está configurado: $nome – $formacao");
  erro(503, 'Serviço de e-mail não configurado.');
}

// Referência AP-AAMMDD-XXXX (sem 0/O, 1/I)
$ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
$sufixo = '';
for ($i = 0; $i < 4; $i++) $sufixo .= $ALFABETO[random_int(0, strlen($ALFABETO) - 1)];
$codigo = 'AP-' . gmdate('ymd', time() + 3600) . '-' . $sufixo;

$promo = $P['PROMOCOES'][$formacao] ?? null;
$preco = preco_atual($formacao, $hoje);
$valor = (format_kz($preco) ?? 'a confirmar')
  . (($promo && $hoje <= $promo['ate']) ? ' (preço promocional até ' . $promo['ateTexto'] . '; depois ' . format_kz($P['PRECOS'][$formacao]) . ')' : '');
$semCert = $certificado === 'Não';
$comDesconto = $semCert && !$plano; // as formações privadas não têm desconto
$desconto = format_kz(desconto_sem_certificado());
$valorFinal = $comDesconto ? (format_kz(preco_sem_certificado($formacao, $preco)) ?? "a confirmar (com desconto de $desconto)") : $valor;
$s = slug($nome);

$linhas = array_values(array_filter([
  ['Referência', $codigo], ['Formação', $formacao], ['Tema (aulas privadas)', $plano ? $tema : ''], ['Modalidade', $modalidade],
  ['Certificado', $semCert ? 'Não quer certificado' : 'Sim'],
  ['Preço da formação', $comDesconto ? $valor : ''], ['Desconto sem certificado', $comDesconto ? $desconto : ''], ['Valor a pagar', $valorFinal],
  ['Nome completo', $nome], ['E-mail', $email], ['Telefone', $telefone],
  ['Nº documento de identificação', $documento], ['Data da formação', data_pt($dataFormacao)], ['Horário da formação', $horario],
  ['Condições de cancelamento', 'Concorda'], ['Regras da formação', 'Concorda'], ['Data da inscrição', data_pt($hoje)],
  ['Pagamento', 'Transferência para ' . $P['IBAN'] . ' (' . $P['TITULAR'] . ($P['BANCO'] ? ', ' . $P['BANCO'] : '') . ') – comprovativo em anexo'],
  ['Anexos', 'Comprovativo de pagamento e documento de identificação'],
  ['Estado', 'A validar pela Aprendiz'],
], fn($r) => $r[1] !== ''));
$nota = 'A Aprendiz vai validar o pagamento e confirmar a vaga por e-mail. Este e-mail foi enviado para a Aprendiz com cópia para o formando.';

$anexos = [
  ['filename' => "comprovativo-$s.$extComp", 'content' => $b['comprovativo']['data'], 'contentType' => $b['comprovativo']['type']],
  ['filename' => "documento-identificacao-$s.$extDoc", 'content' => $b['documento_ficheiro']['data'], 'contentType' => $b['documento_ficheiro']['type']],
];
try {
  enviar_mail([
    'to' => admin_to(), 'cc' => $email, 'replyTo' => $email,
    'subject' => "Inscrição $codigo – $formacao – $nome",
    'text' => texto_linhas($linhas) . "\n\n$nota\n\n" . RODAPE_TEXTO,
    'html' => tabela('Inscrição em formação', $linhas) . '<p style="font-family:Arial,sans-serif;font-size:14px;color:#6B6B6B">' . esc($nota) . '</p>' . RODAPE_HTML,
    'attachments' => $anexos,
  ]);
} catch (Throwable $e) {
  registar('Erro ao enviar e-mail de inscrição: ' . $e->getMessage());
  erro(502, 'Falha no envio.');
}
guardar_na_drive('Inscrições', "$hoje $nome – $formacao ($codigo)", $anexos, texto_linhas($linhas));
responder(200, ['ok' => true, 'codigo' => $codigo]);
