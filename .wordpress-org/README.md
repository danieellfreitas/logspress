# Assets do Diretório WordPress.org

Coloque nesta pasta (`.wordpress-org/`) os arquivos gráficos usados na página pública do plugin no WordPress.org. O workflow `.github/workflows/deploy-wordpress-org.yml` envia automaticamente esta pasta para o diretório `/assets` do SVN quando você publica uma tag `v*`.

## Arquivos aceitos

- **Ícones do plugin**
  - `icon-128x128.png` (128×128 px)
  - `icon-256x256.png` (256×256 px — alta resolução / Retina)
  - `icon.svg` (opcional, se tiver versão vetorial)
- **Banners do cabeçalho**
  - `banner-772x250.png` (772×250 px)
  - `banner-1544x500.png` (1544×500 px — alta resolução / Retina)
- **Capturas de tela (Screenshots)**
  - `screenshot-1.png`, `screenshot-2.png`, etc.
  - Se adicionar screenshots aqui, inclua também a seção `== Screenshots ==` no `WordpressPluginLogs/logspress/readme.txt` com a legenda numerada correspondente (`1. ...`, `2. ...`).
