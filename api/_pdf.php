<?php
/**
 * Gera um PDF simples (A4, Helvetica) a partir do texto de um e-mail, para arquivo.
 * Sem bibliotecas externas. Linhas "Rótulo: valor" ficam com o rótulo a negrito.
 */
defined('APRENDIZ_API') || exit;

const PDF_LARGURAS = [
'R'=>[278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,278,222,556,333,1000,556,556,333,1000,667,333,1000,278,611,278,278,222,222,333,333,350,556,1000,333,1000,500,333,944,278,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500],
'B'=>[278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,761,556,278,278,556,500,1000,556,556,333,1000,667,333,1000,278,611,278,278,278,278,500,500,350,556,1000,333,1000,556,333,944,278,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556]
];

function pdf_cp(string $t): string {
  $t = str_replace(["\u{2714}", "\u{2716}", "\u{2022}"], ['', '', '-'], $t);
  $r = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $t);
  return $r === false ? preg_replace('/[^\x20-\x7E]/', '?', $t) : $r;
}
function pdf_larg(string $s, string $f, float $tam): float {
  $w = 0; $L = PDF_LARGURAS[$f];
  for ($i = 0, $n = strlen($s); $i < $n; $i++) $w += $L[ord($s[$i])];
  return $w * $tam / 1000;
}
function pdf_esc(string $s): string { return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']); }

/** Parte um texto (já em cp1252) em linhas que cabem na largura indicada. */
function pdf_partir(string $s, string $f, float $tam, float $max, float $primeira = 0): array {
  $linhas = []; $atual = ''; $lim = $max - $primeira;
  foreach (preg_split('/(?<= )/', $s) as $pal) {
    while (pdf_larg($pal, $f, $tam) > $lim) { // palavra maior do que a linha (ex.: ligações)
      $cabe = '';
      for ($i = 0; $i < strlen($pal) && pdf_larg($atual . $cabe . $pal[$i], $f, $tam) <= $lim; $i++) $cabe .= $pal[$i];
      if ($cabe === '' && $atual === '') $cabe = $pal[0];
      $linhas[] = $atual . $cabe; $atual = ''; $pal = substr($pal, strlen($cabe)); $lim = $max;
    }
    if ($atual !== '' && pdf_larg($atual . rtrim($pal), $f, $tam) > $lim) { $linhas[] = rtrim($atual); $atual = ''; $lim = $max; }
    $atual .= $pal;
  }
  $linhas[] = rtrim($atual);
  return $linhas;
}

/** Devolve o conteúdo binário do PDF. */
function pdf_do_email(string $assunto, string $texto, string $quando): string {
  $M = 56; $W = 595.28 - 2 * $M; $H = 841.89; $tam = 10.5; $ent = 15;
  $paginas = []; $ops = ''; $y = $H - $M;
  $escrever = function (string $t, string $f, float $s, float $x, float $yy, string $cor = '0 g') use (&$ops) {
    $ops .= "BT $cor /F" . ($f === 'B' ? 2 : 1) . " $s Tf " . round($x, 2) . ' ' . round($yy, 2) . ' Td (' . pdf_esc($t) . ") Tj ET\n";
  };
  $nova = function () use (&$ops, &$paginas, &$y, $H, $M) { $paginas[] = $ops; $ops = ''; $y = $H - $M; };
  $precisa = function (float $h) use (&$y, $M, $nova) { if ($y - $h < $M + 20) $nova(); };

  // Cabeçalho
  $escrever(pdf_cp('Aprendiz – Consultoria & Formação'), 'B', 13, $M, $y, '0.051 0.227 0.004 rg'); $y -= 16;
  $escrever(pdf_cp('aprendiz2021.com · geral@aprendiz2021.com'), 'R', 9, $M, $y, '0.42 g'); $y -= 10;
  $ops .= "0.79 0.635 0.153 RG 1 w $M $y m " . ($M + $W) . " $y l S\n"; $y -= 24;
  foreach (pdf_partir(pdf_cp($assunto), 'B', 12.5, $W) as $l) { $escrever($l, 'B', 12.5, $M, $y); $y -= 16; }
  $escrever(pdf_cp('Data: ' . $quando), 'R', 9, $M, $y, '0.42 g'); $y -= 22;

  foreach (preg_split('/\r?\n/', $texto) as $linha) {
    $linha = pdf_cp($linha);
    if (trim($linha) === '') { $y -= $ent * 0.6; continue; }
    if (preg_match('/^([^:\n]{1,45}): (.*)$/s', $linha, $mm) && !preg_match('#^https?$#i', $mm[1])) {
      $rot = $mm[1] . ': '; $lr = pdf_larg($rot, 'B', $tam);
      $partes = pdf_partir($mm[2], 'R', $tam, $W, $lr);
      $precisa($ent);
      $escrever($rot, 'B', $tam, $M, $y);
      foreach ($partes as $i => $p) { if ($i) { $y -= $ent; $precisa($ent); } $escrever($p, 'R', $tam, $M + ($i ? 0 : $lr), $y); }
      $y -= $ent;
    } else {
      foreach (pdf_partir($linha, 'R', $tam, $W) as $p) { $precisa($ent); $escrever($p, 'R', $tam, $M, $y); $y -= $ent; }
    }
  }
  $paginas[] = $ops;

  // Montagem do ficheiro
  $n = count($paginas); $obj = [];
  $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
  $kids = []; for ($i = 0; $i < $n; $i++) $kids[] = (5 + 2 * $i) . ' 0 R';
  $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . "] /Count $n >>";
  $obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
  $obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
  foreach ($paginas as $i => $c) {
    $num = 'Página ' . ($i + 1) . ' de ' . $n;
    $c .= 'BT 0.42 g /F1 8 Tf ' . round(595.28 - $M - pdf_larg(pdf_cp($num), 'R', 8), 2) . ' 30 Td (' . pdf_esc(pdf_cp($num)) . ") Tj ET\n";
    $z = gzcompress($c);
    $obj[5 + 2 * $i] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . (6 + 2 * $i) . ' 0 R >>';
    $obj[6 + 2 * $i] = '<< /Length ' . strlen($z) . " /Filter /FlateDecode >>\nstream\n$z\nendstream";
  }
  $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $pos = [];
  ksort($obj);
  foreach ($obj as $k => $o) { $pos[$k] = strlen($pdf); $pdf .= "$k 0 obj\n$o\nendobj\n"; }
  $x = strlen($pdf); $tot = count($obj) + 1;
  $pdf .= "xref\n0 $tot\n0000000000 65535 f \n";
  for ($k = 1; $k < $tot; $k++) $pdf .= sprintf("%010d 00000 n \n", $pos[$k]);
  $pdf .= "trailer\n<< /Size $tot /Root 1 0 R >>\nstartxref\n$x\n%%EOF\n";
  return $pdf;
}
