#!/bin/bash
# Ensure MariaDB is started before PHP
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld 2>/dev/null
if ! pgrep -x mariadbd > /dev/null; then
    mysqld_safe &
    sleep 3
fi
# Check if database exists, if not import
mysql -u root -e "USE cashflow_qyudimsum" 2>/dev/null || {
    mysql -u root < /app/cashflow/database.sql
    mysql -u root -e "CREATE USER IF NOT EXISTS 'cashflow_user'@'127.0.0.1' IDENTIFIED BY 'cashflow_pass_2024'; GRANT ALL PRIVILEGES ON cashflow_qyudimsum.* TO 'cashflow_user'@'127.0.0.1'; FLUSH PRIVILEGES;"
    mysql -u root cashflow_qyudimsum < /app/cashflow/migrations/002_full_pos_system.sql 2>/dev/null
}
echo "MariaDB ready"
