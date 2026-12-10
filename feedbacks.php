<?php
/** Área interna da MV: todos os feedbacks de todos os clientes num lugar só. Nada é apagado: registro errado é arquivado. */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
$u = usuario_atual();
if (!$u) { header('Location: ./'); exit; }
if (!eh_mv($u)) pagina_erro(403, 'Acesso restrito à equipe MV.');

$fp = isset($_GET['p']) ? (string)$_GET['p'] : '';
$fs = isset($_GET['s']) ? (string)$_GET['s'] : 'abertos';   // abertos | ajuste | aprovado | todos
$fv = isset($_GET['v']) ? (string)$_GET['v'] : 'atual';     // atual | historico
$projs = projetos_do_usuario($u);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $acao = isset($_POST['acao']) ? (string)$_POST['acao'] : '';
  $pp = isset($_POST['projeto']) ? (string)$_POST['projeto'] : '';
  $post = isset($_POST['post']) ? (string)$_POST['post'] : '';
  $campo = isset($_POST['campo']) ? (string)$_POST['campo'] : '';
  $rid = isset($_POST['rid']) ? (int)$_POST['rid'] : 0;
  $msg = 'Não foi possível. Recarregue a página e tente de novo.';
  if (csrf_ok(isset($_POST['csrf']) ? $_POST['csrf'] : '') && in_array($pp, array_column($projs, 'slug'), true)) {
    if ($acao === 'feito' && $campo === 'interno') {
      gravar_revisao($pp, $post, 'interno', 'liberado', 'Ajuste interno feito', null, $u);
      $msg = 'Ajuste interno feito. O post foi liberado para o cliente.';
    } elseif ($acao === 'feito' && in_array($campo, ['arte', 'legenda', 'plano'], true)) {
      gravar_revisao($pp, $post, $campo, 'pendente', 'Ajuste feito pela MV', null, $u);
      $msg = 'Ajuste marcado como feito. O item voltou para o cliente aprovar.';
    } elseif ($acao === 'visto') {
      gravar_revisao($pp, $post, 'texto_visto', 'visto', '', null, $u);
      $msg = 'Legenda editada marcada como vista.';
    } elseif ($acao === 'arquivar' && $rid) {
      $st = db()->prepare('SELECT id FROM portal_revisoes WHERE id = ? AND projeto = ?');
      $st->execute([$rid, $pp]);
      if ($st->fetchColumn()) {
        db()->prepare('DELETE FROM portal_arquivados WHERE revisao_id = ?')->execute([$rid]);
        db()->prepare('INSERT INTO portal_arquivados (revisao_id, usuario, criado_em) VALUES (?,?,?)')->execute([$rid, $u['login'], agora_iso()]);
        $msg = 'Registro arquivado. O item voltou ao que era antes dele. Ele continua no histórico completo, e dá para restaurar.';
      } else $msg = 'Esse registro não existe.';
    } elseif ($acao === 'restaurar' && $rid) {
      $st = db()->prepare('SELECT id FROM portal_revisoes WHERE id = ? AND projeto = ?');
      $st->execute([$rid, $pp]);
      if ($st->fetchColumn()) db()->prepare('DELETE FROM portal_arquivados WHERE revisao_id = ?')->execute([$rid]);
      $msg = 'Registro restaurado.';
    }
  }
  $_SESSION['fb_msg'] = $msg;
  $volta = 'feedbacks.php' . (isset($_POST['volta']) && strpos((string)$_POST['volta'], '?') === 0 ? (string)$_POST['volta'] : '');
  header('Location: ' . $volta, true, 303); exit;
}
$flash = isset($_SESSION['fb_msg']) ? $_SESSION['fb_msg'] : ''; unset($_SESSION['fb_msg']);
$nomes = []; foreach ($projs as $pr) $nomes[$pr['slug']] = isset($pr['nome']) ? $pr['nome'] : $pr['slug'];

// Títulos dos itens e o link para abri-los
$itens = [];
foreach ($projs as $pr) {
  $s = $pr['slug'];
  $mPosts = modulo_por_tipo($s, 'posts');
  foreach (posts_do_projeto($s) as $r) {
    $itens[$s][$r['id']] = ['titulo' => $r['title'], 'quando' => ddmm_iso($r['date']), 'tipo' => isset($r['fmt']) ? $r['fmt'] : '',
      'url' => ($mPosts ? url_modulo($s, $mPosts) : 'painel.php?p=' . rawurlencode($s)) . '#' . rawurlencode($r['id']), 'kind' => isset($r['kind']) ? $r['kind'] : ''];
  }
  foreach (itens_plano($s) as $it) {
    $m = modulo_do_projeto($s, $it['modulo']);
    $itens[$s][$it['id']] = ['titulo' => $it['titulo'], 'quando' => '', 'tipo' => $it['rotulo'], 'url' => $m ? url_modulo($s, $m) : '#', 'kind' => 'plano'];
  }
}

$CAMPO = ['arte' => 'Arte / vídeo', 'legenda' => 'Legenda', 'texto' => 'Legenda editada', 'plano' => 'Aprovação', 'publicacao' => 'Publicação', 'data' => 'Data de postagem', 'interno' => 'Revisão interna'];
$LBL = ['aprovado' => 'Aprovado', 'ajuste' => 'Ajuste pedido', 'pendente' => 'Pendente', 'nao' => 'Não programado', 'programado' => 'Programado', 'publicado' => 'Publicado', 'data' => 'Data alterada', 'revisao' => 'Em revisão interna', 'liberado' => 'Liberado ao cliente'];
$CLS = ['aprovado' => 'aprovado', 'ajuste' => 'ajuste', 'pendente' => 'aguardando', 'programado' => 'programado', 'publicado' => 'publicado', 'revisao' => 'interno', 'liberado' => 'aprovado'];

$linhas = [];
foreach ($projs as $pr) {
  $s = $pr['slug'];
  if ($fp !== '' && $fp !== $s) continue;
  if ($fv === 'historico') {
    foreach (historico($s, true) as $l) {
      if ($l['campo'] === 'texto_visto') continue;
      $linhas[] = ['p' => $s, 'id' => $l['post'], 'campo' => $l['campo'], 'status' => $l['campo'] === 'texto' ? 'texto' : $l['status'], 'nota' => $l['nota'], 'valor' => $l['texto'], 'by' => $l['nome'], 'at' => $l['criado_em'], 'rid' => (int)$l['id'], 'atual' => false, 'arq' => $l['arquivado'] !== null];
    }
  } else {
    foreach (estado_revisoes($s) as $id => $campos) {
      foreach ($campos as $campo => $o) {
        if ($campo === 'texto_visto') continue;
        if ($campo === 'texto') { if ($o['v'] === null) continue; $visto = isset($campos['texto_visto']) && $campos['texto_visto']['rid'] > $o['rid'];
          $linhas[] = ['p' => $s, 'id' => $id, 'campo' => 'texto', 'status' => $visto ? 'texto_ok' : 'texto', 'nota' => '', 'valor' => $o['v'], 'by' => $o['by'], 'at' => $o['at'], 'rid' => $o['rid'], 'atual' => true, 'arq' => false]; continue; }
        $linhas[] = ['p' => $s, 'id' => $id, 'campo' => $campo, 'status' => $o['s'], 'nota' => $o['note'], 'valor' => isset($o['valor']) ? $o['valor'] : null, 'by' => $o['by'], 'at' => $o['at'], 'rid' => $o['rid'], 'atual' => true, 'arq' => false];
      }
    }
  }
}
$linhas = array_values(array_filter($linhas, function ($l) use ($fs) {
  if ($fs === 'todos') return true;
  if ($fs === 'abertos') return $l['status'] === 'ajuste' || $l['status'] === 'texto';
  return $l['status'] === $fs;
}));
usort($linhas, function ($a, $b) { return strcmp($b['at'], $a['at']); });

$cont = ['ajuste' => 0, 'aprovado' => 0, 'texto' => 0];
foreach ($projs as $pr) { if ($fp !== '' && $fp !== $pr['slug']) continue; foreach (estado_revisoes($pr['slug']) as $campos) foreach ($campos as $c => $o) { if ($c === 'texto_visto') continue; if ($c === 'texto') { if ($o['v'] !== null && !(isset($campos['texto_visto']) && $campos['texto_visto']['rid'] > $o['rid'])) $cont['texto']++; } elseif (isset($cont[$o['s']])) $cont[$o['s']]++; } }

function link_filtro($mud) { $q = array_merge(['p' => isset($_GET['p']) ? $_GET['p'] : '', 's' => isset($_GET['s']) ? $_GET['s'] : 'abertos', 'v' => isset($_GET['v']) ? $_GET['v'] : 'atual'], $mud); return 'feedbacks.php?' . http_build_query(array_filter($q, 'strlen')); }
$hero = '<p class="sobre">Uso interno da MV</p><h1>Feedbacks dos clientes</h1><p class="lead">' . (int)$cont['ajuste'] . ' ' . ($cont['ajuste'] === 1 ? 'ajuste pedido' : 'ajustes pedidos') . ' · ' . (int)$cont['texto'] . ' ' . ($cont['texto'] === 1 ? 'legenda editada' : 'legendas editadas') . ' pelo cliente · ' . (int)$cont['aprovado'] . ' ' . ($cont['aprovado'] === 1 ? 'item aprovado' : 'itens aprovados') . '</p>';
?><!DOCTYPE html>
<html lang="pt-BR"><head><?= cabeca_html('Feedbacks dos clientes | ' . NOME_PORTAL) ?>
<style>
.fb{white-space:pre-wrap;max-width:46ch}
.tabela td a{color:var(--ink);font-weight:600;text-decoration:none}.tabela td a:hover{color:var(--rosa)}
.sub{display:block;color:var(--suave);font-size:13px;font-weight:400}
.acs{white-space:nowrap}.acs form{display:inline}
tr.arq td{opacity:.6}
</style></head>
<body>
<?= topo_mv_html($u, 'feedbacks', $hero, 'liso') ?>
<main class="miolo">
  <div class="pilulas" role="group" aria-label="Filtros" style="margin-bottom:12px">
    <?php foreach (['abertos' => 'Para fazer', 'ajuste' => 'Ajustes', 'aprovado' => 'Aprovados', 'todos' => 'Tudo'] as $k => $t): ?>
      <a href="<?= h(link_filtro(['s' => $k])) ?>" aria-current="<?= $fs === $k ? 'true' : 'false' ?>"><?= h($t) ?></a>
    <?php endforeach; ?>
    <span class="sep"></span>
    <a href="<?= h(link_filtro(['v' => 'atual'])) ?>" aria-current="<?= $fv !== 'historico' ? 'true' : 'false' ?>">Situação atual</a>
    <a href="<?= h(link_filtro(['v' => 'historico'])) ?>" aria-current="<?= $fv === 'historico' ? 'true' : 'false' ?>">Histórico completo</a>
  </div>
  <div class="pilulas" role="group" aria-label="Cliente" style="margin-bottom:24px">
    <a href="<?= h(link_filtro(['p' => ''])) ?>" aria-current="<?= $fp === '' ? 'true' : 'false' ?>">Todos os clientes</a>
    <?php foreach ($nomes as $s => $n): ?><a href="<?= h(link_filtro(['p' => $s])) ?>" aria-current="<?= $fp === $s ? 'true' : 'false' ?>"><?= h($n) ?></a><?php endforeach; ?>
  </div>
  <?php if ($flash): ?><p class="aviso ok" role="status"><?= h($flash) ?></p><?php endif; ?>
  <?php if (!$linhas): ?><div class="cartao suave">Nada aqui com esse filtro.</div><?php else: ?>
  <div class="tabela"><table>
    <thead><tr><th>Quando</th><th>Cliente</th><th>Item</th><th>O quê</th><th>Situação</th><th>Pedido, valor ou texto</th><th>Quem</th><th>Ações</th></tr></thead>
    <tbody>
    <?php foreach ($linhas as $l): $it = isset($itens[$l['p']][$l['id']]) ? $itens[$l['p']][$l['id']] : ['titulo' => $l['id'], 'quando' => '', 'tipo' => '', 'url' => '#', 'kind' => '']; ?>
      <tr<?= $l['arq'] ? ' class="arq"' : '' ?>>
        <td style="white-space:nowrap"><?= h(data_local($l['at'], fuso_projeto($l['p']))) ?></td>
        <td><?= h(isset($nomes[$l['p']]) ? $nomes[$l['p']] : $l['p']) ?></td>
        <td><a href="<?= h($it['url']) ?>"><?= h($it['titulo']) ?></a><span class="sub"><?= h(trim($it['quando'] . ' · ' . $it['tipo'], ' ·')) ?></span></td>
        <td><?= h($l['campo'] === 'arte' ? ($it['kind'] === 'video' ? 'Vídeo' : 'Arte') : (isset($CAMPO[$l['campo']]) ? $CAMPO[$l['campo']] : $l['campo'])) ?></td>
        <td><?php if ($l['arq']): ?><span class="st producao">Arquivado</span><?php elseif ($l['status'] === 'texto'): ?><span class="st aguardando">Legenda editada</span><?php elseif ($l['status'] === 'texto_ok'): ?><span class="st producao">Legenda editada · vista</span><?php elseif ($l['status'] === 'pendente' && $l['nota'] === 'Ajuste feito pela MV'): ?><span class="st producao">Ajuste feito · com o cliente</span><?php else: ?><span class="st <?= h(isset($CLS[$l['status']]) ? $CLS[$l['status']] : 'producao') ?>"><?= h(isset($LBL[$l['status']]) ? $LBL[$l['status']] : $l['status']) ?></span><?php endif; ?></td>
        <td class="fb"><?php
          if ($l['status'] === 'ajuste') echo h($l['nota']);
          elseif ($l['campo'] === 'plano' && $l['status'] === 'aprovado' && $l['valor']) echo 'Valor aprovado: <b>' . h($l['valor']) . '</b>';
          elseif ($l['status'] === 'texto' || $l['status'] === 'texto_ok') echo h(mb_strimwidth((string)$l['valor'], 0, 220, '…'));
          elseif ($l['campo'] === 'data') echo h($l['valor'] ? 'Nova data: ' . ddmm_iso($l['valor']) : 'Voltou à data original');
        ?></td>
        <td><?= h($l['by']) ?></td>
        <td class="acs"><?php $base = csrf_campo() . '<input type="hidden" name="projeto" value="' . h($l['p']) . '"><input type="hidden" name="post" value="' . h($l['id']) . '"><input type="hidden" name="rid" value="' . (int)$l['rid'] . '"><input type="hidden" name="volta" value="' . h('?' . (isset($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '')) . '">';
          if ($l['atual'] && $l['status'] === 'ajuste'): ?><form method="post"><?= $base ?><input type="hidden" name="acao" value="feito"><input type="hidden" name="campo" value="<?= h($l['campo']) ?>"><button class="btn ok peq" title="<?= $l['campo'] === 'interno' ? 'Libera o post para o cliente' : 'Volta para o cliente aprovar' ?>"><?= $l['campo'] === 'interno' ? 'Ajuste feito: liberar' : 'Ajuste feito' ?></button></form> <?php endif;
          if ($l['atual'] && $l['status'] === 'texto'): ?><form method="post"><?= $base ?><input type="hidden" name="acao" value="visto"><button class="btn ok peq" title="Tira da lista Para fazer">Marcar como vista</button></form> <?php endif;
          if ($l['arq']): ?><form method="post"><?= $base ?><input type="hidden" name="acao" value="restaurar"><button class="btn peq">Restaurar</button></form><?php
          else: ?><form method="post"><?= $base ?><input type="hidden" name="acao" value="arquivar"><button type="button" class="btn link" data-arq>Arquivar</button><button class="btn peq" hidden>Confirmar: arquivar</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
  <p class="suave" style="margin-top:20px;font-size:15px">Arquivar desfaz o registro (por exemplo, um teste ou um clique errado) sem apagar: ele continua no histórico completo.</p>
  <p style="font-size:15px">Baixar para usar com o Claude: <?php foreach ($nomes as $s => $n): ?><a href="exportar.php?p=<?= h(rawurlencode($s)) ?>&amp;formato=texto" target="_blank" rel="noopener"><?= h($n) ?> (texto)</a> · <a href="exportar.php?p=<?= h(rawurlencode($s)) ?>&amp;formato=csv"><?= h($n) ?> (planilha)</a> &nbsp; <?php endforeach; ?></p>
</main>
<script>
document.addEventListener('click',e=>{const b=e.target.closest('[data-arq]');if(!b)return;b.hidden=true;const c=b.nextElementSibling;c.hidden=false;c.focus();setTimeout(()=>{c.hidden=true;b.hidden=false},6000)});
</script>
</body></html>
