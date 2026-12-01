#!/usr/bin/env bash
cd "/home/charlesandreigalvan/smartschool"
LAN_IP=$(hostname -I 2>/dev/null | tr ' ' '\n' | grep -E '^(10\.|172\.(1[6-9]|2[0-9]|3[01])\.|192\.168\.)' | head -1)
LAN_IP=${LAN_IP:-127.0.0.1}
pkill -f "artisan serve --host=.* --port=8000" 2>/dev/null || true
pkill -f "artisan (schedule:work|queue:work|reverb:start)" 2>/dev/null || true
PHP_CLI_SERVER_WORKERS=6 nohup php artisan serve --host="$LAN_IP" --port=8000 > storage/logs/server.log 2>&1 &
php artisan eschool:start-background  # scheduler + queue worker (+ Reverb when chat uses it)
echo "SmartSchool is running at:  http://$LAN_IP:8000"
echo "Open that address in Brave or Chrome on any device connected to the same Wi-Fi."
