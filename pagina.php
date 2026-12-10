<?php
/** Entrega os dashboards (páginas de resultado) só para quem está logado e tem acesso à aba. */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
$u = usuario_atual();
if (!$u) { http_response_code(401); exit('Entre no portal para ver esta página.'); }
$p = isset($_GET['p']) ? (string)$_GET['p'] : '';
$mid = isset($_GET['m']) ? (string)$_GET['m'] : '';
if (!pode_ver($u, $p)) { http_response_code(404); exit('Página não encontrada.'); }
$m = modulo_do_projeto($p, $mid); // já esconde abas restritas de quem não pode ver
if (!$m || $m['tipo'] !== 'pagina') { http_response_code(404); exit('Página não encontrada.'); }
$arq = arquivo_pagina($p, $m);
if (!$arq) { http_response_code(404); exit('Esta página ainda não foi publicada.'); }
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store');
readfile($arq);
