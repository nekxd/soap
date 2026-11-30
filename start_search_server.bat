@echo off
chcp 65001 >nul
title SOAP Search Backend + CloudPub Tunnel
color 0A

echo ====================================
echo  SOAP Search Backend Server
echo ====================================
echo.
echo Backend: http://localhost:8090
echo Public:  https://comely-profound-jennet.cloudpub.ru
echo.

cd /d C:\Users\yandhiev\mailru-2010

echo [1/2] Starting Node.js backend on port 8090...
start "SOAP Backend" /min cmd /c "node search_backend.js 8090"
timeout /t 2 /nobreak >nul

echo [2/2] Starting CloudPub tunnel (serversoap)...
"C:\Program Files\cloudpub\cloudpub.exe" run

pause
