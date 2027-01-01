<?php
/**
 * Reservas da sala de formação guardadas no próprio servidor (Hostinger).
 * Os dados ficam numa pasta FORA de public_html (../../aprendiz-dados), ou, se não for possível,
 * em api/_dados (bloqueada pelo .htaccess).
 *
 * Cada reserva: id, estado (pendente | confirmada | anulada), tipo (pedido | bloqueio),
 * data (YYYY-MM-DD), inicio, fim (HH:MM), nome, empresa, email, telefone, data_txt, horario, valor, criado, alterado.
 * Só as reservas confirmadas ocupam o calendário do site.
 */

if (!defined('APRENDIZ_API')) { http_response_code(404); exit; }

function dados_dir(): string {
  static $dir = null;
  if ($dir !== null) return $dir;
  foreach ([dirname(__DIR__, 2) . '/aprendiz-dados', __DIR__ . '/_dados'] as $d) {
    if (is_dir($d) || @mkdir($d, 0700, true)) {
      if (is_writable($d)) {
        if (!is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", "Require all denied\nDeny from all\n");
        return $dir = $d;
      }
    }
  }
  throw new RuntimeException('Sem pasta de dados gravável para as reservas.');
}

/** Chave secreta do painel (gerada uma vez e guardada na pasta de dados). */
function segredo(): string {
  $f = dados_dir() . '/segredo.txt';
  $s = is_file($f) ? trim((string)file_get_contents($f)) : '';
  if (strlen($s) < 32) {
    $s = bin2hex(random_bytes(32));
    file_put_contents($f, $s, LOCK_EX);
    @chmod($f, 0600);
  }
  return $s;
}

function chave_painel(): string { return substr(hash_hmac('sha256', 'painel-reservas', segredo()), 0, 40); }
/** Chave só de leitura para o relatório mensal (/api/relatorio); não dá acesso ao painel. */
function chave_relatorio(): string { return substr(hash_hmac('sha256', 'relatorio-mensal', segredo()), 0, 40); }
function chave_valida(string $k): bool { return $k !== '' && hash_equals(chave_painel(), $k); }
function url_painel(string $id = '', string $acao = ''): string {
  return 'https://aprendiz2021.com/api/reservas?k=' . chave_painel() . ($id !== '' ? '&id=' . rawurlencode($id) : '')
    . ($acao !== '' ? '&acao=' . rawurlencode($acao) : '') . ($id !== '' ? '#r-' . rawurlencode($id) : '');
}

/** Lê e (opcionalmente) altera a lista de reservas com bloqueio exclusivo. $fn recebe &$lista e devolve o resultado. */
function reservas(?callable $fn = null): mixed {
  $f = dados_dir() . '/reservas.json';
  $fp = fopen($f, 'c+');
  if (!$fp) throw new RuntimeException('Não foi possível abrir o ficheiro de reservas.');
  try {
    flock($fp, $fn ? LOCK_EX : LOCK_SH);
    $txt = stream_get_contents($fp);
    $lista = json_decode($txt ?: '[]', true);
    if (!is_array($lista)) $lista = [];
    if (!$fn) return $lista;
    $antes = $lista;
    $res = $fn($lista);
    if ($lista !== $antes) {
      // cópia de segurança antes de gravar
      if ($txt !== '') @file_put_contents(dados_dir() . '/reservas.bak.json', $txt);
      ftruncate($fp, 0); rewind($fp);
      fwrite($fp, json_encode(array_values($lista), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
      fflush($fp);
    }
    return $res;
  } finally {
    flock($fp, LOCK_UN); fclose($fp);
  }
}

function sobrepoe(array $a, string $data, string $inicio, string $fim): bool {
  return ($a['data'] ?? '') === $data && ($a['inicio'] ?? '') < $fim && $inicio < ($a['fim'] ?? '');
}

/** Primeira reserva confirmada que choca com o horário (ignorando $exceto). */
function conflito(array $lista, string $data, string $inicio, string $fim, string $exceto = ''): ?array {
  foreach ($lista as $r) {
    if (($r['estado'] ?? '') === 'confirmada' && ($r['id'] ?? '') !== $exceto && sobrepoe($r, $data, $inicio, $fim)) return $r;
  }
  return null;
}

/** Botões Confirmar / Anular para os e-mails de reserva enviados à Aprendiz: [html, texto]. */
function botoes_email(string $id, string $nota): array {
  $c = url_painel($id, 'confirmar'); $a = url_painel($id, 'anular');
  $b = fn($url, $txt, $cor, $pad) => '<td style="padding:' . $pad . '"><a href="' . esc($url) . '" style="display:inline-block;background:' . $cor . ';color:#fff;padding:14px 26px;text-decoration:none;font-family:Arial,sans-serif;font-weight:bold;font-size:15px;border-radius:4px">' . $txt . '</a></td>';
  $html = '<p style="font-family:Arial,sans-serif;font-size:15px;margin:24px 0 10px"><b>Depois de verificar a disponibilidade e o pagamento:</b></p>'
    . '<table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr>'
    . $b($c, '&#10004; Confirmar', '#1B7A2E', '0 12px 10px 0') . $b($a, '&#10006; Anular', '#C62828', '0 0 10px 0')
    . '</tr></table>'
    . '<p style="font-family:Arial,sans-serif;font-size:13px;color:#6B6B6B">' . esc($nota) . '</p>'
    . '<p style="font-family:Arial,sans-serif;font-size:13px"><a href="' . esc(url_painel($id)) . '" style="color:#0D3A01">Ver todas as reservas</a> · também pode confirmar ou anular na Área reservada do site (aprendiz2021.com/painel).</p>';
  return [$html, "\n\nConfirmar esta reserva: $c\nAnular esta reserva: $a"];
}

/** Horários ocupados (reservas confirmadas de hoje em diante), no formato de /api/ocupacao. */
function ocupado_local(): array {
  $hoje = hoje_luanda(); $out = [];
  foreach (reservas() as $r) {
    if (($r['estado'] ?? '') === 'confirmada' && ($r['data'] ?? '') >= $hoje) {
      $out[] = ['date' => $r['data'], 'start' => $r['inicio'], 'end' => $r['fim']];
    }
  }
  return $out;
}

function novo_id(): string { return gmdate('ymd', time() + 3600) . '-' . bin2hex(random_bytes(3)); }
