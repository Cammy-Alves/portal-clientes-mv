<?php
/** Entrega artes e vídeos só para quem está logado e tem acesso ao projeto. Aceita pedidos parciais (vídeo). */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
$u = usuario_atual();
if (!$u) { http_response_code(401); exit; }
$p = isset($_GET['p']) ? (string)$_GET['p'] : '';
if (!pode_ver($u, $p)) { http_response_code(404); exit; }
$f = preg_replace('#^media/#', '', str_replace('\\', '/', isset($_GET['f']) ? (string)$_GET['f'] : ''));
if ($f === '' || strpos($f, '..') !== false || !preg_match('#^[A-Za-z0-9._ /()-]+$#', $f)) { http_response_code(400); exit; }
$arq = false;
foreach ([PASTA_PROJETOS, PASTA_ARQUIVOS] as $raiz) {
  if ($raiz === '') continue;
  $base = realpath("$raiz/$p/media");
  $x = $base ? realpath("$base/$f") : false;
  if ($x && strpos($x, $base . DIRECTORY_SEPARATOR) === 0 && is_file($x)) { $arq = $x; break; }
}
if (!$arq) { http_response_code(404); exit; }
$tipos = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'svg' => 'image/svg+xml',
  'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm', 'pdf' => 'application/pdf'];
$ext = strtolower(pathinfo($arq, PATHINFO_EXTENSION));
if (!isset($tipos[$ext])) { http_response_code(415); exit; }
session_write_close(); // não trava outras abas enquanto o vídeo carrega
// Hospedagem compartilhada: sem compressão nem buffer na saída (quebram o vídeo) e sem limite de tempo.
@ini_set('zlib.output_compression', 'Off');
while (ob_get_level()) @ob_end_clean();
@set_time_limit(0);
$video = in_array($ext, ['mp4', 'mov', 'webm'], true);
$tam = filesize($arq);
$ini = 0; $fim = $tam - 1;
header('Content-Type: ' . $tipos[$ext]);
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=3600');
$mt = filemtime($arq); $etag = '"' . dechex($mt) . '-' . dechex($tam) . '"';
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mt) . ' GMT');
header('ETag: ' . $etag);
header('X-Accel-Buffering: no');
if (!isset($_SERVER['HTTP_RANGE']) && ((isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) || (isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $mt))) { http_response_code(304); exit; }
if ($ext === 'svg') header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $r)) {
  if ($r[1] === '' && $r[2] !== '') { $ini = max(0, $tam - (int)$r[2]); }
  else {
    $ini = (int)$r[1];
    if ($r[2] !== '') $fim = min((int)$r[2], $tam - 1);
    // Vídeo: pedido "daqui até o fim" vira um pedaço de 2 MB. Cada resposta termina rápido e não prende o PHP do servidor;
    // o navegador pede o pedaço seguinte sozinho.
    elseif ($video) $fim = min($ini + 2097152 - 1, $tam - 1);
  }
  if ($ini > $fim || $ini >= $tam) { http_response_code(416); header("Content-Range: bytes */$tam"); exit; }
  http_response_code(206);
  header("Content-Range: bytes $ini-$fim/$tam");
}
header('Content-Length: ' . ($fim - $ini + 1));
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
$fp = fopen($arq, 'rb');
fseek($fp, $ini);
$falta = $fim - $ini + 1;
while ($falta > 0 && !feof($fp) && !connection_aborted()) { $b = fread($fp, min(262144, $falta)); if ($b === '' || $b === false) break; echo $b; flush(); $falta -= strlen($b); }
fclose($fp);
