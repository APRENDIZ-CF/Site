# APRENDIZ – Consultoria & Formação · Website

Site estático multipágina (HTML + CSS + JS, sem dependências). Pode ser alojado em qualquer servidor (cPanel, Netlify, Vercel, GitHub Pages…).

## Estrutura
- `index.html`, `sobre.html`, `consultoria.html`, `formacoes.html`, `aluguer-sala.html`, `escritorios.html`, `contactos.html`: páginas finais (geradas)
- `src/pages/`: conteúdo de cada página (editar aqui)
- `src/partials/`: cabeçalho e rodapé comuns
- `assets/css/style.css`: estilos · `assets/js/main.js`: menu, animações, filtros, formulários
- `build.py`: junta tudo. Depois de qualquer alteração em `src/` ou `build.py`, correr: `python3 build.py`

## Publicar na Hostinger (alojamento atual)
O plano Hostinger corre PHP (não Node.js), por isso os formulários têm versão PHP em `api/*.php`
(`api/_lib.php` = e-mail, ficheiros, Drive), com os mesmos endereços `/api/contacto`, `/api/inscricao`,
`/api/reserva` e `/api/ocupacao`. O `.htaccess` faz o mesmo que o `vercel.json` (URLs sem `.html`, cache, redirecionamentos).
1. Gerar o pacote: `./build_hostinger.sh` → pasta `dist/` e `dist.zip` (conteúdo de `public_html`).
2. Carregar `dist.zip` em hPanel → Gestor de Ficheiros → `public_html` e extrair.
3. Configuração dos e-mails (só uma vez): copiar `api/_config.exemplo.php` para
   `domains/aprendiz2021.com/aprendiz-config.php` (fora de `public_html`) e preencher `GMAIL_USER` e
   `GMAIL_APP_PASSWORD` (ou SMTP da Hostinger / Resend). Esse ficheiro nunca vai para o GitHub.
- Preços e IBANs: `api/_pagamento.json` (usado pela versão PHP e pela versão Vercel).

## Publicar na Vercel (antigo)
1. Na pasta do projeto: `npx vercel --prod` (ou importar o repositório GitHub em vercel.com/new — sem framework, sem comando de build).
2. Em **Vercel → Projeto → Settings → Environment Variables**, configurar o envio dos formulários (escolher uma opção):
   - **Gmail**: `GMAIL_USER` = jdsaprendiz@gmail.com e `GMAIL_APP_PASSWORD` = palavra-passe de aplicação
     (Conta Google → Segurança → Verificação em 2 passos → Palavras-passe de aplicações).
   - **Resend**: `RESEND_API_KEY` (conta gratuita em resend.com criada com jdsaprendiz@gmail.com).
   - Opcional: `CONTACT_TO` para mudar o destinatário (por omissão geral@aprendiz2021.com).
3. Fazer *Redeploy* para as variáveis entrarem em vigor.

Os três formulários (contacto, reserva de sala, agendar visita) enviam para `/api/contacto` (`api/contacto.js`), que manda um e-mail com todos os campos e "Responder a" o e-mail do cliente. Inclui proteção anti-spam (campo invisível).

## Editar
- Contactos e morada: dicionário `SITE` no topo de `build.py`, depois `python3 build.py`.
- Fotografias: `assets/img/SF_6`, `CW_3`, `CW_6` (`.jpg`, `.webp` e `-720.webp`), `logo.png`, `logo-white.png`.

## Calendário da sala (ocupação)
A página Aluguer de Sala mostra os horários ocupados lidos de um calendário Google.
1. No Google Calendar, crie um calendário chamado "Sala de Formação" e registe lá cada reserva confirmada (título: "Reservado").
2. Em Definições do calendário → "Endereço secreto no formato iCal", copie o endereço.
3. Na Vercel → Settings → Environment Variables, crie `GCAL_ICS_URL` com esse endereço e faça Redeploy.

## Ficheiros na Google Drive
Os comprovativos e documentos de identificação enviados nos formulários (inscrição em formações e reserva da sala)
seguem por e-mail e, se configurado, são também guardados na Google Drive (pasta "Site Aprendiz").
1. Com a conta Google onde quer os ficheiros, siga as instruções no topo de `apps-script/GuardarNaDrive.gs`.
2. Na Vercel crie `DRIVE_UPLOAD_URL` (URL da aplicação Web, termina em `/exec`) e `DRIVE_UPLOAD_TOKEN` (a palavra-chave do script).
3. Faça Redeploy. Sem estas variáveis, os ficheiros continuam a chegar só por e-mail.

## Gerar as páginas
A Vercel corre `python3 build.py` em cada publicação. O e-mail de contacto mostrado no site vem da variável
`SITE_EMAIL` (ou, se não existir, de `GMAIL_USER`).
