<?php
/**
 * Só MV: arquivos de um projeto que ficam no servidor (artes, vídeos e páginas de resultado).
 * Substitui o upload por FTP. Nada é apagado de vez: "Tirar" move o arquivo para a pasta _lixeira do projeto.
 */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
$u = usuario_atual();
if (!$u) { header('Location: ./'); exit; }
if (!eh_mv($u)) pagina_erro(403, 'Acesso restrito à equipe MV.');
$p = isset($_GET['p']) ? (string)$_GET['p'] : '';
if (!pode_ver($u, $p)) pagina_erro(404, 'Projeto não encontrado.');
$info = projeto_info($p);
$nome = isset($info['nome']) ? $info['nome'] : $p;

const TIPOS_MIDIA = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'mov', 'webm', 'pdf'];
const TIPOS_PAGINA = ['html'];

function pasta_destino($p, $dest) { return PASTA_PROJETOS . "/$p/" . ($dest === 'paginas' ? 'paginas' : 'media'); }

/** "Arte Final 01 (v2).JPG" -> "arte-final-01-v2.jpg" */
function nome_limpo($n) {
  $ext = strtolower(pathinfo($n, PATHINFO_EXTENSION));
  $base = pathinfo($n, PATHINFO_FILENAME);
  $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base);
  $base = strtolower(preg_replace('/[^A-Za-z0-9_.-]+/', '-', $t !== false ? $t : $base));
  $base = trim(preg_replace('/-+/', '-', $base), '-.') ?: 'arquivo';
  return substr($base, 0, 80) . ($ext ? ".$ext" : '');
}

function bytes_ini($v) {
  $v = trim((string)$v); if ($v === '') return 0;
  $n = (float)$v; $u = strtolower(substr($v, -1));
  return (int)($u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n)));
}
function tamanho($b) { return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, round($b / 1024)) . ' KB'; }
$limite = min(array_filter([bytes_ini(ini_get('upload_max_filesize')), bytes_ini(ini_get('post_max_size'))]) ?: [0]);

/* Arquivos que os posts e as abas usam */
$usados = [];   // 'media/x.jpg' => ['Post 07/12: título', ...]
foreach (posts_do_projeto($p) as $r) {
  $rot = ddmm_iso($r['date']) . ' · ' . $r['title'];
  foreach (array_merge([isset($r['media']) ? $r['media'] : null, isset($r['poster']) ? $r['poster'] : null], isset($r['slides']) && is_array($r['slides']) ? $r['slides'] : []) as $f) {
    if (!$f) continue;
    $k = 'media/' . preg_replace('#^media/#', '', $f);
    $usados[$k][$rot] = 1;
  }
}
$todasAbas = isset($info['modulos']) && is_array($info['modulos']) ? $info['modulos'] : [];
foreach ($todasAbas as $m) if (isset($m['tipo']) && $m['tipo'] === 'pagina' && !empty($m['arquivo'])) $usados['paginas/' . basename($m['arquivo'])]['Aba “' . (isset($m['titulo']) ? $m['titulo'] : $m['id']) . '”' . (!empty($m['restrito']) ? ' (restrita)' : '')] = 1;

/* ---------- Ações ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $msgs = [];
  if (empty($_POST) && empty($_FILES) && (int)(isset($_SERVER['CONTENT_LENGTH']) ? $_SERVER['CONTENT_LENGTH'] : 0) > 0) {
    $msgs[] = ['erro', 'O envio passou do limite do servidor (' . tamanho($limite) . ' por vez). Mande menos arquivos de uma vez ou um vídeo menor.'];
  } elseif (!csrf_ok(isset($_POST['csrf']) ? $_POST['csrf'] : '')) {
    $msgs[] = ['erro', 'A página expirou. Tente de novo.'];
  } else {
    $acao = isset($_POST['acao']) ? (string)$_POST['acao'] : '';
    $dest = isset($_POST['destino']) && $_POST['destino'] === 'paginas' ? 'paginas' : 'media';
    if ($acao === 'enviar') {
      $dir = pasta_destino($p, $dest);
      if (!is_dir($dir)) @mkdir($dir, 0755, true);
      if (!is_dir($dir) || !is_writable($dir)) $msgs[] = ['erro', 'O servidor não deixou gravar na pasta ' . $dest . ' deste projeto. Confira as permissões da pasta no Umbler.'];
      else {
        $subst = !empty($_POST['substituir']);
        $alvoNome = isset($_POST['nome_exato']) ? trim((string)$_POST['nome_exato']) : '';
        $F = isset($_FILES['arquivos']) ? $_FILES['arquivos'] : null;
        $n = $F && is_array($F['name']) ? count($F['name']) : 0;
        if (!$n || ($n === 1 && $F['error'][0] === UPLOAD_ERR_NO_FILE)) $msgs[] = ['erro', 'Escolha pelo menos um arquivo.'];
        for ($i = 0; $i < $n; $i++) {
          $orig = (string)$F['name'][$i];
          if ($F['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
          if ($F['error'][$i] === UPLOAD_ERR_INI_SIZE || $F['error'][$i] === UPLOAD_ERR_FORM_SIZE) { $msgs[] = ['erro', "“{$orig}” passou do limite de " . tamanho($limite) . '.']; continue; }
          if ($F['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($F['tmp_name'][$i])) { $msgs[] = ['erro', "“{$orig}” não chegou inteiro. Tente de novo."]; continue; }
          $final = ($alvoNome !== '' && $n === 1) ? basename($alvoNome) : nome_limpo($orig);
          $ext = strtolower(pathinfo($final, PATHINFO_EXTENSION));
          $ok = $dest === 'paginas' ? TIPOS_PAGINA : TIPOS_MIDIA;
          if (!in_array($ext, $ok, true)) { $msgs[] = ['erro', "“{$orig}”: tipo não aceito aqui. " . ($dest === 'paginas' ? 'Páginas: só .html.' : 'Mídia: ' . implode(', ', TIPOS_MIDIA) . '.')]; continue; }
          if (!preg_match('#^[A-Za-z0-9._ ()-]+$#', $final)) { $msgs[] = ['erro', "“{$orig}”: nome com caracteres que o portal não aceita."]; continue; }
          $caminho = "$dir/$final";
          if (is_file($caminho) && !$subst) { $msgs[] = ['erro', "Já existe “{$final}”. Marque “Substituir arquivos com o mesmo nome” para trocar."]; continue; }
          if (is_file($caminho)) { $lix = PASTA_PROJETOS . "/$p/_lixeira"; if (!is_dir($lix)) @mkdir($lix, 0755, true); @rename($caminho, "$lix/" . date('Ymd-His') . "-$dest-$final"); }
          if (move_uploaded_file($F['tmp_name'][$i], $caminho)) { @chmod($caminho, 0644); $msgs[] = ['ok', "“{$final}” enviado" . ($subst ? ' (a versão anterior foi para a lixeira do projeto)' : '') . '.']; }
          else $msgs[] = ['erro', "Não foi possível gravar “{$final}”."];
        }
      }
    } elseif ($acao === 'tirar') {
      $f = basename(isset($_POST['arquivo']) ? (string)$_POST['arquivo'] : '');
      $orig = pasta_destino($p, $dest) . "/$f";
      if ($f !== '' && is_file($orig)) {
        $lix = PASTA_PROJETOS . "/$p/_lixeira"; if (!is_dir($lix)) @mkdir($lix, 0755, true);
        $msgs[] = @rename($orig, "$lix/" . date('Ymd-His') . "-$dest-$f") ? ['ok', "“{$f}” foi para a lixeira do projeto (dá para recuperar pelo FTP)."] : ['erro', "Não foi possível tirar “{$f}”."];
      } else $msgs[] = ['erro', 'Arquivo não encontrado.'];
    }
  }
  $_SESSION['arq_msg'] = $msgs;
  header('Location: arquivos.php?p=' . rawurlencode($p), true, 303); exit;
}
$msgs = isset($_SESSION['arq_msg']) ? $_SESSION['arq_msg'] : []; unset($_SESSION['arq_msg']);

/* ---------- Lista ---------- */
function listar($p, $sub) {
  $out = [];
  foreach ([PASTA_PROJETOS, PASTA_ARQUIVOS] as $i => $raiz) {
    if ($raiz === '' || !is_dir("$raiz/$p/$sub")) continue;
    foreach (scandir("$raiz/$p/$sub") as $f) {
      if ($f[0] === '.' || !is_file("$raiz/$p/$sub/$f") || isset($out[$f])) continue;
      $out[$f] = ['tam' => filesize("$raiz/$p/$sub/$f"), 'data' => filemtime("$raiz/$p/$sub/$f"), 'aqui' => $i === 0];
    }
  }
  ksort($out, SORT_NATURAL | SORT_FLAG_CASE);
  return $out;
}
$midia = listar($p, 'media');
$paginas = listar($p, 'paginas');
$faltando = [];
foreach ($usados as $k => $quem) {
  list($sub, $f) = explode('/', $k, 2);
  $lista = $sub === 'media' ? $midia : $paginas;
  if (!isset($lista[$f])) $faltando[$k] = array_keys($quem);
}
// O logo do cliente aparece no topo do portal: avisa se o projeto.json aponta para um arquivo que não está em media/.
$lgf = isset($info['logo']) ? basename((string)$info['logo']) : '';
if ($lgf !== '' && !logo_url($p, $info)) $faltando['media/' . $lgf] = ['Logo do cliente, no topo da Central MV'];
$hero = '';
?><!DOCTYPE html>
<html lang="pt-BR"><head><?= cabeca_html("Arquivos | $nome · " . NOME_PORTAL) ?>
<style>
.envio{display:grid;gap:14px}
.solta{border:2px dashed #CDB7D6;border-radius:14px;padding:26px;text-align:center;background:#FCFAFD;cursor:pointer}
.solta.sobre{border-color:var(--rosa);background:var(--esp-bg)}
.solta input{display:block;margin:12px auto 0;max-width:420px}
.dest{display:flex;gap:10px;flex-wrap:wrap}
.dest label{display:flex;gap:10px;align-items:center;padding:12px 16px;border-radius:12px;box-shadow:inset 0 0 0 1.5px var(--linha);cursor:pointer;flex:1 1 220px}
.dest label:has(input:checked){box-shadow:inset 0 0 0 2.5px var(--ameixa);background:var(--esp-bg)}
.dest input{width:20px;height:20px;accent-color:var(--rosa)}
.falta li{margin:6px 0}
.tabela td form{display:inline}
.uso{font-size:14px;color:var(--suave)}
.servidor{font-size:13px;color:var(--suave)}
</style></head>
<body>
<?= topo_html($u, $p, $info, 'arquivos') ?>
<main class="miolo">
  <p class="olho">Só a MV vê esta página</p>
  <h1 style="margin:0 0 6px;font-size:clamp(28px,3vw,36px);font-weight:900">Arquivos de <?= h($nome) ?></h1>
  <p class="suave" style="margin:0 0 28px">Artes, vídeos e páginas de resultado que ficam no servidor. Envie por aqui em vez do FTP.</p>

  <?php foreach ($msgs as $m): ?><div class="aviso <?= $m[0] === 'erro' ? 'erro' : 'ok' ?>" role="<?= $m[0] === 'erro' ? 'alert' : 'status' ?>"><?= h($m[1]) ?></div><?php endforeach; ?>

  <?php if ($faltando): ?>
  <section class="cartao secao" style="margin-bottom:32px;box-shadow:inset 4px 0 0 var(--aj-tx),var(--sombra)" aria-labelledby="t-falta">
    <h2 id="t-falta" class="t" style="font-size:20px"><?= count($faltando) === 1 ? '1 arquivo usado na Central MV ainda não está' : count($faltando) . ' arquivos usados na Central MV ainda não estão' ?> no servidor</h2>
    <p class="suave" style="margin:4px 0 10px">Enquanto faltar, aparece um espaço vazio no lugar. Envie com exatamente este nome.</p>
    <ul class="falta"><?php foreach ($faltando as $k => $quem): ?><li><b><?= h($k) ?></b> <span class="uso">· <?= h(implode(' · ', array_slice($quem, 0, 3))) ?></span>
      <form method="post" enctype="multipart/form-data" style="display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap;margin-left:6px"><?= csrf_campo() ?><input type="hidden" name="acao" value="enviar"><input type="hidden" name="destino" value="<?= h(strpos($k, 'paginas/') === 0 ? 'paginas' : 'media') ?>"><input type="hidden" name="nome_exato" value="<?= h(substr($k, strpos($k, '/') + 1)) ?>">
        <input type="file" name="arquivos[]" aria-label="Arquivo para <?= h($k) ?>" required style="min-height:0;padding:6px;max-width:260px"><button class="btn peq">Enviar com este nome</button></form></li><?php endforeach; ?></ul>
  </section>
  <?php endif; ?>

  <section class="cartao secao" aria-labelledby="t-env">
    <h2 id="t-env" class="t" style="font-size:22px;margin-bottom:14px">Enviar arquivos</h2>
    <form class="envio" method="post" enctype="multipart/form-data" id="f-env">
      <?= csrf_campo() ?><input type="hidden" name="acao" value="enviar">
      <div class="dest" role="radiogroup" aria-label="Onde vai o arquivo">
        <label><input type="radio" name="destino" value="media" checked><span><b>Arte ou vídeo</b><br><span class="suave pequeno">jpg, png, webp, gif, mp4, mov, webm, pdf</span></span></label>
        <label><input type="radio" name="destino" value="paginas"><span><b>Página de resultado</b><br><span class="suave pequeno">.html de dashboard ou relatório</span></span></label>
      </div>
      <label class="solta" id="solta"><b>Arraste os arquivos para cá</b> <span class="suave">ou clique para escolher</span>
        <input type="file" name="arquivos[]" id="arq" multiple required></label>
      <p class="dica" id="escolhidos" aria-live="polite">Limite do servidor: <?= $limite ? tamanho($limite) : 'não informado' ?> por envio. Nomes com acento ou espaço são ajustados (ex.: “Arte Final.JPG” vira “arte-final.jpg”). Para trocar a peça de um post, use o nome que está no post.</p>
      <label class="check"><input type="checkbox" name="substituir" value="1"> Substituir arquivos com o mesmo nome (a versão anterior vai para a lixeira do projeto)</label>
      <div><button class="btn prim">Enviar</button></div>
    </form>
  </section>

  <?php foreach (['media' => ['Artes e vídeos', $midia], 'paginas' => ['Páginas de resultado', $paginas]] as $sub => $x): ?>
  <section class="secao" aria-labelledby="t-<?= $sub ?>">
    <div class="secao-cab"><h2 id="t-<?= $sub ?>"><?= h($x[0]) ?> <span class="suave" style="font-weight:400;font-size:18px">(<?= count($x[1]) ?>)</span></h2></div>
    <?php if (!$x[1]): ?><p class="suave">Nenhum arquivo ainda.</p><?php else: ?>
    <div class="tabela"><table style="min-width:640px">
      <thead><tr><th>Arquivo</th><th>Usado em</th><th>Tamanho</th><th>Enviado em</th><th></th></tr></thead><tbody>
      <?php foreach ($x[1] as $f => $d): $q = isset($usados["$sub/$f"]) ? array_keys($usados["$sub/$f"]) : []; ?>
        <tr><td><?php if ($sub === 'media' && preg_match('/\.(jpe?g|png|webp|gif)$/i', $f)): ?><a href="midia.php?p=<?= h(rawurlencode($p)) ?>&amp;f=<?= h(rawurlencode($f)) ?>" target="_blank" rel="noopener"><?= h($f) ?></a><?php else: ?><?= h($f) ?><?php endif; ?>
          <?php if (!$d['aqui']): ?><span class="servidor" style="display:block">na pasta antiga do servidor</span><?php endif; ?></td>
          <td class="uso"><?= $q ? h(implode(' · ', array_slice($q, 0, 3)) . (count($q) > 3 ? ' · +' . (count($q) - 3) : '')) : '<span class="suave">Nenhum post ou aba</span>' ?></td>
          <td class="pequeno" style="white-space:nowrap"><?= h(tamanho($d['tam'])) ?></td>
          <td class="pequeno" style="white-space:nowrap"><?= h(date('d/m/Y H:i', $d['data'])) ?></td>
          <td><?php if ($d['aqui']): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="tirar"><input type="hidden" name="destino" value="<?= $sub ?>"><input type="hidden" name="arquivo" value="<?= h($f) ?>"><button type="button" class="btn link" data-conf>Mandar para a lixeira</button><button class="btn peq" hidden><?= $q ? 'Está em uso: mandar mesmo assim' : 'Confirmar: mandar para a lixeira' ?></button></form><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>
</main>
<script>
const s=document.getElementById('solta'),a=document.getElementById('arq'),e=document.getElementById('escolhidos'),LIM=<?= (int)$limite ?>;
['dragenter','dragover'].forEach(t=>s.addEventListener(t,ev=>{ev.preventDefault();s.classList.add('sobre')}));
['dragleave','drop'].forEach(t=>s.addEventListener(t,ev=>{ev.preventDefault();s.classList.remove('sobre')}));
s.addEventListener('drop',ev=>{a.files=ev.dataTransfer.files;a.dispatchEvent(new Event('change'))});
a.addEventListener('change',()=>{const fs=[...a.files];const tot=fs.reduce((x,f)=>x+f.size,0);const mb=b=>(b/1048576).toFixed(1).replace('.',',')+' MB';
  e.textContent=fs.length?`${fs.length} arquivo${fs.length>1?'s':''} escolhido${fs.length>1?'s':''}, ${mb(tot)} no total.`+(LIM&&tot>LIM?` Passa do limite do servidor (${mb(LIM)}): mande em partes.`:''):''});
document.getElementById('f-env').addEventListener('submit',ev=>{const b=ev.target.querySelector('button.prim');b.disabled=true;b.textContent='Enviando… não feche a página'});
document.addEventListener('click',ev=>{const d=ev.target.closest('[data-conf]');if(!d)return;d.hidden=true;const b=d.nextElementSibling;b.hidden=false;b.focus();setTimeout(()=>{b.hidden=true;d.hidden=false},6000)});
</script>
</body></html>
