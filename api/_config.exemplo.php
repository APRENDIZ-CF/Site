<?php
/**
 * EXEMPLO de configuração dos formulários na Hostinger.
 *
 * Copie este ficheiro para  aprendiz-config.php  na pasta do domínio, FORA de public_html
 * (hPanel → Gestor de Ficheiros → domains/aprendiz2021.com/aprendiz-config.php), e preencha.
 * Alternativa: public_html/api/_config.php (o .htaccess bloqueia o acesso direto).
 * NUNCA faça commit do ficheiro com os valores reais.
 *
 * Basta UMA das opções de e-mail.
 */
return [
  // Destinatário dos formulários (por omissão: GMAIL_USER)
  'CONTACT_TO' => '',

  // Opção A – Gmail (palavra-passe de aplicação: Conta Google → Segurança → Verificação em 2 passos → Palavras-passe de aplicações)
  'GMAIL_USER' => '',
  'GMAIL_APP_PASSWORD' => '',

  // Opção B – outro servidor SMTP (ex.: conta de e-mail da Hostinger: smtp.hostinger.com, porta 465)
  'SMTP_HOST' => '',
  'SMTP_PORT' => '465',
  'SMTP_USER' => '',
  'SMTP_PASS' => '',
  'SMTP_FROM' => '',

  // Opção C – Resend
  'RESEND_API_KEY' => '',
  'RESEND_FROM' => '',

  // Opcional: Google Drive / calendário da sala (ver README)
  'DRIVE_UPLOAD_URL' => '',
  'DRIVE_UPLOAD_TOKEN' => '',
  'GCAL_ICS_URL' => '',
];
