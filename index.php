<?php
/** Entrada do portal: login; para o cliente, os projetos dele; para a MV, o "Hoje" (fila de trabalho). */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_ok(isset($_POST['csrf']) ? $_POST['csrf'] : '')) $erro = 'Esta página ficou aberta por muito tempo. Tente de novo agora.';
  else {
    $r = tentar_login(isset($_POST['login']) ? (string)$_POST['login'] : '', isset($_POST['senha']) ? (string)$_POST['senha'] : '');
    if ($r === true) { header('Location: ./', true, 303); exit; }
    $erro = $r;
  }
}

$u = usuario_atual();

/* ---------- Login ---------- */
if (!$u): ?><!DOCTYPE html>
<html lang="pt-BR"><head><?= cabeca_html(NOME_PORTAL . ' | MV Marketing') ?></head>
<body class="tela-centro">
<form class="caixa" method="post" autocomplete="on">
  <img class="logo" src="assets/logo-mv.png" alt="MV Marketing">
  <p class="olho">Central MV</p>
  <h1>Entrar</h1>
  <p class="suave" style="margin:4px 0 0">Tudo o que a MV faz pela sua marca, num lugar só.</p>
  <?php if ($erro): ?><div class="aviso erro" role="alert" style="margin-top:14px"><?= h($erro) ?></div><?php endif; ?>
  <?= csrf_campo() ?>
  <label class="campo" for="login">Usuário</label>
  <p class="dica" id="dica-login" style="margin:2px 0 6px">Está no e-mail que a MV enviou, na linha “Seu usuário”.</p>
  <input id="login" name="login" aria-describedby="dica-login" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus value="<?= h(isset($_POST['login']) ? $_POST['login'] : '') ?>">
  <label class="campo" for="senha">Senha</label>
  <input id="senha" name="senha" type="password" autocomplete="current-password" required>
  <label class="check" style="margin-top:12px"><input type="checkbox" id="ver"> Mostrar a senha</label>
  <button class="btn prim grande" type="submit">Entrar</button>
  <p class="dica" style="margin-top:18px">Esqueceu a senha? Peça à equipe da MV um link para criar uma nova.</p>
</form>
<script>document.getElementById('ver').addEventListener('change',e=>{document.getElementById('senha').type=e.target.checked?'text':'password'})</script>
</body></html>
<?php exit; endif;

/* ---------- Cliente ---------- */
if (!eh_mv($u)) {
  $projs = projetos_do_usuario($u);
  if (count($projs) === 1 && empty($_GET['todos'])) { header('Location: ' . url_inicio($projs[0]['slug'])); exit; }
  ?><!DOCTYPE html>
<html lang="pt-BR"><head><?= cabeca_html('Seus projetos | MV Marketing') ?></head>
<body>
<header class="topo bg-parcial"><nav class="topo-nav"><a class="marca" href="./"><img src="assets/logo-mv.png" alt="MV Marketing"></a><div class="abas"></div><?= menu_usuario_html($u) ?></nav>
<div class="hero"><p class="sobre">Central MV</p><h1>Olá, <?= h(primeiro_nome($u)) ?>.</h1><p class="lead">Escolha o projeto que você quer abrir.</p></div></header>
<main class="miolo">
  <?php if (!$projs): ?><div class="aviso">Ainda não há projeto liberado para o seu usuário. Fale com a equipe da MV.</div><?php endif; ?>
  <div class="grade" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr))">
  <?php foreach ($projs as $p): $rev = estado_revisoes($p['slug']); $n = array_sum(pendencias($p['slug'], $rev)); ?>
    <a class="cartao" href="<?= h(url_inicio($p['slug'])) ?>" style="text-decoration:none;color:inherit;display:flex;flex-direction:column;gap:6px">
      <?php $lg = logo_url($p['slug']); if ($lg): ?><img class="logo-cli" src="<?= h($lg) ?>" alt=""><?php endif; ?>
      <b style="font-size:21px"><?= h(isset($p['nome']) ? $p['nome'] : $p['slug']) ?></b>
      <span class="suave pequeno"><?= h(isset($p['periodo']) ? $p['periodo'] : '') ?></span>
      <span style="margin-top:10px"><?= $n ? '<span class="st aguardando">' . $n . ' esperando você</span>' : '<span class="st aprovado">Tudo em dia</span>' ?></span>
    </a>
  <?php endforeach; ?>
  </div>
</main>
</body></html>
<?php exit; }

/* ---------- MV: Hoje ---------- */
$fila = [];        // [urgencia, titulo, detalhe, url, rotulo do botão, botão principal?]
$cartoes = [];
$atividade = [];
$totCliente = 0; $totAjustes = 0;

foreach (todos_os_projetos() as $pr) {
  $s = $pr['slug'];
  $nome = isset($pr['nome']) ? $pr['nome'] : $s;
  $hoje = hoje_projeto($s);
  $fuso = fuso_projeto($s);
  $rev = estado_revisoes($s);
  $posts = posts_do_projeto($s);
  $mp = modulo_por_tipo($s, 'posts');
  $urlP = $mp ? url_modulo($s, $mp) : 'painel.php?p=' . rawurlencode($s);
  $c = ['cliente' => 0, 'mv' => 0, 'ok' => 0];
  $quem = !empty($pr['autoaprovacao']) ? 'ninguém aprovou ainda' : 'o cliente não aprovou';
  $titulos = [];
  $prox = null;
  foreach ($posts as $r) {
    $titulos[$r['id']] = $r['title'];
    $k = status_post($r, $rev);
    $ate = dias_entre($hoje, $r['date']);
    $link = $urlP . '#' . rawurlencode($r['id']);
    if ($k === 'aguardando') { $c['cliente']++; if ($ate <= 3 && $ate >= -7) $fila[] = [2, ($ate < 0 ? "Passou da data e $quem" : ($ate === 0 ? "Vai ao ar hoje e $quem" : ($ate === 1 ? "Vai ao ar amanhã e $quem" : "Vai ao ar em $ate dias e $quem"))), "$nome · “{$r['title']}” · " . ddmm_iso($r['date']) . ($ate < 0 ? (empty($pr['autoaprovacao']) ? ' · cobre o cliente ou mude a data' : ' · aprove ou mude a data') : ''), $link, 'Abrir post', false]; }
    elseif ($k === 'interno') { $c['mv']++; $fila[] = [1, 'Revisão interna: “' . $r['title'] . '”', "$nome · post de " . ddmm_iso($r['date']) . ' · o cliente ainda não vê', $link, 'Revisar', true]; }
    elseif ($k === 'interno_ajuste') { $c['mv']++; $fila[] = [1, 'Ajuste interno pedido em “' . $r['title'] . '”', $nome . ' · ' . (isset($rev[$r['id']]['interno']['by']) ? 'pedido por ' . $rev[$r['id']]['interno']['by'] : ''), $link, 'Ver o pedido', true]; }
    elseif ($k === 'ajuste') { $c['mv']++; $totAjustes++; $fila[] = [1, 'Ajuste pedido em “' . $r['title'] . '”', "$nome · post de " . ddmm_iso($r['date']), $link, 'Ver o pedido', true]; }
    elseif ($k === 'aprovado') { $c['ok']++; if ($ate <= 2) $fila[] = [2, 'Aprovado, falta programar', "$nome · “{$r['title']}” · " . ddmm_iso($r['date']), $link, 'Marcar programado', false]; }
    elseif ($k === 'programado') { $c['ok']++; if ($ate < 0 && $ate >= -14) $fila[] = [3, 'Já passou da data: o post foi publicado?', "$nome · “{$r['title']}” · se saiu, marque como publicado", $link, 'Marcar publicado', false]; }
    if ($r['date'] >= $hoje && $k !== 'publicado' && !$prox) $prox = $r + ['_k' => $k];
    // legenda editada pelo cliente e ainda não vista
    if (isset($rev[$r['id']]['texto']) && $rev[$r['id']]['texto']['v'] !== null && !(isset($rev[$r['id']]['texto_visto']) && $rev[$r['id']]['texto_visto']['rid'] > $rev[$r['id']]['texto']['rid'])) {
      $c['mv']++;
      $fila[] = [1, 'O cliente editou a legenda de “' . $r['title'] . '”', $nome . ' · ' . data_local($rev[$r['id']]['texto']['at'], $fuso, 'd/m H:i'), 'feedbacks.php?p=' . rawurlencode($s), 'Revisar', true];
    }
  }
  foreach (itens_plano($s) as $it) {
    $titulos[$it['id']] = $it['titulo'];
    $o = isset($rev[$it['id']]['plano']) ? $rev[$it['id']]['plano'] : [];
    $st = isset($o['s']) ? $o['s'] : 'pendente';
    $m = modulo_do_projeto($s, $it['modulo']);
    $url = $m ? url_modulo($s, $m) : '#';
    if ($st === 'ajuste') { $c['mv']++; $totAjustes++; $fila[] = [1, 'Ajuste pedido: ' . $it['titulo'], $nome . ' · ' . $it['rotulo'], $url, 'Ver o pedido', true]; }
    elseif ($st === 'pendente') {
      $c['cliente']++;
      $desde = !empty($o['at']) ? substr(data_local($o['at'], $fuso, 'Y-m-d'), 0, 10) : ($it['_arquivo_mtime'] ? date('Y-m-d', $it['_arquivo_mtime']) : $hoje);
      $d = dias_entre($desde, $hoje);
      if ($d >= 3) $fila[] = [3, $it['rotulo'] . " esperando o cliente há $d dias", $nome . ' · ' . $it['titulo'] . ' · desde ' . ddmm_iso($desde), $url, 'Abrir', false];
    } else $c['ok']++;
  }
  // páginas de resultado paradas há mais de 14 dias
  foreach (modulos_do_projeto($s, $u) as $m) {
    if ($m['tipo'] !== 'pagina') continue;
    $arq = arquivo_pagina($s, $m);
    if (!$arq) continue;
    $d = (int)floor((time() - filemtime($arq)) / 86400);
    if ($d > 14) $fila[] = [4, '“' . (isset($m['titulo']) ? $m['titulo'] : $m['id']) . "” sem atualizar há $d dias", $nome . ' · arquivo de ' . date('d/m', filemtime($arq)), url_modulo($s, $m), 'Abrir', false];
  }
  $totCliente += $c['cliente'];
  $cartoes[] = ['slug' => $s, 'nome' => $nome, 'periodo' => isset($pr['periodo']) ? $pr['periodo'] : '', 'c' => $c, 'prox' => $prox, 'url' => url_inicio($s), 'urlP' => $urlP];
  foreach (array_slice(historico($s), -12) as $l) {
    if (in_array($l['campo'], ['texto_visto'], true)) continue;
    $atividade[] = ['at' => $l['criado_em'], 'fuso' => $fuso, 'nome' => $nome, 'quem' => $l['nome'], 'campo' => $l['campo'], 'status' => $l['status'], 'titulo' => isset($titulos[$l['post']]) ? $titulos[$l['post']] : $l['post']];
  }
}
usort($fila, function ($a, $b) { return $a[0] - $b[0]; });
usort($atividade, function ($a, $b) { return strcmp($b['at'], $a['at']); });
$atividade = array_slice($atividade, 0, 8);

function frase_atividade($a) {
  $t = '“' . $a['titulo'] . '”';
  $parte = $a['campo'] === 'arte' ? 'a arte de ' : ($a['campo'] === 'legenda' ? 'a legenda de ' : '');
  switch ($a['campo']) {
    case 'texto': return 'editou a legenda de ' . $t;
    case 'data': return 'mudou a data de ' . $t;
    case 'interno': return ($a['status'] === 'liberado' ? 'liberou para o cliente: ' : ($a['status'] === 'ajuste' ? 'pediu ajuste interno em ' : 'mandou para revisão interna: ')) . $t;
    case 'publicacao': return ($a['status'] === 'publicado' ? 'marcou como publicado: ' : ($a['status'] === 'programado' ? 'marcou como programado: ' : 'tirou da programação: ')) . $t;
  }
  if ($a['status'] === 'aprovado') return 'aprovou ' . $parte . $t;
  if ($a['status'] === 'ajuste') return 'pediu ajuste n' . ($a['campo'] === 'arte' ? 'a arte de ' : ($a['campo'] === 'legenda' ? 'a legenda de ' : 'o item ')) . $t;
  if ($a['status'] === 'pendente') return 'devolveu para aprovação ' . $parte . $t;
  return 'atualizou ' . $t;
}

$n = count($fila);
$dataHoje = DIAS_LONGOS[(int)date('w')] . ', ' . (int)date('j') . ' de ' . MESES[(int)date('n') - 1];
$titulo = $n ? ($n === 1 ? '1 tarefa para a MV hoje.' : "$n tarefas para a MV hoje.") : 'Nenhuma tarefa para a MV hoje.';
$lead = ($totAjustes ? ($totAjustes === 1 ? '1 ajuste pedido pelos clientes.' : "$totAjustes ajustes pedidos pelos clientes.") : 'Nenhum ajuste pedido pelos clientes.') . ' '
  . ($totCliente ? ($totCliente === 1 ? '1 item está com os clientes, esperando aprovação.' : "$totCliente itens estão com os clientes, esperando aprovação.") : 'Nada esperando aprovação dos clientes.');
$hero = '<p class="sobre">' . h(ucfirst($dataHoje)) . '</p><h1>' . h($titulo) . '</h1><p class="lead">' . h($lead) . '</p>';
$mostrar = isset($_GET['fila']) ? $fila : array_slice($fila, 0, 8);
?><!DOCTYPE html>
<html lang="pt-BR"><head><?= cabeca_html('Hoje | ' . NOME_PORTAL) ?>
<style>
.hoje{display:flex;flex-wrap:wrap;gap:48px;align-items:flex-start}
.hoje>section{flex:999 1 560px}.hoje>aside{flex:1 1 360px}
.fila{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:12px}
.fila li{display:flex;gap:20px;align-items:center;flex-wrap:wrap;padding:20px 24px}
.fila .n{font-size:32px;font-weight:700;color:var(--ameixa);width:44px;font-variant-numeric:tabular-nums}
.fila li:first-child .n{color:var(--rosa)}
.fila .o{flex:1 1 300px}.fila .o p{margin:0}.fila .o .t{font-weight:600;font-size:18px}
.ativ{display:grid;grid-template-columns:110px minmax(0,1fr);gap:16px;padding:14px 0;border-top:1px solid var(--linha);font-size:16px}
.ativ:last-child{border-bottom:1px solid var(--linha)}
.ativ time{color:var(--suave);font-variant-numeric:tabular-nums}
.nums3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:18px 0}
.nums3 b{display:block;font-size:30px;font-weight:700;line-height:1.1}.nums3 span{font-size:14px;color:var(--suave)}
.prox{margin:0 0 18px;font-size:15px;color:var(--texto2);padding:12px 14px;background:var(--fundo);border-radius:10px}
</style></head>
<body>
<?= topo_mv_html($u, 'hoje', $hero) ?>
<main class="miolo hoje">
  <section aria-labelledby="fila">
    <h2 id="fila" class="t">Sua fila</h2>
    <p class="suave" style="margin:4px 0 20px">O mais urgente vem primeiro. Quando a tarefa é feita, ela sai daqui sozinha.</p>
    <?php if (!$fila): ?><div class="cartao"><b>Tudo em dia.</b> <span class="suave">Nenhum ajuste pedido, nenhum post perto da data sem aprovação.</span></div><?php endif; ?>
    <ol class="fila">
      <?php foreach ($mostrar as $i => $f): ?>
      <li class="cartao"><span class="n"><?= $i + 1 ?></span>
        <div class="o"><p class="t"><?= h($f[1]) ?></p><p class="suave"><?= h($f[2]) ?></p></div>
        <a class="btn <?= $f[5] ? 'prim' : '' ?>" href="<?= h($f[3]) ?>"><?= h($f[4]) ?></a></li>
      <?php endforeach; ?>
    </ol>
    <?php if (count($fila) > count($mostrar)): ?><p><a href="?fila=todos">Ver os <?= count($fila) ?> itens da fila →</a></p><?php endif; ?>

    <h2 class="t" style="font-size:20px;margin:44px 0 14px">Atividade recente</h2>
    <?php if (!$atividade): ?><p class="suave">Nenhuma resposta dos clientes ainda. Quando alguém aprovar ou pedir ajuste, aparece aqui.</p><?php endif; ?>
    <div><?php foreach ($atividade as $a): ?>
      <div class="ativ"><time datetime="<?= h($a['at']) ?>"><?= h(data_local($a['at'], $a['fuso'], 'd/m H:i')) ?></time>
        <span><b><?= h($a['quem']) ?></b> <?= h(frase_atividade($a)) ?> · <?= h($a['nome']) ?></span></div>
    <?php endforeach; ?></div>
  </section>

  <aside aria-labelledby="cli">
    <h2 id="cli" class="t" style="margin-bottom:16px">Clientes</h2>
    <?php if (!$cartoes): ?><p class="suave">Nenhum projeto na pasta de projetos.</p><?php endif; ?>
    <?php foreach ($cartoes as $k): ?>
    <article class="cartao" style="margin-bottom:14px">
      <?php $lg = logo_url($k['slug']); if ($lg): ?><img class="logo-cli" src="<?= h($lg) ?>" alt=""><?php endif; ?>
      <h3 style="margin:0;font-size:20px"><?= h($k['nome']) ?></h3>
      <?php if ($k['periodo']): ?><p class="suave pequeno" style="margin:2px 0 0"><?= h($k['periodo']) ?></p><?php endif; ?>
      <div class="nums3">
        <div><b><?= $k['c']['cliente'] ?></b><span style="color:var(--ameixa)">com o cliente</span></div>
        <div><b><?= $k['c']['mv'] ?></b><span<?= $k['c']['mv'] ? ' style="color:var(--aj-tx)"' : '' ?>>com a MV</span></div>
        <div><b><?= $k['c']['ok'] ?></b><span<?= $k['c']['ok'] ? ' style="color:var(--ok-tx)"' : '' ?>>aprovados</span></div>
      </div>
      <?php if ($k['prox']): $pp = $k['prox']; $t = strtotime($pp['date'] . ' 12:00'); ?>
      <p class="prox">Próximo post: <b><?= h(DIAS_CURTOS[(int)date('w', $t)] . ', ' . date('d/m', $t)) ?></b> · “<?= h($pp['title']) ?>” · <?= h(mb_strtolower(rotulo_status($pp['_k'], true))) ?></p>
      <?php endif; ?>
      <div class="acoes"><a href="<?= h($k['url']) ?>">Abrir o projeto →</a><a href="<?= h($k['urlP'] . '&v=agenda') ?>">Calendário</a><a href="aviso.php?p=<?= h(rawurlencode($k['slug'])) ?>">Avisar o cliente</a></div>
      <?php $ua = ultimo_aviso($k['slug']); ?><p class="suave pequeno" style="margin:8px 0 0"><?= $ua ? 'Último aviso ao cliente: ' . h(data_local($ua['enviado_em'], fuso_projeto($k['slug']), 'd/m')) : 'Nenhum aviso enviado ao cliente ainda.' ?></p>
    </article>
    <?php endforeach; ?>
  </aside>
</main>
</body></html>
