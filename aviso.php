<?php
/** Só MV: avisar o cliente por e-mail do que há de novo na Central MV (posts para aprovar, propostas, resultados atualizados). */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
$u = usuario_atual();
if (!$u) { header('Location: ./'); exit; }
if (!eh_mv($u)) pagina_erro(403, 'Só a equipe da MV envia avisos.');
$p = isset($_GET['p']) ? (string)$_GET['p'] : '';
if ($p === '') {
  // Sem cliente escolhido: lista os clientes com o que há de novo para cada um.
  $lista = [];
  foreach (todos_os_projetos() as $pr) {
    $s = $pr['slug']; $pi = projeto_info($s); if (!empty($pi['autoaprovacao'])) continue;
    $ua = ultimo_aviso($s); $nv = array_values(array_filter(novidades_do_projeto($s), function ($x) { return $x['novo']; }));
    $lista[] = ['slug' => $s, 'nome' => isset($pi['nome']) ? $pi['nome'] : $s, 'ult' => $ua, 'nv' => $nv, 'n' => count(clientes_do_projeto($s))];
  }
  $hero = '<p class="sobre">Só a MV vê esta página</p><h1>Avisar clientes</h1><p class="lead">Escolha o cliente. A Central MV monta o e-mail com o que há de novo para ele.</p>';
  ?><!DOCTYPE html><html lang="pt-BR"><head><?= cabeca_html('Avisar clientes | ' . NOME_PORTAL) ?>
  <style>.lc{list-style:none;margin:0;padding:0;border-top:1px solid var(--linha)}.lc>li{display:flex;gap:20px;align-items:center;flex-wrap:wrap;padding:20px 4px;border-bottom:1px solid var(--linha)}.lc .q{flex:1 1 360px}.lc b{font-size:20px}.lc ul{margin:6px 0 0;padding-left:20px;color:var(--texto2)}</style></head><body>
  <?= topo_mv_html($u, 'avisos', $hero) ?>
  <main class="miolo"><ul class="lc">
  <?php foreach ($lista as $c): ?><li><div class="q"><b><?= h($c['nome']) ?></b>
    <p class="suave" style="margin:2px 0 0"><?= $c['ult'] ? 'Último aviso: ' . h(data_local($c['ult']['enviado_em'], fuso_projeto($c['slug']), 'd/m')) : 'Nenhum aviso enviado ainda' ?> · <?= $c['n'] ? $c['n'] . ($c['n'] > 1 ? ' pessoas do cliente' : ' pessoa do cliente') : 'ninguém do cliente cadastrado' ?></p>
    <?php if ($c['nv']): ?><ul><?php foreach ($c['nv'] as $x): ?><li><?= h($x['texto']) ?></li><?php endforeach; ?></ul><?php else: ?><p class="suave" style="margin:6px 0 0">Nada novo desde o último aviso.</p><?php endif; ?></div>
    <a class="btn <?= $c['nv'] ? 'prim' : '' ?>" href="aviso.php?p=<?= h(rawurlencode($c['slug'])) ?>">Montar o aviso</a></li><?php endforeach; ?>
  </ul></main><?= rodape_html('MV Marketing', '') ?></body></html><?php
  exit;
}
if (!pode_ver($u, $p)) pagina_erro(404, 'Projeto não encontrado.');
$info = projeto_info($p);
$nome = isset($info['nome']) ? $info['nome'] : $p;
$fuso = fuso_projeto($p);

$novidades = novidades_do_projeto($p);
$ult = ultimo_aviso($p);
$clientes = clientes_do_projeto($p);
$comEmail = array_values(array_filter($clientes, function ($c) { return filter_var(trim((string)$c['email']), FILTER_VALIDATE_EMAIL); }));
$urlInicio = url_portal() . 'inicio.php?p=' . rawurlencode($p);

function corpo_aviso($c, $nomeP, $itens, $recado, $url) {
  $linhas = array_map(function ($t) use ($c) { return $c['nivel'] === 'aprovador' ? $t : str_replace('a sua aprovação', 'aprovação', $t); }, $itens);
  $corpo = 'Olá, ' . primeiro_nome($c) . ".\n\nTemos novidades para a $nomeP na Central MV:\n\n• " . implode("\n• ", $linhas) . "\n\n";
  if ($recado !== '') $corpo .= $recado . "\n\n";
  $corpo .= "Abrir a Central MV: $url\n\n" . rodape_email();
  return $corpo;
}
function assunto_aviso($c, $nomeP) { return primeiro_nome($c) . ", novidades da $nomeP na Central MV"; }

$msg = isset($_SESSION['av_msg']) ? $_SESSION['av_msg'] : null; unset($_SESSION['av_msg']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $volta = function ($tipo, $t) use ($p) { $_SESSION['av_msg'] = [$tipo, $t]; header('Location: aviso.php?p=' . rawurlencode($p), true, 303); exit; };
  if (!csrf_ok(isset($_POST['csrf']) ? $_POST['csrf'] : '')) $volta('erro', 'Esta página ficou aberta por muito tempo. Tente de novo agora.');
  if (!smtp_configurado()) $volta('erro', 'O envio de e-mail não está configurado no config.php (SMTP).');
  $ids = isset($_POST['itens']) && is_array($_POST['itens']) ? $_POST['itens'] : [];
  $itens = []; foreach ($novidades as $nv) if (in_array($nv['id'], $ids, true)) $itens[] = $nv['texto'];
  $recado = trim(mb_substr(isset($_POST['recado']) ? (string)$_POST['recado'] : '', 0, 600));
  if (!$itens && $recado === '') $volta('erro', 'Marque pelo menos uma novidade ou escreva um recado.');
  $para = isset($_POST['para']) && is_array($_POST['para']) ? array_map('intval', $_POST['para']) : [];
  $dest = array_values(array_filter($comEmail, function ($c) use ($para) { return in_array((int)$c['id'], $para, true); }));
  if (!$dest) $volta('erro', 'Escolha quem vai receber o aviso.');
  if (!$itens) $itens = ['Um recado da equipe da MV'];
  $ok = []; $falha = [];
  foreach ($dest as $c) {
    if (enviar_email(trim($c['email']), assunto_aviso($c, $nome), corpo_aviso($c, $nome, $itens, $recado, $urlInicio))) $ok[] = $c['nome']; else $falha[] = $c['nome'];
  }
  if ($ok) db()->prepare('INSERT INTO portal_avisos (projeto, enviado_em, por, para, resumo) VALUES (?, ?, ?, ?, ?)')
    ->execute([$p, gmdate('c'), $u['nome'], implode(', ', $ok), implode(' · ', $itens) . ($recado !== '' ? ' · Recado: ' . $recado : '')]);
  if ($falha && !$ok) $volta('erro', 'O e-mail não saiu para ninguém. Confira o SMTP no config.php.');
  $volta($falha ? 'erro' : 'ok', 'Aviso enviado para ' . implode(', ', $ok) . '.' . ($falha ? ' Não saiu para: ' . implode(', ', $falha) . '.' : ''));
}

$st = db()->prepare('SELECT * FROM portal_avisos WHERE projeto = ? ORDER BY id DESC LIMIT 6');
$st->execute([$p]); $hist = $st->fetchAll(PDO::FETCH_ASSOC);
$ult = $hist ? $hist[0] : null;
$hero = '<p class="sobre"><a href="aviso.php" style="color:inherit">← Todos os clientes</a></p><h1>Avisar ' . h($nome) . '</h1><p class="lead">Um e-mail com o que há de novo para a ' . h($nome) . ' na Central MV. ' . ($ult ? 'Último aviso: ' . h(data_local($ult['enviado_em'], $fuso, 'd/m \à\s H:i')) . '.' : 'Nenhum aviso enviado ainda.') . '</p>';
?><!DOCTYPE html>
<html lang="pt-BR"><head><?= cabeca_html("Avisar o cliente | $nome · " . NOME_PORTAL) ?>
<style>
.av{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:clamp(24px,4vw,56px);align-items:start}
@media(max-width:900px){.av{grid-template-columns:1fr}}
.av h2{font-size:20px;margin:0 0 6px}
.av fieldset{border:0;padding:0;margin:0 0 28px}
.av legend{font-weight:700;font-size:20px;margin-bottom:8px;padding:0}
.av .check{padding:10px 0;border-bottom:1px solid var(--linha);margin:0;align-items:flex-start}
.av .check small{display:block;color:var(--suave);font-size:14px}
.previa{white-space:pre-wrap;font-size:16px;line-height:1.6;background:#fff;border-radius:var(--raio);padding:22px 24px;box-shadow:var(--sombra)}
.previa .ass{display:block;font-weight:700;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid var(--linha)}
.hist{list-style:none;margin:0;padding:0}.hist li{padding:12px 0;border-bottom:1px solid var(--linha);font-size:15px}.hist b{display:block}
</style></head>
<body>
<?= topo_mv_html($u, 'avisos', $hero) ?>
<main class="miolo">
  <?php if ($msg): ?><div class="aviso <?= $msg[0] === 'ok' ? 'ok' : 'erro' ?>" role="status"><?= h($msg[1]) ?></div><?php endif; ?>
  <?php if (!smtp_configurado()): ?><div class="aviso erro">O envio de e-mail não está configurado (SMTP no config.php). Dá para montar o aviso, mas ele não vai sair.</div><?php endif; ?>
  <form method="post" class="av" id="form-aviso">
    <?= csrf_campo() ?>
    <div>
      <fieldset>
        <legend>O que vai no aviso</legend>
        <?php if (!$novidades): ?><p class="suave">Nada novo desde o último aviso. Se quiser, escreva um recado abaixo.</p><?php endif; ?>
        <?php foreach ($novidades as $nv): ?>
          <label class="check"><input type="checkbox" name="itens[]" value="<?= h($nv['id']) ?>" data-txt="<?= h($nv['texto']) ?>" <?= $nv['novo'] ? 'checked' : '' ?>> <span><?= h($nv['texto']) ?><?php if (!$nv['novo']): ?><small><?= $ult ? 'Já estava no último aviso' : 'Marque se quiser incluir' ?></small><?php endif; ?></span></label>
        <?php endforeach; ?>
        <label class="campo" for="recado">Recado da MV <span class="suave">(opcional)</span></label>
        <textarea id="recado" name="recado" rows="3" maxlength="600" placeholder="Ex.: Os posts de Natal precisam de aprovação até sexta para entrar no ar a tempo."></textarea>
      </fieldset>
      <fieldset>
        <legend>Quem recebe</legend>
        <?php if (!$clientes): ?><p class="suave">Ninguém do cliente tem acesso a este projeto ainda. Cadastre em <a href="usuarios.php">Usuários</a>.</p><?php endif; ?>
        <?php foreach ($clientes as $c): $tem = filter_var(trim((string)$c['email']), FILTER_VALIDATE_EMAIL); ?>
          <label class="check"><input type="checkbox" name="para[]" value="<?= (int)$c['id'] ?>" data-nome="<?= h(primeiro_nome($c)) ?>" data-nivel="<?= h($c['nivel']) ?>" <?= $tem ? 'checked' : 'disabled' ?>> <span><?= h($c['nome']) ?><small><?= $tem ? h($c['email']) . ' · ' . ($c['nivel'] === 'aprovador' ? 'aprova' : 'só acompanha') : 'Sem e-mail cadastrado: cadastre em Usuários' ?></small></span></label>
        <?php endforeach; ?>
      </fieldset>
      <div class="acoes"><button type="button" class="btn prim grande" id="enviar">Enviar aviso</button><span class="dica" id="dica-envio" aria-live="polite"></span></div>
    </div>
    <div>
      <h2>Como vai chegar</h2>
      <p class="suave" style="margin:0 0 12px">Cada pessoa recebe com o próprio nome.</p>
      <div class="previa" id="previa" aria-live="polite"></div>
      <?php if ($hist): ?>
      <h2 style="margin-top:32px">Avisos enviados</h2>
      <ul class="hist"><?php foreach ($hist as $hh): ?><li><b><?= h(data_local($hh['enviado_em'], $fuso, 'd/m/Y H:i')) ?> · por <?= h($hh['por']) ?></b>Para <?= h($hh['para']) ?><br><span class="suave"><?= h($hh['resumo']) ?></span></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </div>
  </form>
</main>
<?= rodape_html('MV Marketing · ' . $nome, isset($info['periodo']) ? $info['periodo'] : '') ?>
<script>
{
const NOME=<?= js($nome) ?>,URL=<?= js($urlInicio) ?>,ZAP=' ou nos chamar no WhatsApp';
const $=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
let conf=false;
function previa(){
  const itens=$$('input[name="itens[]"]:checked').map(i=>i.dataset.txt),rec=$('#recado').value.trim(),quem=$$('input[name="para[]"]:checked');
  const p=quem[0],nome=p?p.dataset.nome:'Nome',ap=!p||p.dataset.nivel==='aprovador';
  const li=(itens.length?itens:(rec?['Um recado da equipe da MV']:[])).map(t=>'• '+(ap?t:t.replace('a sua aprovação','aprovação')));
  const ass=nome+', novidades da '+NOME+' na Central MV';
  const corpo='Olá, '+nome+'.\n\nTemos novidades para a '+NOME+' na Central MV:\n\n'+(li.join('\n')||'(marque uma novidade ou escreva um recado)')+'\n\n'+(rec?rec+'\n\n':'')+'Abrir a Central MV: '+URL+'\n\nQualquer dúvida, é só responder este e-mail'+ZAP+'.\n\nEquipe MV Marketing';
  const box=$('#previa');box.textContent='';const a=document.createElement('span');a.className='ass';a.textContent='Assunto: '+ass;box.append(a,document.createTextNode(corpo));
  conf=false;$('#enviar').textContent='Enviar aviso';$('#dica-envio').textContent='';
}
document.addEventListener('input',previa);document.addEventListener('change',previa);previa();
$('#enviar').addEventListener('click',()=>{const n=$$('input[name="para[]"]:checked').length;
  if(!n){$('#dica-envio').textContent='Escolha quem vai receber.';return}
  if(!$$('input[name="itens[]"]:checked').length&&!$('#recado').value.trim()){$('#dica-envio').textContent='Marque uma novidade ou escreva um recado.';return}
  if(!conf){conf=true;$('#enviar').textContent='Confirmar: enviar para '+n+(n>1?' pessoas':' pessoa');$('#dica-envio').textContent='Confira a prévia ao lado e clique de novo.';return}
  $('#enviar').disabled=true;$('#enviar').textContent='Enviando…';$('#form-aviso').submit()});
}
</script>
</body></html>
