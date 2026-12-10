<?php
/** Início do projeto: o que precisa do cliente agora, próximas publicações e resultados. */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
$u = usuario_atual();
if (!$u) { header('Location: ./'); exit; }
$p = isset($_GET['p']) ? (string)$_GET['p'] : '';
if (!pode_ver($u, $p)) pagina_erro(404, 'Projeto não encontrado.');
$info = projeto_info($p);
$nome = isset($info['nome']) ? $info['nome'] : $p;
$mv = eh_mv($u);
$pode = pode_aprovar($u, $p);
$mid = isset($_GET['m']) ? (string)$_GET['m'] : 'inicio';
$rev = estado_revisoes($p);
$posts = posts_do_projeto($p);
$hoje = hoje_projeto($p);

$mPosts = modulo_por_tipo($p, 'posts');
$urlPosts = $mPosts ? url_modulo($p, $mPosts) : '';
$cont = ['aguardando' => 0, 'ajuste' => 0, 'aprovado' => 0, 'programado' => 0, 'publicado' => 0, 'producao' => 0, 'interno' => 0, 'interno_ajuste' => 0];
$stp = [];
foreach ($posts as $r) { $k = status_post($r, $rev); $stp[$r['id']] = $k; $cont[$k]++; }
$proximos = array_values(array_filter($posts, function ($r) use ($hoje, $stp) { return $r['date'] >= $hoje && $stp[$r['id']] !== 'publicado'; }));
$proximos = array_slice($proximos, 0, 4);

$planos = []; $nPlanoPend = 0; $nPlanoTot = 0;
foreach (itens_plano($p) as $it) {
  $o = isset($rev[$it['id']]['plano']) ? $rev[$it['id']]['plano'] : [];
  $s = isset($o['s']) ? $o['s'] : 'pendente';
  $nPlanoTot++; if ($s === 'pendente') $nPlanoPend++;
  $k = $it['modulo'];
  if (!isset($planos[$k])) { $m = modulo_do_projeto($p, $k); $planos[$k] = ['rotulo' => $it['rotulo'], 'titulo' => $it['titulo'], 'url' => $m ? url_modulo($p, $m) : '#', 'n' => 0, 'pend' => 0, 'ajuste' => 0, 'ok' => 0, 'valor' => '']; }
  $pl =& $planos[$k];
  $pl['n']++; if ($s === 'pendente') $pl['pend']++; elseif ($s === 'ajuste') $pl['ajuste']++; elseif ($s === 'aprovado') { $pl['ok']++; if (!empty($o['valor'])) $pl['valor'] = $o['valor']; }
  unset($pl);
}

$resumos = [];
foreach (modulos_do_projeto($p, $u) as $m) { if ($m['tipo'] !== 'pagina') continue; $rs = resumo_do_modulo($p, $m); if (!empty($rs['numeros'])) { $m['resumo'] = $rs; $resumos[] = $m; } }

/* O que tem em cada aba ("Na sua Central MV"). Pode vir pronto no projeto.json (campo "descricao" da aba). */
function descricao_aba($m) {
  if (!empty($m['descricao'])) return (string)$m['descricao'];
  $t = mb_strtolower(isset($m['titulo']) ? $m['titulo'] : '');
  if ($m['tipo'] === 'posts') return 'Veja e aprove os conteúdos, um por vez, e o calendário do mês.';
  if ($m['tipo'] === 'plano') return 'Leia a proposta e aprove cada parte.';
  if (!empty($m['plano'])) return 'Resultados da mídia paga e propostas de verba para aprovar.';
  if (!empty($m['embed'])) return 'Relatório com os números atualizados.';
  if (strpos($t, 'imprensa') !== false) return 'Onde a marca saiu na mídia e quanto isso vale em espaço.';
  if (strpos($t, 'lead') !== false) return 'Quem deixou contato pela campanha. Uso restrito à diretoria.';
  return 'Números e análises do trabalho da MV.';
}
$abas = array_values(array_filter(modulos_do_projeto($p, $u), function ($m) { return $m['tipo'] !== 'inicio'; }));

/* Texto do topo */
$nPend = $cont['aguardando'] + $nPlanoPend;
$aRevisar = ($cont['aguardando'] + $cont['ajuste'] + $cont['aprovado'] + $cont['programado'] + $cont['publicado']) + $nPlanoTot;
$feitos = $aRevisar - $nPend;
$primeiro = primeiro_nome($u);
if ($mv) $h1 = $nPend ? "O cliente tem $nPend " . ($nPend > 1 ? 'itens' : 'item') . ' para aprovar.' : 'Nada esperando o cliente agora.';
elseif (!$pode) $h1 = "Olá, $primeiro.";
else $h1 = $nPend ? "Olá, $primeiro. " . ($nPend > 1 ? "$nPend itens esperam" : '1 item espera') . ' a sua aprovação.' : "Olá, $primeiro. Tudo em dia por aqui.";
$partes = [];
if ($cont['aguardando']) $partes[] = $cont['aguardando'] . ($cont['aguardando'] > 1 ? ' posts' : ' post');
foreach ($planos as $pl) if ($pl['pend']) $partes[] = mb_strtolower(mb_substr($pl['rotulo'], 0, 1)) . mb_substr($pl['rotulo'], 1) . ($pl['n'] > 1 ? " ({$pl['pend']} itens)" : '');
if (!$pode && !$mv) $lead = 'Seu acesso é para acompanhar: você vê tudo, e a aprovação fica com quem aprova pela sua empresa.';
elseif ($partes) $lead = 'Para aprovar: ' . implode(' e ', $partes) . '.' . ($cont['ajuste'] ? ' ' . $cont['ajuste'] . ($cont['ajuste'] > 1 ? ' posts estão' : ' post está') . ' em ajuste pela MV.' : '');
else $lead = ($cont['ajuste'] ? $cont['ajuste'] . ($cont['ajuste'] > 1 ? ' posts estão' : ' post está') . ' em ajuste pela MV. Avisamos quando voltar. ' : 'Nada esperando você agora. ') . ($resumos ? 'Veja abaixo como estão os resultados.' : 'Quando a MV enviar algo novo, aparece aqui.');

$primeiroPlano = null; foreach ($planos as $pl) if ($pl['pend']) { $primeiroPlano = $pl; break; }
$urlComecar = $cont['aguardando'] && $urlPosts ? $urlPosts . '&f=pend' : ($primeiroPlano ? $primeiroPlano['url'] : $urlPosts);
$hero = '<h1>' . h($h1) . '</h1><p class="lead">' . h($lead) . '</p>';
if ($aRevisar && ($pode || $mv)) {
  $pct = max(2, (int)round($feitos / max(1, $aRevisar) * 100));
  $hero .= '<div class="progresso" role="img" aria-label="' . $feitos . ' de ' . $aRevisar . ' itens respondidos"><div class="rot"><span>Respondidos</span><b>' . $feitos . ' de ' . $aRevisar . '</b></div><div class="trilho"><div style="width:' . $pct . '%"></div></div></div>';
} else $hero .= '<div style="height:26px"></div>';
$botoes = [];
if ($nPend && $pode && !$mv) $botoes[] = '<a class="btn prim grande" href="' . h($urlComecar) . '">Começar a aprovar →</a>';
elseif ($resumos && !$mv) $botoes[] = '<a class="btn prim grande" href="#res">Ver os resultados ↓</a>';
if ($urlPosts) $botoes[] = '<a class="btn claro grande" href="' . h($urlPosts . '&v=agenda') . '">Ver o calendário</a>';
if ($botoes) $hero .= '<div class="acoes">' . implode('', $botoes) . '</div>';

$whats = !empty($info['whatsapp']) ? preg_replace('/\D/', '', $info['whatsapp']) : (!empty(cfg()['whatsapp_mv']) ? preg_replace('/\D/', '', cfg()['whatsapp_mv']) : '');
?><!DOCTYPE html>
<html lang="pt-BR"><head><?= cabeca_html("Início | $nome · " . NOME_PORTAL) ?>
<style>
.pubs article{display:flex;flex-direction:column;gap:8px;text-decoration:none;color:inherit}
.pubs article:hover{box-shadow:inset 0 0 0 2px var(--ameixa)}
.pubs .dia{margin:0;font-size:15px;color:var(--suave)}.pubs .dia b{font-size:28px;color:var(--ink);font-weight:700}
.pubs .tit{margin:0;font-weight:600;font-size:17px;line-height:1.4}
.pubs .fmt{margin:auto 0 0;font-size:15px;color:var(--suave)}
.pubs .st{align-self:flex-start}
.res{display:flex;flex-wrap:wrap;gap:14px}
.res .cartao{padding:32px}
.res .grande-n{margin:0;font-size:clamp(44px,5vw,64px);font-weight:700;line-height:1;font-variant-numeric:tabular-nums}
.res .sub{margin:6px 0 20px;font-size:18px}
.res .outros{display:flex;gap:32px;flex-wrap:wrap;margin-bottom:24px}
.res .outros b{display:block;font-size:28px;font-weight:700}
.res .escuro .sub,.res .escuro .outros span{color:var(--claro)}
.res .escuro .miolo-c{max-width:70%}
@media(max-width:700px){.res .escuro .miolo-c{max-width:100%}}
.aprov-cards .cartao{display:flex;gap:18px;align-items:center;flex-wrap:wrap}
.na-central{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));column-gap:40px;border-top:1px solid var(--linha)}
.na-central li{border-bottom:1px solid var(--linha)}
.na-central a{display:flex;flex-direction:column;gap:4px;padding:16px 4px;min-height:48px;text-decoration:none;color:var(--ink)}
.na-central a:hover b{color:var(--rosa)}
.na-central b{font-size:18px;color:var(--ameixa)}
.na-central span{color:var(--texto2);font-size:16px}
</style></head>
<body>
<?= topo_html($u, $p, $info, $mid, pendencias($p, $rev), $hero) ?>
<main class="miolo">

<?php $planosAbertos = array_filter($planos, function ($pl) { return $pl['pend'] || $pl['ajuste']; }); if ($planosAbertos): ?>
  <section class="secao aprov-cards" aria-labelledby="ap">
    <div class="secao-cab"><h2 id="ap"><?= $mv ? 'O que espera o cliente' : 'O que precisa de você' ?></h2></div>
    <div class="grade" style="grid-template-columns:repeat(auto-fit,minmax(340px,1fr))">
    <?php foreach ($planosAbertos as $pl): $tudo = $pl['ok'] === $pl['n']; $k = $pl['pend'] ? 'aguardando' : ($tudo ? 'aprovado' : 'ajuste'); ?>
      <div class="cartao"><div style="flex:1 1 220px">
        <p class="olho"><?= h($pl['rotulo']) ?></p>
        <p style="margin:0;font-weight:600;font-size:18px"><?= h($pl['n'] > 1 ? $pl['n'] . ' partes para aprovar' : $pl['titulo']) ?></p>
        <p style="margin:8px 0 0"><span class="st <?= $k ?>"><?= h($pl['pend'] ? ($mv ? 'Com o cliente' : ($pl['n'] > 1 ? ($pl['pend'] === $pl['n'] ? 'Nenhuma respondida ainda' : $pl['pend'] . ' de ' . $pl['n'] . ' esperando você') : 'Esperando você')) : ($tudo ? 'Aprovado' . ($pl['valor'] ? ' · ' . $pl['valor'] : '') : ($mv ? 'Ajuste pedido' : 'Em ajuste pela MV'))) ?></span></p>
      </div><a class="btn <?= $pl['pend'] && $pode && !$mv ? 'prim' : '' ?>" href="<?= h($pl['url']) ?>"><?= $pl['pend'] && $pode && !$mv ? 'Ver e aprovar' : 'Abrir' ?></a></div>
    <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<?php if ($resumos): ?>
  <section class="secao" aria-labelledby="res">
    <div class="secao-cab"><h2 id="res">Como estamos indo</h2></div>
    <div class="res">
    <?php foreach ($resumos as $i => $m): $rs = $m['resumo']; $nums = $rs['numeros']; $d = isset($rs['destaque']) && isset($nums[(int)$rs['destaque']]) ? (int)$rs['destaque'] : 0; $big = $nums[$d]; unset($nums[$d]); $esc = $i === 0; ?>
      <article class="cartao<?= $esc ? ' escuro' : '' ?>" style="flex:<?= $esc ? '3 1 520px' : '2 1 340px' ?>">
        <div class="miolo-c">
          <p class="olho"><?= h((isset($rs['titulo']) ? $rs['titulo'] : $m['titulo']) . (!empty($rs['data']) ? ' · ' . $rs['data'] : '')) ?></p>
          <p class="grande-n"><?= h($big['valor']) ?></p>
          <p class="sub"><?= h($big['rotulo']) ?></p>
          <?php if ($nums): ?><div class="outros"><?php foreach ($nums as $n): ?><div><b><?= h($n['valor']) ?></b><span><?= h($n['rotulo']) ?></span></div><?php endforeach; ?></div><?php endif; ?>
          <a href="<?= h(url_modulo($p, $m)) ?>" style="font-weight:600">Ver <?= h(mb_strtolower(isset($m['titulo']) ? $m['titulo'] : 'detalhes')) ?> →</a>
        </div>
      </article>
    <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<?php if ($mPosts): ?>
  <section class="secao" aria-labelledby="prox">
    <div class="secao-cab"><h2 id="prox">O que vai ao ar</h2><a href="<?= h($urlPosts . '&v=agenda') ?>">Ver o calendário completo →</a></div>
    <?php if (!$proximos): ?><p class="suave">Nenhuma publicação marcada daqui para frente.</p><?php endif; ?>
    <div class="grade pubs">
    <?php foreach ($proximos as $r): $k = $stp[$r['id']]; $t = strtotime($r['date'] . ' 12:00'); ?>
      <a class="cartao" href="<?= h($urlPosts . '#' . rawurlencode($r['id'])) ?>" style="text-decoration:none;color:inherit"><article style="display:flex;flex-direction:column;gap:8px;height:100%">
        <p class="dia"><b><?= (int)date('j', $t) ?></b> <?= h(MESES_CURTOS[(int)date('n', $t) - 1] . ' · ' . DIAS_CURTOS[(int)date('w', $t)]) ?></p>
        <p class="tit"><?= h($r['title']) ?></p>
        <p class="fmt"><?= h(formato_curto($r)) ?></p>
        <span class="st <?= h($k) ?>"><?= h(rotulo_status($k, $mv)) ?></span>
      </article></a>
    <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<?php if (count($abas) > 1): ?>
  <section class="secao" aria-labelledby="na-central">
    <div class="secao-cab"><h2 id="na-central">Na sua Central MV</h2></div>
    <ul class="na-central">
    <?php foreach ($abas as $m): ?>
      <li><a href="<?= h(url_modulo($p, $m)) ?>"><b><?= h(isset($m['titulo']) ? $m['titulo'] : $m['id']) ?> →</b><span><?= h(descricao_aba($m)) ?></span></a></li>
    <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<?php if ($whats && !$mv): ?>
  <aside class="cartao" style="display:flex;gap:20px;align-items:center;flex-wrap:wrap;padding:24px 28px">
    <div style="flex:1 1 360px"><p style="margin:0;font-weight:600;font-size:19px">Ficou com alguma dúvida?</p><p class="suave" style="margin:2px 0 0">Fale direto com a equipe da MV pelo WhatsApp.</p></div>
    <a class="btn" href="https://wa.me/<?= h($whats) ?>" target="_blank" rel="noopener">Falar com a MV</a>
  </aside>
<?php endif; ?>
</main>
<?= rodape_html('MV Marketing · ' . $nome, isset($info['periodo']) ? $info['periodo'] : '') ?>
</body></html>
