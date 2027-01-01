<?php
/**
 * Painel de reservas da sala: /api/reservas?k=CHAVE
 * A ligação com a chave chega no e-mail de cada pedido de reserva (só a Aprendiz a recebe).
 * Permite confirmar (o horário fica ocupado no calendário do site), anular (liberta o horário)
 * e bloquear horários manualmente (ex.: reservas feitas por telefone).
 * A palavra-passe de /painel define-se uma vez; para a mudar é sempre preciso a atual (?alterar-senha=1).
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
$cookieOk = chave_valida((string)($_COOKIE['painel'] ?? ''));
if (!chave_valida($k) && $cookieOk) $k = (string)$_COOKIE['painel'];

function guardar_sessao(string $v, int $ate): void {
  setcookie('painel', $v, ['expires' => $ate, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', 'httponly' => true, 'samesite' => 'Lax']);
}
function senha_ficheiro(): string { return dados_dir() . '/painel-senha.txt'; }
/** Se o ficheiro existir mas não puder ser lido, conta como definida (nunca se abre a criação de uma nova por engano). */
function senha_definida(): bool { return is_file(senha_ficheiro()) && filesize(senha_ficheiro()) > 0; }
function senha_certa(string $s): bool {
  $hash = senha_definida() ? trim((string)file_get_contents(senha_ficheiro())) : '';
  return $hash !== '' && password_verify($s, $hash);
}

/** Limita as tentativas de entrada: no máximo 8 erros em 15 minutos por endereço. */
function tentativas(bool $registarErro = false): int {
  $f = dados_dir() . '/painel-tentativas.json';
  $ip = substr(hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '')), 0, 16);
  $d = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
  $agora = time();
  foreach ($d as $k => $l) { $d[$k] = array_values(array_filter($l, fn($t) => $t > $agora - 900)); if (!$d[$k]) unset($d[$k]); }
  if ($registarErro) { $d[$ip][] = $agora; file_put_contents($f, json_encode($d), LOCK_EX); }
  return count($d[$ip] ?? []);
}

function pagina_entrada(string $erro = '', string $info = ''): void {
  header('Content-Type: text/html; charset=utf-8');
  $definida = senha_definida();
  echo '<!doctype html><html lang="pt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Área reservada – Aprendiz</title>'
    . '<style>body{font-family:Arial,Helvetica,sans-serif;margin:0;background:#F6F4EF;color:#1d1d1b}header{background:#0D3A01;color:#fff;padding:18px 20px}header h1{margin:0;font-family:Georgia,serif;font-size:22px}'
    . 'main{max-width:420px;margin:40px auto;padding:0 16px}form{background:#fff;border:1px solid #e2ddd2;border-radius:8px;padding:22px}label{display:block;font-size:14px;margin-bottom:6px;font-weight:bold}'
    . 'input{width:100%;box-sizing:border-box;font-size:16px;padding:10px;border:1px solid #ccc;border-radius:4px}button{margin-top:14px;width:100%;font-size:16px;padding:12px;border:0;border-radius:4px;background:#1B7A2E;color:#fff;font-weight:bold;cursor:pointer}'
    . '.msg{padding:10px 12px;border-radius:6px;margin:0 0 14px;font-size:14px}.erro{background:#FBE4E2;border:1px solid #E5A29C}.ok{background:#E3F1DD;border:1px solid #9CC58A}p{font-size:14px;line-height:1.5}a{color:#0D3A01}</style></head><body>'
    . '<header><h1>Área reservada · Reservas da sala</h1></header><main>';
  if ($erro !== '') echo '<div class="msg erro" role="alert">' . esc($erro) . '</div>';
  if ($info !== '') echo '<div class="msg ok" role="status">' . esc($info) . '</div>';
  if ($definida) {
    echo '<form method="post" action="/painel"><label for="senha">Palavra-passe</label><input id="senha" type="password" name="senha" required autofocus autocomplete="current-password"><button>Entrar</button></form>'
      . '<p>Esqueceu-se da palavra-passe? Por segurança, só pode ser reposta na conta de alojamento do site (Hostinger). Entretanto, pode confirmar e anular reservas pelos botões dos e-mails de pedido de reserva.</p>';
  } else {
    echo '<p><b>A palavra-passe ainda não foi definida.</b></p><p>Abra o painel pelo botão de um e-mail de pedido de reserva e, no fim da página, em <b>Acesso pelo site</b>, escolha a palavra-passe. Depois pode entrar sempre aqui, em <b>aprendiz2021.com/painel</b>.</p>';
  }
  echo '<p><a href="/">← Voltar ao site</a></p></main></body></html>';
}

if ($m === 'GET' && isset($_GET['sair'])) {
  guardar_sessao('', time() - 3600);
  pagina_entrada('', 'Saiu do painel.');
  exit;
}
if (!chave_valida($k)) {
  if ($m === 'POST' && isset($_POST['senha'])) {
    if (tentativas() >= 8) { http_response_code(429); pagina_entrada('Demasiadas tentativas. Aguarde 15 minutos e tente de novo.'); exit; }
    if (senha_certa((string)$_POST['senha'])) {
      guardar_sessao(chave_painel(), time() + 12 * 3600);
      header('Location: /painel', true, 303);
      exit;
    }
    tentativas(true);
    sleep(1);
    http_response_code(401);
    pagina_entrada('Palavra-passe errada.');
    exit;
  }
  pagina_entrada($k !== '' ? 'Ligação inválida ou antiga. Entre com a palavra-passe.' : '');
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
  $msg = ''; $tipoMsg = 'ok'; $alvo = null; $voltarSenha = false;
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
        $id = novo_id(); $nova = null;
        [$msg, $tipoMsg, $nova] = reservas(function (array &$l) use ($id, $data, $ini, $fim, $nota) {
          $c = conflito($l, $data, $ini, $fim);
          if ($c) return ['Esse horário já está ocupado pela reserva de ' . $c['nome'] . " ({$c['inicio']} – {$c['fim']}).", 'erro', null];
          $agora = gmdate('Y-m-d H:i', time() + 3600);
          $r = ['id' => $id, 'estado' => 'pendente', 'tipo' => 'bloqueio', 'data' => $data, 'inicio' => $ini, 'fim' => $fim,
            'nome' => $nota !== '' ? $nota : 'Reserva marcada pela Aprendiz', 'empresa' => '', 'email' => '', 'telefone' => '',
            'data_txt' => '', 'horario' => '', 'valor' => '', 'mensagem' => '', 'criado' => $agora, 'alterado' => $agora];
          $l[] = $r;
          return ['Reserva registada como "por confirmar": ' . data_pt($data) . " das $ini às $fim. Confirme-a aqui ou no e-mail enviado para " . admin_to() . '; só depois fica ocupada no calendário do site.', 'ok', $r];
        });
        if ($nova) {
          $linhas = [['Dia', data_pt($data)], ['Horário', "$ini – $fim"], ['Descrição', $nova['nome']], ['Estado', 'Por confirmar'], ['Origem', 'Marcada na Área reservada do site']];
          [$hb, $tb] = botoes_email($id, 'Confirmar marca o horário como ocupado no calendário do site (ninguém mais o pode reservar). Anular liberta o horário.');
          try {
            enviar_mail(['to' => admin_to(), 'subject' => 'Reserva de sala – ' . data_pt($data) . ", $ini – $fim – " . $nova['nome'],
              'text' => texto_linhas($linhas) . $tb . "\n\n" . RODAPE_TEXTO,
              'html' => tabela('Reserva da sala marcada na Área reservada', $linhas) . $hb . RODAPE_HTML]);
          } catch (Throwable $e) {
            registar('Erro ao enviar e-mail da reserva ' . $id . ': ' . $e->getMessage());
            $msg .= ' (Não foi possível enviar o e-mail; pode confirmar aqui no painel.)';
          }
        }
      }
    } elseif ($acao === 'senha') {
      $s1 = (string)($_POST['senha1'] ?? ''); $s2 = (string)($_POST['senha2'] ?? '');
      $mudar = senha_definida(); // já existe uma: só se troca com a atual
      if ($mudar && tentativas() >= 8) [$msg, $tipoMsg] = ['Demasiadas tentativas. Aguarde 15 minutos e tente de novo.', 'erro'];
      elseif ($mudar && !senha_certa((string)($_POST['senha_atual'] ?? ''))) {
        tentativas(true);
        sleep(1);
        [$msg, $tipoMsg] = ['A palavra-passe atual não está certa. A palavra-passe não foi alterada.', 'erro'];
      }
      elseif (mb_strlen($s1) < 8) [$msg, $tipoMsg] = ['A palavra-passe tem de ter pelo menos 8 caracteres.', 'erro'];
      elseif ($s1 !== $s2) [$msg, $tipoMsg] = ['As duas palavras-passe não são iguais.', 'erro'];
      elseif (file_put_contents(senha_ficheiro(), password_hash($s1, PASSWORD_DEFAULT), LOCK_EX) === false) [$msg, $tipoMsg] = ['Não foi possível guardar a palavra-passe.', 'erro'];
      else { @chmod(senha_ficheiro(), 0600); [$msg, $tipoMsg] = [$mudar ? 'Palavra-passe alterada.' : 'Palavra-passe guardada. A partir de agora pode entrar em aprendiz2021.com/painel.', 'ok']; }
      $id = '';
      $voltarSenha = $mudar && $tipoMsg === 'erro';
    } else {
      [$msg, $tipoMsg] = ['Ação desconhecida.', 'erro'];
    }
  } catch (Throwable $e) {
    registar('Erro no painel de reservas: ' . $e->getMessage());
    [$msg, $tipoMsg] = ['Ocorreu um erro. Tente novamente.', 'erro'];
  }
  $q = ['id' => $id, 'msg' => $msg, 't' => $tipoMsg] + ($voltarSenha ? ['alterar-senha' => '1'] : []);
  header('Location: ' . ($cookieOk ? '/painel?' . http_build_query($q) : '/api/reservas?' . http_build_query(['k' => $k] + $q)) . ($id !== '' ? '#r-' . rawurlencode($id) : ''), true, 303);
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
$senhaDefinida = senha_definida();
$alterarSenha = $senhaDefinida && isset($_GET['alterar-senha']);
$urlPainel = $cookieOk ? '/painel' : '/api/reservas?' . http_build_query(['k' => $k]);
$NOMES = ['pendente' => 'Por confirmar', 'confirmada' => 'Confirmada', 'anulada' => 'Anulada'];

function cartao(array $r, string $k, string $destaque, array $NOMES): string {
  $quando = data_pt($r['data']) . ' · ' . $r['inicio'] . ' – ' . $r['fim'];
  $h = '<article id="r-' . esc($r['id']) . '" class="c ' . esc($r['estado']) . ($r['id'] === $destaque ? ' alvo' : '') . '">';
  $h .= '<div class="top"><strong>' . esc($quando) . '</strong><span class="b">' . esc($NOMES[$r['estado']]) . '</span></div>';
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
  if ($r['estado'] !== 'anulada') $bt .= $form('anular', 'Anular', 'no', "Anular ($quando)? O horário volta a ficar livre" . ($r['tipo'] === 'pedido' ? ' e o cliente recebe um e-mail.' : '.'));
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
  button.nofill{background:#C62828;color:#fff}
  button.ok{background:#1B7A2E}
</style>
</head>
<body>
<header><h1>Reservas da sala de formação</h1><p>Painel interno da Aprendiz · não partilhe esta ligação</p></header>
<main>
<?php if ($msg !== ''): ?><div class="msg <?= $tMsg ?>" role="status"><?= esc($msg) ?></div><?php endif; ?>
<?php if ($alterarSenha): ?>
<h2>Alterar palavra-passe</h2>
<form method="post">
  <fieldset>
    <input type="hidden" name="k" value="<?= esc($k) ?>"><input type="hidden" name="acao" value="senha">
    <label>Palavra-passe atual <input type="password" name="senha_atual" required autofocus autocomplete="current-password"></label><br>
    <label>Nova palavra-passe <input type="password" name="senha1" required minlength="8" autocomplete="new-password"></label>
    <label>Repita a nova <input type="password" name="senha2" required minlength="8" autocomplete="new-password"></label>
    <div class="a"><button class="ok">Alterar palavra-passe</button></div>
    <p class="hint">Pelo menos 8 caracteres. Não use a mesma palavra-passe do e-mail.</p>
  </fieldset>
</form>
<p><a href="<?= esc($urlPainel) ?>">← Voltar às reservas</a></p>
<?php else: ?>
<p class="hint">Só as reservas <b>confirmadas</b> aparecem como ocupados no calendário do site e não podem ser reservados por mais ninguém.</p>
<?= seccao('Pedidos por confirmar', $pend, 'Não há pedidos à espera de confirmação.', $k, $destaque, $NOMES) ?>
<?= seccao('Reservas confirmadas', $conf, 'Ainda não há reservas confirmadas para os próximos dias.', $k, $destaque, $NOMES) ?>

<?= seccao('Histórico (últimos 60 dias e anuladas)', $hist, 'Sem histórico.', $k, $destaque, $NOMES) ?>
<?php if ($senhaDefinida): ?>
<p><a href="<?= esc($urlPainel . ($cookieOk ? '?' : '&') . 'alterar-senha=1') ?>">Alterar palavra-passe</a></p>
<?php else: ?>
<h2 id="r-acesso">Acesso pelo site</h2>
<p class="hint">Pode abrir este painel em qualquer altura em <b>aprendiz2021.com/painel</b> (também há a ligação <b>Área reservada</b> no fundo do site), com uma palavra-passe. <b>Ainda não há palavra-passe: defina-a aqui.</b></p>
<form method="post">
  <fieldset>
    <input type="hidden" name="k" value="<?= esc($k) ?>"><input type="hidden" name="acao" value="senha">
    <label>Nova palavra-passe <input type="password" name="senha1" required minlength="8" autocomplete="new-password"></label>
    <label>Repita <input type="password" name="senha2" required minlength="8" autocomplete="new-password"></label>
    <div class="a"><button class="ok">Guardar palavra-passe</button></div>
    <p class="hint">Pelo menos 8 caracteres. Não use a mesma palavra-passe do e-mail.</p>
  </fieldset>
</form>
<?php endif; ?>
<?php endif; ?>
<?php if ($cookieOk): ?><p><a href="/painel?sair=1">Sair do painel</a></p><?php endif; ?>
</main>
</body>
</html>
