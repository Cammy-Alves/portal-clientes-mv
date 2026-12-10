<?php
/**
 * Central MV (portal de clientes da MV Marketing): funções compartilhadas.
 * Compatível com PHP 7.4+. Pasta bloqueada para acesso pela web (inc/.htaccess).
 *
 * Regra da casa: arquivos (código, projeto.json, data.json, páginas) chegam pelo Git.
 * O que muda no dia a dia (aprovações, datas, publicação, usuários) fica no banco.
 */
const NOME_PORTAL = 'Central MV';
const LINHA_PORTAL = 'Tudo o que a MV faz pela sua marca, num lugar só.';

define('RAIZ', dirname(__DIR__));
date_default_timezone_set('America/Sao_Paulo');

function cfg() {
  static $c = null;
  if ($c === null) {
    $arq = RAIZ . '/config.php';
    if (!is_file($arq)) { http_response_code(500); exit('Configuração ausente: suba o arquivo config.php.'); }
    $c = require $arq;
    if (!is_array($c)) { http_response_code(500); exit('config.php inválido.'); }
  }
  return $c;
}

/** Pasta dos projetos. Pode apontar para a pasta do portal antigo enquanto os dois rodam juntos. */
function pasta_projetos() {
  $c = cfg();
  if (!empty($c['pasta_projetos'])) {
    $p = (string)$c['pasta_projetos'];
    if ($p[0] !== '/' && !preg_match('#^[A-Za-z]:[\\\\/]#', $p)) $p = RAIZ . '/' . $p;
    $r = realpath($p);
    if ($r && is_dir($r)) return $r;
  }
  return RAIZ . '/projetos';
}
define('PASTA_PROJETOS', pasta_projetos());

/**
 * Pasta de arquivos que ficam só no servidor (mídia, páginas com dados pessoais).
 * Quando os projetos passam a vir do GitHub, aponte 'pasta_arquivos' para a pasta de projetos antiga:
 * o que não estiver na pasta principal é procurado lá.
 */
function pasta_arquivos() {
  $c = cfg();
  if (empty($c['pasta_arquivos'])) return '';
  $p = (string)$c['pasta_arquivos'];
  if ($p[0] !== '/' && !preg_match('#^[A-Za-z]:[\\\\/]#', $p)) $p = RAIZ . '/' . $p;
  $r = realpath($p);
  return ($r && is_dir($r) && $r !== realpath(PASTA_PROJETOS)) ? $r : '';
}
define('PASTA_ARQUIVOS', pasta_arquivos());

/**
 * Pasta onde está o projeto.json do cliente: a do GitHub (principal) se ele já migrou, senão a do servidor.
 * Os arquivos de dados (data.json, planos, abas) saem sempre dessa mesma pasta, para não misturar versões.
 */
function pasta_do_projeto($slug) {
  if (!slug_valido($slug)) return '';
  foreach ([PASTA_PROJETOS, PASTA_ARQUIVOS] as $base) if ($base !== '' && is_file("$base/$slug/projeto.json")) return "$base/$slug";
  return '';
}

/** Caminho de um arquivo do projeto: primeiro na pasta do projeto, depois na outra (mídia e páginas que ficam só no servidor). */
function arquivo_projeto($slug, $rel) {
  if (!slug_valido($slug) || $rel === '' || strpos($rel, '..') !== false) return '';
  $prim = pasta_do_projeto($slug);
  if ($prim && is_file("$prim/$rel")) return "$prim/$rel";
  foreach ([PASTA_PROJETOS, PASTA_ARQUIVOS] as $base) {
    if ($base === '') continue;
    $f = "$base/$slug/$rel";
    if (is_file($f)) return $f;
  }
  return '';
}

/* Cabeçalhos de segurança em todas as páginas */
if (!headers_sent()) {
  header('X-Content-Type-Options: nosniff');
  header('Referrer-Policy: same-origin');
  header('X-Frame-Options: SAMEORIGIN');
}

/* ---------- Banco ---------- */
function db() {
  static $pdo = null;
  if ($pdo) return $pdo;
  $c = cfg();
  $pdo = new PDO($c['db_dsn'], isset($c['db_usuario']) ? $c['db_usuario'] : null, isset($c['db_senha']) ? $c['db_senha'] : null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
  $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
  if ($mysql) $pdo->exec("SET NAMES utf8mb4");
  $id = $mysql ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
  $fim = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
  // Tabelas do portal antigo (não mudam)
  $pdo->exec("CREATE TABLE IF NOT EXISTS portal_revisoes (
    id $id, projeto VARCHAR(60) NOT NULL, post VARCHAR(60) NOT NULL, campo VARCHAR(20) NOT NULL,
    status VARCHAR(20) NULL, nota TEXT NULL, texto MEDIUMTEXT NULL,
    usuario VARCHAR(60) NOT NULL, nome VARCHAR(120) NOT NULL, criado_em VARCHAR(30) NOT NULL
  )$fim");
  $pdo->exec("CREATE TABLE IF NOT EXISTS portal_tentativas (id $id, ip VARCHAR(64) NOT NULL, criado_em INTEGER NOT NULL)$fim");
  // Tabelas novas (só acrescentam; o portal antigo continua funcionando com o mesmo banco)
  $pdo->exec("CREATE TABLE IF NOT EXISTS portal_usuarios (
    id $id, login VARCHAR(60) NOT NULL UNIQUE, nome VARCHAR(120) NOT NULL, email VARCHAR(190) NULL,
    papel VARCHAR(20) NOT NULL, senha_hash VARCHAR(255) NULL, ativo TINYINT NOT NULL DEFAULT 1,
    criado_em VARCHAR(30) NOT NULL, ultimo_acesso VARCHAR(30) NULL
  )$fim");
  $pdo->exec("CREATE TABLE IF NOT EXISTS portal_acessos (
    id $id, usuario_id BIGINT NOT NULL, projeto VARCHAR(60) NOT NULL,
    nivel VARCHAR(20) NOT NULL DEFAULT 'aprovador', restrito TINYINT NOT NULL DEFAULT 0,
    UNIQUE (usuario_id, projeto)
  )$fim");
  $pdo->exec("CREATE TABLE IF NOT EXISTS portal_tokens (
    id $id, usuario_id BIGINT NOT NULL, token_hash CHAR(64) NOT NULL, tipo VARCHAR(20) NOT NULL,
    expira INTEGER NOT NULL, usado TINYINT NOT NULL DEFAULT 0, criado_em VARCHAR(30) NOT NULL
  )$fim");
  $pdo->exec("CREATE TABLE IF NOT EXISTS portal_avisos (
    id $id, projeto VARCHAR(60) NOT NULL, enviado_em VARCHAR(30) NOT NULL, por VARCHAR(120) NOT NULL, para TEXT NOT NULL, resumo TEXT NOT NULL
  )$fim");
  $pdo->exec("CREATE TABLE IF NOT EXISTS portal_arquivados (
    revisao_id BIGINT NOT NULL PRIMARY KEY, usuario VARCHAR(60) NOT NULL, criado_em VARCHAR(30) NOT NULL
  )$fim");
  return $pdo;
}

function agora_iso() {
  $d = new DateTime('now', new DateTimeZone('UTC'));
  return $d->format('Y-m-d\TH:i:s.v\Z');
}

/* ---------- Sessão ---------- */
function iniciar_sessao() {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
  session_name('mvportal');
  // O cookie vale só para a pasta do portal (ex.: /clientes/), sem misturar com o site principal.
  $pasta = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/')), '/') . '/';
  session_set_cookie_params(['lifetime' => 0, 'path' => $pasta, 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
  session_start();
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function csrf_ok($valor) { return isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$valor); }
function csrf_campo() { return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }

/* ---------- Usuários e papéis ----------
 * Papéis gerais: admin (MV, gerencia usuários), equipe (MV), cliente.
 * Para clientes, cada projeto tem um nível: aprovador (aprova e pede ajuste) ou leitura (só vê),
 * e a marca "restrito" (vê abas restritas, como a de leads).
 */
const PAPEIS = ['admin' => 'Administrador MV', 'equipe' => 'Equipe MV', 'cliente' => 'Cliente'];
const NIVEIS = ['aprovador' => 'Aprova', 'leitura' => 'Só vê'];

function usuario_por_id($id) {
  $st = db()->prepare('SELECT * FROM portal_usuarios WHERE id = ?');
  $st->execute([(int)$id]);
  return $st->fetch() ?: null;
}

function usuario_por_login($login) {
  $st = db()->prepare('SELECT * FROM portal_usuarios WHERE LOWER(login) = ?');
  $st->execute([mb_strtolower(trim((string)$login))]);
  return $st->fetch() ?: null;
}

function acessos_do_usuario($id) {
  $st = db()->prepare('SELECT projeto, nivel, restrito FROM portal_acessos WHERE usuario_id = ?');
  $st->execute([(int)$id]);
  $a = [];
  foreach ($st as $l) $a[$l['projeto']] = ['nivel' => $l['nivel'], 'restrito' => (int)$l['restrito'] === 1];
  return $a;
}

function montar_usuario($row) {
  if (!$row) return null;
  $row['id'] = (int)$row['id'];
  $row['ativo'] = (int)$row['ativo'] === 1;
  $row['acessos'] = acessos_do_usuario($row['id']);
  unset($row['senha_hash']);
  return $row;
}

function usuario_atual($recarregar = false) {
  static $u = false;
  if ($u !== false && !$recarregar) return $u;
  iniciar_sessao();
  $u = null;
  if (!empty($_SESSION['uid'])) {
    $row = usuario_por_id($_SESSION['uid']);
    if ($row && (int)$row['ativo'] === 1) $u = montar_usuario($row);
    else unset($_SESSION['uid']);
  }
  return $u;
}

function eh_mv($u) { return $u && in_array($u['papel'], ['admin', 'equipe'], true); }
function eh_admin($u) { return $u && $u['papel'] === 'admin'; }
function pode_aprovar($u, $slug) { return eh_mv($u) || (isset($u['acessos'][$slug]) && $u['acessos'][$slug]['nivel'] === 'aprovador'); }
function ve_restrito($u, $slug) { return eh_mv($u) || !empty($u['acessos'][$slug]['restrito']); }
function primeiro_nome($u) { $n = trim(preg_replace('/\s*\(.*$/', '', $u['nome'])); $x = explode(' ', $n); return $x[0]; }

function ip_cliente() { return isset($_SERVER['REMOTE_ADDR']) ? substr($_SERVER['REMOTE_ADDR'], 0, 64) : '?'; }

/** Chave do limite de tentativas: IP + usuário (assim um proxy compartilhado não bloqueia todo mundo). */
function chave_tentativa($login) { return substr(ip_cliente() . '|' . mb_strtolower(trim($login)), 0, 64); }

function bloqueado_por_tentativas($login) {
  $st = db()->prepare('SELECT COUNT(*) FROM portal_tentativas WHERE ip = ? AND criado_em > ?');
  $st->execute([chave_tentativa($login), time() - 900]);
  return (int)$st->fetchColumn() >= 8;
}

function registrar_falha($login) {
  db()->prepare('INSERT INTO portal_tentativas (ip, criado_em) VALUES (?, ?)')->execute([chave_tentativa($login), time()]);
  db()->prepare('DELETE FROM portal_tentativas WHERE criado_em < ?')->execute([time() - 86400]);
}

function entrar_como($id) {
  iniciar_sessao();
  session_regenerate_id(true);
  $_SESSION['uid'] = (int)$id;
  $_SESSION['csrf'] = bin2hex(random_bytes(16));
  db()->prepare('UPDATE portal_usuarios SET ultimo_acesso = ? WHERE id = ?')->execute([agora_iso(), (int)$id]);
  usuario_atual(true);
}

/** Usuários do config.php antigo (senha em texto puro). Só servem para a migração. */
function usuarios_config() {
  $c = cfg();
  return isset($c['usuarios']) && is_array($c['usuarios']) ? $c['usuarios'] : [];
}

function existe_admin() {
  return (int)db()->query("SELECT COUNT(*) FROM portal_usuarios WHERE papel = 'admin' AND ativo = 1")->fetchColumn() > 0;
}

/** Leva um usuário do config.php para o banco, com a senha criptografada. */
function migrar_usuario_config($cu) {
  $c = cfg();
  $admins = isset($c['admins']) && is_array($c['admins']) ? array_map('mb_strtolower', $c['admins']) : [];
  $mv = isset($cu['papel']) && $cu['papel'] === 'mv';
  if ($mv) $papel = (in_array(mb_strtolower($cu['login']), $admins, true) || (!$admins && !existe_admin())) ? 'admin' : 'equipe';
  else $papel = 'cliente';
  $hash = isset($cu['senha']) && (string)$cu['senha'] !== '' ? password_hash((string)$cu['senha'], PASSWORD_DEFAULT) : null;
  db()->prepare('INSERT INTO portal_usuarios (login, nome, email, papel, senha_hash, ativo, criado_em) VALUES (?,?,?,?,?,1,?)')
    ->execute([trim($cu['login']), isset($cu['nome']) ? $cu['nome'] : $cu['login'], isset($cu['email']) ? $cu['email'] : null, $papel, $hash, agora_iso()]);
  $id = (int)db()->lastInsertId();
  if (!$mv) {
    $projs = isset($cu['projetos']) && is_array($cu['projetos']) ? $cu['projetos'] : [];
    if (in_array('*', $projs, true)) $projs = array_map(function ($p) { return $p['slug']; }, todos_os_projetos());
    foreach ($projs as $s) if (slug_valido($s)) salvar_acesso($id, $s, 'aprovador', false);
  }
  return $id;
}

/** Traz de uma vez todos os usuários do config.php que ainda não estão no banco. */
function importar_usuarios_config() {
  $n = 0;
  foreach (usuarios_config() as $cu) {
    if (empty($cu['login']) || usuario_por_login($cu['login'])) continue;
    migrar_usuario_config($cu);
    $n++;
  }
  return $n;
}

function tentar_login($login, $senha) {
  $login = trim((string)$login);
  if ($login === '' || (string)$senha === '') return 'Preencha usuário e senha.';
  if (bloqueado_por_tentativas($login)) return 'Muitas tentativas. Aguarde 15 minutos e tente de novo.';
  $row = usuario_por_login($login);
  if ($row) {
    if ((int)$row['ativo'] === 1 && !empty($row['senha_hash']) && password_verify((string)$senha, $row['senha_hash'])) {
      if (password_needs_rehash($row['senha_hash'], PASSWORD_DEFAULT)) definir_senha($row['id'], $senha);
      entrar_como($row['id']);
      return true;
    }
  } else {
    // Ainda no config.php antigo: confere, leva para o banco com hash e entra.
    foreach (usuarios_config() as $cu) {
      if (!empty($cu['login']) && hash_equals(mb_strtolower($cu['login']), mb_strtolower($login)) && hash_equals((string)$cu['senha'], (string)$senha)) {
        entrar_como(migrar_usuario_config($cu));
        return true;
      }
    }
  }
  registrar_falha($login);
  return 'Usuário ou senha não conferem. Confira as letras maiúsculas e minúsculas e tente de novo.';
}

function definir_senha($id, $senha) {
  db()->prepare('UPDATE portal_usuarios SET senha_hash = ? WHERE id = ?')->execute([password_hash((string)$senha, PASSWORD_DEFAULT), (int)$id]);
}

function validar_senha_nova($senha, $repetida) {
  if (mb_strlen($senha) < 10) return 'A senha precisa ter pelo menos 10 caracteres.';
  if ($senha !== $repetida) return 'As duas senhas não são iguais.';
  return '';
}

function salvar_acesso($uid, $slug, $nivel, $restrito) {
  db()->prepare('DELETE FROM portal_acessos WHERE usuario_id = ? AND projeto = ?')->execute([(int)$uid, $slug]);
  db()->prepare('INSERT INTO portal_acessos (usuario_id, projeto, nivel, restrito) VALUES (?,?,?,?)')
    ->execute([(int)$uid, $slug, array_key_exists($nivel, NIVEIS) ? $nivel : 'leitura', $restrito ? 1 : 0]);
}

/* ---------- Links de convite e de nova senha ---------- */
function criar_token($uid, $tipo, $dias = 7) {
  $bruto = bin2hex(random_bytes(24));
  db()->prepare('UPDATE portal_tokens SET usado = 1 WHERE usuario_id = ? AND usado = 0')->execute([(int)$uid]);
  db()->prepare('INSERT INTO portal_tokens (usuario_id, token_hash, tipo, expira, usado, criado_em) VALUES (?,?,?,?,0,?)')
    ->execute([(int)$uid, hash('sha256', $bruto), $tipo, time() + $dias * 86400, agora_iso()]);
  return $bruto;
}

function token_valido($bruto) {
  if (!preg_match('/^[a-f0-9]{48}$/', (string)$bruto)) return null;
  $st = db()->prepare('SELECT * FROM portal_tokens WHERE token_hash = ? AND usado = 0 AND expira > ?');
  $st->execute([hash('sha256', $bruto), time()]);
  return $st->fetch() ?: null;
}

function usar_token($id) { db()->prepare('UPDATE portal_tokens SET usado = 1 WHERE id = ?')->execute([(int)$id]); }

function url_portal() {
  $c = cfg();
  if (!empty($c['url_portal'])) return rtrim($c['url_portal'], '/') . '/';
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
  $host = isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST']) : 'localhost';
  $pasta = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/')), '/') . '/';
  return ($https ? 'https://' : 'http://') . $host . $pasta;
}

/* ---------- Projetos ---------- */
function slug_valido($p) { return is_string($p) && preg_match('/^[a-z0-9-]{1,60}$/', $p); }

function todos_os_projetos() {
  static $lista = null;
  if ($lista !== null) return $lista;
  $lista = [];
  // Projetos do GitHub (pasta principal) primeiro; os que ainda não migraram vêm da pasta de arquivos do servidor.
  foreach ([PASTA_PROJETOS, PASTA_ARQUIVOS] as $raiz) {
    if ($raiz === '') continue;
    foreach (glob($raiz . '/*/projeto.json') ?: [] as $arq) {
      $slug = basename(dirname($arq));
      if (!slug_valido($slug) || isset($lista[$slug])) continue;
      $info = json_decode(file_get_contents($arq), true) ?: [];
      $info['slug'] = $slug;
      $lista[$slug] = $info;
    }
  }
  ksort($lista);
  return array_values($lista);
}

function projetos_do_usuario($u) {
  if (!$u) return [];
  if (eh_mv($u)) return todos_os_projetos();
  return array_values(array_filter(todos_os_projetos(), function ($p) use ($u) { return isset($u['acessos'][$p['slug']]); }));
}

function pode_ver($u, $slug) {
  if (!$u || !slug_valido($slug) || !pasta_do_projeto($slug)) return false;
  return eh_mv($u) || isset($u['acessos'][$slug]);
}

function projeto_info($slug) {
  static $cache = [];
  if (!isset($cache[$slug])) { $d = pasta_do_projeto($slug); $cache[$slug] = $d ? (json_decode(@file_get_contents("$d/projeto.json"), true) ?: []) : []; }
  return $cache[$slug];
}

function nome_projeto($slug) { $i = projeto_info($slug); return isset($i['nome']) ? $i['nome'] : $slug; }

/** Fuso de cada cliente (UNNIO fica em Manaus). Padrão: São Paulo. */
function fuso_projeto($slug) {
  $i = projeto_info($slug);
  $c = cfg();
  $f = !empty($i['fuso']) ? $i['fuso'] : (!empty($c['fuso']) ? $c['fuso'] : 'America/Sao_Paulo');
  return in_array($f, timezone_identifiers_list(), true) ? $f : 'America/Sao_Paulo';
}

function hoje_projeto($slug) { $d = new DateTime('now', new DateTimeZone(fuso_projeto($slug))); return $d->format('Y-m-d'); }

/** Ids das revisões arquivadas (o histórico nunca é apagado). */
function filtro_arquivados() { return ' AND id NOT IN (SELECT revisao_id FROM portal_arquivados)'; }

function posts_do_projeto($slug) {
  $d = pasta_do_projeto($slug);
  $arq = $d ? "$d/data.json" : '';
  $posts = $arq && is_file($arq) ? (json_decode(file_get_contents($arq), true) ?: []) : [];
  // Data de postagem alterada pela MV (campo 'data', a mais recente vale; vazia volta à original).
  $mud = [];
  try {
    $st = db()->prepare("SELECT post, texto FROM portal_revisoes WHERE projeto = ? AND campo = 'data'" . filtro_arquivados() . ' ORDER BY id ASC');
    $st->execute([$slug]);
    foreach ($st as $l) $mud[$l['post']] = (string)$l['texto'];
  } catch (Exception $e) {}
  $DS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
  foreach ($posts as $i => &$r) {
    $r['_ord'] = $i;
    if (!empty($mud[$r['id']]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $mud[$r['id']]) && $mud[$r['id']] !== $r['date']) {
      $r['date_original'] = $r['date'];
      $r['date'] = $mud[$r['id']];
      $r['wd'] = $DS[(int)date('w', strtotime($r['date'] . ' 12:00'))];
    }
  }
  unset($r);
  usort($posts, function ($a, $b) { return strcmp($a['date'], $b['date']) ?: $a['_ord'] - $b['_ord']; });
  foreach ($posts as &$r) unset($r['_ord']);
  unset($r);
  return $posts;
}

/** Estado atual: a revisão mais recente de cada post/campo. */
function estado_revisoes($slug) {
  $st = db()->prepare('SELECT id, post, campo, status, nota, texto, usuario, nome, criado_em FROM portal_revisoes WHERE projeto = ?' . filtro_arquivados() . ' ORDER BY id ASC');
  $st->execute([$slug]);
  $rev = [];
  foreach ($st as $l) {
    $o = ['at' => $l['criado_em'], 'by' => $l['nome'], 'rid' => (int)$l['id']];
    if ($l['campo'] === 'texto') { $o['v'] = $l['texto']; }
    else { $o['s'] = $l['status']; $o['note'] = (string)$l['nota']; if ($l['texto'] !== null && $l['texto'] !== '') $o['valor'] = $l['texto']; }
    $rev[$l['post']][$l['campo']] = $o;
  }
  return $rev;
}

function historico($slug, $comArquivados = false) {
  $sql = 'SELECT r.id, r.post, r.campo, r.status, r.nota, r.texto, r.nome, r.criado_em, a.revisao_id AS arquivado
    FROM portal_revisoes r LEFT JOIN portal_arquivados a ON a.revisao_id = r.id WHERE r.projeto = ?' . ($comArquivados ? '' : ' AND a.revisao_id IS NULL') . ' ORDER BY r.id ASC';
  $st = db()->prepare($sql);
  $st->execute([$slug]);
  return $st->fetchAll();
}

function gravar_revisao($p, $id, $campo, $status, $nota, $texto, $u) {
  db()->prepare('INSERT INTO portal_revisoes (projeto, post, campo, status, nota, texto, usuario, nome, criado_em) VALUES (?,?,?,?,?,?,?,?,?)')
    ->execute([$p, $id, $campo, $status, $nota, $texto, $u['login'], $u['nome'], agora_iso()]);
}

/* ---------- Saída ---------- */
function json_saida($dados, $codigo = 200) {
  http_response_code($codigo);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function data_local($iso, $fuso = 'America/Sao_Paulo', $formato = 'd/m/Y H:i') {
  if (!$iso) return '';
  try { $d = new DateTime($iso); $d->setTimezone(new DateTimeZone($fuso)); return $d->format($formato); }
  catch (Exception $e) { return $iso; }
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function js($v) { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); }

/* ---------- E-mail (opcional; só funciona com SMTP no config.php) ---------- */
/** E-mails da equipe da MV (admin e equipe ativos), menos quem fez a ação. */
function emails_da_mv($excetoId = 0) {
  $st = db()->prepare("SELECT email FROM portal_usuarios WHERE papel IN ('admin','equipe') AND ativo = 1 AND email IS NOT NULL AND email <> '' AND id <> ?");
  $st->execute([(int)$excetoId]);
  return array_values(array_unique(array_filter(array_map('trim', $st->fetchAll(PDO::FETCH_COLUMN)))));
}
/** Endereço completo de um post no portal, para colocar no e-mail. */
function link_do_post($p, $id) {
  $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'mvmarketing.com.br';
  $dir = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/clientes/api.php')), '/');
  return 'https://' . $host . $dir . '/painel.php?p=' . rawurlencode($p) . '#' . rawurlencode($id);
}
function smtp_configurado() { $c = cfg(); return !empty($c['smtp_host']); }

function avisar_por_email($assunto, $corpo) {
  $c = cfg();
  if (empty($c['smtp_host']) || empty($c['aviso_para'])) return false;
  return enviar_email($c['aviso_para'], $assunto, $corpo);
}

function enviar_email($para, $assunto, $corpo) {
  $c = cfg();
  if (empty($c['smtp_host'])) return false;
  try { return smtp_enviar($c, $assunto, $corpo, $para); }
  catch (Throwable $e) { error_log('Portal MV: e-mail falhou: ' . $e->getMessage()); return false; }
}

function smtp_enviar($c, $assunto, $corpo, $paraTxt) {
  $porta = (int)(isset($c['smtp_porta']) ? $c['smtp_porta'] : 465);
  $seguro = isset($c['smtp_seguranca']) ? $c['smtp_seguranca'] : ($porta === 465 ? 'ssl' : 'tls');
  $host = ($seguro === 'ssl' ? 'ssl://' : '') . $c['smtp_host'];
  $fp = @stream_socket_client("$host:$porta", $errno, $errstr, 15);
  if (!$fp) throw new RuntimeException("conexão SMTP: $errstr");
  stream_set_timeout($fp, 15);
  $ler = function () use ($fp) { $r = ''; while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $r; };
  $cmd = function ($s, $esperado) use ($fp, $ler) { if ($s !== null) fwrite($fp, $s . "\r\n"); $r = $ler(); if (strpos($r, (string)$esperado) !== 0) throw new RuntimeException('SMTP: ' . trim($r)); return $r; };
  $cmd(null, 220);
  $cmd('EHLO portal.mvmarketing', 250);
  if ($seguro === 'tls') {
    $cmd('STARTTLS', 220);
    if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('falha no TLS');
    $cmd('EHLO portal.mvmarketing', 250);
  }
  if (!empty($c['smtp_usuario'])) {
    $cmd('AUTH LOGIN', 334);
    $cmd(base64_encode($c['smtp_usuario']), 334);
    $cmd(base64_encode($c['smtp_senha']), 235);
  }
  $de = !empty($c['smtp_de']) ? $c['smtp_de'] : $c['smtp_usuario'];
  $para = array_filter(array_map('trim', explode(',', $paraTxt)), function ($e) { return (bool)filter_var($e, FILTER_VALIDATE_EMAIL); });
  if (!$para) throw new RuntimeException('sem destinatário válido');
  $cmd("MAIL FROM:<$de>", 250);
  foreach ($para as $p) $cmd("RCPT TO:<$p>", 250);
  $cmd('DATA', 354);
  $cab = "From: " . NOME_PORTAL . " <$de>\r\nTo: " . implode(', ', $para) . "\r\nSubject: =?UTF-8?B?" . base64_encode($assunto) . "?=\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\nDate: " . date('r') . "\r\n";
  $msg = $cab . "\r\n" . chunk_split(base64_encode($corpo)) . "\r\n.";
  $cmd($msg, 250);
  $cmd('QUIT', 221);
  fclose($fp);
  return true;
}

/* ---------- Módulos do projeto (abas) ----------
 * Aba com "restrito": true no projeto.json só aparece para a MV e para quem tem a marca "vê abas restritas".
 */
function modulos_do_projeto($slug, $u = null) {
  if ($u === null) $u = usuario_atual();
  $info = projeto_info($slug);
  $m = isset($info['modulos']) && is_array($info['modulos']) ? $info['modulos'] : [['id' => 'conteudo', 'titulo' => 'Conteúdo', 'tipo' => 'posts']];
  return array_values(array_filter($m, function ($x) use ($u, $slug) {
    if (!isset($x['id'], $x['tipo']) || !slug_valido($x['id'])) return false;
    if (!empty($x['restrito']) && !ve_restrito($u, $slug)) return false;
    return true;
  }));
}

function modulo_do_projeto($slug, $id) {
  foreach (modulos_do_projeto($slug) as $m) if ($m['id'] === $id) return $m;
  return null;
}

function url_modulo($slug, $m) {
  $arq = $m['tipo'] === 'posts' ? 'painel.php' : ($m['tipo'] === 'inicio' ? 'inicio.php' : 'modulo.php');
  return $arq . '?p=' . rawurlencode($slug) . '&m=' . rawurlencode($m['id']);
}

function url_inicio($slug) {
  $m = modulos_do_projeto($slug);
  return $m ? url_modulo($slug, $m[0]) : 'painel.php?p=' . rawurlencode($slug);
}

function modulo_por_tipo($slug, $tipo) {
  foreach (modulos_do_projeto($slug) as $m) if ($m['tipo'] === $tipo) return $m;
  return null;
}

/* ---------- Revisão interna da MV ----------
 * Antes de ir para o cliente, o post pode passar por uma revisão de alguém da MV.
 * Estado (campo 'interno' no banco): revisao | ajuste | liberado.
 * Post novo com "interno": true no data.json começa em revisão; os demais já estão liberados.
 */
function estado_interno($r, $rev) {
  if (isset($rev[$r['id']]['interno']['s'])) return $rev[$r['id']]['interno']['s'];
  return !empty($r['interno']) ? 'revisao' : 'liberado';
}

/* ---------- Status de cada post (o mesmo cálculo é feito no navegador, em painel.php) ---------- */
function status_post($r, $rev, $mv = null) {
  if ($mv === null) $mv = eh_mv(usuario_atual());
  $o = isset($rev[$r['id']]) ? $rev[$r['id']] : [];
  $pub = isset($o['publicacao']['s']) ? $o['publicacao']['s'] : '';
  if ($pub === 'publicado') return 'publicado';
  if (empty($r['media'])) return 'producao';
  $int = estado_interno($r, $rev);
  if ($int !== 'liberado') return $mv ? ($int === 'ajuste' ? 'interno_ajuste' : 'interno') : 'producao';
  $a = isset($o['arte']['s']) ? $o['arte']['s'] : 'pendente';
  $l = isset($o['legenda']['s']) ? $o['legenda']['s'] : 'pendente';
  if ($a === 'ajuste' || $l === 'ajuste') return 'ajuste';
  if ($a === 'aprovado' && $l === 'aprovado') return $pub === 'programado' ? 'programado' : 'aprovado';
  return 'aguardando';
}

function rotulo_status($k, $mv) {
  $c = ['aguardando' => 'Esperando você', 'ajuste' => 'Em ajuste pela MV', 'aprovado' => 'Aprovado', 'programado' => 'Programado', 'publicado' => 'Publicado', 'producao' => 'Em produção', 'interno' => 'Revisão interna', 'interno_ajuste' => 'Ajuste interno'];
  $m = ['aguardando' => 'Com o cliente', 'ajuste' => 'Ajuste pedido'];
  return ($mv && isset($m[$k])) ? $m[$k] : $c[$k];
}

/** Quantos itens esperam o cliente, por aba (para o número na aba). */
function pendencias($p, $rev) {
  $b = [];
  $mp = modulo_por_tipo($p, 'posts');
  if ($mp) { $n = 0; foreach (posts_do_projeto($p) as $r) if (status_post($r, $rev) === 'aguardando') $n++; if ($n) $b[$mp['id']] = $n; }
  foreach (itens_plano($p) as $it) { $s = isset($rev[$it['id']]['plano']['s']) ? $rev[$it['id']]['plano']['s'] : 'pendente'; if ($s === 'pendente') $b[$it['modulo']] = (isset($b[$it['modulo']]) ? $b[$it['modulo']] : 0) + 1; }
  return $b;
}

/** Itens de plano que podem ser aprovados (de cada módulo tipo plano). */
function itens_plano($slug) {
  $itens = [];
  foreach (modulos_do_projeto($slug) as $m) {
    $dados = $m['tipo'] === 'plano' ? (isset($m['dados']) ? $m['dados'] : '') : ($m['tipo'] === 'pagina' && !empty($m['plano']) ? $m['plano'] : '');
    if ($dados === '') continue;
    $arq = arquivo_projeto($slug, basename($dados));
    $d = $arq ? (json_decode(file_get_contents($arq), true) ?: []) : [];
    $rot = !empty($d['rotulo']) ? (string)$d['rotulo'] : 'Plano de mídia';
    foreach (isset($d['aprovacao']) ? $d['aprovacao'] : [] as $it) {
      $it['modulo'] = $m['id'];
      if (empty($it['rotulo'])) $it['rotulo'] = $rot;
      // sem_valor: aprova sem informar valor (estratégias, textos). Pode vir no item ou no arquivo todo.
      $it['sem_valor'] = !empty($it['sem_valor']) || !empty($d['sem_valor']);
      $it['_arquivo_mtime'] = $arq ? filemtime($arq) : 0;
      $itens[] = $it;
    }
  }
  return $itens;
}

/** Formato curto para listas ("Reels", "Carrossel", "Anúncio"). */
function formato_curto($r) {
  $f = isset($r['fmt']) ? $r['fmt'] : '';
  $x = explode(' · ', $f);
  return $x[0];
}

/* ---------- Cabeçalho único ----------
 * Topo escuro com o W da MV. $hero é o conteúdo grande abaixo do menu (só no Início e no Hoje).
 */
function topo_css() { return ''; } // o visual agora está em assets/portal.css

function cabeca_html($titulo) {
  return '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
    . '<title>' . h($titulo) . '</title>'
    . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
    . '<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;900&amp;display=swap" rel="stylesheet">'
    . '<link rel="stylesheet" href="assets/portal.css?v=' . (int)@filemtime(RAIZ . '/assets/portal.css') . '">';
}

function menu_usuario_html($u) {
  $ini = mb_strtoupper(mb_substr(primeiro_nome($u), 0, 1));
  $h = '<div class="quem"><a class="avatar" href="conta.php" title="Minha conta"><span aria-hidden="true">' . h($ini) . '</span>'
    . '<span class="quem-nome">' . h(primeiro_nome($u)) . (eh_mv($u) ? ' · <b>' . h($u['papel'] === 'admin' ? 'Admin' : 'Equipe') . '</b>' : '') . '</span></a>'
    . '<a class="sair" href="sair.php">Sair</a></div>';
  return $h;
}

/** Topo da área interna da MV (Hoje, Feedbacks, Usuários). */
function topo_mv_html($u, $atual, $hero = '', $classe = 'bg-w') {
  $itens = ['hoje' => ['./', 'Hoje'], 'feedbacks' => ['feedbacks.php', 'Feedbacks']];
  if (eh_admin($u)) $itens['usuarios'] = ['usuarios.php', 'Usuários'];
  $h = '<header class="topo ' . h($classe) . '"><nav class="topo-nav" aria-label="Principal"><a class="marca" href="./"><img src="assets/logo-mv.png" alt="MV Marketing · início"></a><div class="abas">';
  foreach ($itens as $k => $it) $h .= '<a href="' . h($it[0]) . '"' . ($k === $atual ? ' aria-current="page"' : '') . '>' . h($it[1]) . '</a>';
  $h .= '</div>' . menu_usuario_html($u) . '</nav>' . ($hero ? '<div class="hero">' . $hero . '</div>' : '') . '</header>';
  return $h;
}

/** Topo de um projeto (cliente ou MV olhando o projeto). */
/** Endereço do logo do cliente (campo "logo" do projeto.json, arquivo na pasta media/). Vazio se não houver. */
/** Endereço de um relatório do Looker Studio (Data Studio) para embutir numa aba. Aceita o link normal ou o de incorporação. Vazio se não for desse serviço. */
function url_embed($url) {
  $url = trim((string)$url);
  if (!preg_match('#^https://(lookerstudio|datastudio)\.google\.com:?/(?:u/\d+/)?(?:embed/)?reporting/([A-Za-z0-9_-]+)(/page/[A-Za-z0-9_-]+)?#', $url, $x)) return '';
  return 'https://lookerstudio.google.com/embed/reporting/' . $x[2] . (isset($x[3]) ? $x[3] : '');
}
/** WhatsApp da MV (config "whatsapp_mv"): [texto para ler, link wa.me] ou null. */
function whatsapp_mv() {
  $c = cfg(); $n = preg_replace('/\D/', '', isset($c['whatsapp_mv']) ? (string)$c['whatsapp_mv'] : '');
  if (strlen($n) < 10) return null;
  $loc = strpos($n, '55') === 0 && strlen($n) >= 12 ? substr($n, 2) : $n;
  $txt = strlen($loc) === 11 ? '(' . substr($loc, 0, 2) . ') ' . substr($loc, 2, 5) . '-' . substr($loc, 7) : (strlen($loc) === 10 ? '(' . substr($loc, 0, 2) . ') ' . substr($loc, 2, 4) . '-' . substr($loc, 6) : $loc);
  return [$txt, 'https://wa.me/' . (strpos($n, '55') === 0 ? $n : '55' . $n)];
}
function rodape_email() {
  $w = whatsapp_mv();
  return 'Qualquer dúvida, é só responder este e-mail' . ($w ? ' ou nos chamar no WhatsApp: ' . $w[0] . ' (' . $w[1] . ')' : '') . ".\n\nEquipe MV Marketing";
}

/** E-mail de boas-vindas. $link: link para criar a senha (convite); sem link, a pessoa já tem senha. */
function email_boas_vindas($usuario, $link = '') {
  $nome = primeiro_nome($usuario);
  $slugs = array_keys(isset($usuario['acessos']) ? $usuario['acessos'] : acessos_do_usuario((int)$usuario['id']));
  $marcas = array_map('nome_projeto', $slugs);
  $marca = $marcas ? (count($marcas) > 1 ? implode(', ', array_slice($marcas, 0, -1)) . ' e ' . end($marcas) : $marcas[0]) : 'a sua marca';
  $itens = []; $ver = montar_usuario(usuario_por_id((int)$usuario['id']));
  $aprova = false; foreach ($slugs as $s) if (pode_aprovar($ver, $s)) $aprova = true;
  foreach ($slugs as $s) foreach (modulos_do_projeto($s, $ver) as $m) {
    if ($m['tipo'] === 'posts') $itens['posts'] = $aprova ? 'Os posts para aprovar, um por vez, e o calendário de publicações' : 'Os posts do mês e o calendário de publicações';
    elseif ($m['tipo'] === 'plano' || !empty($m['plano'])) $itens['plano'] = $aprova ? 'Estratégias e propostas para aprovar' : 'As estratégias e propostas da MV';
    elseif ($m['tipo'] === 'pagina') $itens['res'] = 'Os resultados do trabalho, sempre atualizados';
  }
  $corpo = "Olá, $nome.\n\nA partir de agora, tudo o que a MV faz pela $marca fica num lugar só: a Central MV.\n\n";
  if ($itens) $corpo .= "O que você encontra lá\n• " . implode("\n• ", array_values($itens)) . "\n\n";
  $corpo .= "Como entrar\n";
  if ($link) $corpo .= "1. Crie sua senha por este link (vale por 7 dias): $link\n2. Depois, entre sempre por " . url_portal() . "\n3. Seu usuário é: {$usuario['login']}\n";
  else $corpo .= "1. Entre por " . url_portal() . "\n2. Seu usuário é: {$usuario['login']}\n3. A senha continua a mesma. Se não lembrar, peça um link para criar uma nova.\n";
  $corpo .= "\nDica: salve o endereço nos favoritos.\n\nQuando tivermos algo novo para você, avisamos por aqui. " . rodape_email();
  return ['Seu acesso à Central MV', $corpo];
}

/** Clientes ativos com acesso ao projeto (para os avisos por e-mail). */
function clientes_do_projeto($slug) {
  $st = db()->prepare("SELECT u.id, u.nome, u.login, u.email, a.nivel FROM portal_usuarios u JOIN portal_acessos a ON a.usuario_id = u.id WHERE a.projeto = ? AND u.ativo = 1 AND u.papel = 'cliente' ORDER BY u.nome");
  $st->execute([$slug]);
  return $st->fetchAll(PDO::FETCH_ASSOC);
}
function ultimo_aviso($slug) {
  $st = db()->prepare('SELECT * FROM portal_avisos WHERE projeto = ? ORDER BY id DESC LIMIT 1');
  $st->execute([$slug]); $r = $st->fetch(PDO::FETCH_ASSOC); return $r ?: null;
}
/** O que há de novo para o cliente: itens para aprovar agora e páginas atualizadas depois do último aviso. */
function novidades_do_projeto($slug) {
  $rev = estado_revisoes($slug); $ult = ultimo_aviso($slug);
  $desde = $ult ? strtotime($ult['enviado_em']) : 0;
  $n = []; $esp = 0; $novos = 0;
  $dj = arquivo_projeto($slug, 'data.json'); $dmt = $dj ? filemtime($dj) : 0;
  foreach (posts_do_projeto($slug) as $r) {
    if (status_post($r, $rev, false) !== 'aguardando') continue;
    $esp++;
    $at = 0; foreach (['arte', 'legenda', 'interno'] as $k) if (!empty($rev[$r['id']][$k]['at'])) $at = max($at, strtotime($rev[$r['id']][$k]['at']));
    if (!$desde || $at > $desde || (!$at && $dmt > $desde)) $novos++;
  }
  if ($esp) $n[] = ['id' => 'posts', 'texto' => ($esp === 1 ? '1 post esperando a sua aprovação' : "$esp posts esperando a sua aprovação") . ($desde && $novos && $novos < $esp ? " ($novos " . ($novos === 1 ? 'novo' : 'novos') . ')' : ''), 'novo' => !$desde || $novos > 0];
  $porMod = [];
  foreach (itens_plano($slug) as $it) { $s = isset($rev[$it['id']]['plano']['s']) ? $rev[$it['id']]['plano']['s'] : 'pendente'; if ($s === 'pendente') $porMod[$it['modulo']][] = $it; }
  foreach ($porMod as $mid => $its) {
    $rot = $its[0]['rotulo'];
    $n[] = ['id' => 'plano-' . $mid, 'texto' => count($its) > 1 ? "$rot: " . count($its) . ' partes para aprovar' : "$rot para aprovar: {$its[0]['titulo']}", 'novo' => !$desde || max(array_column($its, '_arquivo_mtime')) > $desde];
  }
  foreach (modulos_do_projeto($slug) as $m) {
    if ($m['tipo'] !== 'pagina' || !empty($m['restrito'])) continue;
    $arq = arquivo_pagina($slug, $m); if (!$arq) continue;
    $mt = filemtime($arq);
    if ($desde && $mt <= $desde) continue;
    $rs = resumo_do_modulo($slug, $m);
    $quando = !empty($rs['data']) ? ' (' . mb_strtolower(mb_substr($rs['data'], 0, 1)) . mb_substr($rs['data'], 1) . ')' : '';
    $n[] = ['id' => 'pag-' . $m['id'], 'texto' => (isset($m['titulo']) ? $m['titulo'] : $m['id']) . ': resultados novos' . $quando, 'novo' => (bool)$desde];
  }
  return $n;
}
function logo_url($slug, $info = null) {
  if ($info === null) $info = projeto_info($slug);
  $f = isset($info['logo']) ? basename((string)$info['logo']) : '';
  if ($f === '' || !preg_match('/^[A-Za-z0-9._ ()-]+\.(png|jpe?g|webp|svg|gif)$/i', $f)) return '';
  $arq = arquivo_projeto($slug, 'media/' . $f);
  if (!$arq) return '';
  return 'midia.php?p=' . rawurlencode($slug) . '&f=' . rawurlencode($f) . '&v=' . (int)@filemtime($arq);
}
function topo_html($u, $p, $info, $atual, $badges = [], $hero = '', $classe = '') {
  $nome = isset($info['nome']) ? $info['nome'] : $p;
  $h = '<header class="topo ' . h($classe ?: ($hero ? 'bg-parcial' : 'liso')) . '"><nav class="topo-nav" aria-label="Seções do projeto">';
  $h .= '<div class="marca-cli">';
  if (eh_mv($u)) $h .= '<a class="voltar" href="./" title="Voltar ao Hoje da MV">←<span class="sr"> Voltar ao Hoje</span></a>';
  elseif (count(projetos_do_usuario($u)) > 1) $h .= '<a class="voltar" href="./?todos=1" title="Ver meus projetos">←<span class="sr"> Meus projetos</span></a>';
  $lg = logo_url($p, $info);
  $h .= ($lg ? '<span class="cli-logo"><img src="' . h($lg) . '" alt="' . h($nome) . '"></span>' : '<span class="cli">' . h($nome) . '</span>') . '<span class="div" aria-hidden="true"></span><img src="assets/logo-mv.png" alt="com MV Marketing"></div><div class="abas">';
  foreach (modulos_do_projeto($p, $u) as $m) {
    $n = !empty($badges[$m['id']]) ? (int)$badges[$m['id']] : 0;
    $b = $n ? ' <span class="badge"><span class="sr">, </span>' . $n . '<span class="sr"> ' . ($n > 1 ? 'esperando' : 'esperando') . '</span></span>' : '';
    $h .= '<a href="' . h(url_modulo($p, $m)) . '"' . ($m['id'] === $atual ? ' aria-current="page"' : '') . '>' . h(isset($m['titulo']) ? $m['titulo'] : $m['id']) . $b . '</a>';
  }
  if (eh_mv($u)) $h .= '<a href="arquivos.php?p=' . h(rawurlencode($p)) . '" class="so-mv"' . ($atual === 'arquivos' ? ' aria-current="page"' : '') . '>Arquivos</a><a href="feedbacks.php?p=' . h(rawurlencode($p)) . '" class="so-mv">Feedbacks</a><a href="aviso.php?p=' . h(rawurlencode($p)) . '" class="so-mv"' . ($atual === 'aviso' ? ' aria-current="page"' : '') . '>Avisar o cliente</a>';
  $h .= '</div>' . menu_usuario_html($u) . '</nav>' . ($hero ? '<div class="hero">' . $hero . '</div>' : '') . '</header>';
  return $h;
}

function rodape_html($esq = '', $dir = '') {
  return '<footer class="rodape"><span>' . h($esq ?: 'MV Marketing') . '</span><span>' . h($dir) . '</span></footer>';
}

/** Página simples de erro com o visual do portal. */
function pagina_erro($codigo, $msg) {
  http_response_code($codigo);
  echo '<!DOCTYPE html><html lang="pt-BR"><head>' . cabeca_html(NOME_PORTAL) . '</head><body class="tela-centro"><main class="caixa"><img class="logo" src="assets/logo-mv.png" alt="MV Marketing"><h1>' . h($msg) . '</h1><p><a class="btn" href="./">Voltar ao início</a></p></main></body></html>';
  exit;
}

/* ---------- Números do Início lidos do próprio dashboard ---------- */
function brl_curto($v) {
  if ($v >= 1000000) return 'R$ ' . str_replace('.', ',', rtrim(rtrim(number_format($v / 1000000, 1, '.', ''), '0'), '.')) . ' mi';
  if ($v >= 100000) return 'R$ ' . number_format(round($v / 1000), 0, ',', '.') . ' mil';
  return 'R$ ' . number_format(round($v), 0, ',', '.');
}
function ddmm_iso($iso) { return preg_match('/^\d{4}-(\d{2})-(\d{2})/', (string)$iso, $x) ? $x[2] . '/' . $x[1] : ''; }

function arquivo_pagina($slug, $m) {
  if (empty($m['arquivo'])) return '';
  return arquivo_projeto($slug, 'paginas/' . basename($m['arquivo']));
}

function resumo_do_modulo($slug, $m) {
  $base = isset($m['resumo']) && is_array($m['resumo']) ? $m['resumo'] : [];
  $arq = arquivo_pagina($slug, $m);
  if (!$arq) return $base;
  $html = file_get_contents($arq);
  if (preg_match('#<script type="application/json" id="mv-resumo">(.*?)</script>#s', $html, $x)) {
    $j = json_decode($x[1], true);
    if (is_array($j)) return array_merge($base, $j);
  }
  if (!preg_match('#<script type="application/json" id="data">(.*?)</script>#s', $html, $x)) return $base;
  $d = json_decode($x[1], true);
  if (!is_array($d)) return $base;
  if (isset($d['totais']['investido'], $d['totais']['leads'])) {
    $t = $d['totais'];
    return array_merge(['titulo' => 'Resultados dos anúncios'], $base, [
      'data' => 'atualizado em ' . ddmm_iso(isset($d['gerado']) ? $d['gerado'] : ''),
      'destaque' => 2,
      'numeros' => [
        ['valor' => brl_curto($t['investido']), 'rotulo' => 'investidos'],
        ['valor' => number_format($t['leads'], 0, ',', '.'), 'rotulo' => 'pessoas deixaram contato'],
        ['valor' => $t['leads'] ? brl_curto($t['investido'] / $t['leads']) : '–', 'rotulo' => 'por pessoa que deixou contato'],
      ]]);
  }
  if (isset($d['clipping']) && is_array($d['clipping'])) {
    $veic = []; $val = 0;
    $d['clipping'] = array_values(array_filter($d['clipping'], function ($c) { return !isset($c['alerta']) || $c['alerta'] !== 'LINK+DUP'; }));
    foreach ($d['clipping'] as $c) { if (isset($c['veiculo'])) $veic[$c['veiculo']] = 1; $val += isset($c['valoracao']) ? (float)$c['valoracao'] : 0; }
    return array_merge(['titulo' => 'Imprensa'], $base, [
      'data' => 'atualizado em ' . ddmm_iso(isset($d['atualizado']) ? $d['atualizado'] : ''),
      'destaque' => 0,
      'numeros' => [
        ['valor' => (string)count($d['clipping']), 'rotulo' => 'publicações'],
        ['valor' => (string)count($veic), 'rotulo' => 'veículos'],
        ['valor' => brl_curto($val), 'rotulo' => 'em espaço de mídia'],
      ]]);
  }
  return $base;
}

/* ---------- Datas por extenso ---------- */
const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
const MESES_CURTOS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
const DIAS_CURTOS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
const DIAS_LONGOS = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];

function dias_entre($deIso, $ateIso) { return (int)round((strtotime($ateIso . ' 12:00') - strtotime($deIso . ' 12:00')) / 86400); }
