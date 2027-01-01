<?php
/**
 * GET /api/ocupacao – horários ocupados da sala de formação (versão PHP de ocupacao.js).
 * Fontes: reservas confirmadas no próprio servidor (api/_reservas.php), Apps Script (DRIVE_UPLOAD_URL, reservas confirmadas) e/ou calendário iCal (GCAL_ICS_URL).
 * Resposta: { configured, busy: [{ date: "YYYY-MM-DD", start: "HH:MM", end: "HH:MM" }] } em hora de Luanda.
 * Nota: no iCal só são lidos eventos simples; eventos repetidos (RRULE) são ignorados nesta versão.
 */
define('APRENDIZ_API', true);
require __DIR__ . '/_lib.php';
require __DIR__ . '/_reservas.php';

metodo(['GET']);
const TZ_OFFSET = 3600;              // Luanda = UTC+1
const ABRE = 8 * 60, FECHA = 20 * 60; // minutos
const DIAS = 130;

function hm(int $m): string { return sprintf('%02d:%02d', intdiv($m, 60), $m % 60); }

/** Divide [ini, fim) (timestamps UTC) em blocos diários dentro do horário de funcionamento. */
function dividir(int $ini, int $fim, array &$out): void {
  $s = $ini + TZ_OFFSET; $e = $fim + TZ_OFFSET;
  while ($s < $e) {
    $dia = intdiv($s, 86400) * 86400;
    $fimSeg = min($e, $dia + 86400);
    $de = max(ABRE, intdiv($s - $dia, 60));
    $ate = min(FECHA, (int)ceil(($fimSeg - $dia) / 60));
    if ($ate > $de) $out[] = ['date' => gmdate('Y-m-d', $dia), 'start' => hm($de), 'end' => hm($ate)];
    $s = $dia + 86400;
  }
}

/** Converte DTSTART/DTEND do iCal em [timestamp UTC, só-data?]. */
function ics_data(string $params, string $v): ?array {
  if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $v, $m)) {
    return [gmmktime(0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]) - TZ_OFFSET, true]; // dia inteiro em Luanda
  }
  if (!preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/', $v, $m)) return null;
  if ($m[7] === 'Z') return [gmmktime((int)$m[4], (int)$m[5], (int)$m[6], (int)$m[2], (int)$m[3], (int)$m[1]), false];
  $tz = preg_match('/TZID=([^;:]+)/', $params, $t) ? $t[1] : 'Africa/Luanda';
  try { $z = new DateTimeZone($tz); } catch (Throwable) { $z = new DateTimeZone('Africa/Luanda'); }
  $d = DateTime::createFromFormat('YmdHis', $m[1] . $m[2] . $m[3] . $m[4] . $m[5] . $m[6], $z);
  return $d ? [$d->getTimestamp(), false] : null;
}

function ocupado_ics(string $txt): array {
  $txt = preg_replace("/\r?\n[ \t]/", '', $txt); // desdobrar linhas
  $agora = time(); $iniJ = $agora - 86400; $fimJ = $agora + DIAS * 86400;
  $out = [];
  preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $txt, $evs);
  foreach ($evs[1] as $ev) {
    $p = [];
    foreach (preg_split("/\r?\n/", trim($ev)) as $l) {
      if (!preg_match('/^([A-Z-]+)((?:;[^:]*)?):(.*)$/', $l, $m)) continue;
      $p[$m[1]] = [$m[2], trim($m[3])];
    }
    if (!isset($p['DTSTART'])) continue;
    if (isset($p['RRULE'])) continue; // repetições não suportadas aqui
    if (($p['TRANSP'][1] ?? '') === 'TRANSPARENT' || ($p['STATUS'][1] ?? '') === 'CANCELLED') continue;
    $ini = ics_data(...$p['DTSTART']);
    if (!$ini) continue;
    $fim = isset($p['DTEND']) ? ics_data(...$p['DTEND']) : null;
    $fimTs = $fim ? $fim[0] : $ini[0] + ($ini[1] ? 86400 : 3600);
    if ($fimTs <= $ini[0]) $fimTs = $ini[0] + 86400;
    if ($fimTs > $iniJ && $ini[0] < $fimJ) dividir($ini[0], $fimTs, $out);
  }
  return $out;
}

function ocupado_script(string $url): array {
  [$st, $txt] = http('GET', $url . (str_contains($url, '?') ? '&' : '?') . 'acao=ocupacao');
  if ($st >= 400) throw new RuntimeException('Apps Script ' . $st);
  $j = json_decode($txt, true);
  $busy = is_array($j['busy'] ?? null) ? $j['busy'] : [];
  return array_values(array_filter($busy, fn($b) => is_array($b)
    && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($b['date'] ?? '')) && preg_match('/^\d{2}:\d{2}$/', (string)($b['start'] ?? ''))
    && preg_match('/^\d{2}:\d{2}$/', (string)($b['end'] ?? ''))));
}

$cache = 'no-store';
$ics = cfg('GCAL_ICS_URL'); $script = cfg('DRIVE_UPLOAD_URL');

$busy = []; $falhou = false;
try { $busy = ocupado_local(); } catch (Throwable $e) { registar('Erro ao ler as reservas: ' . $e->getMessage()); $falhou = true; }
if ($script !== '') {
  try { $busy = array_merge($busy, ocupado_script($script)); } catch (Throwable $e) { registar('Erro ao ler o calendário (Apps Script): ' . $e->getMessage()); $falhou = true; }
}
if ($ics !== '') {
  try {
    [$st, $txt] = http('GET', $ics);
    if ($st >= 400) throw new RuntimeException('ICS ' . $st);
    $busy = array_merge($busy, ocupado_ics($txt));
  } catch (Throwable $e) { registar('Erro ao ler o calendário (iCal): ' . $e->getMessage()); $falhou = true; }
}
usort($busy, fn($a, $b) => strcmp($a['date'] . $a['start'], $b['date'] . $b['start']));
responder(200, $falhou ? ['configured' => true, 'error' => true, 'busy' => $busy] : ['configured' => true, 'busy' => $busy], $cache);
