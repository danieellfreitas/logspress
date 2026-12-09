# Saúde do site

As checagens rodam **a cada hora** (cron `logspress_health_check`) e sob demanda no botão **Verificar agora** em *LogsPress › Saúde do site*. O último resultado fica na opção `logspress_health_last`.

Quando uma checagem **passa** para `critical`, é gravado o evento `health_critical`, que gera alerta. Quando ela sai de `critical`, é gravado `health_recovered`. Uma checagem que continua crítica **não** gera alertas repetidos a cada hora.

As mesmas checagens aparecem em **Ferramentas › Saúde do site** como o teste "LogsPress".

## Checagens

| ID | Checagem | Bom | Aviso | Crítico |
|---|---|---|---|---|
| `php_version` | Versão do PHP | ≥ 8.2 | 7.4 – 8.1 | < 7.4 |
| `wp_version` | Versão do WordPress | atualizado | atualização disponível | — |
| `pending_updates` | Atualizações de plugins/temas | nenhuma | ≥ 1 pendente | — |
| `https` | HTTPS | URL em https | sem https | — |
| `debug_display` | Exibição de erros | oculta | `WP_DEBUG` + `WP_DEBUG_DISPLAY` ligados | — |
| `file_editor` | Editor de arquivos do painel | `DISALLOW_FILE_EDIT` = true | habilitado | — |
| `disk_space` | Espaço livre em disco | ≥ 1 GB | < 1 GB | < 200 MB |
| `memory_limit` | `memory_limit` do PHP | ≥ 128 MB | < 128 MB | < 64 MB |
| `uploads_writable` | Pasta de uploads | gravável | — | sem permissão de escrita |
| `cron` | WP-Cron | nenhum atraso | eventos atrasados > 1 h | — |
| `fatal_errors` | Erros fatais PHP (24 h) | 0 | 1 – 9 | ≥ 10 |
| `failed_logins` | Falhas de login (24 h) | ≤ 50 | > 50 | — |
| `administrators` | Contas de administrador | ≤ 5 | > 5 | — |
| `database` | Tamanho do banco e nº de logs | informativo | — | — |

A checagem de disco é omitida quando o servidor desativa `disk_free_space()`.

## Ajustes

- Limites de disco: filtros `logspress_disk_warning_bytes` e `logspress_disk_critical_bytes`.
- Adicionar, remover ou alterar checagens: filtro `logspress_health_checks` (ver [extensao.md](extensao.md)).

## Erros fatais PHP

O `Error_Monitor` é registrado assim que o arquivo principal do plugin carrega. Ele captura `E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR`, `E_USER_ERROR` e `E_RECOVERABLE_ERROR`:

- pelo filtro `wp_php_error_message`, que é o caso normal, porque o gerenciador de erros fatais do WordPress encerra a requisição;
- por um `register_shutdown_function` próprio, quando o gerenciador do WordPress está desativado.

O mesmo arquivo+linha é registrado **no máximo uma vez por hora**, para não inundar o log.

**Limitação:** erros que acontecem enquanto plugins carregados **antes** do LogsPress (ordem alfabética) estão sendo incluídos não são capturados.
