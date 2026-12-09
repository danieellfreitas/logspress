# Alertas

## Quando um alerta é enviado

Um evento gera alerta quando **qualquer** das condições é verdadeira:

1. A severidade é maior ou igual à **"Alertar a partir da severidade"** (padrão: `critical`).
2. O slug do evento está na lista **"Também alertar nestes eventos"** (padrão: `plugin_installed`, `theme_installed`, `logspress_settings_updated`).

O filtro `logspress_should_alert` pode mudar a decisão (ver [extensao.md](extensao.md)).

### Anti-spam

O mesmo evento no mesmo objeto (`event` + `object_type` + `object_id` + `object_name`) gera **no máximo um alerta a cada 10 minutos**. Ajustável pelo filtro `logspress_alert_throttle`.

## E-mail

- Enviado com `wp_mail()` para os endereços configurados (vazio = e-mail do administrador do site).
- Assunto: `[LogsPress][Nome do site] mensagem`.
- Corpo: evento, severidade, mensagem, objeto, usuário, IP, data, site e link para o detalhe do log.

> Se os e-mails não chegam, o problema quase sempre é o envio de e-mail do servidor. Use um plugin SMTP (WP Mail SMTP, FluentSMTP...) e teste com o botão **Enviar alerta de teste**.

## Webhook

Opcional. A URL precisa ser **https://**. O envio usa `wp_safe_remote_post()`, que bloqueia endereços internos, e não bloqueia a página (timeout de 3 s, não aguarda resposta).

| Formato | Corpo enviado |
|---|---|
| **Slack** | `{"text": "..."}` (Incoming Webhook do Slack) |
| **Discord** | `{"content": "..."}` (Webhook de canal do Discord) |
| **JSON genérico** | ver abaixo |

JSON genérico:

```json
{
  "text": "[CRITICAL] Meu Site\nUser \"joao\" created with role Administrator\nUser: maria (administrator) | IP: 203.0.113.10\nhttps://site.com/wp-admin/admin.php?page=logspress&log=123",
  "site": "https://site.com/",
  "log_id": 123,
  "url": "https://site.com/wp-admin/admin.php?page=logspress&log=123",
  "event": {
    "event": "user_created",
    "severity": "critical",
    "message": "User \"joao\" created with role Administrator",
    "object_type": "user",
    "object_id": 45,
    "object_name": "joao",
    "user_login": "maria",
    "ip": "203.0.113.10",
    "created_at": "2026-09-30 14:03:11"
  }
}
```

Funciona com n8n, Make, Zapier, Google Chat (via automação), Telegram (via automação) etc. O payload pode ser alterado pelo filtro `logspress_webhook_payload`.

## Como criar os webhooks

- **Slack:** api.slack.com › Your Apps › Create App › *Incoming Webhooks* › *Add New Webhook to Workspace* › copie a URL `https://hooks.slack.com/services/...`.
- **Discord:** Configurações do canal › Integrações › Webhooks › Novo webhook › *Copiar URL do webhook*.

## Testar

Em **LogsPress › Configurações**, salve e clique em **Enviar alerta de teste**. O resultado mostra se o e-mail foi aceito pelo `wp_mail()` e se o webhook respondeu com 2xx.

## Eventos críticos (alertam por padrão)

`user_created` (admin), `user_deleted` (admin), `user_role_changed` / `user_role_added` (virou admin), `login_bruteforce`, `file_edited`, `option_updated` (opções críticas), `plugin_deactivated` (o próprio LogsPress), `php_fatal_error`, `health_critical`.
