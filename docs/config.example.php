<?php
/**
 * Modelo do config.php do portal NOVO. Copie o config.php atual do Umbler e acrescente
 * só as linhas marcadas como NOVO. Este arquivo nunca vai para o GitHub.
 */
return [
  // Banco (igual ao de hoje)
  'db_dsn' => 'mysql:host=SERVIDOR;port=3306;dbname=NOME_DO_BANCO;charset=utf8mb4',
  'db_usuario' => 'USUARIO',
  'db_senha' => 'SENHA',

  // NOVO · enquanto o portal novo roda em paralelo em /clientes-novo, ele lê os projetos da pasta do portal atual:
  'pasta_projetos' => __DIR__ . '/../clientes/projetos',
  // Depois da troca, apague a linha acima e use esta: clientes no GitHub saem do GitHub;
  // os outros, a mídia e as páginas de leads continuam saindo da pasta antiga.
  // 'pasta_arquivos' => __DIR__ . '/../clientes-antigo/projetos',

  // NOVO · opcionais
  'fuso' => 'America/Sao_Paulo',          // fuso padrão; o UNNIO usa "fuso": "America/Manaus" no projeto.json
  'whatsapp_mv' => '',                     // ex.: 5511999999999 (mostra o botão "Falar com a MV" no Início do cliente)
  'admins' => [],                          // logins que viram administradores na migração. Vazio = o primeiro da MV que entrar

  // Usuários antigos: continuam aqui só até a migração. Cada um vai para o banco (com senha criptografada)
  // no primeiro login ou pelo botão "Trazer do config.php" em Usuários. Depois disso, pode apagar a lista.
  'usuarios' => [
    // ['login' => 'camilla', 'senha' => '...', 'nome' => 'Camilla', 'papel' => 'mv'],
  ],

  // Aviso por e-mail (igual ao de hoje, opcional). Com SMTP preenchido, o portal também envia os links de senha.
  'smtp_host' => '',
  'smtp_porta' => 465,
  'smtp_usuario' => '',
  'smtp_senha' => '',
  'smtp_de' => '',
  'aviso_para' => '',
];
