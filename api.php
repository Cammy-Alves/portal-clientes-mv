<?php
/**
 * API do painel.
 * GET  api.php?p=<projeto>            -> revisões atuais, usuário e token
 * POST api.php?p=<projeto>  (JSON)    -> {csrf, id, campo, status, nota, texto|data|link|valor}
 *
 * Quem pode o quê:
 * - arte, legenda, plano: cliente com nível "aprovador" e a MV;
 * - texto (legenda editada): aprovador e MV;
 * - publicacao, data: só a MV.
 */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');

$u = usuario_atual();
if (!$u) json_saida(['erro' => 'Sessão expirada. Entre de novo.'], 401);
$p = isset($_GET['p']) ? (string)$_GET['p'] : '';
if (!pode_ver($u, $p)) json_saida(['erro' => 'Projeto não encontrado.'], 404);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  json_saida([
    'usuario' => ['nome' => $u['nome'], 'mv' => eh_mv($u), 'pode' => pode_aprovar($u, $p)],
    'csrf' => $_SESSION['csrf'],
    'rev' => (object)estado_revisoes($p),
  ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_saida(['erro' => 'Método não permitido.'], 405);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in) || !csrf_ok(isset($in['csrf']) ? $in['csrf'] : '')) json_saida(['erro' => 'A página expirou. Recarregue e tente de novo.'], 403);
if (!pode_aprovar($u, $p)) json_saida(['erro' => 'Seu acesso a este projeto é só de leitura.'], 403);

$ids = array_column(posts_do_projeto($p), 'id');
$idsPlano = array_column(itens_plano($p), 'id');
$id = isset($in['id']) ? (string)$in['id'] : '';
$campo = isset($in['campo']) ? (string)$in['campo'] : '';
$okPost = in_array($id, $ids, true) && in_array($campo, ['arte', 'legenda', 'texto'], true);
$okPlano = in_array($id, $idsPlano, true) && $campo === 'plano';
$okPub = in_array($id, $ids, true) && in_array($campo, ['publicacao', 'data'], true);
if ($okPub && !eh_mv($u)) json_saida(['erro' => 'Só a MV altera publicação e data.'], 403);
if (!$okPost && !$okPlano && !$okPub) json_saida(['erro' => 'Item inválido.'], 400);

$status = null; $nota = null; $texto = null;
if ($campo === 'texto') {
  $texto = array_key_exists('texto', $in) && $in['texto'] !== null ? mb_substr((string)$in['texto'], 0, 5000) : null;
} elseif ($campo === 'data') {
  $v = trim(isset($in['data']) ? (string)$in['data'] : '');
  if ($v !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !strtotime($v))) json_saida(['erro' => 'Data inválida.'], 400);
  $status = 'data'; $nota = ''; $texto = $v !== '' ? $v : null;
} elseif ($campo === 'publicacao') {
  $status = isset($in['status']) ? (string)$in['status'] : '';
  if (!in_array($status, ['nao', 'programado', 'publicado'], true)) json_saida(['erro' => 'Status de publicação inválido.'], 400);
  $link = trim(isset($in['link']) ? (string)$in['link'] : '');
  if ($link !== '' && !preg_match('#^https?://#i', $link)) json_saida(['erro' => 'O link precisa começar com https://'], 400);
  $texto = $link !== '' ? mb_substr($link, 0, 500) : null;
  $nota = '';
} else {
  $status = isset($in['status']) ? (string)$in['status'] : '';
  if (!in_array($status, ['aprovado', 'ajuste', 'pendente'], true)) json_saida(['erro' => 'Status inválido.'], 400);
  $nota = mb_substr(trim(isset($in['nota']) ? (string)$in['nota'] : ''), 0, 3000);
  // No plano de mídia, o valor aprovado vai junto (guardado na coluna texto).
  if ($campo === 'plano' && $status === 'aprovado') {
    $semValor = false;
    foreach (itens_plano($p) as $r) if ($r['id'] === $id) $semValor = !empty($r['sem_valor']);
    if (!$semValor) {
      $texto = mb_substr(trim(isset($in['valor']) ? (string)$in['valor'] : ''), 0, 60);
      if ($texto === '') json_saida(['erro' => 'Informe o valor aprovado.'], 400);
    }
  }
  if ($status === 'ajuste' && $nota === '') json_saida(['erro' => 'Escreva o que precisa mudar.'], 400);
}

gravar_revisao($p, $id, $campo, $status, $nota, $texto, $u);
// Legenda editada volta para pendente: quem aprova precisa ver a versão nova.
if ($campo === 'texto') {
  gravar_revisao($p, $id, 'legenda', 'pendente', eh_mv($u) ? 'Legenda revisada pela MV' : '', null, $u);
  // Edição feita pela própria MV não entra na lista "Para fazer" da MV.
  if (eh_mv($u)) gravar_revisao($p, $id, 'texto_visto', 'visto', '', null, $u);
}

// Aviso por e-mail para a MV quando o cliente pede ajuste, edita a legenda ou aprova um plano.
if (!eh_mv($u) && ($status === 'ajuste' || $campo === 'texto' || ($campo === 'plano' && $status === 'aprovado'))) {
  $titulo = '';
  foreach (posts_do_projeto($p) as $r) if ($r['id'] === $id) $titulo = $r['title'] . ' (' . $r['date'] . ')';
  $rot = 'Plano de mídia';
  foreach (itens_plano($p) as $r) if ($r['id'] === $id) { $titulo = $r['titulo']; $rot = $r['rotulo']; }
  $nomeP = nome_projeto($p);
  $rotm = mb_strtolower(mb_substr($rot, 0, 1)) . mb_substr($rot, 1);
  $oque = $campo === 'texto' ? 'editou a legenda' : ($campo === 'plano' ? ($status === 'aprovado' ? "aprovou: $rotm" : "pediu ajuste: $rotm") : 'pediu ajuste ' . ($campo === 'arte' ? 'na arte/vídeo' : 'na legenda'));
  $corpo = $u['nome'] . " $oque.\n\nProjeto: $nomeP\nItem: $titulo\n\n" . ($campo === 'texto' ? "Nova legenda:\n$texto" : ($status === 'aprovado' ? ($texto !== null && $texto !== '' ? "Valor aprovado: $texto" : 'Aprovado.') : "Pedido:\n$nota"));
  avisar_por_email("[$nomeP] " . $u['nome'] . " $oque", $corpo);
}

json_saida(['ok' => true, 'rev' => (object)estado_revisoes($p)]);
