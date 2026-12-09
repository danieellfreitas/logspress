# Catálogo de eventos

Cada linha do log tem um `event` (slug) e uma `severity`. Use esses slugs em **Configurações › Também alertar nestes eventos** e no filtro da lista.

## Conteúdo (posts, páginas e tipos personalizados)

| Evento | Severidade | Quando | Contexto |
|---|---|---|---|
| `post_created` | info | Post criado (inclusive rascunho) | tipo, status, link |
| `post_updated` | info | Qualquer campo, meta ou termo alterado | `changes` com diff de cada item; `autosave` se foi salvamento automático |
| `post_published` | notice | Status passou para publicado | `status_change`, `changes` |
| `post_scheduled` | info | Status passou para agendado | `status_change`, `changes` |
| `post_unpublished` | notice | Deixou de estar publicado (rascunho, pendente, privado) | `status_change`, `changes` |
| `post_trashed` | warning | Movido para a lixeira | `status_change` |
| `post_restored` | notice | Restaurado da lixeira | `status_change` |
| `post_deleted` | warning | Excluído permanentemente | tipo, status, slug |

Itens comparados: título, conteúdo, resumo, status, slug, pai, ordem, autor, senha (mascarada), comentários, pings, data de publicação, **todos os metadados** (exceto os ignorados), incluindo `_elementor_data`, `_wp_page_template`, `_thumbnail_id`, campos ACF e **termos** de todas as taxonomias.

Tipos ignorados: `revision`, `attachment` (tem logger próprio), `nav_menu_item` (logger de menus), `customize_changeset`, `oembed_cache`, `user_request`.

## Mídia

| Evento | Severidade | Quando |
|---|---|---|
| `media_uploaded` | info | Arquivo enviado |
| `media_updated` | info | Título, legenda, descrição, slug, "anexado a" ou texto alternativo alterados (com diff) |
| `media_deleted` | notice | Arquivo excluído |

## Comentários

| Evento | Severidade | Quando |
|---|---|---|
| `comment_created` | info | Novo comentário (spam detectado na entrada é ignorado) |
| `comment_status_changed` | info | Aprovado, pendente, spam, lixeira |
| `comment_deleted` | notice | Excluído permanentemente |

## Taxonomias

| Evento | Severidade | Quando |
|---|---|---|
| `term_created` | info | Categoria/tag/termo criado |
| `term_updated` | info | Nome, slug, descrição ou pai alterados (com diff) |
| `term_deleted` | notice | Termo excluído |

## Menus e widgets

| Evento | Severidade | Quando |
|---|---|---|
| `menu_created` | info | Menu criado |
| `menu_updated` | info | Menu salvo (quantidade de itens salvos, adicionados, removidos) |
| `menu_deleted` | notice | Menu excluído |
| `widgets_updated` | info | Widgets adicionados/removidos/movidos entre áreas (diff por área) |
| `widget_settings_updated` | info | Configuração de um widget alterada (diff) |

## Usuários

| Evento | Severidade | Quando |
|---|---|---|
| `user_created` | notice / **critical** se administrador | Usuário criado |
| `user_updated` | info / warning se admin mudou e-mail ou senha | Login, e-mail, site, nome, senha (mascarada) |
| `user_deleted` | warning / **critical** se administrador | Usuário excluído |
| `user_role_changed` | notice / **critical** se virou administrador | Papel trocado |
| `user_role_added` | notice / **critical** se administrador | Papel adicional concedido |
| `user_role_removed` | notice | Papel removido |

## Autenticação

| Evento | Severidade | Quando |
|---|---|---|
| `user_login` | info | Login bem-sucedido |
| `user_logout` | info | Logout |
| `user_login_failed` | warning | Senha errada ou usuário inexistente (`user_exists` no contexto) |
| `login_bruteforce` | **critical** | N falhas do mesmo IP em X minutos (padrão 5 em 10) |
| `password_reset_requested` | notice | Pedido de redefinição de senha |
| `password_reset` | notice / warning se administrador | Senha redefinida |

## Plugins, temas e core

| Evento | Severidade | Quando |
|---|---|---|
| `plugin_installed` | warning (alerta por padrão) | Plugin instalado |
| `plugin_activated` | notice | Plugin ativado |
| `plugin_deactivated` | notice / **critical** se for o próprio LogsPress | Plugin desativado |
| `plugin_updated` | info | Atualizado (versão antiga → nova) |
| `plugin_deleted` | warning | Plugin excluído |
| `theme_installed` | warning (alerta por padrão) | Tema instalado |
| `theme_updated` | info | Tema atualizado |
| `theme_switched` | warning | Tema ativo trocado |
| `theme_deleted` | warning | Tema excluído |
| `core_updated` | notice | WordPress atualizado |
| `file_edited` | **critical** | Arquivo salvo pelo editor de temas/plugins do painel (com diff do arquivo) |

## Opções do site

| Evento | Severidade | Quando |
|---|---|---|
| `option_updated` | info | Opção alterada por um usuário logado |
| `option_updated` | warning | `blog_public`, `permalink_structure`, `auto_update_plugins`, `auto_update_themes` |
| `option_updated` | **critical** | `siteurl`, `home`, `admin_email`, `new_admin_email`, `users_can_register`, `default_role` (sempre registrado, mesmo sem usuário) |

Opções cujo nome contém `pass`, `secret`, `token`, `api_key`, `license`, `private`, `salt`, `auth_key` ou `credential` têm os valores mascarados.

## Sistema

| Evento | Severidade | Quando |
|---|---|---|
| `php_fatal_error` | **critical** | Erro fatal PHP (mesmo arquivo+linha: no máximo 1 registro por hora) |
| `health_critical` | **critical** | Uma checagem de saúde passou a crítica |
| `health_recovered` | info | Uma checagem deixou de ser crítica |
| `logspress_settings_updated` | warning (alerta por padrão) | Configurações do LogsPress alteradas (URL do webhook mascarada) |
| `logs_purged` | info | Limpeza diária removeu registros antigos |
