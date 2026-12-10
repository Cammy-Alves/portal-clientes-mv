<?php
/** Só MV: traz para o portal as aprovações que estavam num artefato antigo (projetos/<cliente>/importar.json). Roda uma vez por cliente. */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
$u = usuario_atual();
if (!$u) { header('Location: ./'); exit; }
if (!eh_mv($u)) { http_response_code(403); exit('Acesso restrito à equipe MV.'); }
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

function ja_importado($slug, $nome) {
  $st = db()->prepare('SELECT COUNT(*) FROM portal_revisoes WHERE projeto = ? AND nome = ?');
  $st->execute([$slug, $nome]);
  return (int)$st->fetchColumn() > 0;
}

$lista = [];
foreach (glob(PASTA_PROJETOS . '/*/importar.json') as $arq) {
  $slug = basename(dirname($arq));
  if (!slug_valido($slug)) continue;
  $j = json_decode(file_get_contents($arq), true);
  if (!is_array($j) || empty($j['linhas'])) continue;
  $nome = isset($j['nome']) ? (string)$j['nome'] : 'Importado';
  $info = projeto_info($slug);
  $lista[$slug] = ['j' => $j, 'nome' => $nome, 'cliente' => isset($info['nome']) ? $info['nome'] : $slug, 'feito' => ja_importado($slug, $nome)];
}

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $slug = isset($_POST['p']) ? (string)$_POST['p'] : '';
  if (!hash_equals($_SESSION['csrf'], isset($_POST['csrf']) ? (string)$_POST['csrf'] : '')) $msg = 'A página expirou. Recarregue e tente de novo.';
  elseif (!isset($lista[$slug])) $msg = 'Cliente sem arquivo de importação.';
  elseif ($lista[$slug]['feito']) $msg = 'Este cliente já foi importado. Nada foi feito.';
  else {
    $L = $lista[$slug]['j']['linhas'];
    usort($L, function ($a, $b) { return strcmp($a['at'], $b['at']); });
    $ids = array_column(posts_do_projeto($slug), 'id');
    $st = db()->prepare('INSERT INTO portal_revisoes (projeto, post, campo, status, nota, texto, usuario, nome, criado_em) VALUES (?,?,?,?,?,?,?,?,?)');
    $n = 0;
    db()->beginTransaction();
    foreach ($L as $l) {
      if (!in_array($l['post'], $ids, true) || !in_array($l['campo'], ['arte', 'legenda', 'texto', 'publicacao', 'data'], true)) continue;
      $status = $l['campo'] === 'texto' ? null : ($l['campo'] === 'data' ? 'data' : (isset($l['status']) ? $l['status'] : 'pendente'));
      $st->execute([$slug, $l['post'], $l['campo'], $status, isset($l['nota']) ? $l['nota'] : '', isset($l['texto']) ? $l['texto'] : null, 'importacao', $lista[$slug]['nome'], $l['at']]);
      $n++;
    }
    db()->commit();
    $lista[$slug]['feito'] = true;
    $msg = "Pronto: $n registros importados para {$lista[$slug]['cliente']}.";
  }
}
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Importar aprovações · MV</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
<style>body{margin:0;background:#FAF8FB;color:#1A002D;font:15px/1.6 Poppins,Arial,sans-serif}.w{max-width:760px;margin:40px auto;padding:0 18px}
.c{background:#fff;border-radius:20px;padding:24px;box-shadow:0 10px 40px rgba(26,0,45,.06);margin-bottom:16px}h1{font-size:28px;margin:0 0 6px}
.btn{font:600 15px Poppins,Arial;min-height:44px;padding:10px 20px;border-radius:999px;border:0;background:linear-gradient(90deg,#FC6D5A,#E90649);color:#fff;cursor:pointer}
.ok{color:#1E9E73;font-weight:600}.msg{background:#FFF4F6;border-radius:14px;padding:12px 16px;margin-bottom:16px}a{color:#572960}</style></head>
<body><div class="w">
<p><a href="./">← Projetos</a> · <a href="feedbacks.php">Feedbacks</a></p>
<div class="c"><h1>Importar aprovações antigas</h1><p>Traz para o portal o que o cliente já tinha aprovado no artefato anterior. Cada cliente só pode ser importado uma vez.</p></div>
<?php if ($msg): ?><div class="msg" role="status"><?= h($msg) ?></div><?php endif; ?>
<?php if (!$lista): ?><div class="c">Nenhum cliente com aprovações para importar.</div><?php endif; ?>
<?php foreach ($lista as $slug => $x): ?>
<div class="c"><b><?= h($x['cliente']) ?></b><br><span><?= count($x['j']['linhas']) ?> registros<?= !empty($x['j']['origem']) ? ' · de ' . h($x['j']['origem']) : '' ?></span>
<p><?php if ($x['feito']): ?><span class="ok">Já importado.</span> <a href="<?= h(url_inicio($slug)) ?>">Abrir o cliente</a>
<?php else: ?><form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="p" value="<?= h($slug) ?>"><button class="btn">Importar agora</button></form><?php endif; ?></p></div>
<?php endforeach; ?>
</div></body></html>
