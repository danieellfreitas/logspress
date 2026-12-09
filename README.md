# LogsPress

Plugin de **monitoramento para WordPress**: registra quem fez o quê, quando e de onde, guarda o **diff de qualquer alteração** em páginas e posts, acompanha a **saúde do site** e envia **alertas** quando algo crítico acontece.

- Versão: **0.0.1**
- Requisitos: WordPress 6.0+ e PHP 7.4+
- Licença: GPL-2.0-or-later

## Funcionalidades

| Módulo | O que faz |
|---|---|
| **Log de atividades** | Posts/páginas/CPTs, mídia, comentários, categorias/tags, menus, widgets, usuários, login/logout, plugins, temas, atualizações do core e opções do site. |
| **Alterações com diff** | Qualquer mudança num post (mesmo uma vírgula) vira **um** registro por salvamento, com "antes × depois": título, conteúdo, slug, status, template, imagem destacada, categorias, campos personalizados e dados do **Elementor**. |
| **Saúde do site** | Checagens a cada hora: versões de PHP/WP, atualizações pendentes, HTTPS, disco, memória, uploads, WP-Cron, erros fatais PHP, falhas de login, nº de administradores, banco de dados. Também aparece em *Ferramentas › Saúde do site*. |
| **Erros fatais PHP** | Captura erros fatais (com arquivo e linha) e dispara alerta. |
| **Alertas** | E-mail e webhook (Slack, Discord ou JSON genérico) para eventos críticos, com anti-spam (mesmo evento no mesmo objeto: 1 alerta a cada 10 min). |
| **Privacidade** | Anonimização de IP (LGPD), retenção configurável, senhas/chaves mascaradas. |

## Instalação

1. Gere o zip (veja [Desenvolvimento](#desenvolvimento)) ou copie a pasta `WordpressPluginLogs/logspress` para `wp-content/plugins/`.
2. Em **Plugins › Adicionar novo › Enviar plugin**, envie o `logspress.zip` e ative.
3. Acesse **LogsPress › Configurações** e ajuste os destinatários de alerta. Use o botão **Enviar alerta de teste**.

> Recomendado: teste primeiro num ambiente de staging ou local (LocalWP).

## Telas

- **LogsPress › Logs** – lista com filtros (severidade, evento, tipo de objeto, usuário, período) e busca. Clique numa mensagem para ver os detalhes e o **diff visual**. O link `#ID` no objeto mostra o **histórico completo** daquele post/usuário.
- **LogsPress › Saúde do site** – resultado das checagens e botão "Verificar agora".
- **LogsPress › Configurações** – retenção, anonimização de IP, alertas, webhook, limites de força bruta.

## Severidades

| Severidade | Uso | Alerta por padrão |
|---|---|---|
| `info` | Atividade comum (post atualizado, login...) | Não |
| `notice` | Algo relevante (post publicado, plugin ativado...) | Não |
| `warning` | Merece atenção (post na lixeira, plugin instalado, falha de login...) | Não* |
| `critical` | Possível incidente (novo admin, força bruta, editor de arquivos, erro fatal...) | **Sim** |

\* `plugin_installed`, `theme_installed` e `logspress_settings_updated` vêm na lista de "eventos extras" que alertam por padrão.

## Documentação

- [WordpressPluginLogs/logspress/docs/arquitetura.md](WordpressPluginLogs/logspress/docs/arquitetura.md) – como o plugin funciona por dentro
- [WordpressPluginLogs/logspress/docs/eventos.md](WordpressPluginLogs/logspress/docs/eventos.md) – catálogo de todos os eventos
- [WordpressPluginLogs/logspress/docs/alertas.md](WordpressPluginLogs/logspress/docs/alertas.md) – e-mail, webhook e regras de alerta
- [WordpressPluginLogs/logspress/docs/saude.md](WordpressPluginLogs/logspress/docs/saude.md) – checagens de saúde e limites
- [WordpressPluginLogs/logspress/docs/extensao.md](WordpressPluginLogs/logspress/docs/extensao.md) – hooks e filtros para estender o plugin
- [.wordpress-org/README.md](.wordpress-org/README.md) – guia de assets do diretório WordPress.org

## Estrutura do Repositório

```
.
├── .github/
│   └── workflows/
│       └── deploy-wordpress-org.yml   # deploy automático para o SVN do WordPress.org
├── .wordpress-org/
│   └── README.md                      # guia de ícones, banners e screenshots
└── WordpressPluginLogs/
    ├── build.ps1                      # script para empacotar o zip instalável
    ├── dist/                          # saída do build (logspress.zip)
    └── logspress/                     # código-fonte do plugin
        ├── logspress.php              # bootstrap, constantes, autoloader
        ├── uninstall.php              # limpeza ao excluir o plugin
        ├── includes/
        │   ├── class-*.php            # núcleo (Logger, Diff, Alerts, Health_Monitor...)
        │   ├── loggers/               # um logger por área do WordPress
        │   └── admin/                 # telas do painel
        ├── assets/                    # CSS e JS do admin
        ├── docs/                      # documentação (pt-BR)
        └── languages/                 # traduções (.pot/.po/.mo)
```

## Desenvolvimento

Para gerar o zip instalável, rode na raiz do repositório (PowerShell):

```powershell
.\WordpressPluginLogs\build.ps1
```

O arquivo é gerado em `WordpressPluginLogs/dist/logspress.zip`.

**Idiomas:** o código e as strings estão em inglês com text domain `logspress`, prontos para tradução. Para gerar o `.pot`:

```bash
wp i18n make-pot WordpressPluginLogs/logspress WordpressPluginLogs/logspress/languages/logspress.pot
```

## Limitações conhecidas (0.0.1)

- Instalação single-site (em multisite, cada site tem sua tabela, mas não há visão de rede).
- Erros fatais que acontecem **antes** do LogsPress carregar (em plugins carregados antes dele) não são capturados.
- Alterações individuais de itens de menu não têm diff (só contagem de itens salvos/adicionados/removidos).
- O plugin **detecta e alerta**; não bloqueia IPs.
- Os logs ficam no mesmo banco do site: um invasor com acesso de administrador pode apagá-los. Use os alertas externos (e-mail/webhook) como registro fora do site.

## Deploy no WordPress.org

1. Confirme se todas as alterações locais do projeto estão enviadas para o repositório `git@github.com:danieellfreitas/logspress.git` (incluindo o workflow `.github/workflows/deploy-wordpress-org.yml`).
2. Opcionalmente, adicione os ícones, banners e screenshots na pasta `.wordpress-org/` conforme o guia em [.wordpress-org/README.md](.wordpress-org/README.md).
3. Com `SVN_USERNAME` e `SVN_PASSWORD` configurados nos secrets do GitHub, publique a tag `v0.0.1` para disparar o deploy automático para o SVN do WordPress.org:

```bash
git tag v0.0.1
git push origin v0.0.1
```
