#!/bin/sh
export DATA_DIR="${DATA_DIR:-/data}"
mkdir -p "$DATA_DIR/uploads"
ln -sfn "$DATA_DIR/uploads" img/uploads
exec env PHP_CLI_SERVER_WORKERS=8 php -d upload_max_filesize=3M -d post_max_size=4M -S 0.0.0.0:"${PORT:-8080}" router.php
