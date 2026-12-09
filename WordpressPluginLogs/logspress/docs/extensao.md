# Estendendo o LogsPress

Todos os exemplos podem ir no `functions.php` do tema filho ou, melhor, num mu-plugin (`wp-content/mu-plugins/logspress-custom.php`).

## Registrar um evento próprio

```php
if ( class_exists( '\LogsPress\Logger' ) ) {
	\LogsPress\Logger::log(
		'order_refunded',
		array(
			'severity'    => 'warning',          // info | notice | warning | critical
			'object_type' => 'order',
			'object_id'   => $order_id,
			'object_name' => 'Pedido #' . $order_id,
			'message'     => 'Pedido #' . $order_id . ' reembolsado',
			'context'     => array( 'amount' => $amount ),
		)
	);
}
```

Para ter diff no detalhe do log, use a chave `changes` com `\LogsPress\Diff::compare()`:

```php
$change = \LogsPress\Diff::compare( $old_value, $new_value, 'Preço' );
if ( $change ) {
	\LogsPress\Logger::log( 'price_changed', array(
		'object_type' => 'product',
		'object_id'   => $product_id,
		'message'     => 'Preço alterado',
		'context'     => array( 'changes' => array( 'price' => $change ) ),
	) );
}
```

## Criar um logger completo

```php
class Meu_Logger extends \LogsPress\Loggers\Base_Logger {
	public function register(): void {
		add_action( 'meu_plugin_evento', array( $this, 'on_evento' ) );
	}
	public function on_evento( $id ): void {
		$this->log( 'meu_evento', array( 'object_id' => $id, 'message' => 'Algo aconteceu' ) );
	}
}

add_filter( 'logspress_loggers', function ( $loggers ) {
	$loggers[] = Meu_Logger::class;
	return $loggers;
} );
```

> O filtro precisa ser adicionado antes de `plugins_loaded` (mu-plugin ou plugin carregado antes).

## Filtros

| Filtro | Parâmetros | Uso |
|---|---|---|
| `logspress_should_log` | `bool $log, string $event, array $args` | Retorne `false` para não gravar um evento |
| `logspress_log_data` | `array $row, string $event, array $args` | Alterar a linha antes do INSERT (retornar não-array cancela) |
| `logspress_loggers` | `string[] $classes` | Adicionar/remover loggers |
| `logspress_capability` | `string $cap` | Capacidade para ver o LogsPress (padrão `manage_options`) |
| `logspress_client_ip` | `string $ip` | Definir o IP real (proxy/CDN) |
| `logspress_ignored_post_types` | `string[]` | Tipos de post ignorados pelo logger de conteúdo |
| `logspress_ignored_meta_keys` | `string[]` | Metas ignoradas (ruído) |
| `logspress_ignored_options` | `string[]` | Opções ignoradas |
| `logspress_sensitive_option` | `bool $sensitive, string $option` | Mascarar (ou não) o valor de uma opção |
| `logspress_ignored_taxonomies` | `string[]` | Taxonomias ignoradas |
| `logspress_should_alert` | `bool $alert, array $row` | Forçar/impedir alerta |
| `logspress_alert_throttle` | `int $seconds, array $row` | Janela do anti-spam (padrão 600) |
| `logspress_alert_recipients` | `string[] $emails` | Destinatários do e-mail |
| `logspress_webhook_payload` | `array $payload, array $row` | Corpo JSON do webhook |
| `logspress_health_checks` | `array $checks` | Adicionar/alterar checagens de saúde |
| `logspress_disk_warning_bytes` / `logspress_disk_critical_bytes` | `int` | Limites de disco |

## Ações

| Ação | Parâmetros | Quando |
|---|---|---|
| `logspress_event_logged` | `int $id, array $row` | Após gravar qualquer log |
| `logspress_alert_sent` | `int $id, array $row, bool $email, bool\|null $webhook` | Após enviar um alerta |

## Receitas

### Site atrás do Cloudflare

```php
add_filter( 'logspress_client_ip', function ( $ip ) {
	// Só confie no cabeçalho se a requisição realmente vier do Cloudflare (configure isso no servidor/firewall).
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
	}
	return $ip;
} );
```

### Não registrar logins de um usuário de integração

```php
add_filter( 'logspress_should_log', function ( $log, $event, $args ) {
	if ( in_array( $event, array( 'user_login', 'user_logout' ), true ) && 'api-bot' === ( $args['object_name'] ?? '' ) ) {
		return false;
	}
	return $log;
}, 10, 3 );
```

### Alertar sempre que um administrador fizer login

```php
add_filter( 'logspress_should_alert', function ( $alert, $row ) {
	return $alert || ( 'user_login' === $row['event'] && 'administrator' === $row['user_role'] );
}, 10, 2 );
```

### Checagem de saúde própria

```php
add_filter( 'logspress_health_checks', function ( $checks ) {
	$checks[] = array(
		'id'          => 'backup_recent',
		'label'       => 'Backup recente',
		'status'      => meu_ultimo_backup() > time() - DAY_IN_SECONDS ? 'good' : 'critical',
		'value'       => wp_date( 'd/m/Y H:i', meu_ultimo_backup() ),
		'description' => 'Nenhum backup nas últimas 24 horas.',
	);
	return $checks;
} );
```
