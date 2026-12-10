# Portal de clientes MV · como instalar e usar a versão nova

A versão nova sobe **ao lado** da atual, em `mvmarketing.com.br/clientes-novo`. As duas usam o mesmo banco. O portal de hoje continua funcionando até você decidir trocar.

## 1. Ligar a publicação automática (uma vez)
No GitHub, abra o repositório **portal-clientes-mv** → **Settings** → **Secrets and variables** → **Actions** → **New repository secret**. Crie os quatro:

| Nome | O que pôr |
|---|---|
| `FTP_SERVIDOR` | o servidor de FTP que aparece no painel do Umbler |
| `FTP_USUARIO` | o usuário de FTP |
| `FTP_SENHA` | a senha de FTP |
| `FTP_PASTA` | a pasta de destino, terminando em `/`. Abra o FTP e veja onde está a pasta `clientes` de hoje. Se for `public/clientes/`, use `public/clientes-novo/` |

Se a publicação falhar com erro de conexão segura, crie na aba **Variables** a variável `FTP_PROTOCOLO` com o valor `ftp`.

## 2. Preparar a pasta nova no Umbler (uma vez)
1. **Backup antes de tudo.** Baixe a pasta `clientes` inteira e exporte o banco pelo phpMyAdmin.
2. **Apague o `LEIAME.md` da pasta `clientes` atual.** Hoje ele abre para qualquer pessoa na internet.
3. Pelo FTP, crie a pasta `clientes-novo` ao lado da `clientes`.
4. Copie o `config.php` da pasta `clientes` para a `clientes-novo`. Ele nunca passa pelo GitHub.
5. Abra a cópia e acrescente esta linha logo depois de `'db_senha' => ...,`:
   ```php
   'pasta_projetos' => __DIR__ . '/../clientes/projetos',
   ```
   Assim o portal novo usa os mesmos projetos, artes e vídeos de hoje, sem copiar nada.
6. Opcional: rode o `sql/schema.sql` no phpMyAdmin (aba SQL, colar e Executar). Se você pular este passo, o portal cria as tabelas sozinho na primeira visita.

## 3. Publicar
Cada envio para a branch `main` publica sozinho. Acompanhe na aba **Actions** do GitHub: verde publicou, vermelho não publicou nada (e o motivo aparece lá). Para publicar de novo sem mudar nada: Actions → **Publicar no Umbler** → **Run workflow**.

## 4. Primeiro acesso e usuários
- Entre em `mvmarketing.com.br/clientes-novo` com o **seu** usuário e a senha de hoje. O primeiro usuário da MV a entrar vira **administrador**.
- Em **Usuários**, clique em **Trazer do config.php**. Todos passam para o banco com a mesma senha, agora criptografada.
- Ajuste os papéis: Camilla **Administrador**, Bete **Equipe**.
- Cliente novo: **+ Novo usuário** → escolha os projetos e se a pessoa aprova ou só vê → o portal gera um link para ela criar a senha (vale 7 dias, uma vez só). Mande o link pelo WhatsApp. A MV nunca vê nem escolhe a senha de ninguém.
- Esqueceu a senha: abra o usuário → **Gerar link de nova senha**.
- Saiu da empresa: **Desativar**. O histórico continua com o nome da pessoa.

## 5. Dois ajustes nos projetos
No `projeto.json` da UNNIO (pasta `clientes/projetos/unnio/`):
- acrescente `"fuso": "America/Manaus",` no começo, para os horários saírem no fuso de Manaus;
- na aba de leads, acrescente `"restrito": true`. Ela some para quem não tem a marca **Vê abas restritas** (dê a marca só para a diretoria).

## 6. Testar antes de trocar
1. Entre como MV: confira o **Hoje**, os clientes, o calendário e os feedbacks.
2. Crie um usuário de teste com **Só vê** num projeto e entre com ele: ele não pode ter botão de aprovar.
3. Crie outro com **Aprova**, aprove um post e peça ajuste em outro. Confira se aparecem no **Hoje** e em **Feedbacks**, e se o portal antigo mostra o mesmo (o banco é o mesmo).
4. Em **Feedbacks** → **Histórico completo**, arquive esses testes.
5. Abra pelo celular.

## 7. Trocar (quando estiver tudo certo)
1. Renomeie `clientes` para `clientes-antigo` e `clientes-novo` para `clientes`.
2. No `config.php` da pasta nova, **apague** a linha `'pasta_projetos' => ...` e ponha no lugar:
   ```php
   'pasta_arquivos' => __DIR__ . '/../clientes-antigo/projetos',
   ```
   A partir daí, os clientes que já estão no GitHub (pasta `projetos/` do repositório) saem do GitHub, e os que ainda não migraram continuam saindo da pasta antiga. Artes, vídeos e páginas de leads continuam na pasta antiga e aparecem normalmente.
3. **Feche o portal antigo, sem apagar nada.** Crie na raiz da `clientes-antigo` um arquivo `.htaccess` só com a linha `Require all denied`. O endereço `/clientes-antigo` deixa de abrir na internet (lá ainda estão as senhas em texto puro), mas o portal novo continua lendo as artes, os vídeos e os leads de lá, porque ele lê direto do disco, não pela internet.
   **Nunca apague a `clientes-antigo`**: é nela que estão as pastas `media` e as páginas de leads.
4. No GitHub, troque o segredo `FTP_PASTA` para a pasta `clientes`.
5. Os clientes entram de novo uma vez (o login novo vale só para a pasta nova) e continuam com a mesma senha.
6. Depois de alguns dias sem problema, apague a lista `usuarios` do `config.php`: as senhas em texto puro deixam de existir.

## Revisão interna antes do cliente

1. Ao subir um post novo, coloque `"interno": true` nele no `data.json`. Ele aparece no **Hoje** da MV como "Revisão interna" e, para o cliente, fica "Em produção".
2. Quem é Equipe ou Admin (ex.: Bete) abre o post e escolhe **Aprovar e liberar para o cliente** ou **Pedir ajuste interno** (com o que mudar).
3. Ajuste pedido aparece no Hoje e em Feedbacks. Depois de corrigir a arte (se o arquivo mudou, troque o `id`, ex.: `r05` → `r05b`, e mantenha `"interno": true`), escolha **Ajuste feito: liberar para o cliente** ou **Ajuste feito: nova revisão interna**.
4. Avisos por e-mail: quando alguém da MV manda um post para a revisão interna ou pede ajuste interno, as outras pessoas da equipe (Admin e Equipe) recebem um e-mail com o link do post. Quem fez a ação não recebe. Para receber, a pessoa precisa ter e-mail cadastrado em Usuários, e o SMTP precisa estar configurado no `config.php`. Liberar para o cliente não gera e-mail.
5. Um post que já está com o cliente pode voltar para a MV pelo botão "Tirar do cliente e mandar para revisão interna".

## Mudar datas em massa

Posts do projeto → **Mudar datas em massa** → escolha os posts (atalho "Todos ainda não publicados") → número de dias (+7 = uma semana para frente; negativo volta) → clique duas vezes para confirmar. O cliente vê as datas novas na hora. Para desfazer, mova de volta com o número negativo.

## Clientes no GitHub
Cada cliente migra quando a pasta dele entra em `projetos/<cliente>/` no repositório (sem `media` e sem páginas de leads). Depois de migrar, posts, planos e páginas desse cliente **só mudam pelo GitHub**: mexer no FTP da pasta antiga não muda mais nada no portal. Já estão no GitHub: **SJL** e **UNNIO** (a página de leads da UNNIO fica só no servidor).

## O que vem na fase 2
Plano de mídia e relatórios com o visual novo, dashboards sem iframe, upload de artes e vídeos pelo próprio portal, os projetos dentro do GitHub (o Claude atualiza posts e páginas direto), e o envio de e-mail com uma conta dedicada.
