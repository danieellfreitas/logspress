# Arquitetura

## Fluxo de um evento

```
Hook do WordPress (ex.: post_updated, wp_login, activated_plugin)
        │
        ▼
Logger específico (includes/loggers/class-*-logger.php)
  - filtra o que é ruído
  - monta mensagem, objeto e contexto (diff)
        │
        ▼
LogsPress\Logger::log( $event, $args )
  - adiciona usuário, papel, IP, user agent, data (UTC) e origem da requisição
  - filtros: logspress_should_log, logspress_log_data
  - INSERT em {prefix}logspress_logs
        │
        ▼
do_action( 'logspress_event_logged', $id, $data )
        │
        ▼
LogsPress\Alerts  →  e-mail / webhook (se a severidade ou o evento exigirem)
```

## Componentes

| Arquivo | Papel |
|---|---|
| `logspress.php` | Cabeçalho do plugin, constantes, autoloader, ganchos de ativação/desativação, registra o `Error_Monitor` o mais cedo possível. |
| `includes/class-plugin.php` | Instancia tudo em `plugins_loaded`. Lista de loggers filtrável (`logspress_loggers`). |
| `includes/class-installer.php` | Cria a tabela com `dbDelta`, controla a versão do schema, agenda os crons. |
| `includes/class-logger.php` | API central `Logger::log()`. |
| `includes/class-log-repository.php` | Consultas (lista paginada, filtros, contagens) e limpeza por retenção. |
| `includes/class-diff.php` | Compara valores, gera diff por linha para valores grandes e renderiza o diff em HTML. |
| `includes/class-settings.php` | Opção única `logspress_settings`, sanitização e log das alterações das próprias configurações. |
| `includes/class-alerts.php` | Decide se alerta, aplica o anti-spam e envia e-mail/webhook. |
| `includes/class-health-monitor.php` | Checagens de saúde, cron horário, integração com *Ferramentas › Saúde do site*. |
| `includes/class-error-monitor.php` | Captura erros fatais PHP. |
| `includes/loggers/` | Um logger por área (posts, usuários, login, plugins/temas, core, opções, mídia, comentários, termos, menus/widgets). |
| `includes/admin/` | Menu, tabela de logs (`WP_List_Table`), detalhe com diff, saúde e configurações. |

## Banco de dados

Tabela `{prefix}logspress_logs`:

| Coluna | Descrição |
|---|---|
| `id` | Chave primária |
| `created_at` | Data/hora em **UTC** (exibida no fuso do site) |
| `severity` | `info`, `notice`, `warning`, `critical` |
| `event` | Slug do evento (ver [eventos.md](eventos.md)) |
| `object_type` / `object_id` / `object_name` | O que foi afetado |
| `user_id` / `user_login` / `user_role` | Quem fez (login e papel são copiados para manter o histórico mesmo se o usuário for excluído) |
| `ip` / `user_agent` | De onde |
| `message` | Frase legível |
| `context` | JSON: `changes` (diffs), `request` (origem, método, caminho) e dados extras |

Opções: `logspress_settings`, `logspress_db_version`, `logspress_health_last`.
Crons: `logspress_purge_logs` (diário) e `logspress_health_check` (horário).

## Como o diff "por mínima que seja" funciona

Salvar um post dispara dezenas de hooks (campos, metadados, termos). O `Posts_Logger`:

1. Guarda o valor **original** de cada campo/meta/termo na primeira vez que ele é tocado na requisição (`post_updated`, filtro `update_post_metadata`, `set_object_terms`).
2. Guarda o valor **final** a cada alteração.
3. No `shutdown`, compara original × final com `Diff::compare()` e grava **um único** log por post.

Regras do `Diff::compare()`:

- Arrays e strings JSON (ex.: `_elementor_data`) são formatados com *pretty print* antes da comparação, para que o diff seja por linha.
- Se antes + depois somam até ~30 KB, os dois valores são guardados inteiros e exibidos com `wp_text_diff()` (mesmo visual da tela de revisões).
- Acima disso, guarda apenas as **linhas alteradas** com 3 linhas de contexto (limite de ~64 KB), além do tamanho e do hash MD5 dos dois valores.
- Campos sensíveis (senha do post, senha do usuário, opções com "key/token/secret/password"...) são **mascarados**: registra-se que mudou, não o valor.

Metas ignoradas por serem ruído: `_edit_lock`, `_edit_last`, `_wp_old_slug`, metas de lixeira, caches do Elementor (`_elementor_css`, `_elementor_element_cache`...), `_oembed_*`. Filtro: `logspress_ignored_meta_keys`.

## Decisões de projeto

- **Uma tabela própria** em vez de posts/comentários: consultas rápidas e sem poluir o conteúdo do site.
- **Opções só de usuários logados**: plugins atualizam opções o tempo todo via cron; registrar só mudanças feitas por pessoas elimina a maior parte do ruído. Opções críticas (`siteurl`, `home`, `admin_email`, `users_can_register`, `default_role`) são sempre registradas.
- **IP via `REMOTE_ADDR`**: cabeçalhos de proxy podem ser falsificados; quem usa Cloudflare/proxy deve usar o filtro `logspress_client_ip` (ver [extensao.md](extensao.md)).
- **Query string não é gravada**: pode conter segredos (ex.: chave de redefinição de senha).
- **Força bruta**: depois de atingir o limite, as falhas seguintes do mesmo IP não são gravadas individualmente até a janela expirar, para evitar que um ataque encha a tabela.
