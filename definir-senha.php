<?php
/** Link de convite ou de nova senha: a pessoa cria a própria senha. O link vale 7 dias e uma vez só. */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
$t = isset($_GET['t']) ? (string)$_GET['t'] : (isset($_POST['t']) ? (string)$_POST['t'] : '');
$tok = token_valido($t);
$alvo = $tok ? usuario_por_id($tok['usuario_id']) : null;
if ($alvo && (int)$alvo['ativo'] !== 1) $alvo = null;
$erro = '';
if ($alvo && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $nova = isset($_POST['nova']) ? (string)$_POST['nova'] : '';
  $rep = isset($_POST['repetir']) ? (string)$_POST['repetir'] : '';
  if (!csrf_ok(isset($_POST['csrf']) ? $_POST['csrf'] : '')) $erro = 'Esta página ficou aberta por muito tempo. Tente de novo agora.';
  elseif ($e = validar_senha_nova($nova, $rep)) $erro = $e;
  else {
    definir_senha($alvo['id'], $nova);
    usar_token($tok['id']);
    entrar_como($alvo['id']);
    header('Location: ./', true, 303); exit;
  }
}
?><!DOCTYPE html>
<html lang="pt-BR"><head><?= cabeca_html('Criar senha | ' . NOME_PORTAL) ?></head>
<body class="tela-centro">
<?php if (!$alvo): ?>
<main class="caixa">
  <img class="logo" src="assets/logo-mv.png" alt="MV Marketing">
  <h1>Este link não vale mais</h1>
  <p class="suave">Ele já foi usado ou passou de 7 dias. Peça um link novo para a equipe da MV.</p>
  <a class="btn" href="./">Ir para a entrada</a>
</main>
<?php else: ?>
<form class="caixa" method="post" autocomplete="on">
  <img class="logo" src="assets/logo-mv.png" alt="MV Marketing">
  <p class="olho">Central MV</p>
  <h1>Olá, <?= h(primeiro_nome($alvo)) ?>.</h1>
  <p class="suave" style="margin:0">Crie a sua senha para entrar na Central MV.</p>
  <?php if ($erro): ?><div class="aviso erro" role="alert" style="margin-top:16px"><?= h($erro) ?></div><?php endif; ?>
  <?= csrf_campo() ?><input type="hidden" name="t" value="<?= h($t) ?>">
  <label class="campo" for="usuario">Seu usuário</label>
  <input id="usuario" name="usuario" autocomplete="username" value="<?= h($alvo['login']) ?>" readonly>
  <p class="dica">Anote: é com ele que você entra.</p>
  <label class="campo" for="nova">Senha</label><input id="nova" name="nova" type="password" autocomplete="new-password" minlength="10" required autofocus>
  <p class="dica">Pelo menos 10 caracteres. Uma frase curta é fácil de lembrar e difícil de adivinhar.</p>
  <label class="campo" for="repetir">Repita a senha</label><input id="repetir" name="repetir" type="password" autocomplete="new-password" minlength="10" required>
  <label class="check" style="margin-top:12px"><input type="checkbox" id="ver"> Mostrar a senha</label>
  <button class="btn prim grande">Criar senha e entrar</button>
</form>
<script>document.getElementById('ver').addEventListener('change',e=>{for(const id of ['nova','repetir'])document.getElementById(id).type=e.target.checked?'text':'password'})</script>
<?php endif; ?>
</body></html>
