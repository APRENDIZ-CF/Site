<?php
/**
 * Funções partilhadas pelos formulários do site na Hostinger (versão PHP de api/_mail.js,
 * api/_ficheiros.js e api/_pagamento.js).
 *
 * Configuração (palavras-passe, chaves): ficheiro aprendiz-config.php FORA de public_html,
 * ou, em alternativa, api/_config.php. Ver api/_config.exemplo.php. Nunca fazer commit desse ficheiro.
 *   CONTACT_TO          destinatário dos formulários (por omissão: geral@aprendiz2021.com)
 *   Opção A – Gmail:    GMAIL_USER + GMAIL_APP_PASSWORD (palavra-passe de aplicação Google)
 *   Opção B – SMTP:     SMTP_HOST, SMTP_PORT (465), SMTP_USER, SMTP_PASS, SMTP_FROM (ex.: e-mail da Hostinger)
 *   Opção C – Resend:   RESEND_API_KEY (+ opcional RESEND_FROM)
 *   Opcional:           DRIVE_UPLOAD_URL, DRIVE_UPLOAD_TOKEN, GCAL_ICS_URL
 */

declare(strict_types=1);

if (!defined('APRENDIZ_API')) { http_response_code(404); exit; }

/* ---------- Configuração ---------- */

function cfg(string $k): string {
  static $c = null;
  if ($c === null) {
    $c = [];
    foreach ([dirname(__DIR__, 2) . '/aprendiz-config.php', __DIR__ . '/_config.php'] as $f) {
      if (is_file($f)) { $v = include $f; if (is_array($v)) { $c = $v; break; } }
    }
  }
  $v = $c[$k] ?? getenv($k);
  return is_string($v) ? trim($v) : '';
}

/* ---------- Pedido / resposta ---------- */

function responder(int $status, array $dados, string $cache = 'no-store'): void {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: ' . $cache);
  echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function erro(int $status, string $msg): void { responder($status, ['ok' => false, 'error' => $msg]); }

function metodo(array $permitidos): string {
  $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
  if ($m === 'HEAD') $m = 'GET';
  if (!in_array($m, $permitidos, true)) {
    header('Allow: ' . implode(', ', $permitidos));
    erro(405, 'Método não permitido');
  }
  return $m;
}

/** Corpo JSON do pedido. */
function corpo(): array {
  $raw = file_get_contents('php://input') ?: '';
  $b = json_decode($raw, true);
  if (!is_array($b)) $b = $_POST ?: [];
  return $b;
}

/** Campo de texto do corpo, aparado e limitado. */
function campo(array $b, string $k, int $max = 300): string {
  $v = $b[$k] ?? '';
  if (is_array($v)) return '';
  return mb_substr(trim((string)$v), 0, $max);
}

function email_valido(string $e): bool { return (bool)preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/u', $e); }

function registar(string $msg): void { error_log('[aprendiz] ' . $msg); }

/* ---------- Datas / pagamento ---------- */

function hoje_luanda(): string { return gmdate('Y-m-d', time() + 3600); } // UTC+1, sem horário de verão

function pagamento(): array {
  static $p = null;
  if ($p === null) $p = json_decode((string)file_get_contents(__DIR__ . '/_pagamento.json'), true) ?: [];
  return $p;
}

function preco_atual(string $formacao, ?string $hoje = null): mixed {
  $p = pagamento();
  $hoje = $hoje ?? hoje_luanda();
  $promo = $p['PROMOCOES'][$formacao] ?? null;
  return ($promo && $hoje <= $promo['ate']) ? $promo['valor'] : ($p['PRECOS'][$formacao] ?? null);
}

function formacao_privada(string $formacao): bool { return (bool)preg_match('/^Formação Privada – Plano /u', $formacao); }

function desconto_sem_certificado(): int { return max(0, (int)(pagamento()['DESCONTO_SEM_CERTIFICADO'] ?? 0)); }

/** Preço para quem não quer certificado (nunca negativo); null se o preço não for um número. As formações privadas não têm desconto. */
function preco_sem_certificado(string $formacao, mixed $preco): int|float|null {
  if (formacao_privada($formacao)) return (is_int($preco) || is_float($preco)) ? $preco : null;
  return (is_int($preco) || is_float($preco)) ? max(0, $preco - desconto_sem_certificado()) : null;
}

function format_kz(mixed $n): ?string {
  if (is_string($n)) return $n;
  if (is_int($n) || is_float($n)) return number_format((float)$n, 0, ',', '.') . ' Kz';
  return null;
}

function data_pt(string $d): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? implode('/', array_reverse(explode('-', $d))) : $d; }

/* ---------- Ficheiros ---------- */

const TIPOS = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heif'];
const MAX_BYTES = 3 * 1024 * 1024;

/** Valida um ficheiro {name, type, data(base64)}; devolve a extensão ou null. */
function ficheiro_valido(mixed $f): ?string {
  if (!is_array($f) || !is_string($f['data'] ?? null) || !isset(TIPOS[$f['type'] ?? ''])) return null;
  $bin = base64_decode($f['data'], true);
  if ($bin === false) return null;
  $n = strlen($bin);
  return ($n > 0 && $n <= MAX_BYTES) ? TIPOS[$f['type']] : null;
}

/** Texto seguro para nomes de ficheiros. */
function slug(string $t): string {
  if (class_exists('Normalizer')) $t = Normalizer::normalize($t, Normalizer::FORM_D);
  $t = preg_replace('/\p{Mn}+/u', '', $t);
  $t = preg_replace('/[^\w\s-]/u', '', $t);
  $t = preg_replace('/\s+/u', '-', trim($t));
  $t = mb_substr($t, 0, 40);
  return $t !== '' ? $t : 'sem-nome';
}

/** Pedido HTTP com cURL. Devolve [estado, corpo]. */
function http(string $metodo, string $url, ?string $corpo = null, array $headers = [], int $timeout = 25): array {
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTPHEADER => $headers,
    CURLOPT_USERAGENT => 'aprendiz-site',
  ]);
  if ($corpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $corpo);
  $res = curl_exec($ch);
  $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  $err = curl_error($ch);
  curl_close($ch);
  if ($res === false) throw new RuntimeException('HTTP ' . $url . ': ' . $err);
  return [$status, (string)$res];
}

/**
 * Guarda os ficheiros numa pasta da Google Drive (Apps Script apps-script/GuardarNaDrive.gs).
 * Nunca lança erro: devolve false se não estiver configurado ou falhar.
 */
function guardar_na_drive(string $pasta, string $subpasta, array $ficheiros, string $resumo): bool {
  $url = cfg('DRIVE_UPLOAD_URL'); $token = cfg('DRIVE_UPLOAD_TOKEN');
  if ($url === '' || $token === '') return false;
  try {
    // O Apps Script responde com um redirecionamento 302 para o resultado: o cURL segue-o com GET.
    [$st, $txt] = http('POST', $url, json_encode([
      'token' => $token, 'pasta' => $pasta, 'subpasta' => $subpasta, 'resumo' => $resumo,
      'ficheiros' => array_map(fn($f) => ['name' => $f['filename'], 'type' => $f['contentType'], 'data' => $f['content']], $ficheiros),
    ], JSON_UNESCAPED_UNICODE), ['Content-Type: text/plain;charset=utf-8'], 60);
    if ($st >= 400 || !preg_match('/"ok"\s*:\s*true/', $txt)) throw new RuntimeException('Drive ' . $st . ' ' . substr($txt, 0, 200));
    return true;
  } catch (Throwable $e) {
    registar('Erro ao guardar na Google Drive: ' . $e->getMessage());
    return false;
  }
}

/* ---------- E-mail ---------- */

function admin_to(): string { return cfg('CONTACT_TO') ?: 'geral@aprendiz2021.com'; }

function mail_configurado(): bool {
  return admin_to() !== '' && (cfg('RESEND_API_KEY') !== '' || (cfg('GMAIL_USER') !== '' && cfg('GMAIL_APP_PASSWORD') !== '')
    || (cfg('SMTP_HOST') !== '' && cfg('SMTP_USER') !== '' && cfg('SMTP_PASS') !== ''));
}

function esc(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }

/** Tabela HTML simples com pares [rótulo, valor]. */
function tabela(string $titulo, array $linhas): string {
  $h = '<h2 style="font-family:Georgia,serif;color:#0D3A01">' . esc($titulo) . '</h2><table cellpadding="6" style="font-family:Arial,sans-serif;font-size:14px;border-collapse:collapse">';
  foreach ($linhas as [$k, $v]) {
    $h .= '<tr><td style="color:#6B6B6B;vertical-align:top;border-bottom:1px solid #eee"><b>' . esc($k) . '</b></td><td style="border-bottom:1px solid #eee;white-space:pre-wrap">' . esc((string)$v) . '</td></tr>';
  }
  return $h . '</table>';
}

function texto_linhas(array $linhas): string { return implode("\n", array_map(fn($r) => $r[0] . ': ' . $r[1], $linhas)); }

/**
 * Envia um e-mail. $m: to, cc?, replyTo?, subject, text, html, attachments? [{filename, content(base64), contentType}], fromName?
 * Lança exceção em caso de falha.
 */
function enviar_mail(array $m): void {
  // Anexa sempre uma cópia do texto do e-mail em PDF, para arquivo (sem as ligações privadas do painel)
  if (($m['pdf'] ?? true) !== false) {
    try {
      require_once __DIR__ . '/_pdf.php';
      $txt = preg_replace('/^.*\/api\/reservas\?k=.*$\R?/m', '', $m['text']);
      $quando = gmdate('d/m/Y H:i', time() + 3600);
      $m['attachments'] = array_merge([['filename' => (slug($m['subject']) ?: 'mensagem') . '.pdf', 'contentType' => 'application/pdf',
        'content' => base64_encode(pdf_do_email($m['subject'], trim($txt), $quando))]], $m['attachments'] ?? []);
    } catch (Throwable $e) { registar('PDF não gerado: ' . $e->getMessage()); }
  }
  $anexos = $m['attachments'] ?? [];
  if (cfg('RESEND_API_KEY') !== '') {
    $dados = [
      'from' => cfg('RESEND_FROM') ?: 'Site Aprendiz <onboarding@resend.dev>',
      'to' => [$m['to']], 'subject' => $m['subject'], 'text' => $m['text'], 'html' => $m['html'],
    ];
    if (!empty($m['cc'])) $dados['cc'] = [$m['cc']];
    if (!empty($m['replyTo'])) $dados['reply_to'] = $m['replyTo'];
    if ($anexos) $dados['attachments'] = array_map(fn($a) => ['filename' => $a['filename'], 'content' => $a['content']], $anexos);
    [$st, $txt] = http('POST', 'https://api.resend.com/emails', json_encode($dados, JSON_UNESCAPED_UNICODE),
      ['Authorization: Bearer ' . cfg('RESEND_API_KEY'), 'Content-Type: application/json']);
    if ($st < 200 || $st >= 300) throw new RuntimeException('Resend ' . $st . ' ' . $txt);
    return;
  }
  if (cfg('GMAIL_USER') !== '' && cfg('GMAIL_APP_PASSWORD') !== '') {
    $smtp = ['host' => 'smtp.gmail.com', 'port' => 465, 'user' => cfg('GMAIL_USER'), 'pass' => str_replace(' ', '', cfg('GMAIL_APP_PASSWORD')), 'from' => cfg('GMAIL_USER')];
  } elseif (cfg('SMTP_HOST') !== '') {
    $smtp = ['host' => cfg('SMTP_HOST'), 'port' => (int)(cfg('SMTP_PORT') ?: 465), 'user' => cfg('SMTP_USER'), 'pass' => cfg('SMTP_PASS'), 'from' => cfg('SMTP_FROM') ?: cfg('SMTP_USER')];
  } else {
    throw new RuntimeException('Nenhum serviço de e-mail configurado.');
  }
  smtp_enviar($smtp, $m);
}

function cabecalho_utf8(string $t): string {
  return preg_match('/[^\x20-\x7E]/', $t) ? '=?UTF-8?B?' . base64_encode($t) . '?=' : $t;
}

/** Monta a mensagem MIME (texto + HTML + anexos). */
function mime(array $smtp, array $m): string {
  $nome = $m['fromName'] ?? 'Aprendiz – Consultoria & Formação';
  $b1 = 'b1_' . bin2hex(random_bytes(12));
  $b2 = 'b2_' . bin2hex(random_bytes(12));
  $dominio = substr(strrchr($smtp['from'], '@') ?: '@aprendiz2021.com', 1);
  $h = [
    'Date: ' . date('r'),
    'From: ' . cabecalho_utf8($nome) . ' <' . $smtp['from'] . '>',
    'To: ' . $m['to'],
  ];
  if (!empty($m['cc'])) $h[] = 'Cc: ' . $m['cc'];
  if (!empty($m['replyTo'])) $h[] = 'Reply-To: ' . $m['replyTo'];
  $h[] = 'Subject: ' . cabecalho_utf8($m['subject']);
  $h[] = 'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $dominio . '>';
  $h[] = 'MIME-Version: 1.0';
  $anexos = $m['attachments'] ?? [];

  $alt = "--$b2\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($m['text']))
    . "--$b2\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($m['html']))
    . "--$b2--\r\n";
  if (!$anexos) {
    $h[] = "Content-Type: multipart/alternative; boundary=\"$b2\"";
    return implode("\r\n", $h) . "\r\n\r\n" . $alt;
  }
  $h[] = "Content-Type: multipart/mixed; boundary=\"$b1\"";
  $corpo = "--$b1\r\nContent-Type: multipart/alternative; boundary=\"$b2\"\r\n\r\n" . $alt;
  foreach ($anexos as $a) {
    $fn = str_replace(['"', "\r", "\n"], '', $a['filename']);
    $corpo .= "--$b1\r\nContent-Type: " . ($a['contentType'] ?? 'application/octet-stream') . "; name=\"$fn\"\r\n"
      . "Content-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$fn\"\r\n\r\n"
      . chunk_split(preg_replace('/\s+/', '', $a['content']));
  }
  $corpo .= "--$b1--\r\n";
  return implode("\r\n", $h) . "\r\n\r\n" . $corpo;
}

/** Cliente SMTP mínimo (SSL na porta 465, ou STARTTLS na 587). */
function smtp_enviar(array $s, array $m): void {
  $porta = $s['port'];
  $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
  $dest = ($porta === 465 ? 'ssl://' : 'tcp://') . $s['host'] . ':' . $porta;
  $fp = @stream_socket_client($dest, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
  if (!$fp) throw new RuntimeException("SMTP: ligação a $dest falhou: $errstr ($errno)");
  stream_set_timeout($fp, 30);
  $ler = function () use ($fp): string {
    $r = '';
    while (($l = fgets($fp, 1024)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; }
    return $r;
  };
  $cmd = function (?string $c, array $ok, bool $secreto = false) use ($fp, $ler): string {
    if ($c !== null) fwrite($fp, $c . "\r\n");
    $r = $ler();
    if (!in_array((int)substr($r, 0, 3), $ok, true)) {
      throw new RuntimeException('SMTP ' . ($secreto ? '[credenciais]' : (string)$c) . ' → ' . trim($r));
    }
    return $r;
  };
  try {
    $cmd(null, [220]);
    $ehlo = 'EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'aprendiz2021.com');
    $cmd($ehlo, [250]);
    if ($porta !== 465) {
      $cmd('STARTTLS', [220]);
      if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('SMTP: STARTTLS falhou');
      $cmd($ehlo, [250]);
    }
    $cmd('AUTH LOGIN', [334]);
    $cmd(base64_encode($s['user']), [334], true);
    $cmd(base64_encode($s['pass']), [235], true);
    $cmd('MAIL FROM:<' . $s['from'] . '>', [250]);
    foreach (array_filter([$m['to'], $m['cc'] ?? '']) as $rcpt) $cmd('RCPT TO:<' . $rcpt . '>', [250, 251]);
    $cmd('DATA', [354]);
    $dados = preg_replace('/^\./m', '..', mime($s, $m)); // dot-stuffing
    fwrite($fp, $dados . "\r\n.\r\n");
    $cmd(null, [250]);
    $cmd('QUIT', [221]);
  } finally {
    fclose($fp);
  }
}

const RODAPE_TEXTO = 'Aprendiz – Consultoria & Formação · +244 923 35 35 34';
const RODAPE_HTML = '<p style="font-family:Arial,sans-serif;font-size:14px">Aprendiz – Consultoria &amp; Formação · +244 923 35 35 34</p>';
