<?php
/** Exportação dos feedbacks (só equipe MV). formato = texto | csv | json */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');

$u = usuario_atual();
if (!eh_mv($u)) { http_response_code(403); exit('Acesso restrito à equipe MV.'); }
$p = isset($_GET['p']) ? (string)$_GET['p'] : '';
if (!pode_ver($u, $p)) { http_response_code(404); exit('Projeto não encontrado.'); }
$formato = isset($_GET['formato']) ? (string)$_GET['formato'] : 'texto';

$posts = posts_do_projeto($p);
$rev = estado_revisoes($p);
$info = projeto_info($p);
$nomeProj = isset($info['nome']) ? $info['nome'] : $p;
$LBL = ['aprovado' => 'Aprovado', 'ajuste' => 'AJUSTE', 'pendente' => 'Pendente'];

if ($formato === 'json') {
  header('Content-Type: application/json; charset=utf-8');
  header('Content-Disposition: attachment; filename="feedbacks-' . $p . '-' . date('Y-m-d') . '.json"');
  echo json_encode(['projeto' => $p, 'exportado_em' => agora_iso(), 'estado' => (object)$rev, 'historico' => historico($p)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
  exit;
}

if ($formato === 'csv') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="feedbacks-' . $p . '-' . date('Y-m-d') . '.csv"');
  $out = fopen('php://output', 'w');
  fwrite($out, "\xEF\xBB\xBF");
  fputcsv($out, ['Data do post', 'Post', 'Formato', 'Arte', 'Pedido na arte', 'Legenda', 'Pedido na legenda', 'Legenda editada pelo cliente', 'Última ação'], ';');
  foreach ($posts as $r) {
    $o = isset($rev[$r['id']]) ? $rev[$r['id']] : [];
    $a = isset($o['arte']) ? $o['arte'] : []; $l = isset($o['legenda']) ? $o['legenda'] : []; $t = isset($o['texto']) ? $o['texto'] : [];
    $ult = [];
    foreach ([$a, $l, $t] as $x) if (!empty($x['at'])) $ult[$x['at']] = data_local($x["at"], fuso_projeto($p)) . ' · ' . $x['by'];
    krsort($ult); $ult = array_values($ult);
    fputcsv($out, [
      $r['date'], $r['title'], $r['fmt'],
      $LBL[isset($a['s']) ? $a['s'] : 'pendente'], isset($a['note']) ? $a['note'] : '',
      $LBL[isset($l['s']) ? $l['s'] : 'pendente'], isset($l['note']) ? $l['note'] : '',
      isset($t['v']) ? $t['v'] : '', $ult ? $ult[0] : '',
    ], ';');
  }
  exit;
}

// Texto: resumo pronto para colar na conversa com o Claude.
header('Content-Type: text/plain; charset=utf-8');
$tot = 0; $ok = 0; $aj = 0; $linhas = [];
foreach ($posts as $r) {
  $o = isset($rev[$r['id']]) ? $rev[$r['id']] : [];
  $partes = [];
  foreach (['arte' => ($r['kind'] === 'video' ? 'Vídeo' : 'Arte'), 'legenda' => 'Legenda'] as $k => $rot) {
    $s = isset($o[$k]['s']) ? $o[$k]['s'] : 'pendente';
    $tot++; if ($s === 'aprovado') $ok++; if ($s === 'ajuste') $aj++;
    $linha = "  - $rot: " . $LBL[$s];
    if ($s === 'ajuste' && !empty($o[$k]['note'])) $linha .= ' — "' . $o[$k]['note'] . '"';
    if (!empty($o[$k]['at'])) $linha .= ' (' . $o[$k]['by'] . ', ' . data_local($o[$k]["at"], fuso_projeto($p)) . ')';
    $partes[] = $linha;
  }
  if (isset($o['texto']) && $o['texto']['v'] !== null) {
    $partes[] = '  - Legenda editada pelo cliente (' . $o['texto']['by'] . "):\n" . preg_replace('/^/m', '    ', $o['texto']['v']);
  }
  $linhas[] = '[' . $r['id'] . '] ' . substr($r['date'], 8, 2) . '/' . substr($r['date'], 5, 2) . ' · ' . $r['fmt'] . ' · ' . $r['title'] . "\n" . implode("\n", $partes);
}
$planoTxt = [];
foreach (itens_plano($p) as $it) {
  $o = isset($rev[$it['id']]['plano']) ? $rev[$it['id']]['plano'] : [];
  $s = isset($o['s']) ? $o['s'] : 'pendente';
  $linha = '[' . $it['id'] . '] ' . $it['rotulo'] . ' · ' . $it['titulo'] . "\n  - " . $LBL[$s];
  if ($s === 'ajuste' && !empty($o['note'])) $linha .= ' — "' . $o['note'] . '"';
  if ($s === 'aprovado' && !empty($o['valor'])) $linha .= ' — valor aprovado: ' . $o['valor'];
  if (!empty($o['at'])) $linha .= ' (' . $o['by'] . ', ' . data_local($o["at"], fuso_projeto($p)) . ')';
  $planoTxt[] = $linha;
}
echo "Feedbacks do cliente · $nomeProj · exportado em " . data_local(agora_iso(), fuso_projeto($p)) . " (fuso " . fuso_projeto($p) . ")\n";
echo "$ok de $tot itens aprovados · $aj com ajuste\n\n";
if ($planoTxt) echo implode("\n\n", $planoTxt) . "\n\n";
echo implode("\n\n", $linhas) . "\n";
