<?php
/** Módulos do projeto que não são o painel de posts: páginas (dashboards) e planos ou estratégias com aprovação. */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
$u = usuario_atual();
if (!$u) { header('Location: ./'); exit; }
$p = isset($_GET['p']) ? (string)$_GET['p'] : '';
if (!pode_ver($u, $p)) pagina_erro(404, 'Projeto não encontrado.');
$mid = isset($_GET['m']) ? (string)$_GET['m'] : '';
$m = modulo_do_projeto($p, $mid);
if (!$m) {
  // Link antigo de um plano que passou a ficar dentro de outra aba (ex.: plano-midia → Anúncios).
  foreach (modulos_do_projeto($p) as $x) if (!empty($x['plano']) && preg_replace('/\.json$/', '', basename($x['plano'])) === $mid) { header('Location: ' . url_modulo($p, $x)); exit; }
  pagina_erro(404, 'Seção não encontrada.');
}
if ($m['tipo'] === 'posts') { header('Location: ' . url_modulo($p, $m)); exit; }
$info = projeto_info($p);
$nome = isset($info['nome']) ? $info['nome'] : $p;
$pode = pode_aprovar($u, $p);
$plano = null; $fragmento = '';
$comProposta = $m['tipo'] === 'pagina' && !empty($m['plano']);
if ($m['tipo'] === 'plano' || $comProposta) {
  $arq = arquivo_projeto($p, basename($comProposta ? $m['plano'] : (isset($m['dados']) ? $m['dados'] : '')));
  $plano = $arq ? (json_decode(file_get_contents($arq), true) ?: []) : [];
  $frag = arquivo_projeto($p, basename(isset($plano['conteudo']) ? $plano['conteudo'] : ''));
  $fragmento = $frag ? file_get_contents($frag) : '<p>Plano ainda não publicado.</p>';
  // links internos para outras abas: {{aba:id}}
  $fragmento = preg_replace_callback('/\{\{aba:([a-z0-9-]+)\}\}/', function ($x) use ($p) { $mm = modulo_do_projeto($p, $x[1]); return $mm ? h(url_modulo($p, $mm)) : '#'; }, $fragmento);
}
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<?= cabeca_html((isset($m['titulo']) ? $m['titulo'] : 'Projeto') . " | $nome · " . NOME_PORTAL) ?>
<style>
:root{--pink:#E90649;--plum:#572960;--soft:#5E5266;--line:#E6DEEA;--panel:#F6F2F7;--tint:#F3ECF7;--ok:#11694A;--warn:#9A2B14;--grad:linear-gradient(90deg,#FC6D5A 0%,#E90649 100%)}
/* nomes antigos de variáveis continuam valendo para os planos já escritos */
.cardx{background:#fff;border-radius:var(--raio);box-shadow:var(--sombra)}
.eyebrow{display:flex;align-items:center;gap:10px;font-size:13px;font-weight:600;letter-spacing:.16em;text-transform:uppercase;color:var(--ameixa)}
.frame{display:block;width:100%;border:0;min-height:80vh;background:transparent}
.frame.externo{min-height:0;background:#fff;border-radius:var(--raio)}
/* plano */
.plano{margin-top:20px;padding:clamp(18px,3vw,36px)}
.plano h1{margin:0 0 6px;font:900 clamp(26px,3.6vw,38px)/1.1 Poppins,sans-serif}.plano h1 span{color:var(--rosa)}
.plano h2{font:700 20px/1.25 Poppins,sans-serif;margin:30px 0 10px;display:flex;align-items:center;gap:10px}.plano h2::before{content:"";width:6px;height:22px;border-radius:3px;background:var(--rosa)}
.plano .meta{color:var(--soft);font-size:14px}
.plano a{color:var(--pink);font-weight:600}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,10rem),1fr));gap:12px}
.kpi{position:relative;overflow:hidden;border:1px solid var(--line);border-radius:16px;padding:14px 16px}.kpi::before{content:"";position:absolute;inset:0 0 auto 0;height:4px;background:var(--grad)}
.kpi small{display:block;color:var(--soft);font-size:12.5px}.kpi b{display:block;font-size:24px;line-height:1.2;margin-top:4px}.kpi span{display:inline-block;font-size:11.5px;font-weight:700;border-radius:999px;padding:2px 9px;margin-top:6px;background:#E3F5EC;color:#138A5E}.kpi span.neutro{background:var(--tint);color:var(--plum)}
.destaque{background:var(--tint);border-radius:14px;padding:14px 18px}.destaque b{color:var(--pink)}
.plano ul{padding-left:20px}.plano li{margin-bottom:6px}.plano li::marker{color:var(--pink)}
.tbl{overflow-x:auto;border:1px solid var(--line);border-radius:16px}
.tbl table{width:100%;border-collapse:collapse;font-size:14px;min-width:640px}.tbl th{text-align:left;font-size:12.5px;color:var(--soft);font-weight:600;padding:10px 14px;border-bottom:2px solid var(--line)}
.tbl td{padding:10px 14px;border-bottom:1px solid var(--line);vertical-align:top}.tbl .n{text-align:right;white-space:nowrap}.tbl tr.tot td{font-weight:700;background:var(--tint)}.tbl tr.tot td:first-child{border-left:4px solid var(--pink)}
.fonte{color:var(--soft);font-size:12.5px;margin-top:18px}
.aprov{margin-top:28px;border:2px solid var(--line);border-radius:20px;padding:20px}
.aprov h3{margin:0 0 4px;font-size:17px}.aprov .item{padding:14px 0;border-top:1px solid var(--line)}.aprov .item:first-of-type{border-top:0}
.pill{font-size:13px;font-weight:600;border-radius:999px;padding:3px 11px;white-space:nowrap;background:var(--esp-bg);color:var(--esp-tx)}.pill.aprovado{background:var(--ok-bg);color:var(--ok-tx)}.pill.ajuste{background:var(--aj-bg);color:var(--aj-tx)}
.who{font-size:14px;color:var(--soft)}
.feedback{border-left:3px solid var(--aj-tx);padding:8px 12px;font-size:14px;background:#fff;border-radius:8px;white-space:pre-wrap;margin-top:8px}
.acts{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}.acts .btn{flex:0 1 200px}
.btn.primary{background:var(--rosa);color:#fff;box-shadow:none}
textarea{margin-top:10px}
.ask{display:none}.ask.open{display:block}
.statusTopo{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center;border-radius:14px;padding:12px 16px;margin-bottom:22px;font-weight:600;background:var(--tint);color:var(--ink)}.statusTopo:empty{display:none}.statusTopo.aprovado{background:#E3F5EC;color:#137A55}.statusTopo.ajuste{background:#FFF1DB;color:#7A4A00}.statusTopo a{color:var(--pink)}
.valor{display:flex;align-items:center;gap:10px;margin-top:12px;flex-wrap:wrap}.valor label{font-size:13px;font-weight:600}.valor input{width:200px;font-weight:600}
.valorok{margin-top:8px;font-size:14px;color:var(--ok)}
.msg{border:1px solid var(--line);border-radius:16px;margin:14px 0 22px;overflow:hidden;background:#fff}
.msg .cab{background:var(--panel);padding:12px 18px;border-bottom:1px solid var(--line);font-size:13.5px;line-height:1.55}
.msg .cab b{color:var(--plum);font-weight:600;margin-right:6px}
.msg .cab .canal{display:inline-block;font-size:11.5px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#fff;background:var(--plum);border-radius:999px;padding:2px 10px;margin-bottom:6px}
.msg .corpo{padding:14px 18px;font-size:15px}.msg .corpo p{margin:0 0 10px}.msg .corpo ul{margin:0 0 10px}
.msg .botao{display:inline-block;background:var(--grad);color:#fff;font-weight:600;border-radius:999px;padding:8px 18px;margin:2px 0 12px;font-size:14px}
.msg .nota{font-size:12.5px;color:var(--soft);padding:0 18px 12px}
mark.var{background:#FFF1DB;color:#7A4A00;border-radius:4px;padding:0 4px;font-weight:600}
.passos{list-style:none;padding:0!important;display:grid;gap:10px;counter-reset:ps}.passos li{counter-increment:ps;display:grid;grid-template-columns:34px 1fr;gap:12px;align-items:start;border:1px solid var(--line);border-radius:14px;padding:12px 14px}
.passos li::before{content:counter(ps);display:grid;place-items:center;width:30px;height:30px;border-radius:50%;background:var(--grad);color:#fff;font-weight:700;font-size:14px}
.verlink{font-size:13px}
/* aprovação junto de cada bloco */
.plano [id]{scroll-margin-top:16px}
.bloco{border:1px solid var(--line);border-radius:20px;padding:clamp(16px,2.4vw,26px);margin:22px 0;background:#fff}
.bloco>h2:first-child{margin-top:0}
.bloco .msg:last-of-type{margin-bottom:0}
.decisao{margin-top:18px;border-radius:16px;padding:16px 18px;background:var(--panel);border:2px solid var(--line)}
.decisao.pendente{background:var(--esp-bg);border-color:#CDB7D6}
.decisao.aprovado{background:var(--ok-bg);border-color:#A9D8BF}
.decisao.ajuste{background:var(--aj-bg);border-color:#F2B8A6}
.decisao .d-top{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.decisao .d-q{font-weight:700;font-size:16px}
.decisao .acts{margin-top:12px}
.decisao .mudar{font:600 13px Poppins,sans-serif;background:none;border:0;color:var(--plum);text-decoration:underline;cursor:pointer;padding:0;margin-top:8px}
.decisao.fechado .acts.principal,.decisao.fechado .valor{display:none}
.decisao .prox{display:inline-block;margin:8px 0 0 18px;font-size:13.5px}
.indice:empty{display:none}
.item:has(.ask.open) .acts.principal{display:none}
@media(max-width:560px){.indice a{grid-template-columns:28px 1fr}.indice a .pill{display:none}.decisao .prox{margin-left:0}}
.indice{border:1px solid var(--line);border-radius:16px;margin:0 0 22px;overflow:hidden}
.indice .ih{background:var(--panel);padding:10px 16px;font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--plum)}
.indice a{display:grid;grid-template-columns:28px 1fr auto;gap:10px;align-items:center;padding:11px 16px;border-top:1px solid var(--line);text-decoration:none;color:var(--ink);font-weight:500}
.indice a:hover{background:var(--tint)}
.indice a .nn{display:grid;place-items:center;width:26px;height:26px;border-radius:50%;background:#EEE8F0;font-size:12.5px;font-weight:700;color:var(--plum)}
.indice a.aprovado .nn{background:var(--ok);color:#fff}.indice a.ajuste .nn{background:var(--aj-tx);color:#fff}
/* modo etapas: várias seções para aprovar, uma por vez, sem caixa dentro de caixa */
.plano.etapas{background:none;box-shadow:none;padding:0}
.etapas .statusTopo,.etapas .indice,.etapas .aprov{display:none}
.etapas .bloco{border:0;background:none;padding:0;margin:26px 0 0;max-width:820px}
.etapas .passos li::before{background:var(--rosa)}
.etapas .bloco[hidden]{display:none}
.etapas .plano-h2,.etapas .bloco>h2:first-child{font-size:clamp(22px,2.4vw,27px);margin:0 0 14px}
.etapas .bloco>h2:first-child::before{display:none}
.etapas .msg{background:#fff;border:1px solid var(--line);max-width:760px}
.etapas .msg .cab{background:#FBF8FC}
.etapas .msg .botao{background:var(--rosa)}
.etapas .passos li{border:0;padding:6px 0}
.etapas .destaque{background:none;border-radius:0;padding:4px 0 4px 16px;box-shadow:inset 3px 0 0 var(--rosa)}
.etapas .decisao{background:none;border:0;border-top:3px solid var(--ameixa);border-radius:0;padding:20px 0 0;margin-top:28px;max-width:760px}
.etapas .decisao.aprovado{border-top-color:var(--ok-tx)}.etapas .decisao.ajuste{border-top-color:var(--aj-tx)}
.etapas .decisao .d-q{font-size:19px}.etapas .decisao .acts .btn{flex:1 1 200px;min-height:56px;font-size:18px}
.etapas .decisao .prox{display:none}
.etapas .decisao .mudar{font-size:15px}
.andamento{display:flex;align-items:center;gap:12px 20px;flex-wrap:wrap;margin:18px 0 0}
.andamento p{margin:0;font-weight:600;font-size:18px}.andamento p span{font-weight:400;color:var(--suave)}
.andamento .trilho{flex:1 1 200px;height:10px;border-radius:5px;background:var(--claro2);overflow:hidden}
.andamento .trilho i{display:block;height:100%;background:var(--rosa);border-radius:5px}
.passos-et{list-style:none;margin:16px 0 0;padding:0 0 18px;display:flex;flex-wrap:wrap;gap:8px;border-bottom:1px solid var(--linha)}
.passos-et button{display:flex;align-items:center;gap:10px;min-height:48px;padding:6px 16px 6px 8px;border-radius:999px;border:0;background:none;box-shadow:inset 0 0 0 1.5px var(--linha);font:500 15px Poppins,sans-serif;color:var(--ink);cursor:pointer}
.passos-et button:hover{box-shadow:inset 0 0 0 1.5px var(--ameixa)}
.passos-et button[aria-current=step]{background:var(--ink);color:#fff;box-shadow:none;font-weight:600}
.passos-et .nn{display:grid;place-items:center;width:30px;height:30px;border-radius:50%;background:var(--claro2);color:var(--ameixa);font-weight:700;font-size:14px}
.passos-et .aprovado .nn{background:var(--ok-tx);color:#fff}.passos-et .ajuste .nn{background:var(--aj-tx);color:#fff}
.passos-et [aria-current=step] .nn{background:#fff;color:var(--ink)}
.passos-et li{flex:0 0 auto}
@media(max-width:700px){.passos-et{flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none;margin-right:-18px;padding-right:18px}.passos-et::-webkit-scrollbar{display:none}.passos-et button{white-space:nowrap}}
.nav-et{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:26px;max-width:760px}
.nav-et:empty,.andamento:empty,.passos-et:empty{display:none}
.item.fechado .acts.principal,.item.fechado .valor,.item.fechado .mudar.outro{display:none}
.mudar{font:600 15px Poppins,sans-serif;background:none;border:0;color:var(--plum);text-decoration:underline;cursor:pointer;padding:0;margin-top:10px;min-height:44px}
/* proposta dentro de uma aba de resultados */
.proposta{margin:0 0 26px;border:0;border-radius:0;padding:0 0 22px;border-bottom:1px solid var(--linha)}
.proposta .eyebrow{margin:0 0 6px}
.proposta .item{padding:0;border:0}
.proposta .item b{font-size:clamp(20px,2.2vw,24px);line-height:1.3}
.proposta .item .pill{display:none}
.proposta #statusTopo,.valor[hidden]{display:none!important}
.proposta .eyebrow.ok{color:var(--ok-tx)}
.proposta .acts .btn{flex:0 1 240px;min-height:56px;font-size:18px}
.ver-plano{margin-top:14px}
.ver-plano summary{cursor:pointer;font-weight:600;color:var(--ameixa);min-height:44px;display:flex;align-items:center;text-decoration:underline;text-underline-offset:3px}
.ver-plano .plano{margin-top:12px;padding:clamp(18px,3vw,32px);background:#fff;border-radius:var(--raio)}
</style>
</head>
<body>
<?= topo_html($u, $p, $info, $m['id'], pendencias($p, estado_revisoes($p))) ?>
<div class="miolo" style="padding-top:28px">
<?php if (!$pode && $m['tipo'] === 'plano'): ?><div class="aviso">Seu acesso a este projeto é de leitura: você vê o plano, e a aprovação fica com quem aprova pela sua empresa.</div><?php endif; ?>

<?php if ($m['tipo'] === 'pagina' && !empty($m['embed'])): $emb = url_embed($m['embed']); $alt = isset($m['altura']) ? max(400, min(4000, (int)$m['altura'])) : 0; ?>
  <?php if ($emb): ?>
  <iframe class="frame externo" title="<?= h(isset($m['titulo']) ? $m['titulo'] : 'Relatório') ?>" src="<?= h($emb) ?>" style="<?= $alt ? 'height:' . $alt . 'px' : 'aspect-ratio:4/3' ?>" allowfullscreen loading="lazy" sandbox="allow-storage-access-by-user-activation allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>
  <p class="dica" style="margin-top:10px">Relatório do Looker Studio. Para ver maior, use o botão de tela cheia no canto do relatório.</p>
  <?php else: ?>
  <div class="aviso erro">Este relatório não pôde ser aberto.<?= eh_mv($u) ? ' O link no projeto.json precisa ser de lookerstudio.google.com (Arquivo › Incorporar relatório).' : ' Avise a equipe da MV.' ?></div>
  <?php endif; ?>
<?php elseif ($m['tipo'] === 'pagina'): ?>
  <?php if ($comProposta): ?>
  <section class="aprov proposta" aria-labelledby="aprov-t">
    <div id="statusTopo" hidden></div><nav id="indice" hidden></nav>
    <p class="eyebrow" id="aprov-t" tabindex="-1">Proposta para aprovar</p>
    <div id="itens"></div>
    <details class="ver-plano"><summary>Ver a proposta completa</summary><div class="plano"><?= $fragmento ?></div></details>
  </section>
  <?php endif; ?>
  <iframe class="frame" id="frame" title="<?= h(isset($m['titulo']) ? $m['titulo'] : '') ?>" src="pagina.php?p=<?= h(rawurlencode($p)) ?>&amp;m=<?= h(rawurlencode($m['id'])) ?>"></iframe>
  <script>
  (function(){const f=document.getElementById('frame');
    // Mede o conteúdo (body), não a janela: assim o quadro também encolhe ao trocar de aba dentro da página.
    const fit=()=>{try{const d=f.contentDocument;if(d&&d.body){const h=Math.max(d.body.scrollHeight,d.body.offsetHeight);if(h>50)f.style.height=(h+4)+'px'}}catch(e){}};
    f.addEventListener('load',()=>{fit();try{const ro=new ResizeObserver(fit);ro.observe(f.contentDocument.body);ro.observe(f.contentDocument.documentElement)}catch(e){setInterval(fit,1000)}});
    addEventListener('resize',fit);})();
  </script>
<?php elseif ($m['tipo'] === 'plano'): ?>
  <main class="cardx plano" style="margin-top:0">
    <div id="statusTopo" class="statusTopo" aria-live="polite"></div>
    <div id="andamento" class="andamento"></div>
    <ol id="passosEt" class="passos-et" aria-label="Itens para aprovar"></ol>
    <nav id="indice" class="indice" aria-label="Itens para aprovar"></nav>
    <?= $fragmento ?>
    <nav id="navEt" class="nav-et" aria-label="Navegar entre os itens"></nav>
    <section class="aprov" aria-labelledby="aprov-t">
      <h3 id="aprov-t" tabindex="-1">Aprovação</h3>
      <p class="who" style="margin:0 0 6px"><?= count(isset($plano['aprovacao']) ? $plano['aprovacao'] : []) > 1 ? 'Aprove cada item ou peça ajuste no que precisar mudar.' : 'Aprove ou peça ajuste.' ?> A MV recebe a resposta na hora.</p>
      <div id="itens"></div>
    </section>
  </main>
<?php endif; ?>
<?php if ($m['tipo'] === 'plano' || $comProposta): ?>
  <div class="toast" id="toast" role="status"></div>
  <script>
  (function(){
    const PROJ=<?= json_encode($p) ?>,API='api.php?p='+encodeURIComponent(PROJ);
    const ITENS=<?= json_encode(isset($plano['aprovacao']) ? $plano['aprovacao'] : [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const ROT=<?= json_encode(!empty($plano['rotulo']) ? $plano['rotulo'] : 'Plano de mídia', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const SEMV=<?= !empty($plano['sem_valor']) ? 'true' : 'false' ?>;
    const semValor=it=>SEMV||!!it.sem_valor;
    let REV={},CSRF='',CUR=-1;
    const SECOES=ITENS.map(it=>it.ancora?document.getElementById(it.ancora):null);
    const ETAPAS=ITENS.length>1&&SECOES.every(x=>x&&x.classList.contains('bloco'))&&[...document.querySelectorAll('.plano .bloco')].every(b=>SECOES.includes(b));
    if(ETAPAS){document.querySelector('.plano').classList.add('etapas');const b0=SECOES[0];b0.parentNode.insertBefore(document.getElementById('andamento'),b0);b0.parentNode.insertBefore(document.getElementById('passosEt'),b0)}
    const est=it=>(((REV[it.id]||{}).plano)||{}).s||'pendente';
    const $=s=>document.querySelector(s);
    const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const LBL={pendente:'Aguardando aprovação',aprovado:'Aprovado',ajuste:'Ajuste pedido'};
    const MV=<?= eh_mv($u) ? 'true' : 'false' ?>,PODE=<?= $pode ? 'true' : 'false' ?>,FUSO=<?= js(fuso_projeto($p)) ?>;
    function toast(t){const e=$('#toast');e.textContent=t;e.classList.add('on');clearTimeout(e._t);e._t=setTimeout(()=>e.classList.remove('on'),2400)}
    function who(o){if(!o||!o.at)return'';return esc(o.by||'')+' · '+new Date(o.at).toLocaleString('pt-BR',{timeZone:FUSO,day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})}
    function topo(){if(!ITENS.length)return;const st=ITENS.map(it=>((REV[it.id]||{}).plano||{}).s||'pendente');
      const n=st.length,ok=st.filter(x=>x==='aprovado').length,aj=st.filter(x=>x==='ajuste').length,pe=n-ok-aj;
      const s=ok===n?'aprovado':aj?'ajuste':'pendente';const um=n===1;const o1=((REV[ITENS[0].id]||{}).plano)||{};
      let t;
      if(s==='aprovado')t=um?`${ROT}: aprovado${o1.valor?' · '+esc(o1.valor):''}`:`${ROT}: todos os ${n} itens aprovados`;
      else if(s==='ajuste')t=MV?`O cliente pediu ajuste em ${um?'este item':aj+' de '+n+' itens'}.`:`Você pediu ajuste em ${um?'este item':aj+' de '+n+' itens'}. A MV vai revisar.`;
      else t=MV?`Esperando aprovação do cliente${um?'':': '+pe+' de '+n+' itens'}.`:(um?'Este item está esperando sua aprovação.':`${pe} de ${n} itens esperando sua aprovação.`);
      $('#statusTopo').className='statusTopo '+s;$('#statusTopo').innerHTML=`<span>${t}</span>${s==='aprovado'?'':`<a href="#${esc(((ITENS.find(it=>(((REV[it.id]||{}).plano)||{}).s!=='aprovado')||{}).ancora)||'aprov-t')}">Ir para a aprovação ↓</a>`}`}
    function itemHTML(it,inline,idx){const o=(REV[it.id]||{}).plano||{};const s=o.s||'pendente';
      const prox=inline&&s==='aprovado'?ITENS.slice(idx+1).concat(ITENS.slice(0,idx)).find(x=>((((REV[x.id]||{}).plano)||{}).s||'pendente')==='pendente'):null;
      const q=inline?(s==='aprovado'?'✓ Aprovado':s==='ajuste'?'Ajuste pedido':'Aprova este item?'):esc(it.titulo);
      const outro=!semValor(it)&&o.valor&&it.valor_proposto&&o.valor!==it.valor_proposto;
      const acoes=!PODE?'':`${semValor(it)?'':`<div class="valor" ${outro?'':'hidden'}><label for="v-${esc(it.id)}">Valor aprovado</label><input id="v-${esc(it.id)}" inputmode="decimal" value="${esc(o.valor||it.valor_proposto||'')}"></div>`}
        ${MV&&s==='ajuste'?`<div class="acts"><button class="btn primary" data-a="feito">Ajuste feito: devolver para aprovação</button></div>`:''}<div class="acts principal"><button class="btn ok" data-a="ok">${semValor(it)||outro||!it.valor_proposto?(semValor(it)?'Aprovar':'Aprovar com este valor'):'Aprovar '+esc(it.valor_proposto)}</button><button class="btn adj" data-a="ask">${s==='ajuste'?'Editar pedido de ajuste':'Pedir ajuste'}</button></div>${semValor(it)||outro?'':`<button class="mudar outro" data-a="outro">Aprovar outro valor</button>`}
        <div class="ask"><label class="who" for="n-${esc(it.id)}">O que precisa mudar?</label><textarea id="n-${esc(it.id)}" rows="3">${esc(s==='ajuste'?o.note||'':'')}</textarea><div class="acts"><button class="btn primary" data-a="adj">Enviar pedido de ajuste</button><button class="btn" data-a="cancel">Cancelar</button></div></div>`;
      return `<div class="item ${inline?'decisao ':''}${s}${s==='aprovado'?' fechado':''}" data-id="${esc(it.id)}"><div class="d-top"><span class="${inline?'d-q':''}">${inline?q:'<b>'+q+'</b>'}</span>${inline?'':`<span class="pill ${s}">${LBL[s]}</span>`}</div>
        <div class="who">${who(o)}</div>${s==='ajuste'&&o.note?`<div class="feedback">${esc(o.note)}</div>`:''}${s==='aprovado'&&o.valor?`<div class="valorok">Valor aprovado: <b>${esc(o.valor)}</b></div>`:''}
        ${acoes}${s==='aprovado'&&PODE?`<button class="mudar" data-a="mudar">Mudar resposta</button>`:''}${prox&&prox.ancora?` <a class="prox" href="#${esc(prox.ancora)}">Próximo para aprovar: ${esc(prox.titulo)} ↓</a>`:''}</div>`}
    function indice(){const box=$('#indice');if(!box)return;if(ITENS.length<2||!ITENS.some(it=>it.ancora)){box.innerHTML='';return}
      box.innerHTML='<div class="ih">O que aprovar nesta página</div>'+ITENS.map((it,i)=>{const s=(((REV[it.id]||{}).plano)||{}).s||'pendente';
        return `<a class="${s}" href="#${esc(it.ancora||'aprov-t')}"><span class="nn">${s==='aprovado'?'✓':s==='ajuste'?'!':i+1}</span><span>${esc(it.titulo)}</span><span class="pill ${s}">${LBL[s]}</span></a>`}).join('')}
    function etapas(){if(!ETAPAS)return;if(CUR<0){const h=decodeURIComponent(location.hash.slice(1));const hi=ITENS.findIndex(it=>it.ancora===h);const pi=ITENS.findIndex(it=>est(it)==='pendente');CUR=hi>=0?hi:(pi>=0?pi:0)}
      SECOES.forEach((b,i)=>b.hidden=i!==CUR);
      const n=ITENS.length,resp=ITENS.filter(it=>est(it)!=='pendente').length;
      $('#andamento').innerHTML=`<p>Item ${CUR+1} de ${n} <span>· ${resp} de ${n} respondidos</span></p><div class="trilho" role="img" aria-label="${resp} de ${n} itens respondidos"><i style="width:${Math.round(resp/n*100)}%"></i></div>`;
      $('#passosEt').innerHTML=ITENS.map((it,i)=>{const s=est(it);return `<li><button type="button" class="${s}" data-ir="${i}" ${i===CUR?'aria-current="step"':''}><span class="nn">${s==='aprovado'?'✓':s==='ajuste'?'!':i+1}</span>${esc(it.curto||it.titulo)}<span class="sr"> · ${LBL[s]}</span></button></li>`}).join('');
      const at=document.querySelector('.passos-et [aria-current=step]');if(at)at.scrollIntoView({block:'nearest',inline:'center'});
      $('#navEt').innerHTML=`<button type="button" class="btn link" data-ir="${CUR-1}" ${CUR<=0?'disabled':''}>← Item anterior</button><button type="button" class="btn link" data-ir="${CUR+1}" ${CUR>=n-1?'disabled':''}>Próximo item →</button>`}
    function irPara(i){if(!ETAPAS||i<0||i>=ITENS.length)return;CUR=i;try{history.replaceState(null,'','#'+ITENS[i].ancora)}catch(e){}etapas();$('#andamento').scrollIntoView({behavior:'smooth',block:'start'})}
    function proximoPendente(){for(let j=1;j<=ITENS.length;j++){const i=(CUR+j)%ITENS.length;if(est(ITENS[i])==='pendente')return i}return -1}
    function render(){topo();indice();
      const fora=[];
      ITENS.forEach((it,i)=>{const slot=document.querySelector(`.aprova-aqui[data-item="${CSS.escape(it.id)}"]`);
        if(slot)slot.innerHTML=itemHTML(it,true,i);else fora.push(itemHTML(it,false,i))});
      $('#itens').innerHTML=fora.join('');
      $('.aprov').hidden=!fora.length;etapas();
      const eb=document.querySelector('.proposta .eyebrow');if(eb){const tudo=ITENS.every(it=>est(it)==='aprovado');eb.textContent=tudo?'✓ Proposta aprovada':'Proposta para aprovar';eb.classList.toggle('ok',tudo)}
    }
    async function load(){try{const r=await fetch(API,{credentials:'same-origin',cache:'no-store'});if(r.status===401){location.href='./';return}const j=await r.json();CSRF=j.csrf;REV=j.rev||{};render()}catch(e){toast('Não foi possível carregar as aprovações.')}}
    async function send(id,status,nota,valor){try{const r=await fetch(API,{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',body:JSON.stringify({csrf:CSRF,id,campo:'plano',status,nota,valor})});const j=await r.json().catch(()=>({}));
      if(r.status===401){location.href='./';return false}if(!r.ok){toast(j.erro||'Não foi possível salvar.');return false}REV=j.rev||REV;render();return true}catch(e){toast('Sem conexão. A ação não foi salva.');return false}}
    document.addEventListener('click',ev=>{const b=ev.target.closest('button[data-ir]');if(b){irPara(+b.dataset.ir)}});
    document.addEventListener('click',async ev=>{const b=ev.target.closest('button[data-a]');if(!b)return;const box=b.closest('.item');const id=box.dataset.id;const a=b.dataset.a;
      if(a==='mudar'){box.classList.remove('fechado');b.remove();return}
      if(a==='outro'){const v=box.querySelector('.valor');v.hidden=false;v.querySelector('input').focus();box.querySelector('[data-a=ok]').textContent='Aprovar com este valor';b.remove();return}
      if(a==='ask'){box.querySelector('.ask').classList.add('open');box.querySelector('textarea').focus();return}
      if(a==='cancel'){box.querySelector('.ask').classList.remove('open');return}
      if(a==='ok'){const inp=box.querySelector('.valor input');const v=inp?inp.value.trim():'';if(inp&&!v){toast('Informe o valor aprovado.');inp.focus();return}b.disabled=true;if(await send(id,'aprovado','',v)){if(ETAPAS){const nx=proximoPendente();if(nx>=0){toast('Aprovado. Indo para o próximo item.');setTimeout(()=>irPara(nx),700)}else toast('Tudo respondido. Obrigado!')}else toast('Aprovado. Obrigado!')}b.disabled=false;return}
      if(a==='feito'){b.disabled=true;if(await send(id,'pendente','Ajuste feito pela MV'))toast('Devolvido para o cliente aprovar.');b.disabled=false;return}
      if(a==='adj'){const n=box.querySelector('textarea').value.trim();if(!n){toast('Escreva o que precisa mudar.');return}b.disabled=true;if(await send(id,'ajuste',n))toast('Pedido de ajuste enviado.');b.disabled=false}});
    addEventListener('hashchange',()=>{const i=ITENS.findIndex(it=>it.ancora===decodeURIComponent(location.hash.slice(1)));if(ETAPAS&&i>=0&&i!==CUR){CUR=i;etapas()}});
    load();setInterval(()=>{if(!document.hidden&&!document.querySelector('.ask.open'))load()},30000);
  })();
  </script>
<?php endif; ?>
</div>
<?= rodape_html('MV Marketing · ' . $nome, isset($info['periodo']) ? $info['periodo'] : '') ?>
</body>
</html>
