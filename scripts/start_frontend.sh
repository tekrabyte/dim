#!/bin/bash
# Ensure MariaDB is running before starting PHP
if ! pgrep -x mariadbd > /dev/null; then
    /usr/bin/mariadbd-safe &
    sleep 3
fi
exec /usr/bin/php -S 0.0.0.0:3000 -t /app/cashflow /app/cashflow/router.php
