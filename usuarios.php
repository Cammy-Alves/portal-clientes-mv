<?php
/** Só administradores: criar, editar e desativar usuários, dar acesso a projetos e gerar links de convite. */
require __DIR__ . '/inc/app.php';
iniciar_sessao();
header('X-Robots-Tag: noindex, nofollow');
$u = usuario_atual();
if (!$u) { header('Location: ./'); exit; }
if (!eh_admin($u)) pagina_erro(403, 'Só administradores gerenciam usuários.');

$projs = todos_os_projetos();
$slugs = array_column($projs, 'slug');

function admins_ativos() { return (int)db()->query("SELECT COUNT(*) FROM portal_usuarios WHERE papel = 'admin' AND ativo = 1")->fetchColumn(); }
function voltar($q = '') { header('Location: usuarios.php' . $q, true, 303); exit; }
function flash($tipo, $msg, $link = '') { $_SESSION['us_msg'] = [$tipo, $msg, $link]; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_ok(isset($_POST['csrf']) ? $_POST['csrf'] : '')) { flash('erro', 'Esta página ficou aberta por muito tempo. Tente de novo agora.'); voltar(); }
  $acao = isset($_POST['acao']) ? (string)$_POST['acao'] : '';
  $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
  $alvo = $id ? usuario_por_id($id) : null;

  if ($acao === 'importar') {
    $n = importar_usuarios_config();
    flash('ok', $n ? ($n === 1 ? '1 usuário trazido' : "$n usuários trazidos") . " do config.php, com a mesma senha de antes (agora criptografada). Confira o papel de cada um." : 'Todos os usuários do config.php já estavam aqui.');
    voltar();
  }

  if ($acao === 'salvar') {
    $nome = trim(isset($_POST['nome']) ? (string)$_POST['nome'] : '');
    $login = mb_strtolower(trim(isset($_POST['login']) ? (string)$_POST['login'] : ''));
    $email = trim(isset($_POST['email']) ? (string)$_POST['email'] : '');
    $papel = isset($_POST['papel']) ? (string)$_POST['papel'] : 'cliente';
    $q = $id ? "?editar=$id" : '?novo=1';
    $erro = '';
    if ($nome === '') $erro = 'Preencha o nome.';
    elseif (!preg_match('/^[a-z0-9._@-]{3,60}$/', $login)) $erro = 'O usuário precisa ter de 3 a 60 caracteres: letras minúsculas, números, ponto, hífen, @ ou _.';
    elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $erro = 'O e-mail não parece válido.';
    elseif (!array_key_exists($papel, PAPEIS)) $erro = 'Escolha o papel.';
    else { $outro = usuario_por_login($login); if ($outro && (int)$outro['id'] !== $id) $erro = 'Esse usuário já existe. Escolha outro.'; }
    if (!$erro && $alvo && $alvo['papel'] === 'admin' && $papel !== 'admin') {
      if ((int)$alvo['id'] === $u['id']) $erro = 'Você não pode tirar o seu próprio papel de administrador.';
      elseif (admins_ativos() <= 1) $erro = 'Precisa sobrar pelo menos um administrador.';
    }
    if ($erro) { $_SESSION['us_form'] = $_POST; flash('erro', $erro); voltar($q); }

    if ($alvo) {
      db()->prepare('UPDATE portal_usuarios SET nome = ?, login = ?, email = ?, papel = ? WHERE id = ?')->execute([$nome, $login, $email ?: null, $papel, $id]);
    } else {
      db()->prepare('INSERT INTO portal_usuarios (login, nome, email, papel, senha_hash, ativo, criado_em) VALUES (?,?,?,?,NULL,1,?)')->execute([$login, $nome, $email ?: null, $papel, agora_iso()]);
      $id = (int)db()->lastInsertId();
    }
    db()->prepare('DELETE FROM portal_acessos WHERE usuario_id = ?')->execute([$id]);
    if ($papel === 'cliente') {
      $ac = isset($_POST['acesso']) && is_array($_POST['acesso']) ? $_POST['acesso'] : [];
      $rs = isset($_POST['restrito']) && is_array($_POST['restrito']) ? $_POST['restrito'] : [];
      foreach ($slugs as $s) if (!empty($ac[$s]) && array_key_exists($ac[$s], NIVEIS)) salvar_acesso($id, $s, $ac[$s], !empty($rs[$s]));
    }
    if (!$alvo) {
      $tok = criar_token($id, 'convite', 7);
      $link = url_portal() . 'definir-senha.php?t=' . $tok;
      $env = '';
      $bv = email_boas_vindas(usuario_por_id($id), $link);
      if ($email && !empty($_POST['enviar']) && enviar_email($email, $bv[0], $bv[1])) $env = ' O link também foi enviado para ' . $email . '.';
      flash('ok', "Usuário criado. Mande o link abaixo para $nome criar a senha. Ele vale por 7 dias e funciona uma vez só.$env", $link);
    } else flash('ok', 'Alterações salvas.');
    voltar("?editar=$id");
  }

  if (!$alvo) { flash('erro', 'Usuário não encontrado.'); voltar(); }

  if ($acao === 'link') {
    $tok = criar_token($id, $alvo['senha_hash'] ? 'senha' : 'convite', 7);
    $link = url_portal() . 'definir-senha.php?t=' . $tok;
    $env = '';
    $em = $alvo['senha_hash'] ? ['Crie sua senha da Central MV', 'Olá, ' . primeiro_nome($alvo) . ".\n\nUse este link para criar uma senha nova para a Central MV (vale por 7 dias):\n$link\n\nSeu usuário: {$alvo['login']}\n\nSe você não pediu, ignore este e-mail: a senha atual continua valendo.\n\n" . rodape_email()] : email_boas_vindas($alvo, $link);
    if ($alvo['email'] && !empty($_POST['enviar']) && enviar_email($alvo['email'], $em[0], $em[1])) $env = ' O link também foi enviado para ' . $alvo['email'] . '.';
    flash('ok', 'Link gerado. Ele vale por 7 dias e funciona uma vez só. A senha atual continua valendo até a pessoa criar a nova.' . $env, $link);
    voltar("?editar=$id");
  }
  if ($acao === 'boasvindas') {
    if (!filter_var(trim((string)$alvo['email']), FILTER_VALIDATE_EMAIL)) { flash('erro', 'Cadastre o e-mail da pessoa antes de enviar as boas-vindas.'); voltar("?editar=$id"); }
    $bv = email_boas_vindas($alvo);
    $ok = enviar_email(trim($alvo['email']), $bv[0], $bv[1]);
    flash($ok ? 'ok' : 'erro', $ok ? 'E-mail de boas-vindas enviado para ' . trim($alvo['email']) . '.' : 'O e-mail não saiu. Confira o SMTP no config.php.');
    voltar("?editar=$id");
  }
  if ($acao === 'desativar') {
    if ((int)$alvo['id'] === $u['id']) flash('erro', 'Você não pode desativar o seu próprio usuário.');
    elseif ($alvo['papel'] === 'admin' && admins_ativos() <= 1) flash('erro', 'Precisa sobrar pelo menos um administrador.');
    else {
      db()->prepare('UPDATE portal_usuarios SET ativo = 0 WHERE id = ?')->execute([$id]);
      db()->prepare('UPDATE portal_tokens SET usado = 1 WHERE usuario_id = ?')->execute([$id]);
      flash('ok', $alvo['nome'] . ' foi desativado e não entra mais. O histórico de aprovações dele continua guardado.');
    }
    voltar("?editar=$id");
  }
  if ($acao === 'reativar') {
    db()->prepare('UPDATE portal_usuarios SET ativo = 1 WHERE id = ?')->execute([$id]);
    flash('ok', $alvo['nome'] . ' foi reativado. Se ele não lembrar a senha, gere um link de nova senha.');
    voltar("?editar=$id");
  }
  voltar();
}

$msg = isset($_SESSION['us_msg']) ? $_SESSION['us_msg'] : null; unset($_SESSION['us_msg']);
$formAnt = isset($_SESSION['us_form']) ? $_SESSION['us_form'] : null; unset($_SESSION['us_form']);
$todos = db()->query('SELECT * FROM portal_usuarios ORDER BY ativo DESC, papel ASC, nome ASC')->fetchAll();
$faltamConfig = 0; foreach (usuarios_config() as $cu) if (!empty($cu['login']) && !usuario_por_login($cu['login'])) $faltamConfig++;

$editId = isset($_GET['editar']) ? (int)$_GET['editar'] : 0;
$ed = $editId ? usuario_por_id($editId) : null;
$novo = !$ed && !empty($_GET['novo']);
$abrirForm = $ed || $novo;
$f = $ed ? $ed : ['id' => 0, 'nome' => '', 'login' => '', 'email' => '', 'papel' => 'cliente', 'ativo' => 1, 'senha_hash' => null];
$acF = $ed ? acessos_do_usuario($ed['id']) : [];
if ($formAnt) { foreach (['nome', 'login', 'email', 'papel'] as $k) if (isset($formAnt[$k])) $f[$k] = $formAnt[$k];
  $acF = []; foreach ($slugs as $s) if (!empty($formAnt['acesso'][$s])) $acF[$s] = ['nivel' => $formAnt['acesso'][$s], 'restrito' => !empty($formAnt['restrito'][$s])]; }

$nomesP = []; foreach ($projs as $pr) $nomesP[$pr['slug']] = isset($pr['nome']) ? $pr['nome'] : $pr['slug'];
$temRestrito = []; foreach ($projs as $pr) foreach (isset($pr['modulos']) ? $pr['modulos'] : [] as $m) if (!empty($m['restrito'])) $temRestrito[$pr['slug']][] = isset($m['titulo']) ? $m['titulo'] : $m['id'];
$hero = '<p class="sobre">Só administradores</p><h1>Usuários</h1><p class="lead">Quem entra na Central MV, o que cada um vê e quem pode aprovar.</p>';
?><!DOCTYPE html>
<html lang="pt-BR"><head><?= cabeca_html('Usuários | ' . NOME_PORTAL) ?>
<style>
.duas{display:flex;flex-wrap:wrap;gap:40px;align-items:flex-start}
.duas>.lista-u{flex:999 1 560px}.duas>.form-u{flex:1 1 420px;position:sticky;top:16px}
.papeis{display:grid;gap:8px;margin-top:6px}
.papeis label{display:flex;gap:12px;align-items:flex-start;padding:12px 14px;border-radius:12px;box-shadow:inset 0 0 0 1.5px var(--linha);cursor:pointer}
.papeis label:has(input:checked){box-shadow:inset 0 0 0 2.5px var(--ameixa);background:var(--esp-bg)}
.papeis input{width:20px;height:20px;accent-color:var(--rosa);margin:3px 0 0;flex:none}
.papeis b{display:block}.papeis span{font-size:14px;color:var(--suave)}
.proj{padding:12px 0;border-top:1px solid var(--linha)}
.proj:first-of-type{border-top:0}
.proj select{max-width:260px}
.link-box{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}.link-box input{flex:1 1 300px;font-size:14px}
.inativo td{color:var(--suave)}
</style></head>
<body>
<?= topo_mv_html($u, 'usuarios', $hero, 'liso') ?>
<main class="miolo">
  <?php if ($msg): ?><div class="aviso <?= $msg[0] === 'erro' ? 'erro' : 'ok' ?>" role="<?= $msg[0] === 'erro' ? 'alert' : 'status' ?>"><?= h($msg[1]) ?>
    <?php if ($msg[2]): ?><div class="link-box"><input type="text" id="lnk" readonly value="<?= h($msg[2]) ?>" aria-label="Link para criar a senha"><button class="btn peq" type="button" data-copiar="lnk">Copiar link</button><a class="btn peq" target="_blank" rel="noopener" href="https://wa.me/?text=<?= h(rawurlencode('Seu acesso à Central MV, da MV Marketing: crie sua senha por este link (vale 7 dias): ' . $msg[2])) ?>">Enviar pelo WhatsApp</a></div><?php endif; ?>
  </div><?php endif; ?>

  <?php if ($faltamConfig): ?>
  <div class="aviso" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap"><span style="flex:1 1 360px"><b><?= $faltamConfig === 1 ? '1 usuário ainda está' : $faltamConfig . ' usuários ainda estão' ?> só no config.php antigo.</b> Eles já conseguem entrar (e vêm para cá sozinhos no primeiro login), mas você pode trazer todos agora com a mesma senha.</span>
    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="importar"><button class="btn prim peq">Trazer do config.php</button></form></div>
  <?php endif; ?>

  <div class="duas">
  <section class="lista-u" aria-labelledby="t-lista">
    <div class="secao-cab"><h2 id="t-lista">Todos os usuários</h2><a class="btn prim peq" href="?novo=1">+ Novo usuário</a></div>
    <div class="tabela"><table style="min-width:640px">
      <thead><tr><th>Nome</th><th>Papel</th><th>Projetos</th><th>Último acesso</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($todos as $t): $ac = acessos_do_usuario($t['id']); ?>
        <tr class="<?= (int)$t['ativo'] ? '' : 'inativo' ?>">
          <td><b><?= h($t['nome']) ?></b><span class="dica" style="display:block;margin:0"><?= h($t['login']) ?><?= (int)$t['ativo'] ? '' : ' · desativado' ?><?= $t['senha_hash'] ? '' : ' · ainda sem senha' ?></span></td>
          <td><?= h(PAPEIS[$t['papel']] ?? $t['papel']) ?></td>
          <td class="pequeno"><?php if ($t['papel'] !== 'cliente') echo 'Todos'; else { $x = []; foreach ($ac as $s => $a) $x[] = (isset($nomesP[$s]) ? $nomesP[$s] : $s) . ' (' . mb_strtolower(NIVEIS[$a['nivel']] ?? $a['nivel']) . ($a['restrito'] ? ', vê restritas' : '') . ')'; echo h($x ? implode(' · ', $x) : 'Nenhum'); } ?></td>
          <td class="pequeno" style="white-space:nowrap"><?= h($t['ultimo_acesso'] ? data_local($t['ultimo_acesso']) : '—') ?></td>
          <td><a class="btn peq" href="?editar=<?= (int)$t['id'] ?>">Editar</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$todos): ?><tr><td colspan="5" class="suave">Nenhum usuário no banco ainda.</td></tr><?php endif; ?>
      </tbody></table></div>
    <p class="dica" style="margin-top:14px">Ninguém é apagado: quem sai é desativado, e o histórico de aprovações continua com o nome da pessoa.</p>
  </section>

  <?php if ($abrirForm): ?>
  <section class="form-u cartao" aria-labelledby="t-form">
    <h2 id="t-form" class="t" style="font-size:22px"><?= $ed ? 'Editar ' . h($ed['nome']) : 'Novo usuário' ?></h2>
    <form method="post">
      <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
      <label class="campo" for="nome">Nome</label><input id="nome" name="nome" required value="<?= h($f['nome']) ?>" placeholder="Ex.: Ana Souza (Marketing UNNIO)">
      <label class="campo" for="login">Usuário para entrar</label><input id="login" name="login" required autocapitalize="none" spellcheck="false" value="<?= h($f['login']) ?>" placeholder="ex.: ana.unnio">
      <label class="campo" for="email">E-mail <span class="suave" style="font-weight:400">(opcional)</span></label><input id="email" name="email" type="email" value="<?= h($f['email']) ?>">
      <p class="dica">Serve para mandar o link de senha por e-mail, se o envio de e-mail estiver configurado.</p>
      <fieldset style="border:0;padding:0;margin:18px 0 0"><legend class="campo" style="margin:0 0 6px;font-weight:600">Papel</legend>
        <div class="papeis">
          <?php foreach (['cliente' => 'Vê só os projetos liberados abaixo.', 'equipe' => 'Vê todos os projetos, aprova pelo cliente, muda datas e publicação, vê os feedbacks.', 'admin' => 'Tudo da equipe e também gerencia usuários.'] as $k => $d): ?>
          <label><input type="radio" name="papel" value="<?= $k ?>" <?= $f['papel'] === $k ? 'checked' : '' ?>><span><b><?= h(PAPEIS[$k]) ?></b><span><?= h($d) ?></span></span></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <div id="bloco-proj" <?= $f['papel'] === 'cliente' ? '' : 'hidden' ?>>
        <p class="campo" style="margin-bottom:0">Projetos</p>
        <?php foreach ($projs as $pr): $s = $pr['slug']; $a = isset($acF[$s]) ? $acF[$s] : null; ?>
        <div class="proj">
          <label class="campo" for="ac-<?= h($s) ?>" style="margin:0 0 6px"><?= h(isset($pr['nome']) ? $pr['nome'] : $s) ?></label>
          <select id="ac-<?= h($s) ?>" name="acesso[<?= h($s) ?>]">
            <option value="">Sem acesso</option>
            <option value="aprovador" <?= $a && $a['nivel'] === 'aprovador' ? 'selected' : '' ?>>Aprova e pede ajuste</option>
            <option value="leitura" <?= $a && $a['nivel'] === 'leitura' ? 'selected' : '' ?>>Só vê</option>
          </select>
          <?php if (!empty($temRestrito[$s])): ?><label class="check"><input type="checkbox" name="restrito[<?= h($s) ?>]" value="1" <?= $a && $a['restrito'] ? 'checked' : '' ?>> Vê abas restritas: <?= h(implode(', ', $temRestrito[$s])) ?></label><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if (!$projs): ?><p class="suave">Nenhum projeto encontrado.</p><?php endif; ?>
      </div>
      <?php if (!$ed && smtp_configurado()): ?><label class="check" style="margin-top:16px"><input type="checkbox" name="enviar" value="1" checked> Enviar o link de senha por e-mail também</label><?php endif; ?>
      <div class="acoes" style="margin-top:22px"><button class="btn prim"><?= $ed ? 'Salvar' : 'Criar e gerar link de senha' ?></button><a class="btn link" href="usuarios.php">Cancelar</a></div>
    </form>
    <?php if ($ed): ?>
    <hr style="border:0;border-top:1px solid var(--linha);margin:26px 0 8px">
    <form method="post" style="margin-top:12px"><?= csrf_campo() ?><input type="hidden" name="acao" value="link"><input type="hidden" name="id" value="<?= (int)$ed['id'] ?>">
      <p style="margin:0 0 8px"><b><?= $ed['senha_hash'] ? 'Esqueceu a senha?' : 'Ainda sem senha' ?></b> <span class="suave pequeno">Gere um link para a pessoa criar a senha ela mesma. A MV nunca vê a senha.</span></p>
      <?php if ($ed['email'] && smtp_configurado()): ?><label class="check"><input type="checkbox" name="enviar" value="1" checked> Enviar também para <?= h($ed['email']) ?></label><?php endif; ?>
      <button class="btn peq"><?= $ed['senha_hash'] ? 'Gerar link de nova senha' : 'Gerar link de convite' ?></button></form>
    <?php if ($ed['papel'] === 'cliente'): ?>
    <form method="post" style="margin-top:20px"><?= csrf_campo() ?><input type="hidden" name="acao" value="boasvindas"><input type="hidden" name="id" value="<?= (int)$ed['id'] ?>">
      <p style="margin:0 0 8px"><b>E-mail de boas-vindas</b> <span class="suave pequeno">Apresenta a Central MV: o que tem lá, o endereço e o usuário. A senha nunca vai no e-mail.</span></p>
      <?php if (!$ed['senha_hash']): ?><p class="suave pequeno" style="margin:0">Esta pessoa ainda não tem senha: o link de convite acima já vai com as boas-vindas.</p>
      <?php elseif (!filter_var(trim((string)$ed['email']), FILTER_VALIDATE_EMAIL)): ?><p class="suave pequeno" style="margin:0">Cadastre o e-mail desta pessoa no formulário acima para enviar.</p>
      <?php elseif (!smtp_configurado()): ?><p class="suave pequeno" style="margin:0">O envio de e-mail não está configurado no config.php (SMTP).</p>
      <?php else: ?><button class="btn peq">Enviar boas-vindas para <?= h(trim($ed['email'])) ?></button><?php endif; ?></form>
    <?php endif; ?>
    <?php if ((int)$ed['id'] !== $u['id']): ?>
    <form method="post" style="margin-top:16px"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$ed['id'] ?>">
      <?php if ((int)$ed['ativo']): ?><input type="hidden" name="acao" value="desativar"><button type="button" class="btn link" data-conf>Desativar este usuário</button><button class="btn peq" hidden>Confirmar: desativar <?= h(primeiro_nome($ed)) ?></button>
      <?php else: ?><input type="hidden" name="acao" value="reativar"><button class="btn peq">Reativar</button><?php endif; ?></form>
    <?php endif; endif; ?>
  </section>
  <?php endif; ?>
  </div>
</main>
<script>
document.addEventListener('change',e=>{if(e.target.name==='papel')document.getElementById('bloco-proj').hidden=e.target.value!=='cliente'});
document.addEventListener('click',async e=>{const c=e.target.closest('[data-copiar]');if(c){const i=document.getElementById(c.dataset.copiar);i.select();try{await navigator.clipboard.writeText(i.value);c.textContent='Copiado ✓'}catch(x){document.execCommand('copy');c.textContent='Copiado ✓'}return}
  const d=e.target.closest('[data-conf]');if(d){d.hidden=true;const b=d.nextElementSibling;b.hidden=false;b.focus();setTimeout(()=>{b.hidden=true;d.hidden=false},6000)}});
</script>
</body></html>
