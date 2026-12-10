# Central MV (portal de clientes MV) · regras do repositório

Central MV: portal em PHP (7.4+) da Agência MV Marketing, em `mvmarketing.com.br/clientes`. Lá os clientes aprovam posts, planos e estratégias e acompanham os resultados. Hospedagem: Umbler (Apache + MySQL). Cada envio para a branch `main` é publicado por FTP pelo GitHub Actions (`.github/workflows/publicar.yml`).

## Regra de ouro: o que vai em arquivo e o que vai no banco
- **Arquivo (Git):** código, `projetos/<cliente>/projeto.json` (abas), `data.json` (posts), planos (`.json` + `.html`) e páginas de resultado (`paginas/*.html`). É o que o Claude gera e atualiza.
- **Banco (MySQL):** tudo o que muda no uso: aprovações, pedidos de ajuste, legendas editadas, datas alteradas, publicação, usuários e acessos. Nunca grave isso em arquivo.
- Mudar a data ou o status de um post é feito no próprio portal (Área da MV). Não edite o `data.json` para isso.
- Post novo entra com `"interno": true` no `data.json`: fica em **revisão interna** (a equipe da MV aprova ou pede ajuste) e o cliente só vê depois de liberado. Sem essa marca, vai direto para o cliente. O estado da revisão fica no banco (campo `interno` em `portal_revisoes`); não apague a marca do arquivo depois de liberar.
- Mudar várias datas de uma vez: Posts → "Mudar datas em massa" (só MV). Grava no banco, como a mudança de data de um post.
- Se uma arte mudar depois de aprovada, troque o `id` do post (ex.: `c1` → `c1b`). A peça volta como pendente, e o histórico do id antigo fica guardado.

## Nunca vai para o repositório
- `config.php` (senhas do banco e do SMTP). Nem cópia, nem exemplo preenchido.
- Mídia dos clientes (`projetos/*/media/`). Ela sobe pelo FTP ou fica no servidor.
- Dados pessoais: páginas e arquivos de leads (`leads*.html`, `leads_*.json`, `nomes.json`, `cv_index.json`, `meta.json`). Confira o `.gitignore` antes de cada commit. Uma página com nomes, telefones ou e-mails de pessoas é publicada à mão no servidor e fica numa aba com `"restrito": true`.

## Estrutura
| Arquivo | Para quê |
|---|---|
| `inc/app.php` | Funções: banco, login, papéis, projetos, status, topo |
| `index.php` | Login; lista de projetos do cliente; **Hoje** da MV (fila de trabalho) |
| `inicio.php` | Início do cliente |
| `painel.php` | Posts: aprovação um a um e calendário (`&v=agenda`) |
| `modulo.php` | Abas `plano` (aprovação de plano/estratégia) e `pagina` (dashboards em iframe) |
| `api.php` | Grava as ações. Confere o papel no servidor, nunca só na tela |
| `usuarios.php` | Só administrador: usuários, papéis, acessos e links de senha |
| `aviso.php` | Só MV: "Avisar o cliente": e-mail com o que há de novo (posts e propostas para aprovar, resultados novos), com prévia e histórico. Nunca automático |
| `feedbacks.php` | Só MV: tudo o que os clientes responderam. Registro errado é **arquivado**, nunca apagado |
| `midia.php`, `pagina.php` | Entregam mídia e páginas só para quem está logado e tem acesso |
| `assets/portal.css` | O visual inteiro. Não crie CSS solto nas páginas se o padrão já existe aqui |

## Papéis
- `admin`: equipe MV que também gerencia usuários.
- `equipe`: MV; vê todos os projetos, muda data e publicação, vê feedbacks.
- `cliente`: vê só os projetos liberados, com o nível `aprovador` (aprova e pede ajuste) ou `leitura` (só vê). A marca `restrito` libera as abas com `"restrito": true`.

## Abas de um projeto (`projeto.json` → `modulos`)
Tipos: `inicio`, `posts`, `plano` (com `dados`: o .json do plano), `pagina` (com `arquivo`: o .html em `paginas/`). Opções: `"restrito": true`; numa aba `pagina`, `"plano": "arquivo.json"` mostra a proposta para aprovar no topo da página de resultados (ex.: verba de mídia dentro de Anúncios), com "Ver a proposta completa" recolhido; numa aba `pagina`, `"embed": "<link do Looker Studio>"` (e `"altura": 1100`, opcional) mostra um relatório do Looker Studio em vez de um .html; `"fuso": "America/Manaus"` no nível do projeto; `"autoaprovacao": true` no nível do projeto (projeto da própria MV, `projetos/mv`): a equipe da MV aprova os posts como cliente, o projeto não aparece em "Avisar clientes" e o topo não repete o logo da MV; `"whatsapp"` para o botão "Falar com a MV"; `"descricao"` numa aba para a frase que aparece em "Na sua Central MV", no Início do cliente (sem ela, vai uma frase padrão).
Plano com várias seções para aprovar (cada item com `ancora` apontando para uma `<section class="bloco">`, e todo `.bloco` ligado a um item): a página mostra **um item por vez**, com etapas no topo. Dê a cada item um `"curto"` (2 a 4 palavras) para o nome da etapa. Plano de um item só continua como documento corrido.
Página de resultado: para os números aparecerem no Início, inclua `<script type="application/json" id="mv-resumo">{"titulo":"…","data":"…","destaque":0,"numeros":[{"valor":"…","rotulo":"…"}]}</script>`.

## Visual (identidade MV, público 50+)
- Cores: `#1A002D` ink, `#572960` ameixa, `#E90649` rosa, `#FC6D5A` coral, `#FF9494` salmão. Fonte Poppins.
- Texto só em ink, ameixa ou rosa sobre branco. Coral e salmão só como enfeite ou sobre o fundo escuro (contraste baixo sobre branco).
- Os fundos com o W da MV ficam em `assets/fundo-*.jpg` e foram escolhidos pela MV. Não volte a faixa diagonal rosa.
- Público mais velho e pouco familiarizado com tecnologia: texto-base de 17px, botões de 48px de altura ou mais, uma ação principal por tela, rótulos escritos ("Aprovar post", nunca só um ícone), confirmação em duas etapas para o que não se desfaz, nada que dependa de passar o mouse.
- Leis de UX aplicadas: menos opções por tela (Hick), alvos grandes e perto de onde o olho está (Fitts), padrões que a pessoa já conhece (Jakob), resposta imediata a cada clique com um aviso na tela (Doherty), agrupar o que é do mesmo assunto (proximidade) e mostrar o progresso ("12 de 18 respondidos").
- Nada com cara de modelo pronto: sem gradiente em todo canto, sem cartões todos iguais, sem emoji decorativo.
- O nome da ferramenta é **Central MV** (constante `NOME_PORTAL` em `inc/app.php`), com a linha "Tudo o que a MV faz pela sua marca, num lugar só." Não chame de "portal" na tela do cliente.
- Escreva para quem usa: "Esperando você", não "Pendente"; nada de jargão (lead, CTA) na tela do cliente.

## E-mails
- Boas-vindas (`email_boas_vindas` em `inc/app.php`): nome, o que tem na Central MV, endereço e usuário. **Nunca mande a senha por e-mail**: só o link para a pessoa criar a dela.
- Rodapé de todo e-mail ao cliente: `rodape_email()` (responder o e-mail ou WhatsApp da MV, do config `whatsapp_mv`).

## Antes de enviar
1. `php -l` em todo arquivo PHP alterado (o Actions também roda e trava o deploy se houver erro).
2. Testar localmente com `php -S` e um config de teste com SQLite (`db_dsn` = `sqlite:/caminho/banco.sqlite`).
3. Não mudar o formato das tabelas antigas (`portal_revisoes`, `portal_tentativas`): o portal antigo usa o mesmo banco enquanto os dois rodam juntos.
