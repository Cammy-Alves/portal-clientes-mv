<?php
/** Aba Posts: aprovação um a um (lista) e calendário do mês (agenda). */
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
$mp = modulo_por_tipo($p, 'posts');
$modAtual = isset($_GET['m']) ? (string)$_GET['m'] : ($mp ? $mp['id'] : 'conteudo');
$filtroIni = isset($_GET['f']) && in_array($_GET['f'], ['int', 'pend', 'adj', 'ok', 'all'], true) ? $_GET['f'] : 'all';
$visao = isset($_GET['v']) && $_GET['v'] === 'agenda' ? 'agenda' : 'lista';
$rev0 = estado_revisoes($p);
?><!DOCTYPE html>
<html lang="pt-BR">
<head><?= cabeca_html("Posts | $nome · " . NOME_PORTAL) ?>
<style>
.barra{max-width:1240px;margin:0 auto;padding:28px 32px 0;display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap}
.barra h1{margin:0;font-size:clamp(28px,3vw,36px);font-weight:900}
.barra .res{margin:6px 0 0;color:var(--suave)}
.troca{display:inline-flex;background:#fff;border-radius:12px;box-shadow:var(--sombra);padding:4px;gap:4px}
.troca button{font:600 16px Poppins,sans-serif;border:0;background:none;color:var(--ink);padding:10px 18px;border-radius:9px;min-height:46px;cursor:pointer}
.troca button[aria-pressed=true]{background:var(--ink);color:#fff}
.area{max-width:1240px;margin:0 auto;padding:20px 32px 56px}
@media(max-width:640px){.barra,.area{padding-left:18px;padding-right:18px}}

/* um post por vez */
.andamento{display:flex;align-items:center;gap:12px 20px;flex-wrap:wrap;padding:0 0 18px;border-bottom:1px solid var(--linha)}
.andamento p{margin:0;font-weight:600;font-size:18px}.andamento p span{font-weight:400;color:var(--suave)}
.andamento .trilho{flex:1 1 200px;height:10px;border-radius:5px;background:var(--claro2);overflow:hidden}
.andamento .trilho i{display:block;height:100%;background:var(--rosa);border-radius:5px}
.todos{padding:18px 0 8px;border-bottom:1px solid var(--linha)}
.todos .pilulas{margin-bottom:8px}.todos .pilulas button{font-size:15px;min-height:44px}
ol.lista{list-style:none;margin:0;padding:0;max-height:56vh;overflow:auto;columns:2 380px;column-gap:28px}
ol.lista li{break-inside:avoid}
.mes{font-weight:600;font-size:13px;letter-spacing:.16em;text-transform:uppercase;color:var(--ameixa);margin:14px 6px 4px}
.linha{display:grid;grid-template-columns:46px minmax(0,1fr);gap:10px;align-items:center;padding:10px 8px;border-radius:10px;border:0;width:100%;text-align:left;font:inherit;color:inherit;background:transparent;cursor:pointer}
.linha .d{font:700 21px/1 Poppins,sans-serif;text-align:center}.linha .d small{display:block;font:400 12px Poppins,sans-serif;color:var(--suave);margin-top:4px}
.linha .t{font-size:15px;line-height:1.35;font-weight:600}.linha .t .sub{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:5px;font-size:13px;font-weight:400;color:var(--suave)}
.linha .st{font-size:12.5px;padding:2px 10px}
.linha:hover{background:var(--claro)}.linha[aria-current=true]{background:var(--claro);box-shadow:inset 4px 0 0 var(--rosa)}
.post{display:grid;grid-template-columns:minmax(0,440px) minmax(0,1fr);gap:clamp(28px,4vw,56px);padding-top:28px;align-items:start}
.post .dir{display:flex;flex-direction:column;gap:22px;max-width:620px}
.etq{margin:0 0 8px;font-size:15px;font-weight:600;letter-spacing:.04em}
.post h2{margin:0;font-size:clamp(23px,2.2vw,28px);line-height:1.25;font-weight:700;text-wrap:balance}
.meta{color:var(--suave);font-size:16px;margin-top:6px}
.leg h3{font-size:15px;letter-spacing:.12em;text-transform:uppercase;color:var(--ameixa);margin:0 0 8px;display:flex;justify-content:space-between;align-items:center;gap:8px}
.texto{white-space:pre-wrap;font-size:17px;line-height:1.7}
.texto.curta{display:-webkit-box;-webkit-line-clamp:6;-webkit-box-orient:vertical;overflow:hidden}
textarea.leg-ed{min-height:360px}
.estado{display:flex;flex-direction:column;gap:14px;padding-top:20px;border-top:3px solid var(--claro2)}
.estado b{font-size:19px}.estado .quando{font-size:15px;color:var(--texto2)}.estado a{font-weight:600}
.estado.aguardando{border-top-color:var(--ameixa)}.estado.ajuste,.estado.interno_ajuste{border-top-color:var(--aj-tx)}.estado.aprovado,.estado.publicado,.estado.programado{border-top-color:var(--ok-tx)}.estado.interno{border-top-color:#C98A12}
.estado .acoes .btn{flex:1 1 200px}
.navp{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}
.fone{border-radius:14px;background:#000;overflow:hidden;aspect-ratio:9/16;max-height:76vh;width:100%}
.fone video{width:100%;height:100%;display:block;object-fit:contain;background:#000}
.vazio{aspect-ratio:4/5;border-radius:14px;border:2px dashed #CDB7D6;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:24px;color:var(--suave)}
.vazio b{color:var(--ink);font-size:17px;margin-bottom:6px}
.slides{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;border-radius:12px}
.slides::-webkit-scrollbar{display:none}
.slides figure{flex:0 0 100%;margin:0;scroll-snap-align:center;display:flex;flex-direction:column;align-items:center}
.slides img,.arte img{width:100%;max-height:76vh;border-radius:12px;display:block;object-fit:contain}
.slides figcaption{font-size:15px;font-weight:600;margin:0 0 8px;text-align:center}
.passa{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:12px}
.passa b{font-size:16px}
.passa button{width:52px;height:52px;border-radius:50%;border:0;background:#fff;box-shadow:inset 0 0 0 2px var(--ink);font:600 22px/1 Poppins,sans-serif;color:var(--ink);cursor:pointer}
.passa button:disabled{opacity:.3;cursor:default}
.dica-s{font-size:15px;color:var(--suave);margin:8px 0 0}
.partes{font-size:15px;color:var(--suave)}
.pedido{box-shadow:inset 3px 0 0 var(--aj-tx);padding:6px 0 6px 14px;font-size:16px;white-space:pre-wrap;margin-top:10px}
.pergunta{display:none;padding-top:4px}.pergunta.aberta{display:block}
.pergunta .onde{display:flex;gap:18px;flex-wrap:wrap;margin:8px 0 10px}
.pergunta .efeito{margin:0 0 10px;font-size:15px;color:var(--suave)}
.caixa-mv{margin-top:40px;border-top:2px dashed #CDB7D6;padding-top:20px}
.caixa-mv h4{margin:0 0 8px;font-size:13px;letter-spacing:.14em;text-transform:uppercase;color:var(--ameixa)}
.caixa-mv .lin{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:10px}
.caixa-mv .lin>span{min-width:96px;font-size:15px;color:var(--suave)}
.caixa-mv input[type=url]{flex:1 1 240px}.caixa-mv input[type=date]{max-width:200px}
.seg{display:inline-flex;border-radius:10px;box-shadow:inset 0 0 0 1.5px var(--linha);overflow:hidden}
.seg button{font:600 14px Poppins,sans-serif;border:0;background:#fff;padding:9px 14px;cursor:pointer;min-height:42px;color:var(--ink)}
.seg button[aria-pressed=true]{background:var(--ink);color:#fff}
.pautas{margin-top:12px;border-top:1px solid var(--linha);padding-top:8px}
.pautas summary{cursor:pointer;font-size:14px;font-weight:600;color:var(--ameixa);padding:8px 4px}
.pautas ul{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px}
.pautas li{padding:6px 0;font-size:14px;color:var(--suave);border-bottom:1px solid var(--linha)}.pautas li b{display:block;color:var(--ink)}
@media(max-width:900px){.post{grid-template-columns:1fr}.post>.peca{max-width:440px;width:100%;margin:0 auto}}

/* agenda */
.resumo4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px}
.resumo4 div{border-top:3px solid var(--claro2);padding:12px 2px 0}
.resumo4 b{display:block;font-size:30px;line-height:1.1}.resumo4 span{font-size:15px;color:var(--suave)}
@media(max-width:700px){.resumo4{grid-template-columns:1fr 1fr}}
.mes-cab{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;flex-wrap:wrap}
.mes-cab h2{margin:0;font-size:24px;font-weight:700}
.cal{background:#fff;border-radius:var(--raio);box-shadow:var(--sombra);overflow:hidden}
.cal .sem{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));background:var(--fundo);border-bottom:1px solid var(--linha)}
.cal .sem span{padding:10px 12px;font-size:14px;font-weight:600;color:var(--suave)}
.cal .dias{display:grid;grid-template-columns:repeat(7,minmax(0,1fr))}
.cal .dia{min-height:124px;border-right:1px solid var(--linha);border-bottom:1px solid var(--linha);padding:8px;display:flex;flex-direction:column;gap:6px}
.cal .dia:nth-child(7n){border-right:0}
.cal .dia.fora{background:#FBF9FC}.cal .dia.fora .num{color:#B5A9BB}
.cal .num{font-size:15px;font-weight:600;color:var(--texto2)}
.cal .dia.hoje .num{background:var(--rosa);color:#fff;border-radius:999px;width:30px;height:30px;display:grid;place-items:center}
.chip{display:block;width:100%;text-align:left;border:0;border-radius:8px;padding:6px 8px;font:600 13.5px/1.3 Poppins,sans-serif;cursor:pointer}
.chip small{display:block;font-weight:500;font-size:12px;opacity:.9}
.chip.aguardando{background:var(--esp-bg);color:var(--esp-tx);box-shadow:inset 0 0 0 2px #CDB7D6}
.chip.ajuste{background:var(--aj-bg);color:var(--aj-tx)}
.chip.aprovado{background:var(--ok-bg);color:var(--ok-tx)}
.chip.programado{background:var(--prog-bg);color:var(--prog-tx)}
.chip.publicado{background:var(--ok-tx);color:#fff}
.chip.producao{background:var(--prod-bg);color:var(--prod-tx)}
.chip.interno{background:#FFF3D6;color:#6E4300;box-shadow:inset 0 0 0 2px #EBCB85}.chip.interno_ajuste{background:var(--aj-bg);color:var(--aj-tx)}
.chip:hover{filter:brightness(.96)}
.chip[draggable=true]{cursor:grab}.chip.arrastando{opacity:.4}
.cal .dia.alvo{background:var(--claro);box-shadow:inset 0 0 0 3px var(--rosa)}
.mes-cab .acoes button.alvo{box-shadow:inset 0 0 0 3px var(--rosa)}
.dica-cal{margin:0 0 10px;color:var(--suave);font-size:15px}
.legenda-cores{display:flex;gap:10px;flex-wrap:wrap;margin-top:14px}
.agenda-lista{list-style:none;margin:0;padding:0}
.agenda-lista li button{width:100%;display:grid;grid-template-columns:120px minmax(0,1fr) auto;gap:14px;align-items:center;padding:14px 10px;border:0;border-bottom:1px solid var(--linha);background:none;font:inherit;color:inherit;text-align:left;cursor:pointer}
.agenda-lista li button:hover{background:var(--fundo)}
@media(max-width:820px){.cal .sem{display:none}.cal .dias{grid-template-columns:1fr}.cal .dia{min-height:0;border-right:0}.cal .dia.vazio-m{display:none}.cal .dia.fora{display:none}}
</style>
</head>
<body>
<?= topo_html($u, $p, $info, $modAtual, pendencias($p, $rev0)) ?>
<div class="barra">
  <div><h1 id="titulo">Posts</h1><p class="res" id="resumo">Carregando…</p></div>
  <div class="acoes">
  <div class="troca" role="group" aria-label="Como ver os posts"><button data-v="lista" aria-pressed="<?= $visao === 'lista' ? 'true' : 'false' ?>">Um a um</button><button data-v="agenda" aria-pressed="<?= $visao === 'agenda' ? 'true' : 'false' ?>">Calendário</button></div>
  </div>
</div>
<div class="area">
  <?php if (!$pode): ?><div class="aviso">Seu acesso a este projeto é de leitura: você vê os posts, e a aprovação fica com quem aprova pela sua empresa.</div><?php endif; ?>
  <div id="v-lista" <?= $visao === 'agenda' ? 'hidden' : '' ?>>
    <div class="andamento" id="progresso"></div>
    <div class="todos" id="todos" hidden>
      <div class="pilulas" role="group" aria-label="Filtrar posts">
        <?php if ($mv): ?><button data-f="int" aria-pressed="false">Revisão interna</button><?php endif; ?>
        <button data-f="pend" aria-pressed="false"><?= $mv ? 'Com o cliente' : 'Para aprovar' ?></button>
        <button data-f="adj" aria-pressed="false">Em ajuste</button>
        <button data-f="ok" aria-pressed="false">Aprovados</button>
        <button data-f="all" aria-pressed="false">Todos</button>
      </div>
      <ol class="lista" id="lista"></ol>
      <?php if ($mv && !empty($info['backlog'])): ?><details class="pautas"><summary>Próximas pautas · só a MV vê</summary>
        <?php foreach ($info['backlog'] as $grupo): ?><p class="mes"><?= h($grupo['titulo']) ?></p>
        <ul><?php foreach ($grupo['itens'] as $it): ?><li><b><?= h($it['nome']) ?></b><?= h(isset($it['texto']) ? $it['texto'] : '') ?><?= !empty($it['tag']) ? ' · ' . h($it['tag']) : '' ?></li><?php endforeach; ?></ul>
        <?php endforeach; ?>
      </details><?php endif; ?>
    </div>
    <section id="detalhe" aria-live="polite"><p class="suave">Carregando…</p></section>
  </div>
  <div id="v-agenda" <?= $visao === 'lista' ? 'hidden' : '' ?>>
    <div class="resumo4" id="resumo4"></div>
    <div class="mes-cab">
      <h2 id="mes-titulo"></h2>
      <div class="acoes"><button class="btn peq" data-mes="-1">← Mês anterior</button><button class="btn peq" data-mes="0">Hoje</button><button class="btn peq" data-mes="1">Próximo mês →</button></div>
    </div>
    <?php if ($mv): ?><p class="dica-cal">Para mudar a data, arraste o post até o dia novo. Para outro mês, segure o post sobre "Próximo mês" ou "Mês anterior".</p><?php endif; ?>
    <div class="cal" id="cal"></div>
    <div class="legenda-cores" aria-label="Cores">
      <span class="st aguardando"><?= $mv ? 'Com o cliente' : 'Esperando você' ?></span><span class="st ajuste"><?= $mv ? 'Ajuste pedido' : 'Em ajuste pela MV' ?></span><span class="st aprovado">Aprovado</span><span class="st programado">Programado</span><span class="st publicado">Publicado</span><span class="st producao">Em produção</span><?php if ($mv): ?><span class="st interno">Revisão interna</span><?php endif; ?>
    </div>
    <?php if ($mv): ?><p style="margin-top:18px"><button class="btn link" id="abrir-datas" aria-expanded="false" aria-controls="datas">Mover vários posts de uma vez</button></p><?php endif; ?>
  <?php if ($mv): ?><section id="datas" hidden style="margin-top:8px;padding-top:20px;border-top:1px solid var(--linha)" aria-labelledby="t-datas">
    <h2 id="t-datas" class="t" style="font-size:22px">Mudar datas em massa</h2>
    <p class="suave" style="margin:4px 0 14px">Escolha os posts e quantos dias mover. O cliente vê as datas novas na hora. Dá para desfazer movendo de volta.</p>
    <div class="acoes" style="margin-bottom:12px"><label for="dias" style="font-weight:600">Mover</label>
      <button class="btn peq" type="button" data-dias="-1" aria-label="Um dia a menos">−</button><input id="dias" type="number" value="7" min="-120" max="120" style="width:96px;text-align:center"><button class="btn peq" type="button" data-dias="1" aria-label="Um dia a mais">+</button>
      <span>dias <span class="suave">(número negativo volta para trás)</span></span></div>
    <div class="pilulas" style="margin-bottom:10px"><button type="button" data-sel="nao_pub">Todos ainda não publicados</button><button type="button" data-sel="esp">Só os que esperam o cliente</button><button type="button" data-sel="nada">Desmarcar todos</button></div>
    <div id="datas-lista" style="max-height:360px;overflow:auto;border-top:1px solid var(--linha)"></div>
    <div class="acoes" style="margin-top:16px"><button class="btn prim" id="mover-datas" type="button">Mover</button><button class="btn" type="button" id="fechar-datas">Cancelar</button><span class="dica" id="datas-aviso" aria-live="polite"></span></div>
  </section><?php endif; ?>
  </div>
</div>
<?= rodape_html('MV Marketing · ' . $nome, isset($info['periodo']) ? $info['periodo'] : '') ?>
<div class="toast" id="toast" role="status"></div>
<script>
{
// AUTO: projeto da própria MV; a equipe aprova como cliente (Posts mostra Aprovar / Pedir ajuste para a MV).
const AUTO=<?= !empty($info['autoaprovacao']) ? 'true' : 'false' ?>,EQ=<?= $mv ? 'true' : 'false' ?>,MV=EQ&&!AUTO,PODE=<?= $pode ? 'true' : 'false' ?>,FUSO=<?= js(fuso_projeto($p)) ?>,HOJE=<?= js(hoje_projeto($p)) ?>;
const MES=['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];
const DIAS={seg:'segunda',ter:'terça',qua:'quarta',qui:'quinta',sex:'sexta',sab:'sábado','sáb':'sábado',dom:'domingo'};
const RODAPE=<?= js(isset($info['rodape']) ? (string)$info['rodape'] : '') ?>,RODAPE_EXC=<?= js(isset($info['rodape_excecoes']) ? $info['rodape_excecoes'] : []) ?>;
const PROJ=<?= js($p) ?>,API='api.php?p='+encodeURIComponent(PROJ);
let DATA=<?= js(posts_do_projeto($p)) ?>;
let REV=<?= js((object)$rev0) ?>,cur=null,filtro=<?= js($filtroIni) ?>,visao=<?= js($visao) ?>,CSRF=<?= js($_SESSION['csrf']) ?>,ocupado=false,editando=false;
const M=f=>f?'midia.php?p='+encodeURIComponent(PROJ)+'&f='+encodeURIComponent(String(f).replace(/^media\//,'')):'';
DATA.forEach(r=>{r.media=M(r.media);r.poster=M(r.poster);if(r.slides)r.slides=r.slides.map(M)});
const $=s=>document.querySelector(s);
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fmtD=iso=>{const [y,m,d]=iso.split('-');return {d:+d,m:+m-1,y:+y}};
const part=(id,k)=>(REV[id]||{})[k]||{};
const ps=(id,k)=>part(id,k).s||'pendente';
const o_peca=r=>r.kind==='video'?'o vídeo':'a arte', no_peca=r=>r.kind==='video'?'No vídeo':'Na arte';
const interno=r=>part(r.id,'interno').s||(r.interno?'revisao':'liberado');
function status(r){const pub=ps(r.id,'publicacao');if(pub==='publicado')return'publicado';if(!r.media)return'producao';
  const it=interno(r);if(it!=='liberado')return EQ?(it==='ajuste'?'interno_ajuste':'interno'):'producao';
  const a=ps(r.id,'arte'),l=ps(r.id,'legenda');if(a==='ajuste'||l==='ajuste')return'ajuste';
  if(a==='aprovado'&&l==='aprovado')return pub==='programado'?'programado':'aprovado';return'aguardando'}
const LBL={aguardando:MV?'Com o cliente':'Esperando você',ajuste:MV?'Ajuste pedido':'Em ajuste pela MV',aprovado:'Aprovado',programado:'Programado',publicado:'Publicado',producao:'Em produção',interno:'Revisão interna',interno_ajuste:'Ajuste interno'};
const GRUPO=k=>k==='aguardando'?'pend':k==='ajuste'?'adj':(k==='aprovado'||k==='programado'||k==='publicado')?'ok':(k==='interno'||k==='interno_ajuste')?'int':'outro';
const quando=o=>o&&o.at?new Date(o.at).toLocaleString('pt-BR',{timeZone:FUSO,day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'}):'';
function toast(t){const e=$('#toast');e.textContent=t;e.classList.add('on');clearTimeout(e._t);e._t=setTimeout(()=>e.classList.remove('on'),3000)}
function revTxt(r){const t=(REV[r.id]||{}).texto;return t&&t.v!=null?t.v:null}
function capOf(r){const v=revTxt(r);return v!=null?v:r.caption}
function contagem(){const c={aguardando:0,ajuste:0,aprovado:0,programado:0,publicado:0,producao:0,interno:0,interno_ajuste:0};DATA.forEach(r=>c[status(r)]++);return c}
function resumo(){const c=contagem();const p=[];
  if(c.aguardando)p.push(`<b style="color:var(--ameixa)">${c.aguardando} ${MV?'com o cliente':(PODE?'para você aprovar':'esperando aprovação')}</b>`);
  if(MV&&c.interno+c.interno_ajuste)p.push(`<b style="color:#6E4300">${c.interno+c.interno_ajuste} na revisão interna</b>`);
  if(c.ajuste)p.push(`${c.ajuste} em ajuste`);p.push(`${c.aprovado+c.programado+c.publicado} aprovados`);
  $('#resumo').innerHTML=DATA.length+' posts · '+p.join(' · ');
  document.querySelectorAll('[data-f]').forEach(b=>{b.setAttribute('aria-pressed',b.dataset.f===filtro);if(b.dataset.f==='int')b.textContent='Revisão interna'+(c.interno+c.interno_ajuste?` (${c.interno+c.interno_ajuste})`:'');if(b.dataset.f==='pend')b.textContent=(MV?'Com o cliente':'Para aprovar')+(c.aguardando?` (${c.aguardando})`:'')});
  $('#resumo4').innerHTML=[[c.aguardando,MV?'com o cliente':(PODE?'esperando você':'esperando aprovação')],[c.ajuste,MV?'ajustes pedidos':'em ajuste pela MV'],[c.programado,c.programado===1?'programado':'programados'],[c.publicado,c.publicado===1?'publicado':'publicados']].map(([n,t])=>`<div><b>${n}</b><span>${t}</span></div>`).join('')}
function renderLista(){let html='',ultM=-1;
  DATA.forEach((r,i)=>{const k=status(r);if(filtro!=='all'&&GRUPO(k)!==filtro)return;const f=fmtD(r.date);
    if(f.m!==ultM){html+=`<li class="mes">${MES[f.m]} ${f.y}</li>`;ultM=f.m}
    html+=`<li><button class="linha" data-i="${i}" aria-current="${cur===i}"><span class="d">${String(f.d).padStart(2,'0')}<small>${esc(r.wd)}</small></span><span class="t">${esc(r.title)}<span class="sub">${esc(String(r.fmt||'').split(' · ')[0])}<span class="st ${k}">${LBL[k]}</span></span></span></button></li>`});
  $('#lista').innerHTML=html||`<li class="suave" style="padding:10px 6px">${filtro==='pend'?(MV?'Nada com o cliente.':'Nada esperando você. Tudo em dia!'):filtro==='int'?'Nada na revisão interna.':'Nenhum post aqui.'}</li>`}
function estadoHTML(r,k){const a=part(r.id,'arte'),l=part(r.id,'legenda'),pub=part(r.id,'publicacao');
  if(k==='publicado')return `<div><b>Publicado</b><div class="quando">${quando(pub)}</div></div>${pub.valor?`<a href="${esc(pub.valor)}" target="_blank" rel="noopener">Ver o post publicado ↗</a>`:''}`;
  if(k==='programado')return `<div><b>Aprovado e programado</b><div class="quando">Vai ao ar em ${fmtD(r.date).d} de ${MES[fmtD(r.date).m]}</div></div>`;
  if(k==='aprovado'){const ult=[a,l].filter(x=>x.at).sort((x,y)=>x.at<y.at?1:-1)[0];return `<div><b>Aprovado</b><div class="quando">${ult?esc(ult.by)+' · '+quando(ult):''}</div></div>`}
  if(k==='ajuste'){const notas=[['arte',a],['legenda',l]].filter(([,o])=>o.s==='ajuste');
    return `<div style="flex:1 1 100%"><b>${MV?'Ajuste pedido pelo cliente':'Pedido de ajuste enviado. A MV está cuidando disso.'}</b>${notas.map(([kk,o])=>`<div class="pedido"><b style="font-size:14px">${kk==='arte'?no_peca(r):'Na legenda'}:</b> ${esc(o.note)}<div class="quando">${esc(o.by)} · ${quando(o)}</div></div>`).join('')}</div>`}
  if(k==='interno'){const o=part(r.id,'interno');const volta=/Ajuste interno feito/.test(o.note||'');
    return `<div style="flex:1 1 320px"><b>Revisão interna da MV</b><div class="quando">${volta?'Ajuste feito. Confira de novo antes de liberar.':'O cliente ainda não vê este post. Revise e libere.'}${o.at?' · '+esc(o.by)+' · '+quando(o):''}</div></div>
    <div class="acoes"><button class="btn ok" data-int="liberado">Aprovar e liberar para o cliente</button><button class="btn" data-a="pedirint">Pedir ajuste interno</button></div>
    <div class="pergunta" id="pergunta-int" style="flex:1 1 100%"><label class="campo" for="nota-int" style="margin-top:0">O que precisa mudar antes de ir para o cliente?</label><textarea id="nota-int" rows="3"></textarea>
    <div class="acoes" style="margin-top:12px"><button class="btn prim" data-int="ajuste">Enviar pedido de ajuste interno</button><button class="btn" data-a="cancelarint">Cancelar</button></div></div>`}
  if(k==='interno_ajuste'){const o=part(r.id,'interno');
    return `<div style="flex:1 1 100%"><b>Ajuste interno pedido</b><div class="pedido">${esc(o.note)}<div class="quando">${esc(o.by)} · ${quando(o)}</div></div></div>
    <div class="acoes"><button class="btn ok" data-int="liberado" data-nota="Ajuste interno feito">Ajuste feito: liberar para o cliente</button><button class="btn" data-int="revisao" data-nota="Ajuste interno feito">Ajuste feito: nova revisão interna</button></div>`}
  if(k==='producao')return `<div><b>Em produção</b><div class="quando">${esc(r.pend||'A peça aparece aqui quando estiver pronta para aprovação.')}</div></div>`;
  const vol=[a,l].some(o=>o.s==='pendente'&&/Ajuste feito/.test(o.note||''));
  if(MV)return `<div><b>Esperando a aprovação do cliente</b><div class="quando">${vol?'Ajuste feito e devolvido ao cliente.':'O cliente ainda não respondeu.'}</div></div>`;
  if(!PODE)return `<div><b>Esperando aprovação</b></div>`;
  return `<div><b>${vol?'Ajuste feito. Confira e aprove.':'Esperando sua aprovação'}</b><div class="quando">${ps(r.id,'arte')==='aprovado'?`${o_peca(r).charAt(0).toUpperCase()+o_peca(r).slice(1)} já está aprovad${r.kind==='video'?'o':'a'}. Falta a legenda.`:ps(r.id,'legenda')==='aprovado'?`A legenda já está aprovada. Falta ${o_peca(r)}.`:`Veja ${o_peca(r)} e a legenda, depois responda.`}</div></div><div class="acoes"><button class="btn ok grande" data-a="aprovar">Aprovar post</button><button class="btn grande" data-a="pedir">Pedir ajuste</button></div>`}
function pecaHTML(r){
  if(r.slides){const n=r.slides.length;return `<div class="slides" id="slides" tabindex="0" aria-label="Imagens do post">${r.slides.map((sl,i)=>{const lb=(r.slideLabels||[])[i];return `<figure>${lb?`<figcaption>${esc(lb)}</figcaption>`:''}<img src="${esc(sl)}" alt="${esc(r.title)}, ${esc(lb||'imagem '+(i+1))}" loading="lazy"></figure>`}).join('')}</div>
    <div class="passa"><button type="button" data-sl="-1" aria-label="Imagem anterior" disabled>‹</button><b id="sl-n" aria-live="polite">Imagem 1 de ${n}</b><button type="button" data-sl="1" aria-label="Próxima imagem">›</button></div>${r.slideNote?`<p class="dica-s">${esc(r.slideNote)}</p>`:''}`}
  if(r.media&&r.kind!=='video')return `<div class="arte"><img src="${esc(r.media)}" alt="${esc(r.title)}" style="aspect-ratio:4/5"></div>`;
  if(r.media)return `<div class="fone"><video src="${esc(r.media)}" poster="${esc(r.poster||'')}" controls playsinline preload="metadata" aria-label="${esc(r.title)}"></video></div>`;
  return `<div class="vazio"><b>${esc(r.pend||'Em produção')}</b>A peça aparece aqui assim que estiver pronta para aprovação.</div>`}
function efeitoTxt(r){const ea=$('#onde-arte'),el=$('#onde-leg');if(!ea||!el)return'';const A=ea.checked,L=el.checked;const P=o_peca(r),Pc=P.charAt(0).toUpperCase()+P.slice(1);
  if(A&&L)return 'Os dois voltam para a MV ajustar.';
  if(A)return `✓ A legenda fica aprovada. Só ${P} volta para a MV.`;
  if(L)return `✓ ${Pc} fica aprovad${r.kind==='video'?'o':'a'}. Só a legenda volta para a MV. <button class="btn link" data-a="editar">Prefere corrigir a legenda você mesmo?</button>`;
  return 'Marque onde precisa mudar. O que você não marcar fica aprovado.'}
function atualizaEfeito(r){const e=$('#efeito');if(e)e.innerHTML=efeitoTxt(r)}
function decisaoHTML(r,k){
  if(k==='producao'||k==='publicado')return '';
  const a=ps(r.id,'arte'),l=ps(r.id,'legenda');
  const partes=`<div class="partes">${r.kind==='video'?'Vídeo':'Arte'}: ${a==='aprovado'?'aprovado':a==='ajuste'?'ajuste pedido':'esperando'} · Legenda: ${l==='aprovado'?'aprovada':l==='ajuste'?'ajuste pedido':'esperando'}</div>`;
  if(MV||!PODE)return `<div class="decisao">${partes}</div>`;
  const ask=`<div class="pergunta" id="pergunta"><label class="campo" for="nota" style="margin-top:0">O que precisa mudar?</label>
    <div class="onde" role="group" aria-label="Onde precisa mudar"><label class="check"><input type="checkbox" id="onde-arte" ${a==='ajuste'?'checked':''}> ${no_peca(r)}</label><label class="check"><input type="checkbox" id="onde-leg" ${l==='ajuste'?'checked':''}> Na legenda</label></div>
    <p class="efeito" id="efeito" aria-live="polite"></p>
    <textarea id="nota" rows="3" placeholder="Ex.: trocar a frase da capa, encurtar a legenda…"></textarea>
    <div class="acoes" style="margin-top:12px"><button class="btn prim" data-a="enviar">Enviar pedido de ajuste</button><button class="btn" data-a="cancelar">Cancelar</button></div></div>`;
  if(k==='aguardando')return ask;
  return `<div class="decisao"><div class="acoes"><button class="btn link" data-a="reabrir">Mudar minha resposta</button></div><div id="reaberto" hidden><div class="acoes"><button class="btn ok" data-a="aprovar">Aprovar post</button><button class="btn" data-a="pedir">Pedir ajuste</button></div></div>${ask}</div>`}
function mvHTML(r,k){if(!EQ)return'';const pub=part(r.id,'publicacao');const s=pub.s||'nao';const t=capOf(r)||'';
  const aviso=RODAPE&&t.trim()&&!t.includes(RODAPE)&&!RODAPE_EXC.includes(r.id)?' · falta o aviso: '+esc(RODAPE):'';
  const ajustes=['arte','legenda'].filter(x=>ps(r.id,x)==='ajuste');
  const nomeArq=u=>{const m=/[?&]f=([^&]+)/.exec(u||'');return m?decodeURIComponent(m[1]):(u||'').replace(/^.*\//,'')};
  const arqs=(r.slides&&r.slides.length?r.slides.map((x,i)=>['Card '+(i+1),x]):[[r.kind==='video'?'Vídeo':'Arte',r.media]]).concat([['Capa',r.poster]]).filter(x=>x[1]);
  return `<div class="caixa-mv"><h4>Área da MV · o cliente não vê</h4>
   ${arqs.length?`<div class="lin"><span>Arquivos</span><span style="font-size:15px">${arqs.map(([l,u])=>`${l}: <b>${esc(nomeArq(u))}</b>`).join(' · ')}</span></div>`:''}
   ${k==='aguardando'?`<div class="lin"><span>Revisão</span><button class="btn peq" data-int="revisao" data-nota="Voltou para revisão interna">Tirar do cliente e mandar para revisão interna</button></div>`:''}
   ${ajustes.length?`<div class="lin"><button class="btn prim peq" data-a="feito">Ajuste feito: devolver para aprovação</button><span class="dica">Suba a peça ou a legenda nova antes, se mudou.</span></div>`:''}
   <div class="lin"><span>Publicação</span><span class="seg" role="group" aria-label="Publicação">${[['nao','Não programado'],['programado','Programado'],['publicado','Publicado']].map(([v,tt])=>`<button data-pub="${v}" aria-pressed="${s===v}">${tt}</button>`).join('')}</span></div>
   <div class="lin"><span>Data</span><input type="date" id="pdata" value="${esc(r.date)}"><button class="btn peq" data-a="salvardata">Mudar data</button>${r.date_original?`<button class="btn link" data-a="dataoriginal">Voltar para ${fmtD(r.date_original).d}/${fmtD(r.date_original).m+1}</button>`:''}</div>
   <p class="dica" style="margin:12px 0 0">${esc(r.fmt)}${r.tema?' · Tema: '+esc(r.tema):''}${r.quem?' · '+esc(r.quem):''}${r.uso?' · '+esc(r.uso):''} · Legenda: ${t.length} / 2.200 caracteres${aviso}</p></div>`}
function renderProgresso(){const el=$('#progresso');if(!el||!DATA.length)return;
  const vis=DATA.filter(r=>!['producao','interno','interno_ajuste'].includes(status(r))),resp=vis.filter(r=>status(r)!=='aguardando').length;
  const pct=vis.length?Math.round(resp/vis.length*100):0,aberto=!$('#todos').hidden;
  el.innerHTML=`<p>Post ${cur!==null?cur+1:'–'} de ${DATA.length} <span>· ${resp} de ${vis.length} respondidos</span></p><div class="trilho" role="img" aria-label="${resp} de ${vis.length} posts respondidos"><i style="width:${pct}%"></i></div><button class="btn peq" type="button" id="ver-todos" aria-expanded="${aberto}" aria-controls="todos">${aberto?'Fechar a lista':'Ver todos os posts'}</button>`}
function ligaSlides(){const c=$('#slides');if(!c)return;const n=c.children.length;
  const upd=()=>{const i=Math.round(c.scrollLeft/Math.max(1,c.clientWidth));$('#sl-n').textContent=`Imagem ${i+1} de ${n}`;document.querySelector('[data-sl="-1"]').disabled=i<=0;document.querySelector('[data-sl="1"]').disabled=i>=n-1};
  c.addEventListener('scroll',()=>{clearTimeout(c._t);c._t=setTimeout(upd,80)});upd()}
function renderDetalhe(){
  const el=$('#detalhe');if(cur===null){el.innerHTML='<p class="suave">Escolha um post.</p>';return}
  const r=DATA[cur],f=fmtD(r.date),k=status(r);const text=capOf(r)||'';const editada=revTxt(r)!=null&&revTxt(r)!==r.caption;
  const podeEditar=(MV||PODE)&&k!=='publicado'&&text;const longa=text.length>420||text.split('\n').length>7;
  const decide=k==='aguardando'&&!MV&&PODE;
  el.innerHTML=`<div class="post"><div class="peca">${pecaHTML(r)}</div>
   <div class="dir">
    <div><p class="etq"><span class="st ${k}">${LBL[k]}</span></p><h2>${esc(r.title)}</h2><div class="meta">${DIAS[r.wd]||esc(r.wd)}, ${f.d} de ${MES[f.m]} de ${f.y} · ${esc(r.fmt)}</div></div>
    <div class="leg"><h3>Legenda ${podeEditar?'<button class="btn link" id="btnEditar" data-a="editar">Editar legenda</button>':''}</h3>
     <div id="capVer"><div class="texto${longa?' curta':''}" id="capTxt">${text?esc(text):'<span class="suave">Legenda em produção pela MV.</span>'}</div>${longa?'<button class="btn link" type="button" data-a="lerleg" aria-expanded="false" aria-controls="capTxt">Ler a legenda inteira</button>':''}</div>
     <div id="capEd" hidden><textarea class="leg-ed" id="cap" aria-label="Legenda">${esc(text)}</textarea><div class="acoes" style="margin-top:10px"><button class="btn prim" data-a="salvar">Salvar legenda</button><button class="btn" data-a="cancelaredit">Cancelar</button></div><p class="dica">${MV?'Ao salvar, a legenda volta para o cliente aprovar.':'Ao salvar, a MV recebe sua versão e a legenda volta para aprovação.'}</p></div>
     ${editada?`<p class="dica" style="margin-top:8px">Legenda editada por ${esc((REV[r.id].texto||{}).by)} · ${quando(REV[r.id].texto)} ${podeEditar?'· <button class="btn link" data-a="restaurar">voltar à original</button>':''}</p>`:''}
    </div>
    <div class="estado ${k}">${estadoHTML(r,k)}${decide?decisaoHTML(r,k):''}</div>
    ${decide?'':decisaoHTML(r,k)}
    <div class="navp"><button class="btn link" data-nav="-1" ${cur<=0?'disabled':''}>← Post anterior</button><button class="btn link" data-nav="1" ${cur>=DATA.length-1?'disabled':''}>Próximo post →</button></div>
   </div></div>${mvHTML(r,k)}`;
  editando=false;ligaSlides();renderProgresso();
}
/* agenda */
let mesVis=null;
function iniMes(){if(mesVis)return;const h=fmtD(HOJE);mesVis={y:h.y,m:h.m}}
function renderAgenda(){iniMes();const {y,m}=mesVis;$('#mes-titulo').textContent=MES[m].charAt(0).toUpperCase()+MES[m].slice(1)+' de '+y;
  const prim=new Date(y,m,1).getDay(),nd=new Date(y,m+1,0).getDate();const porDia={};
  DATA.forEach((r,i)=>{const f=fmtD(r.date);if(f.y===y&&f.m===m)(porDia[f.d]=porDia[f.d]||[]).push(i)});
  let h='<div class="sem" aria-hidden="true">'+['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'].map(d=>`<span>${d}</span>`).join('')+'</div><div class="dias">';
  const tot=Math.ceil((prim+nd)/7)*7;
  for(let c=0;c<tot;c++){const d=c-prim+1;if(d<1||d>nd){h+='<div class="dia fora" aria-hidden="true"></div>';continue}
    const iso=`${y}-${String(m+1).padStart(2,'0')}-${String(d).padStart(2,'0')}`;const lst=porDia[d]||[];
    h+=`<div class="dia${iso===HOJE?' hoje':''}${lst.length?'':' vazio-m'}" data-iso="${iso}"><span class="num">${d}<span class="sr"> de ${MES[m]}</span></span>${lst.map(i=>{const r=DATA[i],k=status(r);return `<button class="chip ${k}" data-abrir="${i}"${EQ&&k!=='publicado'?` draggable="true" data-id="${esc(r.id)}"`:''}>${esc(r.title)}<small>${LBL[k]}</small></button>`}).join('')}</div>`}
  $('#cal').innerHTML=h+'</div>'}
function trocarVisao(v){visao=v;document.querySelectorAll('[data-v]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.v===v));$('#v-lista').hidden=v!=='lista';$('#v-agenda').hidden=v!=='agenda';
  try{const u=new URL(location.href);if(v==='agenda')u.searchParams.set('v','agenda');else u.searchParams.delete('v');history.replaceState(null,'',u)}catch(e){}
  if(v==='agenda')renderAgenda()}
/* mudar datas em massa (MV) */
const SEL=new Set();let confirmar=false;
const somaDias=(iso,n)=>{const d=new Date(iso+'T12:00:00');d.setDate(d.getDate()+n);return d.toISOString().slice(0,10)};
const ddmm=iso=>iso.slice(8,10)+'/'+iso.slice(5,7);
function selecionar(tipo){SEL.clear();DATA.forEach(r=>{const k=status(r);if(tipo==='nao_pub'&&k!=='publicado')SEL.add(r.id);if(tipo==='esp'&&k==='aguardando')SEL.add(r.id)});renderDatas()}
function renderDatas(){const box=$('#datas-lista');if(!box)return;const n=parseInt($('#dias').value,10)||0;confirmar=false;
  box.innerHTML=DATA.map(r=>{const k=status(r);return `<label class="check" style="padding:8px 0;border-bottom:1px solid var(--linha);margin:0"><input type="checkbox" data-pid="${esc(r.id)}" ${SEL.has(r.id)?'checked':''}><span style="flex:1"><b style="font-variant-numeric:tabular-nums">${ddmm(r.date)}${SEL.has(r.id)&&n?' → '+ddmm(somaDias(r.date,n)):''}</b> · ${esc(r.title)} <span class="st ${k}" style="font-size:12px;padding:1px 8px">${LBL[k]}</span></span></label>`}).join('');
  const b=$('#mover-datas');b.textContent=SEL.size&&n?`Mover ${SEL.size} post${SEL.size>1?'s':''} ${n>0?n+' dia'+(Math.abs(n)>1?'s':'')+' para frente':Math.abs(n)+' dia'+(Math.abs(n)>1?'s':'')+' para trás'}`:'Mover';b.disabled=!SEL.size||!n;$('#datas-aviso').textContent=''}
function renderTudo(){resumo();renderLista();renderDetalhe();renderProgresso();if(visao==='agenda')renderAgenda()}
async function enviar(corpo){
  try{const r=await fetch(API,{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',body:JSON.stringify(Object.assign({csrf:CSRF},corpo))});
    const j=await r.json().catch(()=>({}));
    if(r.status===401){toast('Sua sessão expirou. Entre de novo.');setTimeout(()=>location.href='./',1500);return false}
    if(!r.ok){toast(j.erro||'Não foi possível salvar. Tente de novo.');return false}
    REV=j.rev||REV;return true}
  catch(e){toast('Sem conexão. A ação não foi salva.');return false}}
function proximoPendente(){for(let j=1;j<=DATA.length;j++){const i=(cur+j)%DATA.length;if(status(DATA[i])==='aguardando')return i}return null}
function escolher(i){cur=i;$('#todos').hidden=true;try{history.replaceState(null,'','#'+DATA[cur].id)}catch(e){}renderLista();renderDetalhe()}
document.addEventListener('change',ev=>{if(ev.target.closest('.onde')&&cur!==null)atualizaEfeito(DATA[cur]);
  if(ev.target.dataset&&ev.target.dataset.pid){ev.target.checked?SEL.add(ev.target.dataset.pid):SEL.delete(ev.target.dataset.pid);renderDatas()}});
document.addEventListener('input',ev=>{if(ev.target.id==='dias')renderDatas()});
document.addEventListener('click',async ev=>{
  const b=ev.target.closest('button');if(!b)return;
  if(b.dataset.v){trocarVisao(b.dataset.v);return}
  if(b.id==='ver-todos'){const t=$('#todos');t.hidden=!t.hidden;renderLista();renderProgresso();if(!t.hidden){const a=document.querySelector('.linha[aria-current=true]');if(a)a.scrollIntoView({block:'nearest'})}return}
  if(b.dataset.sl){const c=$('#slides');if(c)c.scrollBy({left:c.clientWidth*+b.dataset.sl,behavior:'smooth'});return}
  if(b.id==='abrir-datas'){const s=$('#datas');s.hidden=!s.hidden;b.setAttribute('aria-expanded',!s.hidden);if(!s.hidden){if(!SEL.size)selecionar('nao_pub');else renderDatas();s.scrollIntoView({behavior:'smooth',block:'start'})}return}
  if(b.id==='fechar-datas'){$('#datas').hidden=true;$('#abrir-datas').setAttribute('aria-expanded','false');return}
  if(b.dataset.sel){if(b.dataset.sel==='nada'){SEL.clear();renderDatas()}else selecionar(b.dataset.sel);return}
  if(b.dataset.dias){$('#dias').value=(parseInt($('#dias').value,10)||0)+ +b.dataset.dias;renderDatas();return}
  if(b.id==='mover-datas'){const n=parseInt($('#dias').value,10)||0;if(!SEL.size||!n)return;
    if(!confirmar){confirmar=true;b.textContent='Confirmar: mover '+SEL.size+' post'+(SEL.size>1?'s':'');$('#datas-aviso').textContent='Confira a lista acima e clique de novo para confirmar.';return}
    b.disabled=true;try{const res=await fetch(API,{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',body:JSON.stringify({csrf:CSRF,acao:'mover_datas',ids:[...SEL],dias:n})});const j=await res.json().catch(()=>({}));
      if(!res.ok){toast(j.erro||'Não foi possível mudar as datas.');b.disabled=false;return}toast(j.movidos+' post'+(j.movidos>1?'s':'')+' com data nova.');setTimeout(()=>location.reload(),900)}catch(e){toast('Sem conexão. Nada foi mudado.');b.disabled=false}return}
  if(b.dataset.mes!=null){const d=+b.dataset.mes;if(d===0)mesVis=null,iniMes();else{let mm=mesVis.m+d,yy=mesVis.y;if(mm<0){mm=11;yy--}if(mm>11){mm=0;yy++}mesVis={y:yy,m:mm}}renderAgenda();return}
  if(b.dataset.abrir!=null){filtro='all';resumo();trocarVisao('lista');escolher(+b.dataset.abrir);$('#detalhe').scrollIntoView({behavior:'smooth',block:'start'});return}
  if(b.dataset.f){filtro=b.dataset.f;resumo();renderLista();return}
  if(b.dataset.i!=null){escolher(+b.dataset.i);$('#v-lista').scrollIntoView({behavior:'smooth',block:'start'});return}
  if(b.dataset.nav){const n=cur+ +b.dataset.nav;if(DATA[n])escolher(n);return}
  if(cur===null)return;const r=DATA[cur];
  if(b.dataset.pub){b.disabled=true;if(await enviar({id:r.id,campo:'publicacao',status:b.dataset.pub,link:part(r.id,'publicacao').valor||''})){toast('Publicação atualizada.');renderTudo()}b.disabled=false;return}
  if(b.dataset.int){const st=b.dataset.int;let nota=b.dataset.nota||'';if(st==='ajuste'){nota=$('#nota-int').value.trim();if(!nota){toast('Escreva o que precisa mudar.');$('#nota-int').focus();return}}
    b.disabled=true;if(await enviar({id:r.id,campo:'interno',status:st,nota})){toast(st==='liberado'?'Liberado: o cliente já pode aprovar.':st==='ajuste'?'Pedido de ajuste interno enviado.':'Voltou para a revisão interna.');renderTudo()}else b.disabled=false;return}
  const a=b.dataset.a;if(!a)return;
  if(a==='lerleg'){const t=$('#capTxt');const ab=t.classList.toggle('curta');b.textContent=ab?'Ler a legenda inteira':'Mostrar menos';b.setAttribute('aria-expanded',!ab);return}
  if(a==='pedirint'){$('#pergunta-int').classList.add('aberta');$('#nota-int').focus();return}
  if(a==='cancelarint'){$('#pergunta-int').classList.remove('aberta');return}
  if(a==='pedir'){$('#pergunta').classList.add('aberta');atualizaEfeito(r);$('#nota').focus();return}
  if(a==='cancelar'){$('#pergunta').classList.remove('aberta');return}
  if(a==='reabrir'){$('#reaberto').hidden=false;b.hidden=true;return}
  if(a==='editar'){if($('#pergunta'))$('#pergunta').classList.remove('aberta');const be=$('#btnEditar');$('#capVer').hidden=true;$('#capEd').hidden=false;if(be)be.hidden=true;editando=true;$('#cap').focus();$('#capEd').scrollIntoView({block:'nearest'});return}
  if(a==='cancelaredit'){renderDetalhe();return}
  if(a==='aprovar'){b.disabled=true;let ok=true;for(const kk of ['arte','legenda'])if(ps(r.id,kk)!=='aprovado')ok=await enviar({id:r.id,campo:kk,status:'aprovado',nota:''})&&ok;
    if(ok){const nx=proximoPendente();resumo();if(nx!==null){toast('Post aprovado. Indo para o próximo.');escolher(nx)}else{toast('Post aprovado. Você está em dia!');renderLista();renderDetalhe()}}else b.disabled=false;return}
  if(a==='enviar'){const n=$('#nota').value.trim();const ks=[];if($('#onde-arte')&&$('#onde-arte').checked)ks.push('arte');if($('#onde-leg').checked)ks.push('legenda');
    if(!ks.length){toast('Marque onde está o ajuste: '+no_peca(r).toLowerCase()+' ou na legenda.');return}if(!n){toast('Escreva o que precisa mudar.');$('#nota').focus();return}
    b.disabled=true;let ok=true;for(const kk of ks)ok=await enviar({id:r.id,campo:kk,status:'ajuste',nota:n})&&ok;
    for(const kk of ['arte','legenda'])if(!ks.includes(kk)&&ps(r.id,kk)!=='aprovado')ok=await enviar({id:r.id,campo:kk,status:'aprovado',nota:''})&&ok;
    if(ok){toast(ks.length===2?'Pedido de ajuste enviado para a MV.':'Ajuste enviado. O resto ficou aprovado.');renderTudo()}else b.disabled=false;return}
  if(a==='salvar'){const t=$('#cap').value;b.disabled=true;if(await enviar({id:r.id,campo:'texto',texto:t})){toast(MV?'Legenda salva. Voltou para o cliente aprovar.':'Legenda salva. A MV vai revisar.');renderTudo()}else b.disabled=false;return}
  if(a==='restaurar'){b.disabled=true;if(await enviar({id:r.id,campo:'texto',texto:null})){toast('Legenda original restaurada.');renderTudo()}return}
  if(a==='feito'){b.disabled=true;let ok=true;for(const kk of ['arte','legenda'])if(ps(r.id,kk)==='ajuste')ok=await enviar({id:r.id,campo:kk,status:'pendente',nota:'Ajuste feito pela MV'})&&ok;if(ok){toast('Devolvido para aprovação do cliente.');renderTudo()}else b.disabled=false;return}
  if(a==='salvardata'||a==='dataoriginal'){const v=a==='dataoriginal'?'':$('#pdata').value;if(a==='salvardata'&&!/^\d{4}-\d{2}-\d{2}$/.test(v)){toast('Escolha uma data.');return}b.disabled=true;if(await enviar({id:r.id,campo:'data',data:v})){toast('Data atualizada. O cliente já vê a nova data.');setTimeout(()=>{location.hash=r.id;location.reload()},700)}else b.disabled=false;return}
  if(a==='salvarlink'){const v=$('#publink').value.trim();if(v&&!/^https?:\/\//.test(v)){toast('O link precisa começar com https://');return}b.disabled=true;if(await enviar({id:r.id,campo:'publicacao',status:ps(r.id,'publicacao')==='pendente'?'nao':ps(r.id,'publicacao'),link:v})){toast('Link salvo.');renderTudo()}else b.disabled=false;return}
});
/* arrastar no calendário (MV) */
let arr=null,trocaT=null;
const limpaAlvo=()=>document.querySelectorAll('.alvo').forEach(x=>x.classList.remove('alvo'));
document.addEventListener('dragstart',e=>{const c=e.target.closest&&e.target.closest('.chip[draggable=true]');if(!c)return;arr=c.dataset.id;e.dataTransfer.setData('text/plain',arr);e.dataTransfer.effectAllowed='move';c.classList.add('arrastando')});
document.addEventListener('dragend',()=>{document.querySelectorAll('.arrastando').forEach(x=>x.classList.remove('arrastando'));limpaAlvo();clearTimeout(trocaT);arr=null});
document.addEventListener('dragover',e=>{if(!arr)return;const d=e.target.closest('.dia[data-iso]'),nb=e.target.closest('[data-mes]');
  if(d){e.preventDefault();e.dataTransfer.dropEffect='move';if(!d.classList.contains('alvo')){limpaAlvo();d.classList.add('alvo')}return}
  if(nb&&nb.dataset.mes!=='0'){e.preventDefault();if(!nb.classList.contains('alvo')){limpaAlvo();nb.classList.add('alvo');clearTimeout(trocaT);trocaT=setTimeout(()=>{nb.classList.remove('alvo');nb.click()},700)}}});
document.addEventListener('dragleave',e=>{const nb=e.target.closest&&e.target.closest('[data-mes]');if(nb&&!nb.contains(e.relatedTarget)){nb.classList.remove('alvo');clearTimeout(trocaT)}});
document.addEventListener('drop',async e=>{if(!arr)return;const d=e.target.closest('.dia[data-iso]');if(!d)return;e.preventDefault();const id=arr;arr=null;limpaAlvo();
  const r=DATA.find(x=>x.id===id),iso=d.dataset.iso;if(!r||r.date===iso){renderAgenda();return}
  const orig=r.date_original||r.date,de=r.date;
  if(!(await enviar({id,campo:'data',data:iso===orig?'':iso}))){renderAgenda();return}
  r.date=iso;if(iso===orig)delete r.date_original;else r.date_original=orig;r.wd=['dom','seg','ter','qua','qui','sex','sab'][new Date(iso+'T12:00:00').getDay()];
  const idc=cur!==null?DATA[cur].id:null;DATA.sort((x,y)=>x.date<y.date?-1:x.date>y.date?1:0);if(idc)cur=DATA.findIndex(x=>x.id===idc);
  toast('Data mudada de '+ddmm(de)+' para '+ddmm(iso)+'. O cliente já vê.');renderTudo()});
async function carregar(primeira){
  if(ocupado)return;ocupado=true;
  try{const r=await fetch(API,{credentials:'same-origin',cache:'no-store'});if(r.status===401){location.href='./';return}
    const j=await r.json();CSRF=j.csrf;const id=cur!==null&&DATA[cur]?DATA[cur].id:null;const antes=JSON.stringify(REV[id]||null);REV=j.rev||{};
    const ae=document.activeElement;const digitando=editando||(ae&&(ae.tagName==='TEXTAREA'||ae.tagName==='INPUT')&&ae.closest('#detalhe'))||($('#pergunta')&&$('#pergunta').classList.contains('aberta'));
    resumo();renderLista();renderProgresso();if(visao==='agenda')renderAgenda();if(primeira||(!digitando&&JSON.stringify(REV[id]||null)!==antes))renderDetalhe();
  }catch(e){}finally{ocupado=false}}
function iniciar(){
  resumo();
  if(!DATA.length){$('#detalhe').innerHTML='<p>Nenhum post neste projeto ainda.</p>';if(visao==='agenda')renderAgenda();return}
  const h=decodeURIComponent(location.hash.slice(1));const hi=DATA.findIndex(r=>r.id===h);
  if(hi>=0)cur=hi;else{const i=DATA.findIndex(r=>status(r)==='aguardando');cur=i>=0?i:Math.max(0,DATA.findIndex(r=>r.date>=HOJE))}
  if(hi>=0&&visao==='agenda')trocarVisao('lista');
  renderTudo();carregar(true);
  addEventListener('hashchange',()=>{const i=DATA.findIndex(r=>r.id===decodeURIComponent(location.hash.slice(1)));if(i>=0&&i!==cur){trocarVisao('lista');escolher(i)}});
  setInterval(()=>{if(!document.hidden)carregar(false)},30000);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)carregar(false)});
}
iniciar();
}
</script>
</body>
</html>
