<?php
/** Minha conta: trocar a própria senha. */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
$u = usuario_atual();
if (!$u) { header('Location: ./'); exit; }
$erro = ''; $ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $atual = isset($_POST['atual']) ? (string)$_POST['atual'] : '';
  $nova = isset($_POST['nova']) ? (string)$_POST['nova'] : '';
  $rep = isset($_POST['repetir']) ? (string)$_POST['repetir'] : '';
  $row = usuario_por_id($u['id']);
  if (!csrf_ok(isset($_POST['csrf']) ? $_POST['csrf'] : '')) $erro = 'Esta página ficou aberta por muito tempo. Tente de novo agora.';
  elseif (bloqueado_por_tentativas($u['login'])) $erro = 'Muitas tentativas. Aguarde 15 minutos e tente de novo.';
  elseif (empty($row['senha_hash']) || !password_verify($atual, $row['senha_hash'])) { registrar_falha($u['login']); $erro = 'A senha atual não confere.'; }
  elseif ($e = validar_senha_nova($nova, $rep)) $erro = $e;
  else { definir_senha($u['id'], $nova); session_regenerate_id(true); $ok = 'Senha trocada. Use a nova senha na próxima vez que entrar.'; }
}
?><!DOCTYPE html>
<html lang="pt-BR"><head><?= cabeca_html('Minha conta | ' . NOME_PORTAL) ?></head>
<body class="tela-centro">
<form class="caixa" method="post">
  <img class="logo" src="assets/logo-mv.png" alt="MV Marketing">
  <p class="olho">Minha conta</p>
  <h1><?= h($u['nome']) ?></h1>
  <p class="suave" style="margin:0">Usuário: <b><?= h($u['login']) ?></b></p>
  <?php if ($erro): ?><div class="aviso erro" role="alert" style="margin-top:16px"><?= h($erro) ?></div><?php endif; ?>
  <?php if ($ok): ?><div class="aviso ok" role="status" style="margin-top:16px"><?= h($ok) ?></div><?php endif; ?>
  <?= csrf_campo() ?>
  <label class="campo" for="atual">Senha atual</label><input id="atual" name="atual" type="password" autocomplete="current-password" required>
  <label class="campo" for="nova">Senha nova</label><input id="nova" name="nova" type="password" autocomplete="new-password" minlength="10" required>
  <p class="dica">Pelo menos 10 caracteres. Uma frase curta é fácil de lembrar e difícil de adivinhar.</p>
  <label class="campo" for="repetir">Repita a senha nova</label><input id="repetir" name="repetir" type="password" autocomplete="new-password" minlength="10" required>
  <button class="btn prim grande">Trocar senha</button>
  <p style="text-align:center;margin:18px 0 0"><a href="./">← Voltar para a Central MV</a></p>
</form>
</body></html>
