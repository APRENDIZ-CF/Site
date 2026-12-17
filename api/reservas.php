<?php
/**
 * Painel de reservas da sala: /api/reservas?k=CHAVE
 * A ligação com a chave chega no e-mail de cada pedido de reserva (só a Aprendiz a recebe).
 * Permite confirmar (o horário fica ocupado no calendário do site), anular (liberta o horário)
 * e bloquear horários manualmente (ex.: reservas feitas por telefone).
 */
define('APRENDIZ_API', true);
require __DIR__ . '/_lib.php';
require __DIR__ . '/_reservas.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$m = metodo(['GET', 'POST']);
$k = (string)($m === 'POST' ? ($_POST['k'] ?? '') : ($_GET['k'] ?? ''));
if (!chave_valida($k)) {
  http_response_code(403);
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Acesso negado</title><p style="font-family:Arial,sans-serif;padding:2rem">Ligação inválida. Abra o painel a partir do botão no e-mail de um pedido de reserva.</p>';
  exit;
}

/** Avisa o cliente por e-mail (não bloqueia a ação se falhar). */
function avisar_cliente(array $r, bool $confirmada): bool {
  if (($r['tipo'] ?? '') !== 'pedido' || !email_valido($r['email'] ?? '')) return false;
  $linhas = array_values(array_filter([['Data', $r['data_txt'] ?: data_pt($r['data'])], ['Horário', $r['horario'] ?: "{$r['inicio']} – {$r['fim']}"],
    ['Valor', $r['valor'] ?? ''], ['Nome', $r['nome']], ['Empresa', $r['empresa'] ?? '']], fn($x) => $x[1] !== ''));
  $titulo = $confirmada ? 'Reserva da sala confirmada' : 'Reserva da sala anulada';
  $nota = $confirmada
    ? 'A sua reserva está confirmada. A sala estará disponível na data e horário indicados. Até breve!'
    : 'A sua reserva foi anulada. Para mais informações ou para marcar outro horário, responda a este e-mail ou contacte-nos pelo telefone.';
  try {
    enviar_mail([
      'to' => $r['email'], 'replyTo' => admin_to(),
      'subject' => "$titulo – " . ($r['data_txt'] ?: data_pt($r['data'])) . ', ' . ($r['horario'] ?: "{$r['inicio']} – {$r['fim']}"),
      'text' => "$nota\n\n" . texto_linhas($linhas) . "\n\n" . RODAPE_TEXTO,
      'html' => tabela($titulo, $linhas) . '<p style="font-family:Arial,sans-serif;font-size:14px">' . esc($nota) . '</p>' . RODAPE_HTML,
    ]);
    return true;
  } catch (Throwable $e) {
    registar('Erro ao avisar cliente da reserva ' . $r['id'] . ': ' . $e->getMessage());
    return false;
  }
}

if ($m === 'POST') {
  $acao = (string)($_POST['acao'] ?? '');
  $id = (string)($_POST['id'] ?? '');
  $msg = ''; $tipoMsg = 'ok'; $alvo = null;
  try {
    if ($acao === 'confirmar' || $acao === 'anular') {
      [$msg, $tipoMsg, $alvo] = reservas(function (array &$l) use ($acao, $id) {
        foreach ($l as &$r) {
          if ($r['id'] !== $id) continue;
          if ($acao === 'confirmar') {
            if ($r['estado'] === 'confirmada') return ['Esta reserva já estava confirmada.', 'ok', null];
            $c = conflito($l, $r['data'], $r['inicio'], $r['fim'], $id);
            if ($c) return ['Não foi possível confirmar: o horário choca com a reserva confirmada de ' . $c['nome'] . " ({$c['inicio']} – {$c['fim']}). Anule uma delas primeiro.", 'erro', null];
            $r['estado'] = 'confirmada';
          } else {
            if ($r['estado'] === 'anulada') return ['Esta reserva já estava anulada.', 'ok', null];
            $r['estado'] = 'anulada';
          }
          $r['alterado'] = gmdate('Y-m-d H:i', time() + 3600);
          return [$acao === 'confirmar' ? 'Reserva confirmada: o horário está agora ocupado no calendário do site.' : 'Reserva anulada: o horário voltou a ficar livre.', 'ok', $r];
        }
        return ['Reserva não encontrada.', 'erro', null];
      });
      if ($alvo && ($alvo['tipo'] ?? '') === 'pedido') {
        $msg .= avisar_cliente($alvo, $acao === 'confirmar') ? ' O cliente foi avisado por e-mail.' : ' (Não foi possível enviar o e-mail ao cliente; avise-o diretamente.)';
      }
    } elseif ($acao === 'bloquear') {
      $data = (string)($_POST['data'] ?? ''); $ini = (string)($_POST['inicio'] ?? ''); $fim = (string)($_POST['fim'] ?? '');
      $nota = mb_substr(trim((string)($_POST['nota'] ?? '')), 0, 120);
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) || !preg_match('/^\d{2}:\d{2}$/', $ini) || !preg_match('/^\d{2}:\d{2}$/', $fim) || $ini >= $fim) {
        [$msg, $tipoMsg] = ['Indique o dia e as horas de início e fim (o fim tem de ser depois do início).', 'erro'];
      } else {
        $id = novo_id();
        [$msg, $tipoMsg] = reservas(function (array &$l) use ($id, $data, $ini, $fim, $nota) {
          $c = conflito($l, $data, $ini, $fim);
          if ($c) return ['Esse horário já está ocupado pela reserva de ' . $c['nome'] . " ({$c['inicio']} – {$c['fim']}).", 'erro'];
          $agora = gmdate('Y-m-d H:i', time() + 3600);
          $l[] = ['id' => $id, 'estado' => 'confirmada', 'tipo' => 'bloqueio', 'data' => $data, 'inicio' => $ini, 'fim' => $fim,
            'nome' => $nota !== '' ? $nota : 'Bloqueado pela Aprendiz', 'empresa' => '', 'email' => '', 'telefone' => '',
            'data_txt' => '', 'horario' => '', 'valor' => '', 'mensagem' => '', 'criado' => $agora, 'alterado' => $agora];
          return ['Horário bloqueado: ' . data_pt($data) . " das $ini às $fim.", 'ok'];
        });
      }
    } else {
      [$msg, $tipoMsg] = ['Ação desconhecida.', 'erro'];
    }
  } catch (Throwable $e) {
    registar('Erro no painel de reservas: ' . $e->getMessage());
    [$msg, $tipoMsg] = ['Ocorreu um erro. Tente novamente.', 'erro'];
  }
  header('Location: /api/reservas?' . http_build_query(['k' => $k, 'id' => $id, 'msg' => $msg, 't' => $tipoMsg]) . '#r-' . rawurlencode($id), true, 303);
  exit;
}

/* ---------- Página ---------- */
$lista = reservas();
$hoje = hoje_luanda();
$limite = gmdate('Y-m-d', time() + 3600 - 60 * 86400);
usort($lista, fn($a, $b) => strcmp($a['data'] . $a['inicio'], $b['data'] . $b['inicio']));
$pend = array_filter($lista, fn($r) => $r['estado'] === 'pendente' && $r['data'] >= $hoje);
$conf = array_filter($lista, fn($r) => $r['estado'] === 'confirmada' && $r['data'] >= $hoje);
$hist = array_reverse(array_filter($lista, fn($r) => $r['data'] >= $limite && !($r['data'] >= $hoje && $r['estado'] !== 'anulada')));
$destaque = (string)($_GET['id'] ?? '');
$msg = mb_substr((string)($_GET['msg'] ?? ''), 0, 400); $tMsg = ($_GET['t'] ?? '') === 'erro' ? 'erro' : 'ok';
$NOMES = ['pendente' => 'Por confirmar', 'confirmada' => 'Confirmada', 'anulada' => 'Anulada'];

function cartao(array $r, string $k, string $destaque, array $NOMES): string {
  $quando = data_pt($r['data']) . ' · ' . $r['inicio'] . ' – ' . $r['fim'];
  $h = '<article id="r-' . esc($r['id']) . '" class="c ' . esc($r['estado']) . ($r['id'] === $destaque ? ' alvo' : '') . '">';
  $h .= '<div class="top"><strong>' . esc($quando) . '</strong><span class="b">' . esc($r['tipo'] === 'bloqueio' && $r['estado'] === 'confirmada' ? 'Bloqueado' : $NOMES[$r['estado']]) . '</span></div>';
  $h .= '<p class="n">' . esc($r['nome']) . ($r['empresa'] ? ' · ' . esc($r['empresa']) : '') . '</p>';
  $det = [];
  if ($r['telefone']) $det[] = '<a href="tel:' . esc(preg_replace('/[^\d+]/', '', $r['telefone'])) . '">' . esc($r['telefone']) . '</a>';
  if ($r['email']) $det[] = '<a href="mailto:' . esc($r['email']) . '">' . esc($r['email']) . '</a>';
  if ($r['valor']) $det[] = esc($r['valor']);
  if ($det) $h .= '<p class="d">' . implode(' · ', $det) . '</p>';
  if (!empty($r['mensagem'])) $h .= '<p class="d">“' . esc($r['mensagem']) . '”</p>';
  $h .= '<p class="d s">Registado em ' . esc($r['criado']) . ($r['alterado'] !== $r['criado'] ? ' · alterado em ' . esc($r['alterado']) : '') . '</p>';
  $bt = '';
  $form = fn($acao, $txt, $cls, $conf) => '<form method="post" onsubmit="return confirm(' . esc(json_encode($conf, JSON_UNESCAPED_UNICODE)) . ')"><input type="hidden" name="k" value="' . esc($k) . '"><input type="hidden" name="id" value="' . esc($r['id']) . '"><button name="acao" value="' . $acao . '" class="' . $cls . '">' . $txt . '</button></form>';
  if ($r['estado'] !== 'confirmada' && $r['data'] >= hoje_luanda()) $bt .= $form('confirmar', 'Confirmar reserva', 'ok', "Confirmar a reserva de {$r['nome']} ($quando)? O horário fica ocupado no site" . ($r['tipo'] === 'pedido' ? ' e o cliente recebe um e-mail.' : '.'));
  if ($r['estado'] !== 'anulada') $bt .= $form('anular', $r['tipo'] === 'bloqueio' ? 'Desbloquear' : 'Anular', 'no', "Anular ($quando)? O horário volta a ficar livre" . ($r['tipo'] === 'pedido' ? ' e o cliente recebe um e-mail.' : '.'));
  if ($bt) $h .= '<div class="a">' . $bt . '</div>';
  return $h . '</article>';
}

function seccao(string $titulo, array $itens, string $vazio, string $k, string $destaque, array $NOMES): string {
  $h = '<h2>' . esc($titulo) . ' <small>(' . count($itens) . ')</small></h2>';
  if (!$itens) return $h . '<p class="vazio">' . esc($vazio) . '</p>';
  foreach ($itens as $r) $h .= cartao($r, $k, $destaque, $NOMES);
  return $h;
}

header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Reservas da sala – Aprendiz</title>
<style>
  body{font-family:Arial,Helvetica,sans-serif;margin:0;background:#F6F4EF;color:#1d1d1b}
  header{background:#0D3A01;color:#fff;padding:18px 20px}
  header h1{margin:0;font-family:Georgia,serif;font-size:22px}
  header p{margin:4px 0 0;opacity:.85;font-size:14px}
  main{max-width:760px;margin:0 auto;padding:16px 16px 60px}
  h2{font-family:Georgia,serif;color:#0D3A01;margin:28px 0 10px;font-size:19px}
  h2 small{color:#6B6B6B;font-weight:normal;font-size:14px}
  .msg{padding:12px 14px;border-radius:6px;margin:14px 0;font-size:15px}
  .msg.ok{background:#E3F1DD;border:1px solid #9CC58A}.msg.erro{background:#FBE4E2;border:1px solid #E5A29C}
  .c{background:#fff;border:1px solid #e2ddd2;border-left:5px solid #C9A227;border-radius:6px;padding:12px 14px;margin:10px 0}
  .c.confirmada{border-left-color:#0D3A01}.c.anulada{border-left-color:#aaa;opacity:.75}
  .c.alvo{box-shadow:0 0 0 3px #C9A227}
  .top{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap}
  .b{font-size:12px;padding:3px 8px;border-radius:20px;background:#F3E7BE}
  .confirmada .b{background:#0D3A01;color:#fff}.anulada .b{background:#ddd}
  .n{margin:6px 0 2px;font-size:16px}.d{margin:2px 0;font-size:14px;color:#444}.d.s{color:#888;font-size:12px}
  .d a{color:#0D3A01}
  .a{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}.a form{margin:0}
  button{border:0;border-radius:4px;padding:10px 16px;font-weight:bold;font-size:14px;cursor:pointer}
  button.ok{background:#0D3A01;color:#fff}button.no{background:#fff;color:#B3261E;border:1px solid #B3261E}
  .vazio{color:#6B6B6B;font-size:14px}
  fieldset{border:1px solid #e2ddd2;background:#fff;border-radius:6px;padding:12px 14px}
  fieldset label{display:inline-block;margin:4px 10px 8px 0;font-size:14px}
  input{font-size:15px;padding:6px;border:1px solid #ccc;border-radius:4px}
  .hint{font-size:13px;color:#6B6B6B}
  .acao{background:#fff;border:2px solid #1B7A2E;border-radius:8px;padding:16px 18px;margin:16px 0}
  .acao.anular{border-color:#C62828}
  .acao h2{margin-top:0}
  button.big{font-size:17px;padding:14px 22px;width:100%;max-width:360px}
  button.nofill{background:#C62828;color:#fff}
  button.ok{background:#1B7A2E}
</style>
</head>
<body>
<header><h1>Reservas da sala de formação</h1><p>Painel interno da Aprendiz · não partilhe esta ligação</p></header>
<main>
<?php
$pedida = (string)($_GET['acao'] ?? '');
$alvoR = null;
if (($pedida === 'confirmar' || $pedida === 'anular') && $msg === '') foreach ($lista as $x) if ($x['id'] === $destaque) $alvoR = $x;
if ($alvoR):
  $quando = data_pt($alvoR['data']) . ' · ' . $alvoR['inicio'] . ' – ' . $alvoR['fim'];
  $ja = ($pedida === 'confirmar' && $alvoR['estado'] === 'confirmada') || ($pedida === 'anular' && $alvoR['estado'] === 'anulada');
?>
<section class="acao <?= $pedida ?>">
  <h2><?= $pedida === 'confirmar' ? 'Confirmar esta reserva?' : 'Anular esta reserva?' ?></h2>
  <p class="n"><b><?= esc($quando) ?></b><br><?= esc($alvoR['nome']) ?><?= $alvoR['empresa'] ? ' · ' . esc($alvoR['empresa']) : '' ?><?= $alvoR['valor'] ? ' · ' . esc($alvoR['valor']) : '' ?></p>
  <?php if ($ja): ?>
    <p>Esta reserva já está <?= $pedida === 'confirmar' ? 'confirmada' : 'anulada' ?>. Não é preciso fazer nada.</p>
  <?php else: ?>
    <form method="post"><input type="hidden" name="k" value="<?= esc($k) ?>"><input type="hidden" name="id" value="<?= esc($alvoR['id']) ?>">
      <button name="acao" value="<?= $pedida ?>" class="<?= $pedida === 'confirmar' ? 'ok' : 'nofill' ?> big"><?= $pedida === 'confirmar' ? '✔ Sim, confirmar reserva' : '✖ Sim, anular reserva' ?></button>
    </form>
    <p class="hint"><?= $pedida === 'confirmar' ? 'O horário fica ocupado no calendário do site' : 'O horário volta a ficar livre no calendário do site' ?><?= ($alvoR['tipo'] ?? '') === 'pedido' && $alvoR['email'] ? ' e o cliente recebe um e-mail a informar.' : '.' ?></p>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php if ($msg !== ''): ?><div class="msg <?= $tMsg ?>" role="status"><?= esc($msg) ?></div><?php endif; ?>
<p class="hint">Só as reservas <b>confirmadas</b> (e os horários bloqueados) aparecem como ocupados no calendário do site e não podem ser reservados por mais ninguém.</p>
<?= seccao('Pedidos por confirmar', $pend, 'Não há pedidos à espera de confirmação.', $k, $destaque, $NOMES) ?>
<?= seccao('Reservas confirmadas', $conf, 'Ainda não há reservas confirmadas para os próximos dias.', $k, $destaque, $NOMES) ?>

<h2>Bloquear um horário</h2>
<form method="post">
  <fieldset>
    <input type="hidden" name="k" value="<?= esc($k) ?>"><input type="hidden" name="acao" value="bloquear">
    <label>Dia <input type="date" name="data" required min="<?= esc($hoje) ?>"></label>
    <label>Das <input type="time" name="inicio" required min="08:00" max="20:00" step="1800" value="08:00"></label>
    <label>Às <input type="time" name="fim" required min="08:00" max="20:00" step="1800" value="20:00"></label><br>
    <label>Nota <input type="text" name="nota" maxlength="120" placeholder="Ex.: reserva por telefone – João" size="34"></label>
    <div class="a"><button class="ok">Bloquear horário</button></div>
    <p class="hint">Para reservas feitas por telefone ou dias em que a sala não está disponível.</p>
  </fieldset>
</form>
<?= seccao('Histórico (últimos 60 dias e anuladas)', $hist, 'Sem histórico.', $k, $destaque, $NOMES) ?>
</main>
</body>
</html>
